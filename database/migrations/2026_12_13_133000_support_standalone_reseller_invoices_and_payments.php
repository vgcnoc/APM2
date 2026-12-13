<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambah reseller_id pada invoices & buat customer_id nullable agar mitra mandiri (tanpa record customer) bisa Top Up & Kasbon
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'reseller_id')) {
                    $table->foreignId('reseller_id')
                        ->nullable()
                        ->after('customer_id')
                        ->constrained('resellers')
                        ->nullOnDelete();
                    $table->index('reseller_id', 'invoices_reseller_id_idx');
                }
            });

            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `invoices` MODIFY `customer_id` BIGINT UNSIGNED NULL');
            } else {
                Schema::table('invoices', function (Blueprint $table) {
                    $table->unsignedBigInteger('customer_id')->nullable()->change();
                });
            }

            // Backfill reseller_id untuk invoice saldo reseller lama yang sudah punya customer_id
            try {
                $resellerByCustomer = DB::table('resellers')
                    ->whereNotNull('customer_id')
                    ->pluck('id', 'customer_id');

                foreach ($resellerByCustomer as $custId => $resId) {
                    DB::table('invoices')
                        ->where('is_reseller_balance', true)
                        ->whereNull('reseller_id')
                        ->where('customer_id', $custId)
                        ->update(['reseller_id' => $resId]);
                }
            } catch (\Throwable $e) {
                // Abaikan jika tabel belum terisi
            }
        }

        // 2. Buat payments.customer_id nullable agar settlement Payment Gateway mitra mandiri berhasil
        if (Schema::hasTable('payments')) {
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `payments` MODIFY `customer_id` BIGINT UNSIGNED NULL');
            } else {
                Schema::table('payments', function (Blueprint $table) {
                    $table->unsignedBigInteger('customer_id')->nullable()->change();
                });
            }
        }

        // 3. Tambah snapshot sell_price & fee_reseller pada vouchers agar histori keuntungan akurat meski tarif profil berubah
        if (Schema::hasTable('vouchers')) {
            Schema::table('vouchers', function (Blueprint $table) {
                if (!Schema::hasColumn('vouchers', 'sell_price')) {
                    $table->decimal('sell_price', 12, 2)->nullable()->after('voucher_profile_id');
                }
                if (!Schema::hasColumn('vouchers', 'fee_reseller')) {
                    $table->decimal('fee_reseller', 12, 2)->nullable()->after('sell_price');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vouchers')) {
            Schema::table('vouchers', function (Blueprint $table) {
                if (Schema::hasColumn('vouchers', 'fee_reseller')) {
                    $table->dropColumn('fee_reseller');
                }
                if (Schema::hasColumn('vouchers', 'sell_price')) {
                    $table->dropColumn('sell_price');
                }
            });
        }

        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'reseller_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropForeign(['reseller_id']);
                $table->dropIndex('invoices_reseller_id_idx');
                $table->dropColumn('reseller_id');
            });
        }
    }
};
