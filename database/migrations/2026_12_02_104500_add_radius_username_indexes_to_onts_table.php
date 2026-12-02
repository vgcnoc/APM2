<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onts', function (Blueprint $table) {
            if (!Schema::hasIndex('onts', 'onts_pppoe_user_idx')) {
                $table->index('pppoe_user', 'onts_pppoe_user_idx');
            }
            if (!Schema::hasIndex('onts', 'onts_hotspot_user_idx')) {
                $table->index('hotspot_user', 'onts_hotspot_user_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('onts', function (Blueprint $table) {
            if (Schema::hasIndex('onts', 'onts_pppoe_user_idx')) {
                $table->dropIndex('onts_pppoe_user_idx');
            }
            if (Schema::hasIndex('onts', 'onts_hotspot_user_idx')) {
                $table->dropIndex('onts_hotspot_user_idx');
            }
        });
    }
};
