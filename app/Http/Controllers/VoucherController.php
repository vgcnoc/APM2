<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Models\Customer;
use App\Models\Reseller;
use App\Models\Radius\RadAcct;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Illuminate\Support\Str;

class VoucherController extends Controller
{
    public const MAX_FILTERED_PRINT = 5000;

    public function free(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_vouchers_free') && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka Menu Voucher Gratis.');
        }

        // Jalankan pengecekan voucher expired terlebih dahulu (dithrottle 45s pada GET)
        self::checkAndExpireVouchers(false);

        // Online Usernames & Sessions dari VizBillRadius (pisahkan sesi Hotspot dari PPPoE, normalisasi case-insensitive)
        $onlineSessions = collect();
        $onlineSessionCounts = [];
        $onlineUsernames = [];
        $hotspotOnlineUsernames = [];
        $hotspotOnlineUsernamesLower = [];
        try {
            $rawHotspotOnline = RadAcct::online()
                ->fresh()
                ->orderByDesc('acctstarttime')
                ->get()
                ->filter(function ($s) {
                    $proto = strtoupper(trim((string) ($s->framedprotocol ?? '')));
                    return $proto !== 'PPP';
                });
            foreach ($rawHotspotOnline as $sess) {
                $uKey = strtolower(trim((string) $sess->username));
                if ($uKey === '') {
                    continue;
                }
                $onlineSessionCounts[$uKey] = ($onlineSessionCounts[$uKey] ?? 0) + 1;
            }
            $onlineSessions = $rawHotspotOnline
                ->unique(fn ($s) => strtolower(trim((string) $s->username)))
                ->keyBy(fn ($s) => strtolower(trim((string) $s->username)));
            $hotspotOnlineUsernamesLower = $onlineSessions->keys()->filter()->values()->all();
            $onlineUsernames = $onlineSessions->map(fn ($s) => trim((string) $s->username))->values()->all();
            $hotspotOnlineUsernames = $onlineUsernames;
        } catch (\Exception $e) {
            $onlineSessions = collect();
            $onlineSessionCounts = [];
            $onlineUsernames = [];
            $hotspotOnlineUsernames = [];
            $hotspotOnlineUsernamesLower = [];
        }

        // 1. Query Data Voucher Gratis (Hasil Generate & Khusus, Murni Non-Pelanggan ONT)
        $voucherQuery = Voucher::with(['profile', 'customer.areaModel', 'reseller.customer'])
            ->where(function($q) {
                $q->where('is_free', true)
                  ->orWhere('payment_method', 'free')
                  ->orWhereHas('profile', function($pq) {
                      $pq->where('price', 0);
                  });
            })
            ->whereDoesntHave('profile', function($pq) {
                $pq->where('is_customer_free', true)
                   ->orWhere('duration', 'Mengikuti Pelanggan')
                   ->orWhere('name', 'Hotspot Gratis Pelanggan');
            });

        if ($request->filled('search')) {
            $search = $request->search;
            $voucherQuery->where(function($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('buyer_name', 'like', "%{$search}%")
                  ->orWhere('buyer_phone', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%")
                          ->orWhere('customer_code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('reseller.customer', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('reseller.user', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('creator', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'online') {
                if (empty($hotspotOnlineUsernamesLower)) {
                    $voucherQuery->whereRaw('1 = 0');
                } else {
                    $voucherQuery->where('status', 'used')
                        ->where(function($q) use ($hotspotOnlineUsernamesLower) {
                            $q->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(username))'), $hotspotOnlineUsernamesLower)
                              ->orWhereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(code))'), $hotspotOnlineUsernamesLower);
                        });
                }
            } elseif ($request->status === 'offline') {
                $voucherQuery->where('status', 'used');
                if (!empty($hotspotOnlineUsernamesLower)) {
                    $voucherQuery->where(function($q) use ($hotspotOnlineUsernamesLower) {
                        $q->whereNotIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(username))'), $hotspotOnlineUsernamesLower)
                          ->whereNotIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(code))'), $hotspotOnlineUsernamesLower);
                    });
                }
            } else {
                $voucherQuery->where('status', $request->status);
            }
        } elseif ($request->tab === 'expired') {
            $voucherQuery->where('status', 'expired');
        }

        if ($request->filled('profile_id')) {
            $voucherQuery->where('voucher_profile_id', $request->profile_id);
        }

        $vouchers = $voucherQuery->latest('id')->paginate(20, ['*'], 'vouchers_page')->withQueryString();

        // Lampirkan data sesi aktif mandiri VizBillRadius ke setiap voucher gratis (case-insensitive)
        $vouchers->getCollection()->transform(function ($v) use ($onlineSessions) {
            $uKey = strtolower(trim((string) ($v->username ?? '')));
            $cKey = strtolower(trim((string) ($v->code ?? '')));
            $s = ($uKey !== '' ? $onlineSessions->get($uKey) : null)
                ?? ($cKey !== '' ? $onlineSessions->get($cKey) : null);
            if ($s) {
                $v->is_online = true;
                $v->online_session = [
                    'radacctid' => $s->radacctid,
                    'ip_address' => $s->framedipaddress ?? '-',
                    'mac_address' => $s->callingstationid ?? '-',
                    'nas_ip' => $s->nasipaddress ?? '-',
                    'uptime' => $s->liveSessionTime(),
                    'download' => (int) ($s->acctoutputoctets ?? 0),
                    'upload' => (int) ($s->acctinputoctets ?? 0),
                    'login_time' => $s->acctstarttime ? $s->acctstarttime->toIso8601String() : null,
                ];
            } else {
                $v->is_online = false;
                $v->online_session = null;
            }
            return $v;
        });

        // 2. Query Data Pelanggan Hotspot Gratis (Murni Pelanggan PPPoE ONT — kecualikan paket Hotspot/Member agar 100% konsisten dengan Sinkronisasi Massal)
        $applyFreeHotspotOntScope = function ($query) {
            return $query->whereHas('ont', function ($q) {
                $q->where('free_hotspot', true)
                  ->where(function ($m) {
                      $m->whereNull('access_mode')
                        ->orWhereRaw("UPPER(access_mode) NOT LIKE '%HOTSPOT%' AND UPPER(access_mode) != 'MEMBER'");
                  });
            })->whereDoesntHave('package', function ($pq) {
                $pq->whereRaw("LOWER(COALESCE(access_mode, '')) = 'hotspot'");
            });
        };

        $customerQuery = $applyFreeHotspotOntScope(Customer::with(['ont', 'areaModel', 'package']));
            
        if ($request->filled('search_customer')) {
            $searchCust = $request->search_customer;
            $customerQuery->where(function($q) use ($searchCust) {
                $q->where('name', 'like', "%{$searchCust}%")
                  ->orWhere('customer_code', 'like', "%{$searchCust}%")
                  ->orWhereHas('ont', function($subQ) use ($searchCust) {
                      $subQ->where('hotspot_user', 'like', "%{$searchCust}%");
                  });
            });
        }

        if ($request->filled('connection_status')) {
            if ($request->connection_status === 'online') {
                if (empty($hotspotOnlineUsernamesLower)) {
                    $customerQuery->whereRaw('1 = 0');
                } else {
                    $customerQuery->whereHas('ont', function($q) use ($hotspotOnlineUsernamesLower) {
                        $q->where('free_hotspot', true)
                          ->whereNotNull('hotspot_user')
                          ->where('hotspot_user', '!=', '')
                          ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(hotspot_user))'), $hotspotOnlineUsernamesLower)
                          ->where(function ($sub) {
                              $sub->whereNull('pppoe_user')
                                  ->orWhereRaw('LOWER(TRIM(hotspot_user)) != LOWER(TRIM(pppoe_user))');
                          });
                    });
                }
            } elseif ($request->connection_status === 'offline') {
                if (!empty($hotspotOnlineUsernamesLower)) {
                    $customerQuery->whereHas('ont', function($q) use ($hotspotOnlineUsernamesLower) {
                        $q->where('free_hotspot', true)->where(function($sq) use ($hotspotOnlineUsernamesLower) {
                            $sq->whereNotIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(hotspot_user))'), $hotspotOnlineUsernamesLower)
                               ->orWhereNull('hotspot_user')
                               ->orWhere('hotspot_user', '')
                               ->orWhereRaw('(pppoe_user IS NOT NULL AND LOWER(TRIM(hotspot_user)) = LOWER(TRIM(pppoe_user)))');
                        });
                    });
                }
            }
        }
        
        // Urutkan berdasarkan input/perubahan fasilitas hotspot pada ONT, bukan
        // tanggal pelanggan dibuat. Dengan begitu aktivasi yang baru diinput selalu
        // tampil paling atas pada tab Hotspot Gratis Pelanggan ONT.
        $latestHotspotInput = \App\Models\Ont::query()
            ->selectRaw('COALESCE(onts.updated_at, onts.created_at)')
            ->whereColumn('onts.customer_id', 'customers.id')
            ->where('onts.free_hotspot', true)
            ->orderByDesc('onts.updated_at')
            ->limit(1);

        $customers = $customerQuery
            ->orderByDesc($latestHotspotInput)
            ->orderByDesc('customers.id')
            ->paginate(15, ['*'], 'customers_page')
            ->withQueryString();

        // Lampirkan status kesiapan & sesi Hotspot murni untuk setiap pelanggan ONT di halaman ini (case-insensitive)
        $radiusService = app(RadiusService::class);
        $pageHotspotUsersLower = $customers->getCollection()
            ->map(fn ($c) => strtolower(trim((string) ($c->ont?->hotspot_user ?? ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $syncedRadUsers = [];
        if (!empty($pageHotspotUsersLower)) {
            try {
                if ($radiusService->enabled()) {
                    $syncedRadUsers = \App\Models\Radius\RadCheck::whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(username))'), $pageHotspotUsersLower)
                        ->pluck('username')
                        ->map(fn ($u) => strtolower(trim((string) $u)))
                        ->flip()
                        ->all();
                }
            } catch (\Throwable $e) {
                $syncedRadUsers = [];
            }
        }
        $hotspotOnlineLookup = array_flip($hotspotOnlineUsernamesLower);
        $customers->getCollection()->transform(function ($c) use ($radiusService, $syncedRadUsers, $hotspotOnlineLookup, $onlineSessions, $onlineSessionCounts) {
            $ont = $c->ont;
            $hsUser = trim((string) ($ont?->hotspot_user ?? ''));
            $hsUserLower = strtolower($hsUser);
            $isHsPkg = $radiusService->isHotspotPackageCustomer($c, $ont);
            $isConflict = $radiusService->isFreeHotspotConflictingWithPppoe($ont, $isHsPkg);

            if ($isConflict) {
                $c->hotspot_status = 'conflict';
            } elseif ($hsUser === '') {
                $c->hotspot_status = 'empty';
            } elseif ($c->connection_disabled || $c->status === 'suspended' || $c->service_status === 'isolir') {
                $c->hotspot_status = 'isolated';
            } elseif ($c->status !== 'active') {
                $c->hotspot_status = 'inactive';
            } elseif ($radiusService->enabled() && !isset($syncedRadUsers[$hsUserLower])) {
                $c->hotspot_status = 'unsynced';
            } else {
                $c->hotspot_status = 'ready';
            }

            $c->is_hotspot_online = (!$isConflict && $hsUserLower !== '' && isset($hotspotOnlineLookup[$hsUserLower]));
            $hsSess = $c->is_hotspot_online ? $onlineSessions->get($hsUserLower) : null;
            $c->hotspot_session = $hsSess ? [
                'radacctid' => $hsSess->radacctid,
                'username' => trim((string) ($hsSess->username ?? $hsUser)),
                'ip_address' => $hsSess->framedipaddress ?? '-',
                'mac_address' => $hsSess->callingstationid ?? '-',
                'nas_ip' => $hsSess->nasipaddress ?? '-',
                'uptime' => $hsSess->liveSessionTime(),
                'download' => (int) ($hsSess->acctoutputoctets ?? 0),
                'upload' => (int) ($hsSess->acctinputoctets ?? 0),
                'session_count' => (int) ($onlineSessionCounts[$hsUserLower] ?? 1),
                'login_time' => $hsSess->acctstarttime ? $hsSess->acctstarttime->toIso8601String() : null,
            ] : null;
            return $c;
        });

        // 3. Statistik Voucher Gratis (Hasil Generate)
        $statsBase = Voucher::query()
            ->where(function($q) {
                $q->where('is_free', true)
                  ->orWhere('payment_method', 'free')
                  ->orWhereHas('profile', function($pq) {
                      $pq->where('price', 0);
                  });
            })
            ->whereDoesntHave('profile', function($pq) {
                $pq->where('is_customer_free', true)
                   ->orWhere('duration', 'Mengikuti Pelanggan')
                   ->orWhere('name', 'Hotspot Gratis Pelanggan');
            });

        $totalFree = (clone $statsBase)->count();
        $availableFree = (clone $statsBase)->where('status', 'available')->count();
        $usedFree = (clone $statsBase)->where('status', 'used')->count();
        $expiredFree = (clone $statsBase)->where('status', 'expired')->count();
        
        // HANYA hitung sesi online & offline untuk voucher yang berstatus 'used' (pernah/sedang login, case-insensitive)
        $usedUsernamesLower = (clone $statsBase)
            ->where('status', 'used')
            ->pluck('username')
            ->map(fn ($u) => strtolower(trim((string) $u)))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $onlineFree = count(array_intersect($hotspotOnlineUsernamesLower, $usedUsernamesLower));
        $offlineFree = max(0, $usedFree - $onlineFree);

        // Statistik Pelanggan ONT (Murni Pelanggan PPPoE ONT dengan fasilitas Free Hotspot, tanpa false-positive PPPoE & tanpa paket Hotspot/Member)
        $baseCustQuery = $applyFreeHotspotOntScope(Customer::query());
        $ontTotal = (clone $baseCustQuery)->count();
        $ontOnline = !empty($hotspotOnlineUsernamesLower)
            ? (clone $baseCustQuery)->whereHas('ont', function ($q) use ($hotspotOnlineUsernamesLower) {
                $q->where('free_hotspot', true)
                  ->whereNotNull('hotspot_user')
                  ->where('hotspot_user', '!=', '')
                  ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(hotspot_user))'), $hotspotOnlineUsernamesLower)
                  ->where(function ($sub) {
                      $sub->whereNull('pppoe_user')
                          ->orWhereRaw('LOWER(TRIM(hotspot_user)) != LOWER(TRIM(pppoe_user))');
                  });
            })->count()
            : 0;
        $ontOffline = max(0, $ontTotal - $ontOnline);
        $ontConflict = (clone $baseCustQuery)->whereHas('ont', function ($q) {
            $q->where('free_hotspot', true)
              ->whereNotNull('pppoe_user')->where('pppoe_user', '!=', '')
              ->whereNotNull('hotspot_user')->where('hotspot_user', '!=', '')
              ->whereRaw('LOWER(TRIM(hotspot_user)) = LOWER(TRIM(pppoe_user))')
              ->where(function ($m) {
                  $m->whereNull('access_mode')
                    ->orWhereRaw("UPPER(access_mode) NOT LIKE '%HOTSPOT%' AND UPPER(access_mode) != 'MEMBER'");
              });
        })->whereDoesntHave('package', fn ($pq) => $pq->whereRaw("LOWER(COALESCE(access_mode, '')) = 'hotspot'"))->count();
        $ontEmpty = (clone $baseCustQuery)->whereHas('ont', function ($q) {
            $q->where('free_hotspot', true)
              ->where(function ($sub) {
                  $sub->whereNull('hotspot_user')->orWhere('hotspot_user', '');
              })
              ->where(function ($m) {
                  $m->whereNull('access_mode')
                    ->orWhereRaw("UPPER(access_mode) NOT LIKE '%HOTSPOT%' AND UPPER(access_mode) != 'MEMBER'");
              });
        })->whereDoesntHave('package', fn ($pq) => $pq->whereRaw("LOWER(COALESCE(access_mode, '')) = 'hotspot'"))->count();

        // 4. Profil Voucher yang tersedia (Hanya profil non-pelanggan ONT)
        $freeProfiles = VoucherProfile::where('is_customer_free', false)
            ->where('duration', '!=', 'Mengikuti Pelanggan')
            ->where('name', '!=', 'Hotspot Gratis Pelanggan')
            ->where('price', 0)
            ->get();

        $allProfiles = VoucherProfile::where('is_customer_free', false)
            ->where('duration', '!=', 'Mengikuti Pelanggan')
            ->where('name', '!=', 'Hotspot Gratis Pelanggan')
            ->get();

        $freeProfile = $freeProfiles->first() ?? $allProfiles->first();

        $resellers = Reseller::with('customer')->get();
        $customerList = Customer::select('id', 'name', 'customer_code')->where('status', 'active')->limit(150)->get();

        return Inertia::render('Vouchers/Free/Index', [
            'vouchers' => $vouchers,
            'customers' => $customers,
            'freeProfile' => $freeProfile,
            'freeProfiles' => $freeProfiles,
            'allProfiles' => $allProfiles,
            'resellers' => $resellers,
            'customerList' => $customerList,
            'onlineUsernames' => $onlineUsernames,
            'stats' => [
                'total' => $totalFree,
                'available' => $availableFree,
                'used' => $usedFree,
                'expired' => $expiredFree,
                'online' => $onlineFree,
                'offline' => $offlineFree,
                'customer_count' => $ontTotal,
                'ont_online' => $ontOnline,
                'ont_offline' => $ontOffline,
                'ont_conflict' => $ontConflict,
                'ont_empty' => $ontEmpty,
            ],
            'filters' => $request->only(['search', 'status', 'profile_id', 'tab', 'search_customer', 'connection_status'])
        ]);
    }

    /**
     * Otomatis deteksi voucher yang waktu durasi / masa aktifnya sudah habis,
     * tandai sebagai expired, dan putuskan dari RADIUS.
     */
    public static function checkAndExpireVouchers(bool $force = true): int
    {
        $lockCompany = (app()->has('forced_company_id') && (int) app('forced_company_id') > 0)
            ? (int) app('forced_company_id')
            : session('active_company_id');
        if (!$lockCompany || $lockCompany === 'all') {
            $lockCompany = auth()->user()?->company_id ?: 'global';
        }
        if (!$force && !\Illuminate\Support\Facades\Cache::add("vouchers:auto_expire_check_lock:{$lockCompany}", 1, 45)) {
            return 0;
        }

        try {
            $vouchers = Voucher::with('profile')
                ->where('status', '!=', 'expired')
                ->whereHas('profile', function ($q) {
                    $q->whereNotNull('duration')
                      ->where('duration', '!=', '')
                      ->where('duration', '!=', 'Mengikuti Pelanggan');
                })
                ->get();

            if ($vouchers->isEmpty()) {
                return 0;
            }

            // Kumpulkan semua username dan code dari voucher
            $usernames = $vouchers->flatMap(function ($v) {
                return [$v->username, $v->code];
            })->filter()->unique()->values()->toArray();

            $accts = collect();
            if (!empty($usernames)) {
                try {
                    $rawAccts = \App\Models\Radius\RadAcct::whereIn('username', $usernames)->get();
                    foreach ($rawAccts as $ra) {
                        $uKey = strtolower(trim((string)$ra->username));
                        if (!$accts->has($uKey)) {
                            $accts->put($uKey, collect());
                        }
                        $accts->get($uKey)->push($ra);
                    }
                } catch (\Exception $e) {
                    $accts = collect();
                }
            }

            $expiredCount = 0;
            $radius = null;

            foreach ($vouchers as $voucher) {
                $isUnlimitedProfile = $voucher->profile?->isUnlimited() ?? false;
                $durationLimit = $isUnlimitedProfile ? null : RadiusService::parseDuration($voucher->profile?->duration);
                if (!$isUnlimitedProfile && (!$durationLimit || $durationLimit <= 0)) {
                    continue;
                }

                $uKey = strtolower(trim((string)$voucher->username));
                $cKey = strtolower(trim((string)$voucher->code));
                $userAccts = $accts->get($uKey) ?? $accts->get($cKey);
                $totalTime = 0;
                $firstLogin = null;
                $lastLogout = null;
                $hasTimeoutCause = false;

                if ($userAccts && $userAccts->isNotEmpty()) {
                    foreach ($userAccts as $acct) {
                        if (!$firstLogin || $acct->acctstarttime < $firstLogin) {
                            $firstLogin = $acct->acctstarttime;
                        }
                        if (!$lastLogout || $acct->acctstoptime > $lastLogout) {
                            $lastLogout = $acct->acctstoptime;
                        }

                        $totalTime += $acct->liveSessionTime();

                        if (in_array(strtolower($acct->acctterminatecause ?? ''), ['session-timeout', 'expired'])) {
                            $hasTimeoutCause = true;
                        }
                    }
                }

                $isExpired = false;
                $expiredAt = null;

                if (!$isUnlimitedProfile) {
                    // 1. Cek jika sesi di RADIUS dihentikan karena session-timeout / expired
                    if ($hasTimeoutCause) {
                        $isExpired = true;
                        $expiredAt = $lastLogout ?? now();
                    }
                    // 2. Cek akumulasi waktu pemakaian sesi di RADIUS
                    elseif ($totalTime >= $durationLimit) {
                        $isExpired = true;
                        $expiredAt = $lastLogout ?? now();
                    }
                    // 3. Cek selisih waktu sejak first login di RADIUS
                    elseif ($firstLogin) {
                        $calcExpire = \Carbon\Carbon::parse($firstLogin)->addSeconds($durationLimit);
                        if (now()->greaterThanOrEqualTo($calcExpire)) {
                            $isExpired = true;
                            $expiredAt = $calcExpire;
                        }
                    }
                    // 4. Cek selisih waktu sejak voucher berstatus 'used' (used_at)
                    // Sangat penting jika log accounting RADIUS sudah ter-purge atau koneksi offline
                    elseif ($voucher->status === 'used' && $voucher->used_at) {
                        $calcExpire = \Carbon\Carbon::parse($voucher->used_at)->addSeconds($durationLimit);
                        if (now()->greaterThanOrEqualTo($calcExpire)) {
                            $isExpired = true;
                            $expiredAt = $calcExpire;
                        }
                    }
                }

                if ($isExpired) {
                    $voucher->status = 'expired';
                    $voucher->used_at = $expiredAt ?? $voucher->used_at ?? now();
                    $voucher->save();

                    try {
                        if (!$radius) {
                            $radius = app(RadiusService::class);
                        }
                        if ($voucher->username && !$radius->isProtectedCustomerCredentialForVoucher($voucher, $voucher->username)) {
                            $radius->disconnect($voucher->username);
                            $radius->removeUser($voucher->username);
                        }
                        if ($voucher->code && $voucher->code !== $voucher->username && !$radius->isProtectedCustomerCredentialForVoucher($voucher, $voucher->code)) {
                            $radius->disconnect($voucher->code);
                            $radius->removeUser($voucher->code);
                        }
                    } catch (\Throwable $e) {}

                    $expiredCount++;
                } else {
                    if ($voucher->status === 'available' && ($firstLogin || $totalTime > 0)) {
                        // Jika voucher sudah mulai digunakan tetapi belum habis, set status used
                        $voucher->status = 'used';
                        $voucher->used_at = $firstLogin ?? now();
                        $voucher->save();
                    }

                    // Enforce Shared Users Cerdas: Jangan sampai perangkat aktif melebihi batas kuota profil!
                    // Lewati bila kode voucher sama dengan kredensial PPPoE/Hotspot pelanggan (mis. paket 5 device)
                    if ($userAccts && $voucher->profile) {
                        if (!$radius) {
                            $radius = app(RadiusService::class);
                        }
                        if (!$radius->isProtectedCustomerCredentialForVoucher($voucher)) {
                            $sharedLimit = max(1, (int) ($voucher->profile->shared_users ?? 1));
                            $onlineSessions = $userAccts->filter(fn ($acct) => empty($acct->acctstoptime))->sortByDesc('acctstarttime');
                            if ($onlineSessions->count() > $sharedLimit) {
                                try {
                                    $excessSessions = $onlineSessions->slice($sharedLimit);
                                    foreach ($excessSessions as $excess) {
                                        $radius->disconnectSession($excess->radacctid);
                                    }
                                } catch (\Throwable $e) {}
                            }
                        }
                    }
                }
            }

            return $expiredCount;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Error checkAndExpireVouchers: ' . $e->getMessage());
            return 0;
        }
    }

    private function applyPaidVoucherFilter($query): void
    {
        $query->where('vouchers.is_free', false)
            ->where(function ($q) {
                $q->whereNull('vouchers.payment_method')
                  ->orWhere('vouchers.payment_method', '!=', 'free');
            })
            ->whereDoesntHave('profile', function ($pq) {
                $pq->where('is_customer_free', true)
                   ->orWhere('duration', 'Mengikuti Pelanggan')
                   ->orWhere('name', 'Hotspot Gratis Pelanggan')
                   ->orWhere('price', 0);
            });
    }

    /** Read-only session names shared by the list and filtered print; never expire or kick users here. */
    private function onlineVoucherUsernames(): array
    {
        try {
            $raw = \App\Models\Radius\RadAcct::online()->fresh()->pluck('username')->toArray();
            $norm = [];
            foreach ($raw as $u) {
                $clean = trim((string) $u);
                if ($clean === '') {
                    continue;
                }
                $norm[] = $clean;
                $norm[] = strtolower($clean);
                $atPos = strpos($clean, '@');
                if ($atPos !== false && $atPos > 0) {
                    $base = substr($clean, 0, $atPos);
                    $norm[] = $base;
                    $norm[] = strtolower($base);
                }
            }
            return array_values(array_unique($norm));
        } catch (\Exception $e) {
            return [];
        }
    }

    /** Keep bulk printing identical to the applied list filters, without pagination. */
    private function applyPaidListFilters($query, Request $request, string $category, array $onlineUsernames)
    {
        $this->applyPaidVoucherFilter($query);
        $this->applySaleCategoryFilter($query, $category);

        if ($request->filled('profile_id')) {
            $query->where('vouchers.voucher_profile_id', $request->profile_id);
        }

        if ($request->filled('status')) {
            if ($request->status === 'online') {
                if (empty($onlineUsernames)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $lowerOnline = array_values(array_unique(array_map('strtolower', $onlineUsernames)));
                    $query->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(COALESCE(vouchers.username, "")))'), $lowerOnline);
                }
            } elseif ($request->status === 'offline') {
                $query->where('vouchers.status', 'used');
                if (!empty($onlineUsernames)) {
                    $lowerOnline = array_values(array_unique(array_map('strtolower', $onlineUsernames)));
                    $query->where(function ($q) use ($lowerOnline) {
                        $q->whereNotIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(COALESCE(vouchers.username, "")))'), $lowerOnline)
                          ->orWhereNull('vouchers.username');
                    });
                }
            } elseif ($request->status === 'kasbon') {
                $query->where('vouchers.payment_method', 'kasbon')
                    ->whereNull('vouchers.kasbon_paid_at');
            } elseif ($request->status === 'consignment') {
                $query->where('vouchers.payment_method', 'consignment');
            } elseif ($request->status === 'consignment_unsettled') {
                $query->where('vouchers.payment_method', 'consignment')
                    ->where(function ($q) {
                        $q->where('vouchers.status', 'used')
                          ->orWhereNotNull('vouchers.used_at');
                    })
                    ->whereNull('vouchers.consignment_settled_at');
            } elseif ($request->status === 'consignment_settled') {
                $query->where('vouchers.payment_method', 'consignment')
                    ->whereNotNull('vouchers.consignment_settled_at');
            } else {
                $query->where('vouchers.status', $request->status);
            }
        }
        
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('vouchers.code', 'like', "%{$search}%")
                  ->orWhere('vouchers.username', 'like', "%{$search}%")
                  ->orWhere('vouchers.buyer_name', 'like', "%{$search}%")
                  ->orWhere('vouchers.buyer_phone', 'like', "%{$search}%")
                  ->orWhereHas('reseller.customer', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('reseller.user', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('creator', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Filter Pemilik / Reseller (hindari konflik dengan kategori yang dipilih)
        $effectiveResellerFilter = $request->input('reseller_id', '');
        if ($category === 'office') {
            $effectiveResellerFilter = '';
        } elseif (in_array($category, ['consignment', 'reseller'], true) && $effectiveResellerFilter === 'system') {
            $effectiveResellerFilter = '';
        }

        if ($effectiveResellerFilter !== '') {
            if ($effectiveResellerFilter === 'system') {
                $query->whereNull('vouchers.reseller_id');
            } else {
                $query->where('vouchers.reseller_id', $effectiveResellerFilter);
            }
        }

        // Filter Wilayah / Area
        if ($request->filled('area_id')) {
            $areaId = $request->area_id;
            $selectedArea = \App\Models\Area::find($areaId);
            $areaName = $selectedArea ? $selectedArea->name : null;

            $query->where(function ($q) use ($areaId, $areaName) {
                $q->whereHas('reseller.customer', function ($sub) use ($areaId, $areaName) {
                    $sub->where('area_id', $areaId);
                    if ($areaName) {
                        $sub->orWhere('area', $areaName);
                    }
                })->orWhereHas('customer', function ($sub) use ($areaId, $areaName) {
                    $sub->where('area_id', $areaId);
                    if ($areaName) {
                        $sub->orWhere('area', $areaName);
                    }
                });
            });
        }
        
        // Filter Rentang Tanggal Generate
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('vouchers.created_at', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
        } elseif ($request->filled('start_date')) {
            $query->where('vouchers.created_at', '>=', $request->start_date . ' 00:00:00');
        } elseif ($request->filled('end_date')) {
            $query->where('vouchers.created_at', '<=', $request->end_date . ' 23:59:59');
        }

        return $effectiveResellerFilter;
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']));
        $isResellerPortal = $this->isResellerPortalActor($user, $isAdminLike);

        if ($resp = $this->authorizeVoucherAccess($user, $isResellerPortal, $isAdminLike)) {
            return $resp;
        }

        // Jalankan pengecekan voucher expired terlebih dahulu (dithrottle 45s pada GET)
        self::checkAndExpireVouchers(false);

        $onlineUsernames = $this->onlineVoucherUsernames();

        $rawCategory = (string) $request->input('category', '');
        $allowedCategories = $isResellerPortal ? ['consignment', 'reseller'] : ['consignment', 'reseller', 'office'];
        $category = in_array($rawCategory, $allowedCategories, true) ? $rawCategory : '';

        $query = Voucher::with([
            'profile',
            'reseller.customer.areaModel',
            'reseller.user.area:id,name',
            'customer.areaModel',
            'creator:id,name,role',
            'kasbonInvoice:id,invoice_number,status,amount',
            'kasbonInvoice.payments:id,invoice_id,status,amount',
        ]);
        $effectiveResellerFilter = $this->applyPaidListFilters($query, $request, $category, $onlineUsernames);

        $this->applyResellerFilter($query);

        $vouchers = $query->latest('vouchers.id')->paginate(20)->withQueryString();

        if ($isAdminLike && session('login_portal') !== 'reseller') {
            $profiles = VoucherProfile::where('is_customer_free', false)
                ->where('duration', '!=', 'Mengikuti Pelanggan')
                ->where('name', '!=', 'Hotspot Gratis Pelanggan')
                ->orderBy('name')
                ->get();
        } else {
            $profiles = VoucherProfile::allowedForResellerUser($user);
        }

        $currentReseller = null;
        if ($isResellerPortal && $user) {
            $currentReseller = $this->getOrCreateReseller($user);
            if ($currentReseller) {
                $currentReseller->load('customer');
            }
        }

        $resellers = ($isResellerPortal && $user)
            ? collect()
            : \App\Models\Reseller::with(['customer.areaModel', 'user:id,name'])->get();
        $areas = ($isResellerPortal && $user)
            ? collect()
            : \App\Models\Area::orderBy('name')->get(['id', 'name']);

        // Query Dasar Statistik (sinkron dengan tabel Data Voucher + batasan user / reseller / area yang dipilih)
        $statsBasePreCategory = Voucher::query();
        $this->applyPaidVoucherFilter($statsBasePreCategory);
        $this->applyResellerFilter($statsBasePreCategory);

        if ($request->filled('area_id')) {
            $areaId = $request->area_id;
            $selectedArea = \App\Models\Area::find($areaId);
            $areaName = $selectedArea ? $selectedArea->name : null;

            $statsBasePreCategory->where(function ($q) use ($areaId, $areaName) {
                $q->whereHas('reseller.customer', function ($sub) use ($areaId, $areaName) {
                    $sub->where('area_id', $areaId);
                    if ($areaName) {
                        $sub->orWhere('area', $areaName);
                    }
                })->orWhereHas('customer', function ($sub) use ($areaId, $areaName) {
                    $sub->where('area_id', $areaId);
                    if ($areaName) {
                        $sub->orWhere('area', $areaName);
                    }
                });
            });
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $statsBasePreCategory->whereBetween('vouchers.created_at', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
        } elseif ($request->filled('start_date')) {
            $statsBasePreCategory->where('vouchers.created_at', '>=', $request->start_date . ' 00:00:00');
        } elseif ($request->filled('end_date')) {
            $statsBasePreCategory->where('vouchers.created_at', '<=', $request->end_date . ' 23:59:59');
        }

        // Hitung jumlah per kanal penjualan sebelum filter tab kategori diterapkan (sinkron dengan area/tanggal/reseller spesifik)
        $channelCountBase = clone $statsBasePreCategory;
        if ($effectiveResellerFilter !== '' && $effectiveResellerFilter !== 'system') {
            $channelCountBase->where('vouchers.reseller_id', $effectiveResellerFilter);
        }

        $categoryCounts = [
            'all' => (clone $channelCountBase)->count(),
            'consignment' => (clone $channelCountBase)->tap(fn ($q) => $this->applySaleCategoryFilter($q, 'consignment'))->count(),
            'reseller' => (clone $channelCountBase)->tap(fn ($q) => $this->applySaleCategoryFilter($q, 'reseller'))->count(),
            'office' => $isResellerPortal ? 0 : (clone $channelCountBase)->tap(fn ($q) => $this->applySaleCategoryFilter($q, 'office'))->count(),
        ];

        // Rincian Kasbon & Konsinyasi lintas kanal agar selalu terpisah jelas (Paket Reseller vs Dijual Kantor vs Konsinyasi)
        $kasbonNominalExpr = \Illuminate\Support\Facades\DB::raw(
            'CASE WHEN vouchers.reseller_id IS NOT NULL THEN ' .
            'CASE WHEN (COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0 ' .
            'THEN (COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) ELSE 0 END ' .
            'ELSE COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0) END'
        );

        $kasbonChannelBase = (clone $channelCountBase)
            ->where('vouchers.payment_method', 'kasbon')
            ->whereNull('vouchers.kasbon_paid_at')
            ->where('vouchers.is_free', false);

        $kasbonResellerBase = (clone $kasbonChannelBase)->tap(fn ($q) => $this->applySaleCategoryFilter($q, 'reseller'));
        $kasbonResellerCount = (clone $kasbonResellerBase)->count();
        $kasbonResellerNominal = (float) (clone $kasbonResellerBase)
            ->leftJoin('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
            ->sum($kasbonNominalExpr);

        $kasbonOfficeCount = 0;
        $kasbonOfficeNominal = 0.0;
        if (!$isResellerPortal) {
            $kasbonOfficeBase = (clone $kasbonChannelBase)->tap(fn ($q) => $this->applySaleCategoryFilter($q, 'office'));
            $kasbonOfficeCount = (clone $kasbonOfficeBase)->count();
            $kasbonOfficeNominal = (float) (clone $kasbonOfficeBase)
                ->leftJoin('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
                ->sum($kasbonNominalExpr);
        }

        $consignmentUnsettledBase = (clone $channelCountBase)
            ->where('vouchers.payment_method', 'consignment')
            ->where(function ($q) {
                $q->where('vouchers.status', 'used')
                  ->orWhereNotNull('vouchers.used_at');
            })
            ->whereNull('vouchers.consignment_settled_at')
            ->where('vouchers.is_free', false);
        $consignmentUnsettledCount = (clone $consignmentUnsettledBase)->count();
        $consPaidExpr = \Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'consignment_paid_amount')
            ? 'COALESCE(vouchers.consignment_paid_amount, 0)'
            : '0';
        $consignmentUnsettledNominal = (float) (clone $consignmentUnsettledBase)
            ->leftJoin('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
            ->sum(\Illuminate\Support\Facades\DB::raw(
                "CASE WHEN (COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) - {$consPaidExpr}) > 0 " .
                "THEN (COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) - {$consPaidExpr}) ELSE 0 END"
            ));

        // Statistik KPI utama mengikuti kategori + reseller aktif
        $statsBase = clone $statsBasePreCategory;
        $this->applySaleCategoryFilter($statsBase, $category);

        if ($effectiveResellerFilter !== '') {
            if ($effectiveResellerFilter === 'system') {
                $statsBase->whereNull('vouchers.reseller_id');
            } else {
                $statsBase->where('vouchers.reseller_id', $effectiveResellerFilter);
            }
        }

        $totalCount = (clone $statsBase)->count();
        $availableCount = (clone $statsBase)->where('vouchers.status', 'available')->count();
        $usedCount = (clone $statsBase)->where('vouchers.status', 'used')->count();
        $expiredCount = (clone $statsBase)->where('vouchers.status', 'expired')->count();
        $onlineCount = (clone $statsBase)->whereIn('vouchers.username', $onlineUsernames)->count();
        $offlineCount = (clone $statsBase)->where('vouchers.status', 'used')
            ->where(function ($q) use ($onlineUsernames) {
                $q->whereNotIn('vouchers.username', $onlineUsernames)
                  ->orWhereNull('vouchers.username');
            })
            ->count();

        // Nominal omset dari voucher terpakai / terjual (berbayar) - prioritaskan snapshot sell_price
        $totalNominalUsed = (float) (clone $statsBase)->where('vouchers.status', 'used')
            ->where('vouchers.is_free', false)
            ->leftJoin('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
            ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0)'));

        // Nominal potensi dari voucher yang tersedia (berbayar) - prioritaskan snapshot sell_price
        $totalNominalAvailable = (float) (clone $statsBase)->where('vouchers.status', 'available')
            ->where('vouchers.is_free', false)
            ->leftJoin('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
            ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(NULLIF(vouchers.sell_price, 0), voucher_profiles.price, 0)'));

        // Statistik Kasbon / Belum Lunas (mengikuti kategori & filter aktif)
        $kasbonBase = (clone $statsBase)
            ->where('vouchers.payment_method', 'kasbon')
            ->whereNull('vouchers.kasbon_paid_at')
            ->where('vouchers.is_free', false);
        $kasbonCount = (clone $kasbonBase)->count();
        $kasbonNominal = (float) (clone $kasbonBase)
            ->leftJoin('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
            ->sum($kasbonNominalExpr);

        $stats = [
            'total' => $totalCount,
            'available' => $availableCount,
            'used' => $usedCount,
            'expired' => $expiredCount,
            'online' => $onlineCount,
            'offline' => $offlineCount,
            'nominal_used' => $totalNominalUsed,
            'nominal_available' => $totalNominalAvailable,
            'kasbon_count' => $kasbonCount,
            'kasbon_nominal' => $kasbonNominal,
            'kasbon_reseller_count' => $kasbonResellerCount,
            'kasbon_reseller_nominal' => $kasbonResellerNominal,
            'kasbon_office_count' => $kasbonOfficeCount,
            'kasbon_office_nominal' => $kasbonOfficeNominal,
            'consignment_unsettled_count' => $consignmentUnsettledCount,
            'consignment_unsettled_nominal' => $consignmentUnsettledNominal,
            'category_counts' => $categoryCounts,
        ];

        return Inertia::render('Vouchers/Index', [
            'vouchers' => $vouchers,
            'filteredPrintLimit' => self::MAX_FILTERED_PRINT,
            'profiles' => $profiles,
            'resellers' => $resellers,
            'currentReseller' => $currentReseller,
            'isResellerPortal' => $isResellerPortal,
            'areas' => $areas,
            'stats' => $stats,
            'filters' => [
                'category' => $category,
                'search' => $request->input('search', ''),
                'profile_id' => $request->input('profile_id', ''),
                'status' => $request->input('status', ''),
                'reseller_id' => $effectiveResellerFilter,
                'area_id' => $request->input('area_id', ''),
                'start_date' => $request->input('start_date', ''),
                'end_date' => $request->input('end_date', ''),
            ],
            'onlineUsernames' => $onlineUsernames,
            'usageStats' => (function() use ($vouchers) {
                try {
                    $rawUsernames = $vouchers->pluck('username')->filter()->unique()->values()->all();
                    $lowerUsernames = array_values(array_unique(array_map(fn ($u) => strtolower(trim((string) $u)), $rawUsernames)));
                    if (empty($lowerUsernames)) return (object)[];

                    $stats = [];
                    $nowTs = now();
                    $records = \App\Models\Radius\RadAcct::whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(username))'), $lowerUsernames)
                        ->select(['username', 'acctstarttime', 'acctstoptime', 'acctsessiontime'])
                        ->toBase()
                        ->get();

                    $normMap = [];
                    foreach ($rawUsernames as $ru) {
                        $normMap[strtolower(trim((string) $ru))] = $ru;
                    }

                    foreach ($records as $record) {
                        $lKey = strtolower(trim((string) $record->username));
                        $keys = array_values(array_unique(array_filter([$record->username, $normMap[$lKey] ?? null, $lKey])));
                        foreach ($keys as $k) {
                            if (!isset($stats[$k])) {
                                $stats[$k] = (object)[
                                    'first_login' => null,
                                    'total_time' => 0,
                                ];
                            }
                            if ($record->acctstarttime) {
                                if (!$stats[$k]->first_login || $record->acctstarttime < $stats[$k]->first_login) {
                                    $stats[$k]->first_login = $record->acctstarttime;
                                }
                            }
                            if (is_null($record->acctstoptime) && $record->acctstarttime) {
                                $stats[$k]->total_time += max(0, $nowTs->diffInSeconds(\Carbon\Carbon::parse($record->acctstarttime)));
                            } else {
                                $stats[$k]->total_time += (int) ($record->acctsessiontime ?? 0);
                            }
                        }
                    }

                    foreach ($stats as $user => $s) {
                        $s->first_login = $s->first_login ? \Carbon\Carbon::parse($s->first_login)->toIso8601String() : null;
                    }

                    return collect($stats);
                } catch (\Exception $e) {
                    return (object)[];
                }
            })(),
        ]);
    }

    public function online(Request $request)
    {
        $user = auth()->user();
        $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']));
        $isResellerPortal = $this->isResellerPortalActor($user, $isAdminLike);

        if ($resp = $this->authorizeVoucherAccess($user, $isResellerPortal, $isAdminLike, true)) {
            return $resp;
        }

        // 0. Otomatis cek dan sinkronkan status voucher yang durasinya habis menjadi expired (dithrottle 45s pada GET)
        self::checkAndExpireVouchers(false);

        $tab = $request->input('tab', 'online');
        $rawCategory = (string) $request->input('category', '');
        $allowedCategories = $isResellerPortal ? ['consignment', 'reseller'] : ['consignment', 'reseller', 'office'];
        $category = in_array($rawCategory, $allowedCategories, true) ? $rawCategory : '';
        $search = $request->input('search');
        $profileId = $request->input('profile_id');
        $resellerId = $request->input('reseller_id');
        if ($category === 'office') {
            $resellerId = null;
        } elseif (in_array($category, ['consignment', 'reseller'], true) && $resellerId === 'system') {
            $resellerId = null;
        }
        $areaId = $request->input('area_id');

        // Master dropdown filters
        if ($isResellerPortal && $user) {
            $profiles = VoucherProfile::allowedForResellerUser($user)
                ->map(fn ($p) => $p->only(['id', 'name', 'duration', 'price']))
                ->values();
        } else {
            $profiles = VoucherProfile::where('is_customer_free', false)
                ->where('duration', '!=', 'Mengikuti Pelanggan')
                ->where('name', '!=', 'Hotspot Gratis Pelanggan')
                ->orderBy('name')->get(['id', 'name', 'duration', 'price']);
        }
        $resellers = ($isResellerPortal && $user)
            ? collect()
            : \App\Models\Reseller::with(['customer.areaModel', 'user'])->get()->map(function($r) {
                $name = $r->customer?->name ?? ($r->user?->name ?? ('Reseller #' . $r->id));
                $area = $r->customer?->areaModel?->name ?? ($r->customer?->area ?? null);
                return [
                    'id' => $r->id,
                    'name' => $name,
                    'area' => $area,
                    'is_mitra_user' => !empty($r->user_id),
                ];
            })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $areas = ($isResellerPortal && $user)
            ? collect()
            : \App\Models\Area::orderBy('name')->get(['id', 'name']);

        // 1. Ambil Sesi Online Aktif dari RADIUS
        try {
            $onlineSessionsRaw = \App\Models\Radius\RadAcct::online()
                ->fresh()
                ->orderByDesc('acctstarttime')
                ->get()
                ->unique('username');

            $onlineSessions = collect();
            $onlineUsernames = [];
            foreach ($onlineSessionsRaw as $s) {
                $u = trim((string)$s->username);
                $onlineSessions->put($u, $s);
                $onlineSessions->put(strtolower($u), $s);
                $onlineUsernames[] = $u;
                $onlineUsernames[] = strtolower($u);
                $atPos = strpos($u, '@');
                if ($atPos !== false && $atPos > 0) {
                    $clean = substr($u, 0, $atPos);
                    $onlineUsernames[] = $clean;
                    $onlineUsernames[] = strtolower($clean);
                }
            }
            $onlineUsernames = array_values(array_unique($onlineUsernames));
        } catch (\Exception $e) {
            $onlineSessionsRaw = collect();
            $onlineSessions = collect();
            $onlineUsernames = [];
        }

        // 2. Ambil data Voucher yang valid (Voucher Hotspot selain khusus ONT Langganan)
        $vouchersQuery = Voucher::with(['profile', 'reseller.customer.areaModel', 'reseller.user', 'customer.areaModel', 'creator:id,name'])
            ->whereDoesntHave('profile', function($pq) {
                $pq->where('is_customer_free', true)
                   ->orWhere('duration', 'Mengikuti Pelanggan')
                   ->orWhere('name', 'Hotspot Gratis Pelanggan');
            });
        $this->applyResellerFilter($vouchersQuery);
        $allVouchers = $vouchersQuery->get();

        $vouchersByUsername = collect();
        $vouchersByCode = collect();
        foreach ($allVouchers as $v) {
            if (!empty($v->username)) {
                $u = trim((string)$v->username);
                $vouchersByUsername->put($u, $v);
                $vouchersByUsername->put(strtolower($u), $v);
                $vouchersByUsername->put(strtoupper($u), $v);
            }
            if (!empty($v->code)) {
                $c = trim((string)$v->code);
                $vouchersByCode->put($c, $v);
                $vouchersByCode->put(strtolower($c), $v);
                $vouchersByCode->put(strtoupper($c), $v);
            }
        }

        $targetArea = !empty($areaId) ? \App\Models\Area::find($areaId) : null;
        $targetAreaName = $targetArea ? $targetArea->name : null;

        // Helper untuk ekstrak info reseller & area secara akurat (baik customer maupun mitra user)
        $getResellerInfo = function($voucher) {
            $reseller = $voucher?->reseller;
            if (!$reseller) {
                return [
                    'name' => 'Kantor / System',
                    'type' => 'system',
                    'phone' => null,
                    'area' => $voucher?->customer?->areaModel?->name ?? ($voucher?->customer?->area ?: '-'),
                ];
            }
            $customer = $reseller->customer;
            $user = $reseller->user;
            $name = $customer?->name ?? ($user?->name ?? ('Reseller #' . $reseller->id));
            $phone = $customer?->phone ?? ($user?->phone ?? null);
            $area = $customer?->areaModel?->name ?? ($customer?->area ?: ($voucher?->customer?->areaModel?->name ?? ($voucher?->customer?->area ?: '-')));
            return [
                'name' => $name,
                'type' => $customer ? 'customer' : 'mitra_user',
                'phone' => $phone,
                'area' => $area,
            ];
        };

        // Helper filter matcher for a voucher/session item
        $matchesFilter = function($voucher, $session, $search, $profileId, $resellerId, $areaId) use ($targetAreaName, $getResellerInfo) {
            // Filter Profile
            if (!empty($profileId)) {
                if (!$voucher || (int)$voucher->voucher_profile_id !== (int)$profileId) {
                    return false;
                }
            }

            // Filter Reseller
            if (!empty($resellerId)) {
                if ($resellerId === 'system') {
                    if ($voucher && !is_null($voucher->reseller_id)) {
                        return false;
                    }
                } else {
                    if (!$voucher || (int)$voucher->reseller_id !== (int)$resellerId) {
                        return false;
                    }
                }
            }

            // Filter Area
            if (!empty($areaId)) {
                $voucherAreaId = $voucher?->reseller?->customer?->area_id ?? $voucher?->customer?->area_id;
                $resInfo = $getResellerInfo($voucher);
                $voucherAreaName = $resInfo['area'];

                $match = false;
                if ($voucherAreaId && (int)$voucherAreaId === (int)$areaId) {
                    $match = true;
                } elseif ($targetAreaName && $voucherAreaName && strcasecmp($voucherAreaName, $targetAreaName) === 0) {
                    $match = true;
                }
                if (!$match) return false;
            }

            // Filter Search
            if (!empty($search)) {
                $q = strtolower(trim($search));
                $code = strtolower($voucher?->code ?? '');
                $username = strtolower($voucher?->username ?? ($session?->username ?? ''));
                $profileName = strtolower($voucher?->profile?->name ?? '');
                $resInfo = $getResellerInfo($voucher);
                $resellerName = strtolower($resInfo['name']);
                $areaName = strtolower($resInfo['area']);
                $ip = strtolower($session?->framedipaddress ?? '');
                $mac = strtolower($session?->callingstationid ?? '');

                $buyerName = strtolower($voucher?->buyer_name ?? '');
                $buyerPhone = strtolower($voucher?->buyer_phone ?? '');
                $creatorName = strtolower($voucher?->creator?->name ?? '');

                if (
                    strpos($code, $q) === false &&
                    strpos($username, $q) === false &&
                    strpos($buyerName, $q) === false &&
                    strpos($buyerPhone, $q) === false &&
                    strpos($creatorName, $q) === false &&
                    strpos($profileName, $q) === false &&
                    strpos($resellerName, $q) === false &&
                    strpos($areaName, $q) === false &&
                    strpos($ip, $q) === false &&
                    strpos($mac, $q) === false
                ) {
                    return false;
                }
            }

            return true;
        };

        // 3. Build Online List: Hanya sesi online yang benar-benar merupakan voucher aktif
        $onlineList = collect();
        $processedOnlineVoucherIds = [];
        $onlineCategoryCounts = ['all' => 0, 'consignment' => 0, 'reseller' => 0, 'office' => 0];
        foreach ($onlineSessionsRaw as $s) {
            $rawU = trim((string)$s->username);
            $atPos = strpos($rawU, '@');
            $uClean = ($atPos !== false && $atPos > 0) ? substr($rawU, 0, $atPos) : $rawU;

            $v = $vouchersByUsername->get($rawU)
                ?? $vouchersByUsername->get(strtolower($rawU))
                ?? $vouchersByCode->get($rawU)
                ?? $vouchersByCode->get(strtolower($rawU))
                ?? $vouchersByUsername->get($uClean)
                ?? $vouchersByUsername->get(strtolower($uClean))
                ?? $vouchersByCode->get($uClean)
                ?? $vouchersByCode->get(strtolower($uClean));

            if (!$v) {
                // Bukan voucher hotspot terdaftar (misal PPPoE test / user luar)
                continue;
            }
            if ($v->status === 'expired' || !$v->is_active) {
                continue;
            }
            if (in_array($v->id, $processedOnlineVoucherIds)) {
                continue;
            }
            $processedOnlineVoucherIds[] = $v->id;

            if (!$matchesFilter($v, $s, $search, $profileId, $resellerId, $areaId)) {
                continue;
            }

            $saleCategory = $this->getSaleCategory($v);
            $onlineCategoryCounts['all']++;
            $onlineCategoryCounts[$saleCategory]++;

            if ($category !== '' && $saleCategory !== $category) {
                continue;
            }

            $resInfo = $getResellerInfo($v);

            $onlineList->push([
                'id' => $v->id,
                'voucher_id' => $v->id,
                'code' => $v->code,
                'username' => $s->username,
                'password' => $v->password,
                'profile' => $v->profile?->name ?? 'MikroTik Hotspot',
                'profile_duration' => $v->profile?->duration,
                'profile_price' => (int) ($v->profile?->price ?? 0),
                'reseller' => $resInfo['name'],
                'reseller_type' => $resInfo['type'],
                'sale_category' => $saleCategory,
                'payment_method' => $v->payment_method,
                'reseller_phone' => $resInfo['phone'],
                'creator_name' => $v->creator?->name,
                'area' => $resInfo['area'],
                'ip_address' => $s->framedipaddress ?? '-',
                'mac_address' => $s->callingstationid ?? '-',
                'nas_ip' => $s->nasipaddress ?? '-',
                'radacctid' => $s->radacctid,
                'uptime' => $s->liveSessionTime(),
                'download' => (int) ($s->acctoutputoctets ?? 0),
                'upload' => (int) ($s->acctinputoctets ?? 0),
                'login_time' => $s->acctstarttime ? $s->acctstarttime->toIso8601String() : null,
                'buyer_name' => $v->buyer_name,
                'buyer_phone' => $v->buyer_phone,
                'is_active' => (bool) $v->is_active,
                'status' => 'online',
                'used_at' => $v->used_at ? $v->used_at->toIso8601String() : null,
                'created_at' => $v->created_at ? $v->created_at->toIso8601String() : null,
            ]);
        }

        // 4. Build Offline List:
        // KETENTUAN:
        // 1. Voucher offline adalah voucher yang SUDAH LOGIN dan SEMPAT TIDAK DI PAKAI (offline).
        // 2. Voucher EXPIRED TIDAK BOLEH masuk ke voucher offline (masuk ke menu Voucher Expired).
        // 3. STOK VOUCHER yang belum dipakai (status available/belum pernah login) TIDAK BOLEH masuk.
        $offlineCandidates = $allVouchers->filter(function($v) use ($onlineUsernames, $processedOnlineVoucherIds) {
            // Jangan masukkan yang sedang online
            if (in_array($v->id, $processedOnlineVoucherIds)) {
                return false;
            }
            if (
                in_array($v->username, $onlineUsernames) 
                || in_array(strtolower($v->username), $onlineUsernames) 
                || in_array($v->code, $onlineUsernames)
                || in_array(strtolower($v->code), $onlineUsernames)
            ) {
                return false;
            }
            // Stok voucher yang belum dipakai (available) -> JANGAN MASUK
            if ($v->status !== 'used') {
                return false;
            }
            // Voucher expired -> JANGAN MASUK
            if ($v->status === 'expired') {
                return false;
            }
            // Cek masa aktif jika ada limit durasi
            if ($v->profile && $v->profile->duration && $v->profile->duration !== 'Mengikuti Pelanggan') {
                $durationLimit = \App\Services\RadiusService::parseDuration($v->profile->duration);
                if ($durationLimit && $v->used_at) {
                    $expireAt = \Carbon\Carbon::parse($v->used_at)->addSeconds($durationLimit);
                    if (now()->greaterThanOrEqualTo($expireAt)) {
                        $v->status = 'expired';
                        $v->save();
                        return false;
                    }
                }
            }
            return true;
        });

        // Ambil riwayat sesi RADIUS untuk voucher offline ini
        $voucherUsernames = [];
        foreach ($offlineCandidates as $v) {
            if ($v->username) {
                $voucherUsernames[] = $v->username;
                $voucherUsernames[] = strtolower($v->username);
            }
            if ($v->code) {
                $voucherUsernames[] = $v->code;
                $voucherUsernames[] = strtolower($v->code);
            }
        }
        $voucherUsernames = array_values(array_unique(array_filter($voucherUsernames)));

        $offlineSessionsMap = collect();
        if (!empty($voucherUsernames)) {
            try {
                $rawSessions = \App\Models\Radius\RadAcct::whereIn('username', $voucherUsernames)
                    ->whereNotNull('acctstoptime')
                    ->orderByDesc('acctstoptime')
                    ->get();
                foreach ($rawSessions as $session) {
                    $u = strtolower(trim((string)$session->username));
                    if (!$offlineSessionsMap->has($u)) {
                        $offlineSessionsMap->put($u, collect());
                    }
                    $offlineSessionsMap->get($u)->push($session);
                }
            } catch (\Exception $e) {
                $offlineSessionsMap = collect();
            }
        }

        $offlineList = collect();
        $offlineCategoryCounts = ['all' => 0, 'consignment' => 0, 'reseller' => 0, 'office' => 0];
        foreach ($offlineCandidates as $v) {
            $u = strtolower(trim((string)$v->username));
            $c = strtolower(trim((string)$v->code));
            $userSessions = $offlineSessionsMap->get($u) ?? $offlineSessionsMap->get($c);
            $lastSession = $userSessions?->first();

            // Jika sesi terakhir di RADIUS diputus karena masa aktif habis (Session-Timeout / Expired), tandai expired & lewati
            if ($lastSession && in_array(strtolower($lastSession->acctterminatecause ?? ''), ['session-timeout', 'expired'])) {
                $v->status = 'expired';
                $v->save();
                continue;
            }

            // Hitung akumulasi penggunaan sesi
            $totalTime = $userSessions ? $userSessions->sum('acctsessiontime') : 0;
            $download = $userSessions ? $userSessions->sum('acctoutputoctets') : 0;
            $upload = $userSessions ? $userSessions->sum('acctinputoctets') : 0;

            // Cek jika akumulasi durasi pemakaian sudah mencapai batas
            if ($v->profile && $v->profile->duration && $v->profile->duration !== 'Mengikuti Pelanggan') {
                $durationLimit = \App\Services\RadiusService::parseDuration($v->profile->duration);
                if ($durationLimit && $totalTime >= $durationLimit) {
                    $v->status = 'expired';
                    $v->save();
                    continue;
                }
            }

            if (!$matchesFilter($v, $lastSession, $search, $profileId, $resellerId, $areaId)) {
                continue;
            }

            $saleCategory = $this->getSaleCategory($v);
            $offlineCategoryCounts['all']++;
            $offlineCategoryCounts[$saleCategory]++;

            if ($category !== '' && $saleCategory !== $category) {
                continue;
            }

            $resInfo = $getResellerInfo($v);

            $offlineList->push([
                'id' => $v->id,
                'voucher_id' => $v->id,
                'code' => $v->code,
                'username' => $v->username,
                'password' => $v->password,
                'profile' => $v->profile?->name ?? 'Hotspot Profile',
                'profile_duration' => $v->profile?->duration,
                'profile_price' => (int) ($v->profile?->price ?? 0),
                'reseller' => $resInfo['name'],
                'reseller_type' => $resInfo['type'],
                'sale_category' => $saleCategory,
                'payment_method' => $v->payment_method,
                'reseller_phone' => $resInfo['phone'],
                'creator_name' => $v->creator?->name,
                'area' => $resInfo['area'],
                'ip_address' => $lastSession?->framedipaddress ?? '-',
                'mac_address' => $lastSession?->callingstationid ?? '-',
                'nas_ip' => $lastSession?->nasipaddress ?? '-',
                'login_time' => $lastSession?->acctstarttime ? $lastSession->acctstarttime->toIso8601String() : ($v->used_at ? $v->used_at->toIso8601String() : null),
                'logout_time' => $lastSession?->acctstoptime ? $lastSession->acctstoptime->toIso8601String() : null,
                'total_time' => (int) $totalTime,
                'download' => (int) $download,
                'upload' => (int) $upload,
                'terminate_cause' => $lastSession?->acctterminatecause ?? 'Selesai / Logout',
                'buyer_name' => $v->buyer_name,
                'buyer_phone' => $v->buyer_phone,
                'is_active' => (bool) $v->is_active,
                'status' => 'offline',
                'used_at' => $v->used_at ? $v->used_at->toIso8601String() : null,
                'created_at' => $v->created_at ? $v->created_at->toIso8601String() : null,
            ]);
        }

        // 5. Aggregate Statistics
        $totalDownloadBytes = $onlineList->sum('download') + $offlineList->sum('download');
        $totalUploadBytes = $onlineList->sum('upload') + $offlineList->sum('upload');

        $stats = [
            'online_count' => $onlineList->count(),
            'offline_count' => $offlineList->count(),
            'total_count' => $onlineList->count() + $offlineList->count(),
            'total_download' => $totalDownloadBytes,
            'total_upload' => $totalUploadBytes,
            'category_counts' => $tab === 'offline' ? $offlineCategoryCounts : $onlineCategoryCounts,
            'online_category_counts' => $onlineCategoryCounts,
            'offline_category_counts' => $offlineCategoryCounts,
        ];

        return Inertia::render('Vouchers/Online', [
            'tab' => $tab,
            'onlineUsers' => $onlineList->values(),
            'offlineUsers' => $offlineList->values(),
            'stats' => $stats,
            'profiles' => $profiles,
            'resellers' => $resellers,
            'areas' => $areas,
            'filters' => [
                'tab' => $tab,
                'category' => $category,
                'search' => $search ?: '',
                'profile_id' => $profileId ?: '',
                'reseller_id' => $resellerId ?: '',
                'area_id' => $areaId ?: '',
            ],
            'isResellerPortal' => $isResellerPortal,
        ]);
    }

    public function offline(Request $request)
    {
        return redirect()->route('vouchers.online', array_merge($request->all(), ['tab' => 'offline']));
    }

    public function expired(Request $request)
    {
        $user = auth()->user();
        $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']));
        $isResellerPortal = $this->isResellerPortalActor($user, $isAdminLike);

        if ($resp = $this->authorizeVoucherAccess($user, $isResellerPortal, $isAdminLike)) {
            return $resp;
        }

        // 0. Otomatis cek dan sinkronkan status voucher yang durasinya habis menjadi expired (dithrottle 45s pada GET)
        self::checkAndExpireVouchers(false);

        $vQuery = Voucher::with(['profile', 'reseller.customer.areaModel', 'reseller.user', 'customer.areaModel', 'creator:id,name'])
            ->where('status', 'expired')
            ->whereDoesntHave('profile', function($pq) {
                $pq->where('is_customer_free', true)
                   ->orWhere('duration', 'Mengikuti Pelanggan')
                   ->orWhere('name', 'Hotspot Gratis Pelanggan');
            });
        $this->applyResellerFilter($vQuery);
        $vouchers = $vQuery->latest('vouchers.id')->get();

        $usernames = $vouchers->flatMap(fn($v) => [$v->username, $v->code])->filter()->unique()->toArray();
        $accts = collect();
        if (!empty($usernames)) {
            try {
                $rawAccts = \App\Models\Radius\RadAcct::whereIn('username', $usernames)->get();
                foreach ($rawAccts as $ra) {
                    $uKey = strtolower(trim((string)$ra->username));
                    if (!$accts->has($uKey)) {
                        $accts->put($uKey, collect());
                    }
                    $accts->get($uKey)->push($ra);
                }
            } catch (\Exception $e) {
                $accts = collect();
            }
        }

        // Helper untuk ekstrak info reseller & area secara akurat (baik customer maupun mitra user)
        $getResellerInfo = function($voucher) {
            $reseller = $voucher?->reseller;
            if (!$reseller) {
                return [
                    'name' => 'Kantor / System',
                    'type' => 'system',
                    'phone' => null,
                    'area' => $voucher?->customer?->areaModel?->name ?? ($voucher?->customer?->area ?: '-'),
                ];
            }
            $customer = $reseller->customer;
            $user = $reseller->user;
            $name = $customer?->name ?? ($user?->name ?? ('Reseller #' . $reseller->id));
            $phone = $customer?->phone ?? ($user?->phone ?? null);
            $area = $customer?->areaModel?->name ?? ($customer?->area ?: ($voucher?->customer?->areaModel?->name ?? ($voucher?->customer?->area ?: '-')));
            return [
                'name' => $name,
                'type' => $customer ? 'customer' : 'mitra_user',
                'phone' => $phone,
                'area' => $area,
            ];
        };

        $unpaidKasbonInvIds = $vouchers
            ->filter(fn ($v) => (string) $v->payment_method === 'kasbon' && $v->kasbon_paid_at === null && !empty($v->kasbon_invoice_id))
            ->pluck('kasbon_invoice_id')
            ->unique()
            ->values()
            ->all();

        $blockedKasbonInvMap = !empty($unpaidKasbonInvIds)
            ? \App\Models\Invoice::withoutGlobalScopes()
                ->whereIn('id', $unpaidKasbonInvIds)
                ->whereHas('payments', fn ($pq) => $pq->whereIn('status', ['pending', 'verified']))
                ->pluck('id')
                ->flip()
                ->all()
            : [];

        $rows = $vouchers->map(function ($v) use ($accts, $getResellerInfo, $blockedKasbonInvMap, $isResellerPortal) {
            $resInfo = $getResellerInfo($v);
            $uKey = strtolower(trim((string)$v->username));
            $cKey = strtolower(trim((string)$v->code));
            $userAccts = $accts->get($uKey) ?? $accts->get($cKey);
            $totalTime = $userAccts ? (int) $userAccts->sum('acctsessiontime') : 0;
            $firstLogin = $userAccts ? $userAccts->min('acctstarttime') : null;
            $expiredAt = $v->used_at ?: ($userAccts ? $userAccts->max('acctstoptime') : null);
            $download = $userAccts ? (int) $userAccts->sum('acctoutputoctets') : 0;
            $upload = $userAccts ? (int) $userAccts->sum('acctinputoctets') : 0;
            $lastAcct = $userAccts?->last();

            $deleteProtectedReason = null;
            if ((string) $v->payment_method === 'consignment') {
                if ($v->consignment_settled_at !== null || (float) ($v->consignment_paid_amount ?? 0) > 0) {
                    $deleteProtectedReason = 'Voucher konsinyasi sudah memiliki setoran ke ISP (dilindungi demi akurasi Buku Kas).';
                } elseif ($v->status === 'used' || $v->used_at !== null) {
                    $deleteProtectedReason = 'Voucher konsinyasi sudah terpakai/terjual (memiliki kewajiban setor ke ISP).';
                } elseif ($isResellerPortal) {
                    $deleteProtectedReason = 'Voucher konsinyasi hanya dapat dihapus oleh Admin Kantor.';
                }
            } elseif ((string) $v->payment_method === 'kasbon' && $v->kasbon_paid_at === null) {
                if (!empty($v->kasbon_invoice_id) && isset($blockedKasbonInvMap[(int) $v->kasbon_invoice_id])) {
                    $deleteProtectedReason = 'Voucher kasbon sudah memiliki setoran/cicilan di Penagihan Kasbon.';
                } elseif ($isResellerPortal) {
                    $deleteProtectedReason = 'Voucher kasbon belum lunas tidak dapat dihapus oleh reseller.';
                }
            }

            return [
                'id' => $v->id,
                'code' => $v->code,
                'username' => $v->username,
                'password' => $v->password,
                'profile' => $v->profile?->name ?? 'Hotspot Profile',
                'profile_id' => $v->voucher_profile_id,
                'duration' => $v->profile?->duration ?? '',
                'price' => (int) ($v->profile?->price ?? 0),
                'reseller' => $resInfo['name'],
                'reseller_id' => $v->reseller_id,
                'reseller_type' => $resInfo['type'],
                'sale_category' => $this->getSaleCategory($v),
                'reseller_phone' => $resInfo['phone'],
                'creator_name' => $v->creator?->name,
                'area' => $resInfo['area'],
                'area_id' => $v->reseller?->customer?->area_id ?? $v->customer?->area_id,
                'is_free' => (bool) $v->is_free,
                'payment_method' => $v->payment_method,
                'kasbon_due_date' => $v->kasbon_due_date ? $v->kasbon_due_date->toDateString() : null,
                'kasbon_paid_at' => $v->kasbon_paid_at ? $v->kasbon_paid_at->toIso8601String() : null,
                'kasbon_invoice_id' => $v->kasbon_invoice_id,
                'kasbon_notes' => $v->kasbon_notes,
                'sell_price' => $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0),
                'fee_reseller' => $v->fee_reseller !== null ? (float) $v->fee_reseller : (float) ($v->profile?->fee_reseller ?? 0),
                'is_renewal_archive' => (bool) $v->is_renewal_archive,
                'renewed_from_id' => $v->renewed_from_id,
                'first_login' => $firstLogin ? \Carbon\Carbon::parse($firstLogin)->toIso8601String() : null,
                'expired_at' => $expiredAt ? \Carbon\Carbon::parse($expiredAt)->toIso8601String() : null,
                'used_at' => $v->used_at ? $v->used_at->toIso8601String() : null,
                'created_at' => $v->created_at ? $v->created_at->toIso8601String() : null,
                'total_time' => $totalTime,
                'download' => $download,
                'upload' => $upload,
                'ip_address' => $lastAcct?->framedipaddress ?? '-',
                'mac_address' => $lastAcct?->callingstationid ?? '-',
                'nas_ip' => $lastAcct?->nasipaddress ?? '-',
                'terminate_cause' => $lastAcct?->acctterminatecause ?? 'Masa Aktif Habis',
                'buyer_name' => $v->buyer_name,
                'buyer_phone' => $v->buyer_phone,
                'is_active' => (bool) $v->is_active,
                'is_delete_protected' => $deleteProtectedReason !== null,
                'delete_protected_reason' => $deleteProtectedReason,
            ];
        });

        if ($isResellerPortal && $user) {
            $profiles = VoucherProfile::allowedForResellerUser($user);
        } else {
            $profiles = VoucherProfile::where('is_customer_free', false)
                ->where('duration', '!=', 'Mengikuti Pelanggan')
                ->where('name', '!=', 'Hotspot Gratis Pelanggan')
                ->orderBy('price')
                ->get();
        }

        $currentReseller = null;
        if ($isResellerPortal && $user) {
            $currentReseller = $this->getOrCreateReseller($user);
            if ($currentReseller) {
                $currentReseller->load(['customer', 'user']);
            }
        }

        $resellers = ($isResellerPortal && $user)
            ? collect()
            : \App\Models\Reseller::with(['customer.areaModel', 'user'])->get()->map(function($r) {
                $name = $r->customer?->name ?? ($r->user?->name ?? ($r->outlet_name ?: ('Reseller #' . $r->id)));
                $area = $r->customer?->areaModel?->name ?? ($r->customer?->area ?? null);
                return [
                    'id' => $r->id,
                    'name' => $name,
                    'outlet_name' => $r->outlet_name,
                    'balance' => (float) $r->balance,
                    'is_active' => (bool) $r->is_active,
                    'area' => $area,
                    'is_mitra_user' => !empty($r->user_id),
                ];
            })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $areas = ($isResellerPortal && $user)
            ? collect()
            : \App\Models\Area::orderBy('name')->get(['id', 'name']);

        $stats = [
            'total_expired' => $rows->count(),
            'total_time' => (int) $rows->sum('total_time'),
            'total_download' => (int) $rows->sum('download'),
            'total_upload' => (int) $rows->sum('upload'),
            'total_value' => (int) $rows->sum('price'),
        ];

        $rawCategory = (string) $request->input('category', '');
        $allowedCategories = $isResellerPortal ? ['consignment', 'reseller'] : ['consignment', 'reseller', 'office'];
        $category = in_array($rawCategory, $allowedCategories, true) ? $rawCategory : '';

        return Inertia::render('Vouchers/Expired', [
            'expiredUsers' => $rows->values(),
            'stats' => $stats,
            'profiles' => $profiles,
            'resellers' => $resellers,
            'currentReseller' => $currentReseller,
            'areas' => $areas,
            'isResellerPortal' => $isResellerPortal,
            'initialCategory' => $category,
        ]);
    }

    /**
     * Dapatkan data reseller atau inisialisasi otomatis untuk admin / role reseller.
     */
    private function resolveActorReseller($user): ?\App\Models\Reseller
    {
        if (!$user) {
            return null;
        }

        $reseller = \App\Models\Reseller::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->first();

        if (!$reseller && $user->customer) {
            $reseller = \App\Models\Reseller::withoutGlobalScopes()
                ->where('customer_id', $user->customer->id)
                ->first();
        }

        return $reseller;
    }

    private function hasAdminPrivileges($user): bool
    {
        if (!$user) {
            return false;
        }
        $adminRoles = ['admin', 'super admin', 'superadmin', 'super-admin', 'demo'];
        $role = strtolower(trim((string) ($user->role ?? '')));
        return $user->isAdmin()
            || in_array($role, $adminRoles, true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($adminRoles));
    }

    private function isResellerPortalActor($user, ?bool $isAdminLike = null): bool
    {
        if (!$user) {
            return false;
        }

        $isAdminLike ??= $this->hasAdminPrivileges($user);
        $userRole = strtolower(trim((string) ($user->role ?? '')));

        if (session('login_portal') === 'reseller') {
            return true;
        }
        if ($isAdminLike) {
            return false;
        }

        return in_array($userRole, ['reseller', 'biller'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
            || $this->resolveActorReseller($user) !== null;
    }

    private function authorizeVoucherAccess($user, bool $isResellerPortal, bool $isAdminLike, bool $isMonitoring = false)
    {
        if (!$user) {
            abort(403, 'Silakan login terlebih dahulu.');
        }

        $hasStaffPerm = $isAdminLike
            || $user->can('menu_vouchers')
            || ($isMonitoring && $user->can('menu_vouchers_monitoring'));

        if ($hasStaffPerm && session('login_portal') !== 'reseller') {
            return null;
        }

        if ($isResellerPortal) {
            $reseller = $this->getOrCreateReseller($user);
            if (!$reseller || !$reseller->is_active || $reseller->status === 'pending') {
                return redirect()->route('client-area.dashboard')->with('error', 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.');
            }
            if (!$reseller->canSellVouchers()) {
                return redirect()->route('client-area.dashboard')->with('error', 'Layanan penjualan voucher hotspot belum dibuka untuk akun Anda.');
            }
            return null;
        }

        abort(403, 'Anda tidak memiliki hak akses ke halaman voucher.');
    }

    private function getOrCreateReseller($user)
    {
        if (!$user) return null;

        $reseller = $this->resolveActorReseller($user);
        if (!$reseller) {
            $userRole = strtolower(trim((string) $user->role));
            $isAdminLike = in_array($userRole, ['admin', 'superadmin', 'super admin', 'super-admin']) 
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));
            $isResellerRole = in_array($userRole, ['reseller', 'biller']) 
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
                || session('login_portal') === 'reseller';

            if ($isAdminLike || $isResellerRole) {
                $masterOverrides = $isAdminLike ? [
                    'tier' => 'master',
                    'can_sell_vouchers' => true,
                    'can_pay_bills' => true,
                ] : [];
                $reseller = \App\Models\Reseller::withoutGlobalScopes()->firstOrCreate(
                    ['user_id' => $user->id],
                    array_merge([
                        'company_id' => $user->company_id ?: 1,
                        'customer_id' => $user->customer?->id ?? null,
                        'balance' => $isAdminLike ? 5000000 : 0,
                        'is_active' => true,
                    ], $masterOverrides)
                );
            }
        }
        return $reseller;
    }

    private function applyResellerFilter($query)
    {
        $user = auth()->user();
        if (!$user) {
            return;
        }

        $isAdminLike = $user->isAdmin()
            || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo', 'management', 'keuangan'])
            || (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super admin') || $user->hasRole('superadmin')));

        // Admin di panel utama (bukan portal reseller) melihat semua voucher
        if ($isAdminLike && session('login_portal') !== 'reseller') {
            return;
        }

        // Only staff with the relevant menu permission can read company-wide data.
        $portal = strtolower((string) session('login_portal', ''));
        $role = strtolower(trim((string) $user->role));
        $externalRoles = ['reseller', 'biller', 'customer', 'pelanggan', 'affiliate', 'mitra'];
        $externalActor = in_array($portal, ['reseller', 'customer', 'affiliate'], true)
            || in_array($role, $externalRoles, true)
            || $user->hasAnyRole($externalRoles);
        $route = request()->route()?->getName();
        if (!$externalActor && request()->isMethod('GET') && $route === 'vouchers.print') {
            $canPrintPaid = $user->can('vouchers_print');
            $canPrintFree = $user->can('vouchers_free_print');
            if ($canPrintPaid || $canPrintFree) {
                // Keep CompanyScope. Print permission is independent of ownership
                // and never grants access to the other voucher category.
                if (!$canPrintPaid) {
                    $query->where(function ($q) {
                        $q->where('vouchers.is_free', true)
                            ->orWhere('vouchers.payment_method', 'free')
                            ->orWhereHas('profile', fn ($p) => $p->where('price', 0));
                    });
                }
                if (!$canPrintFree) {
                    $query->where(fn ($q) => $q->whereNull('vouchers.is_free')->orWhere('vouchers.is_free', false))
                        ->where(fn ($q) => $q->whereNull('vouchers.payment_method')->orWhere('vouchers.payment_method', '!=', 'free'))
                        ->whereDoesntHave('profile', fn ($p) => $p->where('price', 0));
                }
                return;
            }
        }
        $permission = match ($route) {
            'vouchers.index', 'vouchers.expired' => 'menu_vouchers',
            'vouchers.online', 'vouchers.offline' => 'menu_vouchers_monitoring',
            default => null,
        };
        if (!$externalActor && request()->isMethod('GET') && $permission && $user->can($permission)) {
            return;
        }

        // Jika portal reseller atau role reseller, filter hanya voucher miliknya
        $reseller = $this->getOrCreateReseller($user);
        if ($reseller) {
            $query->where('vouchers.reseller_id', $reseller->id);
        } else {
            $query->where('vouchers.id', -1);
        }
    }

    /**
     * Pisahkan kanal voucher menjadi 3 kategori yang saling lepas (mutually exclusive):
     * - consignment : Konsinyasi / Titip Jual (payment_method = 'consignment')
     * - reseller    : Voucher Paket Reseller (reseller_id IS NOT NULL dan bukan konsinyasi)
     * - office      : Voucher Dijual oleh Kantor (reseller_id IS NULL dan bukan konsinyasi)
     */
    private function applySaleCategoryFilter($query, ?string $category): void
    {
        if ($category === 'consignment') {
            $query->where('vouchers.payment_method', 'consignment');
        } elseif ($category === 'reseller') {
            $query->whereNotNull('vouchers.reseller_id')
                ->where(function ($q) {
                    $q->whereNull('vouchers.payment_method')
                      ->orWhere('vouchers.payment_method', '!=', 'consignment');
                });
        } elseif ($category === 'office') {
            $query->whereNull('vouchers.reseller_id')
                ->where(function ($q) {
                    $q->whereNull('vouchers.payment_method')
                      ->orWhere('vouchers.payment_method', '!=', 'consignment');
                });
        }
    }

    private function getSaleCategory(Voucher $voucher): string
    {
        if ($voucher->payment_method === 'consignment') {
            return 'consignment';
        }
        return $voucher->reseller_id !== null ? 'reseller' : 'office';
    }

    /**
     * Terapkan skema pembayaran reseller per mitra (anti kasbon untuk mitra Wajib Konsinyasi).
     *
     * @return array{0: string, 1: ?string} [$resolvedResellerPayment, $errorMessage]
     */
    private function resolveEnforcedResellerPayment(
        ?int $targetResellerId,
        string $requestedPayment,
        bool $isFree,
        bool $isResellerUser,
        ?Reseller $actorReseller = null
    ): array {
        if ($isFree || empty($targetResellerId)) {
            return [$requestedPayment, null];
        }

        if ($isResellerUser && $actorReseller) {
            return [$actorReseller->isConsignmentOnly() ? 'consignment' : 'balance', null];
        }

        $targetReseller = Reseller::with(['customer:id,name', 'user:id,name'])->find($targetResellerId);
        if ($targetReseller && $targetReseller->isConsignmentOnly()) {
            $name = $targetReseller->customer?->name ?? $targetReseller->outlet_name ?? $targetReseller->user?->name ?? ('Reseller #' . $targetReseller->id);
            if ($requestedPayment === 'kasbon') {
                return [
                    'consignment',
                    "Reseller {$name} menggunakan skema Wajib Konsinyasi (Titip Jual) dan tidak diperbolehkan Kasbon. Silakan pilih Konsinyasi.",
                ];
            }
            return ['consignment', null];
        }

        return [$requestedPayment, null];
    }

    public function store(Request $request)
    {
        $mode = $request->input('mode', 'bulk');
        $isFree = $request->boolean('is_free', false) || $request->input('cost_type') === 'free';
        $user = auth()->user();

        $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']));
        $isResellerUser = $this->isResellerPortalActor($user, $isAdminLike);

        // Reseller atau biller tidak boleh membuat voucher gratis, tidak boleh bypass potong saldo, dan wajib berstatus aktif
        $lockedActorReseller = null;
        if ($isResellerUser) {
            $isFree = false;
            $lockedActorReseller = $this->getOrCreateReseller($user);
            if (!$lockedActorReseller || !$lockedActorReseller->is_active || $lockedActorReseller->status === 'pending') {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.'
                ])->withInput();
            }
            if (!$lockedActorReseller->canSellVouchers()) {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Layanan penjualan voucher hotspot belum dibuka untuk akun Anda.'
                ])->withInput();
            }
        }

        if (!$user) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat voucher.');
        }

        if ($isFree) {
            if (!$isAdminLike && !$user->can('vouchers_free_create') && !$user->can('vouchers_create')) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengenerate voucher gratis.');
            }
        } elseif (!$isAdminLike && !$isResellerUser && !$user->can('vouchers_create')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengenerate voucher berbayar.');
        }

        // â”€â”€ Single Voucher â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
        // Tentukan active company_id agar konsisten di single maupun bulk
        if ($isResellerUser && $lockedActorReseller) {
            $activeCompanyId = (int) ($lockedActorReseller->company_id ?: ($user?->company_id ?: 1));
        } else {
            $activeCompanyId = session('active_company_id');
            if (!$activeCompanyId || $activeCompanyId === 'all') {
                $activeCompanyId = $user?->company_id ?: 1;
            }
            $activeCompanyId = (int) $activeCompanyId;
        }

        if ($mode === 'single') {
            $validated = $request->validate([
                'voucher_profile_id' => 'required|exists:voucher_profiles,id',
                'username' => 'nullable|string|max:50',
                'password' => 'nullable|string|max:50',
                'buyer_name' => 'nullable|string|max:100',
                'buyer_phone' => 'nullable|string|max:30',
                'login_type' => 'nullable|in:username_only,username_password',
                'reseller_id' => 'nullable|exists:resellers,id',
                'customer_id' => 'nullable|exists:customers,id',
                'is_free' => 'nullable|boolean',
                'cost_type' => 'nullable|string',
                'reseller_payment' => 'nullable|in:balance,cash,kasbon,consignment',
                'office_payment' => 'nullable|in:system,kasbon',
                'kasbon_due_date' => 'nullable|date',
                'kasbon_notes' => 'nullable|string|max:255',
            ]);

            $profile = VoucherProfile::findOrFail($validated['voucher_profile_id']);
            if ($profile->is_customer_free || $profile->duration === 'Mengikuti Pelanggan' || $profile->name === 'Hotspot Gratis Pelanggan') {
                return redirect()->back()->withErrors(['voucher_profile_id' => 'Profil khusus Hotspot Pelanggan ONT tidak dapat digunakan untuk generate voucher manual.'])->withInput();
            }
            if ($isResellerUser && $profile->price <= 0) {
                return redirect()->back()->withErrors(['voucher_profile_id' => 'Paket voucher gratis tidak dapat dijual oleh reseller.'])->withInput();
            }
            if ($isResellerUser && !VoucherProfile::isAllowedForResellerUser($user, (int) $profile->id)) {
                return redirect()->back()->withErrors(['voucher_profile_id' => "Akun Anda tidak memiliki hak akses untuk menjual profil voucher '{$profile->name}'."])->withInput();
            }
            if ($profile->price <= 0) {
                $isFree = true;
                if (!$isAdminLike && !$user->can('vouchers_free_create') && !$user->can('vouchers_create')) {
                    abort(403, 'Anda tidak memiliki hak akses untuk mengenerate voucher gratis.');
                }
            }

            // Generate or use custom username
            if (!empty($validated['username'])) {
                // Bersihkan spasi dan ubah ke uppercase agar tidak error di captive portal mikrotik
                $username = strtoupper(preg_replace('/\s+/', '', $validated['username']));
                // Validasi ketat agar tidak menduplikasi voucher lain, akun ONT PPPoE/Hotspot pelanggan, atau radcheck
                if ($collisionMsg = app(RadiusService::class)->findUsernameCollisionDetail($username)) {
                    return redirect()->back()->withErrors([
                        'username' => $collisionMsg,
                    ])->withInput();
                }
            } else {
                $prefix = $isFree ? 'FREE-' : 'V-';
                do {
                    $username = $prefix . strtoupper(Str::random(6));
                } while (Voucher::withoutGlobalScopes()->where(function ($q) use ($username) {
                    $q->where('code', $username)->orWhere('username', $username);
                })->exists());
            }

            if (($validated['login_type'] ?? '') === 'username_only' || empty($validated['password'])) {
                $password = $username;
            } else {
                $password = trim($validated['password']);
            }

            // Keamanan: Reseller WAJIB memakai ID reseller miliknya sendiri dan WAJIB potong saldo/konsinyasi sesuai skema
            if ($isResellerUser) {
                $targetResellerId = $lockedActorReseller->id;
                $resellerPayment = $lockedActorReseller->isConsignmentOnly() ? 'consignment' : 'balance';
                $officePayment = 'system';
            } else {
                $targetResellerId = $validated['reseller_id'] ?? null;
                $resellerPayment = in_array($request->input('reseller_payment'), ['balance', 'cash', 'kasbon', 'consignment'], true)
                    ? $request->input('reseller_payment')
                    : 'balance';
                $officePayment = in_array($request->input('office_payment'), ['system', 'kasbon'], true)
                    ? $request->input('office_payment')
                    : 'system';
            }

            [$resellerPayment, $schemeError] = $this->resolveEnforcedResellerPayment(
                $targetResellerId ? (int) $targetResellerId : null,
                $resellerPayment,
                $isFree,
                $isResellerUser,
                $lockedActorReseller
            );
            if ($schemeError !== null) {
                return redirect()->back()->withErrors(['reseller_payment' => $schemeError])->withInput();
            }

            // Aturan Khusus Profil (misal paket 30 DAYS): jika generate via System/Kantor & berbayar, WAJIB masuk Penagihan Kasbon
            $forceSystemKasbon = !$isFree && empty($targetResellerId) && (bool) ($profile->require_kasbon ?? false);
            if ($forceSystemKasbon) {
                $officePayment = 'kasbon';
            }

            $isKasbon = !$isFree && (!empty($targetResellerId) ? $resellerPayment === 'kasbon' : $officePayment === 'kasbon');
            $kasbonDueDate = $isKasbon
                ? (!empty($validated['kasbon_due_date']) ? \Carbon\Carbon::parse($validated['kasbon_due_date'])->toDateString() : now()->addDays(7)->toDateString())
                : null;
            $kasbonNotes = $isKasbon && !empty($validated['kasbon_notes']) ? trim($validated['kasbon_notes']) : null;
            $costPerVoucher = max(0, (float) $profile->price - (float) ($profile->fee_reseller ?? 0));
            $kasbonNominalSingle = !empty($targetResellerId) ? $costPerVoucher : (float) $profile->price;

            if ($isKasbon && $kasbonNominalSingle <= 0) {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Nominal kasbon voucher harus lebih dari Rp 0.'
                ])->withInput();
            }

            $resolvedPaymentMethod = $isFree
                ? 'free'
                : (!empty($targetResellerId)
                    ? (in_array($resellerPayment, ['kasbon', 'cash', 'consignment'], true) ? $resellerPayment : 'balance')
                    : ($officePayment === 'kasbon' ? 'kasbon' : 'system'));

            // Normalisasi nomor telepon pembeli jika diisi (08xxx / 628xxx)
            $buyerPhone = !empty($validated['buyer_phone']) ? trim($validated['buyer_phone']) : null;
            if ($buyerPhone) {
                $buyerPhone = preg_replace('/[^0-9]/', '', $buyerPhone);
                if (str_starts_with($buyerPhone, '0')) {
                    $buyerPhone = '62' . substr($buyerPhone, 1);
                } elseif (str_starts_with($buyerPhone, '8')) {
                    $buyerPhone = '62' . $buyerPhone;
                }
            }

            $reseller = null;
            $voucher = null;
            $kasbonInvoice = null;

            try {
                \DB::transaction(function () use (
                    $user,
                    $validated,
                    $profile,
                    $targetResellerId,
                    $isFree,
                    $isResellerUser,
                    $resellerPayment,
                    $isKasbon,
                    $forceSystemKasbon,
                    $kasbonDueDate,
                    $kasbonNotes,
                    $costPerVoucher,
                    $kasbonNominalSingle,
                    $resolvedPaymentMethod,
                    $username,
                    $password,
                    $buyerPhone,
                    $activeCompanyId,
                    &$voucher,
                    &$kasbonInvoice
                ) {
                    if (!empty($targetResellerId) && !$isFree) {
                        $reseller = Reseller::lockForUpdate()->find($targetResellerId);
                        if (!$reseller) {
                            throw new \Exception('Data akun reseller tidak ditemukan.');
                        }
                        if ($isResellerUser && (!$reseller->is_active || $reseller->status === 'pending')) {
                            throw new \Exception('Akun kemitraan reseller sedang nonaktif.');
                        }
                        if ($resellerPayment === 'balance') {
                            if ($reseller->balance < $costPerVoucher) {
                                throw new \Exception('Saldo reseller tidak mencukupi (Butuh Rp ' . number_format($costPerVoucher, 0, ',', '.') . ', Saldo: Rp ' . number_format($reseller->balance, 0, ',', '.') . ').');
                            }
                            $reseller->balance -= $costPerVoucher;
                            $reseller->save();
                            \App\Models\ResellerTransaction::create([
                                'reseller_id' => $reseller->id,
                                'type' => 'debit',
                                'amount' => $costPerVoucher,
                                'description' => "Pembelian 1 Voucher {$profile->name}",
                                'reference_id' => 'VOUCHER-SINGLE',
                            ]);
                        } elseif ($resellerPayment === 'kasbon' && $costPerVoucher > 0) {
                            $orderDate = now();
                            $kasbonInvoice = \App\Models\Invoice::create([
                                'company_id' => $reseller->company_id ?: $activeCompanyId,
                                'customer_id' => $reseller->customer_id,
                                'reseller_id' => $reseller->id,
                                'amount' => $costPerVoucher,
                                'status' => 'unpaid',
                                'issued_date' => $orderDate->toDateString(),
                                'due_date' => $kasbonDueDate,
                                'period_month' => (int) $orderDate->format('n'),
                                'period_year' => (int) $orderDate->format('Y'),
                                'is_reseller_balance' => true,
                                'notes' => "Kasbon Generate Voucher {$username} ({$profile->name})" . ($kasbonNotes ? " - {$kasbonNotes}" : ''),
                            ]);
                        }
                    } elseif ($forceSystemKasbon && $kasbonNominalSingle > 0) {
                        $orderDate = now();
                        $buyerLabel = !empty($validated['buyer_name']) ? trim($validated['buyer_name']) : null;
                        $creatorLabel = $user?->name ? trim((string) $user->name) : null;
                        $sysNotes = "Kasbon Voucher System {$username} ({$profile->name})"
                            . ($buyerLabel ? " • Pembeli: {$buyerLabel}" : '')
                            . ($buyerPhone ? " ({$buyerPhone})" : '')
                            . ($creatorLabel ? " • Pembuat: {$creatorLabel}" : '')
                            . ($kasbonNotes ? " - {$kasbonNotes}" : '');
                        $kasbonInvoice = \App\Models\Invoice::create([
                            'company_id' => $activeCompanyId,
                            'customer_id' => !empty($validated['customer_id']) ? $validated['customer_id'] : null,
                            'reseller_id' => null,
                            'amount' => $kasbonNominalSingle,
                            'status' => 'unpaid',
                            'issued_date' => $orderDate->toDateString(),
                            'due_date' => $kasbonDueDate,
                            'period_month' => (int) $orderDate->format('n'),
                            'period_year' => (int) $orderDate->format('Y'),
                            'is_reseller_balance' => true,
                            'notes' => $sysNotes,
                        ]);
                    }

                    $voucher = Voucher::create([
                        'company_id' => $activeCompanyId,
                        'voucher_profile_id' => $profile->id,
                        'sell_price' => $isFree ? 0 : (float) $profile->price,
                        'fee_reseller' => $isFree ? 0 : (float) ($profile->fee_reseller ?? 0),
                        'reseller_id' => !empty($targetResellerId) ? $targetResellerId : null,
                        'created_by' => $user?->id,
                        'customer_id' => !empty($validated['customer_id']) ? $validated['customer_id'] : null,
                        'code' => $username,
                        'username' => $username,
                        'password' => $password,
                        'buyer_name' => !empty($validated['buyer_name']) ? trim($validated['buyer_name']) : null,
                        'buyer_phone' => $buyerPhone,
                        'status' => 'available',
                        'is_active' => true,
                        'is_free' => $isFree,
                        'payment_method' => $resolvedPaymentMethod,
                        'kasbon_due_date' => $kasbonDueDate,
                        'kasbon_paid_at' => null,
                        'kasbon_invoice_id' => $kasbonInvoice?->id,
                        'kasbon_notes' => $kasbonNotes,
                    ]);
                });
            } catch (\Exception $e) {
                return redirect()->back()->withErrors(['reseller_id' => $e->getMessage()])->withInput();
            }

            if ($voucher) {
                try {
                    $radiusSvc = app(RadiusService::class);
                    $radiusSvc->ensureVoucherProfileGroupSynced($profile);
                    $radiusSvc->syncVouchers(collect([$voucher]));
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Radius sync error: " . $e->getMessage());
                }

                if ($isKasbon) {
                    try {
                        \App\Models\AuditLog::createLog(
                            'Generate Voucher Kasbon',
                            $voucher,
                            null,
                            [
                                'code' => $username,
                                'profile' => $profile->name,
                                'reseller_id' => $targetResellerId,
                                'nominal' => $kasbonNominalSingle,
                                'due_date' => $kasbonDueDate,
                                'invoice_id' => $kasbonInvoice?->id,
                            ],
                            "Generate Voucher Kasbon {$username} ({$profile->name}) Rp " . number_format($kasbonNominalSingle, 0, ',', '.')
                        );
                    } catch (\Throwable $e) {}
                }
            }

            if ($isFree) {
                $msg = "Voucher Gratis {$username} ({$profile->name}) berhasil dibuat.";
            } elseif ($isKasbon) {
                $invInfo = $kasbonInvoice ? " • Invoice {$kasbonInvoice->invoice_number}" : '';
                $dueInfo = $kasbonDueDate ? \Carbon\Carbon::parse($kasbonDueDate)->format('d/m/Y') : '-';
                $msg = "Voucher Kasbon {$username} ({$profile->name}) berhasil dibuat — Belum Bayar Rp " . number_format($kasbonNominalSingle, 0, ',', '.') . " (Tempo {$dueInfo}{$invInfo}).";
            } else {
                $msg = "Voucher {$username} ({$profile->name}) berhasil dibuat.";
            }
            return redirect()->back()->with('success', $msg);
        }

        // Bulk / Massal Voucher
        $validated = $request->validate([
            'voucher_profile_id' => 'required|exists:voucher_profiles,id',
            'amount' => 'required|integer|min:1|max:500',
            'length' => 'required|integer|min:4|max:12',
            'prefix' => 'nullable|string|max:10',
            'type' => 'required|in:up,vc', // up = user & password, vc = code only (user=pass=code)
            'reseller_id' => 'nullable|exists:resellers,id',
            'customer_id' => 'nullable|exists:customers,id',
            'combination' => 'nullable|string|in:alphanumeric,alphanumeric_lower,alphanumeric_mixed,numeric,alpha,alpha_lower,clean_readable,clean_readable_lower,consonant_vowel,words_numeric',
            'is_free' => 'nullable|boolean',
            'cost_type' => 'nullable|string',
            'reseller_payment' => 'nullable|in:balance,cash,kasbon,consignment',
            'office_payment' => 'nullable|in:system,kasbon',
            'kasbon_due_date' => 'nullable|date',
            'kasbon_notes' => 'nullable|string|max:255',
        ]);

        $profile = VoucherProfile::findOrFail($validated['voucher_profile_id']);
        if ($profile->is_customer_free || $profile->duration === 'Mengikuti Pelanggan' || $profile->name === 'Hotspot Gratis Pelanggan') {
            return redirect()->back()->withErrors(['voucher_profile_id' => 'Profil khusus Hotspot Pelanggan ONT tidak dapat digunakan untuk generate voucher manual.'])->withInput();
        }
        if ($isResellerUser && $profile->price <= 0) {
            return redirect()->back()->withErrors(['voucher_profile_id' => 'Paket voucher gratis tidak dapat dijual oleh reseller.'])->withInput();
        }
        if ($isResellerUser && !VoucherProfile::isAllowedForResellerUser($user, (int) $profile->id)) {
            return redirect()->back()->withErrors(['voucher_profile_id' => "Akun Anda tidak memiliki hak akses untuk menjual profil voucher '{$profile->name}'."])->withInput();
        }
        if ($profile->price <= 0) {
            $isFree = true;
            if (!$isAdminLike && !$user->can('vouchers_free_create') && !$user->can('vouchers_create')) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengenerate voucher gratis.');
            }
        }

        // Keamanan: Reseller WAJIB memakai ID reseller miliknya sendiri dan WAJIB potong saldo/konsinyasi sesuai skema
        if ($isResellerUser) {
            $targetResellerId = $lockedActorReseller->id;
            $resellerPayment = $lockedActorReseller->isConsignmentOnly() ? 'consignment' : 'balance';
            $officePayment = 'system';
        } else {
            $targetResellerId = $validated['reseller_id'] ?? null;
            $resellerPayment = in_array($request->input('reseller_payment'), ['balance', 'cash', 'kasbon', 'consignment'], true)
                ? $request->input('reseller_payment')
                : 'balance';
            $officePayment = in_array($request->input('office_payment'), ['system', 'kasbon'], true)
                ? $request->input('office_payment')
                : 'system';
        }

        [$resellerPayment, $schemeError] = $this->resolveEnforcedResellerPayment(
            $targetResellerId ? (int) $targetResellerId : null,
            $resellerPayment,
            $isFree,
            $isResellerUser,
            $lockedActorReseller
        );
        if ($schemeError !== null) {
            return redirect()->back()->withErrors(['reseller_payment' => $schemeError])->withInput();
        }

        $reseller = null;
        $costPerVoucher = max(0, (float)$profile->price - (float)($profile->fee_reseller ?? 0));
        $totalPrice = $costPerVoucher * $validated['amount'];

        // Aturan Khusus Profil (misal paket 30 DAYS): jika generate via System/Kantor & berbayar, WAJIB masuk Penagihan Kasbon
        $forceSystemKasbon = !$isFree && empty($targetResellerId) && (bool) ($profile->require_kasbon ?? false);
        if ($forceSystemKasbon) {
            $officePayment = 'kasbon';
        }

        $isKasbon = !$isFree && (!empty($targetResellerId) ? $resellerPayment === 'kasbon' : $officePayment === 'kasbon');
        $kasbonDueDate = $isKasbon
            ? (!empty($validated['kasbon_due_date']) ? \Carbon\Carbon::parse($validated['kasbon_due_date'])->toDateString() : now()->addDays(7)->toDateString())
            : null;
        $kasbonNotes = $isKasbon && !empty($validated['kasbon_notes']) ? trim($validated['kasbon_notes']) : null;
        $totalKasbonNominal = !empty($targetResellerId) ? $totalPrice : ((float) $profile->price * (int) $validated['amount']);

        if ($isKasbon && $totalKasbonNominal <= 0) {
            return redirect()->back()->withErrors([
                'voucher_profile_id' => 'Nominal kasbon voucher harus lebih dari Rp 0.'
            ])->withInput();
        }

        $resolvedPaymentMethod = $isFree
            ? 'free'
            : (!empty($targetResellerId)
                ? (in_array($resellerPayment, ['kasbon', 'cash', 'consignment'], true) ? $resellerPayment : 'balance')
                : ($officePayment === 'kasbon' ? 'kasbon' : 'system'));

        if (!empty($targetResellerId) && !$isFree && $resellerPayment === 'balance') {
            $reseller = Reseller::find($targetResellerId);
            if ($reseller && $reseller->balance < $totalPrice) {
                return redirect()->back()->withErrors([
                    'reseller_id' => 'Saldo reseller tidak mencukupi (Butuh Rp ' . number_format($totalPrice, 0, ',', '.') . ', Saldo: Rp ' . number_format($reseller->balance, 0, ',', '.') . ').'
                ])->withInput();
            }
        }

        $vouchers = [];
        $now = now();
        $combination = $validated['combination'] ?? 'alphanumeric';

        $generateString = function($len, $comb) {
            switch ($comb) {
                case 'numeric':
                    $chars = '0123456789';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 10) + 1))), 0, $len);

                case 'alpha':
                    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 26) + 1))), 0, $len);

                case 'alpha_lower':
                    $chars = 'abcdefghijklmnopqrstuvwxyz';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 26) + 1))), 0, $len);

                case 'alphanumeric_lower':
                    $chars = '23456789abcdefghijklmnopqrstuvwxyz';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 34) + 1))), 0, $len);

                case 'alphanumeric_mixed':
                    $chars = '23456789abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 56) + 1))), 0, $len);

                case 'clean_readable':
                    // Anti-bingung (Tanpa 0, O, 1, I, L)
                    $chars = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 31) + 1))), 0, $len);

                case 'clean_readable_lower':
                    // Anti-bingung huruf kecil (Tanpa 0, o, 1, i, l)
                    $chars = '23456789abcdefghjkmnpqrstuvwxyz';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 31) + 1))), 0, $len);

                case 'words_numeric':
                    $words = ['KOPI', 'CERIA', 'MAJU', 'SUKSES', 'KILAT', 'SUPER', 'MANTAP', 'HEBAT', 'BINTANG', 'PINTAR', 'BERKAH', 'JAYA', 'CEPAT', 'ASIK', 'NET', 'HOT', 'SPEED'];
                    $word = $words[array_rand($words)];
                    $minDigits = 2;
                    $maxWordLen = max(2, $len - $minDigits);
                    if (strlen($word) > $maxWordLen) {
                        $word = substr($word, 0, $maxWordLen);
                    }
                    $numLen = max($minDigits, $len - strlen($word));
                    $num = '';
                    for ($k = 0; $k < $numLen; $k++) {
                        $num .= mt_rand(0, 9);
                    }
                    return substr($word . $num, 0, $len);

                case 'consonant_vowel':
                    $consonants = 'BCDFGHJKLMNPQRSTVWXYZ';
                    $vowels = 'AEU';
                    $res = '';
                    $numDigits = max(2, (int)floor($len / 3));
                    $charLen = max(2, $len - $numDigits);
                    for ($k = 0; $k < $charLen; $k++) {
                        $pool = ($k % 2 === 0) ? $consonants : $vowels;
                        $res .= $pool[mt_rand(0, strlen($pool) - 1)];
                    }
                    $num = '';
                    for ($k = 0; $k < $numDigits; $k++) {
                        $num .= mt_rand(0, 9);
                    }
                    $res .= $num;
                    return substr($res, 0, $len);

                case 'alphanumeric':
                default:
                    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 32) + 1))), 0, $len);
            }
        };

        $batchCodes = [];
        $radiusSvc = app(RadiusService::class);

        for ($i = 0; $i < $validated['amount']; $i++) {
            $prefix = !empty($validated['prefix']) ? trim($validated['prefix']) : ($isFree ? 'FREE-' : '');
            $len = $validated['length'];

            $rawRandom = $generateString($len, $combination);
            $code = $prefix . $rawRandom;
            if (!in_array($combination, ['alphanumeric_lower', 'alpha_lower', 'clean_readable_lower', 'alphanumeric_mixed'])) {
                $code = strtoupper($code);
            }

            $attempts = 0;
            while ((isset($batchCodes[$code]) || $radiusSvc->isUsernameTakenAcrossSystem($code)) && $attempts < 30) {
                $rawRandom = $generateString($len, $combination);
                $code = $prefix . $rawRandom;
                if (!in_array($combination, ['alphanumeric_lower', 'alpha_lower', 'clean_readable_lower', 'alphanumeric_mixed'])) {
                    $code = strtoupper($code);
                }
                $attempts++;
            }
            if (isset($batchCodes[$code]) || $radiusSvc->isUsernameTakenAcrossSystem($code)) {
                return redirect()->back()->withErrors([
                    'amount' => 'Gagal menghasilkan kode voucher unik. Coba ubah panjang kode atau prefix.'
                ])->withInput();
            }
            $batchCodes[$code] = true;

            if ($validated['type'] === 'vc') {
                $username = $code;
                $password = $code;
            } else {
                $username = $code;
                $rawPass = $generateString($len, $combination);
                $password = $rawPass;
                if (!in_array($combination, ['alphanumeric_lower', 'alpha_lower', 'clean_readable_lower', 'alphanumeric_mixed'])) {
                    $password = strtoupper($password);
                }
            }

            $vouchers[] = [
                'company_id' => $activeCompanyId,
                'voucher_profile_id' => $profile->id,
                'sell_price' => $isFree ? 0 : (float) $profile->price,
                'fee_reseller' => $isFree ? 0 : (float) ($profile->fee_reseller ?? 0),
                'reseller_id' => !empty($targetResellerId) ? $targetResellerId : null,
                'created_by' => $user?->id,
                'customer_id' => !empty($validated['customer_id']) ? $validated['customer_id'] : null,
                'code' => $code,
                'username' => $username,
                'password' => $password,
                'status' => 'available',
                'is_active' => true,
                'is_free' => $isFree,
                'payment_method' => $resolvedPaymentMethod,
                'kasbon_due_date' => $kasbonDueDate,
                'kasbon_paid_at' => null,
                'kasbon_invoice_id' => null,
                'kasbon_notes' => $kasbonNotes,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $kasbonInvoice = null;
        try {
            \DB::transaction(function () use (
                $user,
                $targetResellerId,
                $isFree,
                $isResellerUser,
                $profile,
                $validated,
                $resellerPayment,
                $isKasbon,
                $forceSystemKasbon,
                $kasbonDueDate,
                $kasbonNotes,
                $costPerVoucher,
                $totalPrice,
                $totalKasbonNominal,
                $activeCompanyId,
                &$vouchers,
                &$kasbonInvoice
            ) {
                if (!empty($targetResellerId) && !$isFree) {
                    $reseller = Reseller::lockForUpdate()->find($targetResellerId);
                    if (!$reseller) {
                        throw new \Exception('Data akun reseller tidak ditemukan.');
                    }
                    if ($isResellerUser && (!$reseller->is_active || $reseller->status === 'pending')) {
                        throw new \Exception('Akun kemitraan reseller sedang nonaktif.');
                    }
                    if ($resellerPayment === 'balance') {
                        if ($reseller->balance < $totalPrice) {
                            throw new \Exception('Saldo reseller tidak mencukupi (Butuh Rp ' . number_format($totalPrice, 0, ',', '.') . ', Saldo: Rp ' . number_format($reseller->balance, 0, ',', '.') . ').');
                        }

                        $reseller->balance -= $totalPrice;
                        $reseller->save();

                        \App\Models\ResellerTransaction::create([
                            'reseller_id' => $reseller->id,
                            'type' => 'debit',
                            'amount' => $totalPrice,
                            'description' => "Pembelian {$validated['amount']} Voucher {$profile->name} (Modal: Rp " . number_format($costPerVoucher, 0, ',', '.') . "/voucher)",
                            'reference_id' => 'VOUCHER-GEN',
                        ]);
                    } elseif ($resellerPayment === 'kasbon' && $totalPrice > 0) {
                        $orderDate = now();
                        $kasbonInvoice = \App\Models\Invoice::create([
                            'company_id' => $reseller->company_id ?: $activeCompanyId,
                            'customer_id' => $reseller->customer_id,
                            'reseller_id' => $reseller->id,
                            'amount' => $totalPrice,
                            'status' => 'unpaid',
                            'issued_date' => $orderDate->toDateString(),
                            'due_date' => $kasbonDueDate,
                            'period_month' => (int) $orderDate->format('n'),
                            'period_year' => (int) $orderDate->format('Y'),
                            'is_reseller_balance' => true,
                            'notes' => "Kasbon Generate {$validated['amount']} Voucher {$profile->name}" . ($kasbonNotes ? " - {$kasbonNotes}" : ''),
                        ]);

                        foreach ($vouchers as &$row) {
                            $row['kasbon_invoice_id'] = $kasbonInvoice->id;
                        }
                        unset($row);
                    }
                } elseif ($forceSystemKasbon && $totalKasbonNominal > 0) {
                    $orderDate = now();
                    $creatorLabel = $user?->name ? trim((string) $user->name) : null;
                    $kasbonInvoice = \App\Models\Invoice::create([
                        'company_id' => $activeCompanyId,
                        'customer_id' => !empty($validated['customer_id']) ? $validated['customer_id'] : null,
                        'reseller_id' => null,
                        'amount' => $totalKasbonNominal,
                        'status' => 'unpaid',
                        'issued_date' => $orderDate->toDateString(),
                        'due_date' => $kasbonDueDate,
                        'period_month' => (int) $orderDate->format('n'),
                        'period_year' => (int) $orderDate->format('Y'),
                        'is_reseller_balance' => true,
                        'notes' => "Kasbon Voucher System {$validated['amount']}x {$profile->name}"
                            . ($creatorLabel ? " • Pembuat: {$creatorLabel}" : '')
                            . ($kasbonNotes ? " - {$kasbonNotes}" : ''),
                    ]);

                    foreach ($vouchers as &$row) {
                        $row['kasbon_invoice_id'] = $kasbonInvoice->id;
                    }
                    unset($row);
                }

                // Chunk insert vouchers to keep queries light and safe
                foreach (array_chunk($vouchers, 100) as $chunk) {
                    Voucher::insert($chunk);
                }
            });
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['reseller_id' => $e->getMessage()])->withInput();
        }

        if (!empty($vouchers)) {
            $createdVouchers = Voucher::withoutGlobalScopes()
                ->where('company_id', $activeCompanyId)
                ->whereIn('code', array_keys($batchCodes))
                ->get();
            try {
                $radiusSvc->ensureVoucherProfileGroupSynced($profile);
                $radiusSvc->syncVouchers($createdVouchers);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Radius sync error: " . $e->getMessage());
            }

            if ($isKasbon) {
                try {
                    \App\Models\AuditLog::createLog(
                        'Generate Voucher Kasbon Massal',
                        $kasbonInvoice ?? $createdVouchers->first(),
                        null,
                        [
                            'amount' => (int) $validated['amount'],
                            'profile' => $profile->name,
                            'reseller_id' => $targetResellerId,
                            'total_nominal' => $totalKasbonNominal,
                            'due_date' => $kasbonDueDate,
                            'invoice_id' => $kasbonInvoice?->id,
                        ],
                        "Generate Kasbon {$validated['amount']} Voucher ({$profile->name}) Rp " . number_format($totalKasbonNominal, 0, ',', '.')
                    );
                } catch (\Throwable $e) {}
            }
        }

        if ($isFree) {
            $msg = "{$validated['amount']} Voucher Gratis ({$profile->name}) berhasil di-generate.";
        } elseif ($isKasbon) {
            $invInfo = $kasbonInvoice ? " • Invoice {$kasbonInvoice->invoice_number}" : '';
            $dueInfo = $kasbonDueDate ? \Carbon\Carbon::parse($kasbonDueDate)->format('d/m/Y') : '-';
            $msg = "{$validated['amount']} Voucher Kasbon ({$profile->name}) berhasil di-generate — Belum Bayar Rp " . number_format($totalKasbonNominal, 0, ',', '.') . " (Tempo {$dueInfo}{$invInfo}).";
        } else {
            $msg = "{$validated['amount']} Voucher ({$profile->name}) berhasil di-generate.";
        }

        return redirect()->back()->with('success', $msg);
    }

    public function generateForCustomer(Request $request, Customer $customer)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('vouchers_free_sync_customer') && !$user->can('vouchers_free_create')) {
            return redirect()->back()->withErrors(['message' => 'Anda tidak memiliki izin untuk menyinkronkan voucher gratis pelanggan.']);
        }

        $customer->loadMissing(['ont', 'package']);
        if (!$customer->ont) {
            return redirect()->back()->withErrors(['message' => "Pelanggan {$customer->name} belum memiliki data ONT."]);
        }

        $radius = app(RadiusService::class);
        $summary = $radius->repairAndSyncFreeHotspots(true, false, $customer);
        $freshOnt = $customer->ont->fresh();
        $username = $freshOnt?->hotspot_user ?: '-';
        $password = $freshOnt?->hotspot_password ?: '-';

        if ($summary['errors'] > 0) {
            return redirect()->back()->withErrors(['message' => "Gagal menyinkronkan voucher gratis untuk {$customer->name}."]);
        }

        $note = $summary['repaired_conflicts'] > 0
            ? ' (Bentrok PPPoE diperbaiki & paket PPPoE dipulihkan)'
            : ($summary['generated_missing'] > 0 ? ' (Akun baru dibuat & disimpan ke ONT)' : '');

        return redirect()->back()->with('success', "Voucher Gratis {$customer->name} ({$username} / {$password}) berhasil disinkronkan ke VizBillRadius{$note}.");
    }

    public function syncAllFreeCustomers(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('vouchers_free_sync_customer') && !$user->can('vouchers_free_create')) {
            return redirect()->back()->withErrors(['message' => 'Anda tidak memiliki izin untuk menyinkronkan massal voucher gratis pelanggan.']);
        }

        $radius = app(RadiusService::class);
        $res = $radius->repairAndSyncFreeHotspots(true, false);

        return redirect()->back()->with(
            'success',
            "Sinkronisasi massal selesai: {$res['repaired_conflicts']} bentrok PPPoE diperbaiki, {$res['generated_missing']} akun kosong dibuat, {$res['synced_active']} akun aktif siap dipakai di VizBillRadius, {$res['deactivated_inactive']} nonaktif/isolir dibersihkan."
        );
    }

    public function destroy(Voucher $voucher)
    {
        $user = auth()->user();
        $portal = (string) session('login_portal', '');
        $allowed = app(\App\Services\VoucherDeletionAccess::class)
            ->scope(Voucher::query(), $user, $portal)
            ->whereKey($voucher->getKey())->exists();
        abort_unless($allowed, 403, 'Anda tidak memiliki hak akses untuk menghapus voucher ini.');

        $result = app(\App\Services\VoucherDeletionService::class)
            ->deleteVouchers(collect([$voucher]), $user, $portal);

        if (!$result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    private function authorizeVoucherMutation($user, Voucher $voucher, array $staffPermissions = ['menu_vouchers'], string $forbiddenMsg = 'Anda tidak memiliki hak akses untuk mengubah voucher ini.'): void
    {
        if (!$user) {
            abort(403, $forbiddenMsg);
        }

        $isAdminLike = $this->hasAdminPrivileges($user);
        $inResellerPortal = session('login_portal') === 'reseller';
        $hasStaffPerm = $isAdminLike;
        if (!$hasStaffPerm) {
            foreach ($staffPermissions as $perm) {
                if ($user->can($perm)) {
                    $hasStaffPerm = true;
                    break;
                }
            }
        }

        if ($hasStaffPerm && !$inResellerPortal) {
            return;
        }

        $actorReseller = $this->resolveActorReseller($user);
        if (
            !$actorReseller
            || !$actorReseller->is_active
            || in_array(strtolower((string) ($actorReseller->status ?? 'active')), ['pending', 'rejected', 'suspended'], true)
            || !$actorReseller->canSellVouchers()
            || (int) $voucher->reseller_id !== (int) $actorReseller->id
        ) {
            abort(403, $forbiddenMsg);
        }
    }

    public function toggleStatus(Voucher $voucher)
    {
        $this->authorizeVoucherMutation(
            auth()->user(),
            $voucher,
            ['menu_vouchers', 'menu_vouchers_monitoring', 'voucher_monitoring_btn_toggle'],
            'Anda tidak memiliki hak akses untuk mengubah status voucher ini.'
        );

        $voucher->is_active = !$voucher->is_active;
        $voucher->save(); // This triggers Radius sync via VoucherObserver

        if (!$voucher->is_active) {
            // Kick user if they are currently online (kecuali jika kode menabrak kredensial pelanggan aktif)
            $radius = app(\App\Services\RadiusService::class);
            if ($voucher->username && !$radius->isProtectedCustomerCredentialForVoucher($voucher, $voucher->username)) {
                $radius->disconnect($voucher->username);
            }
        }

        $status = $voucher->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return redirect()->back()->with('success', "Voucher {$voucher->code} berhasil {$status}.");
    }
    
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:vouchers,id',
            'skip_protected' => 'nullable|boolean',
        ]);

        $user = auth()->user();
        $portal = (string) session('login_portal', '');
        $query = app(\App\Services\VoucherDeletionAccess::class)
            ->scope(Voucher::query(), $user, $portal)
            ->whereIn('vouchers.id', $validated['ids']);
        $vouchersToDelete = $query->get();

        abort_if($vouchersToDelete->count() !== count(array_unique($validated['ids'])), 403,
            'Sebagian voucher tidak dapat dihapus dengan hak akses Anda.');

        $skipProtected = $request->boolean('skip_protected', $vouchersToDelete->count() > 1);
        $result = app(\App\Services\VoucherDeletionService::class)
            ->deleteVouchers($vouchersToDelete, $user, $portal, $skipProtected);

        if (!$result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    public function assignBuyer(Request $request, Voucher $voucher)
    {
        $this->authorizeVoucherMutation(
            auth()->user(),
            $voucher,
            ['menu_vouchers', 'menu_vouchers_monitoring'],
            'Anda tidak memiliki hak akses untuk mengubah voucher ini.'
        );

        $validated = $request->validate([
            'buyer_name' => 'nullable|string|max:100',
            'buyer_phone' => 'nullable|string|max:30',
        ]);

        $buyerPhone = !empty($validated['buyer_phone']) ? trim($validated['buyer_phone']) : null;
        if ($buyerPhone) {
            $buyerPhone = preg_replace('/[^0-9]/', '', $buyerPhone);
            if (str_starts_with($buyerPhone, '0')) {
                $buyerPhone = '62' . substr($buyerPhone, 1);
            } elseif (str_starts_with($buyerPhone, '8')) {
                $buyerPhone = '62' . $buyerPhone;
            }
        }

        $voucher->update([
            'buyer_name' => !empty($validated['buyer_name']) ? trim($validated['buyer_name']) : null,
            'buyer_phone' => $buyerPhone,
        ]);

        return redirect()->back()->with('success', "Data pembeli voucher {$voucher->code} berhasil diperbarui.");
    }

    public function print(Request $request)
    {
        $filteredPrint = $request->input('scope') === 'filtered';
        if ($filteredPrint) {
            $request->validate([
                'ids' => 'prohibited',
                'customer_ids' => 'prohibited',
                'category' => 'nullable|in:consignment,reseller,office',
                'search' => 'nullable|string|max:255',
                'profile_id' => 'nullable|integer|min:1',
                'status' => 'nullable|in:available,used,expired,online,offline,kasbon,consignment,consignment_unsettled,consignment_settled',
                'reseller_id' => ['nullable', 'regex:/^(system|[1-9][0-9]*)$/D'],
                'area_id' => 'nullable|integer|min:1',
                'start_date' => 'nullable|date_format:Y-m-d',
                'end_date' => 'nullable|date_format:Y-m-d',
            ]);
        }

        $rawCustomerIds = $request->input('customer_ids');
        if (is_string($rawCustomerIds)) {
            $customerIds = array_values(array_filter(array_map('intval', explode(',', $rawCustomerIds))));
        } else {
            $customerIds = array_values(array_filter(array_map('intval', (array) $rawCustomerIds)));
        }

        if (!empty($customerIds)) {
            $user = auth()->user();
            $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower(trim((string) ($user->role ?? ''))), ['admin', 'super admin', 'superadmin', 'super-admin'], true));
            $canPrintCustomerFree = $isAdminLike || ($user && $user->can('vouchers_free_print'));
            if (!$canPrintCustomerFree || session('login_portal') === 'reseller') {
                abort(403, 'Anda tidak memiliki hak akses untuk mencetak kartu hotspot gratis pelanggan.');
            }

            $freeProfile = VoucherProfile::where('is_customer_free', true)->first()
                ?? new VoucherProfile([
                    'name' => 'Hotspot Gratis Pelanggan',
                    'price' => 0,
                    'duration' => 'Aktif Langganan',
                    'limit_rate' => '5M/5M',
                    'shared_users' => 1,
                    'is_customer_free' => true,
                ]);

            $customersForPrint = Customer::with(['ont', 'package', 'areaModel'])
                ->whereIn('id', $customerIds)
                ->get()
                ->sortBy(fn ($c) => array_search($c->id, $customerIds, true))
                ->values();

            $vouchers = collect();
            foreach ($customersForPrint as $cust) {
                $ont = $cust->ont;
                $hsUser = trim((string) ($ont?->hotspot_user ?? ''));
                if ($hsUser === '') {
                    continue;
                }
                $hsPass = trim((string) ($ont?->hotspot_password ?? ''));
                $v = new Voucher([
                    'voucher_profile_id' => $freeProfile->id,
                    'customer_id' => $cust->id,
                    'code' => $hsUser,
                    'username' => $hsUser,
                    'password' => $hsPass !== '' ? $hsPass : $hsUser,
                    'status' => 'used',
                    'is_active' => true,
                    'is_free' => true,
                    'payment_method' => 'free',
                ]);
                $v->setRelation('profile', $freeProfile);
                $v->setRelation('customer', $cust);
                $v->display_customer_label = trim($cust->name . ($cust->customer_code ? " ({$cust->customer_code})" : ''));
                $vouchers->push($v);
            }
        } else {
            $printUser = auth()->user();
            $printAdmin = $this->hasAdminPrivileges($printUser);
            $printResellerPortal = $this->isResellerPortalActor($printUser, $printAdmin);
            if ($resp = $this->authorizeVoucherAccess($printUser, $printResellerPortal, $printAdmin)) {
                return $resp;
            }

            $rawIds = $request->input('ids');
            if (is_string($rawIds)) {
                $ids = array_filter(explode(',', $rawIds));
            } else {
                $ids = (array) $rawIds;
            }

            $query = Voucher::with(['profile', 'reseller.customer', 'reseller.user', 'customer']);
            if ($filteredPrint) {
                $rawCategory = (string) $request->input('category', '');
                $allowedCategories = $printResellerPortal ? ['consignment', 'reseller'] : ['consignment', 'reseller', 'office'];
                $category = in_array($rawCategory, $allowedCategories, true) ? $rawCategory : '';
                $online = in_array($request->input('status'), ['online', 'offline'], true)
                    ? $this->onlineVoucherUsernames() : [];
                $this->applyPaidListFilters($query, $request, $category, $online);
                // Fail explicitly instead of exhausting memory or silently printing a subset.
                $query->limit(self::MAX_FILTERED_PRINT + 1);
            } elseif (!empty($ids)) {
                $query->whereIn('vouchers.id', $ids);
            }

            $this->applyResellerFilter($query);
            $vouchers = $query->latest('vouchers.id')->get();
            abort_if($filteredPrint && $vouchers->count() > self::MAX_FILTERED_PRINT, 422,
                'Maksimal '.self::MAX_FILTERED_PRINT.' voucher per proses cetak. Persempit filter paket, tanggal, atau reseller.');
            foreach ($vouchers as $v) {
                if ($v->customer) {
                    $v->display_customer_label = trim($v->customer->name . ($v->customer->customer_code ? " ({$v->customer->customer_code})" : ''));
                }
            }
        }

        // Format nomor WA agar rapi dibaca (misal: 0812-3456-7890)
        $formatDisplayWa = function (?string $raw): ?string {
            if (empty($raw)) {
                return null;
            }
            $digits = preg_replace('/[^0-9]/', '', $raw);
            if (strlen($digits) < 8) {
                return trim($raw);
            }
            if (str_starts_with($digits, '62')) {
                $digits = '0' . substr($digits, 2);
            } elseif (str_starts_with($digits, '8')) {
                $digits = '0' . $digits;
            }
            if (strlen($digits) >= 11) {
                return substr($digits, 0, 4) . '-' . substr($digits, 4, 4) . '-' . substr($digits, 8);
            }
            return substr($digits, 0, 4) . '-' . substr($digits, 4);
        };

        // Siapkan info Reseller (Konter/Outlet) + No. WA & metadata pada setiap voucher
        $currentUser = auth()->user();
        $isAdminLike = $currentUser && (
            $currentUser->isAdmin()
            || in_array(strtolower($currentUser->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo', 'management', 'keuangan'])
            || (method_exists($currentUser, 'hasRole') && ($currentUser->hasRole('admin') || $currentUser->hasRole('super admin') || $currentUser->hasRole('superadmin')))
        );
        $isResellerUser = $this->isResellerPortalActor($currentUser, $isAdminLike);

        $loggedInReseller = null;
        if ($isResellerUser) {
            $loggedInReseller = $this->resolveActorReseller($currentUser)?->load(['customer', 'user']);
        }

        $companyName = \App\Models\Setting::get('company_name') ?: \App\Models\Setting::get('app_name', config('app.name', 'VIZBILL'));
        $companyPhone = $formatDisplayWa(\App\Models\Setting::get('company_phone', ''));
        $companyWebsite = \App\Models\Setting::get('company_website', '');
        $hotspotDns = \App\Models\Setting::get('hotspot_dns_name')
            ?: \App\Models\Setting::get('hotspot_login_url')
            ?: ($companyWebsite ?: 'http://hotspot.login');

        $rawLogo = \App\Models\Setting::get('company_logo') ?: \App\Models\Setting::get('app_logo');
        $logoUrl = null;
        if (!empty($rawLogo)) {
            if (str_starts_with($rawLogo, 'http://') || str_starts_with($rawLogo, 'https://') || str_starts_with($rawLogo, 'data:')) {
                $logoUrl = $rawLogo;
            } elseif (str_starts_with($rawLogo, 'storage/') || str_starts_with($rawLogo, '/storage/')) {
                $logoUrl = asset(ltrim($rawLogo, '/'));
            } else {
                $logoUrl = asset('storage/' . ltrim($rawLogo, '/'));
            }
        }

        $loggedInOutlet = $loggedInReseller ? trim((string) ($loggedInReseller->outlet_name ?? '')) : '';
        $defaultResellerName = $loggedInReseller
            ? ($loggedInOutlet !== '' ? $loggedInOutlet : ($loggedInReseller->customer?->name ?: $loggedInReseller->user?->name))
            : null;
        $defaultResellerPhone = $loggedInReseller
            ? $formatDisplayWa($loggedInReseller->customer?->phone ?: $loggedInReseller->user?->phone)
            : null;

        foreach ($vouchers as $v) {
            $vOutletName = trim((string) ($v->reseller?->outlet_name ?? ''));
            $rName = ($vOutletName !== '' ? $vOutletName : null)
                ?: $v->reseller?->customer?->name
                ?: $v->reseller?->user?->name
                ?: $defaultResellerName;
            $rPhoneRaw = $v->reseller?->customer?->phone
                ?: $v->reseller?->user?->phone
                ?: ($loggedInReseller ? ($loggedInReseller->customer?->phone ?: $loggedInReseller->user?->phone) : null);

            $v->display_reseller_name = $rName ?: null;
            $v->display_reseller_phone = $formatDisplayWa($rPhoneRaw);
            $v->display_reseller_tier = $v->reseller?->tier === 'master' ? 'Master Reseller' : ($rName ? 'Reseller Resmi' : null);
        }

        $brand = [
            'name' => $companyName,
            'phone' => $companyPhone,
            'website' => $companyWebsite,
            'hotspot_dns' => $hotspotDns,
            'logo_url' => $logoUrl,
            'default_reseller_name' => $defaultResellerName,
            'default_reseller_phone' => $defaultResellerPhone,
        ];

        $validTemplates = [
            'executive_indigo',
            'emerald_fintech',
            'obsidian_gold',
            'royal_violet',
            'sunset_coral',
            'ocean_breeze',
            'boarding_pass',
            'nordic_minimal',
            'mikhmon_pro',
            'thermal_pos',
            'cyber_hud',
            'smart_card',
            'vertical_badge',
            'split_ribbon',
            'glass_aurora',
            'coupon_stub',
        ];
        $reqTpl = (string) $request->query('template', '');
        $initialTemplate = in_array($reqTpl, $validTemplates, true) ? $reqTpl : 'executive_indigo';

        $isResellerUser = (bool) $isResellerUser;

        return view('vouchers.print', compact('vouchers', 'brand', 'initialTemplate', 'isResellerUser'));
    }

    /**
     * Bersihkan semua voucher gratis yang statusnya sudah expired.
     */
    public function cleanExpiredFree(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->can('vouchers_free_delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus voucher expired.');
        }

        $query = app(\App\Services\VoucherDeletionAccess::class)
            ->scope(Voucher::query(), $user, (string) session('login_portal', ''))
            ->where('status', 'expired')
            ->where(function($q) {
                $q->where('is_free', true)
                  ->orWhere('payment_method', 'free')
                  ->orWhereHas('profile', function($pq) {
                      $pq->where('price', 0);
                  });
            })
            ->whereDoesntHave('profile', function($pq) {
                $pq->where('is_customer_free', true)
                   ->orWhere('duration', 'Mengikuti Pelanggan')
                   ->orWhere('name', 'Hotspot Gratis Pelanggan');
            });

        $vouchersToDelete = $query->get();
        $count = $vouchersToDelete->count();

        if ($count === 0) {
            return redirect()->back()->with('info', 'Tidak ada voucher gratis expired untuk dibersihkan.');
        }

        $radius = app(RadiusService::class);
        foreach ($vouchersToDelete as $v) {
            try {
                if ($v->username && !$radius->isProtectedCustomerCredentialForVoucher($v, $v->username)) {
                    $radius->removeUser($v->username);
                }
                if ($v->code && $v->code !== $v->username && !$radius->isProtectedCustomerCredentialForVoucher($v, $v->code)) {
                    $radius->removeUser($v->code);
                }
            } catch (\Throwable $e) {}
        }

        $deletedIds = $vouchersToDelete->pluck('id')->all();
        $deletedCodes = $vouchersToDelete->pluck('code')->filter()->values()->all();
        Voucher::whereIn('id', $deletedIds)->delete();

        if (\Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
            \App\Models\AuditLog::createLog(
                'Bersihkan Voucher Gratis Expired',
                \App\Models\Voucher::class,
                ['count' => count($deletedIds), 'codes_sample' => array_slice($deletedCodes, 0, 20)],
                'deleted',
                'Pembersihan ' . count($deletedIds) . ' voucher gratis berstatus expired.'
            );
        }

        return redirect()->back()->with('success', "{$count} Voucher gratis yang expired berhasil dibersihkan dari sistem.");
    }

    /**
     * Trigger manual sinkronisasi dan audit voucher expired sekarang.
     */
    public function checkExpiredNow(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_vouchers_free') && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk memeriksa status voucher expired.');
        }

        $expiredCount = self::checkAndExpireVouchers();
        return redirect()->back()->with('success', "Pemeriksaan selesai. {$expiredCount} voucher ditandai sebagai expired.");
    }

    /**
     * Tandai voucher tertentu sebagai expired secara paksa & disconnect dari RADIUS.
     */
    public function forceExpire(Voucher $voucher)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_vouchers_free') && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status voucher.');
        }

        $voucher->status = 'expired';
        $voucher->used_at = $voucher->used_at ?? now();
        $voucher->save();

        try {
            $radius = app(RadiusService::class);
            if ($voucher->username && !$radius->isProtectedCustomerCredentialForVoucher($voucher, $voucher->username)) {
                $radius->disconnect($voucher->username);
                $radius->removeUser($voucher->username);
            }
            if ($voucher->code && $voucher->code !== $voucher->username && !$radius->isProtectedCustomerCredentialForVoucher($voucher, $voucher->code)) {
                $radius->disconnect($voucher->code);
                $radius->removeUser($voucher->code);
            }
        } catch (\Throwable $e) {}

        return redirect()->back()->with('success', "Voucher {$voucher->code} berhasil diubah statusnya menjadi Expired.");
    }

    /**
     * Putuskan sesi Hotspot Gratis milik pelanggan ONT secara menyeluruh (CoA + MikroTik API + Cookie Cleanup)
     * tanpa menyentuh sesi PPPoE modem ONT.
     */
    public function disconnectCustomerFreeHotspot(Request $request, Customer $customer)
    {
        $user = auth()->user();
        $loginPortal = $request->hasSession() ? (string) $request->session()->get('login_portal', '') : '';
        $roleLower = strtolower(trim((string) ($user?->role ?? '')));
        if (!$user
            || in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
            || in_array($roleLower, ['customer', 'pelanggan', 'reseller', 'biller', 'affiliate'], true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memutuskan sesi hotspot gratis pelanggan.');
        }

        if (!$this->hasAdminPrivileges($user)
            && !$user->can('vouchers_free_sync_customer')
            && !$user->can('voucher_monitoring_btn_kick')
            && !$user->can('menu_vouchers_free')
            && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk memutuskan sesi hotspot gratis pelanggan.');
        }

        $customer->loadMissing(['ont', 'package']);
        $ont = $customer->ont;
        $hotspotUser = trim((string) ($ont?->hotspot_user ?? ''));

        if (!$ont || $hotspotUser === '') {
            return redirect()->back()->with('error', "Pelanggan {$customer->name} belum memiliki akun Hotspot Gratis.");
        }

        $radius = app(RadiusService::class);
        $isHsPkg = $radius->isHotspotPackageCustomer($customer, $ont);
        if ($radius->isFreeHotspotConflictingWithPppoe($ont, $isHsPkg)) {
            return redirect()->back()->with(
                'error',
                "Username hotspot {$hotspotUser} bentrok dengan akun PPPoE. Jalankan 'Sinkron / Buat Voucher' terlebih dahulu agar koneksi PPPoE tidak ikut terputus."
            );
        }

        $summary = $radius->forceDisconnectUsernames(
            $customer,
            [$hotspotUser],
            true,
            false,
            'Admin-Reset'
        );

        $hostsRemoved = (int) ($summary['hosts_removed'] ?? 0);
        try {
            \App\Models\AuditLog::createLog(
                'Kick Hotspot Gratis ONT',
                'CustomerFreeHotspot',
                ['customer_id' => $customer->id, 'customer_code' => $customer->customer_code, 'hotspot_user' => $hotspotUser],
                $summary,
                "Kick Hotspot Gratis ONT {$hotspotUser} ({$customer->name}): CoA={$summary['coa_kicked']}, API={$summary['api_kicked']}, Cookie={$summary['cookies_removed']}, Host={$hostsRemoved}, RadAcct={$summary['radacct_closed']}"
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[HOTSPOT KICK] AuditLog error: ' . $e->getMessage());
        }

        $cookieNote = $summary['cookies_removed'] > 0
            ? " & {$summary['cookies_removed']} cookie hotspot dibersihkan"
            : '';
        $hostNote = $hostsRemoved > 0
            ? " & {$hostsRemoved} host hotspot direset"
            : '';

        if ($summary['coa_kicked'] > 0 || $summary['api_kicked'] > 0) {
            return redirect()->back()->with(
                'success',
                "Sesi hotspot {$hotspotUser} milik {$customer->name} berhasil diputuskan (Kick){$cookieNote}{$hostNote}."
            );
        }

        if ($summary['radacct_closed'] > 0) {
            return redirect()->back()->with(
                'success',
                "Sesi hotspot {$hotspotUser} milik {$customer->name} di router sudah terputus; {$summary['radacct_closed']} sesi menggantung di VizBillRadius berhasil dibersihkan{$cookieNote}{$hostNote}."
            );
        }

        if ($summary['cookies_removed'] > 0 || $hostsRemoved > 0) {
            $cleanedParts = [];
            if ($summary['cookies_removed'] > 0) {
                $cleanedParts[] = "{$summary['cookies_removed']} cookie hotspot";
            }
            if ($hostsRemoved > 0) {
                $cleanedParts[] = "{$hostsRemoved} host hotspot";
            }
            return redirect()->back()->with(
                'success',
                "Sesi aktif {$hotspotUser} sudah offline; " . implode(' & ', $cleanedParts) . ' di router berhasil dibersihkan.'
            );
        }

        return redirect()->back()->with(
            'error',
            "User hotspot {$hotspotUser} milik {$customer->name} sedang tidak memiliki sesi aktif (sudah Offline) atau NAS tidak terjangkau."
        );
    }

    /**
     * Putuskan koneksi sesi online voucher gratis aktif dari VizBillRadius (CoA + MikroTik API + Cookie & Host Cleanup).
     */
    public function disconnectFreeSession(Voucher $voucher)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin()
            && !$user->can('voucher_monitoring_btn_kick')
            && !$user->can('menu_vouchers_free')
            && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk memutuskan sesi voucher gratis.');
        }

        $voucher->loadMissing('customer');
        $targets = array_values(array_unique(array_filter([
            trim((string) ($voucher->username ?? '')),
            trim((string) ($voucher->code ?? '')),
        ])));

        if (empty($targets)) {
            return redirect()->back()->with('error', 'Voucher tidak memiliki username/kode yang valid.');
        }

        $radius = app(RadiusService::class);
        $summary = $voucher->company_id
            ? $radius->forceDisconnectUsernames(
                $voucher->customer,
                $targets,
                true,
                false,
                'Admin-Reset',
                (int) $voucher->company_id
            )
            : $radius->forceDisconnectUsernames(
                $voucher->customer,
                $targets,
                true,
                false,
                'Admin-Reset'
            );

        $hostsRemoved = (int) ($summary['hosts_removed'] ?? 0);
        try {
            \App\Models\AuditLog::createLog(
                'Kick Voucher Gratis',
                'Voucher',
                ['voucher_id' => $voucher->id, 'code' => $voucher->code, 'usernames' => $targets],
                $summary,
                "Kick Voucher Gratis {$voucher->code}: CoA={$summary['coa_kicked']}, API={$summary['api_kicked']}, Cookie={$summary['cookies_removed']}, Host={$hostsRemoved}, RadAcct={$summary['radacct_closed']}"
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[VOUCHER KICK] AuditLog error: ' . $e->getMessage());
        }

        $cookieNote = $summary['cookies_removed'] > 0
            ? " & {$summary['cookies_removed']} cookie hotspot dibersihkan"
            : '';
        $hostNote = $hostsRemoved > 0
            ? " & {$hostsRemoved} host hotspot direset"
            : '';

        if ($summary['coa_kicked'] > 0 || $summary['api_kicked'] > 0) {
            return redirect()->back()->with('success', "Sesi online voucher gratis {$voucher->code} berhasil diputuskan (Kick){$cookieNote}{$hostNote}.");
        }

        if ($summary['radacct_closed'] > 0) {
            return redirect()->back()->with('success', "Sesi voucher {$voucher->code} di router sudah terputus; {$summary['radacct_closed']} sesi menggantung di VizBillRadius berhasil dibersihkan{$cookieNote}{$hostNote}.");
        }

        if ($summary['cookies_removed'] > 0 || $hostsRemoved > 0) {
            $cleanedParts = [];
            if ($summary['cookies_removed'] > 0) {
                $cleanedParts[] = "{$summary['cookies_removed']} cookie hotspot";
            }
            if ($hostsRemoved > 0) {
                $cleanedParts[] = "{$hostsRemoved} host hotspot";
            }
            return redirect()->back()->with('success', "Sesi aktif voucher {$voucher->code} sudah offline; " . implode(' & ', $cleanedParts) . ' di router berhasil dibersihkan.');
        }

        return redirect()->back()->with('error', "Voucher {$voucher->code} sedang tidak memiliki sesi aktif (sudah Offline) atau NAS tidak terjangkau.");
    }

    /**
     * Kick / putus paksa sesi aktif voucher (mendukung akun Reseller untuk vouchernya sendiri, maupun Admin/Staf).
     * Membersihkan sesi aktif MikroTik, CoA Disconnect, cookie/host hotspot, dan sesi menggantung di radacct
     * agar voucher yang nyangkut di perangkat lain bisa langsung login ulang di perangkat baru.
     */
    public function kickSession(Voucher $voucher)
    {
        $user = auth()->user();
        $inResellerPortal = session('login_portal') === 'reseller';
        $hasStaffPermission = $user && !$inResellerPortal && (
            $this->hasAdminPrivileges($user)
            || $user->can('voucher_monitoring_btn_kick')
            || $user->can('menu_vouchers_monitoring')
            || $user->can('menu_vouchers')
        );

        $actorLabel = 'Admin/Staf';
        if (!$hasStaffPermission) {
            $reseller = $this->getOrCreateReseller($user);
            if (
                !$reseller
                || !$reseller->is_active
                || in_array(strtolower((string) ($reseller->status ?? 'active')), ['pending', 'rejected', 'suspended'], true)
                || !$reseller->canSellVouchers()
                || (int) $voucher->reseller_id !== (int) $reseller->id
            ) {
                abort(403, 'Anda hanya dapat melakukan kick pada voucher milik akun reseller Anda sendiri.');
            }
            $actorLabel = 'Reseller #' . $reseller->id;
        }

        $voucher->loadMissing('customer');
        $targets = array_values(array_unique(array_filter([
            trim((string) ($voucher->username ?? '')),
            trim((string) ($voucher->code ?? '')),
        ])));

        if (empty($targets)) {
            return redirect()->back()->with('error', 'Voucher tidak memiliki username/kode yang valid.');
        }

        $radius = app(RadiusService::class);
        $summary = $voucher->company_id
            ? $radius->forceDisconnectUsernames(
                $voucher->customer,
                $targets,
                true,
                false,
                'Admin-Reset',
                (int) $voucher->company_id
            )
            : $radius->forceDisconnectUsernames(
                $voucher->customer,
                $targets,
                true,
                false,
                'Admin-Reset'
            );

        $hostsRemoved = (int) ($summary['hosts_removed'] ?? 0);
        try {
            \App\Models\AuditLog::createLog(
                'Kick Voucher',
                'Voucher',
                ['voucher_id' => $voucher->id, 'code' => $voucher->code, 'usernames' => $targets, 'actor' => $actorLabel],
                $summary,
                "Kick Voucher {$voucher->code} oleh {$actorLabel}: CoA={$summary['coa_kicked']}, API={$summary['api_kicked']}, Cookie={$summary['cookies_removed']}, Host={$hostsRemoved}, RadAcct={$summary['radacct_closed']}"
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[VOUCHER KICK] AuditLog error: ' . $e->getMessage());
        }

        $cookieNote = $summary['cookies_removed'] > 0
            ? " & {$summary['cookies_removed']} cookie hotspot dibersihkan"
            : '';
        $hostNote = $hostsRemoved > 0
            ? " & {$hostsRemoved} host hotspot direset"
            : '';

        if ($summary['coa_kicked'] > 0 || $summary['api_kicked'] > 0) {
            return redirect()->back()->with('success', "Voucher {$voucher->code} berhasil di-Kick dari perangkat aktif{$cookieNote}{$hostNote}. Sekarang bisa login ulang di perangkat baru.");
        }

        if ($summary['radacct_closed'] > 0) {
            return redirect()->back()->with('success', "Sesi menggantung voucher {$voucher->code} ({$summary['radacct_closed']} sesi RADIUS) berhasil dibersihkan{$cookieNote}{$hostNote}. Sekarang bisa login ulang.");
        }

        if ($summary['cookies_removed'] > 0 || $hostsRemoved > 0) {
            $cleanedParts = [];
            if ($summary['cookies_removed'] > 0) {
                $cleanedParts[] = "{$summary['cookies_removed']} cookie hotspot";
            }
            if ($hostsRemoved > 0) {
                $cleanedParts[] = "{$hostsRemoved} host hotspot";
            }
            return redirect()->back()->with('success', "Voucher {$voucher->code} sudah offline; " . implode(' & ', $cleanedParts) . ' di router berhasil dibersihkan agar tidak nyangkut.');
        }

        return redirect()->back()->with('info', "Voucher {$voucher->code} saat ini tidak memiliki sesi aktif (sudah Offline) dan siap digunakan untuk login.");
    }

    /**
     * Perpanjang voucher yang sudah habis masa aktifnya (expired) tanpa mengubah kode & username login.
     * Histori periode lama diarsipkan pada baris lama (code/username diberi akhiran #R{id} dan radacct lama ikut dipindahkan
     * ke key arsip), sementara baris voucher baru aktif kembali dengan kode asli & durasi RADIUS mulai bersih dari nol.
     */
    public function renew(Request $request, Voucher $voucher)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Anda tidak memiliki hak akses untuk memperpanjang voucher.');
        }

        $isAdminLike = $user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']);
        $isResellerUser = $this->isResellerPortalActor($user, $isAdminLike);

        $actorReseller = null;
        if ($isResellerUser && (!$isAdminLike || session('login_portal') === 'reseller')) {
            $actorReseller = $this->getOrCreateReseller($user);
            if (!$actorReseller || !$actorReseller->is_active || $actorReseller->status === 'pending') {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.'
                ]);
            }
            if (!$actorReseller->canSellVouchers()) {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Layanan penjualan voucher hotspot belum dibuka untuk akun Anda.'
                ]);
            }
            if ((int) $voucher->reseller_id !== (int) $actorReseller->id) {
                abort(403, 'Anda hanya dapat memperpanjang voucher milik akun reseller Anda sendiri.');
            }
            $isAdminMode = false;
        } else {
            if (!$isAdminLike && !$user->can('vouchers_create') && !$user->can('menu_vouchers')) {
                abort(403, 'Anda tidak memiliki hak akses untuk memperpanjang voucher.');
            }
            $isAdminMode = true;
        }

        $validated = $request->validate([
            'voucher_profile_id' => 'required|exists:voucher_profiles,id',
            'payment_mode' => 'nullable|in:balance,cash,free,kasbon',
            'custom_price' => 'nullable|numeric|min:0',
            'reseller_id' => 'nullable|exists:resellers,id',
            'order_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:order_date',
            'kasbon_notes' => 'nullable|string|max:255',
            'password' => 'nullable|string|min:1|max:50',
            'buyer_name' => 'nullable|string|max:100',
            'buyer_phone' => 'nullable|string|max:30',
        ], [
            'due_date.after_or_equal' => 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal order.',
        ]);

        $voucher->loadMissing(['profile', 'customer']);
        if ($voucher->is_renewal_archive) {
            return redirect()->back()->withErrors([
                'voucher_profile_id' => 'Baris ini adalah arsip riwayat perpanjangan lama. Silakan perpanjang voucher dengan kode aktif terbaru.'
            ]);
        }

        if ($voucher->profile && ($voucher->profile->is_customer_free || $voucher->profile->duration === 'Mengikuti Pelanggan' || $voucher->profile->name === 'Hotspot Gratis Pelanggan')) {
            return redirect()->back()->withErrors([
                'voucher_profile_id' => 'Voucher gratis bawaan pelanggan ONT mengikuti status tagihan pelanggan dan tidak dapat diperpanjang dari menu ini.'
            ]);
        }

        if ($voucher->status !== 'expired') {
            return redirect()->back()->withErrors([
                'voucher_profile_id' => "Voucher {$voucher->code} belum berstatus expired (status saat ini: {$voucher->status}). Hanya voucher yang sudah habis masa aktifnya yang dapat diperpanjang."
            ]);
        }

        $profile = VoucherProfile::findOrFail($validated['voucher_profile_id']);
        if ($profile->is_customer_free || $profile->duration === 'Mengikuti Pelanggan' || $profile->name === 'Hotspot Gratis Pelanggan') {
            return redirect()->back()->withErrors([
                'voucher_profile_id' => 'Profil khusus Hotspot Pelanggan ONT tidak dapat digunakan untuk perpanjangan voucher.'
            ]);
        }

        if (!$isAdminMode) {
            if ($profile->price <= 0) {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Paket voucher gratis tidak dapat dijual/diperpanjang oleh reseller.'
                ]);
            }
            if (!VoucherProfile::isAllowedForResellerUser($user, (int) $profile->id)) {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => "Akun Anda tidak memiliki hak akses untuk paket voucher '{$profile->name}'."
                ]);
            }
        }

        $activeCompanyId = session('active_company_id');
        if (!$activeCompanyId || $activeCompanyId === 'all') {
            $activeCompanyId = $voucher->company_id ?: ($user->company_id ?: 1);
        }
        $activeCompanyId = (int) $activeCompanyId;

        $targetResellerId = $isAdminMode
            ? (array_key_exists('reseller_id', $validated) && $validated['reseller_id'] ? (int) $validated['reseller_id'] : $voucher->reseller_id)
            : $actorReseller->id;

        $paymentMode = $isAdminMode
            ? ($validated['payment_mode'] ?? ($targetResellerId ? 'balance' : 'cash'))
            : 'balance';

        if ($paymentMode === 'balance' && !$targetResellerId) {
            $paymentMode = 'cash';
        }

        // Aturan Khusus Profil Wajib Kasbon (misal 30 DAY): jika perpanjangan System/Kantor & berbayar, wajib lewat Penagihan Kasbon + Validasi
        $forceSystemKasbon = $isAdminMode && $paymentMode !== 'free' && empty($targetResellerId) && (bool) ($profile->require_kasbon ?? false);
        if ($forceSystemKasbon) {
            $paymentMode = 'kasbon';
        }

        $hasCustomPrice = $isAdminMode && array_key_exists('custom_price', $validated) && $validated['custom_price'] !== null && $validated['custom_price'] !== '';
        if ($paymentMode === 'free' || (!$hasCustomPrice && (float) $profile->price <= 0)) {
            $paymentMode = 'free';
            $sellPrice = 0.0;
            $feeReseller = 0.0;
        } elseif ($hasCustomPrice) {
            // Harga khusus kantor untuk reseller / pemakaian pribadi (netto tanpa fee tambahan)
            $sellPrice = (float) $validated['custom_price'];
            $feeReseller = 0.0;
        } else {
            $sellPrice = (float) $profile->price;
            $feeReseller = (float) ($profile->fee_reseller ?? 0);
        }

        $costToReseller = max(0.0, $sellPrice - $feeReseller);
        $tz = config('app.timezone', 'Asia/Jakarta');
        $orderDate = !empty($validated['order_date'])
            ? \Carbon\Carbon::parse($validated['order_date'], $tz)
            : \Carbon\Carbon::now($tz);
        $dueDate = !empty($validated['due_date'])
            ? \Carbon\Carbon::parse($validated['due_date'], $tz)
            : $orderDate->copy()->addDay();
        $kasbonNotes = !empty($validated['kasbon_notes']) ? trim((string) $validated['kasbon_notes']) : null;

        if ($paymentMode === 'kasbon') {
            $kasbonNominal = $targetResellerId ? $costToReseller : $sellPrice;
            if ($kasbonNominal <= 0) {
                return redirect()->back()->withErrors([
                    'voucher_profile_id' => 'Nominal kasbon tidak boleh Rp 0. Gunakan metode Gratis Kantor untuk Rp 0.'
                ]);
            }
        }
        $buyerPhone = array_key_exists('buyer_phone', $validated) && $validated['buyer_phone'] !== null
            ? trim((string) $validated['buyer_phone'])
            : $voucher->buyer_phone;
        if ($buyerPhone) {
            $buyerPhone = preg_replace('/[^0-9]/', '', $buyerPhone);
            if (str_starts_with($buyerPhone, '0')) {
                $buyerPhone = '62' . substr($buyerPhone, 1);
            } elseif (str_starts_with($buyerPhone, '8')) {
                $buyerPhone = '62' . $buyerPhone;
            }
        } else {
            $buyerPhone = null;
        }

        $buyerName = array_key_exists('buyer_name', $validated)
            ? (trim((string) $validated['buyer_name']) !== '' ? trim((string) $validated['buyer_name']) : null)
            : $voucher->buyer_name;

        $origCode = trim((string) $voucher->code);
        $origUsername = trim((string) ($voucher->username ?: $origCode));
        $newPassword = !empty($validated['password'])
            ? trim((string) $validated['password'])
            : (string) ($voucher->password ?: $origUsername);
        $archiveKey = Str::limit($origCode, 200, '') . '#R' . $voucher->id;

        $newVoucher = null;

        try {
            DB::transaction(function () use (
                $voucher,
                $profile,
                $targetResellerId,
                $paymentMode,
                $sellPrice,
                $feeReseller,
                $costToReseller,
                $orderDate,
                $dueDate,
                $kasbonNotes,
                $activeCompanyId,
                $origCode,
                $origUsername,
                $newPassword,
                $buyerName,
                $buyerPhone,
                $archiveKey,
                $user,
                $forceSystemKasbon,
                &$newVoucher
            ) {
                $lockedOld = Voucher::lockForUpdate()->findOrFail($voucher->id);
                if ($lockedOld->is_renewal_archive || $lockedOld->status !== 'expired') {
                    throw new \Exception('Voucher ini sudah diperpanjang atau tidak lagi berstatus expired.');
                }

                $targetReseller = null;
                if ($targetResellerId) {
                    $targetReseller = Reseller::withoutGlobalScopes()->lockForUpdate()->find($targetResellerId);
                }

                if ($paymentMode === 'balance' && $targetResellerId && $costToReseller > 0) {
                    $reseller = $targetReseller;
                    if (!$reseller) {
                        throw new \Exception('Data akun reseller tidak ditemukan.');
                    }
                    if (!$reseller->is_active || $reseller->status === 'pending') {
                        throw new \Exception('Akun kemitraan reseller sedang nonaktif.');
                    }
                    if ((float) $reseller->balance < $costToReseller) {
                        throw new \Exception('Saldo reseller tidak mencukupi (Butuh Rp ' . number_format($costToReseller, 0, ',', '.') . ', Saldo: Rp ' . number_format($reseller->balance, 0, ',', '.') . ').');
                    }

                    $reseller->balance -= $costToReseller;
                    $reseller->save();

                    \App\Models\ResellerTransaction::create([
                        'reseller_id' => $reseller->id,
                        'type' => 'debit',
                        'amount' => $costToReseller,
                        'description' => "Perpanjang Voucher {$origCode} ({$profile->name})",
                        'reference_id' => 'VOUCHER-RENEW-' . $lockedOld->id,
                    ]);
                }

                // Arsipkan baris lama agar constraint unique code tetap terpenuhi & laporan lama tidak berubah
                Voucher::withoutEvents(function () use ($lockedOld, $archiveKey) {
                    $lockedOld->code = $archiveKey;
                    $lockedOld->username = $archiveKey;
                    $lockedOld->is_active = false;
                    $lockedOld->is_renewal_archive = true;
                    $lockedOld->save();
                });

                // Buat baris voucher aktif baru dengan kode & username asli
                $resolvedPaymentMethod = match ($paymentMode) {
                    'free' => 'free',
                    'kasbon' => 'kasbon',
                    'cash' => 'cash',
                    default => $targetResellerId ? 'balance' : 'system',
                };

                Voucher::withoutEvents(function () use (
                    $lockedOld,
                    $profile,
                    $targetResellerId,
                    $paymentMode,
                    $resolvedPaymentMethod,
                    $sellPrice,
                    $feeReseller,
                    $dueDate,
                    $kasbonNotes,
                    $activeCompanyId,
                    $origCode,
                    $origUsername,
                    $newPassword,
                    $buyerName,
                    $buyerPhone,
                    $user,
                    &$newVoucher
                ) {
                    $newVoucher = Voucher::create([
                        'company_id' => $activeCompanyId,
                        'voucher_profile_id' => $profile->id,
                        'sell_price' => $sellPrice,
                        'fee_reseller' => $feeReseller,
                        'reseller_id' => $targetResellerId ?: null,
                        'created_by' => $user?->id,
                        'renewed_from_id' => $lockedOld->id,
                        'customer_id' => $lockedOld->customer_id,
                        'code' => $origCode,
                        'username' => $origUsername,
                        'password' => $newPassword,
                        'buyer_name' => $buyerName,
                        'buyer_phone' => $buyerPhone,
                        'status' => 'available',
                        'is_active' => true,
                        'is_renewal_archive' => false,
                        'is_free' => $paymentMode === 'free' || $sellPrice <= 0,
                        'payment_method' => $resolvedPaymentMethod,
                        'kasbon_due_date' => $paymentMode === 'kasbon' ? $dueDate->toDateString() : null,
                        'kasbon_paid_at' => null,
                        'kasbon_notes' => $paymentMode === 'kasbon' ? $kasbonNotes : null,
                    ]);
                });

                // Terbitkan Invoice Tagihan Kasbon resmi agar muncul di Penagihan Kasbon & Validasi Pelunasan (baik Reseller maupun System Wajib Kasbon)
                $invoiceKasbonAmount = $targetReseller ? $costToReseller : $sellPrice;
                if ($paymentMode === 'kasbon' && $invoiceKasbonAmount > 0 && ($targetReseller || $forceSystemKasbon)) {
                    $creatorLabel = $user?->name ? trim((string) $user->name) : null;
                    $invNotes = $targetReseller
                        ? "Kasbon Perpanjang Voucher {$origCode} ({$profile->name})" . ($kasbonNotes ? " - {$kasbonNotes}" : '')
                        : "Kasbon Perpanjang Voucher System {$origCode} ({$profile->name})"
                            . ($buyerName ? " • Pembeli: {$buyerName}" : '')
                            . ($buyerPhone ? " ({$buyerPhone})" : '')
                            . ($creatorLabel ? " • Pembuat: {$creatorLabel}" : '')
                            . ($kasbonNotes ? " - {$kasbonNotes}" : '');

                    $kasbonInvoice = \App\Models\Invoice::create([
                        'company_id' => $targetReseller ? ($targetReseller->company_id ?: $activeCompanyId) : $activeCompanyId,
                        'customer_id' => $targetReseller ? $targetReseller->customer_id : null,
                        'reseller_id' => $targetReseller?->id,
                        'amount' => $invoiceKasbonAmount,
                        'status' => 'unpaid',
                        'issued_date' => $orderDate->toDateString(),
                        'due_date' => $dueDate->toDateString(),
                        'period_month' => (int) $orderDate->format('n'),
                        'period_year' => (int) $orderDate->format('Y'),
                        'is_reseller_balance' => true,
                        'notes' => $invNotes,
                    ]);
                    Voucher::withoutEvents(function () use ($newVoucher, $kasbonInvoice) {
                        $newVoucher->kasbon_invoice_id = $kasbonInvoice->id;
                        $newVoucher->save();
                    });
                }
            });
        } catch (\Throwable $e) {
            return redirect()->back()->withErrors(['voucher_profile_id' => $e->getMessage()]);
        }

        // Putuskan sisa sesi nyangkut, arsipkan radacct lama agar timer reset dari 0, lalu sinkronkan voucher baru ke RADIUS
        try {
            $radius = app(RadiusService::class);
            $targets = array_values(array_unique(array_filter([$origUsername, $origCode])));
            $radius->forceDisconnectUsernames($voucher->customer, $targets, true, false, 'Admin-Reset');

            try {
                \App\Models\Radius\RadAcct::whereIn('username', $targets)->update(['username' => $archiveKey]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[VOUCHER RENEW] RadAcct archive warning: ' . $e->getMessage());
            }

            if ($newVoucher) {
                $radius->ensureVoucherProfileGroupSynced($profile);
                $radius->syncVouchers(collect([$newVoucher]));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[VOUCHER RENEW] Radius sync warning: ' . $e->getMessage());
        }

        $payInfo = match ($paymentMode) {
            'free' => 'Gratis Kantor',
            'cash' => 'Tunai Kantor Rp ' . number_format($sellPrice, 0, ',', '.'),
            'kasbon' => 'Kasbon / Belum Bayar Rp ' . number_format($targetResellerId ? $costToReseller : $sellPrice, 0, ',', '.') . ' (Jatuh Tempo: ' . $dueDate->format('d/m/Y') . ')',
            default => 'Potong Saldo Rp ' . number_format($costToReseller, 0, ',', '.'),
        };

        try {
            \App\Models\AuditLog::createLog(
                'Perpanjang Voucher',
                $newVoucher,
                ['old_voucher_id' => $voucher->id, 'archive_key' => $archiveKey],
                ['new_voucher_id' => $newVoucher?->id, 'profile' => $profile->name, 'payment_mode' => $paymentMode, 'sell_price' => $sellPrice, 'cost' => $costToReseller, 'due_date' => $paymentMode === 'kasbon' ? $dueDate->toDateString() : null],
                "Perpanjang Voucher {$origCode} dengan paket {$profile->name} ({$payInfo})"
            );
        } catch (\Throwable $e) {}

        return redirect()->back()->with('success', "Voucher {$origCode} berhasil diperpanjang ke paket {$profile->name} ({$payInfo}). Kode & password tetap sama dan siap langsung dipakai login ulang!");
    }

    /**
     * Lunasi 1 voucher yang sebelumnya diperpanjang/dibuat secara Kasbon (Belum Bayar).
     */
    public function settleKasbon(Request $request, Voucher $voucher)
    {
        $user = auth()->user();
        $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']));
        $isResellerPortal = $this->isResellerPortalActor($user, $isAdminLike);
        if (!$user || $isResellerPortal || (!$isAdminLike && !$user->can('vouchers_create') && !$user->can('menu_vouchers'))) {
            abort(403, 'Hanya Admin/Staf berwenang yang dapat melunasi kasbon voucher.');
        }

        $validated = $request->validate([
            'payment_channel' => 'required|in:cash,transfer',
            'notes' => 'nullable|string|max:255',
        ]);

        try {
            $result = $this->settleKasbonVoucherIds(
                [$voucher->id],
                $validated['payment_channel'],
                $validated['notes'] ?? null,
                $user,
                true
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $methodLabel = $validated['payment_channel'] === 'transfer' ? 'Transfer Bank' : 'Tunai (Cash)';
        $nominalLabel = 'Rp ' . number_format($result['total_nominal'], 0, ',', '.');
        return redirect()->back()->with('success', "Kasbon voucher {$voucher->code} ({$nominalLabel}) berhasil dilunasi via {$methodLabel}.");
    }

    /**
     * Lunasi banyak voucher Kasbon sekaligus (mendukung pelunasan penuh maupun parsial per invoice).
     */
    public function bulkSettleKasbon(Request $request)
    {
        $user = auth()->user();
        $isAdminLike = $user && ($user->isAdmin() || in_array(strtolower($user->role ?? ''), ['admin', 'super admin', 'superadmin', 'demo']));
        $isResellerPortal = $this->isResellerPortalActor($user, $isAdminLike);
        if (!$user || $isResellerPortal || (!$isAdminLike && !$user->can('vouchers_create') && !$user->can('menu_vouchers'))) {
            abort(403, 'Hanya Admin/Staf berwenang yang dapat melunasi kasbon voucher.');
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer|exists:vouchers,id',
            'payment_channel' => 'required|in:cash,transfer',
            'notes' => 'nullable|string|max:255',
        ]);

        try {
            $result = $this->settleKasbonVoucherIds(
                array_values(array_unique(array_map('intval', $validated['ids']))),
                $validated['payment_channel'],
                $validated['notes'] ?? null,
                $user,
                false
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $methodLabel = $validated['payment_channel'] === 'transfer' ? 'Transfer Bank' : 'Tunai (Cash)';
        $nominalLabel = 'Rp ' . number_format($result['total_nominal'], 0, ',', '.');
        $parts = [];
        if ($result['skipped'] > 0) {
            $parts[] = "{$result['skipped']} non-kasbon/sudah lunas dilewati";
        }
        if ($result['mandatory_skipped'] > 0) {
            $parts[] = "{$result['mandatory_skipped']} paket Wajib Kasbon harus dilunasi lewat Penagihan Kasbon & Validasi";
        }
        $skippedInfo = !empty($parts) ? ' (' . implode(', ', $parts) . ')' : '';
        return redirect()->back()->with(
            'success',
            "{$result['count']} voucher kasbon ({$nominalLabel}) berhasil dilunasi via {$methodLabel}{$skippedInfo}."
        );
    }

    /**
     * Core helper transaksional pelunasan kasbon (single & bulk) dengan sinkronisasi invoice reseller (full & partial).
     */
    private function settleKasbonVoucherIds(array $voucherIds, string $paymentChannel, ?string $notes, $user, bool $strictSingle): array
    {
        $channel = $paymentChannel === 'transfer' ? 'transfer' : 'cash';
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
        $isSuperAdmin = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $sessionCompanyId = session('active_company_id');
        $scopedCompanyId = null;
        if (!$isSuperAdmin) {
            $scopedCompanyId = (int) ($user->company_id ?: 1);
        } elseif ($sessionCompanyId && $sessionCompanyId !== 'all') {
            $scopedCompanyId = (int) $sessionCompanyId;
        }

        $voucherNominal = static function (Voucher $v): float {
            $sell = (float) ($v->sell_price !== null && (float) $v->sell_price > 0 ? $v->sell_price : ($v->profile?->price ?? 0));
            $fee = (float) ($v->fee_reseller !== null ? $v->fee_reseller : ($v->profile?->fee_reseller ?? 0));
            return $v->reseller_id ? max(0.0, $sell - $fee) : max(0.0, $sell);
        };

        return \Illuminate\Support\Facades\DB::transaction(function () use ($voucherIds, $channel, $cleanNotes, $user, $strictSingle, $scopedCompanyId, $voucherNominal) {
            $lockedAll = Voucher::withoutGlobalScopes()
                ->with('profile')
                ->whereIn('id', $voucherIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lockedAll->isEmpty()) {
                throw new \Exception('Data voucher tidak ditemukan.');
            }

            foreach ($lockedAll as $item) {
                if ($scopedCompanyId !== null && (int) $item->company_id !== $scopedCompanyId) {
                    abort(403, 'Anda tidak memiliki hak akses untuk melunasi kasbon voucher milik perusahaan lain.');
                }
            }

            $allUnpaidKasbons = $lockedAll->filter(fn (Voucher $v) => $v->payment_method === 'kasbon' && $v->kasbon_paid_at === null)->values();
            if ($allUnpaidKasbons->isEmpty()) {
                if ($strictSingle) {
                    $first = $lockedAll->first();
                    throw new \Exception("Voucher {$first->code} sudah lunas atau bukan transaksi kasbon.");
                }
                throw new \Exception('Tidak ada voucher kasbon yang belum lunas di antara pilihan Anda.');
            }

            $mandatoryBillingKasbons = $allUnpaidKasbons
                ->filter(fn (Voucher $v) => (bool) ($v->profile?->require_kasbon ?? false))
                ->values();
            $unpaidKasbons = $allUnpaidKasbons
                ->reject(fn (Voucher $v) => (bool) ($v->profile?->require_kasbon ?? false))
                ->values();

            if ($unpaidKasbons->isEmpty()) {
                $firstMand = $mandatoryBillingKasbons->first();
                $profileName = $firstMand?->profile?->name ?: 'Wajib Kasbon';
                throw new \Exception(
                    "Voucher {$firstMand->code} (paket {$profileName}) bertanda Wajib Kasbon. "
                    . 'Pelunasan tidak boleh langsung dari Data Voucher — silakan catat pembayaran melalui menu Penagihan Kasbon dan lakukan Validasi di Pelunasan Reseller.'
                );
            }

            $now = now();
            $totalNominal = 0.0;
            $settledCodes = [];

            // 1. Sinkronisasi Invoice Kasbon Reseller (mendukung penuh maupun parsial untuk batch multi-voucher)
            $groupedByInvoice = $unpaidKasbons
                ->filter(fn (Voucher $v) => !empty($v->kasbon_invoice_id))
                ->groupBy('kasbon_invoice_id');

            foreach ($groupedByInvoice as $invoiceId => $groupVouchers) {
                $invoice = \App\Models\Invoice::withoutGlobalScopes()->lockForUpdate()->find((int) $invoiceId);
                if (!$invoice || in_array($invoice->status, ['paid', 'cancelled'], true)) {
                    continue;
                }

                $groupIds = $groupVouchers->pluck('id')->all();
                $stillUnpaidOthers = Voucher::withoutGlobalScopes()
                    ->where('kasbon_invoice_id', $invoice->id)
                    ->where('payment_method', 'kasbon')
                    ->whereNull('kasbon_paid_at')
                    ->whereNotIn('id', $groupIds)
                    ->count();

                $verifiedPaid = (float) $invoice->payments()->where('status', 'verified')->sum('amount');
                $remaining = max(0.0, (float) $invoice->amount - $verifiedPaid);
                $groupNominal = (float) $groupVouchers->sum(fn (Voucher $v) => $voucherNominal($v));

                $payAmount = $stillUnpaidOthers === 0
                    ? $remaining
                    : min($remaining, $groupNominal);

                if ($payAmount > 0.009) {
                    $codesLabel = $groupVouchers->count() === 1
                        ? 'Voucher ' . $groupVouchers->first()->code
                        : $groupVouchers->count() . ' Voucher (' . $groupVouchers->first()->code . ', ...)';
                    $invoice->payments()->create([
                        'company_id' => $invoice->company_id ?: ($groupVouchers->first()->company_id ?: 1),
                        'customer_id' => $invoice->customer_id,
                        'payment_date' => $now,
                        'amount' => round($payAmount, 2),
                        'payment_method' => $channel,
                        'notes' => 'Pelunasan Kasbon ' . $codesLabel . ($cleanNotes ? ' - ' . $cleanNotes : ''),
                        'status' => 'verified',
                        'collected_by' => $user->id,
                    ]);
                }

                $newRemaining = max(0.0, $remaining - $payAmount);
                if ($stillUnpaidOthers === 0 || $newRemaining <= 0.009) {
                    $invoice->status = 'paid';
                } elseif ($payAmount > 0.009 || $verifiedPaid > 0.009) {
                    $invoice->status = 'partial';
                }
                $invoice->save();
            }

            // 2. Tandai seluruh voucher kasbon terpilih sebagai LUNAS
            foreach ($unpaidKasbons as $locked) {
                $totalNominal += $voucherNominal($locked);
                $settledCodes[] = $locked->code;

                Voucher::withoutEvents(function () use ($locked, $channel, $now, $cleanNotes) {
                    $locked->kasbon_paid_at = $now;
                    $locked->payment_method = $channel;
                    if ($cleanNotes !== null) {
                        $locked->kasbon_notes = trim(($locked->kasbon_notes ? $locked->kasbon_notes . ' | ' : '') . 'Lunas: ' . $cleanNotes);
                    }
                    $locked->save();
                });
            }

            try {
                $firstVoucher = $unpaidKasbons->first();
                $channelName = $channel === 'transfer' ? 'Transfer Bank' : 'Tunai / Cash';
                $desc = $unpaidKasbons->count() === 1
                    ? "Pelunasan Kasbon Voucher {$firstVoucher->code} via {$channelName}"
                    : "Pelunasan Kasbon Massal {$unpaidKasbons->count()} Voucher (Rp " . number_format($totalNominal, 0, ',', '.') . ") via {$channelName}";
                \App\Models\AuditLog::createLog(
                    $unpaidKasbons->count() === 1 ? 'Pelunasan Kasbon Voucher' : 'Pelunasan Kasbon Voucher Massal',
                    $firstVoucher,
                    ['payment_method' => 'kasbon', 'count' => $unpaidKasbons->count()],
                    ['payment_method' => $channel, 'paid_at' => $now->toIso8601String(), 'total_nominal' => $totalNominal, 'codes' => array_slice($settledCodes, 0, 20)],
                    $desc
                );
            } catch (\Throwable $e) {}

            return [
                'count' => $unpaidKasbons->count(),
                'skipped' => max(0, $lockedAll->count() - $allUnpaidKasbons->count()),
                'mandatory_skipped' => $mandatoryBillingKasbons->count(),
                'total_nominal' => $totalNominal,
                'codes' => $settledCodes,
            ];
        });
    }

    /**
     * Reset binding MAC address pengguna voucher gratis di VizBillRadius.
     */
    public function resetFreeMac(Voucher $voucher)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_vouchers_free') && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk me-reset MAC voucher gratis.');
        }

        try {
            $usernames = array_filter([$voucher->username, $voucher->code]);
            \App\Models\Radius\RadCheck::whereIn('username', $usernames)
                ->where('attribute', 'Calling-Station-Id')
                ->delete();

            // Putuskan sesi online jika ada agar bisa login dari perangkat lain
            if ($voucher->username) {
                app(RadiusService::class)->disconnect($voucher->username);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Reset MAC error: " . $e->getMessage());
        }

        return redirect()->back()->with('success', "Binding MAC / Perangkat untuk voucher gratis {$voucher->code} berhasil di-reset. Voucher kini dapat digunakan di perangkat lain.");
    }

    /**
     * Update detail voucher gratis (password, profile, penerima/buyer_name, buyer_phone).
     */
    public function updateFree(Request $request, Voucher $voucher)
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_vouchers_free') && !$user->can('menu_vouchers')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah voucher gratis.');
        }

        $validated = $request->validate([
            'username' => 'required|string|min:3|max:50',
            'password' => 'required|string|min:3|max:50',
            'buyer_name' => 'nullable|string|max:100',
            'buyer_phone' => 'nullable|string|max:30',
            'voucher_profile_id' => 'required|exists:voucher_profiles,id',
        ]);

        $newUsername = strtoupper(preg_replace('/\s+/', '', (string) $validated['username']));
        if (strlen($newUsername) < 3) {
            return redirect()->back()->withErrors([
                'username' => 'Username / Kode Voucher minimal 3 karakter (tanpa spasi).'
            ])->withInput();
        }

        $profile = VoucherProfile::findOrFail($validated['voucher_profile_id']);
        if ($profile->is_customer_free || $profile->duration === 'Mengikuti Pelanggan' || $profile->name === 'Hotspot Gratis Pelanggan') {
            return redirect()->back()->withErrors([
                'voucher_profile_id' => 'Profil khusus Hotspot Pelanggan ONT tidak dapat digunakan untuk voucher manual.'
            ])->withInput();
        }

        $radiusSvc = app(RadiusService::class);
        $oldUsername = (string) ($voucher->username ?: $voucher->code ?: '');
        if ($collisionMsg = $radiusSvc->findUsernameCollisionDetail($newUsername, $voucher->id, null, $oldUsername)) {
            return redirect()->back()->withErrors([
                'username' => $collisionMsg,
            ])->withInput();
        }

        $voucher->update([
            'code' => $newUsername,
            'username' => $newUsername,
            'password' => trim($validated['password']),
            'buyer_name' => !empty($validated['buyer_name']) ? trim($validated['buyer_name']) : null,
            'buyer_phone' => !empty($validated['buyer_phone']) ? trim($validated['buyer_phone']) : null,
            'voucher_profile_id' => $profile->id,
        ]);

        try {
            $voucher->load('profile');
            $radiusSvc->ensureVoucherProfileGroupSynced($profile);
            $radiusSvc->syncVouchers(collect([$voucher]));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Radius sync voucher update error: " . $e->getMessage());
        }

        return redirect()->back()->with('success', "Data voucher gratis {$voucher->code} ({$profile->name}) berhasil diperbarui.");
    }
}
