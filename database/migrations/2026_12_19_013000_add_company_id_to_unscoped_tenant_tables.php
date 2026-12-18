<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'wa_campaigns',
            'wa_logs',
            'field_duties',
            'target_market_programs',
            'target_market_logs',
            'profit_sharing_schemes',
            'profit_sharing_partnerships',
            'profit_sharing_settlements',
            'customer_socialization_visits',
            'infrastructure_work_orders',
            'reseller_balance_requests',
            'reseller_transactions',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('company_id')->nullable()->default(1)->after('id')->index();
                });
            }
        }

        // Backfill company_id dari entitas induk yang akurat
        try {
            if (Schema::hasTable('resellers') && Schema::hasTable('reseller_balance_requests')) {
                DB::statement('UPDATE reseller_balance_requests rbr JOIN resellers r ON r.id = rbr.reseller_id SET rbr.company_id = COALESCE(r.company_id, 1) WHERE r.company_id IS NOT NULL');
            }
            if (Schema::hasTable('resellers') && Schema::hasTable('reseller_transactions')) {
                DB::statement('UPDATE reseller_transactions rt JOIN resellers r ON r.id = rt.reseller_id SET rt.company_id = COALESCE(r.company_id, 1) WHERE r.company_id IS NOT NULL');
            }
            if (Schema::hasTable('employees') && Schema::hasTable('field_duties')) {
                DB::statement('UPDATE field_duties fd JOIN employees e ON e.id = fd.employee_id SET fd.company_id = COALESCE(e.company_id, 1) WHERE e.company_id IS NOT NULL');
            }
            if (Schema::hasTable('users') && Schema::hasTable('wa_campaigns')) {
                DB::statement('UPDATE wa_campaigns wc JOIN users u ON u.id = wc.created_by SET wc.company_id = COALESCE(u.company_id, 1) WHERE u.company_id IS NOT NULL');
            }
            if (Schema::hasTable('wa_campaigns') && Schema::hasTable('wa_logs')) {
                DB::statement('UPDATE wa_logs wl JOIN wa_campaigns wc ON wc.id = wl.wa_campaign_id SET wl.company_id = COALESCE(wc.company_id, 1) WHERE wc.company_id IS NOT NULL');
            }
            if (Schema::hasTable('users') && Schema::hasTable('target_market_programs')) {
                DB::statement('UPDATE target_market_programs tmp JOIN users u ON u.id = tmp.created_by SET tmp.company_id = COALESCE(u.company_id, 1) WHERE u.company_id IS NOT NULL');
            }
            if (Schema::hasTable('customers') && Schema::hasTable('target_market_logs')) {
                DB::statement('UPDATE target_market_logs tml JOIN customers c ON c.id = tml.customer_id SET tml.company_id = COALESCE(c.company_id, 1) WHERE c.company_id IS NOT NULL');
            }
            if (Schema::hasTable('areas') && Schema::hasTable('profit_sharing_partnerships')) {
                DB::statement('UPDATE profit_sharing_partnerships psp JOIN areas a ON a.id = psp.area_id SET psp.company_id = COALESCE(a.company_id, 1) WHERE a.company_id IS NOT NULL');
            }
            if (Schema::hasTable('profit_sharing_partnerships') && Schema::hasTable('profit_sharing_settlements')) {
                DB::statement('UPDATE profit_sharing_settlements pss JOIN profit_sharing_partnerships psp ON psp.id = pss.partnership_id SET pss.company_id = COALESCE(psp.company_id, 1) WHERE psp.company_id IS NOT NULL');
            }
            if (Schema::hasTable('areas') && Schema::hasTable('customer_socialization_visits')) {
                DB::statement('UPDATE customer_socialization_visits csv JOIN areas a ON a.id = csv.area_id SET csv.company_id = COALESCE(a.company_id, 1) WHERE a.company_id IS NOT NULL');
            }
            if (Schema::hasTable('areas') && Schema::hasTable('infrastructure_work_orders')) {
                DB::statement('UPDATE infrastructure_work_orders iwo JOIN areas a ON a.id = iwo.area_id SET iwo.company_id = COALESCE(a.company_id, 1) WHERE a.company_id IS NOT NULL');
            }
        } catch (\Throwable $e) {
            // Non-MySQL grammar fallback (mis. SQLite di unit test sudah memakai default 1)
        }
    }

    public function down(): void
    {
        $tables = [
            'wa_campaigns',
            'wa_logs',
            'field_duties',
            'target_market_programs',
            'target_market_logs',
            'profit_sharing_schemes',
            'profit_sharing_partnerships',
            'profit_sharing_settlements',
            'customer_socialization_visits',
            'infrastructure_work_orders',
            'reseller_balance_requests',
            'reseller_transactions',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('company_id');
                });
            }
        }
    }
};
