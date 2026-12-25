<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resellers') && !Schema::hasColumn('resellers', 'voucher_payment_scheme')) {
            Schema::table('resellers', function (Blueprint $table) {
                $table->string('voucher_payment_scheme', 30)
                    ->default('flexible')
                    ->after('can_sell_vouchers');
            });
        }

        // Tetapkan skema Wajib Konsinyasi untuk reseller yang telah ditentukan
        if (Schema::hasTable('resellers') && Schema::hasColumn('resellers', 'voucher_payment_scheme')) {
            $targetCustomerIds = Schema::hasTable('customers')
                ? DB::table('customers')
                    ->where(function ($q) {
                        $q->where('name', 'like', '%RESELLER RINI%')
                          ->orWhere('name', '=', 'dedi')
                          ->orWhere('name', 'like', 'kakan%');
                    })
                    ->pluck('id')
                    ->all()
                : [];

            if (!empty($targetCustomerIds)) {
                DB::table('resellers')
                    ->whereIn('customer_id', $targetCustomerIds)
                    ->update(['voucher_payment_scheme' => 'consignment']);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('resellers') && Schema::hasColumn('resellers', 'voucher_payment_scheme')) {
            Schema::table('resellers', function (Blueprint $table) {
                $table->dropColumn('voucher_payment_scheme');
            });
        }
    }
};
