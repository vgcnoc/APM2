<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Customer;
use App\Models\FtthCableRoute;
use App\Models\FtthDesign;
use App\Models\FtthDesignDevice;
use App\Models\FtthDesignMaterial;
use App\Models\Material;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Ont;
use App\Services\DataScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class FtthController extends Controller
{
    private function authorizeFtth(bool $requireManage = false, ?FtthDesign $design = null, ?int $targetAreaId = null): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Silakan login terlebih dahulu.');
        }

        if ($requireManage) {
            if (!$user->isAdmin() && !$user->can('ftth_manage')) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengelola desain FTTH.');
            }
        } else {
            if (!$user->isAdmin() && !$user->can('menu_ftth') && !$user->can('ftth_manage')) {
                abort(403, 'Anda tidak memiliki hak akses ke modul FTTH.');
            }
        }

        if ($design !== null) {
            $scopedDesignQuery = FtthDesign::where('id', $design->id);
            DataScopeService::applyFtthScope($scopedDesignQuery, $user);
            if (!$scopedDesignQuery->exists()) {
                abort(403, 'Desain FTTH berada di luar wilayah akses Anda.');
            }
        }

        if ($targetAreaId !== null && !$user->isAdmin() && !$user->can('ftth_view_all')) {
            $accessibleAreaIds = $user->getAccessibleAreaIds();
            if (!in_array((int) $targetAreaId, array_map('intval', $accessibleAreaIds), true)) {
                abort(403, 'Area yang dipilih berada di luar wilayah akses Anda.');
            }
        }
    }

    public function index(Request $request)
    {
        $this->authorizeFtth(false);
        $user = $request->user();
        $areas = DataScopeService::getScopedAreas($user, 'ftth');

        $oltQuery = Olt::query();
        $odcQuery = Odc::query();
        $odpQuery = Odp::query();
        $customerQuery = Customer::where('status', 'active');
        $designQuery = FtthDesign::with(['area', 'creator']);

        DataScopeService::applyOltScope($oltQuery, $user);
        DataScopeService::applyOdcScope($odcQuery, $user);
        DataScopeService::applyOdpScope($odpQuery, $user);
        DataScopeService::applyCustomerScope($customerQuery, $user);
        DataScopeService::applyFtthScope($designQuery, $user);

        $scopedDesignIds = (clone $designQuery)->pluck('id');
        $totalCableMeters = $scopedDesignIds->isEmpty()
            ? 0
            : (float) FtthCableRoute::whereIn('design_id', $scopedDesignIds)->sum('distance');

        // Summary stats
        $summary = [
            'olts' => $oltQuery->count(),
            'odcs' => $odcQuery->count(),
            'odps' => $odpQuery->count(),
            'customers' => $customerQuery->count(),
            'total_cable_km' => round($totalCableMeters / 1000, 1),
            'materials' => Material::count(),
            'areas' => $areas->count(),
            'designs' => (clone $designQuery)->count(),
        ];

        if ($request->filled('search')) {
            $search = $request->search;
            $designQuery->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }
        if ($request->filled('area_id')) {
            $designQuery->where('area_id', $request->area_id);
        }

        // Designs list
        $designs = $designQuery
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Ftth/Index', [
            'areas' => $areas,
            'summary' => $summary,
            'designs' => $designs,
            'filters' => $request->only(['search', 'area_id']),
        ]);
    }

    /**
     * API: Get map data for a specific area (or all)
     */
    public function mapData(Request $request)
    {
        $this->authorizeFtth(false);
        $user = $request->user();
        $areaId = $request->area_id;

        $oltsQuery = Olt::with(['area', 'areas'])->whereNotNull('latitude')->whereNotNull('longitude');
        $odcsQuery = Odc::with(['area', 'olt'])->whereNotNull('latitude')->whereNotNull('longitude');
        $odpsQuery = Odp::with(['area', 'odc'])->whereNotNull('latitude')->whereNotNull('longitude');
        $customersQuery = Customer::where('status', 'active')
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->select('id', 'customer_code', 'name', 'address', 'latitude', 'longitude', 'area_id', 'status');

        DataScopeService::applyOltScope($oltsQuery, $user);
        DataScopeService::applyOdcScope($odcsQuery, $user);
        DataScopeService::applyOdpScope($odpsQuery, $user);
        DataScopeService::applyCustomerScope($customersQuery, $user);

        if ($areaId) {
            $oltsQuery->where(function ($query) use ($areaId) {
                $query->where('area_id', $areaId)
                    ->orWhereHas('areas', fn ($areasQuery) => $areasQuery->where('areas.id', $areaId));
            });
            $odcsQuery->where('area_id', $areaId);
            $odpsQuery->where('area_id', $areaId);
            $customersQuery->where('area_id', $areaId);
        }

        // Cable routes (dibatasi pada design yang termasuk scope user)
        $scopedDesignIdsQuery = FtthDesign::query()->select('id');
        DataScopeService::applyFtthScope($scopedDesignIdsQuery, $user);
        $routesQuery = FtthCableRoute::whereIn('design_id', $scopedDesignIdsQuery);
        if ($request->design_id) {
            $routesQuery->where('design_id', $request->design_id);
        }

        return response()->json([
            'olts' => $oltsQuery->get(),
            'odcs' => $odcsQuery->get(),
            'odps' => $odpsQuery->get(),
            'customers' => $customersQuery->get(),
            'routes' => $routesQuery->get(),
        ]);
    }

    /**
     * Show design workspace
     */
    public function show(FtthDesign $design)
    {
        $this->authorizeFtth(false, $design);
        $design->load(['area', 'area.olts', 'area.odcs', 'area.odps', 'area.customers']);
        $devices = FtthDesignDevice::where('design_id', $design->id)->get();
        $routes = FtthCableRoute::where('design_id', $design->id)->get();
        $materials = \App\Models\Material::orderBy('name')->get();

        return Inertia::render('Ftth/Show', [
            'design' => $design,
            'devices' => $devices,
            'routes' => $routes,
            'materials' => $materials,
        ]);
    }

    /**
     * Store a new FTTH design
     */
    public function store(Request $request)
    {
        $this->authorizeFtth(true);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'area_id' => 'required|exists:areas,id',
            'description' => 'nullable|string',
            'pic' => 'nullable|string|max:255',
            'slack_percentage' => 'nullable|numeric|min:0|max:100',
        ]);

        $this->authorizeFtth(true, null, (int) $validated['area_id']);

        $validated['status'] = 'draft';
        $validated['created_by'] = auth()->id();

        $design = FtthDesign::create($validated);

        return redirect()->route('ftth.index')->with('success', 'Perancangan FTTH "' . $design->name . '" berhasil dibuat.');
    }

    /**
     * Update design
     */
    public function update(Request $request, FtthDesign $design)
    {
        $this->authorizeFtth(true, $design);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'area_id' => 'required|exists:areas,id',
            'description' => 'nullable|string',
            'pic' => 'nullable|string|max:255',
            'status' => 'nullable|string',
            'slack_percentage' => 'nullable|numeric|min:0|max:100',
        ]);

        $this->authorizeFtth(true, $design, (int) $validated['area_id']);

        $design->update($validated);

        return back()->with('success', 'Perancangan berhasil diperbarui.');
    }

    /**
     * Delete design
     */
    public function destroy(FtthDesign $design)
    {
        $this->authorizeFtth(true, $design);

        DB::transaction(function () use ($design) {
            FtthDesignDevice::where('design_id', $design->id)->delete();
            FtthCableRoute::where('design_id', $design->id)->delete();
            FtthDesignMaterial::where('design_id', $design->id)->delete();
            $design->delete();
        });

        return redirect()->route('ftth.index')->with('success', 'Perancangan berhasil dihapus.');
    }

    /**
     * Submit Review (Update status & materials)
     */
    public function submitReview(Request $request, FtthDesign $design)
    {
        $this->authorizeFtth(true, $design);

        $validated = $request->validate([
            'status' => 'required|string',
            'materials' => 'array',
            'materials.*.id' => 'required|exists:materials,id',
            'materials.*.quantity' => 'required|numeric|min:0',
        ]);

        $design->update(['status' => $validated['status']]);

        // Sync materials
        FtthDesignMaterial::where('design_id', $design->id)->delete();
        
        if (!empty($validated['materials'])) {
            $insertData = collect($validated['materials'])->filter(function ($item) {
                return $item['quantity'] > 0;
            })->map(function ($item) use ($design) {
                return [
                    'design_id' => $design->id,
                    'material_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            })->toArray();

            if (!empty($insertData)) {
                FtthDesignMaterial::insert($insertData);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * API: Store cable route
     */
    public function storeCableRoute(Request $request)
    {
        $this->authorizeFtth(true);

        $validated = $request->validate([
            'design_id' => 'required|exists:ftth_designs,id',
            'start_type' => 'nullable|string',
            'start_id' => 'nullable|integer',
            'end_type' => 'nullable|string',
            'end_id' => 'nullable|integer',
            'cable_type' => 'nullable|string',
            'core_count' => 'nullable|integer',
            'distance' => 'nullable|numeric',
            'route_points' => 'nullable|array',
            'route_type' => 'nullable|string',
        ]);

        $design = FtthDesign::findOrFail($validated['design_id']);
        $this->authorizeFtth(true, $design);

        $route = FtthCableRoute::create($validated);

        // Update design total distance via SQL aggregate
        $design->update([
            'total_distance' => (float) $design->cableRoutes()->sum('distance'),
        ]);

        return response()->json(['success' => true, 'route' => $route]);
    }

    /**
     * API: Store design device placement
     */
    public function storeDevice(Request $request)
    {
        $this->authorizeFtth(true);

        $validated = $request->validate([
            'design_id' => 'required|exists:ftth_designs,id',
            'device_type' => 'required|string',
            'device_id' => 'nullable|integer',
            'name' => 'nullable|string',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'meta' => 'nullable|array',
            'status' => 'nullable|string',
        ]);

        $design = FtthDesign::findOrFail($validated['design_id']);
        $this->authorizeFtth(true, $design);

        $device = FtthDesignDevice::create($validated);

        return response()->json(['success' => true, 'device' => $device]);
    }

    /**
     * API: Update device position (drag & drop)
     */
    public function updateDevicePosition(Request $request, FtthDesignDevice $device)
    {
        $design = FtthDesign::find($device->design_id);
        $this->authorizeFtth(true, $design);

        $validated = $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
        ]);

        $device->update($validated);

        return response()->json(['success' => true]);
    }
    public function exportPdf(FtthDesign $design)
    {
        $this->authorizeFtth(false, $design);
        $design->load(['area', 'materials.material']);
        $devices = FtthDesignDevice::where('design_id', $design->id)->get();
        $routes = FtthCableRoute::where('design_id', $design->id)->get();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.ftth-design', [
            'design' => $design,
            'devices' => $devices,
            'routes' => $routes,
        ]);

        return $pdf->download('FTTH_Design_' . \Illuminate\Support\Str::slug($design->name) . '.pdf');
    }
}
