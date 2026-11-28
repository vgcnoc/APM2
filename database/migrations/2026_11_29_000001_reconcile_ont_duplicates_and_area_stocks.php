<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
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
        // 1. Pastikan seluruh 70 material aktif terdaftar di material_stocks untuk setiap area
        $activeMaterials = Material::where(function ($q) {
            $q->where('is_active', true)->orWhereNull('is_active');
        })->visibleInMaterialsTable()->get(['id']);

        $areas = Area::all();
        foreach ($areas as $area) {
            foreach ($activeMaterials as $m) {
                MaterialStock::firstOrCreate(
                    ['material_id' => $m->id, 'area_id' => $area->id],
                    ['stock' => 0, 'initial_stock' => 0]
                );
            }
        }

        // 2. Rekonsiliasi 30 pelanggan dengan duplikasi rekaman ONT terpasang di customer_installed_materials
        $dupeCustomers = DB::table('customer_installed_materials')
            ->select('customer_id', DB::raw('count(*) as cnt'))
            ->whereIn('status', ['installed', 'partially_replaced'])
            ->where(function ($q) {
                $q->where('item_name', 'like', '%ont%')
                  ->orWhere('item_name', 'like', '%modem%');
            })
            ->groupBy('customer_id')
            ->having('cnt', '>', 1)
            ->pluck('customer_id');

        foreach ($dupeCustomers as $cid) {
            $records = DB::table('customer_installed_materials')
                ->where('customer_id', $cid)
                ->whereIn('status', ['installed', 'partially_replaced'])
                ->where(function ($q) {
                    $q->where('item_name', 'like', '%ont%')
                      ->orWhere('item_name', 'like', '%modem%');
                })
                ->orderByDesc('id')
                ->get();

            if ($records->count() <= 1) continue;

            $activeOnt = DB::table('onts')
                ->where('customer_id', $cid)
                ->where('status', 'active')
                ->first();
            $activeSn = trim((string) ($activeOnt?->serial_number ?? ''));

            // Tentukan record mana yang merupakan record utama yang valid (valid SN & valid material)
            $bestRecordId = null;

            // Prioritas 1: Cocok dengan serial number aktif dari tabel onts dan memiliki material_id aktif
            if ($activeSn !== '') {
                foreach ($records as $r) {
                    $sn = trim((string) $r->serial_number);
                    if ($sn !== '' && ($sn === $activeSn || str_contains($sn, $activeSn) || str_contains($activeSn, $sn))) {
                        if ($r->material_id) {
                            $bestRecordId = $r->id;
                            break;
                        }
                    }
                }

                // Prioritas 2: Cocok dengan serial number aktif meski material_id null
                if (!$bestRecordId) {
                    foreach ($records as $r) {
                        $sn = trim((string) $r->serial_number);
                        if ($sn !== '' && ($sn === $activeSn || str_contains($sn, $activeSn) || str_contains($activeSn, $sn))) {
                            $bestRecordId = $r->id;
                            break;
                        }
                    }
                }
            }

            // Prioritas 3: Memiliki serial number apapun (tidak kosong)
            if (!$bestRecordId) {
                foreach ($records as $r) {
                    $sn = trim((string) $r->serial_number);
                    if ($sn !== '') {
                        $bestRecordId = $r->id;
                        break;
                    }
                }
            }

            // Prioritas 4: Record terbaru dengan material_id
            if (!$bestRecordId) {
                $bestRecordId = $records->firstWhere('material_id', '!=', null)?->id ?? $records->first()->id;
            }

            // Tandai seluruh record lainnya sebagai 'superseded' (tidak aktif / duplikat hasil rekonsiliasi)
            foreach ($records as $r) {
                if ($r->id !== $bestRecordId) {
                    DB::table('customer_installed_materials')
                        ->where('id', $r->id)
                        ->update([
                            'status' => 'superseded',
                            'notes' => trim(($r->notes ? $r->notes . ' | ' : '') . '[Direkonsiliasi: Duplikasi rekaman ONT otomatis digantikan oleh ID #' . $bestRecordId . ']'),
                            'updated_at' => now(),
                        ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert not required as this is a data reconciliation migration
    }
};
