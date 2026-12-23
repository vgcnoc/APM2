<?php

namespace App\Http\Controllers\Radius;

use App\Http\Controllers\Controller;
use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use App\Services\RadiusService;
use App\Services\RouterOsApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OnlineUserController extends Controller
{
    /**
     * Display a listing of online users.
     */
    public function index(Request $request): Response
    {
        $search = trim($request->input('search', ''));
        $nases = Nas::forCurrentCompany()->select('id', 'nasname', 'shortname', 'vpn_ip')->get();
        $nasMap = $nases->keyBy(fn ($n) => \App\Support\NasAddress::ip($n->vpn_ip) ?: \App\Support\NasAddress::ip($n->nasname));
        $allowedNasIps = $nases->flatMap(fn ($n) => $n->accountingAddresses())->filter()->values()->all();

        $query = RadAcct::online()->fresh();
        $query->whereIn('nasipaddress', $allowedNasIps);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                  ->orWhere('framedipaddress', 'like', "%{$search}%")
                  ->orWhere('callingstationid', 'like', "%{$search}%")
                  ->orWhere('nasipaddress', 'like', "%{$search}%");
            });
        }

        if ($request->filled('nas_ip')) {
            $query->where('nasipaddress', $request->nas_ip);
        }

        $baseStats = RadAcct::online()->fresh()->whereIn('nasipaddress', $allowedNasIps);

        $stats = [
            'total_online' => (clone $baseStats)->count(),
            'total_download' => (int) (clone $baseStats)->sum('acctoutputoctets'),
            'total_upload' => (int) (clone $baseStats)->sum('acctinputoctets'),
            'active_routers' => (clone $baseStats)->distinct('nasipaddress')->count('nasipaddress'),
        ];

        $onlineUsers = $query
            ->orderByDesc('acctstarttime')
            ->paginate(20)
            ->withQueryString();

        $usernames = $onlineUsers->pluck('username')->unique()->filter()->values()->all();

        // Customer mapping (bungkus dalam closure agar CompanyScope tetap aktif & indeks PPPoE + Hotspot + Customer Code)
        $customerMap = collect();
        if (!empty($usernames)) {
            $matchedCustomers = \App\Models\Customer::where(function ($q) use ($usernames) {
                    $q->whereIn('customer_code', $usernames)
                        ->orWhereHas('ont', fn ($oq) => $oq->whereIn('pppoe_user', $usernames)->orWhereIn('hotspot_user', $usernames));
                })
                ->with(['package:id,name', 'areaModel:id,name', 'ont:id,customer_id,pppoe_user,hotspot_user'])
                ->get();

            foreach ($matchedCustomers as $c) {
                $keys = array_filter([
                    $c->ont?->pppoe_user,
                    $c->ont?->hotspot_user,
                    $c->customer_code,
                ]);
                foreach ($keys as $k) {
                    $k = trim((string) $k);
                    if ($k !== '') {
                        $customerMap->put($k, $c);
                        $customerMap->put(strtolower($k), $c);
                    }
                }
            }
        }

        // Voucher mapping (bungkus dalam closure agar CompanyScope tetap aktif & indeks code + username)
        $voucherMap = collect();
        if (!empty($usernames)) {
            $matchedVouchers = \App\Models\Voucher::where(function ($q) use ($usernames) {
                    $q->whereIn('code', $usernames)
                        ->orWhereIn('username', $usernames);
                })
                ->with(['profile:id,name'])
                ->get();

            foreach ($matchedVouchers as $v) {
                foreach (array_filter([$v->code, $v->username]) as $k) {
                    $k = trim((string) $k);
                    if ($k !== '') {
                        $voucherMap->put($k, $v);
                        $voucherMap->put(strtolower($k), $v);
                    }
                }
            }
        }

        $onlineUsers->getCollection()->transform(function ($u) use ($nasMap, $customerMap, $voucherMap) {
            $nas = $nasMap->get($u->nasipaddress);
            $u->setAttribute('nas_name', $nas?->shortname ?: $nas?->nasname);
            $u->setAttribute('live_session_time', $u->liveSessionTime());
            if ($effectiveStart = $u->effectiveStartTime()) {
                $u->setAttribute('acctstarttime', $effectiveStart);
            }

            $lookupKey = trim((string) $u->username);
            $customer = $customerMap->get($lookupKey) ?? $customerMap->get(strtolower($lookupKey));
            if ($customer) {
                $u->setAttribute('customer_name', $customer->name);
                $u->setAttribute('customer_id', $customer->id);
                $u->setAttribute('customer_code', $customer->customer_code ?: ($customer->customer_id ?? ('CUST-' . $customer->id)));
                $u->setAttribute('package_name', $customer->package?->name);
                $u->setAttribute('area_name', $customer->areaModel?->name ?: $customer->area);
                $isHotspotMatch = $customer->ont?->hotspot_user
                    && strcasecmp(trim((string) $customer->ont->hotspot_user), $lookupKey) === 0
                    && strcasecmp(trim((string) ($customer->ont->pppoe_user ?? '')), $lookupKey) !== 0;
                $u->setAttribute('user_type', $isHotspotMatch ? 'hotspot' : 'pppoe');
            } elseif ($voucher = ($voucherMap->get($lookupKey) ?? $voucherMap->get(strtolower($lookupKey)))) {
                $u->setAttribute('voucher_code', $voucher->code);
                $u->setAttribute('profile_name', $voucher->profile?->name);
                $u->setAttribute('user_type', 'voucher');
            } else {
                $u->setAttribute('user_type', 'unknown');
            }
            return $u;
        });

        return Inertia::render('Radius/OnlineUsers/Index', [
            'users' => $onlineUsers,
            'stats' => $stats,
            'nases' => $nases,
            'filters' => $request->only(['search', 'nas_ip']),
            'can_remote_ont' => (bool) config('radius.ont_remote_enabled') && \App\Services\OntRemoteService::permitted($request->user()),
            'ont_remote_proxy_enabled' => (bool) config('ont_remote.proxy_enabled'),
            'ont_remotes' => \App\Services\OntRemoteService::permitted($request->user())
                ? collect(app(\App\Services\OntRemoteService::class)->owned($nases->pluck('id')->all(), (int) $request->user()->id))
                    ->map(fn ($lease) => app(\App\Services\OntRemoteService::class)->publicLease($lease))->values()->all()
                : [],
        ]);
    }

    /**
     * Disconnect a specific user (or specific single device session) via CoA / Disconnect-Request, with RouterOS API fallback
     */
    public function disconnect(Request $request, RadiusService $radiusService): RedirectResponse
    {
        $user = $request->user();
        if ($user && !$user->isAdmin()
            && !$user->can('radius_online_users_disconnect')
            && !$user->can('customers_active_suspend')
            && !$user->can('voucher_monitoring_btn_kick')
            && !$user->can('menu_routers')
            && !$user->can('menu_radius_nas')
        ) {
            abort(403, 'Anda tidak memiliki hak akses untuk memutus sesi pengguna online.');
        }

        $validated = $request->validate([
            'username' => 'required|string',
            'code' => 'nullable|string',
            'nasipaddress' => 'nullable|string',
            'framedipaddress' => 'nullable|string|max:64',
            'callingstationid' => 'nullable|string|max:64',
            'radacctid' => 'nullable|integer',
        ]);

        $username = trim($validated['username']);
        $code = trim((string) $request->input('code', ''));
        $framedIp = trim((string) ($validated['framedipaddress'] ?? ''));
        $callingStationId = trim((string) ($validated['callingstationid'] ?? ''));
        $radacctId = !empty($validated['radacctid']) ? (int) $validated['radacctid'] : null;
        $nasIp = trim((string) ($validated['nasipaddress'] ?? ''));
        $normTargetMac = $this->normalizeMac($callingStationId);

        $isSingleDevice = $framedIp !== '' || $normTargetMac !== null || $radacctId !== null;
        $targets = array_values(array_unique(array_filter([$username, $code])));

        // Deteksi apakah sesi target adalah PPPoE murni atau Hotspot (untuk Hotspot wajib bersihkan cookie & host SEBELUM CoA!)
        $isStrictPppoe = false;
        $hotspotMacs = [];
        $hotspotIps = [];
        $sessionNasIps = [];
        if ($nasIp !== '') {
            $cleanNasIp = \App\Support\NasAddress::ip($nasIp) ?: $nasIp;
            $sessionNasIps[] = $cleanNasIp;
        }
        if ($callingStationId !== '') {
            $hotspotMacs[] = $callingStationId;
        }
        if ($framedIp !== '') {
            $hotspotIps[] = $framedIp;
        }

        $allowedNasIps = Nas::forCurrentCompany()->get()
            ->flatMap(fn ($n) => $n->accountingAddresses())
            ->filter()
            ->values()
            ->all();

        if ($nasIp !== '') {
            $cleanTargetNasIp = \App\Support\NasAddress::ip($nasIp) ?: $nasIp;
            if (!in_array($cleanTargetNasIp, $allowedNasIps, true)) {
                return back()->with('error', 'Router NAS target tidak termasuk dalam scope perusahaan aktif.');
            }
        }

        try {
            $onlineMatchQuery = RadAcct::online();
            if (!empty($allowedNasIps)) {
                $onlineMatchQuery->whereIn('nasipaddress', $allowedNasIps);
            } else {
                $onlineMatchQuery->whereRaw('1 = 0');
            }
            if ($radacctId) {
                $onlineMatchQuery->where('radacctid', $radacctId);
            } else {
                $onlineMatchQuery->whereIn('username', $targets);
            }
            $onlineMatches = $onlineMatchQuery->orderByDesc('acctstarttime')->get();
            if ($onlineMatches->isNotEmpty()) {
                $allPpp = $onlineMatches->every(fn ($s) => strtoupper(trim((string) ($s->framedprotocol ?? ''))) === 'PPP');
                $isStrictPppoe = $allPpp;
                foreach ($onlineMatches as $om) {
                    $sNas = \App\Support\NasAddress::ip($om->nasipaddress ?? '');
                    if ($sNas) {
                        $sessionNasIps[] = $sNas;
                    }
                    if (strtoupper(trim((string) ($om->framedprotocol ?? ''))) !== 'PPP') {
                        if (!empty($om->callingstationid)) {
                            $hotspotMacs[] = (string) $om->callingstationid;
                        }
                        if (!empty($om->framedipaddress)) {
                            $hotspotIps[] = (string) $om->framedipaddress;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        $sessionNasIps = array_values(array_unique(array_filter($sessionNasIps)));

        $count = 0;
        $cookiesRemoved = 0;
        $hostsRemoved = 0;

        // Layer 1 (Khusus Hotspot / non-PPPoE murni): bersihkan /ip/hotspot/cookie -> /ip/hotspot/active -> /ip/hotspot/host
        // LEBIH DULU via RouterOS API agar mac-cookie tidak langsung auto-relogin saat CoA diterima MikroTik.
        if (!$isStrictPppoe) {
            try {
                $client = app(RouterOsApiClient::class);
                $nases = Nas::forCurrentCompany()->get();

                if (!empty($sessionNasIps)) {
                    $prioritized = $nases->filter(fn ($n) => !empty(array_intersect($sessionNasIps, $n->accountingAddresses())));
                    if ($prioritized->isNotEmpty()) {
                        $nases = $prioritized;
                    }
                }

                $ports = Router::whereNotNull('nas_id')->pluck('api_port', 'nas_id');

                foreach ($nases as $nas) {
                    $host = $nas->apiHost();
                    $user = $nas->api_user;
                    $pass = (string) $nas->api_password;
                    $port = (int) ($ports->get($nas->id) ?: 8728);
                    if (!$host || !$user || !$pass) {
                        continue;
                    }

                    try {
                        $client->connect($host, $port, $user, $pass, (float) config('radius.api_timeout', 3.0));
                        $hsRes = $radiusService->purgeHotspotStateOnClient(
                            $client,
                            $targets,
                            $hotspotMacs,
                            $hotspotIps,
                            true,
                            $isSingleDevice
                        );
                        $cookiesRemoved += $hsRes['cookies_removed'];
                        $hostsRemoved += $hsRes['hosts_removed'];
                        if ($hsRes['api_kicked'] > 0) {
                            $count += $hsRes['api_kicked'];
                        }
                    } catch (\Throwable $e) {
                    } finally {
                        $client->close();
                    }

                    if ($count > 0) {
                        $this->closeRadAcctSessions($targets, $isSingleDevice, $radacctId, $framedIp, $callingStationId);
                        break;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // Layer 2: CoA / Disconnect-Request (untuk PPPoE, atau jika RouterOS API tidak menemukan/tidak menjangkau NAS)
        if ($count === 0) {
            if ($isSingleDevice) {
                $count = $radiusService->disconnectSingleDevice(
                    $username,
                    $framedIp !== '' ? $framedIp : null,
                    $callingStationId !== '' ? $callingStationId : null,
                    $radacctId,
                    $nasIp !== '' ? $nasIp : null
                );

                if ($count === 0 && $code !== '' && strcasecmp($code, $username) !== 0) {
                    $count = $radiusService->disconnectSingleDevice(
                        $code,
                        $framedIp !== '' ? $framedIp : null,
                        $callingStationId !== '' ? $callingStationId : null,
                        $radacctId,
                        $nasIp !== '' ? $nasIp : null
                    );
                }
            } else {
                $count = $radiusService->disconnect($username);

                if ($count === 0 && !empty($code) && strcasecmp($code, $username) !== 0) {
                    $count = $radiusService->disconnect($code);
                }
            }
        }

        // Layer 3: Fallback RouterOS API untuk PPPoE (atau Hotspot di NAS lain jika CoA juga gagal)
        if ($count === 0) {
            try {
                $client = app(RouterOsApiClient::class);
                $nases = Nas::forCurrentCompany()->get();

                if ($nasIp !== '') {
                    $targetIp = \App\Support\NasAddress::ip($nasIp);
                    $nases = $nases->sortByDesc(fn ($n) => ($n->nasname === $targetIp || $n->vpn_ip === $targetIp) ? 1 : 0);
                }

                $ports = Router::whereNotNull('nas_id')->pluck('api_port', 'nas_id');

                foreach ($nases as $nas) {
                    $host = $nas->apiHost();
                    $user = $nas->api_user;
                    $pass = (string) $nas->api_password;
                    $port = (int) ($ports->get($nas->id) ?: 8728);
                    if (!$host || !$user || !$pass) continue;

                    try {
                        $client->connect($host, $port, $user, $pass, (float) config('radius.api_timeout', 3.0));
                        foreach ($targets as $target) {
                            $pppRows = $client->command('/ppp/active/print', [
                                '?name' => $target,
                                '.proplist' => '.id,address,caller-id',
                            ])['rows'] ?? [];
                            foreach ($pppRows as $pr) {
                                if (empty($pr['.id'])) continue;
                                if ($isSingleDevice && !$this->routerRowMatchesDevice($pr['address'] ?? null, $pr['caller-id'] ?? null, $framedIp, $normTargetMac)) {
                                    continue;
                                }
                                $client->command('/ppp/active/remove', ['.id' => $pr['.id']]);
                                $count++;
                            }
                        }

                        if ($count === 0 && !$isStrictPppoe) {
                            $hsRes = $radiusService->purgeHotspotStateOnClient(
                                $client,
                                $targets,
                                $hotspotMacs,
                                $hotspotIps,
                                true,
                                $isSingleDevice
                            );
                            $cookiesRemoved += $hsRes['cookies_removed'];
                            $hostsRemoved += $hsRes['hosts_removed'];
                            $count += $hsRes['api_kicked'];
                        }
                    } catch (\Throwable $e) {
                    } finally {
                        $client->close();
                    }

                    if ($count > 0) {
                        $this->closeRadAcctSessions($targets, $isSingleDevice, $radacctId, $framedIp, $callingStationId);
                        break;
                    }
                }
            } catch (\Throwable $e) {}
        }

        if ($count > 0 || $cookiesRemoved > 0 || $hostsRemoved > 0) {
            if ($count === 0) {
                $this->closeRadAcctSessions($targets, $isSingleDevice, $radacctId, $framedIp, $callingStationId);
            }
            $this->forgetLiveSessionCaches();
            $deviceInfo = $isSingleDevice && ($framedIp !== '' || $callingStationId !== '')
                ? ' (' . implode(' / ', array_filter([$framedIp, $callingStationId])) . ')'
                : '';
            $extras = [];
            if ($cookiesRemoved > 0) {
                $extras[] = "{$cookiesRemoved} cookie dibersihkan";
            }
            if ($hostsRemoved > 0) {
                $extras[] = "{$hostsRemoved} host direset";
            }
            $extraNote = !empty($extras) ? ' (' . implode(', ', $extras) . ')' : '';
            if ($count > 0) {
                return redirect()->back()
                    ->with('success', "Berhasil memutuskan sesi untuk pengguna {$username}{$deviceInfo}. Sesi telah ditutup{$extraNote}.");
            }
            return redirect()->back()
                ->with('success', "Sesi aktif pengguna {$username}{$deviceInfo} sudah offline{$extraNote}.");
        }

        return redirect()->back()
            ->with('error', "Gagal melakukan disconnect. Sesi user {$username} mungkin sudah terputus atau NAS tidak terjangkau.");
    }

    /**
     * Bulk disconnect cerdas berbasis batch (Targeted CoA + Pooled RouterOS API Fallback + Opsional Sync RADIUS).
     * Mengembalikan JSON terstruktur per pengguna agar UI dapat menampilkan progres real-time tanpa timeout.
     */
    public function bulkDisconnect(Request $request, RadiusService $radiusService): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user && (in_array(strtolower((string) $user->role), ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || $user->hasAnyRole(['admin', 'super admin', 'superadmin']));
        abort_unless(
            $user && (
                $isAdmin
                || $user->can('customers_active_suspend')
                || $user->can('menu_routers')
                || $user->can('menu_radius_nas')
                || $user->can('menu_customers_online')
                || $user->can('menu_vouchers_monitoring')
                || $user->can('voucher_monitoring_btn_kick')
            ),
            403,
            'Anda tidak memiliki izin untuk melakukan kick massal.'
        );

        $validated = $request->validate([
            'targets' => 'required|array|min:1|max:50',
            'targets.*.id' => 'nullable',
            'targets.*.username' => 'required|string|max:191',
            'targets.*.customer_id' => 'nullable|integer',
            'targets.*.code' => 'nullable|string|max:191',
            'targets.*.name' => 'nullable|string|max:191',
            'targets.*.nas_ip' => 'nullable|string|max:64',
            'targets.*.ip_address' => 'nullable|string|max:64',
            'targets.*.mac_address' => 'nullable|string|max:64',
            'targets.*.radacctid' => 'nullable|integer',
            'sync_radius' => 'nullable|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        $syncRadius = (bool) ($validated['sync_radius'] ?? false);
        $reason = trim((string) ($validated['reason'] ?? ''));

        // Deduplikasi target berdasarkan sesi perangkat (jika IP/MAC/radacctid tersedia) atau username
        $targets = [];
        $seen = [];
        foreach ($validated['targets'] as $item) {
            $u = trim((string) ($item['username'] ?? ''));
            if ($u === '' || $u === '-') continue;
            $ip = trim((string) ($item['ip_address'] ?? ''));
            $mac = trim((string) ($item['mac_address'] ?? ''));
            $normMac = $this->normalizeMac($mac);
            $radacctId = !empty($item['radacctid']) ? (int) $item['radacctid'] : null;
            $isDeviceTargeted = $ip !== '' || $normMac !== null || $radacctId !== null;

            $key = $isDeviceTargeted
                ? (mb_strtolower($u) . '|' . $ip . '|' . ($normMac ?? '') . '|' . ($radacctId ?? ''))
                : mb_strtolower($u);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $targets[$key] = [
                'id' => $item['id'] ?? null,
                'username' => $u,
                'code' => trim((string) ($item['code'] ?? '')),
                'name' => trim((string) ($item['name'] ?? $u)),
                'customer_id' => !empty($item['customer_id']) ? (int) $item['customer_id'] : null,
                'nas_ip' => trim((string) ($item['nas_ip'] ?? '')),
                'ip_address' => $ip,
                'mac_address' => $mac,
                'norm_mac' => $normMac,
                'radacctid' => $radacctId,
                'is_device_targeted' => $isDeviceTargeted,
            ];
        }

        if (empty($targets)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada target username yang valid.',
                'results' => [],
                'summary' => ['total' => 0, 'kicked' => 0, 'already_offline' => 0, 'failed' => 0],
            ], 422);
        }

        // Batasi scope area jika bukan admin/view_all
        $accessibleCustomerIds = null;
        if (!$isAdmin && !$user->can('customers_all_view_all')) {
            $cIds = array_values(array_filter(array_column($targets, 'customer_id')));
            if (!empty($cIds)) {
                $scopeQuery = \App\Models\Customer::whereIn('id', $cIds);
                if ($user->can('customers_all_view_area')) {
                    $scopeQuery->whereIn('area_id', $user->getAccessibleAreaIds());
                } else {
                    $scopeQuery->where('sales_id', $user->id);
                }
                $accessibleCustomerIds = array_flip($scopeQuery->pluck('id')->all());
            } else {
                $accessibleCustomerIds = [];
            }
        }

        // Pre-load Customer jika sync_radius aktif
        $customersMap = collect();
        if ($syncRadius) {
            $cIds = array_values(array_filter(array_column($targets, 'customer_id')));
            if (!empty($cIds)) {
                $customersMap = \App\Models\Customer::with(['ont', 'onts', 'package'])
                    ->whereIn('id', $cIds)
                    ->get()
                    ->keyBy('id');
            }
        }

        // Pre-load seluruh sesi RadAcct online yang cocok dalam 1 query
        $lookupNames = [];
        foreach ($targets as $t) {
            $lookupNames[] = $t['username'];
            if ($t['code'] !== '') $lookupNames[] = $t['code'];
        }
        $lookupNames = array_values(array_unique($lookupNames));

        $onlineSessionsByUser = RadAcct::online()
            ->whereIn('username', $lookupNames)
            ->orderByDesc('acctstarttime')
            ->get()
            ->groupBy(fn ($s) => mb_strtolower(trim((string) $s->username)));

        // Pre-load NAS terdaftar
        $allNases = Nas::forCurrentCompany()->get();
        $nasByIp = [];
        foreach ($allNases as $nas) {
            foreach (array_filter([$nas->nasname, $nas->vpn_ip]) as $addr) {
                $ip = \App\Support\NasAddress::ip($addr);
                if ($ip) $nasByIp[$ip] = $nas;
            }
        }

        $results = [];
        $remainingForApi = [];

        // Phase A & B: Optional Sync RADIUS + Targeted CoA Disconnect (hanya ke NAS sesi terkait)
        $syncedCustomers = [];
        foreach ($targets as $key => $t) {
            $username = $t['username'];
            $code = $t['code'];
            $cid = $t['customer_id'];
            $userKey = mb_strtolower($username);
            $isDeviceTargeted = (bool) ($t['is_device_targeted'] ?? false);

            if ($accessibleCustomerIds !== null && (!$cid || !isset($accessibleCustomerIds[$cid]))) {
                $results[$key] = [
                    'id' => $t['id'],
                    'username' => $username,
                    'name' => $t['name'],
                    'customer_id' => $cid,
                    'ip_address' => $t['ip_address'] ?: null,
                    'mac_address' => $t['mac_address'] ?: null,
                    'ok' => false,
                    'already_offline' => false,
                    'synced' => false,
                    'method' => 'Ditolak',
                    'message' => 'Di luar wilayah akses akun Anda',
                ];
                continue;
            }

            $synced = false;
            if ($syncRadius && $cid && $customersMap->has($cid)) {
                if (isset($syncedCustomers[$cid])) {
                    $synced = $syncedCustomers[$cid];
                } else {
                    try {
                        $radiusService->syncCustomer($customersMap->get($cid));
                        $synced = true;
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("[RADIUS BULK] Sync profile {$username} gagal: " . $e->getMessage());
                    }
                    $syncedCustomers[$cid] = $synced;
                }
            }

            $allUserSessions = $onlineSessionsByUser->get($userKey)
                ?? ($code !== '' ? $onlineSessionsByUser->get(mb_strtolower($code)) : null);

            $sessions = $allUserSessions;
            if ($isDeviceTargeted && $sessions && $sessions->isNotEmpty()) {
                $sessions = $sessions->filter(function ($s) use ($t) {
                    if (!empty($t['radacctid']) && (int) $s->radacctid === (int) $t['radacctid']) {
                        return true;
                    }
                    $sIp = trim((string) ($s->framedipaddress ?? ''));
                    if ($t['ip_address'] !== '' && $sIp !== '' && $sIp === $t['ip_address']) {
                        return true;
                    }
                    if (!empty($t['norm_mac'])) {
                        $sMac = $this->normalizeMac($s->callingstationid ?? null);
                        if ($sMac !== null && $sMac === $t['norm_mac']) {
                            return true;
                        }
                    }
                    return false;
                })->values();
            }

            $coaOk = false;
            $closeNames = array_values(array_unique(array_filter([$username, $code])));
            $isHotspotSession = $sessions && $sessions->isNotEmpty()
                && $sessions->contains(fn ($s) => strtoupper(trim((string) ($s->framedprotocol ?? ''))) !== 'PPP');

            // Untuk sesi Hotspot, utamakan pooled RouterOS API (cookie -> active -> host -> post-sweep)
            // agar tidak terkena race condition mac-cookie auto-relogin saat CoA dikirim sebelum cookie dihapus.
            if ($isHotspotSession) {
                $hsMacs = [];
                $hsIps = [];
                if ($t['mac_address'] !== '') {
                    $hsMacs[] = $t['mac_address'];
                }
                if ($t['ip_address'] !== '') {
                    $hsIps[] = $t['ip_address'];
                }
                $hsNasIp = $t['nas_ip'];
                foreach ($sessions as $s) {
                    if (strtoupper(trim((string) ($s->framedprotocol ?? ''))) !== 'PPP') {
                        if (!empty($s->callingstationid)) {
                            $hsMacs[] = (string) $s->callingstationid;
                        }
                        if (!empty($s->framedipaddress)) {
                            $hsIps[] = (string) $s->framedipaddress;
                        }
                        if ($hsNasIp === '' && !empty($s->nasipaddress)) {
                            $hsNasIp = (string) $s->nasipaddress;
                        }
                    }
                }
                $remainingForApi[$key] = array_merge($t, [
                    'nas_ip' => $hsNasIp,
                    'synced' => $synced,
                    'had_radacct' => true,
                    'is_hotspot' => true,
                    'hotspot_macs' => array_values(array_unique($hsMacs)),
                    'hotspot_ips' => array_values(array_unique($hsIps)),
                    'radacct_sessions' => $sessions,
                ]);
                continue;
            }

            if ($sessions && $sessions->isNotEmpty()) {
                foreach ($sessions as $session) {
                    if ($radiusService->disconnectSession($session, !$isDeviceTargeted)) {
                        $coaOk = true;
                    }
                }
                if ($coaOk) {
                    $this->closeRadAcctSessions($closeNames, $isDeviceTargeted, $t['radacctid'], $t['ip_address'], $t['mac_address']);
                }
            } elseif ($t['nas_ip'] !== '') {
                $targetIp = \App\Support\NasAddress::ip($t['nas_ip']);
                if ($targetIp && isset($nasByIp[$targetIp])) {
                    $framedIpArg = $t['ip_address'] !== '' ? $t['ip_address'] : null;
                    if (!$isDeviceTargeted || $framedIpArg !== null) {
                        if ($radiusService->sendDisconnectToNas($nasByIp[$targetIp], $username, $framedIpArg, $targetIp, !$isDeviceTargeted)) {
                            $coaOk = true;
                            $this->closeRadAcctSessions($closeNames, $isDeviceTargeted, $t['radacctid'], $t['ip_address'], $t['mac_address']);
                        }
                    }
                }
            }

            if ($coaOk) {
                $results[$key] = [
                    'id' => $t['id'],
                    'username' => $username,
                    'name' => $t['name'],
                    'customer_id' => $cid,
                    'ip_address' => $t['ip_address'] ?: null,
                    'mac_address' => $t['mac_address'] ?: null,
                    'ok' => true,
                    'already_offline' => false,
                    'synced' => $synced,
                    'method' => 'RADIUS CoA',
                    'message' => $synced ? 'Profil disinkronkan & sesi diputus (CoA ACK)' : 'Sesi berhasil diputus (CoA ACK)',
                ];
            } else {
                $remainingForApi[$key] = array_merge($t, [
                    'synced' => $synced,
                    'had_radacct' => (bool) ($sessions && $sessions->isNotEmpty()),
                    'is_hotspot' => false,
                ]);
            }
        }

        // Phase C: Pooled RouterOS API (1 koneksi per NAS untuk seluruh batch Hotspot & fallback PPPoE)
        if (!empty($remainingForApi)) {
            $ports = Router::whereNotNull('nas_id')->pluck('api_port', 'nas_id');
            $priorityIps = array_values(array_unique(array_filter(array_map(
                fn ($r) => \App\Support\NasAddress::ip($r['nas_ip'] ?? ''),
                $remainingForApi
            ))));

            $orderedNases = $allNases->sortByDesc(function ($nas) use ($priorityIps) {
                $ip1 = \App\Support\NasAddress::ip($nas->vpn_ip);
                $ip2 = \App\Support\NasAddress::ip($nas->nasname);
                return (in_array($ip1, $priorityIps, true) || in_array($ip2, $priorityIps, true)) ? 1 : 0;
            });

            $queriedNases = 0;
            $client = app(RouterOsApiClient::class);

            foreach ($orderedNases as $nas) {
                if (empty($remainingForApi)) break;

                $host = $nas->apiHost();
                $apiUser = $nas->api_user;
                $apiPass = (string) $nas->api_password;
                $port = (int) ($ports->get($nas->id) ?: 8728);
                if (!$host || !$apiUser || !$apiPass) continue;

                try {
                    $client->connect($host, $port, $apiUser, $apiPass, (float) config('radius.api_timeout', 3.0));
                    $queriedNases++;

                    // Ambil daftar active PPP & Hotspot sekaligus per NAS (dengan IP & MAC untuk target per device)
                    $pppMap = [];
                    $pppRows = $client->command('/ppp/active/print', ['.proplist' => '.id,name,address,caller-id'])['rows'] ?? [];
                    foreach ($pppRows as $pr) {
                        if (!empty($pr['.id']) && !empty($pr['name'])) {
                            $pppMap[mb_strtolower(trim((string) $pr['name']))][] = [
                                'id' => $pr['.id'],
                                'address' => $pr['address'] ?? null,
                                'mac' => $pr['caller-id'] ?? null,
                            ];
                        }
                    }

                    $hsMap = [];
                    $hsRows = $client->command('/ip/hotspot/active/print', ['.proplist' => '.id,user,address,mac-address'])['rows'] ?? [];
                    foreach ($hsRows as $hr) {
                        if (!empty($hr['.id']) && !empty($hr['user'])) {
                            $hsMap[mb_strtolower(trim((string) $hr['user']))][] = [
                                'id' => $hr['.id'],
                                'user' => trim((string) $hr['user']),
                                'address' => $hr['address'] ?? null,
                                'mac' => $hr['mac-address'] ?? null,
                            ];
                        }
                    }

                    foreach ($remainingForApi as $key => $rem) {
                        $matchKeys = array_values(array_unique(array_filter([
                            mb_strtolower($rem['username']),
                            $rem['code'] !== '' ? mb_strtolower($rem['code']) : null,
                        ])));

                        $isDeviceTargeted = (bool) ($rem['is_device_targeted'] ?? false);
                        $removed = 0;
                        $hsMatchedEntries = [];
                        $hsMacs = $rem['hotspot_macs'] ?? [];
                        $hsIps = $rem['hotspot_ips'] ?? [];
                        $hsUsers = array_values(array_unique(array_filter([$rem['username'], $rem['code']])));

                        foreach ($matchKeys as $mk) {
                            if (empty($rem['is_hotspot'])) {
                                foreach ($pppMap[$mk] ?? [] as $entry) {
                                    if ($isDeviceTargeted && !$this->routerRowMatchesDevice($entry['address'], $entry['mac'], $rem['ip_address'], $rem['norm_mac'])) {
                                        continue;
                                    }
                                    $client->command('/ppp/active/remove', ['.id' => $entry['id']]);
                                    $removed++;
                                }
                            }
                            foreach ($hsMap[$mk] ?? [] as $entry) {
                                if ($isDeviceTargeted && !$this->routerRowMatchesDevice($entry['address'], $entry['mac'], $rem['ip_address'], $rem['norm_mac'])) {
                                    continue;
                                }
                                $hsMatchedEntries[] = $entry;
                                if (!empty($entry['user'])) {
                                    $hsUsers[] = $entry['user'];
                                }
                                if (!empty($entry['mac'])) {
                                    $hsMacs[] = $entry['mac'];
                                }
                                if (!empty($entry['address'])) {
                                    $hsIps[] = $entry['address'];
                                }
                            }
                        }

                        // Untuk Hotspot: hapus cookie DULU -> kick active -> hapus host -> post-sweep cookie!
                        $cookiesRemoved = 0;
                        $hostsRemoved = 0;
                        if (!empty($hsMatchedEntries) || !empty($rem['is_hotspot'])) {
                            $removedCookieIds = [];
                            $removedHostIds = [];
                            $userVariants = array_values(array_unique(array_merge(
                                $hsUsers,
                                array_map('mb_strtoupper', $hsUsers),
                                array_map('mb_strtolower', $hsUsers)
                            )));
                            $cookiesRemoved += $radiusService->purgeHotspotCookiesOnClient(
                                $client,
                                $userVariants,
                                $hsMacs,
                                $matchKeys,
                                $removedCookieIds,
                                !$isDeviceTargeted
                            );

                            foreach ($hsMatchedEntries as $entry) {
                                $client->command('/ip/hotspot/active/remove', ['.id' => $entry['id']]);
                                $removed++;
                            }

                            if (!empty($hsMatchedEntries) && (!empty($hsMacs) || !empty($hsIps))) {
                                $hostsRemoved += $radiusService->purgeHotspotHostsOnClient(
                                    $client,
                                    $hsMacs,
                                    $hsIps,
                                    $removedHostIds
                                );
                                // Post-kick anti-race cookie sweep
                                $cookiesRemoved += $radiusService->purgeHotspotCookiesOnClient(
                                    $client,
                                    $userVariants,
                                    $hsMacs,
                                    $matchKeys,
                                    $removedCookieIds,
                                    !$isDeviceTargeted
                                );
                            }
                        }

                        if ($removed > 0) {
                            $closeNames = array_values(array_unique(array_filter([$rem['username'], $rem['code']])));
                            $this->closeRadAcctSessions($closeNames, $isDeviceTargeted, $rem['radacctid'], $rem['ip_address'], $rem['mac_address']);

                            $noteParts = [];
                            if ($cookiesRemoved > 0) {
                                $noteParts[] = "{$cookiesRemoved} cookie";
                            }
                            if ($hostsRemoved > 0) {
                                $noteParts[] = "{$hostsRemoved} host";
                            }
                            $cleanSuffix = !empty($noteParts) ? ' (' . implode(' & ', $noteParts) . ' dibersihkan)' : '';

                            $results[$key] = [
                                'id' => $rem['id'],
                                'username' => $rem['username'],
                                'name' => $rem['name'],
                                'customer_id' => $rem['customer_id'],
                                'ip_address' => $rem['ip_address'] ?: null,
                                'mac_address' => $rem['mac_address'] ?: null,
                                'ok' => true,
                                'already_offline' => false,
                                'synced' => $rem['synced'],
                                'method' => 'RouterOS API',
                                'message' => ($rem['synced'] ? 'Profil disinkronkan & sesi diputus via API' : 'Sesi berhasil diputus via RouterOS API') . $cleanSuffix,
                            ];
                            unset($remainingForApi[$key]);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[RADIUS BULK] RouterOS API {$host}:{$port} error: " . $e->getMessage());
                } finally {
                    try {
                        $client->close();
                    } catch (\Throwable $e) {
                    }
                }
            }

            // Fallback CoA untuk target Hotspot yang RouterOS API-nya tidak terjangkau
            foreach ($remainingForApi as $key => $rem) {
                if (empty($rem['is_hotspot']) || empty($rem['radacct_sessions'])) {
                    continue;
                }
                $isDeviceTargeted = (bool) ($rem['is_device_targeted'] ?? false);
                $coaOk = false;
                foreach ($rem['radacct_sessions'] as $session) {
                    if ($radiusService->disconnectSession($session, !$isDeviceTargeted)) {
                        $coaOk = true;
                    }
                }
                if ($coaOk) {
                    $closeNames = array_values(array_unique(array_filter([$rem['username'], $rem['code']])));
                    $this->closeRadAcctSessions($closeNames, $isDeviceTargeted, $rem['radacctid'], $rem['ip_address'], $rem['mac_address']);
                    $results[$key] = [
                        'id' => $rem['id'],
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
                        'ip_address' => $rem['ip_address'] ?: null,
                        'mac_address' => $rem['mac_address'] ?: null,
                        'ok' => true,
                        'already_offline' => false,
                        'synced' => $rem['synced'],
                        'method' => 'RADIUS CoA',
                        'message' => $rem['synced'] ? 'Profil disinkronkan & sesi diputus (CoA ACK)' : 'Sesi berhasil diputus (CoA ACK)',
                    ];
                    unset($remainingForApi[$key]);
                }
            }

            // Sisa target yang tidak ditemukan di NAS mana pun
            foreach ($remainingForApi as $key => $rem) {
                $isDeviceTargeted = (bool) ($rem['is_device_targeted'] ?? false);
                if ($queriedNases > 0 && !$rem['had_radacct']) {
                    $results[$key] = [
                        'id' => $rem['id'],
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
                        'ip_address' => $rem['ip_address'] ?: null,
                        'mac_address' => $rem['mac_address'] ?: null,
                        'ok' => true,
                        'already_offline' => true,
                        'synced' => $rem['synced'],
                        'method' => 'Sudah Offline',
                        'message' => 'Sesi tidak ditemukan aktif di NAS (sudah terputus)',
                    ];
                } elseif ($queriedNases > 0 && $rem['had_radacct']) {
                    // Stale RadAcct session (tidak ada lagi di MikroTik aktif) -> bersihkan agar sinkron
                    $closeNames = array_values(array_unique(array_filter([$rem['username'], $rem['code']])));
                    $this->closeRadAcctSessions($closeNames, $isDeviceTargeted, $rem['radacctid'], $rem['ip_address'], $rem['mac_address']);
                    $results[$key] = [
                        'id' => $rem['id'],
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
                        'ip_address' => $rem['ip_address'] ?: null,
                        'mac_address' => $rem['mac_address'] ?: null,
                        'ok' => true,
                        'already_offline' => true,
                        'synced' => $rem['synced'],
                        'method' => 'Bersihkan Sesi',
                        'message' => 'Sesi stale di RADIUS dibersihkan (sudah offline di NAS)',
                    ];
                } else {
                    $results[$key] = [
                        'id' => $rem['id'],
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
                        'ip_address' => $rem['ip_address'] ?: null,
                        'mac_address' => $rem['mac_address'] ?: null,
                        'ok' => false,
                        'already_offline' => false,
                        'synced' => $rem['synced'],
                        'method' => 'Gagal',
                        'message' => 'CoA tidak merespons & API NAS tidak terjangkau',
                    ];
                }
            }
        }

        // Bersihkan cache sesi live agar halaman langsung menampilkan kondisi terbaru
        $this->forgetLiveSessionCaches();

        $orderedResults = [];
        $kicked = 0;
        $alreadyOffline = 0;
        $failed = 0;
        $kickedUsers = [];

        foreach ($targets as $key => $t) {
            $res = $results[$key] ?? [
                'id' => $t['id'],
                'username' => $t['username'],
                'name' => $t['name'],
                'customer_id' => $t['customer_id'],
                'ip_address' => $t['ip_address'] ?: null,
                'mac_address' => $t['mac_address'] ?: null,
                'ok' => false,
                'already_offline' => false,
                'synced' => false,
                'method' => 'Gagal',
                'message' => 'Tidak terproses',
            ];
            $orderedResults[] = $res;
            if ($res['ok']) {
                if (!empty($res['already_offline'])) {
                    $alreadyOffline++;
                } else {
                    $kicked++;
                    $kickedUsers[] = $res['username'];
                }
            } else {
                $failed++;
            }
        }

        // Catat audit log ringkas untuk batch ini
        try {
            $note = "Kick Massal: {$kicked} diputus, {$alreadyOffline} sudah offline, {$failed} gagal"
                . ($syncRadius ? ' [Sync RADIUS]' : '')
                . ($reason !== '' ? " | Catatan: {$reason}" : '')
                . (!empty($kickedUsers) ? ' | Users: ' . implode(', ', array_slice($kickedUsers, 0, 15)) . (count($kickedUsers) > 15 ? ' ...' : '') : '');

            \App\Models\AuditLog::createLog(
                'Kick Massal Koneksi',
                'RadiusBulkDisconnect',
                ['total' => count($orderedResults)],
                ['kicked' => $kicked, 'already_offline' => $alreadyOffline, 'failed' => $failed],
                $note
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[RADIUS BULK] AuditLog error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => $failed === 0,
            'results' => $orderedResults,
            'summary' => [
                'total' => count($orderedResults),
                'kicked' => $kicked,
                'already_offline' => $alreadyOffline,
                'failed' => $failed,
            ],
        ]);
    }

    private function normalizeMac(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }
        $clean = strtolower(preg_replace('/[^a-f0-9]/i', '', $raw));
        if (strlen($clean) !== 12 || $clean === '000000000000' || $clean === 'ffffffffffff') {
            return null;
        }
        return $clean;
    }

    private function routerRowMatchesDevice(?string $rowIp, ?string $rowMac, string $targetIp, ?string $normTargetMac): bool
    {
        $cleanRowIp = trim((string) ($rowIp ?? ''));
        if ($targetIp !== '' && $cleanRowIp !== '' && $cleanRowIp === $targetIp) {
            return true;
        }
        if ($normTargetMac !== null) {
            $cleanRowMac = $this->normalizeMac($rowMac);
            if ($cleanRowMac !== null && $cleanRowMac === $normTargetMac) {
                return true;
            }
        }
        return false;
    }

    private function closeRadAcctSessions(
        array $usernames,
        bool $isDeviceTargeted,
        ?int $radacctId,
        string $framedIp,
        string $callingStationId
    ): void {
        $allowedNasIps = Nas::forCurrentCompany()->get()
            ->flatMap(fn ($n) => $n->accountingAddresses())
            ->filter()
            ->values()
            ->all();

        if (empty($allowedNasIps)) {
            return;
        }

        $lowerNames = array_values(array_unique(array_filter(
            array_map(static fn ($u) => mb_strtolower(trim((string) $u)), $usernames),
            static fn ($u) => $u !== ''
        )));

        if (!$isDeviceTargeted) {
            if (!empty($lowerNames)) {
                RadAcct::online()
                    ->whereIn('nasipaddress', $allowedNasIps)
                    ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(username))'), $lowerNames)
                    ->update([
                        'acctstoptime' => now(),
                        'acctterminatecause' => 'Admin-Reset',
                    ]);
            }
            return;
        }

        if ($radacctId) {
            $updated = RadAcct::online()
                ->whereIn('nasipaddress', $allowedNasIps)
                ->where('radacctid', $radacctId)
                ->update([
                    'acctstoptime' => now(),
                    'acctterminatecause' => 'Admin-Reset',
                ]);
            if ($updated > 0) {
                return;
            }
        }

        if (!empty($lowerNames) && ($framedIp !== '' || $callingStationId !== '')) {
            $q = RadAcct::online()
                ->whereIn('nasipaddress', $allowedNasIps)
                ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(username))'), $lowerNames);
            $q->where(function ($sub) use ($framedIp, $callingStationId) {
                if ($framedIp !== '') {
                    $sub->orWhere('framedipaddress', $framedIp);
                }
                if ($callingStationId !== '') {
                    $sub->orWhere('callingstationid', $callingStationId);
                    $normMac = $this->normalizeMac($callingStationId);
                    if ($normMac !== null) {
                        $colonMac = strtoupper(implode(':', str_split($normMac, 2)));
                        $dashMac = strtoupper(implode('-', str_split($normMac, 2)));
                        $sub->orWhere('callingstationid', $colonMac)
                            ->orWhere('callingstationid', $dashMac);
                    }
                }
            });
            $q->update([
                'acctstoptime' => now(),
                'acctterminatecause' => 'Admin-Reset',
            ]);
        }
    }

    private function forgetLiveSessionCaches(): void
    {
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v3');
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v3:stale');
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v2');
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v1');
    }
}
