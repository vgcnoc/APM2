<?php

namespace App\Http\Controllers;

use App\Models\Material;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // Khusus material murni katalog (Gudang Pusat) - Material dari hasil migrasi data pelanggan TIDAK dimunculkan
        $query = Material::catalogProducts();

        if ($request->search) {
            $query->where(function ($sq) use ($request) {
                $sq->where('name', 'like', "%{$request->search}%")
                   ->orWhere('supplier', 'like', "%{$request->search}%")
                   ->orWhere('category', 'like', "%{$request->search}%");
            });
        }

        if ($request->category && $request->category !== 'all') {
            $query->where('category', $request->category);
        }

        $products = $query->with('stocks.area')->orderByDesc('updated_at')->orderByDesc('id')->paginate(10)->withQueryString();

        // Hitung total eksak yang sudah di-order melalui Order Toko (PO approved) untuk setiap produk katalog
        $productIds = $products->getCollection()->pluck('id')->all();
        $poStatsByMaterial = [];
        if (!empty($productIds)) {
            $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
            $poRows = \Illuminate\Support\Facades\DB::table('material_transaction_items as mti')
                ->join('material_transactions as mt', 'mt.id', '=', 'mti.material_transaction_id')
                ->whereIn('mti.material_id', $productIds)
                ->when($activeCompanyId && $activeCompanyId > 0, fn ($q) => $q->where('mt.company_id', $activeCompanyId))
                ->where('mt.type', 'in')
                ->where('mt.status', 'approved')
                ->where(function ($q) {
                    $q->where('mt.purpose', 'Pembelian Toko / Supplier')
                      ->orWhere('mt.transaction_number', 'like', 'PO-%');
                })
                ->select(
                    'mti.material_id',
                    \Illuminate\Support\Facades\DB::raw('SUM(mti.quantity) as total_ordered'),
                    \Illuminate\Support\Facades\DB::raw('COUNT(DISTINCT mt.id) as po_count')
                )
                ->groupBy('mti.material_id')
                ->get();

            foreach ($poRows as $row) {
                $poStatsByMaterial[(int) $row->material_id] = [
                    'ordered_total' => (float) $row->total_ordered,
                    'po_count' => (int) $row->po_count,
                ];
            }
        }

        $products->getCollection()->transform(function ($product) use ($poStatsByMaterial) {
            $stats = $poStatsByMaterial[(int) $product->id] ?? ['ordered_total' => 0.0, 'po_count' => 0];
            $product->ordered_total = $stats['ordered_total'];
            $product->po_count = $stats['po_count'];
            return $product;
        });

        $dbCategories = Material::catalogProducts()->select('category')->whereNotNull('category')->where('category', '!=', '')->distinct()->pluck('category')->toArray();
        $defaultCategories = ['Umum', 'Kabel', 'Patchcord', 'Klem', 'Isolasi', 'ONT', 'Splitter', 'Aksesoris', 'Peralatan'];
        $categories = array_values(array_unique(array_merge($defaultCategories, $dbCategories)));
        $areas = \App\Models\Area::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Inventory/Products/Index', [
            'products' => $products,
            'categories' => $categories,
            'areas' => $areas,
            'filters' => $request->only(['search', 'category'])
        ]);
    }

    /**
     * Cek apakah nama produk sudah ada di sistem (untuk mendeteksi duplikasi & perbedaan harga secara realtime).
     */
    public function checkDuplicate(Request $request)
    {
        $name = trim((string) $request->input('name', ''));
        $excludeId = $request->input('exclude_id') ? (int) $request->input('exclude_id') : null;

        if (mb_strlen($name) < 2) {
            return response()->json(['exists' => false]);
        }

        $existing = \App\Services\MaterialService::findByName($name, $excludeId);

        if (!$existing) {
            return response()->json(['exists' => false]);
        }

        return response()->json([
            'exists' => true,
            'product' => [
                'id' => $existing->id,
                'name' => $existing->name,
                'category' => $existing->category,
                'unit' => $existing->unit,
                'stock' => (float) ($existing->stock ?? 0),
                'price_per_unit' => (float) ($existing->price_per_unit ?? 0),
                'selling_price' => (float) ($existing->selling_price ?? 0),
                'cm_per_pcs' => (float) ($existing->cm_per_pcs ?? 0),
                'pcs_per_pack' => (float) ($existing->pcs_per_pack ?? 0),
                'meter_per_roll' => (float) ($existing->meter_per_roll ?? 0),
                'supplier' => $existing->supplier,
                'is_catalog' => (bool) $existing->is_catalog,
            ]
        ]);
    }

    public function store(Request $request)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('products_create') && !auth()->user()->can('materials_create')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambahkan produk katalog.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'supplier' => 'nullable|string|max:255',
            'unit' => 'required|string|max:50', // Base unit (e.g., meter, pcs, cm)
            'price_per_unit' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'stock' => 'nullable|numeric|min:0',
            'initial_stock' => 'nullable|numeric|min:0',
            'area_id' => 'nullable|exists:areas,id',
            // Smart conversion fields
            'meter_per_roll' => 'nullable|numeric|min:0',
            'pcs_per_pack' => 'nullable|numeric|min:0',
            'cm_per_pcs' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'requires_sn' => 'boolean',
            'requires_mac' => 'boolean',
            'duplicate_action' => 'nullable|string|in:merge_update_price,merge_average_price,create_variant',
            'variant_suffix' => 'nullable|string|max:100',
        ]);

        $duplicateAction = $request->input('duplicate_action', 'merge_update_price');
        $variantSuffix = trim((string) $request->input('variant_suffix', ''));
        unset($validated['duplicate_action'], $validated['variant_suffix']);

        $areaId = $validated['area_id'] ?? null;
        unset($validated['area_id']);

        if (array_key_exists('stock', $validated) && is_null($validated['stock'])) {
            $validated['stock'] = 0;
        }

        if (!isset($validated['initial_stock']) || is_null($validated['initial_stock'])) {
            $validated['initial_stock'] = $validated['stock'] ?? 0;
        }

        $validated['is_migration'] = false;
        $validated['is_catalog'] = true; // Produk katalog toko (master data produk)

        // Cek jika produk dengan nama yang sama sudah ada di sistem
        $existing = \App\Services\MaterialService::findByName($validated['name']);
        if ($existing) {
            // Opsi 3: Buat sebagai varian / batch baru dengan nama terpisah
            if ($duplicateAction === 'create_variant') {
                if ($variantSuffix === '') {
                    $variantSuffix = 'Batch ' . date('d/m/Y');
                }
                $validated['name'] = trim($validated['name']) . " ({$variantSuffix})";

                // Jika nama varian baru ini kebetulan sudah ada, gabungkan ke varian tersebut
                $existingVariant = \App\Services\MaterialService::findByName($validated['name']);
                if ($existingVariant) {
                    $validated['is_catalog'] = true;
                    $validated['is_migration'] = false;
                    \App\Services\MaterialService::addStockToExistingMaterial($existingVariant, $validated, null);
                    return redirect()->back()->with('success', "Stok berhasil ditambahkan ke varian yang sudah ada: '{$validated['name']}'.");
                }

                $variantProduct = Material::create($validated);
                $variantProduct->recalcUnitTotals()->save();

                // Inisialisasi stok area (material_stocks) khusus milik perusahaan produk ini (cegah kebocoran lintas mitra)
                $areas = \App\Models\Area::withoutGlobalScopes()
                    ->when($variantProduct->company_id, fn ($q, $cid) => $q->where('company_id', $cid))
                    ->get();
                foreach ($areas as $area) {
                    \App\Models\MaterialStock::firstOrCreate(
                        ['material_id' => $variantProduct->id, 'area_id' => $area->id],
                        ['stock' => 0, 'initial_stock' => 0]
                    );
                }

                return redirect()->back()->with('success', "Produk baru berhasil dibuat sebagai varian: '{$validated['name']}'.");
            }

            // Opsi 2: Hitung Harga Rata-Rata Tertimbang (Moving Average Cost)
            if ($duplicateAction === 'merge_average_price') {
                $oldStock = max(0.0, (float) ($existing->stock ?? 0));
                $oldPrice = (float) ($existing->price_per_unit ?? 0);
                $newStock = max(0.0, (float) ($validated['stock'] ?? 0));
                $newPrice = (float) ($validated['price_per_unit'] ?? 0);

                if (($oldStock + $newStock) > 0 && ($oldPrice > 0 || $newPrice > 0)) {
                    $totalValue = ($oldStock * $oldPrice) + ($newStock * $newPrice);
                    $avgPrice = $totalValue / ($oldStock + $newStock);
                    $validated['price_per_unit'] = round($avgPrice, 2);
                }
            }

            // Opsi 1 (default) & Opsi 2: Gabungkan stok ke material target
            $validated['is_catalog'] = true;
            $validated['is_migration'] = false;
            \App\Services\MaterialService::addStockToExistingMaterial($existing, $validated, null);

            $msg = $duplicateAction === 'merge_average_price'
                ? "Produk '{$existing->name}' berhasil digabungkan dengan HPP Rata-Rata Rp " . number_format($validated['price_per_unit'] ?? 0, 0, ',', '.') . "."
                : "Produk '{$existing->name}' sudah ada di sistem. Stok berhasil digabungkan dan harga diperbarui.";

            return redirect()->back()->with('success', $msg);
        }

        $product = Material::create($validated);
        $product->recalcUnitTotals()->save();

        // Inisialisasi stok area (material_stocks) khusus milik perusahaan produk ini (cegah kebocoran lintas mitra)
        $areas = \App\Models\Area::withoutGlobalScopes()
            ->when($product->company_id, fn ($q, $cid) => $q->where('company_id', $cid))
            ->get();
        foreach ($areas as $area) {
            \App\Models\MaterialStock::firstOrCreate(
                ['material_id' => $product->id, 'area_id' => $area->id],
                ['stock' => 0, 'initial_stock' => 0]
            );
        }

        return redirect()->back()->with('success', 'Produk berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('products_edit') && !auth()->user()->can('materials_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah produk katalog.');
        }

        $product = Material::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'supplier' => 'nullable|string|max:255',
            'unit' => 'required|string|max:50',
            'price_per_unit' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'stock' => 'nullable|numeric|min:0',
            'initial_stock' => 'nullable|numeric|min:0',
            'area_id' => 'nullable|exists:areas,id',
            'meter_per_roll' => 'nullable|numeric|min:0',
            'pcs_per_pack' => 'nullable|numeric|min:0',
            'cm_per_pcs' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'requires_sn' => 'boolean',
            'requires_mac' => 'boolean',
        ]);

        unset($validated['area_id']);

        if (array_key_exists('stock', $validated) && is_null($validated['stock'])) {
            unset($validated['stock']);
        }

        // Cek jika nama diubah menimpa produk/material lain yang sudah ada sebelumnya
        $existing = \App\Services\MaterialService::findByName($validated['name'], $product->id);
        if ($existing) {
            \App\Services\MaterialService::mergeMaterials($existing, $product, $validated, null, $validated['stock'] ?? null);
            return redirect()->back()->with('success', 'Produk berhasil diperbarui dan menimpa data material sebelumnya.');
        }

        $validated['is_catalog'] = true;
        $validated['is_migration'] = false;

        // Jaga konsistensi matematis eksak saat admin mengubah Stok Gudang Pusat atau Stok Awal:
        // Sisa Stok Gudang Pusat = Stok Awal (Masuk Katalog) - Total Eksak Di-Order (PO approved)
        $totalOrderedPo = (float) \Illuminate\Support\Facades\DB::table('material_transaction_items as mti')
            ->join('material_transactions as mt', 'mt.id', '=', 'mti.material_transaction_id')
            ->where('mti.material_id', $product->id)
            ->when($product->company_id, fn ($q, $cid) => $q->where('mt.company_id', $cid))
            ->where('mt.type', 'in')
            ->where('mt.status', 'approved')
            ->where(function ($q) {
                $q->where('mt.purpose', 'Pembelian Toko / Supplier')
                  ->orWhere('mt.transaction_number', 'like', 'PO-%');
            })
            ->sum('mti.quantity');

        $oldStock = max(0.0, (float) ($product->stock ?? 0));
        $oldInitial = max(0.0, (float) ($product->initial_stock ?? 0));
        $newStock = array_key_exists('stock', $validated) ? max(0.0, (float) $validated['stock']) : $oldStock;
        $newInitial = array_key_exists('initial_stock', $validated) && $validated['initial_stock'] !== null
            ? max(0.0, (float) $validated['initial_stock'])
            : $oldInitial;

        $stockChanged = array_key_exists('stock', $validated) && abs($newStock - $oldStock) > 0.0001;
        $initialChanged = array_key_exists('initial_stock', $validated) && $validated['initial_stock'] !== null && abs($newInitial - $oldInitial) > 0.0001;

        if ($stockChanged) {
            $validated['stock'] = round($newStock, 2);
            $validated['initial_stock'] = round($newStock + $totalOrderedPo, 2);
        } elseif ($initialChanged) {
            $effectiveInitial = max($totalOrderedPo, $newInitial);
            $validated['initial_stock'] = round($effectiveInitial, 2);
            $validated['stock'] = round(max(0.0, $effectiveInitial - $totalOrderedPo), 2);
        } else {
            $validated['stock'] = round(max(0.0, $oldInitial - $totalOrderedPo), 2);
            $validated['initial_stock'] = round(max($totalOrderedPo, $oldInitial), 2);
        }

        $product->update($validated);
        $product->recalcUnitTotals()->save();

        return redirect()->back()->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroy($id)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('products_delete') && !auth()->user()->can('materials_delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus produk katalog.');
        }

        try {
            $blockedMessage = null;
            \Illuminate\Support\Facades\DB::transaction(function () use ($id, &$blockedMessage) {
                $product = Material::with('stocks.area')->findOrFail($id);

                $itemIds = \App\Models\MaterialTransactionItem::where('material_id', $id)->pluck('id');
                $activeBranchStocks = $product->stocks->filter(fn ($s) => (float) $s->stock > 0);

                if ($itemIds->isNotEmpty()) {
                    $replacement = \App\Services\MaterialService::findByName($product->name, $product->id);
                    if (!$replacement) {
                        $normalizedName = trim(preg_replace('/^test\s+/i', '', trim($product->name)));
                        $replacement = Material::catalogProducts()
                            ->where('id', '!=', $product->id)
                            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($normalizedName)])
                            ->first();
                    }

                    if ($replacement) {
                        \App\Services\MaterialService::mergeMaterials($replacement, $product);
                    } else {
                        if ($activeBranchStocks->isNotEmpty()) {
                            $branchList = $activeBranchStocks
                                ->map(fn ($s) => ($s->area?->name ?? 'Area #' . $s->area_id) . ': ' . rtrim(rtrim(number_format((float) $s->stock, 2, ',', '.'), '0'), ',') . ' ' . $product->unit)
                                ->implode(', ');
                            $blockedMessage = "Produk '{$product->name}' tidak dapat dihapus karena masih memiliki stok fisik aktif di cabang ({$branchList}). Habiskan atau kembalikan stok cabang terlebih dahulu.";
                            return;
                        }

                        $product->update([
                            'is_active' => false,
                            'is_catalog' => false,
                            'stock' => 0,
                            'total_rolls' => 0,
                            'total_packs' => 0,
                            'total_pieces' => 0,
                        ]);
                        $product->stocks()->update([
                            'stock' => 0,
                            'total_rolls' => 0,
                            'total_packs' => 0,
                            'total_pieces' => 0,
                        ]);
                    }
                } else {
                    if ($activeBranchStocks->isNotEmpty()) {
                        $branchList = $activeBranchStocks
                            ->map(fn ($s) => ($s->area?->name ?? 'Area #' . $s->area_id) . ': ' . rtrim(rtrim(number_format((float) $s->stock, 2, ',', '.'), '0'), ',') . ' ' . $product->unit)
                            ->implode(', ');
                        $blockedMessage = "Produk '{$product->name}' tidak dapat dihapus karena masih memiliki stok fisik aktif di cabang ({$branchList}).";
                        return;
                    }
                    $product->stocks()->delete();
                    $product->delete();
                }
            });

            if ($blockedMessage) {
                return redirect()->back()->with('error', $blockedMessage);
            }

            return redirect()->back()->with('success', 'Produk berhasil dihapus.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghapus produk: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        $product = Material::with('stocks.area')->findOrFail($id);

        $poSummary = \Illuminate\Support\Facades\DB::table('material_transaction_items as mti')
            ->join('material_transactions as mt', 'mt.id', '=', 'mti.material_transaction_id')
            ->where('mti.material_id', $product->id)
            ->when($product->company_id, fn ($q, $cid) => $q->where('mt.company_id', $cid))
            ->where('mt.type', 'in')
            ->where('mt.status', 'approved')
            ->where(function ($q) {
                $q->where('mt.purpose', 'Pembelian Toko / Supplier')
                  ->orWhere('mt.transaction_number', 'like', 'PO-%');
            })
            ->select(
                \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(mti.quantity), 0) as total_ordered'),
                \Illuminate\Support\Facades\DB::raw('COUNT(DISTINCT mt.id) as po_count')
            )
            ->first();

        $product->ordered_total = (float) ($poSummary->total_ordered ?? 0);
        $product->po_count = (int) ($poSummary->po_count ?? 0);

        return Inertia::render('Inventory/Products/Show', [
            'product' => $product
        ]);
    }
}
