<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payments') || !Schema::hasColumn('payments', 'payment_channel')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE payments MODIFY payment_channel VARCHAR(150) NULL');
        } else {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('payment_channel', 150)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // No-op agar data payment_channel yang sudah >50 karakter tidak terpotong
    }
};
