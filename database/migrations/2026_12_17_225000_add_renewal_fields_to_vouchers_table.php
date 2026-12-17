<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            if (!Schema::hasColumn('vouchers', 'renewed_from_id')) {
                $table->foreignId('renewed_from_id')
                    ->nullable()
                    ->after('reseller_id')
                    ->constrained('vouchers')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('vouchers', 'is_renewal_archive')) {
                $table->boolean('is_renewal_archive')
                    ->default(false)
                    ->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('vouchers', 'is_renewal_archive')) {
                $table->dropColumn('is_renewal_archive');
            }
            if (Schema::hasColumn('vouchers', 'renewed_from_id')) {
                $table->dropForeign(['renewed_from_id']);
                $table->dropColumn('renewed_from_id');
            }
        });
    }
};
