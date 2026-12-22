<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vouchers') && !Schema::hasColumn('vouchers', 'created_by')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->after('reseller_id')->index();
            });
        }

        if (Schema::hasTable('reseller_balance_requests') && !Schema::hasColumn('reseller_balance_requests', 'created_by')) {
            Schema::table('reseller_balance_requests', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->after('approved_by')->index();
            });

            // Backfill histori: permintaan manual admin yang sudah punya approved_by
            DB::table('reseller_balance_requests')
                ->whereNull('created_by')
                ->whereNotNull('approved_by')
                ->update(['created_by' => DB::raw('approved_by')]);
        }

        if (Schema::hasTable('reseller_transactions') && !Schema::hasColumn('reseller_transactions', 'created_by')) {
            Schema::table('reseller_transactions', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->after('reference_id')->index();
            });

            // Backfill histori mutasi TOPUP-{id} dan REQ-{id} dari reseller_balance_requests
            $reqCreators = DB::table('reseller_balance_requests')
                ->whereNotNull('approved_by')
                ->pluck('approved_by', 'id');

            foreach ($reqCreators as $reqId => $userId) {
                DB::table('reseller_transactions')
                    ->whereNull('created_by')
                    ->whereIn('reference_id', ['TOPUP-' . $reqId, 'REQ-' . $reqId])
                    ->update(['created_by' => $userId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'created_by')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->dropColumn('created_by');
            });
        }
        if (Schema::hasTable('reseller_balance_requests') && Schema::hasColumn('reseller_balance_requests', 'created_by')) {
            Schema::table('reseller_balance_requests', function (Blueprint $table) {
                $table->dropColumn('created_by');
            });
        }
        if (Schema::hasTable('reseller_transactions') && Schema::hasColumn('reseller_transactions', 'created_by')) {
            Schema::table('reseller_transactions', function (Blueprint $table) {
                $table->dropColumn('created_by');
            });
        }
    }
};
