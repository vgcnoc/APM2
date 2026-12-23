<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->string('noc_protocol', 8)->default('api');
            $table->unsignedSmallInteger('snmp_port')->default(161);
            $table->string('snmp_username', 64)->nullable();
            $table->string('snmp_auth_protocol', 8)->default('SHA256');
            $table->text('snmp_auth_password')->nullable();
            $table->text('snmp_priv_password')->nullable();
            $table->string('snmp_interface', 128)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('routers', fn (Blueprint $table) => $table->dropColumn([
            'noc_protocol', 'snmp_port', 'snmp_username', 'snmp_auth_protocol',
            'snmp_auth_password', 'snmp_priv_password', 'snmp_interface',
        ]));
    }
};
