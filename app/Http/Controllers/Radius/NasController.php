<?php

namespace App\Http\Controllers\Radius;

use App\Http\Controllers\Controller;
use App\Models\Radius\Nas;
use App\Models\Router;
use App\Services\NasConfigurationService;
use App\Services\NasManagementService;
use App\Services\RadiusService;
use App\Services\RouterConnectionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NasController extends Controller
{
    public function index(Request $request)
    {
        $nas = Nas::forCurrentCompany()
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('nasname', 'like', "%{$s}%")->orWhere('shortname', 'like', "%{$s}%")
                ->orWhere('vpn_ip', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")))
            ->orderByDesc('id')->paginate(15)->withQueryString();
        $routersByNas = Router::withoutGlobalScopes()->whereIn('nas_id', $nas->pluck('id'))->get()->keyBy('nas_id');
        $canSeeSecrets = auth()->user()?->isSuperAdmin() || auth()->user()?->isAdmin() || auth()->user()?->can('menu_radius_nas');
        $nas->getCollection()->each(function ($n) use ($routersByNas, $canSeeSecrets) {
            $router = $routersByNas->get($n->id);
            $n->setAttribute('api_port', (int) ($router?->api_port ?: 8728));
            $n->setAttribute('noc_protocol', $router?->noc_protocol ?? 'api');
            if ($canSeeSecrets) {
                $n->makeVisible(['secret', 'api_password', 'vpn_password']);
            }
        });

        $stats = [
            'total_nas' => Nas::forCurrentCompany()->count(),
            'vpn_nas' => Nas::forCurrentCompany()->whereNotNull('vpn_ip')->count(),
            'direct_nas' => Nas::forCurrentCompany()->whereNull('vpn_ip')->count(),
            'radius_enabled' => (bool) config('radius.enabled'),
        ];

        // GET is read-only: no generation, synchronization, or service restarts.
        return Inertia::render('Radius/Nas/Index', [
            'nas' => $nas,
            'stats' => $stats,
            'filters' => $request->only('search'),
            'serverIp' => \App\Support\NasAddress::resolveServerIp((string) config('radius.server_ip'), $request->getHost()),
            'vpn' => [
                'enabled' => (bool) config('radius.vpn.enabled'),
                'gateway' => config('radius.vpn.gateway'),
                'endpoints' => config('radius.vpn.endpoints'),
                'backup' => app(\App\Services\VpnAccountService::class)->backupClientConfig(),
            ],
            'clientPool' => config('radius.client_pool'),
            'isolirUrl' => config('radius.isolir_url'),
            'configuration' => app(NasConfigurationService::class)->status(),
            'createdNasId' => session('created_nas_id'),
        ]);
    }

    public function snmpScript(Request $request, Nas $nas)
    {
        $this->authorizeNas($nas);
        $router = Router::withoutGlobalScopes()->where('nas_id', $nas->id)->first();
        $config = null;
        if ($router?->noc_protocol === 'snmp') {
            $user = $request->user();
            abort_unless($user && ($user->isAdmin() || $user->isSuperAdmin() || $user->can('routers_edit') || $user->can('radius_nas_edit')), 403);
            \App\Support\CompanyDomain::assertCompanyId($router->company_id ?: 1, $request);
            abort_if($nas->company_id && (int) $nas->company_id !== (int) ($router->company_id ?: 1), 403);
            $config = app(\App\Services\SnmpRouterSettings::class)->scriptConfig($router);
        }
        return response()->json(['snmp' => $config])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    private function authorizeNas(Nas $nas): void
    {
        if (!Nas::forCurrentCompany()->where('nas.id', $nas->id)->exists()) {
            abort(403, 'Anda tidak memiliki hak akses ke router / NAS ini.');
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'use_vpn' => 'sometimes|boolean',
            'nasname' => 'nullable|string|max:128',
            'shortname' => 'nullable|string|max:32',
            'type' => 'nullable|string|max:30',
            'ports' => 'nullable|integer|between:1,65535',
            'coa_port' => 'nullable|integer|between:1,65535',
            'secret' => ['required', 'string', 'max:60', 'regex:/^[\x21-\x7E]+$/'],
            'server' => 'nullable|string|max:64',
            'community' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:200',
        ]);
    }

    public function store(Request $request, NasManagementService $manager)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('radius_nas_create')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambahkan server NAS.');
        }

        $nas = $manager->create($this->validated($request), $request->boolean('use_vpn', (bool) config('radius.vpn.enabled')));
        $state = app(NasConfigurationService::class)->afterMutation();

        // Buat rekaman Router di tabel routers agar sinkron dengan Data Router
        $companyId = $nas->company_id ?: 1;
        Router::withoutGlobalScopes()->firstOrCreate(
            ['nas_id' => $nas->id],
            [
                'company_id' => $companyId,
                'name' => $nas->shortname ?: $nas->nasname,
                'api_port' => 8728,
                'winbox_port' => 8291,
            ]
        );

        return redirect()->route('radius.nas.index')->with('created_nas_id', $nas->id)
            ->with($state['success'] ? 'success' : 'error', 'NAS tersimpan dengan IP '.$nas->nasname.'. '.$state['message']);
    }

    public function update(Request $request, Nas $nas, NasManagementService $manager)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('radius_nas_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah server NAS.');
        }

        $this->authorizeNas($nas);
        $manager->update($nas, $this->validated($request));
        $state = app(NasConfigurationService::class)->afterMutation();
        return redirect()->route('radius.nas.index')->with($state['success'] ? 'success' : 'error', 'NAS diperbarui. '.$state['message']);
    }

    public function destroy(Nas $nas, NasManagementService $manager)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('radius_nas_delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus server NAS.');
        }

        $this->authorizeNas($nas);

        // Hapus otomatis rekaman Router yang terhubung dengan NAS ini agar sinkron dengan menu Data Router
        Router::withoutGlobalScopes()
            ->where('nas_id', $nas->id)
            ->get()
            ->each
            ->delete();

        $manager->delete($nas);
        $state = app(NasConfigurationService::class)->afterMutation();
        return redirect()->route('radius.nas.index')->with($state['success'] ? 'success' : 'error', 'NAS & Data Router terhubung berhasil dihapus. '.$state['message']);
    }

    public function regenerate(Nas $nas, NasManagementService $manager)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('radius_nas_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengatur ulang kredensial NAS.');
        }

        $this->authorizeNas($nas);
        $manager->regenerate($nas);
        $state = app(NasConfigurationService::class)->afterMutation();
        return redirect()->route('radius.nas.index')->with($state['success'] ? 'success' : 'error', 'Password VPN & API berhasil digenerate ulang. Paste script baru pada router. '.$state['message']);
    }

    public function apply(NasConfigurationService $configuration)
    {
        if (!auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin Holding yang dapat menerapkan konfigurasi RADIUS global.');
        }

        $state = $configuration->apply();
        return back()->with($state['success'] ? 'success' : 'error', $state['message']);
    }

    /**
     * Sinkronkan seluruh Paket, Profil Voucher, Pelanggan (PPPoE/Hotspot), dan Voucher
     * ke tabel VizBillRadius (radcheck/radusergroup/radgroupreply) — mendukung cutover pasca migrasi.
     */
    public function syncAll(Request $request, RadiusService $radius)
    {
        $user = auth()->user();
        if (!$user || (!$user->isSuperAdmin() && !$user->isAdmin() && !$user->can('menu_radius_nas') && !$user->can('radius_nas_edit'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyinkronkan data ke RADIUS.');
        }

        @set_time_limit(600);

        $targetCompanyId = null;
        if ($user->isSuperAdmin()) {
            $explicit = $request->input('target_company_id');
            if ($explicit && is_numeric($explicit) && (int) $explicit > 0) {
                $targetCompanyId = (int) $explicit;
            } else {
                $switchId = session('active_company_id');
                if ($switchId && $switchId !== 'all' && is_numeric($switchId) && (int) $switchId > 0) {
                    $targetCompanyId = (int) $switchId;
                }
            }
        } else {
            $targetCompanyId = (int) ($user->company_id ?: 1);
        }

        $result = $radius->syncAllForCutover($targetCompanyId);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        return back()->with(($result['success'] ?? false) ? 'success' : 'error', $result['message']);
    }

    public function ping(Request $request, Nas $nas, RouterConnectionService $connection)
    {
        $this->authorizeNas($nas);
        $refresh = $request->boolean('refresh');
        return response()->json($connection->probe(
            $nas,
            (int) (Router::withoutGlobalScopes()->where('nas_id', $nas->id)->value('api_port') ?: 8728),
            $refresh
        ));
    }
}
