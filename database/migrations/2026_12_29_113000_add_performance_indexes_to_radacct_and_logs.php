<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addIndexIfMissing('radacct', 'radacct_stop_update_idx', ['acctstoptime', 'acctupdatetime'], 'radius');
        $this->addIndexIfMissing('radacct', 'radacct_user_stop_idx', ['username', 'acctstoptime'], 'radius');
        $this->addIndexIfMissing('audit_logs', 'audit_logs_entity_action_created_idx', ['entity_type', 'entity_id', 'action', 'created_at']);
    }

    public function down(): void
    {
        $this->dropIndexIfExists('radacct', 'radacct_stop_update_idx', 'radius');
        $this->dropIndexIfExists('radacct', 'radacct_user_stop_idx', 'radius');
        $this->dropIndexIfExists('audit_logs', 'audit_logs_entity_action_created_idx');
    }

    private function addIndexIfMissing(string $table, string $indexName, array $columns, ?string $connection = null): void
    {
        try {
            $schema = $connection ? Schema::connection($connection) : Schema::connection(config('database.default'));
            if (!$schema->hasTable($table)) {
                return;
            }
            foreach ($columns as $col) {
                if (!$schema->hasColumn($table, $col)) {
                    return;
                }
            }

            $conn = DB::connection($connection ?: config('database.default'));
            if ($conn->getDriverName() === 'mysql' || $conn->getDriverName() === 'mariadb') {
                $dbName = $conn->getDatabaseName();
                $exists = $conn->selectOne(
                    'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
                    [$dbName, $table, $indexName]
                );
                if ($exists) {
                    return;
                }
            }

            $schema->table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                $blueprint->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            // Jangan gagalkan migrasi jika index sudah ada atau koneksi radius non-aktif di dev
        }
    }

    private function dropIndexIfExists(string $table, string $indexName, ?string $connection = null): void
    {
        try {
            $schema = $connection ? Schema::connection($connection) : Schema::connection(config('database.default'));
            if (!$schema->hasTable($table)) {
                return;
            }
            $schema->table($table, function (Blueprint $blueprint) use ($indexName) {
                $blueprint->dropIndex($indexName);
            });
        } catch (\Throwable $e) {
        }
    }
};
