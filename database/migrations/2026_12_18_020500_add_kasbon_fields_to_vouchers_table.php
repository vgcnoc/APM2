<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            if (!Schema::hasColumn('vouchers', 'kasbon_due_date')) {
                $table->date('kasbon_due_date')->nullable()->after('payment_method');
            }
            if (!Schema::hasColumn('vouchers', 'kasbon_paid_at')) {
                $table->timestamp('kasbon_paid_at')->nullable()->after('kasbon_due_date');
            }
            if (!Schema::hasColumn('vouchers', 'kasbon_invoice_id')) {
                $table->unsignedBigInteger('kasbon_invoice_id')->nullable()->after('kasbon_paid_at');
                $table->index('kasbon_invoice_id');
            }
            if (!Schema::hasColumn('vouchers', 'kasbon_notes')) {
                $table->string('kasbon_notes', 255)->nullable()->after('kasbon_invoice_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            foreach (['kasbon_notes', 'kasbon_invoice_id', 'kasbon_paid_at', 'kasbon_due_date'] as $col) {
                if (Schema::hasColumn('vouchers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
