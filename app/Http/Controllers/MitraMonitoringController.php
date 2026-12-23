<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Services\DowntimeRecorderService;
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

        $pollMeta = $request->user()?->getNocPollSyncMeta('mitra_poll_sec', 15) ?? ['poll_sec' => 15, 'ver' => 0];

        return Inertia::render('MitraMonitoring/Index', [
            'initialSnapshot' => $snapshot,
            'initialIncludeHolding' => $includeHolding,
            'initialPollInterval' => (int) ($pollMeta['poll_sec'] ?? 15),
            'initialPollVersion' => (int) ($pollMeta['ver'] ?? 0),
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
        $pollSec = $request->filled('poll_sec') ? max(4, min(45, (int) $request->input('poll_sec'))) : null;

        $snapshot = $this->trafficService->getMitraConnectionsSnapshot(
            $request->boolean('_refresh'),
            $request->filled('company_id') ? (int) $request->input('company_id') : null,
            $includeHolding,
            $pollSec
        );
        $snapshot['sync_poll'] = $request->user()?->getNocPollSyncMeta('mitra_poll_sec', 15) ?? ['poll_sec' => 15, 'ver' => 0];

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
     * Endpoint JSON riwayat & rekap downtime (1 hari, 3 hari, 7 hari, 30 hari, & per bulan).
     */
    public function downtime(Request $request, DowntimeRecorderService $downtimeRecorder): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');
        $includeHolding = $request->has('include_holding') ? $request->boolean('include_holding') : true;

        $companies = Company::query()
            ->when(!$includeHolding, fn ($q) => $q->where('is_holding', false))
            ->get(['id', 'name']);
        $scopedIds = $companies->pluck('id')->map(fn ($id) => (int) $id)->all();
        $companyNames = $companies->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();

        $companyId = $request->filled('company_id') && is_numeric($request->input('company_id'))
            ? (int) $request->input('company_id')
            : null;
        if ($companyId !== null && !in_array($companyId, $scopedIds, true)) {
            $companyId = null;
        }

        $month = $request->filled('month') ? (string) $request->input('month') : 'all';
        $window = $request->filled('window') ? (string) $request->input('window') : 'all';

        return response()->json($downtimeRecorder->queryLogs(
            $companyId,
            $month,
            $window,
            $scopedIds,
            $companyNames
        ));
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
