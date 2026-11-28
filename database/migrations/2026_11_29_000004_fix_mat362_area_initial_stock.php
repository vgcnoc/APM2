<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\MaterialStock;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            // Sinkronkan initial_stock Area 2 (BC 1) untuk Material 362 (ONT H609E Batch 16/11/2026)
            // agar sesuai murni dengan total PO Area 2 (PO-20261120-005: 1 pcs + PO-20261122-014: 2 pcs = 3 pcs)
            $ms362Area2 = MaterialStock::where('material_id', 362)->where('area_id', 2)->first();
            if ($ms362Area2 && (float) $ms362Area2->initial_stock > 3.0) {
                $ms362Area2->initial_stock = 3.00;
                $ms362Area2->save();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op
    }
};
