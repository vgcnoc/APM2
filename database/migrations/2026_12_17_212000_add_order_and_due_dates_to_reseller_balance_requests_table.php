<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reseller_balance_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('reseller_balance_requests', 'order_date')) {
                $table->date('order_date')->nullable()->after('payment_method');
            }
            if (!Schema::hasColumn('reseller_balance_requests', 'due_date')) {
                $table->date('due_date')->nullable()->after('order_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reseller_balance_requests', function (Blueprint $table) {
            if (Schema::hasColumn('reseller_balance_requests', 'due_date')) {
                $table->dropColumn('due_date');
            }
            if (Schema::hasColumn('reseller_balance_requests', 'order_date')) {
                $table->dropColumn('order_date');
            }
        });
    }
};
