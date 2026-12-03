<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function addIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return;
            }
        }
        $existing = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);
        if (!empty($existing)) {
            return;
        }
        $colsSql = implode(', ', array_map(fn ($c) => "`{$c}`", $columns));
        DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$colsSql})");
    }

    public function up(): void
    {
        $this->addIndexIfMissing('audit_logs', 'audit_logs_action_created_idx', ['action', 'created_at']);
        $this->addIndexIfMissing('material_transactions', 'mat_trx_type_status_date_idx', ['type', 'status', 'date']);
        $this->addIndexIfMissing('material_transactions', 'mat_trx_company_date_idx', ['company_id', 'date']);
        $this->addIndexIfMissing('incentives', 'incentives_user_status_date_idx', ['user_id', 'status', 'incentive_date']);
        $this->addIndexIfMissing('incentives', 'incentives_payroll_status_idx', ['payroll_id', 'status']);
        $this->addIndexIfMissing('customers', 'customers_company_status_idx', ['company_id', 'status']);
        $this->addIndexIfMissing('customers', 'customers_company_svc_status_idx', ['company_id', 'service_status', 'status']);
        $this->addIndexIfMissing('invoices', 'invoices_company_reseller_status_idx', ['company_id', 'is_reseller_balance', 'status']);
        $this->addIndexIfMissing('invoices', 'invoices_company_period_idx', ['company_id', 'period_year', 'period_month']);
        $this->addIndexIfMissing('vouchers', 'vouchers_company_status_idx', ['company_id', 'status']);
        $this->addIndexIfMissing('employees', 'employees_company_email_idx', ['company_id', 'email']);
        $this->addIndexIfMissing('attendances', 'attendances_company_date_idx', ['company_id', 'date']);
        $this->addIndexIfMissing('work_schedules', 'work_schedules_company_date_idx', ['company_id', 'date']);
    }

    public function down(): void
    {
        // Non-destructive index migration
    }
};
