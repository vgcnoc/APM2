<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'portal_affiliate_enabled')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->boolean('portal_affiliate_enabled')->default(true)->after('service_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'portal_affiliate_enabled')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('portal_affiliate_enabled');
            });
        }
    }
};
