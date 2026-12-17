<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('resellers', 'allowed_voucher_profile_ids')) {
            Schema::table('resellers', function (Blueprint $table) {
                $table->json('allowed_voucher_profile_ids')->nullable()->after('can_pay_bills');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('resellers', 'allowed_voucher_profile_ids')) {
            Schema::table('resellers', function (Blueprint $table) {
                $table->dropColumn('allowed_voucher_profile_ids');
            });
        }
    }
};
