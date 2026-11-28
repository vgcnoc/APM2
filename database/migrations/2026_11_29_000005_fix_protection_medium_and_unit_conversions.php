<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\Expense;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\MaterialTransaction;
use App\Models\MaterialTransactionItem;
use App\Services\MaterialService;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            // 1. Bersihkan konfigurasi konversi 1:1 yang redundan pada Passive Splitter 1:2 -SNW (ID 338)
            // dan Fatchord 1m (ID 331) agar tidak muncul badge "(4 Pack)" / "(8 Roll)" untuk satuan 1:1
            $mat338 = Material::find(338);
            if ($mat338 && (float) $mat338->pcs_per_pack === 1.0) {
                $mat338->pcs_per_pack = null;
                $mat338->total_packs = null;
                $mat338->recalcUnitTotals()->save();
            }

            $mat331 = Material::find(331);
            if ($mat331 && (float) $mat331->meter_per_roll === 1.0) {
                $mat331->meter_per_roll = null;
                $mat331->total_rolls = null;
                $mat331->recalcUnitTotals()->save();
            }

            // 2. Hitung ulang total_packs & total_pieces untuk Protection Medium (ID 265, unit = 'pack', pcs_per_pack = 50)
            $mat265 = Material::find(265);
            if ($mat265) {
                $mat265->recalcUnitTotals()->save();
                $stocks265 = MaterialStock::where('material_id', 265)->get();
                foreach ($stocks265 as $s265) {
                    MaterialService::recalcAreaStockUnits($s265, $mat265)->save();
                }

                // 3. Perbaiki harga PO-20261125-002 (Tx#2255) untuk Protection Medium (1 pack = Rp 7.000, bukan Rp 140)
                $po2255 = MaterialTransaction::where('transaction_number', 'PO-20261125-002')->first();
                if ($po2255) {
                    $item265 = MaterialTransactionItem::where('material_transaction_id', $po2255->id)
                        ->where('material_id', 265)
                        ->first();
                    if ($item265 && (float) $item265->quantity === 1.0 && (float) $item265->price_per_unit < 1000) {
                        $correctPrice = (float) ($mat265->price_per_unit ?: 7000);
                        $item265->price_per_unit = $correctPrice;
                        $item265->total_price = $correctPrice * (float) $item265->quantity;
                        $item265->save();

                        $newTotalCost = (float) MaterialTransactionItem::where('material_transaction_id', $po2255->id)->sum('total_price');
                        $po2255->total_cost = $newTotalCost;
                        $po2255->save();

                        if ($po2255->expense_id) {
                            Expense::where('id', $po2255->expense_id)->update(['amount' => $newTotalCost]);
                        }
                    }
                }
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
