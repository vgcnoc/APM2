<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vouchers')) {
            Schema::table('vouchers', function (Blueprint $table) {
                if (!Schema::hasColumn('vouchers', 'consignment_settled_at')) {
                    $table->timestamp('consignment_settled_at')->nullable()->after('kasbon_notes')->index();
                }
                if (!Schema::hasColumn('vouchers', 'consignment_settlement_channel')) {
                    $table->string('consignment_settlement_channel', 32)->nullable()->after('consignment_settled_at');
                }
                if (!Schema::hasColumn('vouchers', 'consignment_settled_by')) {
                    $table->unsignedBigInteger('consignment_settled_by')->nullable()->after('consignment_settlement_channel')->index();
                }
                if (!Schema::hasColumn('vouchers', 'consignment_settlement_notes')) {
                    $table->string('consignment_settlement_notes', 255)->nullable()->after('consignment_settled_by');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vouchers')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    Schema::hasColumn('vouchers', 'consignment_settlement_notes') ? 'consignment_settlement_notes' : null,
                    Schema::hasColumn('vouchers', 'consignment_settled_by') ? 'consignment_settled_by' : null,
                    Schema::hasColumn('vouchers', 'consignment_settlement_channel') ? 'consignment_settlement_channel' : null,
                    Schema::hasColumn('vouchers', 'consignment_settled_at') ? 'consignment_settled_at' : null,
                ]));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
