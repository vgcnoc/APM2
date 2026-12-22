<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vouchers') && !Schema::hasColumn('vouchers', 'consignment_paid_amount')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->decimal('consignment_paid_amount', 15, 2)->default(0)->after('consignment_settled_at');
            });

            // Backfill voucher konsinyasi yang sudah terlanjur disetor penuh sebelumnya
            DB::statement("
                UPDATE vouchers
                SET consignment_paid_amount = CASE
                    WHEN (COALESCE(sell_price, 0) - COALESCE(fee_reseller, 0)) > 0
                    THEN (COALESCE(sell_price, 0) - COALESCE(fee_reseller, 0))
                    ELSE 0
                END
                WHERE payment_method = 'consignment'
                  AND consignment_settled_at IS NOT NULL
                  AND consignment_paid_amount = 0
            ");
        }

        if (!Schema::hasTable('consignment_settlements')) {
            Schema::create('consignment_settlements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->default(1)->index();
                $table->unsignedBigInteger('reseller_id')->index();
                $table->unsignedBigInteger('voucher_profile_id')->nullable()->index();
                $table->decimal('amount', 15, 2);
                $table->string('payment_channel', 32)->default('cash');
                $table->timestamp('settled_at')->index();
                $table->unsignedBigInteger('settled_by')->nullable()->index();
                $table->unsignedInteger('voucher_count')->default(0);
                $table->boolean('is_partial')->default(false);
                $table->decimal('remaining_after', 15, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consignment_settlements');

        if (Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'consignment_paid_amount')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->dropColumn('consignment_paid_amount');
            });
        }
    }
};
