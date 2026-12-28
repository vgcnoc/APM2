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
            if (!Schema::hasColumn('invoices', 'wa_paid_notified_at')) {
                $table->timestamp('wa_paid_notified_at')->nullable()->after('wa_invoice_last_error');
                $table->index(['company_id', 'status', 'wa_paid_notified_at'], 'invoices_wa_paid_lookup_idx');
            }
            if (!Schema::hasColumn('invoices', 'wa_paid_attempts')) {
                $table->unsignedTinyInteger('wa_paid_attempts')->default(0)->after('wa_paid_notified_at');
            }
            if (!Schema::hasColumn('invoices', 'wa_paid_last_error')) {
                $table->string('wa_paid_last_error', 255)->nullable()->after('wa_paid_attempts');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'wa_paid_notified_at')) {
                $table->dropIndex('invoices_wa_paid_lookup_idx');
                $table->dropColumn('wa_paid_notified_at');
            }
            if (Schema::hasColumn('invoices', 'wa_paid_attempts')) {
                $table->dropColumn('wa_paid_attempts');
            }
            if (Schema::hasColumn('invoices', 'wa_paid_last_error')) {
                $table->dropColumn('wa_paid_last_error');
            }
        });
    }
};
