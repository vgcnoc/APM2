<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payments')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')->nullable()->after('collected_by');
            }
            if (!Schema::hasColumn('payments', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
        });

        try {
            Schema::table('payments', function (Blueprint $table) {
                $table->index('verified_by', 'idx_payments_verified_by');
            });
        } catch (\Throwable $e) {
            // Index already exists
        }

        // Backfill 1 (Presisi): Ambil akun validator langsung dari audit_logs untuk setoran yang disetujui melalui Pelunasan
        if (Schema::hasTable('audit_logs')) {
            $approvalLogs = DB::table('audit_logs')
                ->whereIn('entity_type', ['Payment', 'App\\Models\\Payment'])
                ->whereIn('action', ['Setujui Pelunasan Kasbon Reseller', 'approve_customer_settlement'])
                ->whereNotNull('entity_id')
                ->whereNotNull('user_id')
                ->orderByDesc('id')
                ->get(['entity_id', 'user_id', 'created_at']);

            $seen = [];
            foreach ($approvalLogs as $log) {
                $pid = (int) $log->entity_id;
                if (isset($seen[$pid])) {
                    continue;
                }
                $seen[$pid] = true;
                DB::table('payments')
                    ->where('id', $pid)
                    ->where('status', 'verified')
                    ->whereNull('verified_by')
                    ->update([
                        'verified_by' => (int) $log->user_id,
                        'verified_at' => $log->created_at,
                    ]);
            }
        }

        // Backfill 2 (Pembayaran Langsung di Kantor / Kasir):
        // Baris yang sejak dibuat langsung berstatus `verified` (created_at == updated_at dalam <= 2 detik)
        // dan bukan payment_gateway -> pelaku pelunasan langsung adalah `collected_by`.
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("
                UPDATE payments
                SET verified_by = collected_by,
                    verified_at = COALESCE(verified_at, created_at)
                WHERE status = 'verified'
                  AND verified_by IS NULL
                  AND collected_by IS NOT NULL
                  AND COALESCE(payment_method, '') != 'payment_gateway'
                  AND ABS(TIMESTAMPDIFF(SECOND, created_at, updated_at)) <= 2
            ");
        } else {
            DB::table('payments')
                ->where('status', 'verified')
                ->whereNull('verified_by')
                ->whereNotNull('collected_by')
                ->where('payment_method', '!=', 'payment_gateway')
                ->whereColumn('created_at', 'updated_at')
                ->update([
                    'verified_by' => DB::raw('collected_by'),
                    'verified_at' => DB::raw('created_at'),
                ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('payments')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            try {
                $table->dropIndex('idx_payments_verified_by');
            } catch (\Throwable $e) {
                // ignore
            }
            foreach (['verified_at', 'verified_by'] as $col) {
                if (Schema::hasColumn('payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
