<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internet_packages', function (Blueprint $table) {
            // Existing packages stay private until an operator explicitly publishes them.
            $table->boolean('is_public')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('internet_packages', fn (Blueprint $table) => $table->dropColumn('is_public'));
    }
};
