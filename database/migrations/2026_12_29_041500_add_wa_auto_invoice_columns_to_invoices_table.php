<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'wa_invoice_sent_at')) {
                $table->timestamp('wa_invoice_sent_at')->nullable()->after('issued_date');
                $table->index(['company_id', 'issued_date', 'wa_invoice_sent_at'], 'invoices_wa_auto_lookup_idx');
            }
            if (!Schema::hasColumn('invoices', 'wa_invoice_attempts')) {
                $table->unsignedTinyInteger('wa_invoice_attempts')->default(0)->after('wa_invoice_sent_at');
            }
            if (!Schema::hasColumn('invoices', 'wa_invoice_last_error')) {
                $table->string('wa_invoice_last_error', 255)->nullable()->after('wa_invoice_attempts');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'wa_invoice_sent_at')) {
                $table->dropIndex('invoices_wa_auto_lookup_idx');
                $table->dropColumn('wa_invoice_sent_at');
            }
            if (Schema::hasColumn('invoices', 'wa_invoice_attempts')) {
                $table->dropColumn('wa_invoice_attempts');
            }
            if (Schema::hasColumn('invoices', 'wa_invoice_last_error')) {
                $table->dropColumn('wa_invoice_last_error');
            }
        });
    }
};
