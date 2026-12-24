<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('master_fees') && !Schema::hasColumn('master_fees', 'payout_mode')) {
            Schema::table('master_fees', function (Blueprint $table) {
                $table->string('payout_mode', 20)->default('payroll')->after('mode');
            });
        }

        if (Schema::hasTable('incentives')) {
            Schema::table('incentives', function (Blueprint $table) {
                if (!Schema::hasColumn('incentives', 'payout_mode')) {
                    $table->string('payout_mode', 20)->default('payroll')->after('status');
                }
                if (!Schema::hasColumn('incentives', 'expense_id')) {
                    $table->unsignedBigInteger('expense_id')->nullable()->after('payroll_id');
                    $table->index('expense_id', 'incentives_expense_id_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('incentives')) {
            Schema::table('incentives', function (Blueprint $table) {
                if (Schema::hasColumn('incentives', 'expense_id')) {
                    $table->dropIndex('incentives_expense_id_idx');
                    $table->dropColumn('expense_id');
                }
                if (Schema::hasColumn('incentives', 'payout_mode')) {
                    $table->dropColumn('payout_mode');
                }
            });
        }

        if (Schema::hasTable('master_fees') && Schema::hasColumn('master_fees', 'payout_mode')) {
            Schema::table('master_fees', function (Blueprint $table) {
                $table->dropColumn('payout_mode');
            });
        }
    }
};
