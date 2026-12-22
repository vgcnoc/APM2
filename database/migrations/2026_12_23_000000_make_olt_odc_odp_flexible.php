<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('odcs')) {
            if (DB::getDriverName() === 'mysql') {
                $fks = DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'odcs' AND COLUMN_NAME = 'olt_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
                foreach ($fks as $fk) {
                    DB::statement("ALTER TABLE `odcs` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                }
                DB::statement('ALTER TABLE `odcs` MODIFY `olt_id` BIGINT UNSIGNED NULL');
                DB::statement('ALTER TABLE `odcs` ADD CONSTRAINT `odcs_olt_id_foreign` FOREIGN KEY (`olt_id`) REFERENCES `olts`(`id`) ON DELETE SET NULL');

                if (Schema::hasColumn('odcs', 'area_id')) {
                    DB::statement('ALTER TABLE `odcs` MODIFY `area_id` BIGINT UNSIGNED NULL');
                }
            } else {
                Schema::table('odcs', function (Blueprint $table) {
                    $table->unsignedBigInteger('olt_id')->nullable()->change();
                    if (Schema::hasColumn('odcs', 'area_id')) {
                        $table->unsignedBigInteger('area_id')->nullable()->change();
                    }
                });
            }
        }

        if (Schema::hasTable('odps')) {
            Schema::table('odps', function (Blueprint $table) {
                if (!Schema::hasColumn('odps', 'olt_id')) {
                    $table->foreignId('olt_id')->nullable()->after('odc_id')->constrained('olts')->nullOnDelete();
                    $table->index('olt_id');
                }
                if (!Schema::hasColumn('odps', 'pon_port')) {
                    $table->integer('pon_port')->nullable()->after('olt_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('odps')) {
            Schema::table('odps', function (Blueprint $table) {
                if (Schema::hasColumn('odps', 'olt_id')) {
                    $table->dropForeign(['olt_id']);
                    $table->dropColumn('olt_id');
                }
                if (Schema::hasColumn('odps', 'pon_port')) {
                    $table->dropColumn('pon_port');
                }
            });
        }
    }
};
