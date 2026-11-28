<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\Material;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function () {
            // Reconcile Frecon 200m (Material ID 283)
            // Riil fisik: total pembelian 1.400 meter (7 Roll), seluruhnya telah dialokasikan ke cabang dan terpasang pada pelanggan.
            // Di Gudang Pusat fisik riil adalah 0 meter (habis).
            $mat283 = Material::find(283);
            if ($mat283) {
                $mat283->stock = 0.00;
                $mat283->total_rolls = 0.00;
                $mat283->initial_stock = 1400.00;
                $mat283->save();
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
