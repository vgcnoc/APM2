<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('routers')) {
            Schema::table('routers', function (Blueprint $table) {
                if (!Schema::hasColumn('routers', 'local_backup_hotspot_enabled')) {
                    $table->boolean('local_backup_hotspot_enabled')->default(true)->after('local_backup_enabled');
                }
                if (!Schema::hasColumn('routers', 'local_backup_hotspot_vouchers')) {
                    $table->boolean('local_backup_hotspot_vouchers')->default(true)->after('local_backup_hotspot_enabled');
                }
                if (!Schema::hasColumn('routers', 'local_backup_hotspot_count')) {
                    $table->unsignedInteger('local_backup_hotspot_count')->default(0)->after('local_backup_last_count');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('routers')) {
            Schema::table('routers', function (Blueprint $table) {
                foreach ([
                    'local_backup_hotspot_count',
                    'local_backup_hotspot_vouchers',
                    'local_backup_hotspot_enabled',
                ] as $col) {
                    if (Schema::hasColumn('routers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
