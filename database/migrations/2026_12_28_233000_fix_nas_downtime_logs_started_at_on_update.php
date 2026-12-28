<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nas_downtime_logs')) {
            return;
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // Hapus perilaku ON UPDATE current_timestamp() pada kolom started_at yang sebelumnya
            // membuat started_at ikut ter-reset ke NOW() setiap kali duration_seconds di-update.
            DB::statement('ALTER TABLE `nas_downtime_logs` MODIFY COLUMN `started_at` TIMESTAMP NULL DEFAULT NULL');

            // Pulihkan started_at yang terlanjur bergeser maju agar kembali ke waktu mulai asli (created_at)
            // dan hitung ulang duration_seconds agar akurat.
            DB::statement(
                'UPDATE `nas_downtime_logs` '
                . 'SET `started_at` = `created_at`, '
                . '`duration_seconds` = GREATEST(0, TIMESTAMPDIFF(SECOND, `created_at`, COALESCE(`ended_at`, NOW()))) '
                . 'WHERE `created_at` IS NOT NULL AND (`started_at` IS NULL OR `started_at` > `created_at`)'
            );
        }
    }

    public function down(): void
    {
        // Sengaja tidak mengembalikan ON UPDATE current_timestamp() karena itu bug skema.
    }
};
