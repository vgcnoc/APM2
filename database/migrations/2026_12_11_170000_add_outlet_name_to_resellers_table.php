<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resellers') && !Schema::hasColumn('resellers', 'outlet_name')) {
            Schema::table('resellers', function (Blueprint $table) {
                $table->string('outlet_name', 120)->nullable()->after('user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('resellers') && Schema::hasColumn('resellers', 'outlet_name')) {
            Schema::table('resellers', function (Blueprint $table) {
                $table->dropColumn('outlet_name');
            });
        }
    }
};
