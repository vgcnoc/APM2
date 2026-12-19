<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Odp;
use Illuminate\Http\Request;

class AreaController extends Controller
{
    /**
     * Pastikan pengaturan Master Area hanya dapat diakses oleh Administrasi dan HRD & Finance.
     */
    protected function authorizeAreaSettings(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Akses tidak diizinkan.');
        }

        $userRole = strtolower($user->role ?? '');
        $allowedRoles = ['admin', 'super admin', 'superadmin', 'hrd', 'finance'];

        $hasAllowedRole = in_array($userRole, $allowedRoles, true);
        if (!$hasAllowedRole && method_exists($user, 'hasRole')) {
            foreach ($allowedRoles as $role) {
                if ($user->hasRole($role)) {
                    $hasAllowedRole = true;
                    break;
                }
            }
        }

        $hasPermission = method_exists($user, 'can') && $user->can('menu_settings_areas');

        if (!$hasAllowedRole && !$hasPermission) {
            abort(403, 'Pengaturan Master Area & Wilayah Desa hanya dapat diakses oleh akun Administrasi, HRD & Finance, atau yang memiliki izin.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeAreaSettings();

        $search = trim($request->input('search', ''));
        $query = Area::withCount(['customers', 'odps']);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('coverage_villages', 'like', "%{$search}%");
            });
        }

        $areas = $query->orderBy('name')->paginate(15)->withQueryString();

        $totalAreas = Area::count();
        $totalCustomers = Customer::whereNotNull('area_id')->count();
        $activeCustomers = Customer::whereNotNull('area_id')->where('status', 'active')->count();
        $totalOdps = Odp::whereNotNull('area_id')->count();

        return inertia('Settings/Areas', [
            'areas' => $areas,
            'stats' => [
                'total_areas' => $totalAreas,
                'total_customers' => $totalCustomers,
                'active_customers' => $activeCustomers,
                'total_odps' => $totalOdps,
            ],
            'filters' => [
                'search' => $search,
            ]
        ]);
    }

    protected function sanitizeCoordinates(Request $request): void
    {
        $data = [];
        foreach (['latitude', 'longitude'] as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                if (is_string($val)) {
                    $trimmed = trim(str_replace(',', '.', $val));
                    $data[$field] = $trimmed === '' ? null : $trimmed;
                }
            }
        }
        if (!empty($data)) {
            $request->merge($data);
        }
    }

    public function store(Request $request)
    {
        $this->authorizeAreaSettings();
        $this->sanitizeCoordinates($request);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $uniqueRule = \Illuminate\Validation\Rule::unique('areas', 'name')->where('company_id', $activeCompanyId);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $uniqueRule],
            'description' => 'nullable|string',
            'address' => 'nullable|string',
            'coverage_villages' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'radius_meters' => 'nullable|numeric|min:0',
        ], [
            'name.unique' => 'Nama area ini sudah terdaftar.',
            'latitude.numeric' => 'Latitude harus berupa angka desimal (contoh: -6.9587311)',
            'latitude.between' => 'Latitude harus berada dalam rentang -90 sampai 90',
            'longitude.numeric' => 'Longitude harus berupa angka desimal (contoh: 106.7747203)',
            'longitude.between' => 'Longitude harus berada dalam rentang -180 sampai 180',
            'radius_meters.numeric' => 'Radius cakupan harus berupa angka meter (contoh: 500)',
        ]);

        Area::create($validated);

        return redirect()->back()->with('success', "Area '{$request->name}' berhasil ditambahkan.");
    }

    public function update(Request $request, Area $area)
    {
        $this->authorizeAreaSettings();
        $this->sanitizeCoordinates($request);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $uniqueRule = \Illuminate\Validation\Rule::unique('areas', 'name')->ignore($area->id)->where('company_id', $activeCompanyId);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $uniqueRule],
            'description' => 'nullable|string',
            'address' => 'nullable|string',
            'coverage_villages' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'radius_meters' => 'nullable|numeric|min:0',
        ], [
            'name.unique' => 'Nama area ini sudah terdaftar.',
            'latitude.numeric' => 'Latitude harus berupa angka desimal (contoh: -6.9587311)',
            'latitude.between' => 'Latitude harus berada dalam rentang -90 sampai 90',
            'longitude.numeric' => 'Longitude harus berupa angka desimal (contoh: 106.7747203)',
            'longitude.between' => 'Longitude harus berada dalam rentang -180 sampai 180',
            'radius_meters.numeric' => 'Radius cakupan harus berupa angka meter (contoh: 500)',
        ]);

        $area->update($validated);

        return redirect()->back()->with('success', "Area '{$area->name}' berhasil diperbarui.");
    }

    public function destroy(Area $area)
    {
        $this->authorizeAreaSettings();
        $customersCount = $area->customers()->count();
        $odpsCount = $area->odps()->count();
        $usersCount = $area->users()->count();
        $employeesCount = \App\Models\Employee::where('area_id', $area->id)->count();
        $odcsCount = \App\Models\Odc::where('area_id', $area->id)->count();
        $routersCount = \App\Models\Router::where('area_id', $area->id)->count();

        if ($customersCount > 0 || $odpsCount > 0 || $usersCount > 0 || $employeesCount > 0 || $odcsCount > 0 || $routersCount > 0) {
            $details = [];
            if ($customersCount > 0) $details[] = "{$customersCount} pelanggan";
            if ($employeesCount > 0) $details[] = "{$employeesCount} karyawan";
            if ($usersCount > 0) $details[] = "{$usersCount} user/teknisi";
            if ($odpsCount > 0) $details[] = "{$odpsCount} ODP";
            if ($odcsCount > 0) $details[] = "{$odcsCount} ODC";
            if ($routersCount > 0) $details[] = "{$routersCount} router";

            return redirect()->back()->with('error', "Area '{$area->name}' tidak dapat dihapus karena masih digunakan oleh " . implode(', ', $details) . '. Pindahkan data terkait terlebih dahulu sebelum menghapus.');
        }

        $areaName = $area->name;
        $area->delete();
        return redirect()->back()->with('success', "Area '{$areaName}' berhasil dihapus.");
    }
}
