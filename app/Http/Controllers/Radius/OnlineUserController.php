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

        // Customer mapping
        $customerMap = collect();
        if (!empty($usernames)) {
            $customerMap = \App\Models\Customer::whereIn('customer_code', $usernames)
                ->orWhereHas('ont', fn ($q) => $q->whereIn('pppoe_user', $usernames)->orWhereIn('hotspot_user', $usernames))
                ->with(['package:id,name', 'areaModel:id,name', 'ont:id,customer_id,pppoe_user,hotspot_user'])
                ->get()
                ->keyBy(function ($c) {
                    return $c->ont?->pppoe_user ?: ($c->ont?->hotspot_user ?: $c->customer_code);
                });
        }

        // Voucher mapping
        $voucherMap = collect();
        if (!empty($usernames)) {
            $voucherMap = \App\Models\Voucher::whereIn('code', $usernames)
                ->orWhereIn('username', $usernames)
                ->with(['profile:id,name'])
                ->get()
                ->keyBy(fn ($v) => $v->code ?: $v->username);
        }

        $onlineUsers->getCollection()->transform(function ($u) use ($nasMap, $customerMap, $voucherMap) {
            $nas = $nasMap->get($u->nasipaddress);
            $u->setAttribute('nas_name', $nas?->shortname ?: $nas?->nasname);
            $u->setAttribute('live_session_time', $u->liveSessionTime());
            
            $customer = $customerMap->get($u->username);
            if ($customer) {
                $u->setAttribute('customer_name', $customer->name);
                $u->setAttribute('customer_id', $customer->id);
                $u->setAttribute('customer_code', $customer->customer_code ?: ($customer->customer_id ?? ('CUST-' . $customer->id)));
                $u->setAttribute('package_name', $customer->package?->name);
                $u->setAttribute('area_name', $customer->areaModel?->name ?: $customer->area);
                $u->setAttribute('user_type', 'pppoe');
            } elseif ($voucher = $voucherMap->get($u->username)) {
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
        ]);
    }

    /**
     * Disconnect a specific user via CoA / Disconnect-Request, with RouterOS API fallback
     */
    public function disconnect(Request $request, RadiusService $radiusService): RedirectResponse
    {
        $validated = $request->validate([
            'username' => 'required|string',
            'code' => 'nullable|string',
            'nasipaddress' => 'nullable|string',
        ]);

        $username = trim($validated['username']);
        $code = trim($request->input('code', ''));
        $count = $radiusService->disconnect($username);

        if ($count === 0 && !empty($code) && strcasecmp($code, $username) !== 0) {
            $count = $radiusService->disconnect($code);
        }

        // Fallback: Disconnect langsung via RouterOS API jika radclient/CoA tidak merespons
        if ($count === 0) {
            try {
                $client = app(RouterOsApiClient::class);
                $nases = Nas::forCurrentCompany()->get();

                if (!empty($validated['nasipaddress'])) {
                    $targetIp = \App\Support\NasAddress::ip($validated['nasipaddress']);
                    $nases = $nases->sortByDesc(fn ($n) => ($n->nasname === $targetIp || $n->vpn_ip === $targetIp) ? 1 : 0);
                }

                $ports = Router::whereNotNull('nas_id')->pluck('api_port', 'nas_id');
                $targets = array_unique(array_filter([$username, $code]));

                foreach ($nases as $nas) {
                    $host = $nas->apiHost();
                    $user = $nas->api_user;
                    $pass = (string) $nas->api_password;
                    $port = (int) ($ports->get($nas->id) ?: 8728);
                    if (!$host || !$user || !$pass) continue;

                    try {
                        $client->connect($host, $port, $user, $pass, (float) config('radius.api_timeout', 3.0));
                        foreach ($targets as $target) {
                            $pppRows = $client->command('/ppp/active/print', ['?name' => $target, '.proplist' => '.id'])['rows'] ?? [];
                            foreach ($pppRows as $pr) {
                                if (!empty($pr['.id'])) {
                                    $client->command('/ppp/active/remove', ['.id' => $pr['.id']]);
                                    $count++;
                                }
                            }
                            $hsRows = $client->command('/ip/hotspot/active/print', ['?user' => $target, '.proplist' => '.id'])['rows'] ?? [];
                            foreach ($hsRows as $hr) {
                                if (!empty($hr['.id'])) {
                                    $client->command('/ip/hotspot/active/remove', ['.id' => $hr['.id']]);
                                    $count++;
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                    } finally {
                        $client->close();
                    }

                    if ($count > 0) break;
                }
            } catch (\Throwable $e) {}
        }

        if ($count > 0) {
            \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v1');
            return redirect()->back()
                ->with('success', "Berhasil memutuskan sesi untuk pengguna {$username}. Sesi telah ditutup.");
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
            $user && ($isAdmin || $user->can('customers_active_suspend') || $user->can('menu_routers') || $user->can('menu_radius_nas')),
            403,
            'Anda tidak memiliki izin untuk melakukan kick massal.'
        );

        $validated = $request->validate([
            'targets' => 'required|array|min:1|max:50',
            'targets.*.username' => 'required|string|max:191',
            'targets.*.customer_id' => 'nullable|integer',
            'targets.*.code' => 'nullable|string|max:191',
            'targets.*.name' => 'nullable|string|max:191',
            'targets.*.nas_ip' => 'nullable|string|max:64',
            'sync_radius' => 'nullable|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        $syncRadius = (bool) ($validated['sync_radius'] ?? false);
        $reason = trim((string) ($validated['reason'] ?? ''));

        // Deduplikasi target berdasarkan username (case-insensitive)
        $targets = [];
        $seen = [];
        foreach ($validated['targets'] as $item) {
            $u = trim((string) ($item['username'] ?? ''));
            if ($u === '' || $u === '-') continue;
            $key = mb_strtolower($u);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $targets[$key] = [
                'username' => $u,
                'code' => trim((string) ($item['code'] ?? '')),
                'name' => trim((string) ($item['name'] ?? $u)),
                'customer_id' => !empty($item['customer_id']) ? (int) $item['customer_id'] : null,
                'nas_ip' => trim((string) ($item['nas_ip'] ?? '')),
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
        foreach ($targets as $key => $t) {
            $username = $t['username'];
            $code = $t['code'];
            $cid = $t['customer_id'];

            if ($accessibleCustomerIds !== null && (!$cid || !isset($accessibleCustomerIds[$cid]))) {
                $results[$key] = [
                    'username' => $username,
                    'name' => $t['name'],
                    'customer_id' => $cid,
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
                try {
                    $radiusService->syncCustomer($customersMap->get($cid));
                    $synced = true;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("[RADIUS BULK] Sync profile {$username} gagal: " . $e->getMessage());
                }
            }

            $sessions = $onlineSessionsByUser->get($key)
                ?? ($code !== '' ? $onlineSessionsByUser->get(mb_strtolower($code)) : null);

            $coaOk = false;
            if ($sessions && $sessions->isNotEmpty()) {
                foreach ($sessions as $session) {
                    if ($radiusService->disconnectSession($session)) {
                        $coaOk = true;
                    }
                }
                if ($coaOk) {
                    $closeNames = array_values(array_unique(array_filter([$username, $code])));
                    RadAcct::online()->whereIn('username', $closeNames)->update([
                        'acctstoptime' => now(),
                        'acctterminatecause' => 'Admin-Reset',
                    ]);
                }
            } elseif ($t['nas_ip'] !== '') {
                $targetIp = \App\Support\NasAddress::ip($t['nas_ip']);
                if ($targetIp && isset($nasByIp[$targetIp])) {
                    if ($radiusService->sendDisconnectToNas($nasByIp[$targetIp], $username, null, $targetIp)) {
                        $coaOk = true;
                        RadAcct::online()->where('username', $username)->update([
                            'acctstoptime' => now(),
                            'acctterminatecause' => 'Admin-Reset',
                        ]);
                    }
                }
            }

            if ($coaOk) {
                $results[$key] = [
                    'username' => $username,
                    'name' => $t['name'],
                    'customer_id' => $cid,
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
                ]);
            }
        }

        // Phase C: Pooled RouterOS API Fallback (1 koneksi per NAS untuk seluruh sisa batch)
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

                    // Ambil daftar active PPP & Hotspot sekaligus per NAS (jauh lebih cepat dari query 1 per 1)
                    $pppMap = [];
                    $pppRows = $client->command('/ppp/active/print', ['.proplist' => '.id,name'])['rows'] ?? [];
                    foreach ($pppRows as $pr) {
                        if (!empty($pr['.id']) && !empty($pr['name'])) {
                            $pppMap[mb_strtolower(trim((string) $pr['name']))][] = $pr['.id'];
                        }
                    }

                    $hsMap = [];
                    $hsRows = $client->command('/ip/hotspot/active/print', ['.proplist' => '.id,user'])['rows'] ?? [];
                    foreach ($hsRows as $hr) {
                        if (!empty($hr['.id']) && !empty($hr['user'])) {
                            $hsMap[mb_strtolower(trim((string) $hr['user']))][] = $hr['.id'];
                        }
                    }

                    foreach ($remainingForApi as $key => $rem) {
                        $matchKeys = array_values(array_unique(array_filter([
                            mb_strtolower($rem['username']),
                            $rem['code'] !== '' ? mb_strtolower($rem['code']) : null,
                        ])));

                        $removed = 0;
                        foreach ($matchKeys as $mk) {
                            foreach ($pppMap[$mk] ?? [] as $id) {
                                $client->command('/ppp/active/remove', ['.id' => $id]);
                                $removed++;
                            }
                            foreach ($hsMap[$mk] ?? [] as $id) {
                                $client->command('/ip/hotspot/active/remove', ['.id' => $id]);
                                $removed++;
                            }
                        }

                        if ($removed > 0) {
                            $closeNames = array_values(array_unique(array_filter([$rem['username'], $rem['code']])));
                            RadAcct::online()->whereIn('username', $closeNames)->update([
                                'acctstoptime' => now(),
                                'acctterminatecause' => 'Admin-Reset',
                            ]);

                            $results[$key] = [
                                'username' => $rem['username'],
                                'name' => $rem['name'],
                                'customer_id' => $rem['customer_id'],
                                'ok' => true,
                                'already_offline' => false,
                                'synced' => $rem['synced'],
                                'method' => 'RouterOS API',
                                'message' => $rem['synced'] ? 'Profil disinkronkan & sesi diputus via API' : 'Sesi berhasil diputus via RouterOS API',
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

            // Sisa target yang tidak ditemukan di NAS mana pun
            foreach ($remainingForApi as $key => $rem) {
                if ($queriedNases > 0 && !$rem['had_radacct']) {
                    $results[$key] = [
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
                        'ok' => true,
                        'already_offline' => true,
                        'synced' => $rem['synced'],
                        'method' => 'Sudah Offline',
                        'message' => 'Sesi tidak ditemukan aktif di NAS (sudah terputus)',
                    ];
                } elseif ($queriedNases > 0 && $rem['had_radacct']) {
                    // Stale RadAcct session (tidak ada lagi di MikroTik aktif) -> bersihkan agar sinkron
                    $closeNames = array_values(array_unique(array_filter([$rem['username'], $rem['code']])));
                    RadAcct::online()->whereIn('username', $closeNames)->update([
                        'acctstoptime' => now(),
                        'acctterminatecause' => 'Admin-Reset',
                    ]);
                    $results[$key] = [
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
                        'ok' => true,
                        'already_offline' => true,
                        'synced' => $rem['synced'],
                        'method' => 'Bersihkan Sesi',
                        'message' => 'Sesi stale di RADIUS dibersihkan (sudah offline di NAS)',
                    ];
                } else {
                    $results[$key] = [
                        'username' => $rem['username'],
                        'name' => $rem['name'],
                        'customer_id' => $rem['customer_id'],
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
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v1');

        $orderedResults = [];
        $kicked = 0;
        $alreadyOffline = 0;
        $failed = 0;
        $kickedUsers = [];

        foreach ($targets as $key => $t) {
            $res = $results[$key] ?? [
                'username' => $t['username'],
                'name' => $t['name'],
                'customer_id' => $t['customer_id'],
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
}
