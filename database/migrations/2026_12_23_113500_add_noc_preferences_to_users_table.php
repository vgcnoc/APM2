<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'noc_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('noc_preferences')->nullable()->after('accessible_areas');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'noc_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('noc_preferences');
            });
        }
    }
};
