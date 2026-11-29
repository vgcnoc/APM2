<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Tambahkan kolom Shift Kerja & Pola Jadwal Kerja (Roster) pada tabel employee_mutations.
     */
    public function up(): void
    {
        if (Schema::hasTable('employee_mutations')) {
            Schema::table('employee_mutations', function (Blueprint $table) {
                if (!Schema::hasColumn('employee_mutations', 'old_shift_id')) {
                    $table->unsignedBigInteger('old_shift_id')->nullable()->after('old_user_is_active');
                }
                if (!Schema::hasColumn('employee_mutations', 'old_shift_name')) {
                    $table->string('old_shift_name')->nullable()->after('old_shift_id');
                }
                if (!Schema::hasColumn('employee_mutations', 'new_shift_id')) {
                    $table->unsignedBigInteger('new_shift_id')->nullable()->after('new_user_is_active');
                }
                if (!Schema::hasColumn('employee_mutations', 'new_shift_name')) {
                    $table->string('new_shift_name')->nullable()->after('new_shift_id');
                }
                if (!Schema::hasColumn('employee_mutations', 'work_schedule_pattern')) {
                    $table->string('work_schedule_pattern', 40)->nullable()->default('weekly_6_1')->after('new_shift_name');
                }
                if (!Schema::hasColumn('employee_mutations', 'work_days')) {
                    $table->json('work_days')->nullable()->after('work_schedule_pattern');
                }
                if (!Schema::hasColumn('employee_mutations', 'off_days')) {
                    $table->json('off_days')->nullable()->after('work_days');
                }
                if (!Schema::hasColumn('employee_mutations', 'work_schedule_label')) {
                    $table->string('work_schedule_label')->nullable()->after('off_days');
                }
                if (!Schema::hasColumn('employee_mutations', 'sync_work_schedule')) {
                    $table->boolean('sync_work_schedule')->default(true)->after('work_schedule_label');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('employee_mutations')) {
            Schema::table('employee_mutations', function (Blueprint $table) {
                $cols = array_filter([
                    'old_shift_id',
                    'old_shift_name',
                    'new_shift_id',
                    'new_shift_name',
                    'work_schedule_pattern',
                    'work_days',
                    'off_days',
                    'work_schedule_label',
                    'sync_work_schedule',
                ], fn($c) => Schema::hasColumn('employee_mutations', $c));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
