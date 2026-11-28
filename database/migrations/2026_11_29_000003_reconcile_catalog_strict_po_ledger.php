<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\Area;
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
            $areas = Area::all();

            // 1. Pulihkan 3 produk katalog asli yang sebelumnya salah terarsipkan oleh migrasi 2026_11_26_000007
            // (karena pola nama '(batch' / '-SNW' padahal memiliki sisa stok Gudang Pusat yang valid dari PO).
            $restoredCatalogIds = [
                337, // Join Closure 4c -SNW (Awal 6, PO 1 -> Sisa 5 pcs)
                341, // Frecon 100m (Batch 9/11/2026) (Awal 1000m, PO 100m -> Sisa 900m / 9 Roll)
                342, // Frecon 150m (Batch 9/11/2026) (Awal 750m, PO 150m -> Sisa 600m / 4 Roll)
            ];

            foreach ($restoredCatalogIds as $matId) {
                $mat = Material::find($matId);
                if (!$mat) {
                    continue;
                }

                $mat->is_active = true;
                $mat->is_catalog = true;
                $mat->is_migration = false;
                $mat->save();

                // Pastikan seluruh area aktif memiliki baris material_stocks
                foreach ($areas as $area) {
                    MaterialStock::firstOrCreate(
                        ['material_id' => $mat->id, 'area_id' => $area->id],
                        ['stock' => 0, 'initial_stock' => 0]
                    );
                }
            }

            // 2. Backfill harga modal ONT H609E (Non Adaptor) (Batch 16/11/2026) (ID 362) jika masih 0
            // berdasarkan harga resmi PO (Rp 122.000/pcs)
            $mat362 = Material::find(362);
            if ($mat362 && (float) ($mat362->price_per_unit ?? 0) <= 0) {
                $latestPoPrice = DB::table('material_transaction_items as mti')
                    ->join('material_transactions as mt', 'mt.id', '=', 'mti.material_transaction_id')
                    ->where('mti.material_id', 362)
                    ->where('mt.type', 'in')
                    ->where('mt.status', 'approved')
                    ->where('mti.price_per_unit', '>', 0)
                    ->orderByDesc('mt.id')
                    ->value('mti.price_per_unit');

                if ($latestPoPrice && (float) $latestPoPrice > 0) {
                    $mat362->price_per_unit = (float) $latestPoPrice;
                    $mat362->save();
                }
            }

            // 3. Rekonsiliasi eksak seluruh produk Katalog Produk (Gudang Pusat) MURNI berbasis Order Toko (PO):
            // Sisa Stok Gudang Pusat = Stok Awal Katalog - Total Kuantitas PO Approved (tanpa perkiraan/tebak-tebakan)
            $catalogMaterials = Material::catalogProducts()->get();

            foreach ($catalogMaterials as $mat) {
                $totalOrderedPo = (float) DB::table('material_transaction_items as mti')
                    ->join('material_transactions as mt', 'mt.id', '=', 'mti.material_transaction_id')
                    ->where('mti.material_id', $mat->id)
                    ->where('mt.type', 'in')
                    ->where('mt.status', 'approved')
                    ->where(function ($q) {
                        $q->where('mt.purpose', 'Pembelian Toko / Supplier')
                          ->orWhere('mt.transaction_number', 'like', 'PO-%');
                    })
                    ->sum('mti.quantity');

                $initialCentral = (float) ($mat->initial_stock ?? 0);
                if ($initialCentral < $totalOrderedPo) {
                    $initialCentral = $totalOrderedPo;
                    $mat->initial_stock = round($initialCentral, 2);
                }

                $mat->stock = round(max(0.0, $initialCentral - $totalOrderedPo), 2);
                $mat->recalcUnitTotals()->save();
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
