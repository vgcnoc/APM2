<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'original_amount')) {
                    $table->unsignedBigInteger('original_amount')->nullable()->after('amount');
                }
                if (!Schema::hasColumn('invoices', 'discount_amount')) {
                    $table->unsignedBigInteger('discount_amount')->default(0)->after('original_amount');
                }
                if (!Schema::hasColumn('invoices', 'discount_reason')) {
                    $table->string('discount_reason', 255)->nullable()->after('discount_amount');
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (!Schema::hasColumn('payments', 'discount_amount')) {
                    $table->unsignedBigInteger('discount_amount')->default(0)->after('amount');
                }
                if (!Schema::hasColumn('payments', 'discount_reason')) {
                    $table->string('discount_reason', 255)->nullable()->after('discount_amount');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['discount_reason', 'discount_amount', 'original_amount'],
                    fn ($col) => Schema::hasColumn('invoices', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['discount_reason', 'discount_amount'],
                    fn ($col) => Schema::hasColumn('payments', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
