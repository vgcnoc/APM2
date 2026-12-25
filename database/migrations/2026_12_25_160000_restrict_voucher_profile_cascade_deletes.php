<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->restrictForeignKey('vouchers', 'voucher_profile_id', 'voucher_profiles');
        $this->restrictForeignKey('hotspot_voucher_orders', 'voucher_profile_id', 'voucher_profiles');
    }

    public function down(): void
    {
        $this->cascadeForeignKey('vouchers', 'voucher_profile_id', 'voucher_profiles');
        $this->cascadeForeignKey('hotspot_voucher_orders', 'voucher_profile_id', 'voucher_profiles');
    }

    private function restrictForeignKey(string $tableName, string $column, string $referencedTable): void
    {
        $this->replaceForeignKey($tableName, $column, $referencedTable, 'restrict');
    }

    private function cascadeForeignKey(string $tableName, string $column, string $referencedTable): void
    {
        $this->replaceForeignKey($tableName, $column, $referencedTable, 'cascade');
    }

    private function replaceForeignKey(string $tableName, string $column, string $referencedTable, string $onDelete): void
    {
        if (!Schema::hasTable($tableName) || !Schema::hasTable($referencedTable) || !Schema::hasColumn($tableName, $column)) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $dbName = DB::getDatabaseName();
            $constraints = DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('TABLE_SCHEMA', $dbName)
                ->where('TABLE_NAME', $tableName)
                ->where('COLUMN_NAME', $column)
                ->where('REFERENCED_TABLE_NAME', $referencedTable)
                ->pluck('CONSTRAINT_NAME')
                ->all();

            foreach ($constraints as $constraintName) {
                if (is_string($constraintName) && $constraintName !== '') {
                    DB::statement(sprintf('ALTER TABLE `%s` DROP FOREIGN KEY `%s`', $tableName, $constraintName));
                }
            }

            $newName = "{$tableName}_{$column}_foreign";
            $action = strtoupper($onDelete);
            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`id`) ON DELETE %s',
                $tableName,
                $newName,
                $column,
                $referencedTable,
                $action
            ));

            return;
        }

        try {
            Schema::table($tableName, function (Blueprint $table) use ($column) {
                $table->dropForeign([$column]);
            });
        } catch (\Throwable $e) {
            // Foreign key may not exist in lightweight SQLite test schemas
        }

        Schema::table($tableName, function (Blueprint $table) use ($column, $referencedTable, $onDelete) {
            $fk = $table->foreign($column)->references('id')->on($referencedTable);
            if ($onDelete === 'cascade') {
                $fk->cascadeOnDelete();
            } else {
                $fk->restrictOnDelete();
            }
        });
    }
};
