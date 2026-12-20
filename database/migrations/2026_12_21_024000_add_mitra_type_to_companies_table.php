<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies') && !Schema::hasColumn('companies', 'mitra_type')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->string('mitra_type', 40)->nullable()->index()->after('is_holding');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'mitra_type')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropIndex(['mitra_type']);
                $table->dropColumn('mitra_type');
            });
        }
    }
};
