<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'prorata_formula')) {
                $table->string('prorata_formula', 32)->nullable()->after('billing_day');
            }
            if (!Schema::hasColumn('customers', 'isolate_mode')) {
                $table->string('isolate_mode', 20)->nullable()->after('prorata_formula');
            }
            if (!Schema::hasColumn('customers', 'isolate_days')) {
                $table->unsignedTinyInteger('isolate_days')->nullable()->after('isolate_mode');
            }
            if (!Schema::hasColumn('customers', 'isolate_day')) {
                $table->unsignedTinyInteger('isolate_day')->nullable()->after('isolate_days');
            }
            if (!Schema::hasColumn('customers', 'isolate_time')) {
                $table->string('isolate_time', 5)->nullable()->after('isolate_day');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $drop = array_values(array_filter([
                'prorata_formula',
                'isolate_mode',
                'isolate_days',
                'isolate_day',
                'isolate_time',
            ], fn (string $col) => Schema::hasColumn('customers', $col)));

            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
