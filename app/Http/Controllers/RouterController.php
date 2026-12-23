<?php

namespace App\Http\Controllers;

use App\Models\Router;
use App\Models\User;
use App\Models\Area;
use App\Services\NasManagementService;
use App\Services\NasConfigurationService;
use App\Services\RouterConnectionService;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RouterController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->input('search', ''));
        $query = Router::with([
            'pic:id,name,role',
            'nas',
            'area' => function ($q) {
                $q->withCount(['customers', 'odps']);
            }
        ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhereHas('area', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('nas', function ($sq) use ($search) {
                      $sq->where('nasname', 'like', "%{$search}%")
                        ->orWhere('vpn_ip', 'like', "%{$search}%");
                  })
                  ->orWhereHas('pic', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('area_id')) {
            $query->where('area_id', $request->area_id);
        }

        $routers = $query->latest('id')->paginate(10)->withQueryString();
        $canSeeSecrets = auth()->user()?->isSuperAdmin() || auth()->user()?->isAdmin() || auth()->user()?->can('menu_routers');
        if ($canSeeSecrets) {
            $routers->getCollection()->each(function ($router) {
                if ($router->nas) {
                    $router->nas->makeVisible(['secret', 'api_password', 'vpn_password']);
                }
            });
        }
        
        $users = User::forCurrentCompany()->select('id', 'name', 'role')->orderBy('name')->get();
        $areas = Area::select('id', 'name')->withCount(['customers', 'odps'])->orderBy('name')->get();

        $stats = [
            'total_routers' => Router::count(),
            'covered_areas' => Router::whereNotNull('area_id')->distinct('area_id')->count('area_id'),
            'total_areas' => Area::count(),
            'vpn_enabled' => (bool) config('radius.vpn.enabled'),
        ];

        return Inertia::render('Routers/Index', [
            'routers' => $routers,
            'users' => $users,
            'areas' => $areas,
            'stats' => $stats,
            'filters' => $request->only(['search', 'area_id']),
            'vpnEnabled' => (bool) config('radius.vpn.enabled'),
            'serverIp' => \App\Support\NasAddress::resolveServerIp((string) config('radius.server_ip'), $request->getHost()),
            'vpn' => [
                'enabled' => (bool) config('radius.vpn.enabled'),
                'gateway' => config('radius.vpn.gateway'),
                'endpoints' => config('radius.vpn.endpoints'),
                'backup' => app(\App\Services\VpnAccountService::class)->backupClientConfig(),
            ],
            'clientPool' => config('radius.client_pool'),
            'isolirUrl' => config('radius.isolir_url'),
        ]);
    }

    public function store(Request $request)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('routers_create')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambahkan router.');
        }

        $useVpn = $request->boolean('use_vpn', (bool) config('radius.vpn.enabled'));
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'area_id' => 'nullable',
            'new_area_name' => 'nullable|string|max:255',
            'api_port' => 'nullable|integer|between:1,65535',
            'winbox_port' => 'nullable|integer|between:1,65535',
            'use_vpn' => 'sometimes|boolean',
            'nasname' => $useVpn ? 'nullable|ip' : 'required|ip',
            'pic_id' => 'nullable|exists:users,id',
            'local_backup_enabled' => 'sometimes|boolean',
            'local_backup_hotspot_enabled' => 'sometimes|boolean',
            'local_backup_hotspot_vouchers' => 'sometimes|boolean',
            'local_backup_auto_failover' => 'sometimes|boolean',
        ]);

        $validated['name'] = trim($validated['name']);
        $validated = array_merge($validated, app(\App\Services\SnmpRouterSettings::class)->validated($request));
        $validated['api_port'] = !empty($validated['api_port']) ? (int) $validated['api_port'] : 8728;
        $validated['winbox_port'] = !empty($validated['winbox_port']) ? (int) $validated['winbox_port'] : 8291;
        $validated['local_backup_enabled'] = $request->boolean('local_backup_enabled', false);
        $validated['local_backup_hotspot_enabled'] = $request->boolean('local_backup_hotspot_enabled', true);
        $validated['local_backup_hotspot_vouchers'] = $request->boolean('local_backup_hotspot_vouchers', true);
        $validated['local_backup_auto_failover'] = $request->boolean('local_backup_auto_failover', true);

        if (!empty($validated['new_area_name'])) {
            $newArea = Area::findOrCreateFlexible(trim($validated['new_area_name']));
            $validated['area_id'] = $newArea->id;
        } elseif (!empty($validated['area_id']) && $validated['area_id'] !== 'new') {
            $validated['area_id'] = Area::where('id', $validated['area_id'])->value('id');
        } else {
            $validated['area_id'] = null;
        }
        unset($validated['new_area_name']);

        $activeCompanyId = session('active_company_id');
        if (!$activeCompanyId || $activeCompanyId === 'all') {
            $activeCompanyId = auth()->check() && auth()->user()->company_id ? auth()->user()->company_id : 1;
        }

        $nas = app(NasManagementService::class)->create([
            'company_id' => (int) $activeCompanyId,
            'nasname' => $validated['nasname'] ?? null,
            'shortname' => Str::substr($validated['name'], 0, 32),
            'type' => 'mikrotik',
            'secret' => Str::random(32),
        ], $useVpn);
        unset($validated['nasname'], $validated['use_vpn']);
        try {
            Router::create([...$validated, 'company_id' => (int) $activeCompanyId, 'nas_id' => $nas->id]);
        } catch (\Throwable $e) {
            app(NasManagementService::class)->delete($nas);
            throw $e;
        }
        $state = app(NasConfigurationService::class)->afterMutation();
        return redirect()->route('routers.index')->with($state['success'] ? 'success' : 'error', 'Router & NAS tersimpan dengan IP '.$nas->nasname.'. '.$state['message']);
    }

    public function update(Request $request, Router $router)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('routers_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah router.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'area_id' => 'nullable',
            'new_area_name' => 'nullable|string|max:255',
            'api_port' => 'nullable|integer|between:1,65535',
            'winbox_port' => 'nullable|integer|between:1,65535',
            'pic_id' => 'nullable|exists:users,id',
            'local_backup_enabled' => 'sometimes|boolean',
            'local_backup_hotspot_enabled' => 'sometimes|boolean',
            'local_backup_hotspot_vouchers' => 'sometimes|boolean',
            'local_backup_auto_failover' => 'sometimes|boolean',
        ]);

        $validated = array_merge($validated, app(\App\Services\SnmpRouterSettings::class)->validated($request, $router));
        $validated['name'] = trim($validated['name']);
        $validated['api_port'] = !empty($validated['api_port']) ? (int) $validated['api_port'] : 8728;
        $validated['winbox_port'] = !empty($validated['winbox_port']) ? (int) $validated['winbox_port'] : 8291;
        if ($request->has('local_backup_enabled')) {
            $validated['local_backup_enabled'] = $request->boolean('local_backup_enabled');
        }
        if ($request->has('local_backup_hotspot_enabled')) {
            $validated['local_backup_hotspot_enabled'] = $request->boolean('local_backup_hotspot_enabled');
        }
        if ($request->has('local_backup_hotspot_vouchers')) {
            $validated['local_backup_hotspot_vouchers'] = $request->boolean('local_backup_hotspot_vouchers');
        }
        if ($request->has('local_backup_auto_failover')) {
            $validated['local_backup_auto_failover'] = $request->boolean('local_backup_auto_failover');
        }

        if (!empty($validated['new_area_name'])) {
            $newArea = Area::findOrCreateFlexible(trim($validated['new_area_name']));
            $validated['area_id'] = $newArea->id;
        } elseif (!empty($validated['area_id']) && $validated['area_id'] !== 'new') {
            $validated['area_id'] = Area::where('id', $validated['area_id'])->value('id');
        } else {
            $validated['area_id'] = null;
        }
        unset($validated['new_area_name']);

        if ($router->nas) {
            app(NasManagementService::class)->update($router->nas, ['shortname' => Str::substr($validated['name'], 0, 32)]);
        }
        $router->update($validated);

        $state = app(NasConfigurationService::class)->afterMutation();
        return redirect()->route('routers.index')->with($state['success'] ? 'success' : 'error', 'Router diperbarui. '.$state['message']);
    }

    public function destroy(Router $router)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('routers_delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus router.');
        }

        $nas = $router->nas;
        $router->delete();
        if ($nas && !Router::where('nas_id', $nas->id)->exists()) {
            app(NasManagementService::class)->delete($nas);
        }
        $state = app(NasConfigurationService::class)->afterMutation();
        return redirect()->route('routers.index')->with($state['success'] ? 'success' : 'error', 'Router berhasil dihapus. '.$state['message']);
    }

    public function ping(Request $request, Router $router)
    {
        $refresh = $request->boolean('refresh');
        return response()->json($router->nas
            ? app(RouterConnectionService::class)->probe($router->nas, (int) ($router->api_port ?: 8728), $refresh)
            : ['status' => 'offline', 'message' => 'Router belum memiliki NAS.']);
    }

    public function syncLocalBackup(Request $request, Router $router, \App\Services\PppSecretBackupService $backupService)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('routers_edit') && !auth()->user()->can('menu_routers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyinkronkan backup secret router.');
        }

        try {
            $result = $backupService->syncRouter($router, null, true);
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal sinkronisasi backup secret ke router: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function toggleFailoverMode(Request $request, Router $router, \App\Services\PppSecretBackupService $backupService)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('routers_edit') && !auth()->user()->can('menu_routers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah mode failover router.');
        }

        $validated = $request->validate([
            'active' => 'required|boolean',
        ]);

        try {
            $result = $backupService->setFailoverMode($router, (bool) $validated['active']);
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah mode failover: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function installWatchdog(Request $request, Router $router, \App\Services\PppSecretBackupService $backupService)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('routers_edit') && !auth()->user()->can('menu_routers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk memasang auto-failover watchdog router.');
        }

        try {
            $result = $backupService->installRadiusFailoverWatchdog($router, $request->getHost());
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memasang watchdog auto-failover: ' . $e->getMessage(),
            ], 422);
        }
    }
}
