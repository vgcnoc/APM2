<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && !Schema::hasColumn('employees', 'attendance_required')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->boolean('attendance_required')->default(true)->after('allowed_attendance_areas');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'attendance_required')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('attendance_required');
            });
        }
    }
};
