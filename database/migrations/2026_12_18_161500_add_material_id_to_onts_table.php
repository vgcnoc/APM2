<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('onts', 'material_id')) {
            Schema::table('onts', function (Blueprint $table) {
                $table->unsignedBigInteger('material_id')->nullable()->after('material_transaction_item_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('onts', 'material_id')) {
            Schema::table('onts', function (Blueprint $table) {
                $table->dropIndex(['material_id']);
                $table->dropColumn('material_id');
            });
        }
    }
};
