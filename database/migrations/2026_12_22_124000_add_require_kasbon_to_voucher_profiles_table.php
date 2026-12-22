<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voucher_profiles') && !Schema::hasColumn('voucher_profiles', 'require_kasbon')) {
            Schema::table('voucher_profiles', function (Blueprint $table) {
                $table->boolean('require_kasbon')->default(false)->after('is_public_hotspot');
            });
        }

        // Aktifkan otomatis untuk profil paket "30 DAYS" yang sudah ada
        if (Schema::hasTable('voucher_profiles') && Schema::hasColumn('voucher_profiles', 'require_kasbon')) {
            DB::table('voucher_profiles')
                ->whereRaw('LOWER(TRIM(name)) = ?', ['30 days'])
                ->where('is_customer_free', false)
                ->update(['require_kasbon' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('voucher_profiles') && Schema::hasColumn('voucher_profiles', 'require_kasbon')) {
            Schema::table('voucher_profiles', function (Blueprint $table) {
                $table->dropColumn('require_kasbon');
            });
        }
    }
};
