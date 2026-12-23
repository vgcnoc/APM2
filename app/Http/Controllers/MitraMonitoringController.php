<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Services\RouterTrafficService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MitraMonitoringController extends Controller
{
    public function __construct(private RouterTrafficService $trafficService)
    {
    }

    /**
     * Halaman NOC Command Center khusus Holding Pusat untuk memantau koneksi seluruh Mitra.
     */
    public function index(Request $request): Response
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');
        $includeHolding = $request->has('include_holding') ? $request->boolean('include_holding') : true;

        $snapshot = $this->trafficService->getMitraConnectionsSnapshot(
            $request->boolean('_refresh'),
            $request->filled('company_id') ? (int) $request->input('company_id') : null,
            $includeHolding
        );

        return Inertia::render('MitraMonitoring/Index', [
            'initialSnapshot' => $snapshot,
            'initialIncludeHolding' => $includeHolding,
            'canScanPorts' => $this->hasHoldingPermission($request->user(), 'mitra_monitoring_port_scan'),
        ]);
    }

    /**
     * Endpoint JSON polling real-time untuk halaman Monitor Koneksi Mitra.
     */
    public function api(Request $request): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');
        $includeHolding = $request->has('include_holding') ? $request->boolean('include_holding') : true;

        $snapshot = $this->trafficService->getMitraConnectionsSnapshot(
            $request->boolean('_refresh'),
            $request->filled('company_id') ? (int) $request->input('company_id') : null,
            $includeHolding
        );

        return response()->json($snapshot);
    }

    /**
     * Endpoint on-demand untuk memindai seluruh interface/port MikroTik NAS ala MRTG.
     */
    public function interfaces(Request $request, int $nasId): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'mitra_monitoring_port_scan');

        return response()->json($this->trafficService->probeNasInterfaces($nasId));
    }

    /**
     * Pastikan hanya pengguna Holding Pusat berwenang (Super Admin Holding atau karyawan Holding yang dicentang izinnya di Role & Akses).
     */
    protected function authorizeHoldingAccess(?User $user, string $requiredPermission = 'menu_mitra_monitoring'): void
    {
        if (!$user) {
            abort(403, 'Akses ditolak.');
        }

        $homeCompanyId = (int) ($user->company_id ?: 1);
        $homeCompany = Company::findSafe($homeCompanyId);
        $isHomeHolding = $homeCompanyId === 1 || ($homeCompany && $homeCompany->is_holding);

        if (!$isHomeHolding) {
            abort(403, 'Menu Monitor Koneksi Mitra hanya tersedia untuk Holding Pusat.');
        }

        $activeCompany = Company::resolveActiveCompany();
        if ($activeCompany && !$activeCompany->is_holding) {
            abort(403, 'Menu Monitor Koneksi Mitra tidak tersedia di workspace Mitra.');
        }

        if (!$this->hasHoldingPermission($user, $requiredPermission)) {
            abort(403, 'Anda tidak memiliki izin Role & Akses untuk Monitor Koneksi Mitra.');
        }
    }

    protected function hasHoldingPermission(?User $user, string $permission): bool
    {
        if (!$user) {
            return false;
        }

        $role = strtolower((string) ($user->role ?? ''));
        if (
            (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
            || in_array($role, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
        ) {
            return true;
        }

        return (method_exists($user, 'hasPermission') && $user->hasPermission($permission))
            || $user->can($permission);
    }
}
