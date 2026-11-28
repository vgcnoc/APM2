<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\Material;
use App\Models\MaterialStock;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            // 1. Rekonsiliasi stok buffer Gudang Pusat untuk seluruh produk katalog master
            $catalogMaterials = Material::catalogProducts()->get();

            foreach ($catalogMaterials as $mat) {
                // Total stok yang pernah dialokasikan / didistribusikan ke area cabang
                $allocatedToBranches = (float) MaterialStock::where('material_id', $mat->id)->sum('initial_stock');
                $initialCentral = (float) ($mat->initial_stock ?? 0);

                if ($initialCentral < $allocatedToBranches) {
                    $initialCentral = $allocatedToBranches;
                    $mat->initial_stock = $initialCentral;
                }

                // Sisa stok riil yang masih tersimpan di buffer Gudang Pusat
                $remainingCentralStock = max(0.0, $initialCentral - $allocatedToBranches);
                $mat->stock = $remainingCentralStock;
                $mat->is_catalog = true;
                $mat->is_migration = false;
                $mat->is_active = true;
                $mat->recalcUnitTotals()->save();
            }

            // 2. Koreksi Material 368 (ONT ZTE F670L) di Area BC 1 (Area ID 2)
            // Awal 2 unit, 1 terpasang di pelanggan PTEGA56216FC, sisa fisik riil di gudang BC 1 adalah 1 unit.
            $mat368 = Material::find(368);
            if ($mat368) {
                $stock368 = MaterialStock::where('material_id', 368)->where('area_id', 2)->first();
                if ($stock368) {
                    $stock368->stock = 1.00;
                    $stock368->initial_stock = 2.00;
                    $stock368->save();
                }
                $mat368->stock = 1.00;
                $mat368->initial_stock = 2.00;
                $mat368->save();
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
