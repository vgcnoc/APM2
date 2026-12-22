<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('consignment_settlements')) {
            return;
        }

        Schema::table('consignment_settlements', function (Blueprint $table) {
            if (!Schema::hasColumn('consignment_settlements', 'status')) {
                $table->string('status', 24)->default('verified')->after('payment_channel');
            }
            if (!Schema::hasColumn('consignment_settlements', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('settled_by');
            }
            if (!Schema::hasColumn('consignment_settlements', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')->nullable()->after('verified_at');
            }
            if (!Schema::hasColumn('consignment_settlements', 'allocations')) {
                $table->json('allocations')->nullable()->after('remaining_after');
            }
        });

        try {
            Schema::table('consignment_settlements', function (Blueprint $table) {
                $table->index(['status', 'settled_at'], 'idx_cs_status_settled');
                $table->index('verified_by', 'idx_cs_verified_by');
            });
        } catch (\Throwable $e) {
            // Index already exists
        }

        // Backfill catatan lama yang sudah langsung terverifikasi sebelumnya
        DB::table('consignment_settlements')
            ->where('status', 'verified')
            ->whereNull('verified_at')
            ->update([
                'verified_at' => DB::raw('settled_at'),
                'verified_by' => DB::raw('settled_by'),
            ]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('consignment_settlements')) {
            return;
        }

        Schema::table('consignment_settlements', function (Blueprint $table) {
            foreach (['idx_cs_status_settled', 'idx_cs_verified_by'] as $idx) {
                try {
                    $table->dropIndex($idx);
                } catch (\Throwable $e) {
                    // ignore
                }
            }
            foreach (['allocations', 'verified_by', 'verified_at', 'status'] as $col) {
                if (Schema::hasColumn('consignment_settlements', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
