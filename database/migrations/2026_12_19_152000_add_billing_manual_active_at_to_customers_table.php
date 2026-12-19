<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'billing_manual_active_at')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->timestamp('billing_manual_active_at')->nullable()->after('billing_isolated_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'billing_manual_active_at')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('billing_manual_active_at');
            });
        }
    }
};
