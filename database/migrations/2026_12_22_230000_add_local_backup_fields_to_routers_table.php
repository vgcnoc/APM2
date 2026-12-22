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
                if (!Schema::hasColumn('routers', 'local_backup_enabled')) {
                    $table->boolean('local_backup_enabled')->default(false)->after('pic_id');
                }
                if (!Schema::hasColumn('routers', 'local_backup_mode')) {
                    $table->string('local_backup_mode', 24)->default('standby')->after('local_backup_enabled');
                }
                if (!Schema::hasColumn('routers', 'local_backup_auto_failover')) {
                    $table->boolean('local_backup_auto_failover')->default(true)->after('local_backup_mode');
                }
                if (!Schema::hasColumn('routers', 'local_backup_last_synced_at')) {
                    $table->timestamp('local_backup_last_synced_at')->nullable()->after('local_backup_auto_failover');
                }
                if (!Schema::hasColumn('routers', 'local_backup_last_count')) {
                    $table->unsignedInteger('local_backup_last_count')->default(0)->after('local_backup_last_synced_at');
                }
                if (!Schema::hasColumn('routers', 'local_backup_last_error')) {
                    $table->text('local_backup_last_error')->nullable()->after('local_backup_last_count');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('routers')) {
            Schema::table('routers', function (Blueprint $table) {
                foreach ([
                    'local_backup_last_error',
                    'local_backup_last_count',
                    'local_backup_last_synced_at',
                    'local_backup_auto_failover',
                    'local_backup_mode',
                    'local_backup_enabled',
                ] as $col) {
                    if (Schema::hasColumn('routers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
