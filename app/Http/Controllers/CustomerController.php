<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Odp;
use App\Models\Ont;
use App\Models\Survey;
use App\Models\TechnicianSchedule;
use App\Models\User;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\RadiusService;
use App\Services\CustomerBillingPrice;
use App\Services\DataScopeService;
use App\Services\ProrataCalculator;
use App\Services\ImageCompressionService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function connectionAccess(Request $request, Customer $customer, \App\Services\CustomerAccessService $access): RedirectResponse
    {
        $user = $request->user();
        $isAdmin = $user && (in_array($user->role, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || $user->hasAnyRole(['admin', 'super admin']));
        abort_unless($user && ($isAdmin || $user->can('customers_active_suspend')), 403);
        abort_unless($isAdmin || DataScopeService::applyCustomerScope(Customer::query(), $user)->whereKey($customer->id)->exists(), 403);
        $validated = $request->validate(['disabled' => ['required', 'boolean']]);
        $disabled = (bool) $validated['disabled'];
        if (!$disabled && in_array($customer->status, ['terminated', 'canceled'], true)) {
            return back()->with('error', 'Pelanggan yang sudah berhenti atau dibatalkan harus diaktivasi ulang terlebih dahulu.');
        }
        $old = (bool) $customer->connection_disabled;
        try {
            $result = $access->setDisabled($customer, $disabled);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            return back()->with('error', 'Perubahan koneksi pelanggan sedang diproses. Coba kembali sesaat lagi.');
        }
        \App\Models\AuditLog::createLog($disabled ? 'Disable Koneksi' : 'Enable Koneksi', $customer,
            ['connection_disabled' => $old], ['connection_disabled' => $disabled, 'pending' => !$result['complete']],
            $disabled ? 'Menonaktifkan akses koneksi pelanggan' : 'Mengaktifkan kembali akses koneksi pelanggan');
        $action = $disabled ? 'Disable' : 'Enable';
        if (!$result['complete']) {
            return back()->with('error', "$action tersimpan, tetapi penerapan belum lengkap: ".implode(' ', $result['warnings']).' Gunakan Sinkronkan Ulang.');
        }
        return back()->with('success', "$action koneksi {$customer->name} berhasil diterapkan.");
    }

    /**
     * Daftar semua pelanggan (dengan filter & pencarian)
     */
    public function index(Request $request): Response
    {
        $isolirOnly = $request->routeIs('customers.isolir');
        if ($isolirOnly) {
            // Keep this dedicated list restricted to isolated customers (exclude Cuti / Stop Sementara).
            $request->merge(['status' => 'terisolir']);
        }
        $baseQuery = Customer::query()
            ->excludeTerminatedAndPencabutan()
            ->notPureReseller();

        // Terapkan pembatasan data pelanggan jika mode penyamaran data aktif untuk akun ini
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($baseQuery, 'customers.id', null, 'customers');

        $baseQuery->when($isolirOnly, fn ($q) => $q->where('status', 'suspended')->whereNull('suspend_end'))
            ->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->hasRole('super admin') && !auth()->user()->hasRole('superadmin') && !auth()->user()->can('customers_all_view_all'), function($q) {
                if (auth()->user()->can('customers_all_view_area')) {
                    $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                    $q->where(function($sub) use ($accessibleAreas) {
                        $sub->whereIn('area_id', $accessibleAreas)
                            ->orWhere('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', function($sq) {
                                $sq->where('technician_id', auth()->id());
                            })
                            ->orWhereHas('surveys', function($sq) {
                                $sq->where('surveyor_id', auth()->id());
                            });
                    });
                } else {
                    $q->where(function($sub) {
                        $sub->where('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', function($sq) {
                                $sq->where('technician_id', auth()->id());
                            })
                            ->orWhereHas('surveys', function($sq) {
                                $sq->where('surveyor_id', auth()->id());
                            });
                    });
                }
            });

        // Query konteks filter untuk statistik dan data (area, paket, layanan, ODP)
        $filterQuery = (clone $baseQuery)
            ->when($request->area || $request->area_id, fn($q) => $this->applyAreaFilter($q, $request->area_id ?: $request->area))
            ->when($request->package_id, fn ($q, $pkg) => $q->where('package_id', $pkg))
            ->when($request->service_status, function ($q, $ss) {
                if ($ss === 'berbayar') {
                    $q->where(fn ($sub) => $sub->where('service_status', 'berbayar')->orWhereNull('service_status')->orWhere('service_status', ''));
                } else {
                    $q->where('service_status', $ss);
                }
            })
            ->when($request->odp_id, fn ($q, $odp) => $q->where(fn ($sub) =>
                $sub->whereHas('ont', fn ($oq) => $oq->where('odp_id', $odp))
                    ->orWhereHas('surveys', fn ($sq) => $sq->where('odp_id', $odp))
            ));

        // 1. Hitung Statistik secara Kontekstual mengikuti filter aktif (1x agregasi SQL tunggal)
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();

        $agg = (clone $filterQuery)->selectRaw("
            COUNT(*) as total_all,
            COALESCE(SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END), 0) as last_month_total,
            COALESCE(SUM(CASE WHEN status = 'active' AND (connection_disabled = 0 OR connection_disabled IS NULL) THEN 1 ELSE 0 END), 0) as active_all,
            COALESCE(SUM(CASE WHEN status = 'active' AND (connection_disabled = 0 OR connection_disabled IS NULL) AND created_at < ? THEN 1 ELSE 0 END), 0) as last_month_active,
            COALESCE(SUM(CASE WHEN status IN ('booking', 'survey', 'installing') THEN 1 ELSE 0 END), 0) as pending_all,
            COALESCE(SUM(CASE WHEN status IN ('booking', 'survey', 'installing') AND created_at < ? THEN 1 ELSE 0 END), 0) as last_month_pending,
            COALESCE(SUM(CASE WHEN status = 'suspended' OR connection_disabled = 1 THEN 1 ELSE 0 END), 0) as inactive_all,
            COALESCE(SUM(CASE WHEN (status = 'suspended' OR connection_disabled = 1) AND created_at < ? THEN 1 ELSE 0 END), 0) as last_month_inactive
        ", [$startOfMonth, $startOfMonth, $startOfMonth, $startOfMonth])->first();

        $totalCustomers = (int) ($agg->total_all ?? 0);
        $lastMonthTotal = (int) ($agg->last_month_total ?? 0);
        $totalGrowth = $lastMonthTotal > 0 ? round((($totalCustomers - $lastMonthTotal) / $lastMonthTotal) * 100, 1) : ($totalCustomers > 0 ? 100 : 0);

        $activeCustomers = (int) ($agg->active_all ?? 0);
        $lastMonthActive = (int) ($agg->last_month_active ?? 0);
        $activeGrowth = $lastMonthActive > 0 ? round((($activeCustomers - $lastMonthActive) / $lastMonthActive) * 100, 1) : ($activeCustomers > 0 ? 100 : 0);
        $activePercentage = $totalCustomers > 0 ? round(($activeCustomers / $totalCustomers) * 100, 1) : 0;

        $pendingCustomers = (int) ($agg->pending_all ?? 0);
        $lastMonthPending = (int) ($agg->last_month_pending ?? 0);
        $pendingGrowth = $lastMonthPending > 0 ? round((($pendingCustomers - $lastMonthPending) / $lastMonthPending) * 100, 1) : ($pendingCustomers > 0 ? 100 : 0);
        $pendingPercentage = $totalCustomers > 0 ? round(($pendingCustomers / $totalCustomers) * 100, 1) : 0;

        $inactiveCustomers = (int) ($agg->inactive_all ?? 0);
        $lastMonthInactive = (int) ($agg->last_month_inactive ?? 0);
        $inactiveGrowth = $lastMonthInactive > 0 ? round((($inactiveCustomers - $lastMonthInactive) / $lastMonthInactive) * 100, 1) : ($inactiveCustomers > 0 ? 100 : 0);
        $inactivePercentage = $totalCustomers > 0 ? round(($inactiveCustomers / $totalCustomers) * 100, 1) : 0;

        // 2. Fetch Data Pelanggan
        $customers = (clone $filterQuery)
            ->with([
                'package', 
                'ont.odp', 
                'surveys.odp', 
                'surveys.surveyor:id,name', 
                'technicianSchedules.technician:id,name', 
                'areaModel', 
                'user', 
                'sales:id,name'
            ])
            ->search($request->search)
            ->when($request->status, function ($q, $status) use ($request) {
                if ($status === 'pending') {
                    $q->whereIn('status', ['booking', 'survey', 'installing']);
                } elseif ($status === 'disabled') {
                    $q->where('connection_disabled', true);
                } elseif ($status === 'inactive') {
                    $q->where(fn ($sub) => $sub->where('status', 'suspended')->orWhere('connection_disabled', true));
                } elseif ($status === 'terisolir') {
                    $q->where('status', 'suspended')->whereNull('suspend_end');
                } elseif ($status === 'stop_sementara') {
                    $q->where('status', 'suspended')->whereNotNull('suspend_end');
                } elseif ($status === 'active') {
                    $q->where('status', 'active')->where(fn ($sub) => $sub->where('connection_disabled', false)->orWhereNull('connection_disabled'));
                    if (!$request->filled('service_status')) {
                        $q->where(fn ($sub) => $sub->whereNull('service_status')->orWhere('service_status', 'berbayar')->orWhere('service_status', ''));
                    }
                } else {
                    $q->where('status', $status);
                }
            })
            ->when($request->sort_by, function ($q, $sort) {
                return match($sort) {
                    'terlama' => $q->orderByRaw('COALESCE(registration_date, created_at) ASC, id ASC'),
                    'nama_asc' => $q->orderBy('name', 'asc'),
                    'nama_desc' => $q->orderBy('name', 'desc'),
                    'kode_asc' => $q->orderBy('customer_code', 'asc'),
                    'kode_desc' => $q->orderBy('customer_code', 'desc'),
                    default => $q->orderByRaw('COALESCE(registration_date, created_at) DESC, id DESC'),
                };
            }, fn ($q) => $q->orderByRaw('COALESCE(registration_date, created_at) DESC, id DESC'))
            ->paginate($request->per_page ?? 10)
            ->withQueryString();

        $canViewNominal = $this->canViewCustomerNominal($request->user());
        if (!$canViewNominal) {
            $customers->getCollection()->each(fn ($c) => $this->stripCustomerNominalAttributes($c));
        }

        $isolirSummary = null;
        if ($isolirOnly) {
            $activeBase = Customer::query()
                ->excludeTerminatedAndPencabutan()
                ->where('status', 'active')
                ->where(fn ($sub) => $sub->where('connection_disabled', false)->orWhereNull('connection_disabled'))
                ->notPureReseller();
            \App\Services\DataPrivacyMaskingService::applyCustomerFilter($activeBase, 'customers.id', null, 'customers');
            $totalActiveAll = $activeBase->count();

            $cutiBase = Customer::query()
                ->excludeTerminatedAndPencabutan()
                ->where('status', 'suspended')
                ->whereNotNull('suspend_end')
                ->notPureReseller();
            \App\Services\DataPrivacyMaskingService::applyCustomerFilter($cutiBase, 'customers.id', null, 'customers');
            $totalCutiAll = $cutiBase->count();

            $totalSuspendedAll = (clone $baseQuery)->count();
            $tunggakanIsolir = $canViewNominal ? 0.0 : null;
            $totalTagihanBerjalan = $canViewNominal ? 0.0 : null;
            if ($canViewNominal) {
                $suspendedIds = (clone $baseQuery)->pluck('id');
                if ($suspendedIds->isNotEmpty()) {
                    $isolationSchedule = app(\App\Services\BillingIsolationSchedule::class);
                    $isolationSettings = $isolationSchedule->settings();
                    $now = now();

                    $unpaidInvoices = \App\Models\Invoice::whereIn('customer_id', $suspendedIds)
                        ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->where('is_reseller_balance', false)
                        ->with(['payments' => fn ($pq) => $pq->where('status', 'verified')->select('id', 'invoice_id', 'amount', 'status')])
                        ->get(['id', 'customer_id', 'amount', 'status', 'issued_date', 'due_date', 'isolation_at']);

                    foreach ($unpaidInvoices as $inv) {
                        $remaining = (float) $inv->remaining;
                        if ($remaining <= 0) {
                            continue;
                        }

                        $totalTagihanBerjalan += $remaining;

                        $isOverdue = $inv->status === 'overdue'
                            || ($inv->due_date && \Carbon\Carbon::parse($inv->due_date)->endOfDay()->lt($now))
                            || ($inv->issued_date && $isolationSchedule->deadline($inv, $isolationSettings)->lte($now));

                        if ($isOverdue) {
                            $tunggakanIsolir += $remaining;
                        }
                    }
                }
            }

            $isolirSummary = [
                'total_isolir' => $totalSuspendedAll,
                'total_cuti' => $totalCutiAll,
                'total_active' => $totalActiveAll,
                'total_tunggakan' => $tunggakanIsolir,
                'total_tagihan_berjalan' => $totalTagihanBerjalan,
            ];
        }

        $companyKey = session('active_company_id') ?: ($request->user()?->company_id ?: 'default');
        return Inertia::render('Customers/Index', [
            'canViewNominal' => $canViewNominal,
            'isolirOnly' => $isolirOnly,
            'isolirSummary' => $isolirSummary,
            'customers' => $customers,
            'packages' => function () use ($companyKey, $canViewNominal) {
                $pkgs = \Illuminate\Support\Facades\Cache::remember("cust_idx_pkgs_v1_c{$companyKey}", 300, fn () => InternetPackage::active()->get(['id', 'name', 'price', 'speed_mbps'])->toArray());
                if (!$canViewNominal) {
                    return array_map(function ($p) {
                        unset($p['price']);
                        return $p;
                    }, $pkgs);
                }
                return $pkgs;
            },
            'areas' => fn () => DataScopeService::getScopedAreas($request->user(), 'customers_all'),
            'odps' => function () use ($request, $companyKey) {
                $u = $request->user();
                $uScope = ($u && !$u->isAdmin() && !$u->can('customers_all_view_all')) ? ('u' . $u->id) : 'all';
                return \Illuminate\Support\Facades\Cache::remember("cust_idx_odps_v1_c{$companyKey}_{$uScope}", 300, function () use ($u) {
                    $odpFilterQuery = class_exists('\App\Models\Odp') ? \App\Models\Odp::orderBy('name') : null;
                    if ($odpFilterQuery) {
                        DataScopeService::applyOdpScope($odpFilterQuery, $u);
                        return $odpFilterQuery->get(['id', 'name', 'area_id'])->toArray();
                    }
                    return [];
                });
            },
            'officers' => fn () => \Illuminate\Support\Facades\Cache::remember("cust_idx_officers_v1_c{$companyKey}", 60, fn () => \App\Models\User::forCurrentCompany()->where('is_on_duty', true)->get(['id', 'name', 'phone', 'role'])->toArray()),
            'filters' => [
                'search' => $request->search ? (string) $request->search : '',
                'status' => $request->status ? (string) $request->status : '',
                'service_status' => $request->service_status ? (string) $request->service_status : '',
                'package_id' => $request->package_id ? (string) $request->package_id : '',
                'area_id' => $request->area_id ? (string) $request->area_id : ($request->area ? (string) $request->area : ''),
                'odp_id' => $request->odp_id ? (string) $request->odp_id : '',
                'sort_by' => $request->sort_by ? (string) $request->sort_by : '',
            ],
            'stats' => [
                'total' => ['value' => $totalCustomers, 'growth' => $totalGrowth],
                'active' => ['value' => $activeCustomers, 'percentage' => $activePercentage, 'growth' => $activeGrowth],
                'pending' => ['value' => $pendingCustomers, 'percentage' => $pendingPercentage, 'growth' => $pendingGrowth],
                'inactive' => ['value' => $inactiveCustomers, 'percentage' => $inactivePercentage, 'growth' => $inactiveGrowth],
            ],
            'statusOptions' => [
                'active' => 'Aktif',
                'pending' => 'Pending (Semua Tahap PSB)',
                'booking' => '• Tahap Booking',
                'survey' => '• Tahap Survey',
                'installing' => '• Tahap Pasang / Instalasi',
                'terisolir' => 'Terisolir (Tunggakan Tagihan)',
                'stop_sementara' => 'Stop Sementara (Cuti Berlangganan)',
                'suspended' => 'Semua Suspended (Isolir & Cuti)',
                'disabled' => 'Disable Koneksi',
                'inactive' => 'Nonaktif (Semua Isolir & Disable)',
            ],
            'onlineUsernames' => array_values(array_unique(
                ($this->getLiveConnectionSessions()['usernames'] ?? [])
            )),
        ]);
    }

    /**
     * Monitoring Status Koneksi Pelanggan (Online & Offline Terpadu)
     * Dual-Source: VizBillRadius RadAcct + MikroTik RouterOS API Live Sessions
     */
    public function connections(Request $request): Response
    {
        // 1. Ambil seluruh sesi online aktif (Dual Source: RADIUS RadAcct + Live MikroTik RouterOS API)
        $liveData = $this->getLiveConnectionSessions();
        $onlineLookup = $liveData['lookup']; // normalized key => newest session info array
        $onlineSessionsByKey = $liveData['sessions_by_key'] ?? []; // normalized key => list of unique active device sessions
        $onlineUsernames = $liveData['usernames']; // list of all online usernames

        // Resolve Area Filter
        $areaInput = $request->area_id ?: $request->area;
        $resolvedAreaId = null;
        if ($areaInput) {
            if (is_numeric($areaInput)) {
                $resolvedAreaId = (int) $areaInput;
            } else {
                $areaDict = DataScopeService::getAreaDictionary();
                foreach ($areaDict as $id => $name) {
                    if (mb_strtolower(trim((string)$name)) === mb_strtolower(trim((string)$areaInput))) {
                        $resolvedAreaId = (int) $id;
                        break;
                    }
                }
            }
        }

        // 2. Query Pelanggan Aktif / Suspended yang memiliki ONT (tanpa voucher) menggunakan toBase() agar ringan & nol beban hidrasi Eloquent
        $customersQuery = Customer::query()
            ->excludeTerminatedAndPencabutan()
            ->whereIn('status', ['active', 'suspended'])
            ->whereDoesntHave('package', fn ($q) => $q->where('access_mode', 'voucher'))
            ->whereHas('ont')
            ->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->hasRole('super admin') && !auth()->user()->hasRole('superadmin') && !auth()->user()->can('customers_all_view_all'), function ($q) {
                if (auth()->user()->can('customers_all_view_area')) {
                    $q->whereIn('area_id', auth()->user()->getAccessibleAreaIds());
                } else {
                    $q->where('sales_id', auth()->id());
                }
            })
            ->when($areaInput, fn($q) => $this->applyAreaFilter($q, $areaInput))
            ->when($request->package_id, fn ($q, $pkg) => $q->where('package_id', $pkg));

        $customers = $customersQuery
            ->select(['id', 'company_id', 'customer_code', 'name', 'phone', 'area_id', 'area', 'package_id', 'status', 'suspend_end', 'connection_disabled'])
            ->toBase()
            ->get();

        $customerIds = $customers->pluck('id')->all();
        $ontMap = !empty($customerIds)
            ? DB::table('onts')
                ->whereIn('customer_id', $customerIds)
                ->orderBy('id', 'asc')
                ->get(['id', 'customer_id', 'odp_id', 'pppoe_user', 'hotspot_user', 'access_mode', 'mac_address', 'serial_number'])
                ->keyBy('customer_id')
            : collect();
        $pkgMap = \Illuminate\Support\Facades\Cache::remember('conn_pkg_map_v2', 300, fn () =>
            DB::table('internet_packages')->get(['id', 'name', 'price', 'access_mode', 'shared_device'])->keyBy('id')
        );
        $areaMap = \Illuminate\Support\Facades\Cache::remember('conn_area_map_v1', 300, fn () =>
            DB::table('areas')->pluck('name', 'id')
        );
        $odpMap = \Illuminate\Support\Facades\Cache::remember('conn_odp_map_v1', 300, fn () =>
            DB::table('odps')->pluck('name', 'id')
        );

        // 3. Riwayat sesi offline hanya diambil penuh bila ada pencarian (yang bisa mencocokkan MAC riwayat);
        // tanpa pencarian, riwayat cukup diambil setelah paginasi untuk 20 baris tampil saja.
        $needsOfflineHistoryForSearch = trim((string) $request->search) !== '';
        $offlineUsernames = [];
        if ($needsOfflineHistoryForSearch) {
            foreach ($customers as $c) {
                $ont = $ontMap->get($c->id);
                $u1 = $ont->pppoe_user ?? null;
                $u2 = $ont->hotspot_user ?? null;

                $cIsOnline = false;
                foreach (array_filter([$u1, $u2, $c->customer_code]) as $un) {
                    $k = mb_strtolower(trim((string) $un));
                    $kNoRealm = $this->stripRadiusRealm($k);
                    if (isset($onlineLookup[$k]) || ($kNoRealm !== '' && $kNoRealm !== $k && isset($onlineLookup[$kNoRealm]))) {
                        $cIsOnline = true;
                        break;
                    }
                }
                if (!$cIsOnline) {
                    if ($u1) {
                        $t1 = trim((string) $u1);
                        $offlineUsernames[] = $t1;
                        $r1 = $this->stripRadiusRealm($t1);
                        if ($r1 !== '' && $r1 !== $t1) $offlineUsernames[] = $r1;
                    }
                    if ($u2) {
                        $t2 = trim((string) $u2);
                        $offlineUsernames[] = $t2;
                        $r2 = $this->stripRadiusRealm($t2);
                        if ($r2 !== '' && $r2 !== $t2) $offlineUsernames[] = $r2;
                    }
                    if ($c->customer_code) {
                        $offlineUsernames[] = trim((string) $c->customer_code);
                    }
                }
            }
        }
        $offlineUsernames = array_values(array_unique(array_filter($offlineUsernames)));

        $lastOfflineLookup = [];
        if (!empty($offlineUsernames)) {
            try {
                $offlineSessions = \App\Models\Radius\RadAcct::whereIn('username', $offlineUsernames)
                    ->whereNotNull('acctstoptime')
                    ->where('acctstoptime', '!=', '0000-00-00 00:00:00')
                    ->orderByDesc('acctstoptime')
                    ->get(['username', 'acctstoptime', 'callingstationid', 'acctterminatecause']);

                foreach ($offlineSessions as $item) {
                    $u = mb_strtolower(trim((string) $item->username));
                    $uNoRealm = $this->stripRadiusRealm($u);
                    if (!isset($lastOfflineLookup[$u])) {
                        $lastOfflineLookup[$u] = $item;
                    }
                    if ($uNoRealm !== '' && $uNoRealm !== $u && !isset($lastOfflineLookup[$uNoRealm])) {
                        $lastOfflineLookup[$uNoRealm] = $item;
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::connections] Offline radacct query error: ' . $e->getMessage());
            }
        }

        // 4. Transformasi Data Baris (Hotspot / Member multi-device diekspansi 1 baris per perangkat aktif)
        $rows = $customers->flatMap(function ($c) use ($onlineLookup, $onlineSessionsByKey, $lastOfflineLookup, $ontMap, $pkgMap, $areaMap, $odpMap) {
            $ont = $ontMap->get($c->id);
            $pkg = $c->package_id ? $pkgMap->get($c->package_id) : null;
            $mode = mb_strtolower((string) ($pkg->access_mode ?? $ont->access_mode ?? 'pppoe'));
            $isHotspot = str_contains($mode, 'hotspot');
            $maxDevices = $isHotspot ? $this->resolvePackageMaxDevices($pkg) : null;
            $primaryUsername = $isHotspot
                ? (($ont->hotspot_user ?? null) ?: ($ont->pppoe_user ?? null))
                : (($ont->pppoe_user ?? null) ?: ($ont->hotspot_user ?? null));

            $candidates = array_filter([
                $primaryUsername,
                $ont->pppoe_user ?? null,
                $ont->hotspot_user ?? null,
                $c->customer_code,
            ]);

            $matchedSessions = $this->resolveCustomerOnlineSessions(
                $isHotspot,
                $candidates,
                $ont->mac_address ?? null,
                $onlineLookup,
                $onlineSessionsByKey
            );

            $isCuti = $c->status === 'suspended' && !empty($c->suspend_end);
            $isIsolated = $c->status === 'suspended' && empty($c->suspend_end);
            $isDisabled = (bool) $c->connection_disabled;
            $isRestricted = $isIsolated || $isCuti || $isDisabled;
            $areaName = ($c->area_id ? ($areaMap[$c->area_id] ?? null) : null) ?? $c->area;
            $odpName = ($ont && $ont->odp_id) ? ($odpMap[$ont->odp_id] ?? null) : null;
            $accessModeVal = $pkg->access_mode ?? $ont->access_mode ?? 'pppoe';

            if (empty($matchedSessions)) {
                $statusConnection = $isRestricted ? 'isolir_offline' : 'offline';
                $displayUsername = $primaryUsername ?: '-';

                $lastSession = null;
                if (!empty($lastOfflineLookup)) {
                    foreach ($candidates as $cand) {
                        $candKey = mb_strtolower(trim((string) $cand));
                        $candNoRealm = $this->stripRadiusRealm($candKey);
                        if (isset($lastOfflineLookup[$candKey])) {
                            $lastSession = $lastOfflineLookup[$candKey];
                            break;
                        }
                        if ($candNoRealm !== '' && $candNoRealm !== $candKey && isset($lastOfflineLookup[$candNoRealm])) {
                            $lastSession = $lastOfflineLookup[$candNoRealm];
                            break;
                        }
                    }
                }

                return [[
                    'id' => $c->id,
                    'customer_id' => $c->id,
                    'company_id' => (int) ($c->company_id ?: 1),
                    'customer_code' => $c->customer_code,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'area' => $areaName,
                    'package' => $pkg->name ?? null,
                    'package_price' => $pkg->price ?? null,
                    'username' => $displayUsername,
                    'access_mode' => $accessModeVal,
                    'is_online' => false,
                    'is_isolated' => $isIsolated,
                    'is_cuti' => $isCuti,
                    'is_disabled' => $isDisabled,
                    'is_restricted' => $isRestricted,
                    'status_connection' => $statusConnection,
                    'ip_address' => null,
                    'mac_address' => $lastSession?->callingstationid ?: ($ont->mac_address ?? null),
                    'session_mac' => null,
                    'nas_ip' => null,
                    'radacctid' => null,
                    'acctsessionid' => null,
                    'device_index' => null,
                    'device_count' => 0,
                    'max_devices' => $maxDevices,
                    'start_time' => null,
                    'session_time' => 0,
                    'upload' => 0,
                    'download' => 0,
                    'last_logout' => $lastSession?->acctstoptime ? (string) $lastSession->acctstoptime : null,
                    'disconnect_cause' => $lastSession?->acctterminatecause ?? null,
                    'customer_status' => $c->status,
                    'odp_name' => $odpName,
                    'ont_sn' => $ont->serial_number ?? null,
                ]];
            }

            $deviceCount = count($matchedSessions);
            $statusConnection = $isRestricted ? 'isolir_online' : 'online';
            $expanded = [];

            foreach ($matchedSessions as $idx => $s) {
                $displayUsername = $primaryUsername ?: ($s['username'] ?? '-');
                $rowId = $deviceCount > 1
                    ? $this->buildSessionRowId($c->id, $s, $idx)
                    : $c->id;

                $expanded[] = [
                    'id' => $rowId,
                    'customer_id' => $c->id,
                    'company_id' => (int) ($c->company_id ?: 1),
                    'customer_code' => $c->customer_code,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'area' => $areaName,
                    'package' => $pkg->name ?? null,
                    'package_price' => $pkg->price ?? null,
                    'username' => $displayUsername,
                    'access_mode' => $accessModeVal,
                    'is_online' => true,
                    'is_isolated' => $isIsolated,
                    'is_cuti' => $isCuti,
                    'is_disabled' => $isDisabled,
                    'is_restricted' => $isRestricted,
                    'status_connection' => $statusConnection,
                    'ip_address' => $s['framedipaddress'] ?? null,
                    'mac_address' => ($s['callingstationid'] ?? null) ?: ($ont->mac_address ?? null),
                    'session_mac' => $s['callingstationid'] ?? null,
                    'nas_ip' => $s['nasipaddress'] ?? null,
                    'radacctid' => $s['radacctid'] ?? null,
                    'acctsessionid' => $s['acctsessionid'] ?? null,
                    'device_index' => $isHotspot ? ($idx + 1) : null,
                    'device_count' => $isHotspot ? $deviceCount : 1,
                    'max_devices' => $maxDevices,
                    'start_time' => $s['start_time'] ?? null,
                    'session_time' => $s['session_time'] ?? 0,
                    'upload' => (int) ($s['upload'] ?? 0),
                    'download' => (int) ($s['download'] ?? 0),
                    'last_logout' => null,
                    'disconnect_cause' => null,
                    'customer_status' => $c->status,
                    'odp_name' => $odpName,
                    'ont_sn' => $ont->serial_number ?? null,
                ];
            }

            return $expanded;
        })->values();

        // 5. Hitung Statistik Keseluruhan (Global Summary)
        // Bucket saling lepas: Online Aktif (per sesi/perangkat) + Offline Aktif (Perlu Cek) + Isolir/Cuti (Terhubung & Offline) = Total
        $totalAll = $rows->count();
        $totalOnline = $rows->where('status_connection', 'online')->count();
        $totalIsolirOnline = $rows->where('status_connection', 'isolir_online')->count();
        $totalIsolirOffline = $rows->where('status_connection', 'isolir_offline')->count();
        $totalIsolirAll = $totalIsolirOnline + $totalIsolirOffline;
        $totalOffline = $rows->where('status_connection', 'offline')->count();
        $onlineUniqueCustomers = $rows->where('status_connection', 'online')->pluck('customer_id')->unique()->count();
        $offlineUniqueCustomers = $rows->where('status_connection', 'offline')->pluck('customer_id')->unique()->count();
        $totalActiveEligible = $onlineUniqueCustomers + $offlineUniqueCustomers;
        $healthRate = $totalActiveEligible > 0 ? round(($onlineUniqueCustomers / $totalActiveEligible) * 100, 1) : 0;

        $pppoeCount = $rows->filter(fn($r) => str_contains(mb_strtolower($r['access_mode'] ?? ''), 'pppoe'))->count();
        $hotspotCount = $rows->filter(fn($r) => str_contains(mb_strtolower($r['access_mode'] ?? ''), 'hotspot'))->count();

        // 6. Filter Berdasarkan Tab Status: 'all', 'online', 'isolir', 'offline'
        $statusTab = $request->query('status');
        if (!$statusTab && $request->is('*offline*')) {
            $statusTab = 'offline';
        }
        $statusTab = $statusTab ?: 'all';

        // 7. Filter Berdasarkan Mode Akses: 'pppoe', 'hotspot'
        $rawMode = $request->query('mode') ?: $request->query('tab');
        $modeFilter = ($rawMode && $rawMode !== 'all') ? mb_strtolower($rawMode) : 'all';

        // Hitung statistik kontekstual untuk Tab Status (sesuai Mode yang dipilih)
        $modeRows = $rows;
        if ($modeFilter !== 'all') {
            $modeRows = $rows->filter(function ($r) use ($modeFilter) {
                $m = mb_strtolower($r['access_mode'] ?? '');
                return $m === $modeFilter || str_contains($m, $modeFilter);
            });
        }
        $tabTotal = $modeRows->count();
        $tabOnline = $modeRows->where('status_connection', 'online')->count();
        $tabIsolir = $modeRows->where('is_restricted', true)->count();
        $tabIsolirOnline = $modeRows->where('status_connection', 'isolir_online')->count();
        $tabOffline = $modeRows->where('status_connection', 'offline')->count();

        // Hitung statistik kontekstual untuk Mode Pills (sesuai Status yang dipilih)
        $statusRows = $rows;
        if ($statusTab === 'online') {
            $statusRows = $rows->where('status_connection', 'online');
        } elseif ($statusTab === 'isolir') {
            $statusRows = $rows->where('is_restricted', true);
        } elseif ($statusTab === 'offline') {
            $statusRows = $rows->where('status_connection', 'offline');
        }
        $modePppoeCount = $statusRows->filter(fn($r) => str_contains(mb_strtolower($r['access_mode'] ?? ''), 'pppoe'))->count();
        $modeHotspotCount = $statusRows->filter(fn($r) => str_contains(mb_strtolower($r['access_mode'] ?? ''), 'hotspot'))->count();

        $stats = [
            'total' => $totalAll,
            'online' => $totalOnline,
            'isolir_total' => $totalIsolirAll,
            'isolir_online' => $totalIsolirOnline,
            'isolir_offline' => $totalIsolirOffline,
            'offline' => $totalOffline,
            'health_rate' => $healthRate,
            'pppoe_count' => $pppoeCount,
            'hotspot_count' => $hotspotCount,
            'tab_total' => $tabTotal,
            'tab_online' => $tabOnline,
            'tab_isolir' => $tabIsolir,
            'tab_isolir_online' => $tabIsolirOnline,
            'tab_offline' => $tabOffline,
            'mode_pppoe_count' => $modePppoeCount,
            'mode_hotspot_count' => $modeHotspotCount,
        ];

        $filtered = $rows;
        if ($statusTab === 'online') {
            $filtered = $filtered->where('status_connection', 'online');
        } elseif ($statusTab === 'isolir') {
            $filtered = $filtered->where('is_restricted', true);
        } elseif ($statusTab === 'offline') {
            $filtered = $filtered->where('status_connection', 'offline');
        }

        if ($modeFilter !== 'all') {
            $filtered = $filtered->filter(function ($r) use ($modeFilter) {
                $m = mb_strtolower($r['access_mode'] ?? '');
                return $m === $modeFilter || str_contains($m, $modeFilter);
            });
        }

        // 8. Filter Pencarian Text
        if ($search = trim((string) $request->search)) {
            $needle = mb_strtolower($search);
            $filtered = $filtered->filter(function ($r) use ($needle) {
                foreach (['name', 'customer_code', 'phone', 'area', 'package', 'username', 'ip_address', 'mac_address', 'ont_sn', 'odp_name'] as $f) {
                    if (!empty($r[$f]) && str_contains(mb_strtolower((string) $r[$f]), $needle)) return true;
                }
                return false;
            });
        }

        // 9. Sorting: Online normal paling atas -> Isolir terhubung -> Offline aktif -> Isolir offline, lalu abjad Nama & urutan Device
        $statusRank = ['online' => 3, 'isolir_online' => 2, 'offline' => 1, 'isolir_offline' => 0];
        $filtered = $filtered->sortBy([
            fn($a, $b) => ($statusRank[$b['status_connection']] ?? 0) <=> ($statusRank[$a['status_connection']] ?? 0),
            fn($a, $b) => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')),
            fn($a, $b) => ((int) ($a['customer_id'] ?? 0)) <=> ((int) ($b['customer_id'] ?? 0)),
            fn($a, $b) => ((int) ($a['device_index'] ?? 0)) <=> ((int) ($b['device_index'] ?? 0)),
        ])->values();

        // 10. Paginasi
        $perPage = (int) ($request->per_page ?? 20);
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Ambil riwayat sesi offline terakhir hanya untuk 20 baris halaman aktif saat tidak sedang mencari
        if (!$needsOfflineHistoryForSearch) {
            $pageUsernames = [];
            foreach ($paginated->getCollection() as $row) {
                if ($row['is_online']) continue;
                $ont = $ontMap->get($row['customer_id'] ?? $row['id']);
                foreach (array_filter([$ont->pppoe_user ?? null, $ont->hotspot_user ?? null, $row['customer_code'] ?? null]) as $name) {
                    $name = trim((string) $name);
                    if ($name === '') continue;
                    $pageUsernames[] = $name;
                    $noRealm = $this->stripRadiusRealm($name);
                    if ($noRealm !== '' && $noRealm !== $name) {
                        $pageUsernames[] = $noRealm;
                    }
                }
            }
            $pageUsernames = array_values(array_unique(array_filter($pageUsernames)));
            $pageHistory = [];
            if (!empty($pageUsernames)) {
                try {
                    $history = \App\Models\Radius\RadAcct::whereIn('username', $pageUsernames)
                        ->whereNotNull('acctstoptime')
                        ->where('acctstoptime', '!=', '0000-00-00 00:00:00')
                        ->orderByDesc('acctstoptime')
                        ->get(['username', 'acctstoptime', 'callingstationid', 'acctterminatecause']);
                    foreach ($history as $item) {
                        $key = mb_strtolower(trim((string) $item->username));
                        $pageHistory[$key] ??= $item;
                        $keyNoRealm = $this->stripRadiusRealm($key);
                        if ($keyNoRealm !== '' && $keyNoRealm !== $key) {
                            $pageHistory[$keyNoRealm] ??= $item;
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[CustomerController::connections] Offline radacct query error: ' . $e->getMessage());
                }
            }
            if (!empty($pageHistory)) {
                $paginated->getCollection()->transform(function ($row) use ($ontMap, $pageHistory) {
                    if ($row['is_online']) return $row;
                    $ont = $ontMap->get($row['customer_id'] ?? $row['id']);
                    foreach (array_filter([$row['username'] !== '-' ? $row['username'] : null, $ont->pppoe_user ?? null, $ont->hotspot_user ?? null, $row['customer_code'] ?? null]) as $name) {
                        $key = mb_strtolower(trim((string) $name));
                        $keyNoRealm = $this->stripRadiusRealm($key);
                        $last = $pageHistory[$key] ?? (($keyNoRealm !== '' && $keyNoRealm !== $key) ? ($pageHistory[$keyNoRealm] ?? null) : null);
                        if ($last) {
                            $row['mac_address'] = $last->callingstationid ?: $row['mac_address'];
                            $row['last_logout'] = $last->acctstoptime ? (string) $last->acctstoptime : null;
                            $row['disconnect_cause'] = $last->acctterminatecause;
                            break;
                        }
                    }
                    return $row;
                });
            }
        }

        return Inertia::render('Customers/Online', [
            'customers' => $paginated,
            'areas' => fn () => DataScopeService::getScopedAreas($request->user(), 'customers_all'),
            'packages' => fn () => \Illuminate\Support\Facades\Cache::remember('conn_nonvoucher_pkgs_v1', 300, fn () =>
                InternetPackage::where(function($q) {
                    $q->whereNull('access_mode')->orWhere('access_mode', '!=', 'voucher');
                })->orderBy('name')->get(['id', 'name'])->toArray()
            ),
            'filters' => [
                'search' => $request->search,
                'area_id' => $resolvedAreaId,
                'package_id' => $request->package_id ? (int) $request->package_id : null,
                'status' => $statusTab,
                'mode' => $modeFilter ?: 'all',
            ],
            'stats' => $stats,
            'totalOnline' => $stats['online'],
            'totalOffline' => $stats['offline'],
        ]);
    }

    /**
     * Ambil daftar target sesi aktif (online / isolir terhubung) untuk fitur Kick Massal Cerdas.
     * Mendukung scope: 'filtered', 'isolir', 'online_all', 'all_connected' lintas seluruh halaman.
     */
    public function bulkKickTargets(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user && (in_array(strtolower((string) $user->role), ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || $user->hasAnyRole(['admin', 'super admin', 'superadmin']));
        abort_unless($user && ($isAdmin || $user->can('customers_active_suspend')), 403, 'Anda tidak memiliki izin untuk melakukan kick sesi pelanggan.');

        $scope = (string) $request->query('scope', 'filtered');
        $liveData = $this->getLiveConnectionSessions();
        $onlineLookup = $liveData['lookup'];
        $onlineSessionsByKey = $liveData['sessions_by_key'] ?? [];

        $areaInput = $request->area_id ?: $request->area;
        $resolvedAreaId = null;
        if ($scope === 'filtered' && $areaInput) {
            if (is_numeric($areaInput)) {
                $resolvedAreaId = (int) $areaInput;
            } else {
                $areaDict = DataScopeService::getAreaDictionary();
                foreach ($areaDict as $id => $name) {
                    if (mb_strtolower(trim((string) $name)) === mb_strtolower(trim((string) $areaInput))) {
                        $resolvedAreaId = (int) $id;
                        break;
                    }
                }
            }
        }

        $customersQuery = Customer::with(['package', 'areaModel', 'ont.odp'])
            ->excludeTerminatedAndPencabutan()
            ->whereIn('status', ['active', 'suspended'])
            ->whereDoesntHave('package', fn ($q) => $q->where('access_mode', 'voucher'))
            ->whereHas('ont')
            ->when(!$isAdmin && !$user->can('customers_all_view_all'), function ($q) use ($user) {
                if ($user->can('customers_all_view_area')) {
                    $q->whereIn('area_id', $user->getAccessibleAreaIds());
                } else {
                    $q->where('sales_id', $user->id);
                }
            });

        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($customersQuery, 'customers.id', null, 'customers');

        if ($scope === 'filtered') {
            $customersQuery
                ->when($resolvedAreaId, fn ($q) => $this->applyAreaFilter($q, $resolvedAreaId))
                ->when($request->package_id, fn ($q, $pkg) => $q->where('package_id', $pkg));
        }

        $statusTab = (string) $request->query('status', 'all');
        $rawMode = $request->query('mode') ?: $request->query('tab');
        $modeFilter = ($scope === 'filtered' && $rawMode && $rawMode !== 'all') ? mb_strtolower((string) $rawMode) : 'all';
        $search = $scope === 'filtered' ? trim((string) $request->query('search', '')) : '';
        $needle = $search !== '' ? mb_strtolower($search) : '';

        $targets = [];
        $seenTargetKeys = [];
        $onlineCount = 0;
        $isolirCount = 0;

        foreach ($customersQuery->get() as $c) {
            $isHotspot = str_contains(mb_strtolower($c->package?->access_mode ?? $c->ont?->access_mode ?? ''), 'hotspot');
            $maxDevices = $isHotspot ? $this->resolvePackageMaxDevices($c->package) : null;
            $primaryUsername = $isHotspot
                ? ($c->ont?->hotspot_user ?: $c->ont?->pppoe_user ?: $c->customer_code)
                : ($c->ont?->pppoe_user ?: $c->ont?->hotspot_user ?: $c->customer_code);

            $candidates = array_filter([$primaryUsername, $c->ont?->pppoe_user, $c->ont?->hotspot_user, $c->customer_code]);
            $matchedSessions = $this->resolveCustomerOnlineSessions(
                $isHotspot,
                $candidates,
                $c->ont?->mac_address ?? null,
                $onlineLookup,
                $onlineSessionsByKey
            );

            if (empty($matchedSessions)) {
                continue;
            }

            $isCuti = $c->status === 'suspended' && !empty($c->suspend_end);
            $isIsolated = $c->status === 'suspended' && empty($c->suspend_end);
            $isDisabled = (bool) $c->connection_disabled;
            $isRestricted = $isIsolated || $isCuti || $isDisabled;
            $statusConnection = $isRestricted ? 'isolir' : 'online';

            if ($scope === 'isolir' && $statusConnection !== 'isolir') {
                continue;
            }
            if ($scope === 'online_all' && $statusConnection !== 'online') {
                continue;
            }
            if ($scope === 'filtered') {
                if ($statusTab === 'online' && $statusConnection !== 'online') continue;
                if ($statusTab === 'isolir' && $statusConnection !== 'isolir') continue;
                if ($statusTab === 'offline') continue;
            }

            $accessMode = (string) ($c->package?->access_mode ?? $c->ont?->access_mode ?? 'pppoe');
            if ($modeFilter !== 'all') {
                $m = mb_strtolower($accessMode);
                if ($m !== $modeFilter && !str_contains($m, $modeFilter)) {
                    continue;
                }
            }

            $deviceCount = count($matchedSessions);

            foreach ($matchedSessions as $idx => $s) {
                $username = trim((string) ($s['username'] ?? $primaryUsername ?? ''));
                if ($username === '' || $username === '-') {
                    continue;
                }

                $rowId = $deviceCount > 1
                    ? $this->buildSessionRowId($c->id, $s, $idx)
                    : $c->id;

                $row = [
                    'id' => $rowId,
                    'customer_id' => $c->id,
                    'customer_code' => $c->customer_code,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'area' => $c->areaModel?->name ?? $c->area,
                    'package' => $c->package?->name,
                    'username' => $username,
                    'access_mode' => $accessMode,
                    'ip_address' => $s['framedipaddress'] ?? null,
                    'mac_address' => $s['callingstationid'] ?? $c->ont?->mac_address,
                    'session_mac' => $s['callingstationid'] ?? null,
                    'nas_ip' => $s['nasipaddress'] ?? null,
                    'radacctid' => $s['radacctid'] ?? null,
                    'acctsessionid' => $s['acctsessionid'] ?? null,
                    'device_index' => $isHotspot ? ($idx + 1) : null,
                    'device_count' => $isHotspot ? $deviceCount : 1,
                    'max_devices' => $maxDevices,
                    'odp_name' => $c->ont?->odp?->name,
                    'ont_sn' => $c->ont?->serial_number ?: $c->ont?->sn,
                    'status_connection' => $statusConnection,
                    'is_isolated' => $isIsolated,
                    'is_cuti' => $isCuti,
                    'is_disabled' => $isDisabled,
                ];

                if ($needle !== '') {
                    $matched = false;
                    foreach (['name', 'customer_code', 'phone', 'area', 'package', 'username', 'ip_address', 'mac_address', 'ont_sn', 'odp_name'] as $f) {
                        if (!empty($row[$f]) && str_contains(mb_strtolower((string) $row[$f]), $needle)) {
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) {
                        continue;
                    }
                }

                $normMac = $this->normalizeValidMac($row['session_mac'] ?? null) ?? '';
                $tKey = $isHotspot
                    ? (mb_strtolower($username) . '|' . trim((string) ($row['ip_address'] ?? '')) . '|' . $normMac . '|' . ($row['radacctid'] ?? ''))
                    : mb_strtolower($username);
                if (isset($seenTargetKeys[$tKey])) {
                    continue;
                }
                $seenTargetKeys[$tKey] = true;

                if ($statusConnection === 'isolir') {
                    $isolirCount++;
                } else {
                    $onlineCount++;
                }

                $targets[] = $row;
            }
        }

        usort($targets, function ($a, $b) {
            if ($a['status_connection'] !== $b['status_connection']) {
                return $a['status_connection'] === 'isolir' ? -1 : 1;
            }
            $nameCmp = strcasecmp((string) $a['name'], (string) $b['name']);
            if ($nameCmp !== 0) {
                return $nameCmp;
            }
            return ((int) ($a['device_index'] ?? 0)) <=> ((int) ($b['device_index'] ?? 0));
        });

        return response()->json([
            'targets' => $targets,
            'summary' => [
                'total' => count($targets),
                'online' => $onlineCount,
                'isolir' => $isolirCount,
            ],
        ]);
    }

    /**
     * Terjemahkan kode AcctTerminateCause RADIUS menjadi teks ramah pelanggan / NOC.
     */
    private function humanizeDisconnectCauseForWa(?string $cause): string
    {
        $raw = trim((string) $cause);
        if ($raw === '') {
            return 'Koneksi Terputus';
        }
        $lower = strtolower($raw);
        if (str_contains($lower, 'lost-carrier') || str_contains($lower, 'lost carrier')) {
            return 'Kabel Lepas / Redaman (LOS)';
        }
        if (str_contains($lower, 'user-request') || str_contains($lower, 'user request')) {
            return 'Modem Dimatikan / Reboot';
        }
        if (str_contains($lower, 'lost-service') || str_contains($lower, 'lost service')) {
            return 'Gangguan Jalur (Lost-Service)';
        }
        if (str_contains($lower, 'session-timeout')) {
            return 'Sesi Berakhir (Timeout)';
        }
        if (str_contains($lower, 'idle-timeout')) {
            return 'Tidak Ada Aktivitas (Idle)';
        }
        if (str_contains($lower, 'admin-reset') || str_contains($lower, 'admin-reboot')) {
            return 'Reset / Maintenance NOC';
        }
        if (str_contains($lower, 'nas-reboot') || str_contains($lower, 'nas-error')) {
            return 'Restart Router / NAS';
        }
        return $raw;
    }

    /**
     * Ambil daftar target pelanggan OFFLINE lintas halaman untuk fitur WA Massal Pelanggan Offline.
     * Mendukung scope: 'filtered', 'offline_all', 'lost_carrier', 'pppoe_offline', 'hotspot_offline'.
     */
    public function bulkOfflineWaTargets(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401, 'Sesi login tidak ditemukan.');

        $isAdmin = in_array(strtolower((string) $user->role), ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin']));

        $scope = (string) $request->query('scope', 'filtered');
        if (!in_array($scope, ['filtered', 'offline_all', 'lost_carrier', 'pppoe_offline', 'hotspot_offline'], true)) {
            $scope = 'filtered';
        }

        $liveData = $this->getLiveConnectionSessions();
        $onlineLookup = $liveData['lookup'] ?? [];
        $onlineSessionsByKey = $liveData['sessions_by_key'] ?? [];

        $areaInput = $request->area_id ?: $request->area;
        $resolvedAreaId = null;
        if ($areaInput) {
            if (is_numeric($areaInput)) {
                $resolvedAreaId = (int) $areaInput;
            } else {
                $areaDict = DataScopeService::getAreaDictionary();
                foreach ($areaDict as $id => $name) {
                    if (mb_strtolower(trim((string) $name)) === mb_strtolower(trim((string) $areaInput))) {
                        $resolvedAreaId = (int) $id;
                        break;
                    }
                }
            }
        }

        $customersQuery = Customer::with(['package', 'areaModel', 'ont.odp'])
            ->excludeTerminatedAndPencabutan()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('connection_disabled')->orWhere('connection_disabled', false);
            })
            ->whereDoesntHave('package', fn ($q) => $q->where('access_mode', 'voucher'))
            ->whereHas('ont')
            ->when(!$isAdmin && !$user->can('customers_all_view_all'), function ($q) use ($user) {
                if ($user->can('customers_all_view_area')) {
                    $q->whereIn('area_id', $user->getAccessibleAreaIds());
                } else {
                    $q->where('sales_id', $user->id);
                }
            });

        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($customersQuery, 'customers.id', null, 'customers');

        $allCandidates = $customersQuery->get();

        // 1. Kumpulkan semua pelanggan aktif yang saat ini benar-benar OFFLINE
        $offlineCandidates = [];
        $lookupUsernames = [];
        foreach ($allCandidates as $c) {
            $isHotspot = str_contains(mb_strtolower((string) ($c->package?->access_mode ?? $c->ont?->access_mode ?? '')), 'hotspot');
            $primaryUsername = $isHotspot
                ? ($c->ont?->hotspot_user ?: $c->ont?->pppoe_user ?: $c->customer_code)
                : ($c->ont?->pppoe_user ?: $c->ont?->hotspot_user ?: $c->customer_code);

            $candidates = array_filter([$primaryUsername, $c->ont?->pppoe_user, $c->ont?->hotspot_user, $c->customer_code]);
            $matchedSessions = $this->resolveCustomerOnlineSessions(
                $isHotspot,
                $candidates,
                $c->ont?->mac_address ?? null,
                $onlineLookup,
                $onlineSessionsByKey
            );

            if (!empty($matchedSessions)) {
                continue;
            }

            $offlineCandidates[] = [
                'model' => $c,
                'is_hotspot' => $isHotspot,
                'primary_username' => $primaryUsername ?: '-',
                'candidates' => $candidates,
            ];

            foreach ($candidates as $uName) {
                $trimmed = trim((string) $uName);
                if ($trimmed === '') {
                    continue;
                }
                $lookupUsernames[] = $trimmed;
                $noRealm = $this->stripRadiusRealm($trimmed);
                if ($noRealm !== '' && $noRealm !== $trimmed) {
                    $lookupUsernames[] = $noRealm;
                }
            }
        }

        // 2. Ambil riwayat sesi offline terakhir (1 query bulk)
        $historyByKey = [];
        $lookupUsernames = array_values(array_unique($lookupUsernames));
        if (!empty($lookupUsernames)) {
            try {
                foreach (array_chunk($lookupUsernames, 400) as $chunk) {
                    $history = \App\Models\Radius\RadAcct::whereIn('username', $chunk)
                        ->whereNotNull('acctstoptime')
                        ->where('acctstoptime', '!=', '0000-00-00 00:00:00')
                        ->orderByDesc('acctstoptime')
                        ->get(['username', 'acctstoptime', 'callingstationid', 'acctterminatecause']);

                    foreach ($history as $item) {
                        $key = mb_strtolower(trim((string) $item->username));
                        $historyByKey[$key] ??= $item;
                        $keyNoRealm = $this->stripRadiusRealm($key);
                        if ($keyNoRealm !== '' && $keyNoRealm !== $key) {
                            $historyByKey[$keyNoRealm] ??= $item;
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::bulkOfflineWaTargets] RadAcct history error: ' . $e->getMessage());
            }
        }

        // 3. Cek riwayat WA offline 60 menit terakhir untuk indikator anti-spam
        $recentNotifiedMap = [];
        $offlineCustomerIds = array_map(fn ($item) => $item['model']->id, $offlineCandidates);
        if (!empty($offlineCustomerIds)) {
            try {
                $recentLogs = \App\Models\AuditLog::where('entity_type', Customer::class)
                    ->whereIn('entity_id', $offlineCustomerIds)
                    ->whereIn('action', ['Kirim WA Massal Offline', 'Kirim WA Status Koneksi'])
                    ->where('created_at', '>=', now()->subMinutes(60))
                    ->where('notes', 'like', '%(Terkirim)%')
                    ->orderByDesc('created_at')
                    ->get(['entity_id', 'created_at']);

                foreach ($recentLogs as $log) {
                    $cid = (int) $log->entity_id;
                    if (!isset($recentNotifiedMap[$cid])) {
                        $recentNotifiedMap[$cid] = $log->created_at ? $log->created_at->toDateTimeString() : null;
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::bulkOfflineWaTargets] AuditLog cooldown query warning: ' . $e->getMessage());
            }
        }

        // 4. Hitung ringkasan scope & saring target sesuai scope yang dipilih
        $rawMode = $request->query('mode') ?: $request->query('tab');
        $modeFilter = ($rawMode && $rawMode !== 'all') ? mb_strtolower((string) $rawMode) : 'all';
        $packageFilter = $request->package_id ? (int) $request->package_id : null;
        $search = trim((string) $request->query('search', ''));
        $needle = $search !== '' ? mb_strtolower($search) : '';

        $scopeCounts = [
            'offline_all' => 0,
            'lost_carrier' => 0,
            'pppoe_offline' => 0,
            'hotspot_offline' => 0,
            'filtered' => 0,
        ];

        $targets = [];
        $seenPhones = [];
        $noPhoneCount = 0;
        $duplicatePhoneCount = 0;
        $recentlyNotifiedCount = 0;
        $lostCarrierInTarget = 0;
        $pppoeInTarget = 0;
        $hotspotInTarget = 0;

        foreach ($offlineCandidates as $item) {
            /** @var Customer $c */
            $c = $item['model'];
            $isHotspot = $item['is_hotspot'];
            $accessMode = (string) ($c->package?->access_mode ?? $c->ont?->access_mode ?? ($isHotspot ? 'hotspot' : 'pppoe'));

            $lastLogout = null;
            $disconnectCause = null;
            $macAddress = $c->ont?->mac_address;
            foreach ($item['candidates'] as $cand) {
                $k = mb_strtolower(trim((string) $cand));
                $kNoRealm = $this->stripRadiusRealm($k);
                $last = $historyByKey[$k] ?? (($kNoRealm !== '' && $kNoRealm !== $k) ? ($historyByKey[$kNoRealm] ?? null) : null);
                if ($last) {
                    $lastLogout = $last->acctstoptime ? (string) $last->acctstoptime : null;
                    $disconnectCause = $last->acctterminatecause ? (string) $last->acctterminatecause : null;
                    $macAddress = $last->callingstationid ?: $macAddress;
                    break;
                }
            }

            $causeLower = strtolower((string) $disconnectCause);
            $isLostCarrier = str_contains($causeLower, 'lost-carrier') || str_contains($causeLower, 'lost carrier');

            $normalizedPhone = self::normalizeWaPhone($c->phone);
            $hasValidPhone = !empty($normalizedPhone) && strlen($normalizedPhone) >= 9;

            if ($hasValidPhone) {
                $scopeCounts['offline_all']++;
                if ($isLostCarrier) $scopeCounts['lost_carrier']++;
                if ($isHotspot) $scopeCounts['hotspot_offline']++;
                else $scopeCounts['pppoe_offline']++;
            }

            // Evaluasi kecocokan filter halaman aktif
            $matchesFiltered = true;
            if ($resolvedAreaId) {
                $areaNameTarget = null;
                $areaDict = DataScopeService::getAreaDictionary();
                if (isset($areaDict[$resolvedAreaId])) {
                    $areaNameTarget = mb_strtolower(trim((string) $areaDict[$resolvedAreaId]));
                }
                $custAreaIdMatch = (int) ($c->area_id ?? 0) === $resolvedAreaId;
                $custAreaStrMatch = $areaNameTarget && mb_strtolower(trim((string) ($c->area ?? ''))) === $areaNameTarget;
                if (!$custAreaIdMatch && !$custAreaStrMatch) {
                    $matchesFiltered = false;
                }
            }
            if ($matchesFiltered && $packageFilter && (int) ($c->package_id ?? 0) !== $packageFilter) {
                $matchesFiltered = false;
            }
            if ($matchesFiltered && $modeFilter !== 'all') {
                $m = mb_strtolower($accessMode);
                if ($m !== $modeFilter && !str_contains($m, $modeFilter)) {
                    $matchesFiltered = false;
                }
            }
            if ($matchesFiltered && $needle !== '') {
                $haystackFields = [
                    $c->name,
                    $c->customer_code,
                    $c->phone,
                    $c->areaModel?->name ?? $c->area,
                    $c->package?->name,
                    $item['primary_username'],
                    $macAddress,
                    $c->ont?->serial_number ?: $c->ont?->sn,
                    $c->ont?->odp?->name,
                    $disconnectCause,
                    $this->humanizeDisconnectCauseForWa($disconnectCause),
                ];
                $matchedSearch = false;
                foreach ($haystackFields as $val) {
                    if (!empty($val) && str_contains(mb_strtolower((string) $val), $needle)) {
                        $matchedSearch = true;
                        break;
                    }
                }
                if (!$matchedSearch) {
                    $matchesFiltered = false;
                }
            }

            if ($matchesFiltered && $hasValidPhone) {
                $scopeCounts['filtered']++;
            }

            // Saring berdasarkan scope yang diminta
            if ($scope === 'filtered' && !$matchesFiltered) continue;
            if ($scope === 'lost_carrier' && !$isLostCarrier) continue;
            if ($scope === 'pppoe_offline' && $isHotspot) continue;
            if ($scope === 'hotspot_offline' && !$isHotspot) continue;

            if (!$hasValidPhone) {
                $noPhoneCount++;
                continue;
            }

            if (isset($seenPhones[$normalizedPhone])) {
                $duplicatePhoneCount++;
                continue;
            }
            $seenPhones[$normalizedPhone] = true;

            $recentlyAt = $recentNotifiedMap[$c->id] ?? null;
            if ($recentlyAt !== null) {
                $recentlyNotifiedCount++;
            }
            if ($isLostCarrier) $lostCarrierInTarget++;
            if ($isHotspot) $hotspotInTarget++;
            else $pppoeInTarget++;

            $targets[] = [
                'id' => $c->id,
                'customer_id' => $c->id,
                'company_id' => $c->company_id ?: 1,
                'customer_code' => $c->customer_code,
                'name' => $c->name,
                'phone' => $c->phone,
                'normalized_phone' => $normalizedPhone,
                'area' => $c->areaModel?->name ?? $c->area,
                'package' => $c->package?->name,
                'username' => $item['primary_username'],
                'access_mode' => $accessMode,
                'odp_name' => $c->ont?->odp?->name,
                'ont_sn' => $c->ont?->serial_number ?: $c->ont?->sn,
                'mac_address' => $macAddress,
                'last_logout' => $lastLogout,
                'disconnect_cause' => $disconnectCause,
                'disconnect_cause_label' => $this->humanizeDisconnectCauseForWa($disconnectCause),
                'is_lost_carrier' => $isLostCarrier,
                'recently_notified' => $recentlyAt !== null,
                'recently_notified_at' => $recentlyAt,
                'status_connection' => 'offline',
            ];
        }

        usort($targets, function ($a, $b) {
            if ($a['is_lost_carrier'] !== $b['is_lost_carrier']) {
                return $a['is_lost_carrier'] ? -1 : 1;
            }
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        // Status live WA Gateway (non-blocking fail-safe)
        $gatewayStatus = ['connected' => false, 'status' => 'offline', 'phone' => null, 'message' => 'Tidak dapat menghubungi WA Gateway'];
        try {
            $rawGw = app(\App\Services\WhatsAppGatewayService::class)->getStatus();
            $gwConnected = !empty($rawGw['connected']) && strtolower((string) ($rawGw['status'] ?? 'connected')) === 'connected';
            $gatewayStatus = [
                'connected' => $gwConnected,
                'status' => $rawGw['status'] ?? ($gwConnected ? 'connected' : 'offline'),
                'phone' => $rawGw['user']['phone'] ?? $rawGw['phone'] ?? ($rawGw['user']['id'] ?? null),
                'message' => $rawGw['message'] ?? null,
            ];
        } catch (\Throwable $e) {
            $gatewayStatus['message'] = $e->getMessage();
        }

        $delayMin = max(3, min(30, (int) \App\Models\Setting::get('wa_anti_ban_delay_min', 5)));
        $delayMax = max($delayMin + 1, min(60, (int) \App\Models\Setting::get('wa_anti_ban_delay_max', 10)));
        $batchSize = max(5, min(100, (int) \App\Models\Setting::get('wa_batch_size', 20)));
        $batchPause = max(10, min(120, (int) \App\Models\Setting::get('wa_batch_pause', 25)));

        return response()->json([
            'targets' => $targets,
            'summary' => [
                'total' => count($targets),
                'no_phone' => $noPhoneCount,
                'duplicate_phone' => $duplicatePhoneCount,
                'recently_notified' => $recentlyNotifiedCount,
                'lost_carrier' => $lostCarrierInTarget,
                'pppoe' => $pppoeInTarget,
                'hotspot' => $hotspotInTarget,
                'scope_counts' => $scopeCounts,
            ],
            'gateway' => $gatewayStatus,
            'anti_ban' => [
                'delay_min' => $delayMin,
                'delay_max' => $delayMax,
                'batch_size' => $batchSize,
                'batch_pause' => $batchPause,
            ],
        ]);
    }

    /**
     * Kirim 1 pesan WA dari antrean WA Massal Pelanggan Offline dengan:
     * - Validasi isolasi tenant & area scope ketat
     * - Live Re-Check status RADIUS (lewati otomatis jika pelanggan sudah kembali ONLINE)
     * - Anti-Spam Cooldown (lewati otomatis jika sudah di-WA dalam X menit terakhir)
     * - Personalisasi variabel + Spintax Anti-Banned server-side
     */
    public function sendBulkOfflineWa(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'status' => 'failed', 'message' => 'Sesi login tidak ditemukan.'], 401);
        }

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'template' => ['required', 'string', 'min:3', 'max:4000'],
            'skip_if_online' => ['nullable', 'boolean'],
            'skip_recent_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'last_logout' => ['nullable', 'string', 'max:60'],
            'disconnect_cause' => ['nullable', 'string', 'max:120'],
        ], [
            'template.required' => 'Template pesan WhatsApp wajib diisi.',
        ]);

        $customer = Customer::with(['package', 'areaModel', 'ont.odp'])->find((int) $validated['customer_id']);
        if (!$customer) {
            return response()->json([
                'success' => false,
                'status' => 'failed',
                'message' => 'Data pelanggan tidak ditemukan atau di luar akses perusahaan Anda.',
            ], 404);
        }

        // Pastikan isolasi tenant & area scope ketat
        $isHoldingSuperAdmin = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $isAdmin = in_array(strtolower((string) $user->role), ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin']));
        $userCompanyId = (int) ($user->company_id ?: 1);
        $customerCompanyId = (int) ($customer->company_id ?: 1);
        if (!$isHoldingSuperAdmin && $customerCompanyId !== $userCompanyId) {
            return response()->json(['success' => false, 'status' => 'failed', 'message' => 'Akses ditolak: pelanggan bukan milik perusahaan Anda.'], 403);
        }
        if (!$isAdmin && !$user->can('customers_all_view_all')) {
            if ($user->can('customers_all_view_area')) {
                $allowedAreas = array_map('intval', (array) $user->getAccessibleAreaIds());
                if (!in_array((int) ($customer->area_id ?? 0), $allowedAreas, true)) {
                    return response()->json(['success' => false, 'status' => 'failed', 'message' => 'Akses ditolak: pelanggan di luar area Anda.'], 403);
                }
            } elseif ((int) ($customer->sales_id ?? 0) !== (int) $user->id) {
                return response()->json(['success' => false, 'status' => 'failed', 'message' => 'Akses ditolak: pelanggan bukan binaan Anda.'], 403);
            }
        }

        // Guard 1: Pastikan status pelanggan masih aktif & bukan isolir/cuti/nonaktif
        if ($customer->status !== 'active' || !empty($customer->connection_disabled)) {
            return response()->json([
                'success' => true,
                'status' => 'skipped_status',
                'message' => "Dilewati: status {$customer->name} bukan aktif normal ({$customer->status}).",
            ]);
        }

        // Guard 2: Live Re-Check RADIUS — lewati otomatis jika pelanggan sudah kembali ONLINE
        $skipIfOnline = array_key_exists('skip_if_online', $validated) ? (bool) $validated['skip_if_online'] : true;
        if ($skipIfOnline) {
            $checkUsers = [];
            foreach (array_filter([$customer->ont?->pppoe_user, $customer->ont?->hotspot_user, $customer->customer_code]) as $u) {
                $u = trim((string) $u);
                if ($u === '') continue;
                $checkUsers[] = $u;
                $noRealm = $this->stripRadiusRealm($u);
                if ($noRealm !== '' && $noRealm !== $u) {
                    $checkUsers[] = $noRealm;
                }
            }
            $checkUsers = array_values(array_unique($checkUsers));
            if (!empty($checkUsers)) {
                try {
                    $isNowOnline = \App\Models\Radius\RadAcct::online()
                        ->fresh()
                        ->whereIn('username', $checkUsers)
                        ->exists();
                    if ($isNowOnline) {
                        return response()->json([
                            'success' => true,
                            'status' => 'skipped_online',
                            'message' => "Dilewati otomatis: {$customer->name} sudah kembali ONLINE!",
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[CustomerController::sendBulkOfflineWa] Live online check warning: ' . $e->getMessage());
                }
            }
        }

        // Guard 3: Anti-Spam Cooldown (hindari kirim dobel ke pelanggan yang baru saja di-WA)
        $skipRecentMinutes = (int) ($validated['skip_recent_minutes'] ?? 60);
        if ($skipRecentMinutes > 0) {
            try {
                $alreadySentRecent = \App\Models\AuditLog::where('entity_type', Customer::class)
                    ->where('entity_id', $customer->id)
                    ->whereIn('action', ['Kirim WA Massal Offline', 'Kirim WA Status Koneksi'])
                    ->where('created_at', '>=', now()->subMinutes($skipRecentMinutes))
                    ->where('notes', 'like', '%(Terkirim)%')
                    ->exists();
                if ($alreadySentRecent) {
                    return response()->json([
                        'success' => true,
                        'status' => 'skipped_recent',
                        'message' => "Dilewati anti-spam: {$customer->name} sudah menerima WA dalam {$skipRecentMinutes} menit terakhir.",
                    ]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::sendBulkOfflineWa] Cooldown check warning: ' . $e->getMessage());
            }
        }

        // Guard 4: Validasi & normalisasi nomor WhatsApp
        $normalizedPhone = self::normalizeWaPhone($customer->phone);
        if (empty($normalizedPhone) || strlen($normalizedPhone) < 9) {
            return response()->json([
                'success' => true,
                'status' => 'skipped_no_phone',
                'message' => "Dilewati: nomor WhatsApp {$customer->name} belum terdaftar atau tidak valid.",
            ]);
        }

        // Render variabel & Spintax Anti-Ban di server
        $company = \App\Models\Company::findSafe($customerCompanyId) ?: \App\Models\Company::holding();
        $brandName = trim((string) ($company?->brand_name ?: $company?->name ?: \App\Models\Setting::get('company_name', 'VIRUZS')));
        $senderName = trim((string) ($user->name ?: 'Tim Support NOC'));
        $lastLogoutLabel = '-';
        if (!empty($validated['last_logout'])) {
            try {
                $dt = \Carbon\Carbon::parse($validated['last_logout'])->timezone(config('billing.timezone', 'Asia/Jakarta'));
                $lastLogoutLabel = $dt->format('d/m/Y H:i') . ' WIB';
            } catch (\Throwable $e) {
                $lastLogoutLabel = (string) $validated['last_logout'];
            }
        }
        $causeLabel = $this->humanizeDisconnectCauseForWa($validated['disconnect_cause'] ?? null);

        $portalBase = rtrim((string) config('app.url'), '/');
        if ($company && !empty($company->domain)) {
            $dom = trim((string) $company->domain);
            $portalBase = str_starts_with($dom, 'http') ? rtrim($dom, '/') : ('https://' . rtrim($dom, '/'));
        }

        $vars = [
            '{nama}' => (string) ($customer->name ?: 'Pelanggan'),
            '{id_pelanggan}' => (string) ($customer->customer_code ?: ('CUS-' . $customer->id)),
            '{paket}' => (string) ($customer->package?->name ?: 'Paket Internet'),
            '{area}' => (string) ($customer->areaModel?->name ?? $customer->area ?? '-'),
            '{odp}' => (string) ($customer->ont?->odp?->name ?: '-'),
            '{terakhir_online}' => $lastLogoutLabel,
            '{penyebab}' => $causeLabel,
            '{perusahaan}' => $brandName,
            '{salam}' => \App\Services\WhatsAppGatewayService::getTimeGreeting(),
            '{pengirim}' => $senderName,
            '{link_portal}' => $portalBase . '/login?portal=customer',
        ];

        $rendered = str_ireplace(array_keys($vars), array_values($vars), (string) $validated['template']);
        $finalMessage = trim(\App\Services\WhatsAppGatewayService::parseSpintax($rendered));
        $waUrl = 'https://wa.me/' . $normalizedPhone . '?text=' . rawurlencode($finalMessage);

        $sendRes = ['success' => false, 'message' => 'WhatsApp Gateway tidak merespons.'];
        try {
            $sendRes = app(\App\Services\WhatsAppGatewayService::class)->sendMessage($normalizedPhone, $finalMessage);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[CustomerController::sendBulkOfflineWa] WA Gateway exception for {$normalizedPhone}: " . $e->getMessage());
            $sendRes = [
                'success' => false,
                'message' => 'Koneksi ke WA Gateway gagal: ' . $e->getMessage(),
            ];
        }

        $sent = !empty($sendRes['success']);
        $errLower = strtolower((string) ($sendRes['message'] ?? ''));
        $gatewayOffline = !$sent && (
            !empty($sendRes['gateway_offline'])
            || str_contains($errLower, 'offline')
            || str_contains($errLower, 'not connected')
            || str_contains($errLower, 'belum terhubung')
            || str_contains($errLower, 'tidak terhubung')
            || str_contains($errLower, 'scan barcode')
            || str_contains($errLower, 'disconnected')
            || str_contains($errLower, 'connection')
            || str_contains($errLower, 'refused')
            || str_contains($errLower, 'timed out')
        );

        try {
            \App\Models\AuditLog::createLog(
                'Kirim WA Massal Offline',
                $customer,
                $customer->status,
                $customer->status,
                "WA Massal Offline ke {$normalizedPhone}" . ($sent ? ' via WA Gateway (Terkirim)' : ' via WA Gateway (Gagal: ' . mb_substr((string) ($sendRes['message'] ?? 'error'), 0, 120) . ')')
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[CustomerController::sendBulkOfflineWa] AuditLog error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => $sent,
            'status' => $sent ? 'sent' : 'failed',
            'gateway_offline' => $gatewayOffline,
            'phone' => $normalizedPhone,
            'wa_url' => $waUrl,
            'rendered_preview' => mb_substr($finalMessage, 0, 160),
            'message' => $sent
                ? "Terkirim ke {$customer->name} ({$normalizedPhone})"
                : ($sendRes['message'] ?? "Gagal kirim ke {$customer->name}."),
        ]);
    }

    /**
     * Ambil seluruh sesi online aktif (Dual Source: RADIUS RadAcct + Live MikroTik RouterOS API)
     * Menggunakan cache cerdas agar beban router dan database tetap ringan & instan.
     */
    public function warmLiveConnectionSessionsCache(?string $companyScopeOverride = null): array
    {
        return $this->getLiveConnectionSessions(true, $companyScopeOverride);
    }

    private function getLiveConnectionSessions(bool $forceRefresh = false, ?string $companyScopeOverride = null): array
    {
        if ($companyScopeOverride !== null && $companyScopeOverride !== '') {
            $companyScope = $companyScopeOverride;
        } elseif (app()->has('forced_company_id') && (int) app('forced_company_id') > 0) {
            $companyScope = (string) ((int) app('forced_company_id'));
        } else {
            $switchId = session('active_company_id');
            if ($switchId && $switchId !== 'all') {
                $companyScope = (string) ((int) $switchId);
            } elseif ($switchId === 'all' && auth()->check() && method_exists(auth()->user(), 'isSuperAdmin') && auth()->user()->isSuperAdmin()) {
                $companyScope = 'all';
            } elseif (auth()->check() && auth()->user()->company_id) {
                $companyScope = (string) ((int) auth()->user()->company_id);
            } else {
                $companyScope = '1';
            }
        }

        return app(\App\Services\RouterProbeCache::class)->rememberStaleWhileRevalidate("live_connection_sessions_v4_c{$companyScope}", 90, function () use ($companyScope) {
            $lookup = [];
            $sessionsByKey = [];
            $usernames = [];

            $nases = \App\Models\Radius\Nas::forCurrentCompany()->get();
            $scopedNasIps = $companyScope !== 'all'
                ? $nases->flatMap(fn ($n) => $n->accountingAddresses())->filter()->unique()->values()->all()
                : [];

            $appendSession = function (string $key, array $session) use (&$sessionsByKey): void {
                if (!isset($sessionsByKey[$key])) {
                    $sessionsByKey[$key] = [$session];
                    return;
                }
                foreach ($sessionsByKey[$key] as $existing) {
                    if ($this->isSameDeviceSession($existing, $session)) {
                        return;
                    }
                }
                $sessionsByKey[$key][] = $session;
            };

            // 1. Baca sesi dari VizBillRadius RadAcct (terbaru lebih dulu, terisolasi per NAS perusahaan aktif)
            try {
                if (class_exists(\App\Models\Radius\RadAcct::class)) {
                    $radQuery = \App\Models\Radius\RadAcct::online()
                        ->fresh()
                        ->orderByDesc('acctstarttime');
                    if ($companyScope !== 'all') {
                        if (!empty($scopedNasIps)) {
                            $radQuery->whereIn('nasipaddress', $scopedNasIps);
                        } else {
                            $radQuery->whereRaw('1 = 0');
                        }
                    }
                    $radSessions = $radQuery->get([
                            'radacctid',
                            'acctsessionid',
                            'username',
                            'framedprotocol',
                            'framedipaddress',
                            'callingstationid',
                            'nasipaddress',
                            'acctstarttime',
                            'acctupdatetime',
                            'acctsessiontime',
                            'acctinputoctets',
                            'acctoutputoctets',
                        ]);

                    foreach ($radSessions as $rs) {
                        $rawUser = trim((string) $rs->username);
                        if ($rawUser === '') continue;

                        $k = mb_strtolower($rawUser);
                        $kNoRealm = $this->stripRadiusRealm($k);
                        $usernames[] = $rawUser;

                        $effectiveStart = $rs->effectiveStartTime();
                        $data = [
                            'radacctid' => $rs->radacctid ? (int) $rs->radacctid : null,
                            'acctsessionid' => $rs->acctsessionid ? (string) $rs->acctsessionid : null,
                            'username' => $rawUser,
                            'framedprotocol' => $rs->framedprotocol ? (string) $rs->framedprotocol : '',
                            'framedipaddress' => $rs->framedipaddress ? trim((string) $rs->framedipaddress) : null,
                            'callingstationid' => $rs->callingstationid ? trim((string) $rs->callingstationid) : null,
                            'nasipaddress' => $rs->nasipaddress ? trim((string) $rs->nasipaddress) : null,
                            'start_time' => $effectiveStart ? $effectiveStart->toIso8601String() : ($rs->acctstarttime ? (string) $rs->acctstarttime : null),
                            'session_time' => $rs->liveSessionTime(),
                            'upload' => (int) ($rs->acctinputoctets ?? 0),
                            'download' => (int) ($rs->acctoutputoctets ?? 0),
                            'source' => 'radius',
                        ];

                        $lookup[$k] ??= $data;
                        $appendSession($k, $data);

                        if ($kNoRealm !== '' && $kNoRealm !== $k) {
                            $lookup[$kNoRealm] ??= $data;
                            $appendSession($kNoRealm, $data);
                        }
                        if ($cleanMac = $this->normalizeValidMac($rs->callingstationid ?? null)) {
                            $lookup['mac_' . $cleanMac] ??= $data;
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::connections] RADIUS query failed: ' . $e->getMessage());
            }

            // 2. Baca sesi aktif dari router MikroTik langsung (PPP & Hotspot) — paralel per NAS jika > 1 NAS & client riil
            try {
                $ports = \App\Models\Router::whereNotNull('nas_id')->pluck('api_port', 'nas_id');
                $registerPppRows = function (array $pppRows, string $host) use (&$lookup, &$usernames, $appendSession): void {
                    foreach ($pppRows as $row) {
                        $uName = trim((string) ($row['name'] ?? ''));
                        if ($uName === '') continue;

                        $k = mb_strtolower($uName);
                        $kNoRealm = $this->stripRadiusRealm($k);
                        $usernames[] = $uName;

                        $data = [
                            'radacctid' => null,
                            'acctsessionid' => null,
                            'username' => $uName,
                            'framedprotocol' => 'PPP',
                            'framedipaddress' => isset($row['address']) ? trim((string) $row['address']) : null,
                            'callingstationid' => isset($row['caller-id']) ? trim((string) $row['caller-id']) : null,
                            'nasipaddress' => $host,
                            'start_time' => null,
                            'session_time' => $this->parseRouterUptimeSeconds($row['uptime'] ?? ''),
                            'upload' => 0,
                            'download' => 0,
                            'source' => 'mikrotik_ppp',
                        ];

                        $lookup[$k] ??= $data;
                        $appendSession($k, $data);

                        if ($kNoRealm !== '' && $kNoRealm !== $k) {
                            $lookup[$kNoRealm] ??= $data;
                            $appendSession($kNoRealm, $data);
                        }
                        if ($cleanMac = $this->normalizeValidMac($row['caller-id'] ?? null)) {
                            $lookup['mac_' . $cleanMac] ??= $data;
                        }
                    }
                };

                $registerHotspotRows = function (array $hsRows, string $host) use (&$lookup, &$usernames, $appendSession): void {
                    foreach ($hsRows as $row) {
                        $uName = trim((string) ($row['user'] ?? ''));
                        if ($uName === '') continue;

                        $k = mb_strtolower($uName);
                        $kNoRealm = $this->stripRadiusRealm($k);
                        $usernames[] = $uName;

                        $data = [
                            'radacctid' => null,
                            'acctsessionid' => null,
                            'username' => $uName,
                            'framedprotocol' => '',
                            'framedipaddress' => isset($row['address']) ? trim((string) $row['address']) : null,
                            'callingstationid' => isset($row['mac-address']) ? trim((string) $row['mac-address']) : null,
                            'nasipaddress' => $host,
                            'start_time' => null,
                            'session_time' => $this->parseRouterUptimeSeconds($row['uptime'] ?? ''),
                            'upload' => 0,
                            'download' => 0,
                            'source' => 'mikrotik_hotspot',
                        ];

                        $lookup[$k] ??= $data;
                        $appendSession($k, $data);

                        if ($kNoRealm !== '' && $kNoRealm !== $k) {
                            $lookup[$kNoRealm] ??= $data;
                            $appendSession($kNoRealm, $data);
                        }
                        if ($cleanMac = $this->normalizeValidMac($row['mac-address'] ?? null)) {
                            $lookup['mac_' . $cleanMac] ??= $data;
                        }
                    }
                };

                // Per-NAS snapshots are shared with realtime/GIS, including holding + partner warmers.
                $snapshots = app(\App\Services\RouterSessionSnapshotService::class)->readBatch($nases, $ports->all());
                foreach ($nases as $nas) {
                    $res = $snapshots[$nas->id] ?? [];
                    $host = (string) $nas->apiHost();
                    if (!empty($res['ppp_readable'])) $registerPppRows($res['ppp_rows'], $host);
                    if (!empty($res['hotspot_readable'])) $registerHotspotRows($res['hotspot_rows'], $host);
                }
            } catch (\Throwable $e) {}

            return [
                'lookup' => $lookup,
                'sessions_by_key' => $sessionsByKey,
                'usernames' => array_values(array_unique($usernames)),
            ];
        }, 300, $forceRefresh);
    }

    /**
     * Cek apakah dua entri sesi merepresentasikan perangkat yang sama (untuk deduplikasi RADIUS + MikroTik).
     */
    private function isSameDeviceSession(array $a, array $b): bool
    {
        if (!empty($a['radacctid']) && !empty($b['radacctid']) && (int) $a['radacctid'] === (int) $b['radacctid']) {
            return true;
        }

        $ipA = trim((string) ($a['framedipaddress'] ?? ''));
        $ipB = trim((string) ($b['framedipaddress'] ?? ''));
        if ($ipA !== '' && $ipB !== '' && $ipA === $ipB) {
            return true;
        }

        $macA = $this->normalizeValidMac($a['callingstationid'] ?? null);
        $macB = $this->normalizeValidMac($b['callingstationid'] ?? null);
        if ($macA !== null && $macB !== null && $macA === $macB) {
            return true;
        }

        return false;
    }

    /**
     * Kumpulkan sesi online untuk pelanggan:
     * - Hotspot / Member: mengembalikan SELURUH perangkat aktif yang sedang konek (diurutkan stabil).
     * - PPPoE: mengembalikan maksimal 1 sesi terbaru.
     */
    private function resolveCustomerOnlineSessions(
        bool $isHotspot,
        array $candidates,
        ?string $ontMac,
        array $onlineLookup,
        array $onlineSessionsByKey
    ): array {
        if (!$isHotspot) {
            foreach ($candidates as $cand) {
                $candKey = mb_strtolower(trim((string) $cand));
                if ($candKey === '') continue;
                $candNoRealm = $this->stripRadiusRealm($candKey);
                if (isset($onlineLookup[$candKey])) {
                    return [$onlineLookup[$candKey]];
                }
                if ($candNoRealm !== '' && $candNoRealm !== $candKey && isset($onlineLookup[$candNoRealm])) {
                    return [$onlineLookup[$candNoRealm]];
                }
            }
            if ($cleanMac = $this->normalizeValidMac($ontMac)) {
                if (isset($onlineLookup['mac_' . $cleanMac])) {
                    return [$onlineLookup['mac_' . $cleanMac]];
                }
            }
            return [];
        }

        $collected = [];
        $pushUnique = function (array $session) use (&$collected): void {
            foreach ($collected as $existing) {
                if ($this->isSameDeviceSession($existing, $session)) {
                    return;
                }
            }
            $collected[] = $session;
        };

        foreach ($candidates as $cand) {
            $candKey = mb_strtolower(trim((string) $cand));
            if ($candKey === '') continue;
            $candNoRealm = $this->stripRadiusRealm($candKey);

            if (!empty($onlineSessionsByKey[$candKey])) {
                foreach ($onlineSessionsByKey[$candKey] as $sess) {
                    $pushUnique($sess);
                }
            }
            if ($candNoRealm !== '' && $candNoRealm !== $candKey && !empty($onlineSessionsByKey[$candNoRealm])) {
                foreach ($onlineSessionsByKey[$candNoRealm] as $sess) {
                    $pushUnique($sess);
                }
            }
        }

        if (empty($collected) && ($cleanMac = $this->normalizeValidMac($ontMac))) {
            if (isset($onlineLookup['mac_' . $cleanMac])) {
                $pushUnique($onlineLookup['mac_' . $cleanMac]);
            }
        }

        if (count($collected) > 1) {
            // Jika ada sesi non-PPP (Hotspot murni), prioritaskan sesi non-PPP
            $nonPpp = array_values(array_filter(
                $collected,
                fn ($s) => strcasecmp((string) ($s['framedprotocol'] ?? ''), 'PPP') !== 0 && ($s['source'] ?? '') !== 'mikrotik_ppp'
            ));
            if (!empty($nonPpp)) {
                $collected = $nonPpp;
            }

            // Urutkan stabil berdasarkan waktu login (terlama = Device 1), lalu IP & MAC
            usort($collected, function ($a, $b) {
                $tA = (string) ($a['start_time'] ?? '9999-12-31 23:59:59');
                $tB = (string) ($b['start_time'] ?? '9999-12-31 23:59:59');
                if ($tA !== $tB) {
                    return strcmp($tA, $tB);
                }
                $ipCmp = strcmp((string) ($a['framedipaddress'] ?? ''), (string) ($b['framedipaddress'] ?? ''));
                if ($ipCmp !== 0) {
                    return $ipCmp;
                }
                return strcmp((string) ($a['callingstationid'] ?? ''), (string) ($b['callingstationid'] ?? ''));
            });
        }

        return $collected;
    }

    /**
     * Buat ID unik per baris sesi agar DataTable key & checkbox selection tidak bentrok saat pelanggan multi-device.
     */
    private function buildSessionRowId(int $customerId, array $session, int $index): string
    {
        if (!empty($session['radacctid'])) {
            return $customerId . '__rad_' . (int) $session['radacctid'];
        }
        $sig = substr(md5(
            trim((string) ($session['framedipaddress'] ?? '')) . '|'
            . ($this->normalizeValidMac($session['callingstationid'] ?? null) ?? '') . '|'
            . $index
        ), 0, 10);
        return $customerId . '__dev_' . $sig;
    }

    /**
     * Ambil kuota maksimal perangkat dari paket (kolom shared_device atau pola angka di nama paket, mis. "NEW 5 DEVICE").
     */
    private function resolvePackageMaxDevices(?object $pkg): ?int
    {
        if (!$pkg) {
            return null;
        }
        $shared = (int) ($pkg->shared_device ?? 0);
        if ($shared > 0) {
            return $shared;
        }
        if (!empty($pkg->name) && preg_match('/\b(\d+)\s*(?:device|dev|perangkat|user|hp)\b/i', (string) $pkg->name, $m)) {
            $parsed = (int) $m[1];
            if ($parsed > 0) {
                return $parsed;
            }
        }
        return null;
    }

    /**
     * Hapus @realm hanya jika '@' ada di tengah username (posisi > 0), bukan prefix seperti '@VIR576'.
     */
    /**
     * Cari sesi online (RADIUS + MikroTik live) untuk kandidat username pelanggan.
     * Case-insensitive, dan mencegah tabrakan realm (mis. user@vnet.id vs user@vnet.id2).
     */
    private function findLiveSessionForCandidates(array $candidates, array $onlineLookup): ?array
    {
        foreach ($candidates as $cand) {
            $key = mb_strtolower(trim((string) $cand));
            if ($key === '') {
                continue;
            }
            if (isset($onlineLookup[$key])) {
                return $onlineLookup[$key];
            }
            $noRealm = $this->stripRadiusRealm($key);
            if ($noRealm !== '' && $noRealm !== $key && isset($onlineLookup[$noRealm])) {
                $sessionUser = mb_strtolower(trim((string) ($onlineLookup[$noRealm]['username'] ?? '')));
                if ($sessionUser === $noRealm) {
                    return $onlineLookup[$noRealm];
                }
            }
        }

        return null;
    }

    private function stripRadiusRealm(string $username): string
    {
        $atPos = strpos($username, '@');
        return ($atPos !== false && $atPos > 0) ? substr($username, 0, $atPos) : $username;
    }

    /**
     * Validasi dan normalisasi alamat MAC 12-hex agar nilai placeholder (seperti '----' atau '00:00:...') tidak ikut dicocokkan.
     */
    private function normalizeValidMac(?string $raw): ?string
    {
        if (empty($raw)) {
            return null;
        }
        $clean = mb_strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $raw));
        if (strlen($clean) !== 12 || $clean === '000000000000' || $clean === 'ffffffffffff') {
            return null;
        }
        return $clean;
    }

    /**
     * Konversi format uptime MikroTik (contoh: 1w2d3h4m5s, 15m30s) menjadi detik integer
     */
    private function parseRouterUptimeSeconds(?string $str): int
    {
        if (!$str) return 0;
        $seconds = 0;
        if (preg_match('/(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?/', $str, $m)) {
            $weeks = (int) ($m[1] ?? 0);
            $days  = (int) ($m[2] ?? 0);
            $hours = (int) ($m[3] ?? 0);
            $mins  = (int) ($m[4] ?? 0);
            $secs  = (int) ($m[5] ?? 0);
            $seconds = ($weeks * 604800) + ($days * 86400) + ($hours * 3600) + ($mins * 60) + $secs;
        }
        return $seconds;
    }

    public function online(Request $request): Response
    {
        return $this->connections($request);
    }

    public function offline(Request $request): Response
    {
        return $this->connections($request);
    }

    /**
     * Redirect pintar untuk 1 menu gabungan (Pelanggan Berbayar, Gratis & Free Home)
     * menuju tab pertama yang sesuai hak akses user tanpa mengubah RBAC yang ada.
     */
    public function categoriesRedirect(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $primaryRole = strtolower(trim((string) ($user->role ?? '')));
        $roleNames = method_exists($user, 'getRoleNames')
            ? $user->getRoleNames()->map(fn ($r) => strtolower(trim((string) $r)))->toArray()
            : [];
        $isAdmin = in_array($primaryRole, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || !empty(array_intersect($roleNames, ['admin', 'super admin', 'superadmin', 'super-admin']));

        $perms = method_exists($user, 'getAllPermissions')
            ? $user->getAllPermissions()->pluck('name')->toArray()
            : [];

        $hasPerm = fn (string $p): bool => $isAdmin || in_array($p, $perms, true);

        if ($hasPerm('menu_customers_active')) {
            return redirect('/customers/paid');
        }
        if ($hasPerm('menu_customers_gratis')) {
            return redirect('/customers/gratis');
        }
        if ($hasPerm('menu_customers_free_home')) {
            return redirect('/customers/free-home');
        }

        abort(403, 'Anda tidak memiliki hak akses untuk membuka menu kategori pelanggan ini.');
    }

    /**
     * Menu Khusus Data Pelanggan Berbayar Lengkap dengan Status Pembayaran & Tagihan
     */
    public function paid(Request $request): Response
    {
        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_customers_active') && !$user->can('menu_customers_all') && !$user->can('menu_invoices')) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka Menu Pelanggan Berbayar.');
        }

        // Tentukan Periode Bulan & Tahun (Default: Bulan & Tahun Berjalan)
        $billingTz = config('billing.timezone', 'Asia/Jakarta');
        $localNow = now()->setTimezone($billingTz);
        $selectedMonth = max(1, min(12, (int) ($request->period_month ?: $localNow->month)));
        $selectedYear = max(2000, min(2100, (int) ($request->period_year ?: $localNow->year)));
        $listingPeriod = sprintf('%04d-%02d', $selectedYear, $selectedMonth);
        $currentPeriodStr = $localNow->format('Y-m');
        $isCurrentPeriod = ($listingPeriod === $currentPeriodStr);
        $selectedPeriodStart = \Carbon\Carbon::createFromDate($selectedYear, $selectedMonth, 1)->startOfMonth();
        $selectedPeriodEnd = $selectedPeriodStart->copy()->endOfMonth();
        $pbStart = $selectedPeriodStart->toDateString();
        $pbEnd = $selectedPeriodEnd->toDateString();
        $cycleEnd = $selectedPeriodEnd->copy();
        $todayStr = $localNow->toDateString();
        $dbNow = now()->copy()->setTimezone(config('app.timezone', 'UTC'));

        // Resolusi Tab Aktif (100% sinkron dengan 12 Tab Invoice Pelanggan + backward-compat payment_status lama)
        $validTabs = [
            'semua', 'belum_lunas', 'jatuh_tempo', 'piutang', 'lunas',
            'prorata', 'pasang_baru', 'upgrade', 'janji_bayar',
            'terisolir', 'stop_sementara', 'stop_permanen',
        ];
        $rawTab = trim((string) $request->input('tab', ''));
        if ($rawTab === '' && $request->filled('payment_status')) {
            $legacyMap = [
                'paid' => 'lunas',
                'overdue' => 'jatuh_tempo',
                'isolir' => 'terisolir',
                'partial' => 'piutang',
                'unpaid' => 'semua',
                'no_invoice' => 'semua',
            ];
            $rawTab = $legacyMap[(string) $request->input('payment_status')] ?? 'semua';
        }
        $activeTab = in_array($rawTab, $validTabs, true) ? $rawTab : 'semua';

        // Scope umum pelanggan berbayar (wilayah, paket, masking) sebelum filter status operasional vs stop permanen
        $applyCommonCustomerScope = function ($q) use ($request) {
            \App\Services\DataPrivacyMaskingService::applyCustomerFilter($q, 'customers.id', null, 'customers');
            $q->where(function ($sq) {
                $sq->whereNull('service_status')
                   ->orWhereNotIn('service_status', ['gratis', 'free_home']);
            })
            ->whereNotIn('status', ['booking', 'survey', 'installing', 'pending'])
            ->notPureReseller()
            ->when(auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('customers_all_view_all'), function ($uq) {
                if (auth()->user()->can('customers_all_view_area')) {
                    $uq->whereIn('area_id', auth()->user()->getAccessibleAreaIds());
                } else {
                    $uq->where('sales_id', auth()->id());
                }
            })
            ->when($request->filled('area_id'), function ($aq) use ($request) {
                $areaId = $request->area_id;
                $aq->where(function ($sub) use ($areaId) {
                    $sub->where('area_id', $areaId);
                    $areaName = \App\Models\Area::where('id', $areaId)->value('name');
                    if ($areaName) {
                        $sub->orWhere('area', $areaName);
                    }
                });
            })
            ->when($request->filled('package_id'), fn ($pq) => $pq->where('package_id', $request->package_id));
        };

        // Base Query Pelanggan Berbayar Operasional (Aktif / Terisolir / Cuti, Bukan Calon PSB, Bukan Terminated/CBP)
        $baseQuery = Customer::query();
        $applyCommonCustomerScope($baseQuery);
        $baseQuery->whereNotIn('status', ['terminated', 'canceled', 'berhenti'])
            ->excludeTerminatedAndPencabutan();

        // Base Query Pelanggan Stop Permanen / Pencabutan Terbuka (khusus tab #12 stop_permanen & tab lunas bila ada yg sudah berhenti)
        $allScopedPaidBase = Customer::query();
        $applyCommonCustomerScope($allScopedPaidBase);

        $stopPermanenCustomerBase = Customer::query();
        $applyCommonCustomerScope($stopPermanenCustomerBase);
        $stopPermanenCustomerBase->where(function ($q) {
            $q->whereIn('status', \App\Models\Customer::TERMINATED_STATUSES)
              ->orWhere('service_status', 'berhenti')
              ->orWhereHas('cbpRequests', fn ($cq) => $cq->whereIn('status', \App\Models\Customer::OPEN_CBP_STATUSES));
        });

        $canViewNominal = $this->canViewCustomerNominal($user);

        // 1. Statistik Global untuk Pelanggan Berbayar
        $totalPaidCustomers = (clone $baseQuery)->count();
        $totalMonthlyPotential = null;
        if ($canViewNominal) {
            $packagePrices = InternetPackage::pluck('price', 'id');
            $totalMonthlyPotential = 0.0;
            foreach ((clone $baseQuery)->selectRaw('package_id, COUNT(*) AS total')->groupBy('package_id')->pluck('total', 'package_id') as $pkgId => $qty) {
                $totalMonthlyPotential += ((float) ($packagePrices[$pkgId] ?? 0)) * (int) $qty;
            }
        }

        // Ambil ID semua pelanggan berbayar untuk kalkulasi agregat invoice
        $customerIds = (clone $baseQuery)->pluck('id')->toArray();

        // 2. Sesi online dual-source (RADIUS + MikroTik live): case-insensitive & aman dari tabrakan realm.
        // Sumber yang sama dengan halaman Monitoring Online, sehingga angka kartu, filter, dan badge baris selalu sinkron.
        $onlineLookup = [];
        try {
            $onlineLookup = $this->getLiveConnectionSessions()['lookup'] ?? [];
        } catch (\Throwable $e) {
            $onlineLookup = [];
        }

        $onlineIds = [];
        if (!empty($customerIds) && !empty($onlineLookup)) {
            $ontUsersByCustomer = DB::table('onts')
                ->whereIn('customer_id', $customerIds)
                ->get(['customer_id', 'pppoe_user', 'hotspot_user'])
                ->groupBy('customer_id');
            $customerCodes = (clone $baseQuery)->pluck('customer_code', 'id');

            foreach ($customerIds as $cid) {
                $candidates = [];
                foreach ($ontUsersByCustomer->get($cid, collect()) as $ontRow) {
                    $candidates[] = $ontRow->pppoe_user;
                    $candidates[] = $ontRow->hotspot_user;
                }
                $candidates[] = $customerCodes[$cid] ?? null;

                if ($this->findLiveSessionForCandidates($candidates, $onlineLookup)) {
                    $onlineIds[] = $cid;
                }
            }
        }

        $selectedPeriodEnd = \Carbon\Carbon::createFromDate($selectedYear, $selectedMonth, 1)->endOfMonth();

        // Ambil invoice untuk periode terpilih (termasuk prorata pascabayar yang terbit pada siklus bulan ini)
        $periodInvoices = \App\Models\Invoice::whereIn('customer_id', $customerIds)
            ->where(function($q) use ($selectedMonth, $selectedYear, $selectedPeriodEnd) {
                $q->where(function($sub) use ($selectedMonth, $selectedYear, $selectedPeriodEnd) {
                    $sub->where('period_month', $selectedMonth)
                        ->where('period_year', $selectedYear)
                        ->where(function($dateQ) use ($selectedPeriodEnd) {
                            $dateQ->whereNull('issued_date')
                                  ->orWhereDate('issued_date', '<=', $selectedPeriodEnd);
                        });
                })->orWhere(function($sub) use ($selectedMonth, $selectedYear) {
                    $sub->where('is_prorata', true)
                        ->whereYear('issued_date', $selectedYear)
                        ->whereMonth('issued_date', $selectedMonth);
                });
            })
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->with('payments')
            ->get()
            ->groupBy('customer_id')
            // Jika ada >1 tagihan di periode yang sama (mis. prorata + reguler), prioritaskan yang masih unpaid/partial
            ->map(fn ($group) => $group->sortBy(fn ($i) => [in_array($i->status, ['unpaid', 'partial'], true) ? 0 : 1, -$i->id])->values());

        // Ambil tunggakan masa lalu (invoice sebelum periode terpilih yang belum paid dan bukan migrasi)
        $pastUnpaidInvoices = \App\Models\Invoice::whereIn('customer_id', $customerIds)
            ->whereIn('status', ['unpaid', 'partial'])
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('is_reseller_balance', false)
            ->where(function($q) use ($selectedMonth, $selectedYear) {
                $q->where('period_year', '<', $selectedYear)
                  ->orWhere(function($subQ) use ($selectedMonth, $selectedYear) {
                      $subQ->where('period_year', $selectedYear)
                           ->where('period_month', '<', $selectedMonth);
                  });
            })
            ->where(function($q) use ($selectedMonth, $selectedYear) {
                // Kecualikan jika invoice prorata tersebut baru terbit pada siklus periode terpilih ini
                $q->whereNull('issued_date')
                  ->orWhereDate('issued_date', '<', \Carbon\Carbon::createFromDate($selectedYear, $selectedMonth, 1)->toDateString());
            })
            ->get()
            ->groupBy('customer_id');

        // Hitung statistik pembayaran periode ini.
        // Angka kartu dibuat 1:1 dengan hasil filter tab di bawah (Menunggu Bayar, Jatuh Tempo, Cicilan, dst).
        $paidCount = 0;
        $paidAmount = 0;
        $unpaidCount = 0;
        $unpaidAmount = 0;
        $overdueCount = 0;
        $overdueAmount = 0;
        $partialCount = 0;
        $partialAmount = 0;
        $noInvoiceCount = 0;
        $suspendedCount = (clone $baseQuery)->where('status', 'suspended')->count();

        $today = now()->startOfDay();

        foreach ($customerIds as $cId) {
            $inv = $periodInvoices->get($cId)?->first();
            $pastDebt = (float) ($pastUnpaidInvoices->get($cId) ?: collect())
                ->sum(fn ($i) => $i->status === 'partial' ? $i->remaining : $i->amount);

            $customerOverdue = false;
            $customerOverdueAmount = 0;

            if ($inv) {
                $isPastDue = $inv->due_date && \Carbon\Carbon::parse($inv->due_date)->startOfDay()->lt($today);
                if ($inv->status === 'paid') {
                    $paidCount++;
                    $paidAmount += $inv->amount;
                } elseif ($inv->status === 'partial') {
                    $partialCount++;
                    $paidAmount += $inv->total_paid;
                    $partialAmount += $inv->remaining;
                    if ($isPastDue) {
                        $customerOverdue = true;
                        $customerOverdueAmount += $inv->remaining;
                    }
                } else {
                    if ($isPastDue) {
                        $customerOverdue = true;
                        $customerOverdueAmount += $inv->amount;
                    } else {
                        $unpaidCount++;
                        $unpaidAmount += $inv->amount;
                    }
                }
            } else {
                $noInvoiceCount++;
            }

            // Tunggakan bulan-bulan sebelumnya ikut dihitung sebagai piutang jatuh tempo
            if ($pastDebt > 0) {
                $customerOverdue = true;
                $customerOverdueAmount += $pastDebt;
            }

            if ($customerOverdue) {
                $overdueCount++;
                $overdueAmount += $customerOverdueAmount;
            }
        }

        // Helper kondisi invoice valid (bukan kasbon reseller, bukan migrasi, bukan cancelled)
        $applyValidInvoice = function ($iq) {
            $iq->where('is_reseller_balance', false)
               ->where('invoice_number', 'not like', 'INV-MIG-%')
               ->where('status', '!=', 'cancelled');
        };

        $applyIssuedUpToCycle = function ($iq) use ($cycleEnd) {
            $iq->where(function ($sub) use ($cycleEnd) {
                $sub->whereNull('issued_date')
                    ->orWhereDate('issued_date', '<=', $cycleEnd);
            });
        };

        $applyOverdueInvoiceCondition = function ($iq) use ($dbNow, $todayStr) {
            $iq->where(function ($sub) use ($dbNow, $todayStr) {
                $sub->where(function ($isoQ) use ($dbNow) {
                    $isoQ->whereNotNull('isolation_at')
                         ->where('isolation_at', '<=', $dbNow);
                })->orWhere(function ($dueQ) use ($todayStr) {
                    $dueQ->whereNull('isolation_at')
                         ->whereNotNull('due_date')
                         ->whereDate('due_date', '<', $todayStr);
                });
            });
        };

        // Builder query tunggal 12 Tab (100% sinkron antara badge count & hasil tabel — identik dengan Invoice Pelanggan)
        $buildTabCustomerQuery = function (string $tabKey) use (
            $baseQuery,
            $allScopedPaidBase,
            $stopPermanenCustomerBase,
            $applyValidInvoice,
            $applyIssuedUpToCycle,
            $applyOverdueInvoiceCondition,
            $listingPeriod,
            $isCurrentPeriod,
            $pbStart,
            $pbEnd,
            $todayStr
        ) {
            if ($tabKey === 'stop_permanen') {
                return (clone $stopPermanenCustomerBase)->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $listingPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($iq, $listingPeriod);
                });
            }

            if ($tabKey === 'lunas') {
                return (clone $allScopedPaidBase)->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $listingPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    $iq->where('status', 'paid');
                    \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($iq, $listingPeriod);
                });
            }

            $q = clone $baseQuery;

            if ($tabKey === 'semua') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $listingPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($iq, $listingPeriod);
                });
            } elseif ($tabKey === 'belum_lunas') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $listingPeriod, $isCurrentPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    if ($isCurrentPeriod) {
                        \App\Support\UnpaidArrearsFilter::apply($iq, now());
                    } else {
                        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($iq, $listingPeriod);
                        $iq->whereIn('status', ['unpaid', 'partial', 'overdue']);
                    }
                });
            } elseif ($tabKey === 'jatuh_tempo') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $applyOverdueInvoiceCondition, $listingPeriod, $isCurrentPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    if ($isCurrentPeriod) {
                        \App\Support\UnpaidArrearsFilter::applyCurrentDue($iq, now());
                        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($iq, $listingPeriod);
                    } else {
                        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($iq, $listingPeriod);
                        $iq->whereIn('status', ['unpaid', 'overdue'])
                           ->whereDoesntHave('payments', fn ($p) => $p->where('status', 'verified')->where('amount', '>', 0));
                        $applyOverdueInvoiceCondition($iq);
                    }
                });
            } elseif ($tabKey === 'piutang') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $listingPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($iq, $listingPeriod);
                    $iq->where('status', 'partial');
                });
            } elseif ($tabKey === 'prorata') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $listingPeriod) {
                    $applyValidInvoice($iq);
                    \App\Support\InvoiceProrataFilter::only($iq);
                    \App\Support\InvoiceListingPeriod::apply($iq, $listingPeriod);
                });
            } elseif ($tabKey === 'pasang_baru') {
                $q->whereNotNull('activation_date')
                  ->whereDate('activation_date', '>=', $pbStart)
                  ->whereDate('activation_date', '<=', $pbEnd)
                  ->whereHas('invoices', function ($iq) use ($applyValidInvoice, $listingPeriod) {
                      $applyValidInvoice($iq);
                      $iq->where(fn ($bt) => $bt->whereNull('billing_type')->orWhereNotIn('billing_type', ['upgrade', 'downgrade']));
                      \App\Support\InvoiceListingPeriod::apply($iq, $listingPeriod);
                  });
            } elseif ($tabKey === 'upgrade') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $listingPeriod) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    $iq->where(function ($uq) {
                        $uq->whereIn('billing_type', ['upgrade', 'downgrade'])
                           ->orWhere('notes', 'like', '%Upgrade%')
                           ->orWhere('notes', 'like', '%Downgrade%');
                    });
                    \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($iq, $listingPeriod);
                });
            } elseif ($tabKey === 'janji_bayar') {
                $q->whereHas('invoices', function ($iq) use ($applyValidInvoice, $applyIssuedUpToCycle, $todayStr) {
                    $applyValidInvoice($iq);
                    $applyIssuedUpToCycle($iq);
                    $iq->whereNotNull('promise_date')
                       ->whereDate('promise_date', '>=', $todayStr)
                       ->whereIn('status', ['unpaid', 'partial', 'overdue']);
                });
            } elseif ($tabKey === 'terisolir') {
                $q->where('status', 'suspended')->whereNull('suspend_end');
            } elseif ($tabKey === 'stop_sementara') {
                $q->where('status', 'suspended')->whereNotNull('suspend_end');
            }

            return $q;
        };

        $tabCounts = [];
        foreach ($validTabs as $tKey) {
            $tabCounts[$tKey] = $buildTabCustomerQuery($tKey)->count();
        }

        // Online count (dual-source)
        $onlineCount = count($onlineIds);
        $offlineCount = max(0, $totalPaidCustomers - $onlineCount);

        $stats = [
            'total' => $totalPaidCustomers,
            'total_potential' => $canViewNominal ? $totalMonthlyPotential : null,
            'paid_count' => $tabCounts['lunas'],
            'paid_amount' => $canViewNominal ? $paidAmount : null,
            'unpaid_count' => $unpaidCount,
            'unpaid_amount' => $canViewNominal ? $unpaidAmount : null,
            'overdue_count' => $tabCounts['jatuh_tempo'],
            'overdue_amount' => $canViewNominal ? $overdueAmount : null,
            'partial_count' => $tabCounts['piutang'],
            'partial_amount' => $canViewNominal ? $partialAmount : null,
            'no_invoice_count' => $noInvoiceCount,
            'suspended_count' => $tabCounts['terisolir'],
            'online_count' => $onlineCount,
            'offline_count' => $offlineCount,
            'collection_rate' => $totalPaidCustomers > 0 ? round(($tabCounts['lunas'] / $totalPaidCustomers) * 100, 1) : 0,

            // 12 Tab Counts (100% sinkron dengan Invoice Pelanggan & Panduan 12 Tab)
            'semua' => $tabCounts['semua'],
            'belum_lunas' => $tabCounts['belum_lunas'],
            'jatuh_tempo' => $tabCounts['jatuh_tempo'],
            'piutang' => $tabCounts['piutang'],
            'lunas' => $tabCounts['lunas'],
            'prorata' => $tabCounts['prorata'],
            'pasang_baru' => $tabCounts['pasang_baru'],
            'upgrade' => $tabCounts['upgrade'],
            'janji_bayar' => $tabCounts['janji_bayar'],
            'terisolir' => $tabCounts['terisolir'],
            'stop_sementara' => $tabCounts['stop_sementara'],
            'stop_permanen' => $tabCounts['stop_permanen'],

            // Field nominal tambahan untuk kompatibilitas InvoiceTabGuide (null saat izin nominal tidak aktif)
            'total_unpaid_amount' => $canViewNominal ? $unpaidAmount : null,
            'total_arrears_amount' => $canViewNominal ? $overdueAmount : null,
            'total_paid_amount' => $canViewNominal ? $paidAmount : null,
            'total_piutang_amount' => $canViewNominal ? $partialAmount : null,
            'total_jatuh_tempo_amount' => $canViewNominal ? $overdueAmount : null,
        ];

        // 3. Query Data Pelanggan Berbayar sesuai Tab Aktif + Filter & Pagination
        $query = $buildTabCustomerQuery($activeTab)->with(['package', 'areaModel', 'ont.odp', 'user', 'sales']);

        // Filter Koneksi Online / Offline (memakai daftar ID hasil deteksi dual-source yang sama dengan kartu statistik)
        if ($request->filled('connection_status') && in_array($request->connection_status, ['online', 'offline'])) {
            if ($request->connection_status === 'online') {
                if (empty($onlineIds)) {
                    $query->whereRaw('0 = 1');
                } else {
                    $query->whereIn('customers.id', $onlineIds);
                }
            } elseif (!empty($onlineIds)) {
                $query->whereNotIn('customers.id', $onlineIds);
            }
        }

        // Filter Pencarian Teks Cerdas
        if ($search = trim((string) $request->search)) {
            $query->where(function($sq) use ($search) {
                $sq->where('name', 'like', "%{$search}%")
                   ->orWhere('customer_code', 'like', "%{$search}%")
                   ->orWhere('phone', 'like', "%{$search}%")
                   ->orWhere('address', 'like', "%{$search}%")
                   ->orWhereHas('ont', fn($oq) => $oq->where('pppoe_user', 'like', "%{$search}%")->orWhere('hotspot_user', 'like', "%{$search}%"))
                   ->orWhereHas('invoices', fn($iq) => $iq->where('invoice_number', 'like', "%{$search}%"));
            });
        }

        $perPage = max(5, min(200, (int) ($request->per_page ?? 15)));
        $customers = $query->latest('id')->paginate($perPage)->withQueryString();

        // Pastikan seluruh pelanggan pada halaman ini (termasuk tab prorata, pasang_baru, stop_permanen, janji_bayar)
        // memiliki lookup invoice periode/relevan yang akurat tanpa query N+1.
        $pageCustomerIds = $customers->getCollection()->pluck('id')->all();
        $pageTabInvoices = collect();
        if (!empty($pageCustomerIds)) {
            $tabInvQuery = \App\Models\Invoice::whereIn('customer_id', $pageCustomerIds)
                ->where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->where('status', '!=', 'cancelled')
                ->with('payments');

            if ($activeTab === 'prorata') {
                \App\Support\InvoiceProrataFilter::only($tabInvQuery);
                \App\Support\InvoiceListingPeriod::apply($tabInvQuery, $listingPeriod);
            } elseif ($activeTab === 'pasang_baru') {
                $tabInvQuery->where(fn ($bt) => $bt->whereNull('billing_type')->orWhereNotIn('billing_type', ['upgrade', 'downgrade']));
                \App\Support\InvoiceListingPeriod::apply($tabInvQuery, $listingPeriod);
            } elseif ($activeTab === 'belum_lunas') {
                $applyIssuedUpToCycle($tabInvQuery);
                if ($isCurrentPeriod) {
                    \App\Support\UnpaidArrearsFilter::apply($tabInvQuery, now());
                } else {
                    \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($tabInvQuery, $listingPeriod);
                    $tabInvQuery->whereIn('status', ['unpaid', 'partial', 'overdue']);
                }
            } elseif ($activeTab === 'upgrade') {
                $applyIssuedUpToCycle($tabInvQuery);
                $tabInvQuery->where(function ($uq) {
                    $uq->whereIn('billing_type', ['upgrade', 'downgrade'])
                       ->orWhere('notes', 'like', '%Upgrade%')
                       ->orWhere('notes', 'like', '%Downgrade%');
                });
                \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($tabInvQuery, $listingPeriod);
            } elseif ($activeTab === 'janji_bayar') {
                $applyIssuedUpToCycle($tabInvQuery);
                $tabInvQuery->whereNotNull('promise_date')
                    ->whereDate('promise_date', '>=', $todayStr)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue']);
            } elseif (in_array($activeTab, ['lunas', 'stop_permanen'], true)) {
                $applyIssuedUpToCycle($tabInvQuery);
                if ($activeTab === 'lunas') {
                    $tabInvQuery->where('status', 'paid');
                }
                \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($tabInvQuery, $listingPeriod);
            } else {
                $applyIssuedUpToCycle($tabInvQuery);
                \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($tabInvQuery, $listingPeriod);
            }

            $pageTabInvoices = $tabInvQuery->get()
                ->groupBy('customer_id')
                ->map(fn ($group) => $group->sortBy(fn ($i) => [in_array($i->status, ['unpaid', 'partial', 'overdue'], true) ? 0 : 1, -$i->id])->values());
        }

        // 4. Enrich Customer Collection dengan Data Pembayaran & Sesi Real-Time
        $customers->getCollection()->transform(function ($c) use ($periodInvoices, $pageTabInvoices, $pastUnpaidInvoices, $onlineLookup, $today, $canViewNominal, $pbStart, $pbEnd) {
            $inv = $pageTabInvoices->get($c->id)?->first() ?? $periodInvoices->get($c->id)?->first();
            $pastInvs = $pastUnpaidInvoices->get($c->id) ?: collect();

            // Sesi online dual-source (RADIUS + MikroTik live)
            $session = $this->findLiveSessionForCandidates(
                [$c->ont?->pppoe_user, $c->ont?->hotspot_user, $c->customer_code],
                $onlineLookup
            );

            $c->is_online = !is_null($session);
            $c->online_session = $session ? [
                'ip' => $session['framedipaddress'] ?? '-',
                'mac' => $session['callingstationid'] ?? '-',
                'uptime' => (int) ($session['session_time'] ?? 0),
                'nas_ip' => $session['nasipaddress'] ?? '-',
            ] : null;

            // Tunggakan masa lalu
            $pastDebtAmount = $pastInvs->sum(fn($i) => $i->status === 'partial' ? $i->remaining : $i->amount);
            $pastDebtMonths = $pastInvs->count();

            // Status pembayaran cerdas untuk periode ini
            $paymentStatus = 'no_invoice';
            $isOverdue = false;
            $daysOverdue = 0;

            if ($inv) {
                if ($inv->status === 'paid') {
                    $paymentStatus = 'paid';
                } elseif ($inv->status === 'partial') {
                    $paymentStatus = 'partial';
                } else {
                    if ($inv->due_date && \Carbon\Carbon::parse($inv->due_date)->startOfDay()->lt($today)) {
                        $paymentStatus = 'overdue';
                        $isOverdue = true;
                        $daysOverdue = (int) \Carbon\Carbon::parse($inv->due_date)->startOfDay()->diffInDays($today);
                    } else {
                        $paymentStatus = 'unpaid';
                    }
                }
            }

            $c->is_suspended = ($c->status === 'suspended' && empty($c->suspend_end));
            $c->is_cuti = ($c->status === 'suspended' && !empty($c->suspend_end));
            $c->is_terminated = in_array($c->status, \App\Models\Customer::TERMINATED_STATUSES, true) || $c->service_status === 'berhenti';
            $actDateStr = $c->activation_date ? \Carbon\Carbon::parse($c->activation_date)->toDateString() : null;
            $c->is_new_install = (bool) ($actDateStr && $actDateStr >= $pbStart && $actDateStr <= $pbEnd);

            $c->current_invoice = $inv ? [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'amount' => $canViewNominal ? (int) $inv->amount : null,
                'total_paid' => $canViewNominal ? (int) $inv->total_paid : null,
                'remaining' => $canViewNominal ? (int) $inv->remaining : null,
                'due_date' => $inv->due_date ? $inv->due_date->format('Y-m-d') : null,
                'promise_date' => $inv->promise_date ? \Carbon\Carbon::parse($inv->promise_date)->format('Y-m-d') : null,
                'status' => $inv->status,
                'billing_type' => $inv->billing_type,
                'is_prorata' => (bool) ($inv->is_prorata || $inv->billing_type === 'prorata'),
                'payment_channel' => $inv->payment_channel,
                'paid_date' => $inv->payments->where('status', 'verified')->max('payment_date'),
            ] : null;

            $c->payment_summary = [
                'status' => $paymentStatus,
                'is_overdue' => $isOverdue || ($pastDebtMonths > 0),
                'days_overdue' => $daysOverdue,
                'past_debt_amount' => $canViewNominal ? (int) $pastDebtAmount : null,
                'past_debt_months' => $pastDebtMonths,
                'total_bill' => $canViewNominal
                    ? (int) (($inv ? ($inv->status === 'partial' ? $inv->remaining : ($inv->status === 'paid' ? 0 : $inv->amount)) : ($c->package?->price ?? 0)) + $pastDebtAmount)
                    : null,
            ];

            if (!$canViewNominal) {
                $this->stripCustomerNominalAttributes($c);
            }

            return $c;
        });

        $paidPackageCols = $canViewNominal
            ? ['id', 'name', 'speed_mbps', 'price', 'access_mode']
            : ['id', 'name', 'speed_mbps', 'access_mode'];

        return Inertia::render('Customers/Paid', [
            'canViewNominal' => $canViewNominal,
            'customers' => $customers,
            'packages' => InternetPackage::active()->get($paidPackageCols),
            'areas' => DataScopeService::getScopedAreas($request->user(), 'customers_all'),
            'filters' => [
                'search' => $request->search ?: '',
                'area_id' => $request->area_id ?: '',
                'package_id' => $request->package_id ?: '',
                'tab' => $activeTab,
                'payment_status' => $request->payment_status ?: '',
                'connection_status' => $request->connection_status ?: '',
                'period_month' => $selectedMonth,
                'period_year' => $selectedYear,
                'per_page' => $perPage,
            ],
            'stats' => $stats,
            'invoice_issue_date' => (int) \App\Models\Setting::forActiveCompany('invoice_issue_date', '1'),
            'currentPeriod' => [
                'month' => $selectedMonth,
                'year' => $selectedYear,
                'label' => (['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$selectedMonth] ?? '') . ' ' . $selectedYear,
            ],
        ]);
    }

    /**
     * Menu Khusus Data Pelanggan Gratis (Bebas Tagihan / Non-Invoice)
     */
    public function gratis(Request $request): Response
    {
        $baseQuery = Customer::query()
            ->where('service_status', 'gratis')
            ->excludeTerminatedAndPencabutan()
            ->notPureReseller()
            ->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_all_view_all'), function($q) {
                if (auth()->user()->can('customers_all_view_area')) {
                    $q->whereIn('area_id', auth()->user()->getAccessibleAreaIds());
                } else {
                    $q->where('sales_id', auth()->id());
                }
            });

        // Online sessions dual-source (RADIUS RadAcct + Live MikroTik RouterOS API)
        $liveData = $this->getLiveConnectionSessions();
        $onlineLookup = $liveData['lookup'] ?? [];
        $onlineUsernames = $liveData['usernames'] ?? [];

        // Filtered base query (sebelum connection_status dan status spesifik agar card & pill stats sinkron dengan filter pencarian / wilayah / paket)
        $filteredBaseQuery = (clone $baseQuery)
            ->when($request->filled('search'), function($q) use ($request) {
                $search = trim($request->search);
                $q->where(function($sq) use ($search) {
                    $sq->where('name', 'like', "%{$search}%")
                       ->orWhere('customer_code', 'like', "%{$search}%")
                       ->orWhere('phone', 'like', "%{$search}%")
                       ->orWhere('address', 'like', "%{$search}%")
                       ->orWhereHas('ont', fn($oq) => $oq->where('pppoe_user', 'like', "%{$search}%")->orWhere('hotspot_user', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('area_id') || $request->filled('area'), function ($q) use ($request) {
                $this->applyAreaFilter($q, $request->area_id ?: $request->area);
            })
            ->when($request->filled('package_id'), fn($q) => $q->where('package_id', $request->package_id))
            ->when($request->filled('access_mode') && $request->access_mode !== '', function($q) use ($request) {
                $mode = strtolower(trim($request->access_mode));
                $q->where(function($sq) use ($mode) {
                    $sq->whereHas('package', fn($pq) => $pq->where('access_mode', $mode))
                       ->orWhereHas('ont', function($oq) use ($mode) {
                           if ($mode === 'hotspot') {
                               $oq->whereIn('access_mode', ['hotspot', 'HOTSPOT', 'Hotspot', 'HOTSPOT/MEMBER', 'MEMBER'])
                                  ->orWhere('access_mode', 'LIKE', '%HOTSPOT%');
                           } elseif ($mode === 'static_ip' || $mode === 'static') {
                               $oq->whereIn('access_mode', ['static_ip', 'static', 'STATIC', 'Static'])
                                  ->orWhere('access_mode', 'LIKE', '%STATIC%');
                           } elseif ($mode === 'pppoe') {
                               $oq->whereIn('access_mode', ['pppoe', 'PPPOE', 'Pppoe'])
                                  ->orWhere('access_mode', 'LIKE', '%PPPOE%');
                           } else {
                               $oq->where('access_mode', $mode);
                           }
                       });
                });
            });

        // Evaluasi status online per pelanggan gratis (dukungan PPPoE, Hotspot, case-insensitive, realm-stripped, & MikroTik live)
        $filteredSnapshot = (clone $filteredBaseQuery)
            ->with(['package:id,speed_mbps,price', 'ont:id,customer_id,pppoe_user,hotspot_user'])
            ->get(['id', 'customer_code', 'status', 'package_id']);

        $onlineCustomerIds = [];
        foreach ($filteredSnapshot as $snap) {
            $candidates = array_filter([
                $snap->ont?->pppoe_user,
                $snap->ont?->hotspot_user,
                $snap->customer_code,
            ]);
            foreach ($candidates as $cand) {
                $key = mb_strtolower(trim((string) $cand));
                if ($key === '') continue;
                $noRealm = $this->stripRadiusRealm($key);
                $isMatched = isset($onlineLookup[$key]);
                if (!$isMatched && $noRealm !== '' && $noRealm !== $key && isset($onlineLookup[$noRealm])) {
                    $sessionUser = mb_strtolower(trim((string) ($onlineLookup[$noRealm]['username'] ?? '')));
                    $isMatched = ($sessionUser === $noRealm);
                }
                if ($isMatched) {
                    $onlineCustomerIds[] = $snap->id;
                    break;
                }
            }
        }
        $onlineIdSet = array_flip($onlineCustomerIds);

        $canViewNominal = $this->canViewCustomerNominal($request->user());

        // Statistik Ringkasan Cerdas (mengikuti filter yang sedang aktif)
        $totalGratis = $filteredSnapshot->count();
        $activeGratis = $filteredSnapshot->where('status', 'active')->count();
        $totalBandwidthMbps = $filteredSnapshot->sum(fn($c) => $c->package?->speed_mbps ?? 0);
        $totalCsrValue = $canViewNominal ? $filteredSnapshot->sum(fn($c) => $c->package?->price ?? 0) : null;
        $onlineGratis = count($onlineCustomerIds);
        $offlineGratis = max(0, $totalGratis - $onlineGratis);

        // Data Pelanggan Gratis dengan filter lanjutan (connection_status & status) & pagination
        $customers = (clone $filteredBaseQuery)
            ->with(['package', 'ont.odp', 'areaModel', 'user', 'sales'])
            ->when($request->filled('connection_status') && in_array($request->connection_status, ['online', 'offline']), function($q) use ($request, $onlineCustomerIds) {
                if ($request->connection_status === 'online') {
                    if (empty($onlineCustomerIds)) {
                        $q->whereRaw('0 = 1');
                    } else {
                        $q->whereIn('customers.id', $onlineCustomerIds);
                    }
                } elseif ($request->connection_status === 'offline') {
                    if (!empty($onlineCustomerIds)) {
                        $q->whereNotIn('customers.id', $onlineCustomerIds);
                    }
                }
            })
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->latest('id')
            ->paginate($request->per_page ?? 12)
            ->withQueryString();

        $customers->getCollection()->transform(function ($customer) use ($onlineIdSet, $canViewNominal) {
            $customer->setAttribute('is_online', isset($onlineIdSet[$customer->id]));
            if (!$canViewNominal) {
                $this->stripCustomerNominalAttributes($customer);
            }
            return $customer;
        });

        $gratisPackageCols = $canViewNominal
            ? ['id', 'name', 'speed_mbps', 'price', 'access_mode']
            : ['id', 'name', 'speed_mbps', 'access_mode'];

        return Inertia::render('Customers/Gratis', [
            'canViewNominal' => $canViewNominal,
            'customers' => $customers,
            'packages' => InternetPackage::active()->get($gratisPackageCols),
            'areas' => DataScopeService::getScopedAreas($request->user(), 'customers_all'),
            'filters' => [
                'search' => $request->search ?? '',
                'area_id' => $request->area_id ?? ($request->area ?? ''),
                'package_id' => $request->package_id ?? '',
                'status' => $request->status ?? '',
                'connection_status' => $request->connection_status ?? '',
                'access_mode' => $request->access_mode ?? '',
            ],
            'onlineUsernames' => $onlineUsernames,
            'stats' => [
                'total' => $totalGratis,
                'active' => $activeGratis,
                'online' => $onlineGratis,
                'offline' => $offlineGratis,
                'total_bandwidth' => $totalBandwidthMbps,
                'monthly_csr_value' => $totalCsrValue,
            ],
        ]);
    }

    /**
     * Menu Khusus Data Pelanggan Free Home (Voucher Rumahan ONT)
     */
    public function freeHome(Request $request): Response
    {
        $baseQuery = Customer::query()
            ->where('service_status', 'free_home')
            ->excludeTerminatedAndPencabutan()
            ->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_all_view_all'), function($q) {
                if (auth()->user()->can('customers_all_view_area')) {
                    $q->whereIn('area_id', auth()->user()->getAccessibleAreaIds());
                } else {
                    $q->where('sales_id', auth()->id());
                }
            });

        // Online sessions dari RADIUS (jika ada mac/ip voucher aktif atau pppoe)
        $onlineUsernames = (function() {
            try {
                return \App\Models\Radius\RadAcct::online()->fresh()->pluck('username')->toArray();
            } catch (\Exception $e) {
                return [];
            }
        })();

        // Filtered base query (mengikuti pencarian dan wilayah)
        $filteredBaseQuery = (clone $baseQuery)
            ->when($request->filled('search'), function($q) use ($request) {
                $search = trim($request->search);
                $q->where(function($sq) use ($search) {
                    $sq->where('name', 'like', "%{$search}%")
                       ->orWhere('customer_code', 'like', "%{$search}%")
                       ->orWhere('phone', 'like', "%{$search}%")
                       ->orWhere('address', 'like', "%{$search}%")
                       ->orWhereHas('ont', fn($oq) => $oq->where('serial_number', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('area_id') || $request->filled('area'), function ($q) use ($request) {
                $this->applyAreaFilter($q, $request->area_id ?: $request->area);
            });

        // Statistik Ringkasan Cerdas Free Home (mengikuti area & search yang dipilih)
        $totalFreeHome = (clone $filteredBaseQuery)->count();
        $activeFreeHome = (clone $filteredBaseQuery)->where('status', 'active')->count();
        $installedOnt = (clone $filteredBaseQuery)->has('ont')->count();
        $withOdp = (clone $filteredBaseQuery)->whereHas('ont', fn($q) => $q->whereNotNull('odp_id'))->count();
        $onlineFreeHome = !empty($onlineUsernames) ? (clone $filteredBaseQuery)->whereHas('ont', fn($q) => $q->whereIn('pppoe_user', $onlineUsernames)->orWhereIn('hotspot_user', $onlineUsernames))->count() : 0;

        // Data Pelanggan Free Home dengan filter lanjutan (status, has_ont, has_odp) & pagination
        $customers = (clone $filteredBaseQuery)
            ->with(['ont.odp.odc.olt', 'areaModel', 'user', 'sales'])
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('has_ont'), function ($q) use ($request) {
                if ($request->has_ont === 'yes') {
                    $q->has('ont');
                } else {
                    $q->doesntHave('ont');
                }
            })
            ->when($request->filled('has_odp'), function ($q) use ($request) {
                if ($request->has_odp === 'yes') {
                    $q->whereHas('ont', fn($oq) => $oq->whereNotNull('odp_id'));
                } else {
                    $q->where(function ($sub) {
                        $sub->doesntHave('ont')->orWhereHas('ont', fn($oq) => $oq->whereNull('odp_id'));
                    });
                }
            })
            ->latest('id')
            ->paginate($request->per_page ?? 12)
            ->withQueryString();

        $canViewNominal = $this->canViewCustomerNominal($request->user());
        if (!$canViewNominal) {
            $customers->getCollection()->each(fn ($c) => $this->stripCustomerNominalAttributes($c));
        }

        $freeHomePackageCols = $canViewNominal
            ? ['id', 'name', 'speed_mbps', 'price']
            : ['id', 'name', 'speed_mbps'];

        return Inertia::render('Customers/FreeHome', [
            'canViewNominal' => $canViewNominal,
            'customers' => $customers,
            'packages' => InternetPackage::active()->get($freeHomePackageCols),
            'areas' => DataScopeService::getScopedAreas($request->user(), 'customers_all'),
            'filters' => $request->only(['search', 'area_id', 'status', 'has_ont', 'has_odp']),
            'onlineUsernames' => $onlineUsernames,
            'stats' => [
                'total' => $totalFreeHome,
                'active' => $activeFreeHome,
                'installed_ont' => $installedOnt,
                'with_odp' => $withOdp,
                'online' => $onlineFreeHome,
            ],
        ]);
    }

    /**
     * Periksa apakah user memiliki hak akses untuk melihat nominal uang pada Data Pelanggan.
     */
    private function canViewCustomerNominal(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (!$user) {
            return false;
        }

        return method_exists($user, 'canViewCustomerNominal')
            ? $user->canViewCustomerNominal()
            : ($user->isAdmin() || $user->can('customers_field_nominal'));
    }

    /**
     * Hapus / samarkan atribut nominal uang pada Customer dan relasinya saat user tidak memiliki
     * izin `customers_field_nominal`, agar nominal tidak bocor melalui payload Inertia / DevTools.
     */
    private function stripCustomerNominalAttributes(Customer $customer): void
    {
        $customer->makeHidden(['base_amount', 'installation_fee']);
        $customer->setAttribute('base_amount', null);
        $customer->setAttribute('installation_fee', null);

        if (array_key_exists('total_unpaid_amount', $customer->getAttributes())) {
            $customer->makeHidden(['total_unpaid_amount']);
            $customer->setAttribute('total_unpaid_amount', null);
        }

        if ($customer->relationLoaded('package') && $customer->package) {
            $pkgClone = clone $customer->package;
            $pkgClone->makeHidden(['price', 'installation_fee', 'installation_fees_by_area']);
            $pkgClone->setAttribute('price', null);
            $customer->setRelation('package', $pkgClone);
        }

        if ($customer->relationLoaded('invoices') && $customer->invoices) {
            $customer->invoices->each(function ($inv) {
                $inv->makeHidden(['amount', 'total_amount', 'subtotal', 'tax_amount', 'discount_amount', 'total_paid', 'remaining']);
                $inv->setAttribute('amount', null);
                if ($inv->relationLoaded('payments') && $inv->payments) {
                    $inv->payments->each(function ($p) {
                        $p->makeHidden(['amount']);
                        $p->setAttribute('amount', null);
                    });
                }
            });
        }

        foreach (['clawbackCommission', 'clawbackSurveyCommission', 'clawbackMonthlyCommission'] as $rel) {
            if ($customer->relationLoaded($rel) && $customer->{$rel}) {
                $clone = clone $customer->{$rel};
                $clone->makeHidden(['amount']);
                $clone->setAttribute('amount', null);
                $customer->setRelation($rel, $clone);
            }
        }
    }

    /**
     * Hilangkan atribut harga / biaya pasang dari koleksi paket bila user tidak boleh melihat nominal uang.
     */
    private function sanitizePackagesCollection($packages, bool $canViewNominal)
    {
        if ($canViewNominal) {
            return $packages;
        }

        return $packages->map(function ($pkg) {
            $clone = clone $pkg;
            $clone->makeHidden(['price', 'installation_fee', 'installation_fees_by_area']);
            $clone->setAttribute('price', null);
            return $clone;
        });
    }

    /**
     * Pastikan pemanggil adalah staf internal yang berwenang (blokir pelanggan/reseller/afiliasi memanggil endpoint mutasi pelanggan).
     */
    private function authorizeCustomerStaffAction(Request $request, array $allowedPermissions = []): void
    {
        $user = $request->user() ?? auth()->user();
        if (!$user) {
            abort(403, 'Anda tidak memiliki akses untuk aksi ini.');
        }

        $roleLower = strtolower(trim((string) $user->role));
        $isAdmin = $user->isAdmin()
            || in_array($roleLower, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));
        if ($isAdmin) {
            return;
        }

        // Tolak portal non-staf (pelanggan, reseller, afiliasi) dan akun non-staf murni
        $loginPortal = $request->hasSession() ? (string) $request->session()->get('login_portal', '') : '';
        if (in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true) || in_array($roleLower, ['customer', 'reseller', 'affiliate', 'biller'], true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data pelanggan.');
        }

        if (!empty($allowedPermissions) && method_exists($user, 'can')) {
            foreach ($allowedPermissions as $perm) {
                if ($user->can($perm)) {
                    return;
                }
            }
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini pada data pelanggan.');
        }
    }

    /**
     * Cegah IDOR pada halaman detail & cetak pelanggan:
     * - Admin & staf berizin menu pelanggan diperbolehkan (kecuali sedang di portal eksternal)
     * - Sales/afiliator/mitra hanya boleh melihat booking miliknya sendiri (sales_id = user.id)
     * - Teknisi/surveyor hanya boleh melihat pelanggan yang ditugaskan kepadanya
     */
    private function authorizeCustomerReadAccess(Request $request, Customer $customer): void
    {
        $user = $request->user() ?? auth()->user();
        if (!$user) {
            abort(403, 'Anda tidak memiliki akses ke data pelanggan ini.');
        }

        $roleLower = strtolower(trim((string) $user->role));
        $loginPortal = $request->hasSession() ? (string) $request->session()->get('login_portal', '') : '';

        $isAdmin = $user->isAdmin()
            || in_array($roleLower, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));
        if ($isAdmin && !in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)) {
            return;
        }

        if ((int) $customer->user_id === (int) $user->id || (int) $customer->sales_id === (int) $user->id) {
            return;
        }

        if (in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
            || in_array($roleLower, ['customer', 'pelanggan', 'reseller', 'biller', 'affiliate', 'sales'], true)) {
            abort(403, 'Anda tidak memiliki akses untuk melihat data pelanggan ini.');
        }

        $readPermissions = [
            'menu_customers_all', 'menu_customers_active', 'menu_customers_booking',
            'menu_customers_survey', 'menu_customers_installed', 'menu_customers_isolir',
            'menu_customers_terminated', 'customers_all_view_all', 'customers_all_view_area',
            'customers_booking_view', 'customers_booking_print',
        ];
        if (method_exists($user, 'can')) {
            foreach ($readPermissions as $perm) {
                if ($user->can($perm)) {
                    return;
                }
            }
        }

        $isAssignedTech = $customer->technicianSchedules()->where('technician_id', $user->id)->exists()
            || $customer->surveys()->where('surveyor_id', $user->id)->exists();
        if ($isAssignedTech) {
            return;
        }

        abort(403, 'Anda tidak memiliki akses untuk melihat data pelanggan ini.');
    }

    /**
     * Beralih Status Layanan (Berbayar <-> Gratis <-> Free Home)
     */
    public function toggleServiceStatus(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_edit', 'menu_customers_all', 'menu_customers_active']);

        $validated = $request->validate([
            'service_status' => 'required|in:berbayar,gratis,free_home',
            'package_id' => 'nullable|exists:internet_packages,id',
            'base_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $oldStatus = $customer->service_status;
        $newStatus = $validated['service_status'];

        DB::transaction(function() use ($customer, $newStatus, $validated, $oldStatus) {
            $updateData = [
                'service_status' => $newStatus,
            ];

            if ($newStatus === 'gratis') {
                $updateData['base_amount'] = 0;
                // Lepas isolir otomatis jika pelanggan diubah menjadi gratis (kecuali sedang cuti berjangka)
                if ($customer->status === 'suspended' && !$customer->suspend_end) {
                    $updateData['status'] = 'active';
                    $updateData['suspend_start'] = null;
                    $updateData['billing_isolated_at'] = null;
                    $updateData['billing_isolation_pending'] = false;
                }
                // Bersihkan tagihan berjalan yang belum lunas jika diubah ke gratis (jangan hapus kasbon reseller)
                \App\Models\Invoice::where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->delete();
            } elseif ($newStatus === 'free_home') {
                $updateData['base_amount'] = 0;
                $updateData['package_id'] = null;
                if ($customer->status === 'suspended' && !$customer->suspend_end) {
                    $updateData['status'] = 'active';
                    $updateData['suspend_start'] = null;
                    $updateData['billing_isolated_at'] = null;
                    $updateData['billing_isolation_pending'] = false;
                }
                // Bersihkan tagihan berjalan yang belum lunas jika diubah ke free home (jangan hapus kasbon reseller)
                \App\Models\Invoice::where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->delete();
            } else {
                // Berbayar: jika ada paket dipilih
                if (!empty($validated['package_id'])) {
                    $pkg = InternetPackage::find($validated['package_id']);
                    $updateData['package_id'] = $pkg?->id;
                    $updateData['base_amount'] = !empty($validated['base_amount']) && $validated['base_amount'] > 0 
                        ? $validated['base_amount'] 
                        : ($pkg?->price ?? 0);
                } else {
                    $updateData['base_amount'] = !empty($validated['base_amount']) && $validated['base_amount'] > 0 
                        ? $validated['base_amount'] 
                        : ($customer->package?->price ?? 0);
                }
            }

            if (!empty($validated['notes'])) {
                $statusLabel = match($newStatus) {
                    'free_home' => 'Free Home (Voucher Rumahan ONT)',
                    'gratis' => 'Gratis (Non-Invoice)',
                    default => 'Berbayar'
                };
                $updateData['notes'] = ($customer->notes ? $customer->notes . "\n" : '') . "[" . now()->format('d/m/Y H:i') . "] Status layanan diubah ke {$statusLabel}: " . $validated['notes'];
            }

            $customer->update($updateData);

            \App\Models\AuditLog::createLog('Update Service Status', $customer, ['service_status' => $oldStatus], ['service_status' => $newStatus], 'Mengubah status layanan ke ' . ucfirst($newStatus));
        });

        // Pastikan profil RADIUS ikut tersinkron (mencegah pelanggan gratis/berbayar nyangkut di grup isolir)
        $freshCustomer = $customer->fresh(['ont', 'onts', 'package']);
        if ($freshCustomer) {
            app(\App\Services\RadiusService::class)->guard(function ($r) use ($freshCustomer) {
                $r->syncCustomer($freshCustomer);
                foreach (array_keys($r->customerAccounts($freshCustomer)) as $username) {
                    $r->disconnect($username);
                }
            });
        }

        $msg = match($newStatus) {
            'free_home' => "Pelanggan {$customer->name} berhasil diubah menjadi Layanan Free Home (Voucher Rumahan ONT).",
            'gratis' => "Pelanggan {$customer->name} berhasil diubah menjadi Pelanggan Gratis (Bebas Tagihan).",
            default => "Pelanggan {$customer->name} berhasil diubah menjadi Pelanggan Berbayar."
        };

        return back()->with('success', $msg);
    }

    /**
     * Halaman Data Booking (status = booking)
     */
    public function booking(Request $request): Response
    {
        $query = Customer::booking();
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($query, 'customers.id', null, 'booking');

        $query->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_booking_view_all'), function($q) {
                if (auth()->user()->can('customers_booking_view_area')) {
                    $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                    $q->where(function($sub) use ($accessibleAreas) {
                        $sub->whereIn('area_id', $accessibleAreas)
                            ->orWhere('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', fn($ts) => $ts->where('technician_id', auth()->id()))
                            ->orWhereHas('surveys', fn($sq) => $sq->where('surveyor_id', auth()->id()));
                    });
                } else {
                    $q->where(function($sub) {
                        $sub->where('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', fn($ts) => $ts->where('technician_id', auth()->id()))
                            ->orWhereHas('surveys', fn($sq) => $sq->where('surveyor_id', auth()->id()));
                    });
                }
            })
            ->when($request->date, function ($q, $date) {
                $q->whereRaw('DATE(COALESCE(registration_date, created_at)) = ?', [$date]);
            })
            ->when($request->area || $request->area_id, fn($q) => $this->applyAreaFilter($q, $request->area_id ?: $request->area))
            ->when($request->status, function ($q, $status) use ($request) {
                $q->where('status', $status);
            })
            ->search($request->search);

        $tab = $request->input('tab', 'regular');
        $isReseller = ($tab === 'reseller');

        // Calculate statistics based on regular vs reseller (1x query agregasi per kategori)
        $bAggRegular = (clone $query)->notPureReseller()->selectRaw("
            COUNT(*) as total_all,
            COALESCE(SUM(CASE WHEN status = 'booking' THEN 1 ELSE 0 END), 0) as baru_all,
            COALESCE(SUM(CASE WHEN status = 'survey' THEN 1 ELSE 0 END), 0) as survey_all
        ")->first();

        $bAggReseller = (clone $query)->where('is_reseller', true)->selectRaw("
            COUNT(*) as total_all,
            COALESCE(SUM(CASE WHEN status = 'booking' THEN 1 ELSE 0 END), 0) as baru_all,
            COALESCE(SUM(CASE WHEN status = 'survey' THEN 1 ELSE 0 END), 0) as survey_all
        ")->first();

        $activeAgg = $isReseller ? $bAggReseller : $bAggRegular;
        $stats = [
            'total' => (int) ($activeAgg->total_all ?? 0),
            'baru' => (int) ($activeAgg->baru_all ?? 0),
            'disurvey' => (int) ($activeAgg->survey_all ?? 0),
            'regular' => (int) ($bAggRegular->total_all ?? 0),
            'reseller' => (int) ($bAggReseller->total_all ?? 0),
        ];

        $customers = (clone $query)
            ->when($isReseller, function ($q) {
                $q->where('is_reseller', true);
            }, function ($q) {
                $q->notPureReseller();
            })
            ->with(['package', 'sales.employee'])
            ->orderByRaw('COALESCE(registration_date, created_at) DESC, id DESC')
            ->paginate(15)
            ->withQueryString();

        $resolveCsOfficers = function () {
            static $memo = null;
            if ($memo !== null) return $memo;
            $today = now()->toDateString();
            $currentTime = now()->format('H:i');

            $csOfficers = User::forAssignment()
                ->where(function ($q) {
                    $q->where('role', 'cs')
                        ->orWhere('role', 'like', '%cs%')
                        ->orWhere('role', 'like', '%customer%')
                        ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'like', '%cs%'))
                        ->orWhereHas('employee', function ($eq) {
                            $eq->where('position', 'like', '%cs%')
                                ->orWhere('position', 'like', '%customer%');
                        });
                })
                ->with(['employee.schedules' => function ($sq) use ($today) {
                    $sq->whereDate('date', $today)->with('shift');
                }])
                ->get(['id', 'name', 'phone', 'email', 'role', 'is_on_duty'])
                ->map(function ($u) use ($currentTime) {
                    $todaySched = $u->employee?->schedules?->first();
                    $shift = $todaySched?->shift;
                    $isOff = !$todaySched || in_array(strtolower((string) $todaySched->status), ['off', 'libur', 'cuti', 'izin', 'sakit']) || ($shift && (stripos($shift->name, 'libur') !== false || stripos($shift->name, 'off') !== false));

                    $isCurrentShift = false;
                    if ($shift && !$isOff && $shift->start_time && $shift->end_time) {
                        $start = substr($shift->start_time, 0, 5);
                        $end = substr($shift->end_time, 0, 5);
                        if ($start <= $end) {
                            $isCurrentShift = ($currentTime >= $start && $currentTime <= $end);
                        } else {
                            $isCurrentShift = ($currentTime >= $start || $currentTime <= $end);
                        }
                    }

                    $phone = $u->phone ?: ($u->employee?->phone ?: '');

                    return [
                        'id' => $u->id,
                        'name' => $u->name,
                        'phone' => $phone,
                        'email' => $u->email,
                        'role' => $u->employee?->position ?: ($u->role ?: 'CS'),
                        'is_on_duty' => (bool) ($u->is_on_duty || (!$isOff && $todaySched)),
                        'is_scheduled_today' => (bool) (!$isOff && $todaySched),
                        'is_current_shift' => (bool) $isCurrentShift,
                        'shift_name' => $shift?->name ?: ($isOff ? 'Libur / Off' : '-'),
                        'shift_time' => $shift?->formatted_time ?: '',
                        'schedule_status' => $todaySched?->status ?: 'off',
                    ];
                })
                ->filter(fn ($item) => !empty($item['phone']))
                ->values();

            if ($csOfficers->isEmpty()) {
                $csOfficers = User::forAssignment()
                    ->where(function ($q) {
                        $q->where('role', 'cs')
                            ->orWhere('role', 'like', '%cs%')
                            ->orWhere('role', 'admin');
                    })
                    ->get(['id', 'name', 'phone', 'email', 'role', 'is_on_duty'])
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'phone' => $u->phone ?: '',
                        'email' => $u->email,
                        'role' => $u->role ?: 'CS',
                        'is_on_duty' => (bool) $u->is_on_duty,
                        'is_scheduled_today' => false,
                        'is_current_shift' => false,
                        'shift_name' => '-',
                        'shift_time' => '',
                        'schedule_status' => 'standby',
                    ])
                    ->filter(fn ($item) => !empty($item['phone']))
                    ->values();
            }

            return $memo = $csOfficers;
        };

        return Inertia::render('Customers/Booking', [
            'customers' => $customers,
            'areas' => fn () => \App\Models\Area::orderBy('name')->pluck('name')->all(),
            'area_coverage' => fn () => \App\Models\Area::orderBy('name')->get(['id', 'name', 'description', 'address', 'coverage_villages'])->map(fn($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'description' => $a->description,
                'address' => $a->address,
                'coverage_villages' => $a->coverage_villages,
                'villages' => $a->coverage_villages_list,
            ]),
            'stats' => $stats,
            'technicians' => fn () => $resolveCsOfficers(),
            'cs_officers' => fn () => $resolveCsOfficers(),
            'filters' => array_merge(['tab' => $tab], $request->only(['search', 'date', 'area', 'area_id', 'status', 'tab'])),
        ]);
    }

    public function canceled(Request $request): Response
    {
        $query = Customer::where('status', 'canceled')
            ->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_booking_view_all'), function($q) {
                if (auth()->user()->can('customers_booking_view_area')) {
                    $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                    $q->where(function($sub) use ($accessibleAreas) {
                        $sub->whereIn('area_id', $accessibleAreas)
                            ->orWhere('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', fn($ts) => $ts->where('technician_id', auth()->id()))
                            ->orWhereHas('surveys', fn($sq) => $sq->where('surveyor_id', auth()->id()));
                    });
                } else {
                    $q->where(function($sub) {
                        $sub->where('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', fn($ts) => $ts->where('technician_id', auth()->id()))
                            ->orWhereHas('surveys', fn($sq) => $sq->where('surveyor_id', auth()->id()));
                    });
                }
            })
            ->when($request->search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            });

        $customers = (clone $query)
            ->with(['package', 'sales', 'areaModel', 'user', 'surveys.odp'])
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total' => (clone $query)->count(),
        ];

        return Inertia::render('Customers/Canceled', [
            'customers' => $customers,
            'stats' => $stats,
            'filters' => $request->only(['search']),
        ]);
    }

    /**
     * Halaman Survey (status = survey)
     */
    public function survey(Request $request): Response
    {
        $tab = $request->tab ?? 'semua';
        
        $baseQuery = Customer::survey();
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($baseQuery, 'customers.id', null, 'survey');

        $baseQuery->with(['package', 'surveys.odp', 'surveys.surveyor', 'technicianSchedules' => function ($q) {
                $q->where('type', 'survey')->with('technician');
            }])
            ->when(auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_survey_view_all'), function($q) {
                if (auth()->user()->can('customers_survey_view_area')) {
                    $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                    $q->where(function($sub) use ($accessibleAreas) {
                        $sub->whereIn('area_id', $accessibleAreas)
                            ->orWhereHas('technicianSchedules', function($sq) {
                                $sq->where('technician_id', auth()->id())->where('type', 'survey');
                            })
                            ->orWhereHas('surveys', function($sq) {
                                $sq->where('surveyor_id', auth()->id());
                            })
                            ->orWhere('sales_id', auth()->id());
                    });
                } elseif (auth()->user()->can('customers_survey_view_assigned') || auth()->user()->hasAnyRole(['teknisi', 'teknisi-2'])) {
                    $q->where(function($sub) {
                        $sub->whereHas('technicianSchedules', function($sq) {
                            $sq->where('technician_id', auth()->id())->where('type', 'survey');
                        })
                        ->orWhereHas('surveys', function($sq) {
                            $sq->where('surveyor_id', auth()->id());
                        });
                    });
                } else {
                    $q->where(function($sub) {
                        $sub->where('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', function($sq) {
                                $sq->where('technician_id', auth()->id())->where('type', 'survey');
                            })
                            ->orWhereHas('surveys', function($sq) {
                                $sq->where('surveyor_id', auth()->id());
                            });
                    });
                }
            })
            ->when($request->technician_id, function ($q, $techId) {
                $q->where(function ($sub) use ($techId) {
                    $sub->whereHas('technicianSchedules', function ($sq) use ($techId) {
                        $sq->where('technician_id', $techId)->where('type', 'survey');
                    })->orWhereHas('surveys', function ($sq) use ($techId) {
                        $sq->where('surveyor_id', $techId);
                    });
                });
            })
            ->when($request->date, function ($q, $date) {
                $q->where(function($sub) use ($date) {
                    $sub->whereRaw('DATE(COALESCE(registration_date, created_at)) = ?', [$date])
                        ->orWhereHas('technicianSchedules', function($sq) use ($date) {
                            $sq->whereDate('scheduled_date', $date)->where('type', 'survey');
                        })
                        ->orWhereHas('surveys', function($sq) use ($date) {
                            $sq->whereDate('created_at', $date);
                        });
                });
            })
            ->when($request->area || $request->area_id, fn($q) => $this->applyAreaFilter($q, $request->area_id ?: $request->area))
            ->search($request->search);

        // Calculate statistics based on the base query (pisahkan reguler/hybrid internet vs khusus reseller)
        $stats = [
            'total' => (clone $baseQuery)->notPureReseller()->count(),
            'jadwalkan' => (clone $baseQuery)->notPureReseller()->where('status', 'survey')->doesntHave('surveys')->whereDoesntHave('technicianSchedules', fn($q) => $q->where('type', 'survey'))->count(),
            'laporan' => (clone $baseQuery)->notPureReseller()->where('status', 'survey')->doesntHave('surveys')->whereHas('technicianSchedules', fn($q) => $q->where('type', 'survey'))->count(),
            'ready' => (clone $baseQuery)->notPureReseller()->where('status', 'survey')->whereHas('surveys', function ($sq) {
                $sq->where('feasibility', 'feasible');
            })->count(),
            'unfeasible' => (clone $baseQuery)->notPureReseller()->whereHas('surveys', function ($sq) {
                $sq->where('feasibility', 'not_feasible');
            })->count(),
            'reseller' => (clone $baseQuery)->where('is_reseller', true)->count(),
        ];

        $customers = (clone $baseQuery)
            ->when($tab === 'reseller', function ($q) {
                $q->where('is_reseller', true);
            }, function ($q) use ($tab) {
                $q->notPureReseller();
                $q->when($tab === 'jadwalkan', function ($sq) {
                    $sq->where('status', 'survey')->doesntHave('surveys')->whereDoesntHave('technicianSchedules', fn($ts) => $ts->where('type', 'survey'));
                })
                ->when($tab === 'laporan', function ($sq) {
                    $sq->where('status', 'survey')->doesntHave('surveys')->whereHas('technicianSchedules', fn($ts) => $ts->where('type', 'survey'));
                })
                ->when($tab === 'ready', function ($sq) {
                    $sq->where('status', 'survey')->whereHas('surveys', function ($ts) {
                        $ts->where('feasibility', 'feasible');
                    });
                })
                ->when($tab === 'unfeasible', function ($sq) {
                    $sq->whereHas('surveys', function ($ts) {
                        $ts->where('feasibility', 'not_feasible');
                    });
                });
            })
            ->orderByRaw('COALESCE(registration_date, created_at) DESC, id DESC')
            ->paginate(15)
            ->withQueryString();

        // Auto-heal ghost ports dibatasi maksimal 1x per 2 menit agar klik filter tetap instan
        if (\Illuminate\Support\Facades\Cache::add('survey_odp_ports_autoheal_lock', 1, 120)) {
            try {
                $hasReserved = \App\Models\OdpPort::where('status', 'reserved')->exists();
                if ($hasReserved) {
                    $ghostReservedIds = \App\Models\OdpPort::where('status', 'reserved')
                        ->whereNotExists(function ($query) {
                            $query->select(\Illuminate\Support\Facades\DB::raw(1))
                                ->from('surveys')
                                ->join('customers', 'surveys.customer_id', '=', 'customers.id')
                                ->whereColumn('surveys.odp_id', 'odp_ports.odp_id')
                                ->whereColumn('surveys.port_number', 'odp_ports.port_number')
                                ->whereIn('customers.status', ['survey', 'installing']);
                        })
                        ->pluck('id');

                    if ($ghostReservedIds->isNotEmpty()) {
                        \App\Models\OdpPort::whereIn('id', $ghostReservedIds)->update(['status' => 'available']);
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::surveyIndex] Auto-heal reserved ports skipped: ' . $e->getMessage());
            }

            try {
                $ghostUsedIds = \App\Models\OdpPort::where('status', 'used')
                    ->whereNotExists(function ($query) {
                        $query->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('onts')
                            ->whereColumn('onts.odp_id', 'odp_ports.odp_id')
                            ->whereColumn('onts.port_number', 'odp_ports.port_number')
                            ->whereNotNull('onts.customer_id')
                            ->where('onts.status', '!=', 'inactive');
                    })
                    ->limit(20)
                    ->pluck('id');

                if ($ghostUsedIds->isNotEmpty()) {
                    \App\Models\OdpPort::whereIn('id', $ghostUsedIds)->update(['status' => 'available']);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::surveyIndex] Auto-heal used ports skipped: ' . $e->getMessage());
            }
        }

        $openCustomer = null;
        if ($request->filled('open_report')) {
            $openCustomerQuery = Customer::with(['package', 'surveys.odp', 'surveys.surveyor', 'technicianSchedules' => function ($q) {
                $q->where('type', 'survey')->with('technician');
            }]);
            if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_survey_view_all')) {
                if (auth()->user()->can('customers_survey_view_area')) {
                    $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                    $openCustomerQuery->where(function($sub) use ($accessibleAreas) {
                        $sub->whereIn('area_id', $accessibleAreas)
                            ->orWhereHas('technicianSchedules', function($sq) {
                                $sq->where('technician_id', auth()->id())->where('type', 'survey');
                            })
                            ->orWhereHas('surveys', function($sq) {
                                $sq->where('surveyor_id', auth()->id());
                            });
                    });
                } elseif (auth()->user()->can('customers_survey_view_assigned') || auth()->user()->hasAnyRole(['teknisi', 'teknisi-2'])) {
                    $openCustomerQuery->where(function($sub) {
                        $sub->whereHas('technicianSchedules', function($sq) {
                            $sq->where('technician_id', auth()->id())->where('type', 'survey');
                        })
                        ->orWhereHas('surveys', function($sq) {
                            $sq->where('surveyor_id', auth()->id());
                        });
                    });
                }
            }
            $openCustomer = $openCustomerQuery->find($request->open_report);
        }

        $companyKey = session('active_company_id') ?: (auth()->user()?->company_id ?: 'default');

        return Inertia::render('Customers/Survey', [
            'customers' => $customers,
            // Full ODPs must remain visible when editing the customer's own occupied port — select lean columns + cache 60s.
            'availableOdps' => fn () => \Illuminate\Support\Facades\Cache::remember("survey_available_odps_v1_c{$companyKey}", 60, function () {
                return Odp::whereIn('status', ['active', 'full'])
                    ->select('id', 'name', 'odc_id', 'area_id', 'total_ports', 'used_ports', 'status', 'latitude', 'longitude')
                    ->with([
                        'odc:id,name,olt_id,area_id',
                        'odc.olt:id,name',
                        'odc.area:id,name',
                        'area:id,name',
                        'ports:id,odp_id,port_number,status',
                    ])
                    ->orderBy('name')
                    ->get()
                    ->toArray();
            }),
            'technicians' => fn () => \Illuminate\Support\Facades\Cache::remember("survey_technicians_v1_c{$companyKey}", 60, function () {
                return User::forAssignment()
                    ->with('employee:id,email,name,position,area_id')
                    ->orderBy('name')
                    ->get(['id', 'name', 'phone', 'email', 'role'])
                    ->toArray();
            }),
            'areas' => fn () => \Illuminate\Support\Facades\Cache::remember("survey_areas_v1_c{$companyKey}", 120, function () {
                return \App\Models\Area::orderBy('name')->pluck('name')->all();
            }),
            'stats' => $stats,
            'filters' => $request->only(['search', 'tab', 'technician_id', 'date', 'area', 'open_report']),
            'openCustomer' => $openCustomer,
        ]);
    }

    /**
     * Halaman Instalasi (Jadwal, Lapor, Audit)
     */
    public function installed(Request $request): Response
    {
        $baseQuery = Customer::whereIn('status', ['installing', 'active']);
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($baseQuery, 'customers.id', null, 'installed');
        
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_installed_view_all')) {
            if (auth()->user()->can('customers_installed_view_area')) {
                $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                $baseQuery->where(function($sub) use ($accessibleAreas) {
                    $sub->whereIn('area_id', $accessibleAreas)
                        ->orWhereHas('technicianSchedules', function ($sq) {
                            $sq->where('technician_id', auth()->id())->where('type', 'installation');
                        })
                        ->orWhere('sales_id', auth()->id());
                });
            } elseif (auth()->user()->can('customers_installed_view_assigned') || auth()->user()->hasAnyRole(['teknisi', 'teknisi-2'])) {
                $baseQuery->whereHas('technicianSchedules', function ($sq) {
                    $sq->where('technician_id', auth()->id())->where('type', 'installation');
                });
            } else {
                $baseQuery->where(function($q) {
                    $q->where('sales_id', auth()->id())
                      ->orWhereHas('technicianSchedules', function ($sq) {
                          $sq->where('technician_id', auth()->id())->where('type', 'installation');
                      });
                });
            }
        }
        
        $filteredBaseQuery = clone $baseQuery;
        if ($request->area || $request->area_id) {
            $this->applyAreaFilter($filteredBaseQuery, $request->area_id ?: $request->area);
        }
        if ($request->technician_id) {
            $techId = $request->technician_id;
            $filteredBaseQuery->whereHas('technicianSchedules', function($sq) use ($techId) {
                $sq->where('technician_id', $techId)->where('type', 'installation');
            });
        }
        $instDateFrom = $request->input('date_from') ?: $request->input('start_date');
        $instDateTo = $request->input('date_to') ?: $request->input('end_date');
        if ($instDateFrom && $instDateTo && $instDateFrom > $instDateTo) {
            [$instDateFrom, $instDateTo] = [$instDateTo, $instDateFrom];
        }
        if ($instDateFrom) {
            $filteredBaseQuery->where(function($sub) use ($instDateFrom) {
                $sub->whereHas('technicianSchedules', function($ts) use ($instDateFrom) {
                    $ts->whereDate('scheduled_date', '>=', $instDateFrom)->where('type', 'installation');
                })
                ->orWhere(function($fb) use ($instDateFrom) {
                    $fb->whereDoesntHave('technicianSchedules', function($ts) {
                        $ts->where('type', 'installation');
                    })->whereRaw('DATE(COALESCE(registration_date, created_at)) >= ?', [$instDateFrom]);
                });
            });
        }
        if ($instDateTo) {
            $filteredBaseQuery->where(function($sub) use ($instDateTo) {
                $sub->whereHas('technicianSchedules', function($ts) use ($instDateTo) {
                    $ts->whereDate('scheduled_date', '<=', $instDateTo)->where('type', 'installation');
                })
                ->orWhere(function($fb) use ($instDateTo) {
                    $fb->whereDoesntHave('technicianSchedules', function($ts) {
                        $ts->where('type', 'installation');
                    })->whereRaw('DATE(COALESCE(registration_date, created_at)) <= ?', [$instDateTo]);
                });
            });
        }
        if ($request->search) {
            $filteredBaseQuery->search($request->search);
        }

        $stats = [
            'dalam_proses' => (clone $filteredBaseQuery)->notPureReseller()
                ->where('status', 'installing')
                ->where(function($q) {
                    $q->where('is_audited', false)->orWhereNull('is_audited');
                })->count(),
            'semua' => (clone $filteredBaseQuery)->notPureReseller()->count(),
            'jadwal_pasang' => (clone $filteredBaseQuery)->notPureReseller()
                ->where('status', 'installing')
                ->whereDoesntHave('technicianSchedules', fn($q) => $q->where('type', 'installation')->where('status', '!=', 'cancelled'))->count(),
            'laporan_pasang' => (clone $filteredBaseQuery)->notPureReseller()
                ->where('status', 'installing')
                ->whereHas('technicianSchedules', function($q) {
                    $q->where('type', 'installation')->whereIn('status', ['scheduled', 'on_the_way', 'working']);
                })->count(),
            'audit' => (clone $filteredBaseQuery)->notPureReseller()
                ->where('status', 'installing')
                ->where('is_audited', false)
                ->whereDoesntHave('technicianSchedules', function($q) {
                    $q->where('type', 'installation')->whereIn('status', ['scheduled', 'on_the_way', 'working']);
                })
                ->whereHas('ont', function ($q) {
                    $q->whereNotNull('rx_power');
                })->count(),
            'selesai_instalasi' => (clone $filteredBaseQuery)->notPureReseller()
                ->where(function($q) {
                    $q->where('status', 'installing')->where('is_audited', true)
                      ->orWhere('status', 'active');
                })
                ->count(),
            'reseller' => (clone $filteredBaseQuery)->where('is_reseller', true)->count(),
        ];

        $customerQuery = clone $filteredBaseQuery;
        
        $currentTab = $request->tab;
        
        if ($currentTab === 'reseller') {
            $customerQuery->where('is_reseller', true);
        } elseif ($currentTab === 'semua' || $currentTab === 'all') {
            $customerQuery->notPureReseller();
        } else {
            $customerQuery->notPureReseller();
            if ($currentTab) {
                if ($currentTab === 'jadwal_pasang') {
                    $customerQuery->where('status', 'installing')->whereDoesntHave('technicianSchedules', fn($q) => $q->where('type', 'installation')->where('status', '!=', 'cancelled'));
                } elseif ($currentTab === 'laporan_pasang') {
                    $customerQuery->where('status', 'installing')->whereHas('technicianSchedules', function($q) {
                        $q->where('type', 'installation')->whereIn('status', ['scheduled', 'on_the_way', 'working']);
                    });
                } elseif ($currentTab === 'audit') {
                    $customerQuery->where('status', 'installing')->where('is_audited', false)->whereDoesntHave('technicianSchedules', function($q) {
                        $q->where('type', 'installation')->whereIn('status', ['scheduled', 'on_the_way', 'working']);
                    })->whereHas('ont', function ($q) {
                            $q->whereNotNull('rx_power');
                        });
                } elseif ($currentTab === 'selesai_instalasi') {
                    $customerQuery->where(function($q) {
                        $q->where('status', 'installing')->where('is_audited', true)
                          ->orWhere('status', 'active');
                    });
                } elseif ($currentTab === 'dalam_proses') {
                    $customerQuery->where('status', 'installing')
                        ->where(function($q) {
                            $q->where('is_audited', false)->orWhereNull('is_audited');
                        });
                }
            } else {
                // DEFAULT: jangan selalu tampilkan progress yang sudah selesai!
                // Tampilkan hanya pelanggan yang masih dalam proses instalasi aktif
                if (!$request->filled('search')) {
                    $customerQuery->where('status', 'installing')
                        ->where(function($q) {
                            $q->where('is_audited', false)->orWhereNull('is_audited');
                        });
                }
            }
        }

        $customers = $customerQuery
            ->with(['package', 'surveys.odp', 'ont.odp.odc.olt', 'sales.employee', 'technicianSchedules' => function ($q) {
                $q->where('type', 'installation')->with('technician.employee');
            }])
            ->orderByRaw('COALESCE(registration_date, created_at) DESC, id DESC')
            ->paginate(15)
            ->withQueryString();

        $canViewNominal = $this->canViewCustomerNominal($request->user());
        if (!$canViewNominal) {
            $customers->getCollection()->each(fn ($c) => $this->stripCustomerNominalAttributes($c));
        }

        return Inertia::render('Customers/Installed', [
            'canViewNominal' => $canViewNominal,
            'customers' => $customers,
            'technicians' => fn () => User::forAssignment()
                ->with('employee')
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'email', 'role']),
            'availableOnts' => fn () => \App\Models\Ont::availableForAssignment()->get(['id', 'ont_id', 'serial_number', 'brand', 'model', 'status', 'area_id']),
            'materials' => Inertia::lazy(fn () => \App\Models\Material::with('stocks')
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->orderBy('name')
                ->get()),
            'materialTransactions' => Inertia::lazy(fn () => \App\Models\MaterialTransaction::where('type', 'in')
                ->with('items.material.stocks')
                ->latest()
                ->limit(100)
                ->get()),
            'packages' => fn () => $this->sanitizePackagesCollection(\App\Models\InternetPackage::active()->get(), $canViewNominal),
            'areas' => fn () => \App\Models\Area::orderBy('name')->get(['id', 'name']),
            'stats' => $stats,
            'filters' => array_merge(['tab' => $currentTab ?: ''], $request->only(['search', 'tab', 'date_from', 'date_to', 'area', 'area_id', 'technician_id'])),
            'networkConfig' => fn () => (function () {
                $company = \App\Models\Company::resolveActiveCompany();
                $hasNet = !$company || $company->is_holding || $company->hasModule('network') || $company->hasModule('network_data') || $company->hasModule('radar_tikor');
                return [
                    'has_network_module' => $hasNet,
                    'psb_survey_required' => !$company || $company->hasFeature('psb_survey_required'),
                    'psb_install_enabled' => !$company || $company->hasFeature('psb_install_enabled'),
                    'ftth_required' => !$company || $company->hasFeature('ftth_required'),
                    'material_tracking_enabled' => !$company || $company->hasFeature('material_tracking_enabled'),
                    'network_data_enabled' => !$company || $company->hasFeature('network_data_enabled'),
                    'fee_installation_enabled' => !$company || $company->hasFeature('fee_installation_enabled'),
                ];
            })(),
            'taxSettings' => fn () => [
                'tax_ppn' => \App\Models\Setting::forActiveCompany('tax_ppn', '0'),
                'tax_bhp' => \App\Models\Setting::forActiveCompany('tax_bhp', '0'),
                'tax_uso' => \App\Models\Setting::forActiveCompany('tax_uso', '0'),
            ],
        ]);
    }

    /**
     * Halaman Aktivasi
     */
    public function activation(Request $request): Response
    {
        $applyAreaScope = function ($query) {
            if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_activation_view_all')) {
                if (auth()->user()->can('customers_activation_view_area')) {
                    $accessibleAreas = auth()->user()->getAccessibleAreaIds();
                    $query->where(function($sub) use ($accessibleAreas) {
                        $sub->whereIn('area_id', $accessibleAreas)
                            ->orWhere('sales_id', auth()->id())
                            ->orWhereHas('technicianSchedules', function ($sq) {
                                $sq->where('technician_id', auth()->id());
                            });
                    });
                } else {
                    $query->where(function($q) {
                        $q->where('sales_id', auth()->id())
                          ->orWhereHas('technicianSchedules', function ($sq) {
                              $sq->where('technician_id', auth()->id())->where('type', 'installation');
                          });
                    });
                }
            }
        };

        $dateFrom = $request->input('date_from') ?: $request->input('start_date');
        $dateTo = $request->input('date_to') ?: $request->input('end_date');
        if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $activeCompany = \App\Models\Company::resolveActiveCompany();
        $psbSurveyRequired = !$activeCompany || $activeCompany->hasFeature('psb_survey_required');

        // 1. Antrean Menunggu Aktivasi Reguler
        // Jika alur wajib survey/instalasi aktif -> tunggu installing + audited; jika dimatikan -> booking/survey/installing siap langsung diaktivasi
        $waitingQuery = Customer::query()
            ->excludeTerminatedAndPencabutan()
            ->where(function ($q) use ($psbSurveyRequired) {
                if ($psbSurveyRequired) {
                    $q->where('status', 'installing')->where('is_audited', true);
                } else {
                    $q->whereIn('status', ['booking', 'survey', 'installing']);
                }
            })
            ->notPureReseller();
        $applyAreaScope($waitingQuery);
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($waitingQuery, 'customers.id', null, 'activation');

        // 2. Riwayat Aktivasi Reguler (pelanggan yang sudah diaktivasi dan bukan berhenti/dibatalkan)
        $historyQuery = Customer::query()
            ->where(function($q) {
                $q->whereNotNull('activation_date')
                  ->orWhere('status', 'active');
            })
            ->whereNotIn('status', ['installing', 'terminated', 'canceled'])
            ->excludeTerminatedAndPencabutan()
            ->notPureReseller();
        $applyAreaScope($historyQuery);
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($historyQuery, 'customers.id', null, 'activation');

        // 3. Khusus Reseller Voucher (menunggu aktivasi atau riwayat aktivasi reseller)
        $resellerStatuses = $psbSurveyRequired ? ['installing', 'active'] : ['booking', 'survey', 'installing', 'active'];
        $resellerQuery = Customer::query()
            ->excludeTerminatedAndPencabutan()
            ->where('is_reseller', true)
            ->whereIn('status', $resellerStatuses);
        $applyAreaScope($resellerQuery);
        \App\Services\DataPrivacyMaskingService::applyCustomerFilter($resellerQuery, 'customers.id', null, 'activation');

        // Terapkan filter Area, Rentang Tanggal, dan Pencarian secara konsisten ke seluruh query & statistik
        if ($request->area || $request->area_id) {
            $areaVal = $request->area_id ?: $request->area;
            $this->applyAreaFilter($waitingQuery, $areaVal);
            $this->applyAreaFilter($historyQuery, $areaVal);
            $this->applyAreaFilter($resellerQuery, $areaVal);
        }
        if ($dateFrom) {
            $waitingQuery->whereRaw('DATE(COALESCE(registration_date, created_at)) >= ?', [$dateFrom]);
            $historyQuery->whereRaw('DATE(COALESCE(activation_date, registration_date, created_at)) >= ?', [$dateFrom]);
            $resellerQuery->whereRaw('DATE(COALESCE(activation_date, registration_date, created_at)) >= ?', [$dateFrom]);
        }
        if ($dateTo) {
            $waitingQuery->whereRaw('DATE(COALESCE(registration_date, created_at)) <= ?', [$dateTo]);
            $historyQuery->whereRaw('DATE(COALESCE(activation_date, registration_date, created_at)) <= ?', [$dateTo]);
            $resellerQuery->whereRaw('DATE(COALESCE(activation_date, registration_date, created_at)) <= ?', [$dateTo]);
        }
        if ($request->search) {
            $waitingQuery->search($request->search);
            $historyQuery->search($request->search);
            $resellerQuery->search($request->search);
        }

        $menungguAffiliateCount = (clone $waitingQuery)
            ->tap(fn ($q) => \App\Services\AffiliateService::applyActivationSourceFilter($q, 'affiliate'))
            ->count();
        $riwayatAffiliateCount = (clone $historyQuery)
            ->tap(fn ($q) => \App\Services\AffiliateService::applyActivationSourceFilter($q, 'affiliate'))
            ->count();

        $source = strtolower(trim((string) $request->input('source', '')));
        if (in_array($source, ['affiliate', 'internal'], true)) {
            \App\Services\AffiliateService::applyActivationSourceFilter($waitingQuery, $source);
            \App\Services\AffiliateService::applyActivationSourceFilter($historyQuery, $source);
            \App\Services\AffiliateService::applyActivationSourceFilter($resellerQuery, $source);
        }

        $stats = [
            'aktivasi' => (clone $waitingQuery)->count(),
            'riwayat' => (clone $historyQuery)->count(),
            'reseller' => (clone $resellerQuery)->count(),
            'menunggu_affiliate' => $menungguAffiliateCount,
            'riwayat_affiliate' => $riwayatAffiliateCount,
        ];

        $currentTab = $request->input('tab', 'menunggu');
        if (!in_array($currentTab, ['menunggu', 'riwayat', 'reseller'])) {
            $currentTab = 'menunggu';
        }

        if ($currentTab === 'reseller') {
            $activeQuery = clone $resellerQuery;
        } elseif ($currentTab === 'riwayat') {
            $activeQuery = clone $historyQuery;
        } else {
            $activeQuery = clone $waitingQuery;
        }

        $customers = $activeQuery
            ->with([
                'package',
                'user:id,email,role',
                'sales:id,name,role,booking_fee,base_salary,email,company_id',
                'surveys.odp',
                'surveys.surveyor:id,name,role',
                'ont.odp.odc.olt',
                'technicianSchedules.technician:id,name,role,installation_fee,booking_fee',
                'psbReceiver:id,name',
            ])
            ->when($currentTab === 'reseller', function ($q) {
                $q->orderByRaw("CASE WHEN status = 'installing' THEN 0 ELSE 1 END, COALESCE(activation_date, registration_date, created_at) DESC, id DESC");
            }, function ($q) use ($currentTab) {
                $q->when($currentTab === 'riwayat', function ($sub) {
                    $sub->orderByRaw('COALESCE(activation_date, registration_date, created_at) DESC, id DESC');
                }, function ($sub) {
                    $sub->orderByRaw('COALESCE(registration_date, created_at) DESC, id DESC');
                });
            })
            ->paginate(15)
            ->withQueryString();

        \App\Services\AffiliateService::attachActivationAffiliateMetadata(
            $customers->getCollection(),
            $activeCompany?->id
        );
        $this->attachActivationRecordedFees($customers->getCollection());

        $canViewNominal = $this->canViewCustomerNominal($request->user());
        if (!$canViewNominal) {
            $customers->getCollection()->each(function ($c) {
                $this->stripCustomerNominalAttributes($c);
                if (is_array($c->affiliate_info ?? null)) {
                    $info = $c->affiliate_info;
                    foreach (['booking_commission_rate', 'monthly_commission_rate', 'upline_1_rate', 'upline_2_rate'] as $k) {
                        if (array_key_exists($k, $info)) {
                            $info[$k] = null;
                        }
                    }
                    if (is_array($info['recorded_commission'] ?? null) && array_key_exists('amount', $info['recorded_commission'])) {
                        $info['recorded_commission']['amount'] = null;
                    }
                    $c->setAttribute('affiliate_info', $info);
                }
            });
        }

        return Inertia::render('Customers/Activation', [
            'canViewNominal' => $canViewNominal,
            'customers' => $customers,
            'stats' => $stats,
            'packages' => fn () => $canViewNominal
                ? \App\Models\InternetPackage::orderBy('price')->get(['id', 'name', 'price'])
                : \App\Models\InternetPackage::orderBy('price')->get(['id', 'name']),
            'areas' => fn () => DataScopeService::getScopedAreaNames($request->user(), 'customers_all'),
            'filters' => array_merge(['tab' => $currentTab], $request->only(['search', 'tab', 'date', 'area', 'date_from', 'date_to', 'source'])),
            'taxSettings' => fn () => [
                'tax_ppn' => \App\Models\Setting::forActiveCompany('tax_ppn', '0'),
                'tax_bhp' => \App\Models\Setting::forActiveCompany('tax_bhp', '0'),
                'tax_uso' => \App\Models\Setting::forActiveCompany('tax_uso', '0'),
            ],
            'billingSettings' => fn () => [
                'billing_cycle' => \App\Models\Setting::forActiveCompany('billing_cycle', 'anniversary'),
                'billing_type' => \App\Models\Setting::forActiveCompany('billing_type', 'prabayar'),
                'prorata_first_month' => \App\Models\Setting::forActiveCompany('prorata_first_month', '1') === '1',
                'invoice_issue_date' => \App\Models\Setting::forActiveCompany('invoice_issue_date', '1'),
                'isolate_mode' => app(\App\Services\BillingIsolationSchedule::class)->settings()['isolate_mode'],
                'isolate_days' => \App\Models\Setting::forActiveCompany('isolate_days', '3'),
                'isolate_day' => \App\Models\Setting::forActiveCompany('isolate_day'),
                'isolate_time' => \App\Models\Setting::forActiveCompany('isolate_time', '00:00'),
                'prorata_formula' => \App\Models\Setting::forActiveCompany('prorata_formula', 'exact_days'),
            ],
            'masterFees' => fn () => [
                'booking' => \App\Models\MasterFee::getFeeNominal('Fee Booking', 35000),
                'survey' => \App\Models\MasterFee::getFeeNominal('Fee Survey', 15000),
                'pasang' => \App\Models\MasterFee::getFeeNominal('Fee Pasang', 35000),
            ],
            'masterFeeConfig' => function () use ($activeCompany) {
                $config = \App\Models\MasterFee::getActivationFeeConfig($activeCompany?->id);
                $config['booking']['feature_enabled'] = !$activeCompany || $activeCompany->hasFeature('fee_booking_enabled');
                $config['survey']['feature_enabled'] = !$activeCompany || $activeCompany->hasFeature('fee_survey_enabled');
                $config['pasang']['feature_enabled'] = !$activeCompany || $activeCompany->hasFeature('fee_installation_enabled');
                return $config;
            },
            'masterFeePasang' => fn () => \App\Models\MasterFee::getFeeNominal('Fee Pasang', 35000),
            'paymentBanks' => fn () => \App\Support\CompanyDomain::companyBrandProfile($activeCompany?->id)['banks'],
            'canConfigureCustomerAffiliate' => !$activeCompany
                || $activeCompany->is_holding
                || ($activeCompany->hasModule('affiliates') && $activeCompany->hasFeature('affiliate_customer_booking_enabled')),
            ...($currentTab === 'riwayat'
                ? ['networkConfig' => $this->buildNetworkConfigOnly($activeCompany), 'availableOdps' => [], 'availableOnts' => []]
                : $this->buildNetworkSelectionProps($activeCompany)),
        ]);
    }

    /**
     * Halaman Pelanggan Aktif
     */
    public function active(Request $request): RedirectResponse
    {
        return redirect()->route('customers.index', array_merge($request->query(), [
            'status' => 'active',
            'service_status' => 'berbayar',
        ]));
    }

    /**
     * Halaman Pelanggan Isolir
     */
    public function isolir(Request $request): Response
    {
        return $this->index($request);
    }

    /**
     * Halaman Pelanggan Stop Permanen (terminated)
     */
    public function terminated(Request $request): Response
    {
        $baseQuery = Customer::where('status', 'terminated');

        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_all_view_all')) {
            if (auth()->user()->can('customers_all_view_area')) {
                $baseQuery->whereIn('area_id', auth()->user()->getAccessibleAreaIds());
            } else {
                $baseQuery->where('sales_id', auth()->id());
            }
        }

        $tab = $request->query('tab', 'all');
        $period = $request->query('period');
        $card = $request->query('card');
        $areaId = $request->query('area_id') ?: $request->query('area');
        $packageId = $request->query('package_id');
        $ontStatus = $request->query('ont_status');
        $billingStatus = $request->query('billing_status');
        $search = $request->query('search');

        // Stats kontekstual berdasarkan Area & Search
        $statsQuery = clone $baseQuery;
        if ($areaId) {
            $this->applyAreaFilter($statsQuery, $areaId);
        }
        if ($search) {
            $statsQuery->search($search);
        }

        $totalTerminated = (clone $statsQuery)->count();
        $thisMonthTerminated = (clone $statsQuery)->whereMonth('cancel_date', now()->month)
                                                 ->whereYear('cancel_date', now()->year)->count();
        
        $pendingOntCount = (clone $statsQuery)->whereHas('ont')->count();

        $canViewNominal = $this->canViewCustomerNominal($request->user());

        $totalPiutang = $canViewNominal
            ? (float) Invoice::whereIn('customer_id', (clone $statsQuery)->select('id'))
                ->whereIn('status', ['unpaid', 'partial'])
                ->where('is_reseller_balance', false)
                ->sum('amount')
            : null;

        $monthsDiffExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST((julianday(COALESCE(cancel_date, CURRENT_TIMESTAMP)) - julianday(COALESCE(activation_date, registration_date, created_at))) / 30.0 AS INTEGER)"
            : "TIMESTAMPDIFF(MONTH, COALESCE(activation_date, registration_date, created_at), COALESCE(cancel_date, NOW()))";

        $under4MonthsCount = (clone $statsQuery)
            ->whereRaw("{$monthsDiffExpr} < 4")
            ->count();

        $above4MonthsCount = (clone $statsQuery)
            ->whereRaw("{$monthsDiffExpr} >= 4")
            ->count();

        $stats = [
            'total' => $totalTerminated,
            'this_month' => $thisMonthTerminated,
            'pending_ont' => $pendingOntCount,
            'total_piutang' => $totalPiutang,
            'under_4_months' => $under4MonthsCount,
            'above_4_months' => $above4MonthsCount,
        ];

        // Query
        $customersQuery = (clone $baseQuery)
            ->with([
                'package', 
                'areaModel', 
                'ont.odp', 
                'sales:id,name',
                'clawbackCommission',
                'clawbackSurveyCommission.affiliate:id,name',
                'clawbackMonthlyCommission.affiliate:id,name',
                'invoices' => function($q) {
                    $q->whereIn('status', ['unpaid', 'partial'])
                      ->where('invoice_number', 'not like', 'INV-MIG-%')
                      ->where('is_reseller_balance', false)
                      ->orderBy('due_date', 'asc');
                }
            ])
            ->withCount(['invoices as unpaid_invoices_count' => function ($q) {
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->where('invoice_number', 'not like', 'INV-MIG-%')
                  ->where('is_reseller_balance', false);
            }])
            ->withSum(['invoices as total_unpaid_amount' => function ($q) {
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->where('invoice_number', 'not like', 'INV-MIG-%')
                  ->where('is_reseller_balance', false);
            }], 'amount')
            ->search($search)
            ->when($areaId, fn($q) => $this->applyAreaFilter($q, $areaId))
            ->when($packageId, fn($q, $pkg) => $q->where('package_id', $pkg))
            ->when($period === 'this_month' || $card === 'this_month', function($q) {
                $q->whereMonth('cancel_date', now()->month)->whereYear('cancel_date', now()->year);
            })
            ->when($ontStatus === 'pending', fn($q) => $q->whereHas('ont'))
            ->when($ontStatus === 'returned', fn($q) => $q->whereDoesntHave('ont'))
            ->when($billingStatus === 'unpaid', function($q) {
                $q->whereHas('invoices', function($iq) {
                    $iq->whereIn('status', ['unpaid', 'partial'])
                       ->where('invoice_number', 'not like', 'INV-MIG-%')
                       ->where('is_reseller_balance', false);
                });
            })
            ->when($billingStatus === 'paid', function($q) {
                $q->whereDoesntHave('invoices', function($iq) {
                    $iq->whereIn('status', ['unpaid', 'partial'])
                       ->where('invoice_number', 'not like', 'INV-MIG-%')
                       ->where('is_reseller_balance', false);
                });
            })
            ->when($tab === 'under_4_months', function ($q) use ($monthsDiffExpr) {
                $q->whereRaw("{$monthsDiffExpr} < 4");
            })
            ->when($tab === 'above_4_months', function ($q) use ($monthsDiffExpr) {
                $q->whereRaw("{$monthsDiffExpr} >= 4");
            })
            ->orderByDesc('cancel_date')
            ->orderByDesc('updated_at');

        $customers = $customersQuery->paginate($request->per_page ?? 15)->withQueryString();

        $customers->getCollection()->each(function ($customer) use ($canViewNominal) {
            $customer->append('active_duration');
            if (!$canViewNominal) {
                $this->stripCustomerNominalAttributes($customer);
            }
        });

        return Inertia::render('Customers/Terminated', [
            'canViewNominal' => $canViewNominal,
            'customers' => $customers,
            'packages' => fn () => $canViewNominal
                ? InternetPackage::active()->get(['id', 'name', 'price'])
                : InternetPackage::active()->get(['id', 'name']),
            'areas' => fn () => DataScopeService::getScopedAreas($request->user(), 'customers_all'),
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'area_id' => $areaId,
                'package_id' => $packageId,
                'ont_status' => $ontStatus,
                'billing_status' => $billingStatus,
                'period' => $period,
                'tab' => $tab,
            ],
            'company' => [
                'name' => Setting::get('company_name', config('app.name', 'ISP Provider')),
                'phone' => Setting::get('company_phone', ''),
            ]
        ]);
    }

    /**
     * Stop Permanen Pelanggan (dari menu manapun)
     */
    public function terminate(Request $request, Customer $customer, RadiusService $radius)
    {
        $this->authorizeCustomerStaffAction($request, ['customers_active_terminate', 'customers_all_edit', 'customers_active_edit', 'menu_customers_all']);

        $request->validate([
            'cancel_reason' => 'required|string',
            'cancel_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $cancelDate = $request->cancel_date ?: now()->toDateString();

        // ── Otomatis Pinalti Stop Dini (< 4 Bulan) ──
        $clawback = \App\Services\AffiliateService::handleEarlyTerminationPenalty($customer, $cancelDate);

        $notes = $customer->notes;
        if ($request->notes) {
            $notes = $notes ? $notes . ' | ' . $request->notes : $request->notes;
        }

        $penaltyMessages = [];
        if ($clawback && $clawback['penalty_applied']) {
            $penaltyNotes = [];

            if (!empty($clawback['booking_penalty'])) {
                $bp = $clawback['booking_penalty'];
                $formattedAmount = 'Rp ' . number_format($bp['amount'], 0, ',', '.');
                $targetStr = $bp['is_employee'] 
                    ? "Slip Gaji / Payroll Karyawan {$bp['name']}" 
                    : "saldo dompet afiliasi {$bp['name']}";
                $penaltyNotes[] = "[Pinalti Stop Dini < 4 Bln]: Fee booking {$formattedAmount} otomatis dipotong pada {$targetStr} (Masa aktif: {$clawback['duration']})";
                $penaltyMessages[] = "Fee booking {$formattedAmount} otomatis dipotong dari {$targetStr}";
            }

            if (!empty($clawback['survey_penalty'])) {
                $sp = $clawback['survey_penalty'];
                $formattedAmount = 'Rp ' . number_format($sp['amount'], 0, ',', '.');
                $targetStr = $sp['is_employee'] 
                    ? "Slip Gaji / Payroll Teknisi {$sp['name']}" 
                    : "saldo dompet {$sp['name']}";
                $penaltyNotes[] = "[Pinalti Stop Dini < 4 Bln]: Fee survey {$formattedAmount} otomatis dipotong pada {$targetStr} (Masa aktif: {$clawback['duration']})";
                $penaltyMessages[] = "Fee survey {$formattedAmount} otomatis dipotong dari {$targetStr}";
            }

            if (!empty($clawback['monthly_penalty'])) {
                $mp = $clawback['monthly_penalty'];
                $formattedAmount = 'Rp ' . number_format($mp['amount'], 0, ',', '.');
                $targetStr = $mp['is_employee'] 
                    ? "Slip Gaji / Payroll Karyawan {$mp['name']}" 
                    : "saldo dompet {$mp['name']}";
                $penaltyNotes[] = "[Pinalti Stop Dini < 4 Bln]: Komisi pasif {$formattedAmount} otomatis dipotong pada {$targetStr} (Masa aktif: {$clawback['duration']})";
                $penaltyMessages[] = "Komisi pasif {$formattedAmount} otomatis dipotong dari {$targetStr}";
            }

            if (!empty($penaltyNotes)) {
                $combinedNotes = implode(' | ', $penaltyNotes);
                $notes = $notes ? $notes . " | {$combinedNotes}" : $combinedNotes;
            }
        }

        $customer->update([
            'status' => 'terminated',
            'cancel_date' => $cancelDate,
            'cancel_reason' => $request->cancel_reason,
            'notes' => $notes,
        ]);

        // Putus koneksi dan hapus user RADIUS
        $radius->guard(function($r) use ($customer) {
            $r->syncCustomer($customer);
            $accounts = $r->customerAccounts($customer);
            foreach (array_keys($accounts) as $username) {
                $r->removeUser($username);
                $r->disconnect($username);
            }
        });

        $msg = "Pelanggan {$customer->name} ({$customer->customer_code}) berhasil di-Stop Permanen dan dipindahkan ke menu Stop Permanen.";
        if (!empty($penaltyMessages)) {
            $msg .= " ⚠️ Pinalti Stop Dini (< 4 Bulan) Diterapkan (Masa aktif: {$clawback['duration']}): " . implode(', dan ', $penaltyMessages) . ".";
        }

        return back()->with('success', $msg);
    }

    /**
     * Reaktivasi Pelanggan Stop Permanen
     */
    public function reactivate(Request $request, Customer $customer, RadiusService $radius)
    {
        $this->authorizeCustomerStaffAction($request, ['customers_active_terminate', 'customers_all_edit', 'menu_customers_terminated']);

        $request->validate([
            'package_id' => 'nullable|exists:internet_packages,id',
            'activation_date' => 'nullable|date',
            'target_status' => 'nullable|in:active,installing,survey',
        ]);

        $targetStatus = $request->target_status ?: 'active';
        $packageId = $request->package_id ?: $customer->package_id;
        $actDate = $request->activation_date ?: now()->toDateString();

        $customer->update([
            'status' => $targetStatus,
            'package_id' => $packageId,
            'activation_date' => $targetStatus === 'active' ? $actDate : $customer->activation_date,
            'cancel_date' => null,
            'cancel_reason' => null,
            'suspend_start' => null,
            'suspend_end' => null,
        ]);

        if ($targetStatus === 'active') {
            $openCbps = \App\Models\CbpRequest::where('customer_id', $customer->id)
                ->whereIn('status', ['pending', 'assigned'])
                ->get();
            foreach ($openCbps as $openCbp) {
                $openCbp->technicians()->detach();
                $openCbp->update([
                    'status' => 'canceled',
                    'assigned_to' => null,
                    'notes' => ($openCbp->notes ? $openCbp->notes . ' | ' : '') . 'Dibatalkan otomatis karena pelanggan direaktivasi.',
                ]);
                \App\Models\AuditLog::createLog(
                    'Batal Otomatis CBP (Reaktivasi)',
                    $openCbp,
                    'open',
                    'canceled',
                    "Tiket CBP #{$openCbp->cbp_number} otomatis dibatalkan karena pelanggan {$customer->name} direaktivasi."
                );
            }

            $radius->guard(function($r) use ($customer) {
                $r->syncCustomer($customer);
            });
        }

        return back()->with('success', "Pelanggan {$customer->name} ({$customer->customer_code}) berhasil direaktivasi (Status: {$customer->status_label}).");
    }

    /**
     * Tarik ONT dari Pelanggan ke Stok Gudang
     */
    public function pullOnt(Request $request, Customer $customer)
    {
        $this->authorizeCustomerStaffAction($request, ['customers_active_terminate', 'customers_all_edit', 'menu_customers_terminated', 'menu_materials']);

        $ont = $customer->ont;
        if (!$ont) {
            return back()->withErrors(['error' => 'Pelanggan ini tidak memiliki perangkat ONT yang terpasang.']);
        }

        $sn = $ont->serial_number;

        $ont->update([
            'customer_id' => null,
            'status' => 'in_stock',
            'description' => 'Ditarik dari pelanggan ' . $customer->name . ' (' . $customer->customer_code . ') pada ' . now()->format('d/m/Y'),
        ]);

        // Jika sudah tidak ada ONT dan tidak ada material aktif yang menempel, selesaikan otomatis tiket CBP terbuka
        if (
            !$customer->ont()->exists()
            && !$customer->onts()->exists()
            && !$customer->activeInstalledMaterials()->exists()
        ) {
            $openCbps = \App\Models\CbpRequest::where('customer_id', $customer->id)
                ->whereIn('status', ['pending', 'assigned'])
                ->get();
            foreach ($openCbps as $openCbp) {
                $oldStatus = $openCbp->status;
                $openCbp->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'notes' => trim(($openCbp->notes ? $openCbp->notes . ' ' : '') . "[Otomatis selesai: ONT {$sn} ditarik ke stok gudang]"),
                ]);
                \App\Models\AuditLog::createLog(
                    'Selesai Otomatis CBP (Tarik ONT)',
                    $openCbp,
                    $oldStatus,
                    'completed',
                    "Tiket CBP #{$openCbp->cbp_number} otomatis diselesaikan karena ONT {$sn} ditarik ke gudang dan tidak ada perangkat aktif tersisa."
                );
            }
        }

        return back()->with('success', "Perangkat ONT {$sn} berhasil dilepas dan dikembalikan ke stok gudang.");
    }

    /**
     * Pemutihan / Penghapusan Sisa Tagihan Pelanggan Stop Permanen
     */
    public function writeOffInvoices(Request $request, Customer $customer)
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_terminate', 'invoices_cancel', 'menu_invoices']);

        $invoices = $customer->invoices()
            ->where('is_reseller_balance', false)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->get();
        if ($invoices->isEmpty()) {
            return back()->with('info', 'Tidak ada tagihan tertunggak untuk pelanggan ini.');
        }

        foreach ($invoices as $inv) {
            $inv->update([
                'status' => 'cancelled',
                'notes' => ($inv->notes ? $inv->notes . ' | ' : '') . 'Pemutihan tagihan stop permanen pada ' . now()->format('d/m/Y'),
            ]);
        }

        return back()->with('success', "Sebanyak {$invoices->count()} tagihan pelanggan {$customer->name} berhasil dihapuskan (pemutihan).");
    }

    /**
     * Cetak Berita Acara Berhenti Berlangganan (BAB)
     */
    public function printTermination(Customer $customer)
    {
        $this->authorizeCustomerReadAccess(request(), $customer);
        $customer->load(['package', 'areaModel', 'ont', 'sales']);

        $company = [
            'name' => Setting::get('company_name', 'PT VIRUZS GLOBAL CONNECTION'),
            'address' => Setting::get('company_address', 'Kp Cilandak RT 02 / RW 02 Desa Sirnajaya Kecamatan Warungkiara Kabupaten Sukabumi 43362'),
            'phone' => Setting::get('company_phone', '088976397034'),
            'email' => Setting::get('company_email', 'helpdesk@viruzs.net'),
            'website' => Setting::get('company_website', 'viruzs.co.id'),
            'logo' => Setting::get('company_logo', null),
        ];

        return view('print.termination', compact('customer', 'company'));
    }

    /**
     * Cetak Formulir & Bukti Pendaftaran Booking Pelanggan
     */
    public function printBooking(Customer $customer)
    {
        $this->authorizeCustomerReadAccess(request(), $customer);
        $customer->load(['package', 'areaModel', 'sales.employee']);

        $company = [
            'name' => Setting::get('company_name', 'PT VIRUZS GLOBAL CONNECTION'),
            'address' => Setting::get('company_address', 'Kp Cilandak RT 02 / RW 02 Desa Sirnajaya Kecamatan Warungkiara Kabupaten Sukabumi 43362'),
            'phone' => Setting::get('company_phone', '088976397034'),
            'email' => Setting::get('company_email', 'helpdesk@viruzs.net'),
            'website' => Setting::get('company_website', 'viruzs.co.id'),
            'logo' => Setting::get('company_logo', null),
        ];

        return view('print.booking', compact('customer', 'company'));
    }

    /**
     * Cetak Invoice Pasang Baru (PSB) & Bukti Aktivasi
     */
    public function printPsb(Customer $customer)
    {
        $this->authorizeCustomerReadAccess(request(), $customer);
        $customer->load(['package', 'areaModel', 'sales.employee', 'ont.odp.odc.olt', 'psbReceiver', 'psbIncome']);

        $company = [
            'name' => Setting::get('company_name', config('app.name', 'ISP Management')),
            'address' => Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
            'phone' => Setting::get('company_phone', ''),
            'email' => Setting::get('company_email', ''),
            'website' => Setting::get('company_website', ''),
            'logo' => Setting::get('company_logo', null),
        ];

        return view('print.invoice-psb', compact('customer', 'company'));
    }

    /**
     * Konfirmasi pelunasan biaya pasang baru (PSB) & catat mutasi kas masuk
     */
    public function confirmPsbPayment(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_edit', 'invoices_pay', 'menu_invoices']);

        $validated = $request->validate([
            'payment_method' => 'required|in:cash,transfer',
            'paid_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        \App\Services\PsbPaymentService::recordPayment($customer, [
            'paid_at' => $validated['paid_at'] ?? now(),
            'payment_method' => $validated['payment_method'],
            'received_by' => auth()->id(),
            'notes' => $validated['notes'] ?? null,
        ]);

        $feeFmt = 'Rp ' . number_format($customer->installation_fee ?? 0, 0, ',', '.');
        return redirect()->back()->with('success', "Pelunasan PSB {$customer->name} sebesar {$feeFmt} berhasil dikonfirmasi dan dicatat ke Buku Kas Umum.");
    }

    /**
     * Ubah status pembayaran PSB (Lunas / Belum Lunas / Bebas Biaya)
     */
    public function updatePsbStatus(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_edit', 'invoices_pay', 'menu_invoices']);

        $validated = $request->validate([
            'psb_payment_status' => 'required|in:paid,unpaid,free',
            'payment_method' => 'nullable|in:cash,transfer',
            'paid_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        if ($validated['psb_payment_status'] === 'paid') {
            \App\Services\PsbPaymentService::recordPayment($customer, [
                'paid_at' => $validated['paid_at'] ?? now(),
                'payment_method' => $validated['payment_method'] ?? 'cash',
                'received_by' => auth()->id(),
                'notes' => $validated['notes'] ?? null,
            ]);
            $msg = "Status PSB {$customer->name} berhasil diubah menjadi LUNAS dan dicatat ke Kas.";
        } elseif ($validated['psb_payment_status'] === 'unpaid') {
            \App\Services\PsbPaymentService::markUnpaid($customer, $validated['notes'] ?? null);
            $msg = "Status PSB {$customer->name} berhasil diubah menjadi BELUM LUNAS (Piutang PSB).";
        } else {
            \App\Services\PsbPaymentService::markFree($customer, $validated['notes'] ?? null);
            $msg = "Status PSB {$customer->name} berhasil diubah menjadi BEBAS BIAYA (Gratis Promo).";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Form tambah pelanggan baru (booking)
     */
    public function create(): Response
    {
        $user = auth()->user();
        $isAffiliatePortal = request()->routeIs('affiliate.booking.*');
        $isAffiliate = $isAffiliatePortal || \App\Services\AffiliateService::isAffiliateAccount($user);
        if ($isAffiliatePortal) {
            abort_unless(\App\Services\AffiliateService::ensureAffiliateProfile($user)->status === 'active', 403, 'Profil afiliasi Anda belum aktif.');
        }
        // Seluruh karyawan bebas booking di semua area/wilayah
        $areas = \App\Models\Area::orderBy('name')->pluck('name')->all();
        
        $salesQuery = ($isAffiliatePortal || $isAffiliate)
            ? User::whereKey($user->id)
            : User::forAssignment();

        $sales = $salesQuery
            ->with(['employee:id,email,phone,name,position'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'role'])
            ->map(function ($u) {
                $pos = $u->job_position;
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'role' => $pos,
                    'job_position' => $pos,
                    'email' => $u->email,
                    'display_name' => "{$u->name} ({$pos})",
                ];
            });

        // Kumpulkan daftar area dan cakupan desa per area
        $areaModels = \App\Models\Area::whereIn('name', $areas)->orderBy('name')->get();
        $areaCoverageList = $areaModels->map(function ($a) {
            return [
                'id' => $a->id,
                'name' => $a->name,
                'description' => $a->description,
                'address' => $a->address,
                'coverage_villages' => $a->coverage_villages,
                'villages' => $a->coverage_villages_list,
            ];
        })->all();

        $areaVillagesMap = [];
        foreach ($areaModels as $a) {
            $vList = collect($a->coverage_villages_list);
            $custAddrs = Customer::where(function($q) use ($a) {
                $q->where('area_id', $a->id)->orWhere('area', $a->name);
            })->whereNotNull('address')->pluck('address');

            foreach ($custAddrs as $addr) {
                if (preg_match_all('/(?:Kel\.?|Kelurahan|Desa)\s*([a-zA-Z0-9\s]+?)(?=\s+(?:Kec|Kab|RT|RW|No|\d)|[,\n\r\.\-]|$)/i', $addr, $matches)) {
                    foreach ($matches[1] as $m) {
                        $val = trim($m);
                        if (strlen($val) >= 2 && strlen($val) <= 40 && !in_array(strtolower($val), ['kec', 'kab', 'rt', 'rw', 'jalan', 'jl'])) {
                            $vList->push(ucwords(strtolower($val)));
                        }
                    }
                }
            }
            $areaVillagesMap[$a->name] = $vList->unique()->sort()->values()->all();
        }

        $packagesQuery = InternetPackage::active();
        if ($isAffiliatePortal || $isAffiliate) {
            $packagesQuery->visibleToSales()
                ->where('name', 'not like', '%voucher%')
                ->where('name', 'not like', '%reseller%');
        }

        $canViewNominal = $this->canViewCustomerNominal(request()->user());

        return Inertia::render('Customers/Create', [
            'canViewNominal' => $canViewNominal,
            'packages' => $this->sanitizePackagesCollection($packagesQuery->get(), $canViewNominal),
            'sales' => $sales,
            'areas' => $areas,
            'area_villages' => $areaVillagesMap,
            'area_coverage' => $areaCoverageList,
            'master_districts' => \App\Services\GeoLocationMasterService::getMasterDirectory(),
            'districts_list' => \App\Services\GeoLocationMasterService::getDistrictsList(),
            'village_lookup' => \App\Services\GeoLocationMasterService::getVillageLookupMap(),
            'isAffiliate' => $isAffiliate,
            'affiliatePortal' => $isAffiliatePortal || $isAffiliate,
            'taxSettings' => [
                'tax_ppn' => (float) \App\Models\Setting::forActiveCompany('tax_ppn', '0'),
                'tax_bhp' => (float) \App\Models\Setting::forActiveCompany('tax_bhp', '0'),
                'tax_uso' => (float) \App\Models\Setting::forActiveCompany('tax_uso', '0'),
            ],
            ...$this->buildNetworkSelectionProps(),
        ]);
    }

    /**
     * Simpan pelanggan baru
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $activeCompany = \App\Models\Company::resolveActiveCompany();
        if ($activeCompany && $activeCompany->hasReachedCustomerLimit()) {
            return back()->withErrors([
                'name' => "Batas kuota pelanggan maksimal untuk mitra '{$activeCompany->name}' ({$activeCompany->max_customers} pelanggan) telah tercapai. Hubungi Holding Pusat untuk menambah kuota.",
            ])->withInput();
        }
        $isAffiliate = \App\Services\AffiliateService::isAffiliateAccount($user);
        $isAffiliatePortal = $request->routeIs('affiliate.booking.store') || $request->routeIs('affiliate.booking.*') || $isAffiliate;

        $availablePackageRule = Rule::exists('internet_packages', 'id')->where(function ($query) use ($isAffiliatePortal) {
            $query->where('is_active', true);

            if ($isAffiliatePortal) {
                $query->where('is_visible_to_sales', true)
                      ->where('name', 'not like', '%voucher%')
                      ->where('name', 'not like', '%reseller%');
            }
        });

        if (!$isAffiliatePortal && !auth()->user()->can('customers_booking_create')) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat booking.');
        }

        if ($isAffiliatePortal) {
            $profile = \App\Services\AffiliateService::ensureAffiliateProfile($request->user());
            abort_unless($profile->status === 'active', 403, 'Profil afiliasi Anda belum aktif.');
            $request->merge([
                'sales_id' => $request->user()->id,
                'referral_code' => $profile->referral_code,
                'service_status' => 'berbayar',
                'is_reseller' => false,
            ]);
            $request->validate([
                'area' => ['required', 'string', 'exists:areas,name'],
                'package_id' => ['required', $availablePackageRule],
            ], [
                'package_id.exists' => 'Paket ini tidak tersedia untuk Portal Sales.',
            ]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'nullable',
                'email',
                'max:255',
                'unique:customers,email',
                function ($attribute, $value, $fail) {
                    if (\App\Models\User::where('email', $value)->exists()) {
                        $fail('Email ini sudah digunakan oleh akun login sistem lain.');
                    }
                }
            ],
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'area' => 'nullable|string',
            'identity_photo' => 'nullable|image|max:10240', // Max 10MB
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'package_id' => [
                'nullable',
                $availablePackageRule,
            ],
            'notes' => 'nullable|string',
            'base_amount' => 'nullable|numeric|min:0',
            'registration_date' => 'required|date',
            'installation_fee' => 'nullable|numeric|min:0',
            'sales_id' => 'nullable|exists:users,id',
            'referral_code' => 'nullable|string|max:50',
            'billing_type' => 'nullable|in:prabayar,pascabayar',
            'billing_cycle' => 'nullable|in:default,anniversary,calendar,custom_date',
            'billing_day' => 'nullable|integer|min:1|max:28',
            'is_reseller' => 'boolean',
            'reseller_tier' => 'nullable|in:regular,master',
            'reseller_password' => 'nullable|string|min:6',
            'reseller_balance' => 'nullable|numeric|min:0',
            'service_status' => 'nullable|in:berbayar,gratis,free_home',
            'direct_activate' => 'nullable|boolean',
            'pppoe_user' => 'nullable|string|max:120',
            'pppoe_password' => 'nullable|string|max:120',
            'ont_id' => 'nullable|integer|exists:onts,id',
            'ont_serial_number' => 'nullable|string|max:120',
            'odp_id' => 'nullable|integer|exists:odps,id',
            'port_number' => 'nullable|integer|min:1',
            'rx_power' => 'nullable|string|max:20',
            'enable_tax' => 'nullable|boolean',
            'tax_ppn' => 'nullable|numeric|min:0|max:100',
            'tax_bhp' => 'nullable|numeric|min:0|max:100',
            'tax_uso' => 'nullable|numeric|min:0|max:100',
        ], [
            'email.unique' => 'Email ini sudah terdaftar pada pelanggan lain. Silakan gunakan email berbeda.',
            'email.email' => 'Format penulisan email tidak valid.',
        ]);

        $user = auth()->user();
        $userRole = strtolower(trim($user?->role ?? ''));
        $isSuperAdmin = in_array($userRole, ['admin', 'super admin', 'superadmin', 'super-admin']) 
            || ($user && method_exists($user, 'hasRole') && ($user->hasRole('super admin') || $user->hasRole('admin')))
            || ($user && $user->id === 1);

        if (!$isSuperAdmin) {
            // Selain Super Admin: Terkunci otomatis atas nama akun staf yang sedang login
            $validated['sales_id'] = $user?->id;
        } else {
            // Untuk Super Admin: Jika memilih tanpa sales/referral, biarkan NULL murni
            $validated['sales_id'] = !empty($validated['sales_id']) ? $validated['sales_id'] : null;
        }

        if ($request->hasFile('identity_photo')) {
            $validated['identity_photo'] = $request->file('identity_photo')->store('ktp', 'public');
        }

        // Auto-create new area if not exists in master data
        if (!empty($validated['area'])) {
            $areaModel = \App\Models\Area::findOrCreateFlexible($validated['area']);
            $validated['area_id'] = $areaModel->id;
            $validated['area'] = $areaModel->name;
        }

        // Normalisasi cerdas format alamat agar nama Kecamatan dan Kelurahan/Desa selalu baku & tanpa salah ketik
        if (!empty($validated['address'])) {
            $validated['address'] = preg_replace_callback('/(?:Kec\.?|Kecamatan|matan)\s*([a-zA-Z0-9\s]+?)(?=[,\n\r\.\-]|$)/i', function($m) {
                $norm = \App\Services\GeoLocationMasterService::normalizeDistrict($m[1]);
                return "Kec. " . ($norm ?: trim($m[1]));
            }, $validated['address']);

            $validated['address'] = preg_replace_callback('/(?:Kel\.?|Kelurahan|Desa)\s*([a-zA-Z0-9\s]+?)(?=\s+(?:Kec|Kab|RT|RW|No|\d)|[,\n\r\.\-]|$)/i', function($m) {
                $norm = \App\Services\GeoLocationMasterService::normalizeVillage($m[1]);
                return "Kel. " . ($norm ?: trim($m[1]));
            }, $validated['address']);
        }

        $user = auth()->user();
        // Khusus booking dari akun affiliate/reseller, dilarang keras status gratis / free home (wajib berbayar)
        if ($isAffiliate) {
            $validated['service_status'] = 'berbayar';
        }

        $serviceStatus = $validated['service_status'] ?? 'berbayar';
        if ($serviceStatus === 'gratis') {
            $validated['base_amount'] = 0;
            $validated['installation_fee'] = 0;
        } elseif ($serviceStatus === 'free_home') {
            $validated['base_amount'] = 0;
            $validated['installation_fee'] = 0;
            $validated['package_id'] = null;
        } else {
            $packageQuery = InternetPackage::active();
            if ($isAffiliatePortal) {
                $packageQuery->visibleToSales();
            }
            $package = !empty($validated['package_id'])
                ? $packageQuery->find($validated['package_id'])
                : null;

            // Reseller voucher murni tidak memakai paket internet. Semua booking
            // internet wajib memilih paket aktif dari Master Data.
            if (!$package && empty($validated['is_reseller'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'package_id' => $isAffiliatePortal
                        ? 'Pilih paket yang tersedia untuk Portal Sales.'
                        : 'Pilih paket langganan aktif dari Master Data.',
                ]);
            }

            if ($package) {
                // Tarif bulanan mengikuti paket aktif yang berlaku di Master Data
                $validated['base_amount'] = $package->current_price;

                // Biaya Pasang Baru: Ditentukan secara otomatis dan cerdas oleh Master Paket Internet
                $selectedArea = $validated['area'] ?? null;
                $defaultAreaFee = $package->getInstallationFeeForArea($selectedArea);
                $allowedFees = $package->getAllowedInstallationFeesForArea($selectedArea);

                if ($isAffiliatePortal) {
                    $chosenFee = isset($request->installation_fee) && is_numeric($request->installation_fee)
                        ? (float)$request->installation_fee
                        : null;

                    if ($chosenFee !== null && in_array($chosenFee, $allowedFees, false)) {
                        $validated['installation_fee'] = $chosenFee;
                    } else {
                        $validated['installation_fee'] = $defaultAreaFee;
                    }
                } else {
                    // Internal Admin / Operator Workspace: Biaya pasang baru ditentukan secara mutlak oleh Paket Internet
                    $serviceStatus = $validated['service_status'] ?? 'berbayar';
                    if ($serviceStatus === 'gratis' || $serviceStatus === 'free_home') {
                        $validated['installation_fee'] = 0;
                    } else {
                        $validated['installation_fee'] = $defaultAreaFee;
                    }
                }
            } else {
                $validated['base_amount'] = 0;
                $validated['installation_fee'] = 0;
            }
        }

        $canToggleTax = auth()->user()?->can('customers_tax_toggle')
            || auth()->user()?->hasRole('admin')
            || auth()->user()?->hasRole('super admin')
            || auth()->user()?->hasRole('finance');

        $activeCompany = \App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding();
        $getCustSetting = fn (string $k, $def = null) => $activeCompany ? $activeCompany->getSetting($k, $def) : \App\Models\Setting::get($k, $def);

        if ($canToggleTax && $request->has('enable_tax') && !$request->boolean('enable_tax')) {
            $validated['tax_ppn'] = 0;
            $validated['tax_bhp'] = 0;
            $validated['tax_uso'] = 0;
        } else {
            $globalPpn = max(0.0, (float) $getCustSetting('tax_ppn', '0'));
            $inputPpn = $request->input('tax_ppn');
            $validated['tax_ppn'] = ($inputPpn !== null && is_numeric($inputPpn) && $canToggleTax)
                ? max(0.0, (float) $inputPpn)
                : $globalPpn;
            $globalBhp = max(0.0, (float) $getCustSetting('tax_bhp', '0'));
            $globalUso = max(0.0, (float) $getCustSetting('tax_uso', '0'));
            $validated['tax_bhp'] = ($canToggleTax && $request->has('tax_bhp') && is_numeric($request->input('tax_bhp')))
                ? max(0.0, (float) $request->input('tax_bhp'))
                : $globalBhp;
            $validated['tax_uso'] = ($canToggleTax && $request->has('tax_uso') && is_numeric($request->input('tax_uso')))
                ? max(0.0, (float) $request->input('tax_uso'))
                : $globalUso;
        }

        $isPureReseller = !empty($validated['is_reseller']) && empty($validated['package_id']);
        if (!empty($validated['is_reseller']) && $activeCompany && !$activeCompany->hasModule('resellers')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'is_reseller' => 'Modul Mitra & Reseller tidak aktif pada preset perusahaan ini.',
            ]);
        }
        if ($isPureReseller) {
            $validated['service_status'] = 'gratis';
            $validated['base_amount'] = 0;
            $validated['installation_fee'] = 0;
            $validated['tax_ppn'] = 0;
            $validated['tax_bhp'] = 0;
            $validated['tax_uso'] = 0;
        }

        // Jika perusahaan mitra menonaktifkan wajib survey lokasi, admin/staf dapat memilih langsung aktif atau masuk ke alur pasang teknisi sederhana
        $psbSurveyRequired = !$activeCompany || $activeCompany->hasFeature('psb_survey_required');
        $psbInstallEnabled = !$activeCompany || $activeCompany->hasFeature('psb_install_enabled');
        $allowDirectActivate = !$isAffiliatePortal
            && !$isPureReseller
            && $activeCompany
            && !$psbSurveyRequired
            && $request->boolean('direct_activate', !$psbInstallEnabled);
        $sendToInstall = !$allowDirectActivate
            && !$isAffiliatePortal
            && !$isPureReseller
            && !$psbSurveyRequired
            && $psbInstallEnabled
            && $request->boolean('send_to_install', false);

        $pppoeDirectUser = trim((string) ($validated['pppoe_user'] ?? ''));
        $pppoeDirectPassword = (string) ($validated['pppoe_password'] ?? '');
        $networkInput = [
            'ont_id' => $validated['ont_id'] ?? null,
            'ont_serial_number' => $validated['ont_serial_number'] ?? null,
            'odp_id' => $validated['odp_id'] ?? null,
            'port_number' => $validated['port_number'] ?? null,
            'rx_power' => $validated['rx_power'] ?? null,
        ];
        unset(
            $validated['direct_activate'],
            $validated['send_to_install'],
            $validated['pppoe_user'],
            $validated['pppoe_password'],
            $validated['ont_id'],
            $validated['ont_serial_number'],
            $validated['odp_id'],
            $validated['port_number'],
            $validated['rx_power']
        );

        if ($allowDirectActivate) {
            $validated['status'] = 'active';
            $validated['activation_date'] = $validated['registration_date'] ?? now()->toDateString();
            $validated['is_audited'] = true;
        } elseif ($sendToInstall) {
            $validated['status'] = 'installing';
        } else {
            // Reseller Voucher & alur PSB standar: Booking -> Survey / Pasang -> Aktivasi
            $validated['status'] = 'booking';
        }

        if (empty($validated['billing_type'])) {
            $validated['billing_type'] = $getCustSetting('billing_type', 'prabayar');
        }
        if (empty($validated['billing_cycle'])) {
            $validated['billing_cycle'] = 'default';
        }

        $resellerUser = null;
        $maxRetries = 5;
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                DB::transaction(function () use ($validated, $request, $isPureReseller, $allowDirectActivate, $activeCompany, $pppoeDirectUser, $pppoeDirectPassword, $networkInput, &$customer, &$resellerUser) {
                    $customer = Customer::create($validated);

                    if ($allowDirectActivate) {
                        $this->applyActivationPhysicalNetwork($customer, $networkInput, $activeCompany);
                        $customer->refresh();
                        if ($pppoeDirectUser !== '') {
                            $dup = \App\Http\Controllers\OntController::findPppoeDuplicate($pppoeDirectUser, $customer->ont?->id, $customer->id);
                            if ($dup) {
                                $detail = $dup->customer ? " (digunakan pelanggan {$dup->customer->name} / {$dup->customer->customer_code})" : " (digunakan ONT SN: {$dup->serial_number})";
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'pppoe_user' => "Akun Member / PPPoE '{$pppoeDirectUser}' sudah digunakan{$detail}."
                                ]);
                            }
                            $this->applyOntServiceAttributes($customer, [
                                'pppoe_user' => $pppoeDirectUser,
                                'pppoe_password' => $pppoeDirectPassword ?: '123456',
                                'access_mode' => 'PPPOE',
                            ], 'DIR-');
                        }
                    }

                    if (!empty($validated['is_reseller']) && $validated['is_reseller']) {
                        $tier = $request->input('reseller_tier', 'regular');
                        $initialBalance = (float) ($request->input('reseller_balance', 0));
                        $email = !empty($validated['email']) ? strtolower(trim($validated['email'])) : null;
                        $password = $request->input('reseller_password');

                        // Jika ada email & password, buatkan akun login User secara otomatis
                        if ($email && $password) {
                            $resellerUser = \App\Models\User::firstOrCreate(
                                ['email' => $email],
                                [
                                    'name' => mb_substr(trim((string) $customer->name) ?: ('Reseller ' . $customer->id), 0, 255),
                                    'phone' => User::sanitizePhone($customer->phone),
                                    'password' => \Illuminate\Support\Facades\Hash::make($password),
                                    'role' => 'reseller',
                                    'area_id' => $customer->area_id,
                                    'address' => $customer->address,
                                    'is_active' => true,
                                ]
                            );

                            try {
                                $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'reseller', 'guard_name' => 'web']);
                                $resellerUser->syncRoles([$role]);
                            } catch (\Throwable $e) {}

                            $customer->update(['user_id' => $resellerUser->id]);
                        }

                        $reseller = $customer->reseller()->create([
                            'user_id' => $resellerUser?->id,
                            'balance' => $initialBalance,
                            'is_active' => false,
                            'status' => 'pending_installation',
                            'tier' => $tier,
                            'can_sell_vouchers' => true,
                            'can_pay_bills' => true,
                            'referral_code' => $tier === 'master' ? \App\Models\Reseller::generateReferralCode() : null,
                        ]);

                        if ($initialBalance > 0) {
                            \App\Models\ResellerTransaction::create([
                                'reseller_id' => $reseller->id,
                                'type' => 'credit',
                                'amount' => $initialBalance,
                                'description' => 'Saldo Modal Awal Registrasi Kemitraan',
                                'reference_id' => 'INIT-' . time(),
                            ]);
                        }
                    }
                    
                    \App\Models\AuditLog::createLog('Create Booking', $customer, null, $validated['status'], 'Pendaftaran ' . ($isPureReseller ? 'Mitra Reseller' : 'Booking Pelanggan'));
                });
                break;
            } catch (\Illuminate\Database\UniqueConstraintViolationException | \Illuminate\Database\QueryException $e) {
                if (str_contains($e->getMessage(), 'customers_customer_code_unique') && $attempt < $maxRetries) {
                    // Retry di luar transaksi agar snapshot REPEATABLE READ diperbarui dan membaca MAX customer_code terbaru
                    $validated['customer_code'] = Customer::generateNextCustomerCode();
                    continue;
                }
                throw $e;
            }
        }

        if ($allowDirectActivate ?? false) {
            if ($customer->service_status !== 'free_home') {
                try {
                    app(\App\Services\RadiusService::class)->syncCustomer($customer);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[RADIUS] Direct activation sync error: ' . $e->getMessage());
                }
            }
            return redirect()->route('customers.index')
                ->with('success', "Pelanggan '{$customer->name}' berhasil didaftarkan dan langsung diaktifkan.");
        }

        if ($sendToInstall ?? false) {
            return redirect()->route('customers.installed', ['search' => $customer->customer_code])
                ->with('success', "Pelanggan '{$customer->name}' berhasil didaftarkan dan masuk antrean Pasang Teknisi.");
        }

        if ($isPureReseller) {
            return redirect()->route('customers.booking')
                ->with('success', "Data booking Mitra Reseller '{$customer->name}' berhasil didaftarkan dan masuk ke antrean Booking Pelanggan (siap untuk Survey & Instalasi ONT).");
        }

        return redirect()->route($isAffiliatePortal ? 'affiliate.dashboard' : 'customers.booking')
            ->with('success', 'Data booking pelanggan berhasil ditambahkan.');
    }

    /**
     * Detail pelanggan (profil lengkap + ONT + ODP)
     */
    public function show(Customer $customer): Response
    {
        $this->authorizeCustomerReadAccess(request(), $customer);
        $customer->load([
            'package',
            'areaModel',
            'ont.odp.odc.olt',
            'ont.odp.odc.pon',
            'invoices' => fn ($q) => $q->where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->where('status', '!=', 'cancelled')
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->limit(12),
            'invoices.payments',
            'tickets' => fn ($q) => $q->orderByDesc('created_at')->limit(10),
            'tickets.assignee',
            'surveys.odp.odc',
            'surveys.surveyor',
            'technicianSchedules.technician',
            'user',
            'sales:id,name',
        ]);

        $materialRequests = \App\Models\MaterialTransaction::with('items.material')
            ->where(function($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                  ->orWhere(function($sub) use ($customer) {
                      $sub->where('source_type', 'instalasi')->where('source_id', $customer->id);
                  });
            })
            ->latest()
            ->get();

        $installationReturns = \App\Models\MaterialTransaction::with(['items.material', 'user:id,name'])
            ->where(function($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                  ->orWhere(function($sub) use ($customer) {
                      $sub->where('source_type', 'instalasi')->where('source_id', $customer->id);
                  });
            })
            ->where(function($q) {
                $q->where('request_type', 'return_handover')
                  ->orWhere('transaction_number', 'like', 'RTR-%');
            })
            ->latest()
            ->get();

        $installationUsages = \App\Models\MaterialTransaction::with('items.material')
            ->where(function($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                  ->orWhere(function($sub) use ($customer) {
                      $sub->where('source_type', 'instalasi')->where('source_id', $customer->id);
                  });
            })
            ->where('transaction_number', 'like', 'OUT-INSTALASI-%')
            ->latest()
            ->get();

        $materialTransactions = \App\Models\MaterialTransaction::where('type', 'in')
            ->with('items.material.stocks')
            ->latest()
            ->limit(100)
            ->get();

        $installedMaterials = \App\Services\CustomerMaterialService::getOrSeedInstalledMaterials($customer);
        $dismantledMaterials = \App\Models\CustomerMaterialDismantle::where('customer_id', $customer->id)
            ->latest()
            ->get();

        // Form detail hanya memerlukan kapasitas, koordinat, dan pemakaian port.
        // Jangan serialisasi seluruh profil pelanggan/ONT untuk setiap ODP.
        $availableOdps = Odp::whereIn('status', ['active', 'full'])
            ->with([
                'onts:id,odp_id,customer_id,port_number',
                'onts.customer:id,name,customer_code',
                'ports:id,odp_id,port_number,status',
            ])
            ->get(['id', 'name', 'area_id', 'total_ports', 'used_ports', 'latitude', 'longitude']);
        $availableOdps->each(function ($odp) {
            $odp->setAppends([]);
            $odp->onts->each(function ($ont) {
                $ont->setAppends([]);
                $ont->customer?->setAppends([]);
            });
        });

        $freeHotspotCredential = $this->resolveFreeHotspotCredentials($customer);

        $canViewNominal = $this->canViewCustomerNominal(request()->user());
        if (!$canViewNominal) {
            $this->stripCustomerNominalAttributes($customer);
        }

        return Inertia::render('Customers/Show', [
            'canViewNominal' => $canViewNominal,
            'customer' => $customer,
            'source' => request()->query('source'),
            'availableOdps' => $availableOdps,
            'availableOnts' => Ont::availableForAssignment()->get(['id', 'ont_id', 'serial_number', 'brand', 'model', 'status', 'area_id']),
            'technicians' => User::forAssignment()->orderBy('name')->get(['id', 'name', 'phone', 'role']),
            'packages' => $this->sanitizePackagesCollection(InternetPackage::active()->get(), $canViewNominal),
            'areas' => \App\Models\Area::orderBy('name')->get(['id', 'name']),
            'salesUsers' => User::forAssignment()->orderBy('name')->get(['id', 'name']),
            'materials' => \App\Models\Material::with('stocks')
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->orderBy('name')
                ->get(),
            'materialRequests' => $materialRequests,
            'installationReturns' => $installationReturns,
            'installationUsages' => $installationUsages,
            'materialTransactions' => $materialTransactions,
            'installedMaterials' => $installedMaterials,
            'dismantledMaterials' => $dismantledMaterials,
            'freeHotspotCredential' => $freeHotspotCredential,
            'networkConfig' => (function () use ($customer) {
                $company = $customer->company_id
                    ? \App\Models\Company::findSafe((int) $customer->company_id)
                    : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
                $hasNet = !$company || $company->is_holding || $company->hasModule('network') || $company->hasModule('network_data') || $company->hasModule('radar_tikor');
                return [
                    'has_network_module' => $hasNet,
                    'psb_survey_required' => !$company || $company->hasFeature('psb_survey_required'),
                    'psb_install_enabled' => !$company || $company->hasFeature('psb_install_enabled'),
                    'ftth_required' => !$company || $company->hasFeature('ftth_required'),
                    'material_tracking_enabled' => !$company || $company->hasFeature('material_tracking_enabled'),
                    'network_data_enabled' => !$company || $company->hasFeature('network_data_enabled'),
                    'fee_installation_enabled' => !$company || $company->hasFeature('fee_installation_enabled'),
                ];
            })(),
            'portalConfig' => (function () use ($customer) {
                $brand = \App\Support\CompanyDomain::companyBrandProfile($customer->company_id);
                return [
                    'login_url' => \App\Support\CompanyDomain::urlForCompany($customer->company_id, '/login?portal=customer'),
                    'check_bill_url' => \App\Support\CompanyDomain::urlForCompany($customer->company_id, '/login'),
                    'portal_origin' => $brand['origin'],
                    'company_name' => $brand['name'],
                    'company_phone' => $brand['phone'],
                ];
            })(),
        ]);
    }

    /**
     * Buat akun login untuk pelanggan
     */
    public function createAccount(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_edit', 'menu_customers_all', 'menu_customers_active']);

        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
            'send_wa' => 'nullable|boolean',
        ]);

        $email = trim(strtolower($validated['email']));
        $password = $validated['password'];
        $sendWa = $request->boolean('send_wa', true);

        // Cek apakah email sudah terdaftar di tabel users
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            // Lindungi akun Admin / Super Admin / Staf agar password & role-nya tidak tertimpa dari form pelanggan
            $protectedStaffRoles = [
                'admin', 'superadmin', 'super admin', 'super-admin',
                'noc', 'teknisi', 'teknisi-2', 'maintenance', 'maintenance-1', 'teknisi tim serbu',
                'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'collector', 'penagih',
            ];
            $existingRole = strtolower(trim((string) ($existingUser->role ?? '')));
            $isProtectedStaff = in_array($existingRole, $protectedStaffRoles, true)
                || (method_exists($existingUser, 'hasAnyRole') && $existingUser->hasAnyRole($protectedStaffRoles));

            if ($isProtectedStaff && (int) $customer->user_id !== (int) $existingUser->id) {
                return back()->withErrors([
                    'email' => 'Email ini sudah terdaftar sebagai akun Admin / Staf internal. Gunakan email khusus pelanggan agar tidak menimpa akses staf.'
                ]);
            }

            // Cek apakah user ini sudah terikat dengan pelanggan LAIN
            $otherCustomer = Customer::where('user_id', $existingUser->id)
                ->where('id', '!=', $customer->id)
                ->first();

            if ($otherCustomer) {
                return back()->withErrors([
                    'email' => "Email ini sudah digunakan oleh akun pelanggan lain ({$otherCustomer->name} - {$otherCustomer->customer_code})."
                ]);
            }

            // Tautkan akun user yang sudah ada ke pelanggan ini
            DB::transaction(function () use ($customer, $existingUser, $email, $password) {
                $companyId = $customer->company_id ?: ($existingUser->company_id ?: 1);
                $role = \App\Models\Role::firstOrCreate([
                    'name' => 'customer',
                    'company_id' => $companyId,
                    'guard_name' => 'web',
                ]);
                if (method_exists($existingUser, 'hasRole') && !$existingUser->hasRole('customer')) {
                    $existingUser->assignRole($role);
                }

                $updateData = ['is_active' => true];
                if (empty($existingUser->company_id) && !empty($customer->company_id)) {
                    $updateData['company_id'] = $customer->company_id;
                }
                $sanitizedPhone = User::sanitizePhone($customer->phone);
                if (empty($existingUser->phone) && $sanitizedPhone !== null) {
                    $updateData['phone'] = $sanitizedPhone;
                }
                if (!empty($password)) {
                    $updateData['password'] = bcrypt($password);
                }
                $existingUser->update($updateData);

                $custUpdate = [
                    'user_id' => $existingUser->id,
                    'email' => $email,
                ];
                if (!empty($password) && \Illuminate\Support\Facades\Schema::hasColumn('customers', 'portal_initial_password')) {
                    $custUpdate['portal_initial_password'] = \Illuminate\Support\Facades\Crypt::encryptString($password);
                }
                $customer->update($custUpdate);
                \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
            });
        } else {
            // Jika user belum ada, buat user baru dengan company_id & phone pelanggan
            DB::transaction(function () use ($customer, $email, $password) {
                $user = User::create([
                    'company_id' => $customer->company_id,
                    'name' => mb_substr(trim((string) $customer->name) ?: ('Pelanggan #' . $customer->id), 0, 255),
                    'email' => $email,
                    'phone' => User::sanitizePhone($customer->phone),
                    'password' => bcrypt($password),
                    'role' => 'customer',
                    'is_active' => true,
                ]);

                $role = \App\Models\Role::firstOrCreate([
                    'name' => 'customer',
                    'company_id' => $customer->company_id ?: 1,
                    'guard_name' => 'web',
                ]);
                $user->assignRole($role);

                $custCreateUpdate = [
                    'user_id' => $user->id,
                    'email' => $email,
                ];
                if (!empty($password) && \Illuminate\Support\Facades\Schema::hasColumn('customers', 'portal_initial_password')) {
                    $custCreateUpdate['portal_initial_password'] = \Illuminate\Support\Facades\Crypt::encryptString($password);
                }
                $customer->update($custCreateUpdate);
                \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
            });
        }

        $customer->refresh();
        $customer->loadMissing(['package', 'ont', 'onts']);

        // Deteksi Fasilitas Hotspot Gratis Pelanggan (jika ada)
        $hotspotUser = null;
        $hotspotPassword = null;
        $hasFreeHotspot = false;

        $ont = $customer->ont 
            ?? ($customer->ont_id ? \App\Models\Ont::find($customer->ont_id) : null)
            ?? $customer->onts()->latest('id')->first();

        if ($ont && $ont->free_hotspot && !empty($ont->hotspot_user)) {
            $hasFreeHotspot = true;
            $hotspotUser = $ont->hotspot_user;
            $hotspotPassword = $ont->hotspot_password;
        }

        if (!$hasFreeHotspot) {
            $freeVoucher = \App\Models\Voucher::where('customer_id', $customer->id)
                ->where(function ($q) {
                    $q->where('is_free', true)
                        ->orWhereHas('profile', fn($p) => $p->where('is_customer_free', true));
                })
                ->latest('id')
                ->first();

            if ($freeVoucher && !empty($freeVoucher->username)) {
                $hasFreeHotspot = true;
                $hotspotUser = $freeVoucher->username;
                $hotspotPassword = $freeVoucher->password;
            }
        }

        // Generate URL Portal dan Pesan WhatsApp (mengikuti subdomain perusahaan pelanggan)
        $loginUrl = \App\Support\CompanyDomain::urlForCompany($customer->company_id, '/login?portal=customer');
        $waMessage = $this->formatClientAreaAccountWaMessage(
            $customer,
            $email,
            $password,
            $hotspotUser,
            $hotspotPassword
        );

        // Format nomor HP WhatsApp pelanggan (ambil nomor pertama yang valid bila ada beberapa nomor)
        $cleanPhone = self::normalizeWaPhone($customer->phone);

        $waSent = false;
        $waStatusMessage = '';

        if (!empty($cleanPhone)) {
            if ($sendWa) {
                try {
                    $waService = app(\App\Services\WhatsAppGatewayService::class);
                    $res = $waService->sendMessage($cleanPhone, $waMessage);
                    if (!empty($res['success'])) {
                        $waSent = true;
                        $waStatusMessage = "Pesan WhatsApp berhasil terkirim otomatis ke {$cleanPhone}.";
                    } else {
                        $rawMsg = (string) ($res['message'] ?? '');
                        if (stripos($rawMsg, 'cURL error') !== false || stripos($rawMsg, 'Connection refused') !== false) {
                            $waStatusMessage = "Gateway WhatsApp otomatis sedang offline. Gunakan tombol 'Buka / Kirim WhatsApp' di bawah untuk mengirim detail login ke {$cleanPhone}.";
                        } else {
                            $waStatusMessage = $rawMsg ?: 'Gateway WhatsApp tidak merespons atau sedang offline.';
                        }
                        \Log::warning("[createAccount] WA Gateway returned error for {$cleanPhone}: " . json_encode($res));
                    }
                } catch (\Throwable $e) {
                    \Log::warning("[createAccount] WA exception for {$cleanPhone}: " . $e->getMessage());
                    $waStatusMessage = "Gateway WhatsApp otomatis sedang offline. Gunakan tombol 'Buka / Kirim WhatsApp' di bawah untuk mengirim detail login ke {$cleanPhone}.";
                }
            } else {
                $waStatusMessage = 'Pengiriman otomatis via gateway dinonaktifkan.';
            }
        } else {
            $waStatusMessage = 'Nomor WhatsApp pelanggan belum tercatat di data profil.';
        }

        try {
            \App\Models\AuditLog::createLog('Buat Akun Portal', $customer, $customer->status, $customer->status, "Membuat/menautkan akun Client Area ({$email})" . ($hasFreeHotspot ? " dengan Hotspot Gratis ({$hotspotUser})" : ""));
        } catch (\Throwable $e) {
            \Log::warning('[createAccount] AuditLog Error: ' . $e->getMessage());
        }

        $successMsg = "Akun login Client Area untuk {$customer->name} berhasil dibuat.";
        if ($waSent) {
            $successMsg .= " 💬 Notifikasi WhatsApp otomatis terkirim ke {$cleanPhone}.";
        }

        return back()
            ->with('success', $successMsg)
            ->with('client_account_created', [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'phone' => $cleanPhone,
                'email' => $email,
                'password' => $password,
                'login_url' => $loginUrl,
                'has_free_hotspot' => $hasFreeHotspot,
                'hotspot_user' => $hotspotUser,
                'hotspot_password' => $hotspotPassword,
                'wa_message' => $waMessage,
                'wa_sent' => $waSent,
                'wa_status_message' => $waStatusMessage,
            ]);
    }

    /**
     * Format template pesan WhatsApp notifikasi pembuatan akun Client Area & Hotspot Gratis (jika ada)
     */
    public function formatClientAreaAccountWaMessage(
        Customer $customer,
        string $email,
        string $password,
        ?string $hotspotUser = null,
        ?string $hotspotPassword = null
    ): string {
        $brand = \App\Support\CompanyDomain::companyBrandProfile($customer->company_id);
        $companyName = $brand['name'];
        $companyPhone = $brand['phone'] ?: '088976397034';
        $loginUrl = \App\Support\CompanyDomain::urlForCompany($customer->company_id, '/login?portal=customer');
        $packageName = $customer->package?->name ?? 'Internet Broadband';

        $msg = "🌐 *INFORMASI AKUN CLIENT AREA & LAYANAN INTERNET*\n";
        $msg .= "🏢 *{$companyName}*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "Halo Bapak/Ibu *{$customer->name}*,\n";
        $msg .= "Terima kasih telah berlangganan layanan internet bersama *{$companyName}*.\n\n";

        $msg .= "Akun login Anda untuk mengakses *Client Area (Portal Pelanggan)* telah aktif:\n\n";
        $msg .= "👤 *DETAIL LOGIN CLIENT AREA:*\n";
        $msg .= "• Link Portal: {$loginUrl}\n";
        $msg .= "• Username (Email): `{$email}`\n";
        $msg .= "• Password: `{$password}`\n";
        $msg .= "• ID Pelanggan: `{$customer->customer_code}`\n";
        $msg .= "• Paket Layanan: *{$packageName}*\n\n";

        $msg .= "📱 *Fasilitas di Client Area Pelanggan:*\n";
        $msg .= "✓ Cek status & rincian paket internet Anda\n";
        $msg .= "✓ Cek tagihan bulanan & riwayat pembayaran\n";
        $msg .= "✓ Lapor gangguan / kirim tiket kendala teknis mandiri\n";

        if (!empty($hotspotUser)) {
            $hotspotPassText = !empty($hotspotPassword) ? "`{$hotspotPassword}`" : "_Tanpa Password_";
            $msg .= "\n━━━━━━━━━━━━━━━━━━━━\n";
            $msg .= "🎁 *FASILITAS HOTSPOT GRATIS:*\n";
            $msg .= "Sebagai nilai tambah pelanggan kami, Anda mendapatkan akses WiFi Hotspot gratis:\n";
            $msg .= "• Username Hotspot: `{$hotspotUser}`\n";
            $msg .= "• Password Hotspot: {$hotspotPassText}\n";
            $msg .= "_(Dapat digunakan untuk login di jaringan WiFi Hotspot {$companyName})_\n";
        }

        $msg .= "\n━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "🔒 *Tips Keamanan Akun:*\n";
        $msg .= "Simpan informasi akun ini dengan baik. Demi keamanan, Anda disarankan untuk segera mengganti password setelah berhasil login pertama kali.\n";

        if (!empty($companyPhone)) {
            $msg .= "\n📞 Kontak Layanan / CS: *{$companyPhone}*\n";
        }

        $msg .= "\nSalam hangat,\n*{$companyName}*";

        return $msg;
    }

    /**
     * Update akun login pelanggan (password dan email)
     */
    public function resetPassword(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_edit', 'menu_customers_all', 'menu_customers_active']);

        $validated = $request->validate([
            'email' => 'nullable|email|unique:users,email,' . $customer->user_id,
            'password' => 'nullable|string|min:6',
        ]);

        if (!$customer->user_id || !$customer->user) {
            return back()->with('error', 'Pelanggan ini belum memiliki akun.');
        }

        // Lindungi akun Admin / Super Admin / Staf internal yang tertaut hybrid ke pelanggan agar password-nya tidak dapat direset dari halaman pelanggan
        $targetUser = $customer->user;
        $targetRoleLower = strtolower(trim((string) $targetUser->role));
        $protectedStaffRoles = [
            'admin', 'superadmin', 'super admin', 'super-admin',
            'noc', 'teknisi', 'teknisi-2', 'maintenance', 'maintenance-1', 'teknisi tim serbu',
            'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'hrd & finance',
        ];
        $actor = $request->user();
        $actorIsSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        if (
            !$actorIsSuperAdmin && (
                $targetUser->id === 1
                || in_array($targetRoleLower, $protectedStaffRoles, true)
                || (method_exists($targetUser, 'hasAnyRole') && $targetUser->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
            )
        ) {
            abort(403, 'Akun login ini milik Staf/Administrator internal yang dilindungi dan hanya dapat diubah melalui Manajemen User.');
        }

        $userUpdates = [];
        if (!empty($validated['password'])) {
            $userUpdates['password'] = bcrypt($validated['password']);
        }
        if (!empty($validated['email'])) {
            $userUpdates['email'] = $validated['email'];
            // Update customer email to match
            $customer->update(['email' => $validated['email']]);
        }

        if (!empty($userUpdates)) {
            $customer->user->update($userUpdates);
            return back()->with('success', 'Data akun login pelanggan berhasil diubah.');
        }

        return back()->with('info', 'Tidak ada perubahan pada akun login.');
    }

    /**
     * Normalisasi nomor HP/WhatsApp ke format internasional (default 62 untuk Indonesia).
     */
    public static function normalizeWaPhone(?string $phone): string
    {
        if ($phone === null) {
            return '';
        }

        $primaryPhone = User::sanitizePhone($phone, 25) ?? '';
        $digits = preg_replace('/\D+/', '', $primaryPhone);
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0062')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        return $digits;
    }

    /**
     * Deteksi kredensial fasilitas Hotspot Gratis pelanggan dari ONT atau tabel vouchers.
     */
    public function resolveFreeHotspotCredentials(Customer $customer): array
    {
        $customer->loadMissing(['ont', 'onts']);

        $ont = $customer->ont
            ?? ($customer->ont_id ? \App\Models\Ont::find($customer->ont_id) : null)
            ?? $customer->onts()->latest('id')->first();

        if ($ont && $ont->free_hotspot && !empty($ont->hotspot_user)) {
            return [
                'has_free_hotspot' => true,
                'username' => (string) $ont->hotspot_user,
                'password' => $ont->hotspot_password !== null ? (string) $ont->hotspot_password : '',
                'vlan_id' => $ont->hotspot_vlan_id ? (string) $ont->hotspot_vlan_id : null,
            ];
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('vouchers')) {
                $freeVoucher = \App\Models\Voucher::where('customer_id', $customer->id)
                    ->where(function ($q) {
                        $q->where('is_free', true)
                            ->orWhereHas('profile', fn ($p) => $p->where('is_customer_free', true));
                    })
                    ->latest('id')
                    ->first();

                if ($freeVoucher && !empty($freeVoucher->username)) {
                    return [
                        'has_free_hotspot' => true,
                        'username' => (string) $freeVoucher->username,
                        'password' => $freeVoucher->password !== null ? (string) $freeVoucher->password : '',
                        'vlan_id' => $ont?->hotspot_vlan_id ? (string) $ont->hotspot_vlan_id : null,
                    ];
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('[resolveFreeHotspotCredentials] Voucher lookup warning: ' . $e->getMessage());
        }

        return [
            'has_free_hotspot' => false,
            'username' => null,
            'password' => null,
            'vlan_id' => null,
        ];
    }

    /**
     * Format pesan WhatsApp lengkap & modular untuk pelanggan:
     * Portal Client Area, Layanan/Paket, WiFi (SSID & Sandi), Hotspot Gratis, Tagihan, dan Info Teknis (opsional).
     */
    public function formatCustomerPortalInfoWaMessage(Customer $customer, array $options = []): string
    {
        $customer->loadMissing(['package', 'areaModel', 'ont', 'user']);

        $brand = \App\Support\CompanyDomain::companyBrandProfile($customer->company_id);
        $companyName = $brand['name'];
        $companyPhone = $brand['phone'];
        $loginUrl = \App\Support\CompanyDomain::urlForCompany($customer->company_id, '/login?portal=customer');
        $checkBillUrl = \App\Support\CompanyDomain::urlForCompany($customer->company_id, '/login');
        $greeting = \App\Services\WhatsAppGatewayService::getTimeGreeting();

        $includePortal = (bool) ($options['include_portal'] ?? true);
        $includeService = (bool) ($options['include_service'] ?? true);
        $includeWifi = (bool) ($options['include_wifi'] ?? true);
        $includeHotspot = (bool) ($options['include_hotspot'] ?? true);
        $includeBilling = (bool) ($options['include_billing'] ?? false);
        $includeTechnical = (bool) ($options['include_technical'] ?? false);

        $email = isset($options['email']) ? trim((string) $options['email']) : ($customer->user?->email ?? '');
        $plainPassword = isset($options['password']) && $options['password'] !== '' ? (string) $options['password'] : null;

        $msg = "🌐 *INFORMASI PORTAL CLIENT AREA & LAYANAN INTERNET*\n";
        $msg .= "🏢 *{$companyName}*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "Selamat {$greeting} Bapak/Ibu *{$customer->name}*,\n";
        $msg .= "Terima kasih telah menggunakan layanan internet *{$companyName}*. Berikut informasi akun & layanan Anda:\n";

        if ($includePortal) {
            $msg .= "\n👤 *PORTAL PELANGGAN (CLIENT AREA):*\n";
            $msg .= "• Link Login Portal: {$loginUrl}\n";
            $msg .= "• Pilih Portal: *Pelanggan*\n";
            if ($email !== '') {
                $msg .= "• Email / Username: `{$email}`\n";
                if ($plainPassword !== null) {
                    $msg .= "• Password: `{$plainPassword}`\n";
                } else {
                    $msg .= "• Password: _Gunakan password akun Anda saat ini (hubungi admin jika lupa untuk reset password)_\n";
                }
            } else {
                $msg .= "• Status Akun Login: _Belum dibuat (hubungi admin untuk pembuatan akun login)_\n";
            }
            $msg .= "✓ Cek rincian paket, tagihan bulanan, riwayat bayar & lapor gangguan mandiri\n";
        }

        if ($includeService) {
            $packageName = $customer->service_status === 'free_home'
                ? 'Free Home (Voucher Rumahan)'
                : ($customer->is_reseller && !$customer->package
                    ? 'Khusus Reseller Voucher'
                    : ($customer->package?->name ?? 'Internet Broadband'));
            $serviceLabel = match ($customer->service_status) {
                'free_home' => 'Free Home (Rp 0)',
                'gratis' => 'Gratis (Rp 0)',
                default => 'Berbayar',
            };
            $billingTypeLabel = $customer->billing_type === 'pascabayar' ? 'Pasca Bayar' : 'Prabayar';
            $areaName = $customer->areaModel?->name ?? $customer->area ?? '-';

            $msg .= "\n📦 *DETAIL LAYANAN INTERNET:*\n";
            $msg .= "• ID Pelanggan: `{$customer->customer_code}`\n";
            $msg .= "• Paket Internet: *{$packageName}*\n";
            $msg .= "• Status Layanan: *{$serviceLabel}* ({$billingTypeLabel})\n";
            $msg .= "• Wilayah / Area: {$areaName}\n";
            if (!empty($customer->activation_date)) {
                $msg .= "• Tanggal Aktivasi: " . date('d M Y', strtotime((string) $customer->activation_date)) . "\n";
            }
        }

        if ($includeWifi) {
            $wifiSsid = trim((string) ($customer->ont?->wifi_ssid ?: ($customer->wifi_ssid ?? '')));
            $wifiPass = trim((string) ($customer->ont?->wifi_password ?: ($customer->wifi_password ?? '')));
            if ($wifiSsid !== '' || $wifiPass !== '') {
                $msg .= "\n📶 *WIFI RUMAH (SSID & SANDI):*\n";
                $msg .= "• Nama WiFi (SSID): `" . ($wifiSsid !== '' ? $wifiSsid : '-') . "`\n";
                $msg .= "• Password WiFi: `" . ($wifiPass !== '' ? $wifiPass : '-') . "`\n";
            }
        }

        if ($includeHotspot) {
            $hotspot = $this->resolveFreeHotspotCredentials($customer);
            if (!empty($hotspot['has_free_hotspot']) && !empty($hotspot['username'])) {
                $hsPassText = $hotspot['password'] !== '' ? "`{$hotspot['password']}`" : '_Tanpa Password_';
                $msg .= "\n🎁 *GRATIS 1 USER HOTSPOT AKTIF:*\n";
                $msg .= "• Username Hotspot: `{$hotspot['username']}`\n";
                $msg .= "• Password Hotspot: {$hsPassText}\n";
                if (!empty($hotspot['vlan_id'])) {
                    $msg .= "• VLAN Hotspot: {$hotspot['vlan_id']}\n";
                }
                $msg .= "_(Dapat dipakai login pada jaringan WiFi Hotspot {$companyName})_\n";
            }
        }

        if ($includeBilling) {
            $unpaidInvoices = collect();
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('invoices')) {
                    $unpaidInvoices = \App\Models\Invoice::where('customer_id', $customer->id)
                        ->where('is_reseller_balance', false)
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                        ->get(['id', 'invoice_number', 'total_amount', 'due_date']);
                }
            } catch (\Throwable $e) {
            }

            $msg .= "\n💳 *INFORMASI TAGIHAN:*\n";
            if ($unpaidInvoices->isNotEmpty()) {
                $totalUnpaid = (float) $unpaidInvoices->sum('total_amount');
                $msg .= "• Tagihan Belum Lunas: *{$unpaidInvoices->count()} tagihan* (*Rp " . number_format($totalUnpaid, 0, ',', '.') . "*)\n";
            } else {
                $msg .= "• Status Tagihan: *Lunas / Tidak ada tunggakan*\n";
            }
            $msg .= "• Cek & Bayar Tagihan Cepat: {$checkBillUrl}\n";
            $msg .= "  _(Pilih menu Cek & Bayar Tagihan lalu masukkan ID `{$customer->customer_code}` atau nomor WA Anda)_\n";
        }

        if ($includeTechnical && $customer->ont) {
            $pppoeUser = $customer->ont->pppoe_user ?: ($customer->pppoe_username ?: '-');
            $pppoePass = $customer->ont->pppoe_password ?: ($customer->pppoe_password ?: '-');
            $accessMode = $customer->ont->access_mode ?: 'PPPOE';
            $vlanId = $customer->ont->vlan_id ?: ($customer->ont->hotspot_vlan_id ?: '-');
            $ipLogin = $customer->ont->ip_login ?: '192.168.1.1';
            $ontUser = $customer->ont->login_user ?: 'admin';
            $ontPass = $customer->ont->login_password ?: '-';

            $msg .= "\n⚙️ *INFO TEKNIS PERANGKAT & ONT:*\n";
            $msg .= "• Mode Akses: *{$accessMode}* (VLAN: {$vlanId})\n";
            $msg .= "• Akun PPPoE/Dial-up: `{$pppoeUser}` / `{$pppoePass}`\n";
            $msg .= "• Akses Router ONT: {$ipLogin} (User: `{$ontUser}` | Pass: `{$ontPass}`)\n";
        }

        $msg .= "\n━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "🔒 *Keamanan:* Simpan informasi ini dengan baik dan jangan bagikan password Anda kepada pihak lain.";
        if ($companyPhone !== '') {
            $msg .= "\n📞 Layanan & Bantuan CS: *{$companyPhone}*";
        }

        return $msg;
    }

    /**
     * Kirim informasi Portal Client Area, WiFi, Hotspot Gratis, Tagihan, dll ke pelanggan via WhatsApp
     * (mendukung pengiriman langsung WA Gateway maupun link WhatsApp Web/App, plus buat akun / reset password otomatis).
     */
    public function sendPortalInfoWa(Request $request, Customer $customer)
    {
        if (auth()->check()) {
            $authUser = auth()->user();
            $role = strtolower(trim((string) ($authUser->role ?? '')));
            if (in_array($role, ['customer', 'reseller', 'affiliate'], true)
                && !(method_exists($authUser, 'hasRole') && $authUser->hasRole('admin'))
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki hak akses untuk mengirim informasi akun pelanggan.',
                ], 403);
            }
        }

        if ($request->filled('email')) {
            $request->merge(['email' => trim(strtolower((string) $request->input('email')))]);
        }

        $validated = $request->validate([
            'phone' => 'nullable|string|max:40',
            'mode' => 'required|in:info_only,send_only,create_and_send,reset_and_send',
            'delivery' => 'required|in:gateway,wa_link',
            'email' => 'nullable|email|max:255',
            'password' => 'nullable|string|min:6|max:100',
            'include_portal' => 'nullable|boolean',
            'include_service' => 'nullable|boolean',
            'include_wifi' => 'nullable|boolean',
            'include_hotspot' => 'nullable|boolean',
            'include_billing' => 'nullable|boolean',
            'include_technical' => 'nullable|boolean',
            'custom_message' => 'nullable|string|max:4000',
        ], [
            'email.email' => 'Format alamat email login tidak valid.',
            'password.min' => 'Password minimal harus terdiri dari 6 karakter.',
        ]);

        $customer->loadMissing(['package', 'areaModel', 'ont', 'user']);

        $rawPhone = !empty($validated['phone']) ? $validated['phone'] : ($customer->phone ?: ($customer->user?->phone ?: ''));
        $normalizedPhone = self::normalizeWaPhone($rawPhone);

        if ($normalizedPhone === '' || strlen($normalizedPhone) < 9 || strlen($normalizedPhone) > 15) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp pelanggan tidak valid atau belum diisi. Masukkan nomor WA aktif (contoh: 082121304028).',
            ], 422);
        }

        $mode = $validated['mode'];
        $delivery = $validated['delivery'];
        $plainPasswordForMsg = null;
        $accountAction = 'none';

        try {
            $finalEmail = DB::transaction(function () use (
                $customer,
                $validated,
                $mode,
                $normalizedPhone,
                &$plainPasswordForMsg,
                &$accountAction
            ) {
                $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'customer']);

                if ($mode === 'create_and_send') {
                    $email = trim(strtolower((string) ($validated['email'] ?? '')));
                    $password = (string) ($validated['password'] ?? '');

                    if ($email === '' || $password === '') {
                        throw new \InvalidArgumentException('Email login dan password baru (min. 6 karakter) wajib diisi untuk membuat akun Client Area.');
                    }

                    if ($customer->user) {
                        $emailTaken = User::where('email', $email)
                            ->where('id', '!=', $customer->user->id)
                            ->exists();
                        if ($emailTaken) {
                            throw new \InvalidArgumentException('Email ini sudah digunakan oleh akun pengguna lain.');
                        }

                        $customer->user->update([
                            'email' => $email,
                            'password' => \Illuminate\Support\Facades\Hash::make($password),
                            'is_active' => true,
                            'phone' => User::sanitizePhone($customer->user->phone) ?: User::sanitizePhone($normalizedPhone),
                        ]);

                        if (method_exists($customer->user, 'hasRole') && !$customer->user->hasRole('customer')) {
                            $customer->user->assignRole($role);
                        }

                        $customer->update(['email' => $email]);
                        $plainPasswordForMsg = $password;
                        $accountAction = 'reset';
                        return $email;
                    }

                    $existingUser = User::where('email', $email)->first();
                    if ($existingUser) {
                        $otherCustomer = Customer::where('user_id', $existingUser->id)
                            ->where('id', '!=', $customer->id)
                            ->first();
                        if ($otherCustomer) {
                            throw new \InvalidArgumentException("Email ini sudah digunakan oleh pelanggan lain ({$otherCustomer->name} - {$otherCustomer->customer_code}).");
                        }

                        if (method_exists($existingUser, 'hasRole') && !$existingUser->hasRole('customer')) {
                            $existingUser->assignRole($role);
                        }

                        $existingUser->update([
                            'password' => \Illuminate\Support\Facades\Hash::make($password),
                            'is_active' => true,
                            'phone' => User::sanitizePhone($existingUser->phone) ?: User::sanitizePhone($normalizedPhone),
                        ]);

                        $customer->update([
                            'user_id' => $existingUser->id,
                            'email' => $email,
                        ]);
                        \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
                    } else {
                        $user = User::create([
                            'company_id' => $customer->company_id ?: 1,
                            'name' => mb_substr(trim((string) $customer->name) ?: ('Pelanggan #' . $customer->id), 0, 255),
                            'email' => $email,
                            'password' => \Illuminate\Support\Facades\Hash::make($password),
                            'phone' => User::sanitizePhone($customer->phone) ?: User::sanitizePhone($normalizedPhone),
                            'role' => 'customer',
                            'is_active' => true,
                        ]);
                        $user->assignRole($role);

                        $customer->update([
                            'user_id' => $user->id,
                            'email' => $email,
                        ]);
                        \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
                    }

                    $plainPasswordForMsg = $password;
                    $accountAction = 'created';
                    return $email;
                }

                if ($mode === 'reset_and_send') {
                    if (!$customer->user) {
                        throw new \InvalidArgumentException('Pelanggan ini belum memiliki akun Client Area. Pilih mode Buat Akun Otomatis & Kirim.');
                    }

                    $password = (string) ($validated['password'] ?? '');
                    if ($password === '') {
                        throw new \InvalidArgumentException('Password baru (min. 6 karakter) wajib diisi untuk reset password.');
                    }

                    $email = !empty($validated['email'])
                        ? trim(strtolower((string) $validated['email']))
                        : $customer->user->email;

                    if ($email !== $customer->user->email) {
                        $emailTaken = User::where('email', $email)
                            ->where('id', '!=', $customer->user->id)
                            ->exists();
                        if ($emailTaken) {
                            throw new \InvalidArgumentException('Email ini sudah digunakan oleh akun pengguna lain.');
                        }
                    }

                    $customer->user->update([
                        'email' => $email,
                        'password' => \Illuminate\Support\Facades\Hash::make($password),
                        'is_active' => true,
                    ]);

                    if (method_exists($customer->user, 'hasRole') && !$customer->user->hasRole('customer')) {
                        $customer->user->assignRole($role);
                    }

                    if ($customer->email !== $email) {
                        $customer->update(['email' => $email]);
                    }

                    $plainPasswordForMsg = $password;
                    $accountAction = 'reset';
                    return $email;
                }

                // send_only atau info_only (tidak memodifikasi password)
                if ($mode === 'send_only' && $customer->user && !$customer->user->is_active) {
                    $customer->user->update(['is_active' => true]);
                }

                return $customer->user?->email ?? '';
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            \Log::error('[CustomerController::sendPortalInfoWa] Account transaction error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses akun Client Area pelanggan: ' . $e->getMessage(),
            ], 500);
        }

        $freshCustomer = $customer->fresh(['package', 'areaModel', 'ont', 'user']);
        $loginUrl = \App\Support\CompanyDomain::urlForCompany($freshCustomer->company_id, '/login?portal=customer');

        $customMessage = trim((string) ($validated['custom_message'] ?? ''));
        if ($customMessage !== '') {
            $finalMessage = str_replace(
                ['{{email}}', '{{password}}', '{{login_url}}'],
                [$finalEmail, (string) ($plainPasswordForMsg ?? ''), $loginUrl],
                $customMessage
            );
        } else {
            $finalMessage = $this->formatCustomerPortalInfoWaMessage($freshCustomer, [
                'include_portal' => $request->boolean('include_portal', true),
                'include_service' => $request->boolean('include_service', true),
                'include_wifi' => $request->boolean('include_wifi', true),
                'include_hotspot' => $request->boolean('include_hotspot', true),
                'include_billing' => $request->boolean('include_billing', false),
                'include_technical' => $request->boolean('include_technical', false),
                'email' => $finalEmail,
                'password' => $plainPasswordForMsg,
            ]);
        }

        $waUrl = 'https://api.whatsapp.com/send?phone=' . $normalizedPhone . '&text=' . rawurlencode($finalMessage);

        $auditParts = ["Kirim info portal/layanan ke WA {$normalizedPhone}"];
        if ($finalEmail !== '') {
            $auditParts[] = "email: {$finalEmail}";
        }
        if ($accountAction === 'created') {
            $auditParts[] = 'akun Client Area dibuat';
        } elseif ($accountAction === 'reset') {
            $auditParts[] = 'password Client Area direset';
        }
        $auditParts[] = $delivery === 'gateway' ? 'via WA Gateway' : 'via link WhatsApp';
        $auditNote = implode(' • ', $auditParts);

        if ($delivery === 'gateway') {
            $sendRes = ['success' => false, 'message' => 'WhatsApp Gateway tidak merespons.'];
            try {
                $waService = app(\App\Services\WhatsAppGatewayService::class);
                $sendRes = $waService->sendMessage($normalizedPhone, $finalMessage);
            } catch (\Throwable $e) {
                \Log::warning("[CustomerController::sendPortalInfoWa] WA Gateway exception for {$normalizedPhone}: " . $e->getMessage());
                $sendRes = [
                    'success' => false,
                    'message' => 'Koneksi ke WA Gateway gagal: ' . $e->getMessage(),
                ];
            }

            $gatewaySent = !empty($sendRes['success']);

            try {
                \App\Models\AuditLog::createLog(
                    'Kirim Info Portal Pelanggan WA',
                    $freshCustomer,
                    $freshCustomer->status,
                    $freshCustomer->status,
                    $auditNote . ($gatewaySent ? ' (Terkirim)' : ' (Gateway offline/gagal)')
                );
            } catch (\Throwable $e) {
                \Log::warning('[CustomerController::sendPortalInfoWa] AuditLog error: ' . $e->getMessage());
            }

            if ($gatewaySent) {
                $msgText = "Informasi portal & layanan berhasil dikirim via WhatsApp Gateway ke {$normalizedPhone}.";
                if ($accountAction === 'created') {
                    $msgText = "Akun Client Area dibuat & informasi lengkap berhasil dikirim via WhatsApp Gateway ke {$normalizedPhone}.";
                } elseif ($accountAction === 'reset') {
                    $msgText = "Password Client Area diperbarui & informasi lengkap berhasil dikirim via WhatsApp Gateway ke {$normalizedPhone}.";
                }

                return response()->json([
                    'success' => true,
                    'delivered_via' => 'gateway',
                    'gateway_offline' => false,
                    'message' => $msgText,
                    'phone' => $normalizedPhone,
                    'email' => $finalEmail,
                    'account_action' => $accountAction,
                    'wa_url' => $waUrl,
                    'composed_message' => $finalMessage,
                    'has_account' => (bool) $freshCustomer->user_id,
                ]);
            }

            $fallbackNotice = $accountAction !== 'none'
                ? 'Akun/password Client Area sudah tersimpan di sistem, namun WhatsApp Gateway sedang tidak terhubung. Klik "Buka WhatsApp Web / App Sekarang" untuk langsung mengirim pesannya.'
                : ($sendRes['message'] ?? 'WhatsApp Gateway sedang tidak terhubung. Gunakan tombol "Buka WhatsApp Web / App Sekarang" untuk mengirim secara manual.');

            return response()->json([
                'success' => false,
                'delivered_via' => 'gateway_failed',
                'gateway_offline' => true,
                'message' => $fallbackNotice,
                'gateway_error' => $sendRes['message'] ?? null,
                'phone' => $normalizedPhone,
                'email' => $finalEmail,
                'account_action' => $accountAction,
                'wa_url' => $waUrl,
                'composed_message' => $finalMessage,
                'has_account' => (bool) $freshCustomer->user_id,
            ]);
        }

        // Delivery via wa_link
        try {
            \App\Models\AuditLog::createLog(
                'Kirim Info Portal Pelanggan WA',
                $freshCustomer,
                $freshCustomer->status,
                $freshCustomer->status,
                $auditNote
            );
        } catch (\Throwable $e) {
            \Log::warning('[CustomerController::sendPortalInfoWa] AuditLog error: ' . $e->getMessage());
        }

        $linkMsg = 'Pesan WhatsApp info portal & layanan pelanggan siap dikirim.';
        if ($accountAction === 'created') {
            $linkMsg = 'Akun Client Area dibuat & pesan WhatsApp siap dikirim.';
        } elseif ($accountAction === 'reset') {
            $linkMsg = 'Password Client Area direset & pesan WhatsApp siap dikirim.';
        }

        return response()->json([
            'success' => true,
            'delivered_via' => 'wa_link',
            'gateway_offline' => false,
            'message' => $linkMsg,
            'phone' => $normalizedPhone,
            'email' => $finalEmail,
            'account_action' => $accountAction,
            'wa_url' => $waUrl,
            'composed_message' => $finalMessage,
            'has_account' => (bool) $freshCustomer->user_id,
        ]);
    }

    /**
     * Kirim pesan WhatsApp cepat ke pelanggan dari halaman Status Koneksi Pelanggan (Online/Offline/Isolir).
     */
    public function sendConnectionStatusWa(Request $request, Customer $customer): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Sesi login tidak ditemukan.'], 401);
        }

        // Pastikan isolasi tenant ketat (Mitra hanya bisa kirim ke pelanggan perusahaannya sendiri)
        $isHoldingSuperAdmin = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $userCompanyId = (int) ($user->company_id ?: 1);
        $customerCompanyId = (int) ($customer->company_id ?: 1);
        if (!$isHoldingSuperAdmin && $customerCompanyId !== $userCompanyId) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak: pelanggan bukan milik perusahaan Anda.'], 403);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:4000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'delivery' => ['nullable', 'in:gateway,wa_link'],
            'status_connection' => ['nullable', 'string', 'max:40'],
        ], [
            'message.required' => 'Isi pesan WhatsApp wajib diisi.',
            'message.min' => 'Isi pesan terlalu singkat.',
        ]);

        $rawPhone = trim((string) (($validated['phone'] ?? '') ?: ($customer->phone ?? '')));
        $digits = preg_replace('/\D+/', '', $rawPhone);
        if ($digits === '' || strlen($digits) < 9) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp pelanggan belum terdaftar atau tidak valid.',
            ], 422);
        }
        if (str_starts_with($digits, '0')) {
            $normalizedPhone = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $normalizedPhone = '62' . $digits;
        } else {
            $normalizedPhone = $digits;
        }

        $finalMessage = trim((string) $validated['message']);
        $delivery = (string) ($validated['delivery'] ?? 'gateway');
        $waUrl = 'https://wa.me/' . $normalizedPhone . '?text=' . rawurlencode($finalMessage);
        $connStatus = (string) ($validated['status_connection'] ?? '');

        if ($delivery === 'gateway') {
            $sendRes = ['success' => false, 'message' => 'WhatsApp Gateway tidak merespons.'];
            try {
                $waService = app(\App\Services\WhatsAppGatewayService::class);
                $sendRes = $waService->sendMessage($normalizedPhone, $finalMessage);
            } catch (\Throwable $e) {
                \Log::warning("[CustomerController::sendConnectionStatusWa] WA Gateway exception for {$normalizedPhone}: " . $e->getMessage());
                $sendRes = [
                    'success' => false,
                    'message' => 'Koneksi ke WA Gateway gagal: ' . $e->getMessage(),
                ];
            }

            $gatewaySent = !empty($sendRes['success']);

            try {
                \App\Models\AuditLog::createLog(
                    'Kirim WA Status Koneksi',
                    $customer,
                    $customer->status,
                    $customer->status,
                    "Kirim WA ke {$normalizedPhone}" . ($connStatus ? " (status: {$connStatus})" : '') . ($gatewaySent ? ' via WA Gateway (Terkirim)' : ' via WA Gateway (Gagal/Offline)')
                );
            } catch (\Throwable $e) {
                \Log::warning('[CustomerController::sendConnectionStatusWa] AuditLog error: ' . $e->getMessage());
            }

            return response()->json([
                'success' => $gatewaySent,
                'delivered_via' => 'gateway',
                'gateway_offline' => !$gatewaySent,
                'message' => $gatewaySent
                    ? "Pesan WhatsApp berhasil dikirim ke {$customer->name} ({$normalizedPhone})."
                    : ($sendRes['message'] ?? 'WhatsApp Gateway sedang offline. Gunakan tombol Buka WA Web/App.'),
                'phone' => $normalizedPhone,
                'wa_url' => $waUrl,
            ]);
        }

        try {
            \App\Models\AuditLog::createLog(
                'Kirim WA Status Koneksi',
                $customer,
                $customer->status,
                $customer->status,
                "Buka chat WA ke {$normalizedPhone}" . ($connStatus ? " (status: {$connStatus})" : '') . ' via WA Web/App'
            );
        } catch (\Throwable $e) {
            \Log::warning('[CustomerController::sendConnectionStatusWa] AuditLog error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'delivered_via' => 'wa_link',
            'gateway_offline' => false,
            'message' => 'Link WhatsApp siap dibuka.',
            'phone' => $normalizedPhone,
            'wa_url' => $waUrl,
        ]);
    }

    /**
     * Form edit pelanggan
     */
    public function edit(Customer $customer): Response
    {
        $this->authorizeCustomerStaffAction(request(), ['customers_all_edit', 'customers_active_edit', 'customers_booking_edit', 'customers_survey_edit', 'customers_installed_edit', 'menu_customers_all', 'menu_customers_active']);
        $customer->load(['ont.odp', 'package']);
        
        $areas = \App\Models\Area::orderBy('name')->pluck('name')->all();

        $sales = User::forAssignment()
            ->with(['employee:id,email,phone,name,position'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'role'])
            ->map(function ($u) {
                $pos = $u->job_position;
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'role' => $pos,
                    'job_position' => $pos,
                    'email' => $u->email,
                    'display_name' => "{$u->name} ({$pos})",
                ];
            });

        $user = auth()->user();
        $isAffiliate = \App\Services\AffiliateService::isAffiliateAccount($user);

        $areaModels = \App\Models\Area::whereIn('name', $areas)->orderBy('name')->get();
        $areaCoverageList = $areaModels->map(function ($a) {
            return [
                'id' => $a->id,
                'name' => $a->name,
                'description' => $a->description,
                'address' => $a->address,
                'coverage_villages' => $a->coverage_villages,
                'villages' => $a->coverage_villages_list,
            ];
        })->all();

        $canViewNominal = $this->canViewCustomerNominal(request()->user());
        if (!$canViewNominal) {
            $this->stripCustomerNominalAttributes($customer);
        }

        return Inertia::render('Customers/Edit', [
            'canViewNominal' => $canViewNominal,
            'customer' => $customer,
            'packages' => $this->sanitizePackagesCollection(InternetPackage::active()->get(), $canViewNominal),
            'availableOdps' => Odp::active()->with('odc.olt')->get(),
            'sales' => $sales,
            'areas' => $areas,
            'area_coverage' => $areaCoverageList,
            'master_districts' => \App\Services\GeoLocationMasterService::getMasterDirectory(),
            'districts_list' => \App\Services\GeoLocationMasterService::getDistrictsList(),
            'village_lookup' => \App\Services\GeoLocationMasterService::getVillageLookupMap(),
            'isAffiliate' => $isAffiliate,
            'taxSettings' => [
                'tax_ppn' => (float) \App\Models\Setting::forCompany($customer->company_id ?: null, 'tax_ppn', '0'),
                'tax_bhp' => (float) \App\Models\Setting::forCompany($customer->company_id ?: null, 'tax_bhp', '0'),
                'tax_uso' => (float) \App\Models\Setting::forCompany($customer->company_id ?: null, 'tax_uso', '0'),
            ],
        ]);
    }

    /**
     * Update data pelanggan
     */
    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_all_edit', 'customers_active_edit', 'customers_booking_edit', 'customers_survey_edit', 'customers_installed_edit', 'menu_customers_all', 'menu_customers_active']);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('customers', 'email')->ignore($customer->id),
                function ($attribute, $value, $fail) use ($customer) {
                    $userExists = \App\Models\User::where('email', $value)
                        ->when($customer->user_id, fn($q) => $q->where('id', '!=', $customer->user_id))
                        ->exists();
                    if ($userExists) {
                        $fail('Email ini sudah digunakan oleh akun login sistem lain.');
                    }
                }
            ],
            'address' => 'required|string',
            'area' => 'nullable|string',
            'identity_photo' => 'nullable|image|max:10240',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'package_id' => 'nullable|exists:internet_packages,id',
            'status' => ['required', Rule::in(['booking', 'survey', 'installing', 'active', 'suspended', 'terminated'])],
            'notes' => 'nullable|string',
            'base_amount' => 'nullable|numeric|min:0',
            'registration_date' => 'nullable|date',
            'installation_fee' => 'nullable|numeric|min:0',
            'sales_id' => 'nullable|exists:users,id',
            'referral_code' => 'nullable|string|max:50',
            'billing_type' => 'nullable|in:prabayar,pascabayar',
            'billing_cycle' => 'nullable|in:default,anniversary,calendar,custom_date',
            'billing_day' => 'nullable|integer|min:1|max:28',
            'is_reseller' => 'boolean',
            'reseller_tier' => 'nullable|in:regular,master',
            'reseller_password' => 'nullable|string|min:6',
            'reseller_balance' => 'nullable|numeric|min:0',
            'service_status' => 'nullable|in:berbayar,gratis,free_home',
            'direct_activate' => 'nullable|boolean',
            'pppoe_user' => 'nullable|string|max:120',
            'pppoe_password' => 'nullable|string|max:120',
            'enable_tax' => 'nullable|boolean',
            'tax_ppn' => 'nullable|numeric|min:0|max:100',
            'tax_bhp' => 'nullable|numeric|min:0|max:100',
            'tax_uso' => 'nullable|numeric|min:0|max:100',
        ], [
            'email.unique' => 'Email ini sudah terdaftar pada pelanggan lain. Silakan gunakan email berbeda.',
            'email.email' => 'Format penulisan email tidak valid.',
        ]);

        $canToggleTax = auth()->user()?->can('customers_tax_toggle')
            || auth()->user()?->hasRole('admin')
            || auth()->user()?->hasRole('super admin')
            || auth()->user()?->hasRole('finance');

        if ($canToggleTax && $request->has('enable_tax') && !$request->boolean('enable_tax')) {
            $validated['tax_ppn'] = 0;
            $validated['tax_bhp'] = 0;
            $validated['tax_uso'] = 0;
        } else {
            $globalPpn = (float) \App\Models\Setting::forCompany($customer->company_id ?: null, 'tax_ppn', '0');
            $inputPpn = $request->input('tax_ppn');
            $validated['tax_ppn'] = ($inputPpn !== null && is_numeric($inputPpn) && $canToggleTax)
                ? (float) $inputPpn
                : ($customer->tax_ppn !== null ? (float) $customer->tax_ppn : $globalPpn);
            $validated['tax_bhp'] = (float) ($request->input('tax_bhp') ?? \App\Models\Setting::forCompany($customer->company_id ?: null, 'tax_bhp', '0'));
            $validated['tax_uso'] = (float) ($request->input('tax_uso') ?? \App\Models\Setting::forCompany($customer->company_id ?: null, 'tax_uso', '0'));
        }

        $user = auth()->user();
        $userRole = strtolower(trim($user?->role ?? ''));
        $isSuperAdmin = in_array($userRole, ['admin', 'super admin', 'superadmin', 'super-admin']) 
            || ($user && method_exists($user, 'hasRole') && ($user->hasRole('super admin') || $user->hasRole('admin')))
            || ($user && $user->id === 1);

        if (!$isSuperAdmin) {
            unset($validated['sales_id']);
        } else {
            $validated['sales_id'] = !empty($validated['sales_id']) ? $validated['sales_id'] : null;
        }

        if ($request->hasFile('identity_photo')) {
            $validated['identity_photo'] = $request->file('identity_photo')->store('ktp', 'public');
        }

        // Auto-create new area if not exists in master data
        if (!empty($validated['area'])) {
            $areaModel = \App\Models\Area::findOrCreateFlexible($validated['area']);
            $validated['area_id'] = $areaModel->id;
            $validated['area'] = $areaModel->name;
        }

        // Normalisasi cerdas format alamat agar nama Kecamatan dan Kelurahan/Desa selalu baku & tanpa salah ketik
        if (!empty($validated['address'])) {
            $validated['address'] = preg_replace_callback('/(?:Kec\.?|Kecamatan|matan)\s*([a-zA-Z0-9\s]+?)(?=[,\n\r\.\-]|$)/i', function($m) {
                $norm = \App\Services\GeoLocationMasterService::normalizeDistrict($m[1]);
                return "Kec. " . ($norm ?: trim($m[1]));
            }, $validated['address']);

            $validated['address'] = preg_replace_callback('/(?:Kel\.?|Kelurahan|Desa)\s*([a-zA-Z0-9\s]+?)(?=\s+(?:Kec|Kab|RT|RW|No|\d)|[,\n\r\.\-]|$)/i', function($m) {
                $norm = \App\Services\GeoLocationMasterService::normalizeVillage($m[1]);
                return "Kel. " . ($norm ?: trim($m[1]));
            }, $validated['address']);
        }

        // Jika status berubah ke 'active', set activation_date
        if ($validated['status'] === 'active' && $customer->status !== 'active') {
            $validated['activation_date'] = now()->toDateString();
        }

        $user = auth()->user();
        $isAffiliate = \App\Services\AffiliateService::isAffiliateAccount($user);

        if ($isAffiliate && isset($validated['service_status'])) {
            $validated['service_status'] = 'berbayar';
        }

        $isPureReseller = (!empty($validated['is_reseller']) || $customer->is_reseller) && (empty($validated['package_id']) && (empty($customer->package_id) || array_key_exists('package_id', $validated)));
        if (!empty($validated['is_reseller']) && empty($validated['package_id'])) {
            $isPureReseller = true;
        } elseif (!empty($validated['package_id'])) {
            $isPureReseller = false;
        }

        if ($isPureReseller) {
            $validated['service_status'] = 'gratis';
            $validated['base_amount'] = 0;
            $validated['tax_ppn'] = 0;
            $validated['tax_bhp'] = 0;
            $validated['tax_uso'] = 0;
            $validated['billing_type'] = 'prabayar';
            $validated['billing_cycle'] = 'default';
        }

        $canViewNominal = $this->canViewCustomerNominal($request->user());
        if (!$canViewNominal) {
            // Cegah akun tanpa izin nominal menimpa tarif pokok / biaya pasang yang tersimpan
            unset($validated['base_amount'], $validated['installation_fee']);
        }

        $targetServiceStatus = $validated['service_status'] ?? $customer->service_status;
        if (in_array($targetServiceStatus, ['gratis', 'free_home'])) {
            $validated['base_amount'] = 0;
            if ($targetServiceStatus === 'free_home') {
                $validated['package_id'] = null;
            }
            \App\Models\Invoice::where('customer_id', $customer->id)
                ->where('is_reseller_balance', false)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->delete();
        } else {
            // Berbayar: jika sebelumnya free_home atau paket diubah oleh user tanpa izin edit nominal, sinkronkan tarif dari paket
            if (
                ($customer->service_status === 'free_home' && !empty($validated['package_id']))
                || (!$canViewNominal && !empty($validated['package_id']) && (int) $validated['package_id'] !== (int) $customer->package_id)
            ) {
                $pkg = InternetPackage::find($validated['package_id']);
                if (empty($validated['base_amount']) || $validated['base_amount'] == 0) {
                    $validated['base_amount'] = $pkg?->price ?? 0;
                }
            }
        }

        $hadCuti = !empty($customer->suspend_end);
        DB::transaction(function () use ($customer, $validated, $request, $hadCuti) {
            $customer->update($validated);
            if ($hadCuti && ($validated['status'] ?? null) === 'active') {
                $cutiBilling = app(\App\Services\CutiBillingService::class);
                $cutiBilling->resumeFromCuti($customer, now($cutiBilling->timezone()), auth()->user(), false);
            }
            
            // Sync email login if account exists and email changed
            if ($customer->user_id && isset($validated['email'])) {
                // Pastikan email baru tidak dipakai oleh user lain
                $emailExists = \App\Models\User::where('email', $validated['email'])
                    ->where('id', '!=', $customer->user_id)
                    ->exists();
                
                if (!$emailExists) {
                    $customer->user->update(['email' => $validated['email']]);
                }
            }
            
            if (!empty($validated['is_reseller']) && $validated['is_reseller']) {
                $tier = $request->input('reseller_tier', $customer->reseller?->tier ?? 'regular');
                $isActiveNow = $customer->status === 'active';
                $reseller = $customer->reseller()->firstOrCreate(
                    ['customer_id' => $customer->id],
                    [
                        'user_id' => $customer->user_id,
                        'balance' => (float) ($request->input('reseller_balance', 0)),
                        'is_active' => $isActiveNow,
                        'status' => $isActiveNow ? 'active' : 'pending_installation',
                        'tier' => $tier,
                        'can_sell_vouchers' => true,
                        'can_pay_bills' => true,
                        'referral_code' => $tier === 'master' ? \App\Models\Reseller::generateReferralCode() : null,
                    ]
                );

                if (!$reseller->wasRecentlyCreated) {
                    $resUpdates = [
                        'can_sell_vouchers' => true,
                        'can_pay_bills' => true,
                    ];
                    if ($isActiveNow && !$reseller->is_active) {
                        $resUpdates['is_active'] = true;
                        $resUpdates['status'] = 'active';
                    }
                    if ($customer->user_id && !$reseller->user_id) {
                        $resUpdates['user_id'] = $customer->user_id;
                    }
                    $reseller->update($resUpdates);
                }
            } else {
                if ($customer->reseller) {
                    $customer->reseller()->delete();
                }
            }
        });

        return redirect()->route('customers.show', $customer)
            ->with('success', 'Data pelanggan berhasil diperbarui.');
    }

    /**
     * Hapus permanen satu data pelanggan beserta seluruh relasi & data terhubung
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        $user = auth()->user();
        $canDelete = $user && (
            $user->hasRole('admin') ||
            $user->hasRole('super admin') ||
            $user->hasRole('superadmin') ||
            $user->can('customers_delete') ||
            $user->can('customers_booking_delete') ||
            $user->can('customers_survey_delete') ||
            $user->can('customers_installed_delete') ||
            $user->can('menu_customers_booking') ||
            $user->can('menu_customers_survey') ||
            $user->can('menu_customers_installed') ||
            $user->can('menu_customers_all')
        );

        if (!$canDelete) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk menghapus data pelanggan.');
        }

        $customerName = $customer->name;
        $customerCode = $customer->customer_code;

        DB::transaction(function () use ($customer, $customerName, $customerCode) {
            \App\Models\AuditLog::createLog(
                'Hapus Pelanggan',
                $customer,
                $customer->status,
                'deleted',
                "Pelanggan {$customerName} ({$customerCode}) beserta seluruh perangkat dan data terhubung berhasil dihapus secara bersih."
            );

            // Customer::deleting event otomatis memicu purgeConnectedData()
            $customer->delete();
        });

        if (request()->routeIs('customers.show') || str_contains(url()->previous(), "/customers/{$customer->id}")) {
            return redirect()->route('customers.index')->with('success', "Pelanggan {$customerName} ({$customerCode}) dan seluruh data terhubung berhasil dihapus.");
        }

        return redirect()->back()->with('success', "Pelanggan {$customerName} ({$customerCode}) dan seluruh data terhubung berhasil dihapus.");
    }

    /**
     * Assign ONT ke pelanggan (integrasi Customer ↔ ONT ↔ ODP)
     */
    public function assignOnt(Request $request, Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_installed_report') && !auth()->user()->can('customers_installed_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengisi/mengedit laporan instalasi.');
        }

        // Check if there are any pending material requests
        if (\Illuminate\Support\Facades\Schema::hasTable('material_transactions')) {
            $pendingRequest = \App\Models\MaterialTransaction::where('customer_id', $customer->id)
                ->where('status', 'pending')
                ->where(function($q) {
                    $q->where('purpose', 'like', '%Request%')
                      ->orWhere('transaction_number', 'like', 'REQ-%');
                })
                ->first();

            if ($pendingRequest) {
                return back()->withErrors(['error' => 'Tidak dapat menyelesaikan instalasi karena ada Request Material Tambahan yang belum disetujui Admin.']);
            }
        }

        $ont = Ont::where('customer_id', $customer->id)->first();
        $isEdit = $ont && $ont->start_time; // If start_time exists, it's already installed, so it's an edit

        // Ensure times only have H:i format if they come with seconds
        if ($request->has('start_time') && strlen($request->start_time) > 5) {
            $request->merge(['start_time' => substr($request->start_time, 0, 5)]);
        }
        if ($request->has('end_time') && strlen($request->end_time) > 5) {
            $request->merge(['end_time' => substr($request->end_time, 0, 5)]);
        }
        if ($request->has('rx_power') && filled($request->rx_power)) {
            $parsedRx = \App\Services\DataMigrationService::parseRxPower($request->rx_power);
            $request->merge(['rx_power' => number_format($parsedRx, 2, '.', '')]);
        }

        $custCompany = $customer->company_id
            ? \App\Models\Company::findSafe($customer->company_id)
            : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
        $psbSurveyRequired = !$custCompany || $custCompany->hasFeature('psb_survey_required');
        $ftthRequired = !$custCompany || $custCompany->hasFeature('ftth_required');
        $materialTrackingEnabled = !$custCompany || $custCompany->hasFeature('material_tracking_enabled');

        $rules = [
            'odp_id' => ($ftthRequired ? 'required' : 'nullable') . '|exists:odps,id',
            'port_number' => ($ftthRequired ? 'required' : 'nullable') . '|integer|min:1',
            'rx_power' => ($ftthRequired ? 'required' : 'nullable') . '|string',
            'serial_number' => 'nullable|string|max:120',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i',
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
        ];

        $nowClock = now('Asia/Jakarta')->format('H:i');
        if (!$request->filled('start_time')) {
            $request->merge(['start_time' => $nowClock]);
        }
        if (!$request->filled('end_time')) {
            $request->merge(['end_time' => $request->input('start_time') ?: $nowClock]);
        }

        // Photos are optional (can be uploaded now or edited manually later)
        $rules['photo_odp'] = 'nullable|image|max:10240';
        $rules['photo_installation'] = 'nullable|image|max:10240';
        $rules['photo_ont'] = 'nullable|image|max:10240';
        $rules['photo_customer'] = 'nullable|image|max:10240';
        $rules['photo_redaman'] = 'nullable|image|max:10240';

        $validated = $request->validate($rules);
        if (!empty($validated['rx_power'])) {
            $validated['rx_power'] = number_format(\App\Services\DataMigrationService::parseRxPower($validated['rx_power']), 2, '.', '');
        }
        $wifiSsid = !empty($validated['wifi_ssid']) ? trim($validated['wifi_ssid']) : null;
        $wifiPass = !empty($validated['wifi_password']) ? (string)$validated['wifi_password'] : null;

        if ($request->hasFile('photo_odp')) $validated['photo_odp'] = $request->file('photo_odp')->store('installations', 'public');
        if ($request->hasFile('photo_installation')) $validated['photo_installation'] = $request->file('photo_installation')->store('installations', 'public');
        if ($request->hasFile('photo_ont')) $validated['photo_ont'] = $request->file('photo_ont')->store('installations', 'public');
        if ($request->hasFile('photo_customer')) $validated['photo_customer'] = $request->file('photo_customer')->store('installations', 'public');
        if ($request->hasFile('photo_redaman')) $validated['photo_redaman'] = $request->file('photo_redaman')->store('installations', 'public');

        $odp = !empty($validated['odp_id']) ? Odp::findOrFail($validated['odp_id']) : null;
        $customerAreaId = $customer->area_id ?: ($customer->area ? \App\Models\Area::where('name', $customer->area)->value('id') : null);
        $isFlexibleMitra = $custCompany && !$custCompany->is_holding;
        if (!$isFlexibleMitra && $odp && $odp->area_id && $customerAreaId && (int) $odp->area_id !== (int) $customerAreaId) {
            return back()->withErrors(['odp_id' => 'ODP tidak sesuai dengan Area/Wilayah pelanggan.']);
        }

        if ($validated['end_time'] < $validated['start_time']) {
            return back()->withErrors(['end_time' => 'Jam selesai tidak boleh lebih awal dari jam mulai.']);
        }

        $usageDetails = [];
        try {
            DB::transaction(function () use ($validated, $customer, $odp, $request, $ont, &$usageDetails, $wifiSsid, $wifiPass, $materialTrackingEnabled, $psbSurveyRequired) {
            $ontPayload = [
                'odp_id' => $validated['odp_id'] ?? $ont?->odp_id,
                'port_number' => $validated['port_number'] ?? $ont?->port_number,
                'rx_power' => $validated['rx_power'] ?? null,
                'initial_rx_power' => $ont?->initial_rx_power ?? ($validated['rx_power'] ?? null),
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'photo_odp' => $validated['photo_odp'] ?? $ont?->photo_odp,
                'photo_installation' => $validated['photo_installation'] ?? $ont?->photo_installation,
                'photo_ont' => $validated['photo_ont'] ?? $ont?->photo_ont,
                'photo_customer' => $validated['photo_customer'] ?? $ont?->photo_customer,
                'photo_redaman' => $validated['photo_redaman'] ?? $ont?->photo_redaman,
            ];
            $manualSerial = !empty($validated['serial_number']) ? trim((string) $validated['serial_number']) : null;
            if ($manualSerial) {
                $ontPayload['serial_number'] = $manualSerial;
            }
            if ($wifiSsid !== null) $ontPayload['wifi_ssid'] = $wifiSsid;
            if ($wifiPass !== null) $ontPayload['wifi_password'] = $wifiPass;

            if (!empty($ontPayload['odp_id']) && !empty($ontPayload['port_number'])) {
                $ont = app(\App\Services\SurveyNetworkService::class)->syncInstallation($customer, $ontPayload);
            } else {
                if (!$ont && $manualSerial) {
                    $ont = Ont::where('serial_number', $manualSerial)
                        ->where(fn ($q) => $q->whereNull('customer_id')->orWhere('customer_id', $customer->id))
                        ->first();
                }
                $nonOdpUpdate = array_filter([
                    'customer_id' => $customer->id,
                    'serial_number' => $manualSerial ?: ($ont?->serial_number ?: ('MODEM-' . ($customer->customer_code ?: $customer->id))),
                    'status' => 'active',
                    'rx_power' => $ontPayload['rx_power'],
                    'initial_rx_power' => $ontPayload['initial_rx_power'],
                    'start_time' => $ontPayload['start_time'],
                    'end_time' => $ontPayload['end_time'],
                    'photo_odp' => $ontPayload['photo_odp'],
                    'photo_installation' => $ontPayload['photo_installation'],
                    'photo_ont' => $ontPayload['photo_ont'],
                    'photo_customer' => $ontPayload['photo_customer'],
                    'photo_redaman' => $ontPayload['photo_redaman'],
                    'wifi_ssid' => $ontPayload['wifi_ssid'] ?? null,
                    'wifi_password' => $ontPayload['wifi_password'] ?? null,
                ], fn ($v) => $v !== null);

                if ($ont) {
                    $ont->fill($nonOdpUpdate)->save();
                } elseif (\Illuminate\Support\Facades\Schema::hasTable('onts')) {
                    try {
                        $ont = Ont::create($nonOdpUpdate);
                    } catch (\Throwable $ontCreateEx) {
                        \Log::warning('[assignOnt] Non-ODP ONT stub skipped: ' . $ontCreateEx->getMessage());
                    }
                }
            }

            // Sync WiFi info ke data Customer & auto-audit jika alur sederhana tanpa survey/audit bertingkat
            $customerUpdates = [];
            if ($wifiSsid !== null) $customerUpdates['wifi_ssid'] = $wifiSsid;
            if ($wifiPass !== null) $customerUpdates['wifi_password'] = $wifiPass;
            if (!$psbSurveyRequired && $customer->status === 'installing') {
                $customerUpdates['is_audited'] = true;
            }
            if (!empty($customerUpdates)) {
                $customer->update($customerUpdates);
            }

            // Update status jadwal teknisi ke done jika ada
            $schedules = $customer->technicianSchedules()->where('type', 'installation')->whereIn('status', ['scheduled', 'on_the_way', 'working', 'done'])->get();
            $usageDetails = [];
            
            // Restore previous usage from old MaterialTransaction records if this is an update to prevent double-deduction (both OUT-INSTALASI and OUT-BEKAL / jadwal_instalasi)
            if ($materialTrackingEnabled && \Illuminate\Support\Facades\Schema::hasTable('material_transactions')) {
                $oldTrans = \App\Models\MaterialTransaction::where(function($q) use ($customer) {
                        $q->where('customer_id', $customer->id)
                          ->orWhere(function($q2) use ($customer) {
                              $q2->where('source_type', 'jadwal_instalasi')
                                 ->where('source_id', $customer->id);
                          });
                    })
                    ->where('type', 'out')
                    ->where(function($q) {
                        $q->where('transaction_number', 'like', 'OUT-INSTALASI-%')
                          ->orWhere('transaction_number', 'like', 'OUT-BEKAL-%')
                          ->orWhere('source_type', 'jadwal_instalasi');
                    })
                    ->with('items.material')
                    ->get();

                foreach ($oldTrans as $ot) {
                    $restoreAreaId = $ot->area_id ?: $customer->area_id;
                    if ($ot->status === 'approved' && !$ot->is_migration) {
                        foreach ($ot->items as $oi) {
                            if ($oi->material && (float) $oi->quantity > 0) {
                                \App\Services\MaterialService::restoreOperationalStock(
                                    $oi->material,
                                    (float) $oi->quantity,
                                    $restoreAreaId,
                                    $oi->unit
                                );
                            }
                        }
                    }
                    $ot->skipStockRestoreOnDelete = true;
                    $ot->items()->delete();
                    $ot->delete();
                }

                // Bersihkan & balikkan juga transaksi retur sisa lama (termasuk jika sudah sempat diterima gudang) agar sinkron tanpa double-stock
                if (\Illuminate\Support\Facades\Schema::hasTable('material_handovers')) {
                    \App\Services\MaterialHandoverService::replacePendingOrApprovedReturnHandover(
                        'instalasi',
                        $customer->id,
                        $customer->area_id,
                        $customer->customer_code ?? ('CUST-' . $customer->id)
                    );
                }
            }

            $allocatedDetails = [];
            $returnFormattedDetails = [];
            $returnTrx = null;

            // Handle material usage (hanya jika fitur pelacakan material aktif di perusahaan mitra)
            if ($materialTrackingEnabled && $request->has('materials_returned') && is_array($request->materials_returned)) {
                $items = $request->materials_returned;
                $usedItems = [];
                $returnItems = [];
                $rincianNotesUsed = [];
                $rincianNotesReturn = [];

                foreach ($items as $item) {
                    $assignedQty = isset($item['assigned_qty']) ? (float)$item['assigned_qty'] : 0;
                    $usedQty = isset($item['used_qty']) ? (float)$item['used_qty'] : 0;
                    
                    if ($assignedQty == 0 && $usedQty == 0) continue;

                    $nameLower = strtolower($item['name']);
                    $cleanName = trim(preg_replace('/\s*\(.*?\)\s*/', '', $nameLower));
                    $cleanName = trim(preg_replace('/^test\s+/i', '', $cleanName));
                    $material = \App\Models\Material::where('id', '>', 260)
                        ->where(function ($q) {
                            $q->where('is_active', true)->orWhereNull('is_active');
                        })
                        ->where('name', 'like', "%{$cleanName}%")
                        ->orderByRaw('CASE WHEN is_migration = 0 OR is_migration IS NULL THEN 0 ELSE 1 END')
                        ->first();
                    
                    if (!$material && (str_contains($cleanName, 'kabel') || str_contains($cleanName, 'frecon'))) {
                        $material = \App\Models\Material::where('id', '>', 260)
                            ->where(function ($q) {
                                $q->where('is_active', true)->orWhereNull('is_active');
                            })
                            ->where(function ($q) {
                                $q->where('category', 'Kabel Drop')
                                  ->orWhere('category', 'Kabel')
                                  ->orWhere('name', 'like', '%kabel%')
                                  ->orWhere('name', 'like', '%frecon%');
                            })
                            ->first();
                    }

                    if ($material) {
                        $rawParsedUnit = strtolower(trim((string) ($item['unit'] ?? '')));
                        if ($rawParsedUnit === '' && preg_match('/\((\d+(?:\.\d+)?)\s*([a-zA-Z]+)\)/', (string) $item['name'], $uMatches)) {
                            $rawParsedUnit = strtolower(trim($uMatches[2]));
                        }

                        $unitStr = $material->unit ?: 'pcs';
                        if (!$unitStr || $unitStr === 'pcs') {
                            if (str_contains($nameLower, 'kabel') || str_contains($nameLower, 'meter') || str_contains($nameLower, 'frecon')) {
                                $unitStr = 'meter';
                            } elseif ($rawParsedUnit !== '') {
                                $unitStr = $rawParsedUnit;
                            }
                        }

                        // Konversi HANYA jika diinput dalam satuan roll/pcs kecil (misal 1-5 roll), JANGAN kalikan meter aktual (misal 50m/150m)!
                        if ($material->meter_per_roll > 0) {
                            $isExplicitRoll = in_array($rawParsedUnit, ['roll', 'rol', 'haspel'], true)
                                || ($rawParsedUnit === 'pcs' && max($assignedQty, $usedQty) <= 10);

                            if ($isExplicitRoll) {
                                if ($assignedQty > 0) {
                                    $assignedQty = $assignedQty * $material->meter_per_roll;
                                }
                                if ($usedQty > 0) {
                                    $usedQty = $usedQty * $material->meter_per_roll;
                                }
                                $unitStr = 'meter';
                            }
                        }
                        
                        if ($assignedQty > 0) {
                            $allocatedDetails[] = $material->name . ' (' . $assignedQty . ' ' . $unitStr . ')';
                        }

                        // Jika ada bekal awal yang dibawa teknisi (> usedQty), kurangi stok sebesar bekal yang dibawa
                        // (sisa yang tidak terpakai akan dikembalikan ke stok gudang area saat petugas menerima form serah terima).
                        // Jika pemakaian lapangan melebihi bekal awal (usedQty > assignedQty), potong sesuai aktual terpakai!
                        $deductQty = max($assignedQty, $usedQty);

                        // 1. Catat pengeluaran material bekal / pemakaian instalasi
                        if ($deductQty > 0) {
                            $usedItems[] = [
                                'material' => $material,
                                'qty' => $deductQty,
                                'unit' => $unitStr,
                                'actual_used' => $usedQty,
                                'assigned_qty' => $assignedQty,
                            ];
                            $extraInfo = '';
                            if ($assignedQty > $usedQty) {
                                $extraInfo = " (Bekal dibawa: {$assignedQty} {$unitStr}, Sisa dikembalikan: " . ($assignedQty - $usedQty) . " {$unitStr})";
                            } elseif ($assignedQty > 0 && $usedQty > $assignedQty) {
                                $extraInfo = " (Bekal awal: {$assignedQty} {$unitStr}, Tambahan lapangan: " . ($usedQty - $assignedQty) . " {$unitStr})";
                            }
                            $rincianNotesUsed[] = "- {$material->name}: {$usedQty} {$unitStr} terpasang{$extraInfo}";
                            $usageDetails[] = $material->name . ' (' . $usedQty . ' ' . $unitStr . ')';
                        }
                        
                        // 2. Jika ada sisa dari bekal, buatkan pengembalian pending ke gudang area
                        if ($usedQty < $assignedQty) {
                            $excessQty = $assignedQty - $usedQty;
                            $returnItems[] = [
                                'material' => $material,
                                'qty' => $excessQty,
                                'unit' => $unitStr
                            ];
                            $rincianNotesReturn[] = "- {$material->name}: SISA (Dikembalikan): {$excessQty} {$unitStr}";
                            $returnFormattedDetails[] = $material->name . ' (' . $excessQty . ' ' . $unitStr . ')';
                        }
                    }
                }

                // Tambahkan ONT ke dalam pemakaian (usedItems) agar terpotong dari Stok Area dan masuk log Riwayat Order
                $customerOnts = $customer->onts()->where('status', 'active')->get();
                foreach ($customerOnts as $cOnt) {
                    $ontMat = \App\Services\MaterialService::resolveOntMaterial($cOnt);
                    if ($ontMat) {
                        $alreadyInUsed = false;
                        foreach ($usedItems as $existingUi) {
                            if ($existingUi['material']->id === $ontMat->id) {
                                $alreadyInUsed = true;
                                break;
                            }
                        }
                        if (!$alreadyInUsed) {
                            $usedItems[] = [
                                'material' => $ontMat,
                                'qty' => 1,
                                'unit' => 'pcs',
                                'actual_used' => 1,
                                'assigned_qty' => 1,
                            ];
                            $rincianNotesUsed[] = "- {$ontMat->name}: 1 pcs (SN: {$cOnt->serial_number})";
                        }
                    }
                }

                // Proses Instalasi (Memotong Stok Area sesuai Pemakaian / Bekal)
                if (count($usedItems) > 0) {
                    $transactionOut = \App\Models\MaterialTransaction::create([
                        'transaction_number' => 'OUT-INSTALASI-' . date('YmdHis') . '-' . $customer->id,
                        'type' => 'out',
                        'status' => 'approved',
                        'date' => now(),
                        'technician_name' => auth()->user()->name,
                        'purpose' => 'Pemakaian Material Instalasi Pelanggan ' . $customer->name,
                        'source_type' => 'instalasi',
                        'source_id' => $customer->id,
                        'source_reference' => $customer->customer_code ?? ('CUST-' . $customer->id),
                        'user_id' => auth()->id(),
                        'customer_id' => ($customer && \App\Models\Customer::where('id', $customer->id)->exists()) ? $customer->id : null,
                        'area_id' => $customer->area_id,
                        'notes' => "Rincian Pemakaian Instalasi:\n" . implode("\n", $rincianNotesUsed)
                    ]);

                    $totalCostOut = 0;
                    foreach ($usedItems as $ui) {
                        $stockRes = \App\Services\MaterialService::deductOperationalStock(
                            $ui['material'],
                            (float) $ui['qty'],
                            $customer->area_id,
                            $ui['unit']
                        );

                        $ppuOut = $ui['material']->selling_price ?: ($ui['material']->price_per_unit ?? 0);
                        if (strtolower($ui['material']->category ?? '') === 'kabel' && strtolower($ui['unit'] ?? '') === 'meter') {
                            $mpr = $ui['material']->meter_per_roll > 0 ? $ui['material']->meter_per_roll : 1000;
                            $ppuOut = $ppuOut / $mpr;
                        }
                        $totalItemPrice = $ppuOut * $ui['qty'];
                        $totalCostOut += $totalItemPrice;

                        \App\Models\MaterialTransactionItem::create([
                            'material_transaction_id' => $transactionOut->id,
                            'material_id' => $ui['material']->id,
                            'quantity' => $ui['qty'],
                            'unit' => $ui['unit'],
                            'price_per_unit' => $ppuOut,
                            'total_price' => $totalItemPrice,
                            'stock_before' => $stockRes['stock_before'],
                            'stock_after' => $stockRes['stock_after'],
                            'condition' => 'Terpasang/Digunakan'
                        ]);
                    }
                    $transactionOut->update(['total_cost' => $totalCostOut]);

                    // Sinkronisasi otomatis ke CustomerInstalledMaterial (Perangkat & Material Terpasang di Rumah Pelanggan)
                    foreach ($usedItems as $ui) {
                        $mat = $ui['material'];
                        $actualQty = (float) ($ui['actual_used'] ?? $ui['qty']);
                        if ($actualQty <= 0) continue;

                        $isOnt = str_contains(strtolower($mat->category ?? ''), 'ont') 
                            || str_contains(strtolower($mat->category ?? ''), 'modem')
                            || str_contains(strtolower($mat->name ?? ''), 'ont')
                            || str_contains(strtolower($mat->name ?? ''), 'modem');

                        $sn = null;
                        if ($isOnt) {
                            $activeOnt = $customer->ont ?: $customer->onts()->where('status', 'active')->first();
                            $sn = $activeOnt?->serial_number;
                        }

                        // Jika item adalah ONT dan pelanggan sudah memiliki record ONT terpasang (misal dari auto-seed),
                        // perbarui record tersebut agar tidak terjadi duplikasi rekaman ONT terpasang
                        $existingOntCim = null;
                        if ($isOnt) {
                            $existingOntCim = \App\Models\CustomerInstalledMaterial::where('customer_id', $customer->id)
                                ->where('status', 'installed')
                                ->where(function ($q) use ($sn) {
                                    $q->where('item_name', 'like', '%ont%')
                                      ->orWhere('item_name', 'like', '%modem%');
                                    if ($sn) {
                                        $q->orWhere('serial_number', $sn);
                                    }
                                })
                                ->first();
                        }

                        if ($existingOntCim) {
                            $existingOntCim->update([
                                'material_id' => $mat->id,
                                'item_name' => $mat->name,
                                'quantity' => $actualQty,
                                'unit' => $ui['unit'],
                                'serial_number' => $sn ?: $existingOntCim->serial_number,
                                'installed_at' => $customer->activation_date ?: now(),
                                'notes' => 'Material terpasang aktual saat instalasi PSB pelanggan.',
                            ]);
                        } else {
                            \App\Models\CustomerInstalledMaterial::updateOrCreate(
                                [
                                    'customer_id' => $customer->id,
                                    'material_id' => $mat->id,
                                    'installation_source' => 'psb_installation',
                                ],
                                [
                                    'item_name' => $mat->name,
                                    'quantity' => $actualQty,
                                    'unit' => $ui['unit'],
                                    'serial_number' => $sn,
                                    'installed_at' => $customer->activation_date ?: now(),
                                    'status' => 'installed',
                                    'notes' => 'Material terpasang aktual saat instalasi PSB pelanggan.',
                                ]
                            );
                        }
                    }

                    // Pastikan perangkat ONT aktif pelanggan selalu tercatat di CustomerInstalledMaterial
                    $customer->loadMissing('ont');
                    $activeOnt = $customer->ont ?: $customer->onts()->where('status', 'active')->first();
                    if ($activeOnt && $activeOnt->serial_number) {
                        $hasOntRecord = \App\Models\CustomerInstalledMaterial::where('customer_id', $customer->id)
                            ->where('status', 'installed')
                            ->where(function ($q) use ($activeOnt) {
                                $q->where('serial_number', $activeOnt->serial_number)
                                  ->orWhere('item_name', 'like', '%ont%')
                                  ->orWhere('item_name', 'like', '%modem%');
                            })
                            ->exists();

                        if (!$hasOntRecord) {
                            $ontMat = \App\Services\MaterialService::resolveOntMaterial($activeOnt);
                            \App\Models\CustomerInstalledMaterial::create([
                                'customer_id' => $customer->id,
                                'material_id' => $ontMat?->id,
                                'item_name' => $activeOnt->brand ? "ONT {$activeOnt->brand} {$activeOnt->model}" : ($ontMat?->name ?? 'Unit ONT Modem FTTH'),
                                'quantity' => 1,
                                'unit' => 'unit',
                                'serial_number' => $activeOnt->serial_number,
                                'installed_at' => $customer->activation_date ?: now(),
                                'installation_source' => 'psb_installation',
                                'status' => 'installed',
                                'notes' => 'Unit ONT aktif pelanggan (SN: ' . $activeOnt->serial_number . ') terpasang saat PSB.',
                            ]);
                        }
                    }
                }

                // Proses Serah Terima Pengembalian Sisa ke Gudang (Verifikasi Fisik oleh Petugas Gudang / Ka. Teknisi)
                if (count($returnItems) > 0) {
                    $custRef = $customer->customer_code ?: ($customer->customer_id ?? ('CUST-' . $customer->id));
                    $returnTrx = \App\Services\MaterialHandoverService::submitReturnHandover(
                        sourceType: 'instalasi',
                        sourceId: $customer->id,
                        sourceRef: $custRef,
                        items: array_map(function ($ri) {
                            return [
                                'material_id' => $ri['material']->id,
                                'quantity' => $ri['qty'],
                                'unit' => $ri['unit'],
                                'condition' => 'Layak Pakai',
                            ];
                        }, $returnItems),
                        technicianName: auth()->user()->name,
                        areaId: $customer->area_id,
                        notes: "Pengembalian Sisa Material Instalasi Pelanggan {$customer->name} ({$custRef})\nRincian Hitungan Sisa:\n" . implode("\n", $rincianNotesReturn)
                    );
                }
            }
            
            // Update status jadwal teknisi ke done jika ada dan update notes
            foreach ($schedules as $schedule) {
                $newNotes = $schedule->notes;
                if (count($usageDetails) > 0) {
                    $lines = explode("\n", $newNotes);
                    
                    // Ambil daftar material yang sudah tercatat sebelumnya agar tidak hilang jika tidak diubah
                    $existingMaterials = [];
                    foreach ($lines as $line) {
                        if (str_starts_with(trim($line), 'Material:')) {
                            $mats = explode(',', str_replace('Material:', '', $line));
                            foreach ($mats as $m) {
                                $m = trim($m);
                                if ($m) $existingMaterials[] = $m;
                            }
                        }
                    }

                    $finalMaterials = $usageDetails;
                    foreach ($existingMaterials as $oldMat) {
                        $oldBase = trim(preg_replace('/\s*\(.*?\)/', '', $oldMat));
                        $existsInFinal = false;
                        foreach ($finalMaterials as $finMat) {
                            $finBase = trim(preg_replace('/\s*\(.*?\)/', '', $finMat));
                            if (stripos($finBase, $oldBase) !== false || stripos($oldBase, $finBase) !== false) {
                                $existsInFinal = true;
                                break;
                            }
                        }
                        if (!$existsInFinal) {
                            $finalMaterials[] = $oldMat;
                        }
                    }

                    // Remove old Material and return lines
                    $lines = array_filter($lines, function($line) {
                        $trimmed = trim($line);
                        return !str_starts_with($trimmed, 'Material:') &&
                               !str_starts_with($trimmed, 'Material Terpasang:') &&
                               !str_starts_with($trimmed, 'Material Dikembalikan:') &&
                               !str_starts_with($trimmed, 'Alokasi Awal:') &&
                               !str_starts_with($trimmed, 'Retur Gudang:');
                    });

                    if (!empty($allocatedDetails)) {
                        $lines[] = "Alokasi Awal: " . implode(', ', array_unique($allocatedDetails));
                    }
                    $lines[] = "Material: " . implode(', ', $finalMaterials);
                    if (!empty($returnFormattedDetails)) {
                        $lines[] = "Material Dikembalikan: " . implode(', ', $returnFormattedDetails);
                        if ($returnTrx) {
                            $lines[] = "Retur Gudang: " . $returnTrx->transaction_number;
                        }
                    }
                    $newNotes = implode("\n", $lines);
                }

                // Catat / perbarui rincian WiFi instalasi ke catatan penugasan teknisi
                if (!empty($wifiSsid)) {
                    $schLines = explode("\n", $newNotes ?? '');
                    $schLines = array_filter($schLines, fn($l) => !str_starts_with(trim($l), 'WiFi:'));
                    $passText = !empty($wifiPass) ? ", Sandi '{$wifiPass}'" : '';
                    $schLines[] = "WiFi: SSID '{$wifiSsid}'{$passText} (Laporan Instalasi)";
                    $newNotes = implode("\n", $schLines);
                }

                $schedule->update([
                    'status' => 'done',
                    'notes' => $newNotes
                ]);
            }
        });
    } catch (\Throwable $e) {
        \Log::error('Error assign-ont: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
        return back()->withErrors(['error' => 'Gagal menyimpan laporan instalasi: ' . $e->getMessage()]);
    }

        $ont = Ont::where('customer_id', $customer->id)->first();
        $usageStr = count($usageDetails) > 0 ? " | Material: " . implode(', ', $usageDetails) : "";
        \App\Models\AuditLog::createLog('Laporan Instalasi', $customer, 'installing', 'installing', 'Mengisi laporan instalasi ONT ' . ($ont ? $ont->serial_number : '(Non-FTTH)') . $usageStr);

        $msg = $psbSurveyRequired
            ? 'Laporan instalasi berhasil disimpan. Silakan lanjutkan dengan Audit.'
            : 'Laporan pemasangan selesai! Pelanggan kini siap diaktivasi di menu Aktivasi Layanan.';

        return back()->with('success', $msg);
    }

    /**
     * Selesaikan audit instalasi
     */
    public function audit(Request $request, Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_installed_audit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melakukan audit.');
        }

        $validated = $request->validate([
            'notes' => 'nullable|string',
        ]);

        $custCompany = $customer->company_id
            ? \App\Models\Company::findSafe($customer->company_id)
            : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
        $ftthRequired = !$custCompany || $custCompany->hasFeature('ftth_required');

        if ($customer->status !== 'installing' || ($ftthRequired && !$customer->ont)) {
            return redirect()->back()->withErrors(['error' => 'Pelanggan belum memiliki perangkat ONT terpasang atau status bukan dalam proses instalasi.']);
        }

        $customer->update([
            'is_audited' => true,
            'notes' => $validated['notes'] ? ($customer->notes ? $customer->notes . "\n" : '') . "[Audit]: " . $validated['notes'] : $customer->notes,
        ]);

        \App\Models\AuditLog::createLog('Audit Instalasi', $customer, 'installing', 'installing', 'Melakukan audit instalasi: ' . ($validated['notes'] ?? 'Disetujui'));

        return redirect()->back()
            ->with('success', 'Audit instalasi selesai. Pelanggan kini siap diaktivasi.');
    }

    /**
     * Aktivasi pelanggan setelah audit selesai
     */
    public function requestMaterial(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.quantity' => 'required|numeric|min:0.1',
            'notes' => 'nullable|string'
        ]);

        DB::transaction(function () use ($customer, $validated) {
            $count = \App\Models\MaterialTransaction::whereDate('created_at', today())->count() + 1;
            $transactionNumber = 'REQ-MAT-' . date('Ymd') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);

            $materialTransaction = \App\Models\MaterialTransaction::create([
                'transaction_number' => $transactionNumber,
                'customer_id' => $customer->id,
                'user_id' => auth()->id(),
                'technician_name' => auth()->user()->name,
                'area_id' => $customer->area_id,
                'type' => 'out',
                'status' => 'pending',
                'purpose' => 'Request Material Tambahan Pelanggan ' . $customer->name,
                'notes' => $validated['notes'] ?? null,
                'date' => now(),
            ]);

            $totalCostReq = 0;
            foreach ($validated['items'] as $item) {
                $material = \App\Models\Material::find($item['material_id']);
                $ppu = $material ? ($material->selling_price ?: ($material->price_per_unit ?? 0)) : 0;
                $unit = $material ? $material->unit : 'pcs';
                if ($material && strtolower($material->category ?? '') === 'kabel' && strtolower($unit) === 'meter') {
                    $mpr = $material->meter_per_roll > 0 ? $material->meter_per_roll : 1000;
                    $ppu = $ppu / $mpr;
                }
                $itemTotal = $ppu * $item['quantity'];
                $totalCostReq += $itemTotal;

                \App\Models\MaterialTransactionItem::create([
                    'material_transaction_id' => $materialTransaction->id,
                    'material_id' => $item['material_id'],
                    'quantity' => $item['quantity'],
                    'unit' => $unit,
                    'price_per_unit' => $ppu,
                    'total_price' => $itemTotal,
                    'condition' => 'Pengajuan'
                ]);
            }
            $materialTransaction->update(['total_cost' => $totalCostReq]);
        });

        return back()->with('success', 'Request tambahan material berhasil diajukan dan menunggu persetujuan Admin.');
    }

    /**
     * Aktivasi pelanggan setelah audit selesai
     */
    public function activate(Request $request, Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_activation_activate')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melakukan aktivasi.');
        }

        $custCompany = $customer->company_id
            ? \App\Models\Company::findSafe($customer->company_id)
            : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
        $psbSurveyRequired = !$custCompany || $custCompany->hasFeature('psb_survey_required');
        $getCustSetting = fn (string $k, $def = null) => $custCompany ? $custCompany->getSetting($k, $def) : \App\Models\Setting::get($k, $def);

        $isEligibleForActivation = $psbSurveyRequired
            ? ($customer->status === 'installing' && $customer->is_audited)
            : in_array($customer->status, ['booking', 'survey', 'installing'], true);

        if (!$isEligibleForActivation) {
            return redirect()->back()->withErrors(['error' => 'Pelanggan belum memenuhi syarat untuk aktivasi.']);
        }

        $validated = $request->validate([
            'activation_date' => 'required|date',
            'billing_type' => 'nullable|in:prabayar,pascabayar',
            'billing_cycle' => 'nullable|in:default,anniversary,calendar,custom_date',
            'billing_day' => 'nullable|integer|min:1|max:28',
            'prorata_formula' => 'nullable|in:default,exact_days,fixed_30,mid_month',
            'isolate_mode' => 'nullable|in:default,due_days,fixed_date',
            'isolate_days' => 'nullable|integer|min:0|max:31',
            'isolate_day' => 'nullable|integer|min:1|max:31',
            'isolate_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'is_prorata' => 'nullable|boolean',
            'service_status' => 'nullable|in:berbayar,gratis,free_home',
            'portal_affiliate_enabled' => 'nullable|boolean',
            'create_portal_account' => 'nullable|boolean',
            'portal_email' => 'nullable|email|max:255',
            'portal_password' => 'nullable|string|min:6|max:100',
            'portal_send_wa' => 'nullable|boolean',
            'direct_activate' => 'nullable|boolean',
            'pppoe_user' => 'nullable|string|max:120',
            'pppoe_password' => 'nullable|string|max:120',
            'ont_id' => 'nullable|integer|exists:onts,id',
            'ont_serial_number' => 'nullable|string|max:120',
            'odp_id' => 'nullable|integer|exists:odps,id',
            'port_number' => 'nullable|integer|min:1',
            'rx_power' => 'nullable|string|max:30',
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
            'vlan_mode' => 'nullable|string',
            'vlan_id' => 'nullable|string',
            'access_mode' => 'nullable|string',
            'free_hotspot' => 'nullable|boolean',
            'hotspot_user' => 'nullable|string',
            'hotspot_password' => 'nullable|string',
            'hotspot_vlan_id' => 'nullable|string',
            'ip_login' => 'nullable|string',
            'login_user' => 'nullable|string',
            'login_password' => 'nullable|string',
            'notes' => 'nullable|string',
            'enable_tax' => 'nullable|boolean',
            'tax_ppn' => 'nullable|numeric|min:0|max:100',
            'tax_bhp' => 'nullable|numeric|min:0|max:100',
            'tax_uso' => 'nullable|numeric|min:0|max:100',
            'psb_payment_status' => 'nullable|in:paid,unpaid,free',
            'psb_payment_method' => 'nullable|in:cash,transfer',
            'psb_notes' => 'nullable|string',
            'apply_fee_booking' => 'nullable|boolean',
            'fee_booking_amount' => 'nullable|numeric|min:0|max:100000000',
            'fee_booking_payout' => 'nullable|in:default,payroll,immediate',
            'apply_fee_survey' => 'nullable|boolean',
            'fee_survey_amount' => 'nullable|numeric|min:0|max:100000000',
            'fee_survey_payout' => 'nullable|in:default,payroll,immediate',
            'apply_fee_pasang' => 'nullable|boolean',
            'fee_pasang_amount' => 'nullable|numeric|min:0|max:100000000',
            'fee_pasang_payout' => 'nullable|in:default,payroll,immediate',
        ]);

        if ($isEligibleForActivation) {
            // Validasi awal akun Portal Pelanggan (sebelum DB transaction agar gagal bersih tanpa mutasi parsial)
            $wantsPortalAccount = $request->boolean('create_portal_account');
            $portalEmail = mb_strtolower(trim((string) ($validated['portal_email'] ?? '')));
            $portalPassword = (string) ($validated['portal_password'] ?? '');
            $portalSendWa = $request->boolean('portal_send_wa', false);
            $existingPortalUser = null;
            $linkedPortalUser = null;
            $portalAccountProcessed = false;
            $portalFinalEmail = null;
            $portalFinalPassword = null;

            $protectedStaffRoles = [
                'admin', 'superadmin', 'super admin', 'super-admin',
                'noc', 'teknisi', 'teknisi-2', 'maintenance', 'maintenance-1', 'teknisi tim serbu',
                'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'collector', 'penagih',
            ];
            $isUserProtectedStaff = static function (User $u) use ($protectedStaffRoles): bool {
                $existingRole = strtolower(trim((string) ($u->role ?? '')));
                return in_array($existingRole, $protectedStaffRoles, true)
                    || (method_exists($u, 'hasAnyRole') && $u->hasAnyRole($protectedStaffRoles));
            };

            if ($wantsPortalAccount) {
                $customer->loadMissing(['user']);
                $hasExistingLinkedUser = !empty($customer->user_id) && !empty($customer->user);

                if ($portalEmail === '' && $hasExistingLinkedUser) {
                    $portalEmail = mb_strtolower(trim((string) $customer->user->email));
                }
                if ($portalEmail === '') {
                    return redirect()->back()->withErrors([
                        'portal_email' => 'Username / Email login Portal Pelanggan wajib diisi jika pembuatan akun diaktifkan.',
                    ])->withInput();
                }
                if (!$hasExistingLinkedUser && strlen($portalPassword) < 6) {
                    return redirect()->back()->withErrors([
                        'portal_password' => 'Password login Portal Pelanggan minimal 6 karakter.',
                    ])->withInput();
                }

                $existingPortalUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$portalEmail])->first();
                if ($existingPortalUser) {
                    if ($isUserProtectedStaff($existingPortalUser) && (int) $customer->user_id !== (int) $existingPortalUser->id) {
                        return redirect()->back()->withErrors([
                            'portal_email' => 'Email ini sudah terdaftar sebagai akun Admin / Staf internal. Gunakan email khusus pelanggan.',
                        ])->withInput();
                    }

                    $otherOwner = Customer::withoutGlobalScopes()
                        ->where('user_id', $existingPortalUser->id)
                        ->where('id', '!=', $customer->id)
                        ->first();
                    if ($otherOwner) {
                        return redirect()->back()->withErrors([
                            'portal_email' => "Email ini sudah dipakai akun pelanggan lain ({$otherOwner->name} - {$otherOwner->customer_code}).",
                        ])->withInput();
                    }

                    if ($hasExistingLinkedUser && (int) $existingPortalUser->id !== (int) $customer->user_id) {
                        return redirect()->back()->withErrors([
                            'portal_email' => 'Email ini sudah terdaftar di akun lain. Gunakan email berbeda untuk pelanggan ini.',
                        ])->withInput();
                    }
                }

                if ($hasExistingLinkedUser) {
                    if ($isUserProtectedStaff($customer->user)) {
                        return redirect()->back()->withErrors([
                            'portal_email' => 'Akun yang tertaut adalah akun Admin / Staf internal dan tidak dapat diubah dari form aktivasi pelanggan.',
                        ])->withInput();
                    }
                    $linkedPortalUser = $customer->user;
                }
            }

            DB::transaction(function () use (
                $customer, $validated, $request, $custCompany, $getCustSetting,
                $wantsPortalAccount, $portalEmail, $portalPassword, $existingPortalUser, $linkedPortalUser,
                &$portalAccountProcessed, &$portalFinalEmail, &$portalFinalPassword
            ) {
                $isResellerVoucher = !empty($customer->is_reseller) && (empty($customer->package_id) || (float)($customer->base_amount ?? 0) <= 0);

                if ($isResellerVoucher) {
                    $billingType = 'prabayar';
                    $scheduleFields = $this->resolveCustomerScheduleFields([], $customer, true);
                    $billingCycle = $scheduleFields['billing_cycle'];
                    $billingDay = $scheduleFields['billing_day'];
                    $serviceStatus = 'gratis';
                    $taxPpn = 0.0;
                    $taxBhp = 0.0;
                    $taxUso = 0.0;
                } else {
                    $billingType = $validated['billing_type'] ?? $customer->billing_type ?? $getCustSetting('billing_type', 'prabayar');
                    if (!in_array($billingType, ['prabayar', 'pascabayar'])) {
                        $billingType = 'pascabayar';
                    }

                    $scheduleFields = $this->resolveCustomerScheduleFields($validated, $customer, false, $billingType);
                    $billingCycle = $scheduleFields['billing_cycle'];
                    $billingDay = $scheduleFields['billing_day'];

                    $serviceStatus = $validated['service_status'] ?? $customer->service_status ?? 'berbayar';

                    $canToggleTax = auth()->user()?->can('customers_tax_toggle')
                        || auth()->user()?->hasRole('admin')
                        || auth()->user()?->hasRole('super admin')
                        || auth()->user()?->hasRole('finance');

                    $isTaxEnabled = $canToggleTax ? ($request->has('enable_tax') ? $request->boolean('enable_tax') : true) : true;

                    if (!$isTaxEnabled) {
                        $taxPpn = 0.0;
                        $taxBhp = 0.0;
                        $taxUso = 0.0;
                    } else {
                        $globalPpn = (float) $getCustSetting('tax_ppn', '11');
                        $inputPpn = $validated['tax_ppn'] ?? null;
                        $taxPpn = ($inputPpn !== null && is_numeric($inputPpn) && $canToggleTax)
                            ? (float) $inputPpn
                            : ($customer->tax_ppn > 0 ? (float) $customer->tax_ppn : ($globalPpn > 0 ? $globalPpn : 11));
                        $taxBhp = (float) ($validated['tax_bhp'] ?? $getCustSetting('tax_bhp', '0'));
                        $taxUso = (float) ($validated['tax_uso'] ?? $getCustSetting('tax_uso', '0'));
                    }
                }

                $customerUpdates = [
                    'status' => 'active',
                    'is_audited' => true,
                    'activation_date' => $validated['activation_date'],
                    'billing_type' => $billingType,
                    'billing_cycle' => $billingCycle,
                    'billing_day' => $billingDay,
                    'prorata_formula' => $scheduleFields['prorata_formula'],
                    'isolate_mode' => $scheduleFields['isolate_mode'],
                    'isolate_days' => $scheduleFields['isolate_days'],
                    'isolate_day' => $scheduleFields['isolate_day'],
                    'isolate_time' => $scheduleFields['isolate_time'],
                    'service_status' => $serviceStatus,
                    'notes' => !empty($validated['notes']) ? ($customer->notes ? $customer->notes . "\n[Aktivasi]: " . $validated['notes'] : $validated['notes']) : $customer->notes,
                    'tax_ppn' => $taxPpn,
                    'tax_bhp' => $taxBhp,
                    'tax_uso' => $taxUso,
                ];

                if ($isResellerVoucher) {
                    $customerUpdates['base_amount'] = 0;
                    $customerUpdates['installation_fee'] = 0;
                    $customerUpdates['psb_payment_status'] = 'free';
                }

                if (Customer::hasPortalAffiliateColumn()) {
                    $customerUpdates['portal_affiliate_enabled'] = $isResellerVoucher
                        ? false
                        : ($request->has('portal_affiliate_enabled')
                            ? $request->boolean('portal_affiliate_enabled')
                            : $customer->isPortalAffiliateEnabled());
                }

                $customer->update($customerUpdates);
                \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());

                // Sinkronisasi perangkat fisik ONT, ODP, Port ODP, & Redaman terlebih dahulu
                // agar resolvePppoeVlanId/resolveHotspotVlanId dapat membaca topologi ODP->ODC->OLT terbaru.
                $this->applyActivationPhysicalNetwork($customer, $validated, $custCompany);
                $customer->refresh();

                $accessMode = $validated['access_mode'] ?? 'PPPOE';
                $isHotspot = in_array(strtoupper($accessMode), ['HOTSPOT', 'HOTSPOT/MEMBER', 'MEMBER']);

                $pppoeUser = $validated['pppoe_user'] ?? null;
                $pppoePassword = $validated['pppoe_password'] ?? null;
                $hotspotUser = $validated['hotspot_user'] ?? null;
                $hotspotPassword = $validated['hotspot_password'] ?? null;

                if ($isHotspot) {
                    $memberUser = $pppoeUser ?: $hotspotUser;
                    $memberPassword = $pppoePassword ?: $hotspotPassword;
                    $hotspotUser = $memberUser;
                    $hotspotPassword = $memberPassword;
                    $pppoeUser = $memberUser;
                    $pppoePassword = $memberPassword;
                }

                if (!empty($pppoeUser)) {
                    $dup = \App\Http\Controllers\OntController::findPppoeDuplicate($pppoeUser, $customer->ont?->id, $customer->id);
                    if ($dup) {
                        $detail = $dup->customer ? " (digunakan pelanggan {$dup->customer->name} / {$dup->customer->customer_code})" : " (digunakan ONT SN: {$dup->serial_number})";
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'pppoe_user' => "Akun Member / PPPoE '{$pppoeUser}' sudah digunakan{$detail}. Sistem otomatis menolak duplikasi akun!"
                        ]);
                    }
                }

                $isFreeHotspot = !empty($validated['free_hotspot']);
                if (!$isHotspot) {
                    $hsTrim = trim((string) ($hotspotUser ?? ''));
                    $ppTrim = trim((string) ($pppoeUser ?? ''));
                    if ($hsTrim !== '') {
                        $hsConflict = \App\Http\Controllers\OntController::findHotspotUserConflict($hsTrim, $customer->ont?->id, $customer->id, $ppTrim);
                        if ($hsConflict) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'hotspot_user' => $hsConflict,
                            ]);
                        }
                        $hotspotUser = $hsTrim;
                    } elseif ($isFreeHotspot) {
                        $hotspotUser = app(\App\Services\RadiusService::class)->generateUniqueFreeHotspotUsername($customer, $pppoeUser);
                    }
                    if ($isFreeHotspot && trim((string) ($hotspotPassword ?? '')) === '') {
                        $hotspotPassword = app(\App\Services\RadiusService::class)->generateRandomHotspotPassword($hotspotUser);
                    }
                }
                $hotspotVlan = $validated['hotspot_vlan_id'] ?? null;
                if (empty($hotspotVlan) && ($isFreeHotspot || $isHotspot) && $customer->ont) {
                    $hotspotVlan = $customer->ont->resolveHotspotVlanId();
                }

                $vlanId = $validated['vlan_id'] ?? $customer->ont?->vlan_id;
                if (empty($vlanId) && $customer->ont) {
                    $vlanId = $customer->ont->resolvePppoeVlanId();
                }

                $this->applyOntServiceAttributes($customer, [
                    'wifi_ssid' => $validated['wifi_ssid'] ?? null,
                    'wifi_password' => $validated['wifi_password'] ?? null,
                    'pppoe_user' => $pppoeUser,
                    'pppoe_password' => $pppoePassword,
                    'vlan_mode' => $validated['vlan_mode'] ?? null,
                    'vlan_id' => $vlanId,
                    'access_mode' => $accessMode,
                    'free_hotspot' => $isFreeHotspot,
                    'hotspot_user' => $hotspotUser,
                    'hotspot_password' => $hotspotPassword,
                    'hotspot_vlan_id' => $hotspotVlan,
                    'ip_login' => $validated['ip_login'] ?? null,
                    'login_user' => $validated['login_user'] ?? null,
                    'login_password' => $validated['login_password'] ?? null,
                ], 'ACT-');

                if (isset($validated['wifi_ssid']) || isset($validated['wifi_password'])) {
                    $customer->update(array_filter([
                        'wifi_ssid' => $validated['wifi_ssid'] ?? $customer->wifi_ssid,
                        'wifi_password' => $validated['wifi_password'] ?? $customer->wifi_password,
                    ], fn($val) => !is_null($val)));
                }

                // Create initial invoice
                $activationDate = \Carbon\Carbon::parse($validated['activation_date']);
                $now = now(config('billing.timezone', 'Asia/Jakarta'));
                $basePrice = CustomerBillingPrice::monthly($customer);
                $amount = $basePrice;
                $isProrata = false;

                $prorataFormula = $customer->effectiveProrataFormula();
                $effectiveCycle = ($billingCycle === 'default') ? $getCustSetting('billing_cycle', 'anniversary') : $billingCycle;
                $issueDateSetting = ($effectiveCycle === 'custom_date' && $billingDay)
                    ? max(1, min(28, (int) $billingDay))
                    : max(1, min(28, (int) $getCustSetting('invoice_issue_date', '1')));

                $isProrataFirstMonth = $request->has('is_prorata') 
                    ? $request->boolean('is_prorata') 
                    : ($getCustSetting('prorata_first_month', '1') === '1');
                $invoiceBillingType = $billingType;

                // Cek apakah aktivasi pelanggan adalah aktivasi masa lalu (pelanggan lama / susulan migrasi)
                $isHistoricalActivation = $activationDate->copy()->startOfMonth()->lt($now->copy()->startOfMonth());

                if ($isHistoricalActivation) {
                    // Pelanggan lama / susulan migrasi: BUKAN prorata, langsung terbitkan tagihan reguler bulan berjalan saat ini
                    $isProrata = false;
                    $invoiceBillingType = $billingType;
                    $invoiceNotes = 'Tagihan Pertama (Pelanggan Lama / Migrasi)';
                    $targetPeriodMonth = $now->month;
                    $targetPeriodYear = $now->year;
                    $invoiceIssuedDate = $now->copy()->startOfMonth()->day(min($issueDateSetting, $now->daysInMonth));
                    if ($invoiceIssuedDate->gt($now)) {
                        $invoiceIssuedDate = $now->copy();
                    }
                } else {
                    $targetPeriodMonth = $activationDate->month;
                    $targetPeriodYear = $activationDate->year;

                    if ($effectiveCycle === 'anniversary') {
                        // Anniversary (Prabayar maupun Pascabayar): Siklus 1 bulan penuh (tanpa prorata kalender)
                        $isProrata = false;
                        $invoiceBillingType = $billingType;
                        if ($billingType === 'pascabayar') {
                            $invoiceNotes = 'Tagihan Pertama (Pascabayar Anniversary)';
                            $invoiceIssuedDate = $activationDate->copy()->addMonthNoOverflow();
                        } else {
                            $invoiceNotes = 'Tagihan Pertama (Prabayar Anniversary)';
                            $invoiceIssuedDate = $activationDate;
                        }
                    } else {
                        // Kalender Serentak / Tanggal Khusus: hitung tanggal terbit siklus berikutnya
                        if ($activationDate->day >= $issueDateSetting) {
                            $nextMonth = $activationDate->copy()->startOfMonth()->addMonthNoOverflow();
                            $nextBillingDate = $nextMonth->day(min($issueDateSetting, $nextMonth->daysInMonth));
                        } else {
                            $nextBillingDate = $activationDate->copy()->day(min($issueDateSetting, $activationDate->daysInMonth));
                        }

                        $periodEnd = $nextBillingDate->copy()->subDay();
                        $daysUsed = max(1, (int) $activationDate->diffInDays($nextBillingDate));
                        $totalDaysInCycle = $issueDateSetting === 1
                            ? (int) $activationDate->daysInMonth
                            : (int) $nextBillingDate->copy()->subMonthNoOverflow()->daysInMonth;

                        // Prorata berlaku untuk siklus Kalender / Tanggal Khusus (baik Pascabayar maupun Prabayar)
                        if ($isProrataFirstMonth && $daysUsed < $totalDaysInCycle) {
                            $amount = ProrataCalculator::amountForDays($amount, $daysUsed, $totalDaysInCycle, $prorataFormula);

                            $isProrata = true;
                            $invoiceBillingType = 'prorata';
                            $modePrefix = $billingType === 'prabayar' ? 'Prabayar Prorata' : 'Prorata';
                            $invoiceNotes = "Tagihan Pertama ({$modePrefix} s/d Akhir Siklus: " . $activationDate->format('d M') . ' - ' . $periodEnd->format('d M Y') . ')';
                        } else {
                            $isProrata = false;
                            $invoiceBillingType = $billingType;
                            $modeLabel = $billingType === 'prabayar' ? 'Prabayar' : 'Pascabayar';
                            $invoiceNotes = $effectiveCycle === 'custom_date'
                                ? "Tagihan Pertama ({$modeLabel} Tgl Khusus {$issueDateSetting})"
                                : "Tagihan Pertama ({$modeLabel} Kalender)";
                        }

                        // Prabayar diterbitkan saat aktivasi; Pascabayar terbit pada tanggal siklus berikutnya
                        $invoiceIssuedDate = $billingType === 'pascabayar' ? $nextBillingDate : $activationDate;
                    }
                }
                
                $isolationSvc = app(\App\Services\BillingIsolationSchedule::class);
                $dueDateTime = $isolationSvc->forIssueDate(
                    $invoiceIssuedDate,
                    $isolationSvc->settingsForCustomer($customer, $customer->company_id ?: null)
                )->setTimezone(config('billing.timezone', 'Asia/Jakarta'));

                // RESELLER VOUCHER MURNI TIDAK BOLEH ADA INVOICE PELANGGAN (BEGITUPUN STATUS GRATIS, FREE HOME, ATAU NOMINAL <= 0)
                // Pelanggan Hybrid (Pelanggan Internet + Reseller Voucher) TETAP diterbitkan invoice langganan internet
                if (!$isResellerVoucher && !in_array($serviceStatus, ['gratis', 'free_home']) && $amount > 0) {
                    if ($taxPpn > 0) {
                        $amount = $amount + ($amount * ($taxPpn / 100));
                    }
                    $amount = (int) round($amount);

                    \App\Models\Invoice::create([
                        'company_id' => $customer->company_id ?: 1,
                        'customer_id' => $customer->id,
                        'period_month' => $targetPeriodMonth,
                        'period_year' => $targetPeriodYear,
                        'amount' => $amount,
                        'due_date' => $dueDateTime,
                        'issued_date' => $invoiceIssuedDate,
                        'status' => 'unpaid',
                        'is_prorata' => $isProrata,
                        'billing_type' => $invoiceBillingType,
                        'billing_cycle' => $billingCycle === 'default' ? $getCustSetting('billing_cycle', 'anniversary') : $billingCycle,
                        'notes' => $invoiceNotes,
                    ]);
                }

                // =========================================================================
                // PENCATATAN STATUS & KAS BIAYA PASANG BARU (PSB)
                // =========================================================================
                $psbStatus = $validated['psb_payment_status'] ?? 'paid';
                $psbMethod = $validated['psb_payment_method'] ?? 'cash';
                $psbNotes = $validated['psb_notes'] ?? null;

                if ($isResellerVoucher || $psbStatus === 'free' || (float)($customer->installation_fee ?? 0) <= 0) {
                    \App\Services\PsbPaymentService::markFree($customer, $psbNotes ?: 'Reseller Voucher - Bebas Biaya Pasang');
                } elseif ($psbStatus === 'unpaid') {
                    \App\Services\PsbPaymentService::markUnpaid($customer, $psbNotes);
                } else {
                    \App\Services\PsbPaymentService::recordPayment($customer, [
                        'paid_at' => $validated['activation_date'] ?? now(),
                        'payment_method' => $psbMethod,
                        'received_by' => auth()->id(),
                        'notes' => $psbNotes,
                    ]);
                }

                // =========================================================================
                // AUTO INCENTIVES UPON ACTIVATION: Fee Booking, Fee Survey, Fee Instalasi
                // =========================================================================
                $this->applyActivationFees($customer, $request, $validated, $custCompany, $isResellerVoucher, false);

                // Selesaikan status seluruh jadwal teknisi survey & instalasi untuk pelanggan ini
                $customer->technicianSchedules()
                    ->where('type', 'survey')
                    ->whereIn('status', ['scheduled', 'on_the_way', 'working'])
                    ->update(['status' => 'done']);

                $customer->technicianSchedules()
                    ->where('type', 'installation')
                    ->whereIn('status', ['scheduled', 'on_the_way', 'working'])
                    ->update(['status' => 'done']);

                // Jika pelanggan adalah Mitra Reseller, pastikan akun reseller berstatus aktif setelah aktivasi ONT dan masuk ke Data Reseller & Pengaturan Reseller
                if ($customer->is_reseller) {
                    if ($customer->reseller) {
                        $customer->reseller->update([
                            'is_active' => true,
                            'status' => 'active',
                            'can_sell_vouchers' => true,
                            'can_pay_bills' => true,
                        ]);
                    } else {
                        $customer->reseller()->create([
                            'user_id' => $customer->user_id,
                            'balance' => 0,
                            'is_active' => true,
                            'status' => 'active',
                            'tier' => 'regular',
                            'can_sell_vouchers' => true,
                            'can_pay_bills' => true,
                        ]);
                    }
                    if ($customer->user) {
                        $customer->user->update([
                            'is_active' => true,
                            'role' => 'reseller',
                        ]);
                    }
                }

                // =========================================================================
                // PEMBUATAN / SINKRONISASI AKUN LOGIN PORTAL PELANGGAN (/my) SAAT AKTIVASI
                // =========================================================================
                if ($wantsPortalAccount && $portalEmail !== '') {
                    $companyIdForUser = (int) ($customer->company_id ?: 1);
                    $sanitizedPhone = User::sanitizePhone($customer->phone);
                    $targetRoleName = $customer->is_reseller ? 'reseller' : 'customer';
                    $targetExistingUser = $linkedPortalUser ?: $existingPortalUser;

                    if ($targetExistingUser) {
                        $uUpdate = [
                            'email' => $portalEmail,
                            'is_active' => true,
                        ];
                        if (empty($targetExistingUser->role)) {
                            $uUpdate['role'] = $targetRoleName;
                        }
                        if (empty($targetExistingUser->company_id) && !empty($customer->company_id)) {
                            $uUpdate['company_id'] = $companyIdForUser;
                        }
                        if (empty($targetExistingUser->phone) && $sanitizedPhone !== null) {
                            $uUpdate['phone'] = $sanitizedPhone;
                        }
                        if ($portalPassword !== '') {
                            $uUpdate['password'] = bcrypt($portalPassword);
                        }
                        $targetExistingUser->update($uUpdate);

                        if (\Illuminate\Support\Facades\Schema::hasTable('roles') && method_exists($targetExistingUser, 'hasRole')) {
                            $portalRole = \App\Models\Role::firstOrCreate([
                                'name' => $targetRoleName,
                                'company_id' => $companyIdForUser,
                                'guard_name' => 'web',
                            ]);
                            if (!$targetExistingUser->hasRole($targetRoleName)) {
                                $targetExistingUser->assignRole($portalRole);
                            }
                        }

                        $custPortalUpdate = [
                            'user_id' => $targetExistingUser->id,
                            'email' => $portalEmail,
                        ];
                        if ($portalPassword !== '' && \Illuminate\Support\Facades\Schema::hasColumn('customers', 'portal_initial_password')) {
                            $custPortalUpdate['portal_initial_password'] = \Illuminate\Support\Facades\Crypt::encryptString($portalPassword);
                        }
                        $customer->forceFill($custPortalUpdate)->save();
                    } else {
                        $createdPortalUser = User::create([
                            'company_id' => $companyIdForUser,
                            'name' => mb_substr(trim((string) $customer->name) ?: ('Pelanggan #' . $customer->id), 0, 255),
                            'email' => $portalEmail,
                            'phone' => $sanitizedPhone,
                            'password' => bcrypt($portalPassword),
                            'role' => $targetRoleName,
                            'is_active' => true,
                        ]);

                        if (\Illuminate\Support\Facades\Schema::hasTable('roles') && method_exists($createdPortalUser, 'assignRole')) {
                            $portalRole = \App\Models\Role::firstOrCreate([
                                'name' => $targetRoleName,
                                'company_id' => $companyIdForUser,
                                'guard_name' => 'web',
                            ]);
                            $createdPortalUser->assignRole($portalRole);
                        }

                        $custPortalUpdate = [
                            'user_id' => $createdPortalUser->id,
                            'email' => $portalEmail,
                        ];
                        if (\Illuminate\Support\Facades\Schema::hasColumn('customers', 'portal_initial_password')) {
                            $custPortalUpdate['portal_initial_password'] = \Illuminate\Support\Facades\Crypt::encryptString($portalPassword);
                        }
                        $customer->forceFill($custPortalUpdate)->save();
                    }

                    if ($customer->is_reseller && !empty($customer->user_id)) {
                        $customer->reseller()->whereNull('user_id')->update(['user_id' => $customer->user_id]);
                    }

                    try {
                        \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[Activate] syncCustomerPortalAffiliate warning: ' . $e->getMessage());
                    }

                    $portalAccountProcessed = true;
                    $portalFinalEmail = $portalEmail;
                    $portalFinalPassword = $portalPassword !== '' ? $portalPassword : null;
                }
            });

            // Sinkronisasi RADIUS PPPoE (dilewati jika mode free_home voucher ONT)
            if ($customer->service_status !== 'free_home') {
                try {
                    app(\App\Services\RadiusService::class)->syncCustomer($customer);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[RADIUS] Activation sync error: ' . $e->getMessage());
                }
            }

            // Hitung dan catat Bonus Target Market jika ada program aktif
            try {
                \App\Services\TargetMarketService::processCustomerActivation($customer);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[TargetMarket] Bonus calculation error: ' . $e->getMessage());
            }

            // Kirim info login Portal Pelanggan via WhatsApp jika dicentang saat aktivasi (fail-safe non-blocking)
            $portalWaNote = '';
            if ($portalAccountProcessed && $portalSendWa && !empty($portalFinalEmail)) {
                $cleanPhone = self::normalizeWaPhone($customer->phone);
                if (!empty($cleanPhone)) {
                    try {
                        $customer->refresh();
                        $customer->loadMissing(['package', 'ont', 'onts']);
                        $hsUser = ($customer->ont && $customer->ont->free_hotspot && !empty($customer->ont->hotspot_user))
                            ? $customer->ont->hotspot_user
                            : null;
                        $hsPass = $hsUser ? ($customer->ont->hotspot_password ?? null) : null;
                        $waPasswordText = $portalFinalPassword;
                        if (empty($waPasswordText) && !empty($customer->portal_initial_password)) {
                            try {
                                $waPasswordText = \Illuminate\Support\Facades\Crypt::decryptString($customer->portal_initial_password);
                            } catch (\Throwable $e) {
                                $waPasswordText = null;
                            }
                        }
                        $waPasswordText = $waPasswordText ?: 'Gunakan password akun Anda saat ini';
                        $waText = $this->formatClientAreaAccountWaMessage($customer, $portalFinalEmail, $waPasswordText, $hsUser, $hsPass);
                        $waRes = app(\App\Services\WhatsAppGatewayService::class)->sendMessage($cleanPhone, $waText);
                        $portalWaNote = !empty($waRes['success'])
                            ? " Akun Portal ({$portalFinalEmail}) aktif & terkirim via WA."
                            : " Akun Portal ({$portalFinalEmail}) aktif (WA Gateway sedang offline).";
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[Activate] Portal WA send error: ' . $e->getMessage());
                        $portalWaNote = " Akun Portal ({$portalFinalEmail}) aktif.";
                    }
                } else {
                    $portalWaNote = " Akun Portal ({$portalFinalEmail}) aktif.";
                }
            } elseif ($portalAccountProcessed && !empty($portalFinalEmail)) {
                $portalWaNote = " Akun Portal ({$portalFinalEmail}) berhasil disiapkan.";
            }

            \App\Models\AuditLog::createLog('Aktivasi Layanan', $customer, 'installing', 'active', 'Mengaktifkan layanan pelanggan' . $portalWaNote);

            $successMsg = ($customer->is_reseller
                ? "Mitra Reseller '{$customer->name}' berhasil diaktivasi dan otomatis masuk ke Data Reseller & Pengaturan Reseller!"
                : 'Pelanggan berhasil diaktivasi!') . $portalWaNote;

            return redirect()->back()->with('success', $successMsg);
        }
        return redirect()->back()->with('error', 'Pelanggan belum siap diaktivasi.');
    }

    private function buildNetworkConfigOnly(?\App\Models\Company $activeCompany = null): array
    {
        $activeCompany = $activeCompany ?? \App\Models\Company::resolveActiveCompany();
        $hasNetworkModule = !$activeCompany
            || $activeCompany->is_holding
            || $activeCompany->hasModule('network')
            || $activeCompany->hasModule('network_data')
            || $activeCompany->hasModule('radar_tikor');

        return [
            'has_network_module' => $hasNetworkModule,
            'ftth_required' => !$activeCompany || $activeCompany->hasFeature('ftth_required'),
            'psb_survey_required' => !$activeCompany || $activeCompany->hasFeature('psb_survey_required'),
            'psb_install_enabled' => !$activeCompany || $activeCompany->hasFeature('psb_install_enabled'),
            'network_data_enabled' => !$activeCompany || $activeCompany->hasFeature('network_data_enabled'),
        ];
    }

    /**
     * Siapkan props daftar ODP, ONT gudang, dan konfigurasi alur jaringan untuk form registrasi & aktivasi.
     */
    private function buildNetworkSelectionProps(?\App\Models\Company $activeCompany = null): array
    {
        $networkConfig = $this->buildNetworkConfigOnly($activeCompany);
        $hasNetworkModule = (bool) $networkConfig['has_network_module'];

        $availableOdps = [];
        $availableOnts = [];

        if ($hasNetworkModule) {
            if (\Illuminate\Support\Facades\Schema::hasTable('odps')) {
                $odpRows = \App\Models\Odp::whereIn('status', ['active', 'full'])
                    ->with([
                        'area:id,name',
                        'onts' => fn ($q) => $q->whereNotNull('port_number')
                            ->where(function ($sub) {
                                $sub->whereNull('status')
                                    ->orWhereNotIn('status', ['in_stock', 'damaged', 'maintenance', 'returned']);
                            })
                            ->select(['id', 'odp_id', 'customer_id', 'port_number', 'status']),
                        'onts.customer:id,name,customer_code',
                        'ports' => fn ($q) => $q->whereIn('status', ['fault', 'stop', 'reserved'])
                            ->select(['id', 'odp_id', 'port_number', 'status']),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name', 'area_id', 'total_ports', 'used_ports']);

                $odpRows->each(function ($odp) {
                    $odp->setAppends([]);
                    $odp->onts->each(function ($ont) {
                        $ont->setAppends([]);
                        $ont->customer?->setAppends([]);
                    });
                    $odp->ports->each(fn ($p) => $p->setAppends([]));
                });
                $availableOdps = $odpRows->values()->all();
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('onts')) {
                $ontRows = Ont::availableForAssignment()
                    ->get(['id', 'ont_id', 'serial_number', 'brand', 'model', 'status', 'area_id']);
                $ontRows->each(fn ($o) => $o->setAppends([]));
                $availableOnts = $ontRows->values()->all();
            }
        }

        return [
            'networkConfig' => $networkConfig,
            'availableOdps' => $availableOdps,
            'availableOnts' => $availableOnts,
        ];
    }

    /**
     * Validasi dan tautkan perangkat fisik ONT, ODP, Port ODP, & Redaman saat aktivasi layanan atau aktivasi langsung.
     */
    private function applyActivationPhysicalNetwork(Customer $customer, array $input, ?\App\Models\Company $custCompany): ?Ont
    {
        $ftthRequired = !$custCompany || $custCompany->hasFeature('ftth_required');
        $isResellerVoucher = !empty($customer->is_reseller) && (empty($customer->package_id) || (float) ($customer->base_amount ?? 0) <= 0);

        $ontId = !empty($input['ont_id']) ? (int) $input['ont_id'] : null;
        $serialNumber = isset($input['ont_serial_number']) ? trim((string) $input['ont_serial_number']) : '';
        $odpId = !empty($input['odp_id']) ? (int) $input['odp_id'] : null;
        $portNumber = !empty($input['port_number']) ? (int) $input['port_number'] : null;
        $rxPower = (isset($input['rx_power']) && trim((string) $input['rx_power']) !== '')
            ? number_format(\App\Services\DataMigrationService::parseRxPower($input['rx_power']), 2, '.', '')
            : null;

        if ($odpId && !$portNumber) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'port_number' => 'Port ODP wajib dipilih ketika ODP dipilih.',
            ]);
        }

        $existingOnt = $customer->ont ?: $customer->onts()->orderBy('id')->lockForUpdate()->first();
        $effectiveOdpId = $odpId ?: $existingOnt?->odp_id;
        $effectivePortNumber = $portNumber ?: ($odpId ? null : $existingOnt?->port_number);

        if ($ftthRequired && !$isResellerVoucher && (!$effectiveOdpId || !$effectivePortNumber)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                !$effectiveOdpId ? 'odp_id' : 'port_number' => !$effectiveOdpId
                    ? 'ODP wajib dipilih karena fitur Wajib Data Jaringan FTTH aktif pada perusahaan ini.'
                    : 'Port ODP wajib dipilih karena fitur Wajib Data Jaringan FTTH aktif pada perusahaan ini.',
            ]);
        }

        // Jika memilih unit ONT dari stok gudang
        if ($ontId && (!$existingOnt || (int) $existingOnt->id !== $ontId)) {
            $pickedOnt = Ont::whereKey($ontId)->lockForUpdate()->first();
            if (!$pickedOnt || (!is_null($pickedOnt->customer_id) && (int) $pickedOnt->customer_id !== (int) $customer->id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ont_id' => 'Perangkat ONT yang dipilih tidak tersedia atau sudah terpasang pada pelanggan lain.',
                ]);
            }

            if ($existingOnt && (int) $existingOnt->id !== (int) $pickedOnt->id) {
                $existingOnt->update([
                    'customer_id' => null,
                    'odp_id' => null,
                    'port_number' => null,
                    'odp_port_id' => null,
                    'status' => 'Sudah Set',
                ]);
            }

            $pickedOnt->update([
                'company_id' => $pickedOnt->company_id ?: $customer->company_id,
                'customer_id' => $customer->id,
                'status' => 'active',
            ]);
            $customer->setRelation('ont', $pickedOnt->fresh());
            $existingOnt = $customer->ont;
        } elseif ($serialNumber !== '') {
            $dupSn = Ont::where('serial_number', $serialNumber)
                ->whereNotNull('customer_id')
                ->where('customer_id', '!=', $customer->id)
                ->exists();
            if ($dupSn) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ont_serial_number' => "Serial Number ONT '{$serialNumber}' sudah digunakan pelanggan lain.",
                ]);
            }
        }

        if ($odpId && $portNumber) {
            $syncPayload = [
                'odp_id' => $odpId,
                'port_number' => $portNumber,
            ];
            if ($rxPower !== null) {
                $syncPayload['rx_power'] = $rxPower;
                $syncPayload['initial_rx_power'] = $existingOnt?->initial_rx_power ?? $rxPower;
            }
            if ($serialNumber !== '') {
                $syncPayload['serial_number'] = $serialNumber;
            }
            $syncedOnt = app(\App\Services\SurveyNetworkService::class)->syncInstallation($customer, $syncPayload);
            $customer->setRelation('ont', $syncedOnt);
            return $syncedOnt;
        }

        if ($existingOnt) {
            $updates = [];
            if ($serialNumber !== '' && $serialNumber !== $existingOnt->serial_number) {
                $updates['serial_number'] = $serialNumber;
            }
            if ($rxPower !== null) {
                $updates['rx_power'] = $rxPower;
                if (empty($existingOnt->initial_rx_power)) {
                    $updates['initial_rx_power'] = $rxPower;
                }
            }
            if (!empty($updates)) {
                $existingOnt->update($updates);
            }
            return $existingOnt;
        }

        if ($serialNumber !== '' || $rxPower !== null) {
            $createdOnt = Ont::create([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'area_id' => $customer->area_id,
                'serial_number' => $serialNumber !== '' ? $serialNumber : ('SN-' . strtoupper(\Illuminate\Support\Str::random(8))),
                'rx_power' => $rxPower,
                'initial_rx_power' => $rxPower,
                'status' => 'active',
            ]);
            $customer->setRelation('ont', $createdOnt);
            return $createdOnt;
        }

        return null;
    }

    /**
     * Terapkan kredensial & parameter layanan (PPPoE/Hotspot/WiFi/VLAN) pada ONT pelanggan.
     */
    private function applyOntServiceAttributes(Customer $customer, array $attrs, string $fallbackSnPrefix = 'ACT-'): ?Ont
    {
        $ont = $customer->ont;
        $hasAnyServiceInput = !empty($attrs['pppoe_user'])
            || !empty($attrs['hotspot_user'])
            || !empty($attrs['wifi_ssid'])
            || !empty($attrs['vlan_id']);

        if ($ont) {
            $ont->update([
                'wifi_ssid' => $attrs['wifi_ssid'] ?? $ont->wifi_ssid,
                'wifi_password' => $attrs['wifi_password'] ?? $ont->wifi_password,
                'pppoe_user' => $attrs['pppoe_user'] ?? $ont->pppoe_user,
                'pppoe_password' => $attrs['pppoe_password'] ?? $ont->pppoe_password,
                'vlan_mode' => $attrs['vlan_mode'] ?? $ont->vlan_mode,
                'vlan_id' => $attrs['vlan_id'] ?? $ont->vlan_id,
                'access_mode' => $attrs['access_mode'] ?? $ont->access_mode,
                'free_hotspot' => $attrs['free_hotspot'] ?? $ont->free_hotspot,
                'hotspot_user' => $attrs['hotspot_user'] ?? $ont->hotspot_user,
                'hotspot_password' => $attrs['hotspot_password'] ?? $ont->hotspot_password,
                'hotspot_vlan_id' => $attrs['hotspot_vlan_id'] ?? $ont->hotspot_vlan_id,
                'ip_login' => $attrs['ip_login'] ?? $ont->ip_login,
                'login_user' => $attrs['login_user'] ?? $ont->login_user,
                'login_password' => $attrs['login_password'] ?? $ont->login_password,
            ]);
            return $ont;
        }

        if ($hasAnyServiceInput) {
            $created = Ont::create([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'area_id' => $customer->area_id,
                'serial_number' => $fallbackSnPrefix . strtoupper(\Illuminate\Support\Str::random(8)),
                'wifi_ssid' => $attrs['wifi_ssid'] ?? null,
                'wifi_password' => $attrs['wifi_password'] ?? null,
                'pppoe_user' => $attrs['pppoe_user'] ?? null,
                'pppoe_password' => $attrs['pppoe_password'] ?? null,
                'vlan_mode' => $attrs['vlan_mode'] ?? null,
                'vlan_id' => $attrs['vlan_id'] ?? null,
                'access_mode' => $attrs['access_mode'] ?? 'PPPOE',
                'free_hotspot' => !empty($attrs['free_hotspot']),
                'hotspot_user' => $attrs['hotspot_user'] ?? null,
                'hotspot_password' => $attrs['hotspot_password'] ?? null,
                'hotspot_vlan_id' => $attrs['hotspot_vlan_id'] ?? null,
                'ip_login' => $attrs['ip_login'] ?? null,
                'login_user' => $attrs['login_user'] ?? null,
                'login_password' => $attrs['login_password'] ?? null,
                'status' => 'active',
            ]);
            $customer->setRelation('ont', $created);
            return $created;
        }

        return null;
    }

    private function authorizeCustomerMutation(Request $request, Customer $customer, array $permissions, string $scopeModule = 'customers_all'): void
    {
        $user = $request->user();
        if (!$user) {
            abort(403, 'Akses tidak diizinkan.');
        }

        $roleStr = strtolower(trim((string) ($user->role ?? '')));
        $isAdmin = in_array($roleStr, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']);

        if ($isAdmin) {
            return;
        }

        $hasPerm = false;
        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                $hasPerm = true;
                break;
            }
        }
        abort_unless($hasPerm, 403, 'Anda tidak memiliki izin untuk mengubah data pelanggan ini.');
        abort_unless(DataScopeService::applyCustomerScope(Customer::query(), $user, $scopeModule)->whereKey($customer->id)->exists(), 403, 'Pelanggan ini berada di luar cakupan wilayah/tugas Anda.');
    }

    public function updateOntInline(Request $request, Customer $customer)
    {
        $this->authorizeCustomerMutation($request, $customer, ['menu_customers_installed', 'menu_customers_activation', 'menu_customers_all', 'customers_installed_ont_config', 'customers_activation_activate']);
        // Check if there are any pending material requests
        $pendingRequest = \App\Models\MaterialTransaction::where('customer_id', $customer->id)
            ->where('status', 'pending')
            ->where(function($q) {
                $q->where('purpose', 'like', '%Request%')
                  ->orWhere('transaction_number', 'like', 'REQ-%');
            })
            ->first();
            
        if ($pendingRequest) {
            return back()->with('error', 'Tidak dapat menyelesaikan instalasi karena ada Request Material Tambahan yang belum disetujui Admin.');
        }

        $validated = $request->validate([
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
            'pppoe_user' => 'nullable|string',
            'pppoe_password' => 'nullable|string',
            'vlan_mode' => 'nullable|string',
            'vlan_id' => 'nullable|string',
            'access_mode' => 'nullable|string',
            'free_hotspot' => 'nullable|boolean',
            'hotspot_user' => 'nullable|string',
            'hotspot_password' => 'nullable|string',
            'hotspot_vlan_id' => 'nullable|string',
            'ip_login' => 'nullable|string',
            'login_user' => 'nullable|string',
            'login_password' => 'nullable|string',
        ]);

        if ($customer->ont) {
            $accessMode = $validated['access_mode'] ?? $customer->ont->access_mode ?? 'PPPOE';
            $isHotspot = in_array(strtoupper($accessMode), ['HOTSPOT', 'HOTSPOT/MEMBER', 'MEMBER']);
            if ($isHotspot) {
                $memberUser = ($validated['pppoe_user'] ?? null) ?: ($validated['hotspot_user'] ?? null) ?: $customer->ont->pppoe_user ?: $customer->ont->hotspot_user;
                $memberPass = ($validated['pppoe_password'] ?? null) ?: ($validated['hotspot_password'] ?? null) ?: $customer->ont->pppoe_password ?: $customer->ont->hotspot_password;
                if ($memberUser) {
                    $validated['pppoe_user'] = $memberUser;
                    $validated['hotspot_user'] = $memberUser;
                }
                if ($memberPass) {
                    $validated['pppoe_password'] = $memberPass;
                    $validated['hotspot_password'] = $memberPass;
                }
            }

            $pppoeUserCheck = trim((string) ($validated['pppoe_user'] ?? $customer->ont->pppoe_user ?? ''));
            if (!empty($validated['pppoe_user'])) {
                $dup = \App\Http\Controllers\OntController::findPppoeDuplicate($validated['pppoe_user'], $customer->ont->id, $customer->id);
                if ($dup) {
                    $detail = $dup->customer ? " (digunakan pelanggan {$dup->customer->name} / {$dup->customer->customer_code})" : " (digunakan ONT SN: {$dup->serial_number})";
                    return back()->withErrors([
                        'pppoe_user' => "Akun Member / PPPoE '{$validated['pppoe_user']}' sudah digunakan{$detail}. Sistem otomatis menolak duplikasi akun!"
                    ])->withInput();
                }
            }

            if (!$isHotspot) {
                $isFreeHotspot = array_key_exists('free_hotspot', $validated) ? (bool) $validated['free_hotspot'] : (bool) $customer->ont->free_hotspot;
                $hsTrim = trim((string) ($validated['hotspot_user'] ?? ''));
                if ($hsTrim !== '') {
                    $hsConflict = \App\Http\Controllers\OntController::findHotspotUserConflict($hsTrim, $customer->ont->id, $customer->id, $pppoeUserCheck);
                    if ($hsConflict) {
                        return back()->withErrors(['hotspot_user' => $hsConflict])->withInput();
                    }
                    $validated['hotspot_user'] = $hsTrim;
                } elseif ($isFreeHotspot && array_key_exists('hotspot_user', $validated)) {
                    $validated['hotspot_user'] = app(\App\Services\RadiusService::class)->generateUniqueFreeHotspotUsername($customer, $pppoeUserCheck);
                }
                if ($isFreeHotspot && array_key_exists('hotspot_password', $validated) && trim((string) ($validated['hotspot_password'] ?? '')) === '') {
                    $validated['hotspot_password'] = app(\App\Services\RadiusService::class)->generateRandomHotspotPassword($validated['hotspot_user'] ?? $customer->ont->hotspot_user);
                }
            }

            $oldOntPppoe = $customer->ont->pppoe_user;
            $oldOntHotspot = $customer->ont->hotspot_user;
            $customer->ont->update($validated);
            $customer->setRelation('ont', $customer->ont->fresh());
            if (isset($validated['wifi_ssid']) || isset($validated['wifi_password'])) {
                $customer->update(array_filter([
                    'wifi_ssid' => $validated['wifi_ssid'] ?? $customer->wifi_ssid,
                    'wifi_password' => $validated['wifi_password'] ?? $customer->wifi_password,
                ], fn($val) => !is_null($val)));
            }
            try {
                app(\App\Services\RadiusService::class)->syncCustomer(
                    $customer,
                    array_values(array_unique(array_filter([$oldOntPppoe, $oldOntHotspot])))
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[RADIUS] ONT update sync error: ' . $e->getMessage());
            }
            return back()->with('success', 'Data konfigurasi ONT berhasil diperbarui.');
        }
        
        return back()->with('error', 'Data ONT tidak ditemukan.');
    }

    /**
     * 1. Update Data Booking & Lokasi Inline
     */
    public function updateBookingInline(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerMutation($request, $customer, ['customers_booking_edit', 'menu_customers_booking', 'menu_customers_all'], 'customers_booking');
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('customers', 'email')->ignore($customer->id),
                function ($attribute, $value, $fail) use ($customer) {
                    $userExists = \App\Models\User::where('email', $value)
                        ->when($customer->user_id, fn($q) => $q->where('id', '!=', $customer->user_id))
                        ->exists();
                    if ($userExists) {
                        $fail('Email ini sudah digunakan oleh akun login sistem lain.');
                    }
                }
            ],
            'latitude' => 'nullable|string|max:50',
            'longitude' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
            'registration_date' => 'nullable|date',
            'sales_id' => 'nullable|exists:users,id',
            'package_id' => 'nullable|exists:internet_packages,id',
            'area_id' => 'nullable|exists:areas,id',
            'address' => 'nullable|string',
            'phone' => 'nullable|string|max:50',
            'identity_photo' => 'nullable|file|mimes:jpeg,png,jpg,webp,heic|max:15360',
            'remove_identity_photo' => 'nullable',
        ], [
            'email.unique' => 'Email ini sudah terdaftar pada pelanggan lain. Silakan gunakan email berbeda.',
            'email.email' => 'Format penulisan email tidak valid.',
        ]);

        $user = auth()->user();
        $userRole = strtolower(trim($user?->role ?? ''));
        $isSuperAdmin = in_array($userRole, ['admin', 'super admin', 'superadmin', 'super-admin']) 
            || ($user && method_exists($user, 'hasRole') && ($user->hasRole('super admin') || $user->hasRole('admin')))
            || ($user && $user->id === 1);

        if (!$isSuperAdmin) {
            unset($validated['sales_id']);
        } else {
            $validated['sales_id'] = !empty($validated['sales_id']) ? $validated['sales_id'] : null;
        }

        $validated['package_id'] = !empty($validated['package_id']) ? $validated['package_id'] : null;
        $validated['area_id'] = !empty($validated['area_id']) ? $validated['area_id'] : null;

        // Sanitasi koordinat latitude & longitude
        $latInput = trim((string) ($validated['latitude'] ?? ''));
        $lngInput = trim((string) ($validated['longitude'] ?? ''));
        if (str_contains($latInput, ',') && empty($lngInput)) {
            $parts = explode(',', $latInput);
            if (count($parts) >= 2) {
                $latInput = trim($parts[0]);
                $lngInput = trim($parts[1]);
            }
        }
        $latInput = str_replace(',', '.', $latInput);
        $lngInput = str_replace(',', '.', $lngInput);
        $validated['latitude'] = (is_numeric($latInput) && $latInput !== '') ? $latInput : null;
        $validated['longitude'] = (is_numeric($lngInput) && $lngInput !== '') ? $lngInput : null;

        if (!empty($validated['area_id'])) {
            $area = \App\Models\Area::find($validated['area_id']);
            if ($area) {
                $validated['area'] = $area->name;
            }
        }

        // Proses Foto KTP jika diunggah dari form booking
        if ($request->hasFile('identity_photo')) {
            if ($customer->identity_photo && Storage::disk('public')->exists($customer->identity_photo)) {
                try { Storage::disk('public')->delete($customer->identity_photo); } catch (\Throwable $e) {}
            }
            $validated['identity_photo'] = ImageCompressionService::compressAndStore(
                $request->file('identity_photo'),
                'ktp',
                'public'
            );
        } elseif ($request->boolean('remove_identity_photo')) {
            if ($customer->identity_photo && Storage::disk('public')->exists($customer->identity_photo)) {
                try { Storage::disk('public')->delete($customer->identity_photo); } catch (\Throwable $e) {}
            }
            $validated['identity_photo'] = null;
        }

        // Sinkronisasi nomor kontak jika ada perubahan
        if (!empty($validated['phone'])) {
            $rawPhone = trim($validated['phone']);
            if ($customer->user_id) {
                User::where('id', $customer->user_id)->update(['phone' => User::sanitizePhone($rawPhone)]);
                Customer::where('user_id', $customer->user_id)->where('id', '!=', $customer->id)->update(['phone' => $rawPhone]);
            }
            if (!empty($customer->customer_code)) {
                Customer::where('customer_code', $customer->customer_code)->where('id', '!=', $customer->id)->update(['phone' => $rawPhone]);
            }
        }

        $oldArea = $customer->areaModel?->name ?? $customer->area ?? '-';
        $customer->update($validated);

        if ($customer->user) {
            $userUpdate = [];
            if (!empty($validated['name'])) $userUpdate['name'] = $validated['name'];
            if (!empty($validated['email'])) $userUpdate['email'] = $validated['email'];
            if (!empty($validated['area_id'])) $userUpdate['area_id'] = $validated['area_id'];
            if (!empty($userUpdate)) {
                $customer->user->update($userUpdate);
            }
        }

        $logDesc = 'Memperbarui data booking, lokasi, & sales';
        if ($customer->wasChanged('area_id') || $customer->wasChanged('area')) {
            $newArea = $customer->areaModel?->name ?? $customer->area ?? '-';
            $logDesc .= " (Area berpindah: {$oldArea} -> {$newArea}, otomatis sinkron ke perangkat, jadwal teknisi, surat jalan material, survey, tiket, & user)";
        }

        \App\Models\AuditLog::createLog('Edit Booking & Lokasi', $customer, $customer->status, $customer->status, $logDesc);

        return back()->with('success', 'Data booking & lokasi berhasil diperbarui.');
    }

    /**
     * Quick update for customer coordinates (lat/long), address, KTP photo, house photo, and phone.
     * Automatically syncs to:
     * 1. Booking data (customers.identity_photo and all connected customer records)
     * 2. Survey data (surveys.photos for this customer)
     * 3. ONT device records (ont.photo_customer)
     * 4. All customer phone data (customers, users, pgk_tickets)
     */
    public function quickUpdate(Request $request, Customer $customer)
    {
        $this->authorizeCustomerMutation($request, $customer, ['menu_customers_all', 'customers_all_edit', 'menu_customers_booking', 'customers_booking_edit', 'menu_customers_survey', 'menu_customers_installed']);
        try {
            $request->validate([
                'phone' => 'nullable|string|max:50',
                'address' => 'nullable|string|max:1000',
                'latitude' => 'nullable|string|max:60',
                'longitude' => 'nullable|string|max:60',
                'identity_photo' => 'nullable|file|mimes:jpeg,png,jpg,webp,heic|max:15360',
                'house_photo' => 'nullable|file|mimes:jpeg,png,jpg,webp,heic|max:15360',
                'remove_identity_photo' => 'nullable',
                'remove_house_photo' => 'nullable',
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            $firstErr = collect($ve->errors())->flatten()->first() ?? 'Validasi input gagal.';
            return response()->json([
                'success' => false,
                'message' => $firstErr,
                'errors' => $ve->errors(),
            ], 422);
        }

        try {
            return DB::transaction(function () use ($request, $customer) {
                $updateData = [];

                // 1. Parsing Titik Koordinat GPS
                $lat = $request->input('latitude');
                $lng = $request->input('longitude');

                if ($lat !== null || $lng !== null) {
                    $latStr = trim((string)($lat ?? ''));
                    $lngStr = trim((string)($lng ?? ''));

                    // Jika user input format "lat, lng" di field latitude
                    if (str_contains($latStr, ',') && empty($lngStr)) {
                        $parts = explode(',', $latStr);
                        $latStr = trim($parts[0] ?? '');
                        $lngStr = trim($parts[1] ?? '');
                    }

                    // Ganti koma desimal ke titik desimal
                    $latStr = str_replace(',', '.', $latStr);
                    $lngStr = str_replace(',', '.', $lngStr);

                    if (is_numeric($latStr) && is_numeric($lngStr)) {
                        $fLat = (float) $latStr;
                        $fLng = (float) $lngStr;

                        // Auto swap jika Longitude tertukar dengan Latitude
                        if ($fLat > 20 && $fLng < 0) {
                            $temp = $fLat;
                            $fLat = $fLng;
                            $fLng = $temp;
                        }

                        // Auto fix missing minus sign untuk area Indonesia
                        if ($fLat > 0 && $fLat >= 5 && $fLat <= 11 && $fLng >= 95 && $fLng <= 141) {
                            $fLat = -1 * abs($fLat);
                        }

                        // Auto fix decimal shift (-69.xxx / -70.xxx)
                        if ($fLat <= -60 && $fLat >= -75) {
                            $fLat = $fLat / 10;
                        }

                        // Validasi batas geografis bumi
                        if ($fLat >= -90 && $fLat <= 90 && $fLng >= -180 && $fLng <= 180) {
                            $latStr = number_format($fLat, 8, '.', '');
                            $lngStr = number_format($fLng, 8, '.', '');
                        }
                    }

                    if ($request->has('latitude')) {
                        $updateData['latitude'] = (!empty($latStr) && is_numeric($latStr)) ? $latStr : null;
                    }
                    if ($request->has('longitude')) {
                        $updateData['longitude'] = (!empty($lngStr) && is_numeric($lngStr)) ? $lngStr : null;
                    }
                }

                // 2. Alamat Pelanggan
                if ($request->has('address')) {
                    $updateData['address'] = $request->input('address');
                }

                // 3. Nomor Kontak Pelanggan (Sinkronkan ke SEMUA data pelanggan terkait)
                if ($request->has('phone')) {
                    $rawPhone = trim((string)$request->input('phone'));
                    $updateData['phone'] = $rawPhone ?: null;

                    if ($rawPhone !== '') {
                        // A. Sinkronkan ke akun user login (users) jika ada user_id
                        if ($customer->user_id) {
                            User::where('id', $customer->user_id)->update(['phone' => User::sanitizePhone($rawPhone)]);
                            // Sinkronkan ke semua langganan pelanggan yang memakai user_id yang sama
                            Customer::where('user_id', $customer->user_id)
                                ->where('id', '!=', $customer->id)
                                ->update(['phone' => $rawPhone]);
                        }

                        // B. Sinkronkan ke semua profil pelanggan yang memiliki customer_code yang sama
                        if (!empty($customer->customer_code)) {
                            Customer::where('customer_code', $customer->customer_code)
                                ->where('id', '!=', $customer->id)
                                ->update(['phone' => $rawPhone]);
                        }

                        // C. Sinkronkan ke tiket komplain aktif (PGK tickets) jika ada
                        try {
                            DB::table('pgk_tickets')
                                ->where('customer_id', $customer->id)
                                ->whereIn('status', ['open', 'in_progress', 'pending'])
                                ->update(['complainant_phone' => $rawPhone]);
                        } catch (\Throwable $te) {
                            Log::warning('[quickUpdate] PGK phone sync ignored: ' . $te->getMessage());
                        }
                    }
                }

                // 4. Proses Foto KTP -> Sinkron ke Data Booking
                $removeKtp = filter_var($request->input('remove_identity_photo'), FILTER_VALIDATE_BOOLEAN);
                if ($removeKtp) {
                    if ($customer->identity_photo && Storage::disk('public')->exists($customer->identity_photo)) {
                        try { Storage::disk('public')->delete($customer->identity_photo); } catch (\Throwable $e) {}
                    }
                    $updateData['identity_photo'] = null;

                    // Sinkronkan ke akun / profil booking lain jika terhubung
                    if ($customer->user_id) {
                        Customer::where('user_id', $customer->user_id)->update(['identity_photo' => null]);
                    } elseif (!empty($customer->customer_code)) {
                        Customer::where('customer_code', $customer->customer_code)->update(['identity_photo' => null]);
                    }
                } elseif ($request->hasFile('identity_photo')) {
                    if ($customer->identity_photo && Storage::disk('public')->exists($customer->identity_photo)) {
                        try { Storage::disk('public')->delete($customer->identity_photo); } catch (\Throwable $e) {}
                    }
                    $ktpPath = ImageCompressionService::compressAndStore(
                        $request->file('identity_photo'),
                        'ktp',
                        'public'
                    );
                    $updateData['identity_photo'] = $ktpPath;

                    // Sinkronkan ke akun / profil booking lain jika terhubung
                    if ($customer->user_id) {
                        Customer::where('user_id', $customer->user_id)->update(['identity_photo' => $ktpPath]);
                    } elseif (!empty($customer->customer_code)) {
                        Customer::where('customer_code', $customer->customer_code)->update(['identity_photo' => $ktpPath]);
                    }
                }

                // 5. Proses Foto Rumah -> Sinkron ke Data Survey & ONT
                $removeHouse = filter_var($request->input('remove_house_photo'), FILTER_VALIDATE_BOOLEAN);
                if ($removeHouse) {
                    if ($customer->house_photo && Storage::disk('public')->exists($customer->house_photo)) {
                        try { Storage::disk('public')->delete($customer->house_photo); } catch (\Throwable $e) {}
                    }
                    $updateData['house_photo'] = null;

                    // A. Hapus/sinkron dari perangkat ONT
                    if ($customer->ont && $customer->ont->photo_customer) {
                        $customer->ont->update(['photo_customer' => null]);
                    }

                    // B. Hapus/sinkron dari data survey pelanggan
                    try {
                        $surveys = $customer->surveys;
                        if ($surveys && $surveys->isNotEmpty()) {
                            foreach ($surveys as $survey) {
                                $sPhotos = is_array($survey->photos) ? $survey->photos : (json_decode($survey->photos ?? '[]', true) ?: []);
                                $filtered = array_values(array_filter($sPhotos, function ($item) {
                                    $lbl = is_array($item) ? ($item['label'] ?? '') : '';
                                    return stripos($lbl, 'rumah') === false;
                                }));
                                $survey->photos = !empty($filtered) ? $filtered : null;
                                $survey->save();
                            }
                        }
                    } catch (\Throwable $se) {
                        Log::warning('[quickUpdate] Survey remove house photo warning: ' . $se->getMessage());
                    }

                } elseif ($request->hasFile('house_photo')) {
                    if ($customer->house_photo && Storage::disk('public')->exists($customer->house_photo)) {
                        try { Storage::disk('public')->delete($customer->house_photo); } catch (\Throwable $e) {}
                    }
                    $housePath = ImageCompressionService::compressAndStore(
                        $request->file('house_photo'),
                        'house_photos',
                        'public'
                    );
                    $updateData['house_photo'] = $housePath;

                    // A. Sinkronkan ke ONT photo_customer
                    if ($customer->ont) {
                        $customer->ont->update(['photo_customer' => $housePath]);
                    }

                    // B. Sinkronkan ke data survey (surveys table)
                    try {
                        $surveys = $customer->surveys;
                        if ($surveys && $surveys->isNotEmpty()) {
                            foreach ($surveys as $survey) {
                                $sPhotos = is_array($survey->photos) ? $survey->photos : (json_decode($survey->photos ?? '[]', true) ?: []);
                                $foundHouse = false;
                                foreach ($sPhotos as &$p) {
                                    $label = is_array($p) ? ($p['label'] ?? '') : '';
                                    if (stripos($label, 'rumah') !== false) {
                                        $p['path'] = $housePath;
                                        $foundHouse = true;
                                        break;
                                    }
                                }
                                unset($p);
                                if (!$foundHouse) {
                                    $sPhotos[] = [
                                        'label' => 'Foto Rumah Pelanggan',
                                        'path' => $housePath,
                                    ];
                                }
                                $survey->photos = !empty($sPhotos) ? $sPhotos : null;
                                $survey->save();
                            }
                        } elseif ($customer->status === 'survey' || $customer->status === 'booking') {
                            // Jika pelanggan belum punya record survey di database, buatkan draft survey
                            \App\Models\Survey::create([
                                'customer_id' => $customer->id,
                                'survey_date' => now()->toDateString(),
                                'feasibility' => 'feasible',
                                'photos' => [
                                    [
                                        'label' => 'Foto Rumah Pelanggan',
                                        'path' => $housePath,
                                    ]
                                ],
                            ]);
                        }
                    } catch (\Throwable $se) {
                        Log::warning('[quickUpdate] Survey sync house photo warning: ' . $se->getMessage());
                    }
                }

                // Update data model Customer
                $customer->update($updateData);

                // Catat Audit Log
                $actor = auth()->user()?->name ?? 'Admin/Petugas';
                \App\Models\AuditLog::createLog(
                    'Update Cepat Pelanggan',
                    $customer,
                    $customer->status,
                    $customer->status,
                    "Petugas {$actor} memperbarui info cepat pelanggan {$customer->name} ({$customer->customer_code}) [Alamat/GPS/Foto KTP/Foto Rumah/Kontak]."
                );

                // Siapkan URL respons terbaru
                $identityPhotoUrl = null;
                if ($customer->identity_photo) {
                    $identityPhotoUrl = str_starts_with($customer->identity_photo, 'http')
                        ? $customer->identity_photo
                        : asset('storage/' . $customer->identity_photo);
                }

                $housePhotoUrl = null;
                if ($customer->house_photo) {
                    $housePhotoUrl = str_starts_with($customer->house_photo, 'http')
                        ? $customer->house_photo
                        : asset('storage/' . $customer->house_photo);
                } elseif ($customer->ont?->photo_customer) {
                    $housePhotoUrl = asset('storage/' . $customer->ont->photo_customer);
                }

                $customerData = [
                    'id' => $customer->id,
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'address' => $customer->address,
                    'latitude' => $customer->latitude,
                    'longitude' => $customer->longitude,
                    'area' => $customer->areaModel?->name ?? $customer->area,
                    'package' => $customer->package?->name,
                    'identity_photo' => $customer->identity_photo,
                    'identity_photo_url' => $identityPhotoUrl,
                    'house_photo' => $customer->house_photo,
                    'house_photo_url' => $housePhotoUrl,
                ];

                return response()->json([
                    'success' => true,
                    'message' => "Data pelanggan {$customer->name} berhasil diperbarui & disinkronkan ke data booking, survey, dan kontak!",
                    'customer' => $customerData,
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('[CustomerController::quickUpdate] Fatal error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan data: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function authorizeCustomerInlineAction(array $permissions, string $message): void
    {
        $user = auth()->user();
        if (!$user || $user->isAdmin()) {
            return;
        }
        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return;
            }
        }
        abort(403, $message);
    }

    /**
     * 2. Update Jadwal Survey Inline
     */
    public function updateSurveySchedule(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerInlineAction(
            ['customers_survey_assign', 'customers_survey_reschedule', 'customers_survey_edit', 'customers_all_edit'],
            'Anda tidak memiliki hak akses untuk memperbarui jadwal survey pelanggan.'
        );

        $techIds = $request->input('technician_ids', []);
        if (empty($techIds) && $request->filled('technician_id')) {
            $techIds = [$request->input('technician_id')];
        }

        $validated = $request->validate([
            'technician_ids' => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
            'technician_id' => 'nullable|exists:users,id',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'nullable|string',
            'status' => 'required|in:scheduled,on_the_way,working,done,cancelled',
            'notes' => 'nullable|string',
        ]);

        if (empty($techIds) && !empty($validated['technician_id'])) {
            $techIds = [$validated['technician_id']];
        }

        // Normalisasi format jam HH:mm jika dari input time HTML
        if (!empty($validated['scheduled_time']) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $validated['scheduled_time'])) {
            $validated['scheduled_time'] = substr($validated['scheduled_time'], 0, 5);
        }

        // Hapus jadwal survey sebelumnya agar penugasan akurat sesuai petugas terpilih
        $customer->technicianSchedules()
            ->where('type', 'survey')
            ->whereIn('status', ['scheduled', 'on_the_way', 'working', 'rescheduled'])
            ->delete();

        foreach ($techIds as $tId) {
            \App\Models\TechnicianSchedule::create([
                'customer_id' => $customer->id,
                'technician_id' => $tId,
                'type' => 'survey',
                'status' => $validated['status'],
                'scheduled_date' => $validated['scheduled_date'],
                'scheduled_time' => $validated['scheduled_time'] ?: null,
                'notes' => $validated['notes'] ?: 'Jadwal survey',
                'area_id' => $customer->area_id,
            ]);
        }

        \App\Models\AuditLog::createLog('Edit Jadwal Survey', $customer, $customer->status, $customer->status, 'Memperbarui jadwal survey teknisi');

        return back()->with('success', 'Jadwal survey berhasil disimpan.');
    }

    /**
     * 3. Update Laporan Hasil Survey Inline
     */
    public function updateSurveyReport(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerInlineAction(
            ['customers_survey_report', 'customers_survey_edit', 'customers_all_edit'],
            'Anda tidak memiliki hak akses untuk memperbarui laporan hasil survey pelanggan.'
        );

        $validated = $request->validate([
            'surveyor_id' => 'required|exists:users,id',
            'survey_date' => 'required|date',
            'odp_id' => 'nullable|exists:odps,id',
            'port_number' => 'nullable|integer',
            'distance_meters' => 'nullable|numeric',
            'signal_loss' => 'nullable|numeric',
            'port_available' => 'nullable|boolean',
            'feasibility' => 'required|in:feasible,not_feasible,conditional',
            'notes' => 'nullable|string',
            'photos' => 'nullable|array',
            'photos.*.label' => 'nullable|string',
            'photos.*.file' => 'nullable|image|max:10240',
        ]);

        $survey = $customer->surveys()->first();

        $photoPaths = $survey ? ($survey->photos ?? []) : [];
        if ($request->has('photos') && is_array($request->photos)) {
            foreach ($request->photos as $idx => $photoItem) {
                if (isset($photoItem['file']) && $photoItem['file'] instanceof \Illuminate\Http\UploadedFile) {
                    $path = $photoItem['file']->store('surveys', 'public');
                    $photoPaths[] = [
                        'label' => $photoItem['label'] ?? ('Foto ' . ($idx + 1)),
                        'path' => $path,
                    ];
                }
            }
        }

        $payload = [
            'surveyor_id' => $validated['surveyor_id'],
            'survey_date' => $validated['survey_date'],
            'odp_id' => $validated['odp_id'] ?? null,
            'port_number' => $validated['port_number'] ?? null,
            'distance_meters' => $validated['distance_meters'] ?? null,
            'signal_loss' => $validated['signal_loss'] ?? null,
            'port_available' => $request->boolean('port_available', false),
            'feasibility' => $validated['feasibility'],
            'notes' => $validated['notes'] ?? null,
            'photos' => !empty($photoPaths) ? $photoPaths : null,
        ];

        app(\App\Services\SurveyNetworkService::class)->save($customer, $survey ?? new Survey(), $payload);

        // Sinkronisasi otomatis ke profil pelanggan jika ada foto berlabel Rumah
        if (!empty($photoPaths)) {
            foreach ($photoPaths as $pItem) {
                $lbl = is_array($pItem) ? ($pItem['label'] ?? '') : '';
                $pth = is_array($pItem) ? ($pItem['path'] ?? '') : '';
                if (stripos($lbl, 'rumah') !== false && !empty($pth)) {
                    $customer->update(['house_photo' => $pth]);
                    if ($customer->ont) {
                        $customer->ont->update(['photo_customer' => $pth]);
                    }
                    break;
                }
            }
        }

        \App\Models\AuditLog::createLog('Edit Laporan Survey', $customer, $customer->status, $customer->status, 'Memperbarui hasil laporan survey');

        return back()->with('success', 'Hasil laporan survey berhasil disimpan.');
    }

    /**
     * Pulihkan alokasi bekal material instalasi sebelumnya (jika ada) untuk pelanggan ini.
     */
    private function restorePreviousInstallationBekal(Customer $customer, ?int $customerAreaId = null): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('material_transactions')) {
            return;
        }
        $custCompany = $customer->company_id ? \App\Models\Company::findSafe((int) $customer->company_id) : \App\Models\Company::resolveActiveCompany();
        if ($custCompany && !$custCompany->hasFeature('material_tracking_enabled')) {
            return;
        }
        $targetAreaId = $customerAreaId ?: ($customer->area_id ?: \App\Models\Area::where('name', $customer->area)->value('id'));

        $prevAllocations = \App\Models\MaterialTransaction::where(function($q) use ($customer) {
                $q->where(function($q2) use ($customer) {
                    $q2->where('source_type', 'jadwal_instalasi')
                       ->where('source_id', $customer->id);
                })->orWhere(function($q2) use ($customer) {
                    $q2->where('customer_id', $customer->id)
                       ->where('transaction_number', 'like', 'OUT-BEKAL-%');
                });
            })
            ->with('items.material')
            ->get();

        foreach ($prevAllocations as $pa) {
            $allocAreaId = $pa->area_id ?: $targetAreaId;
            if ($pa->status === 'approved' && !$pa->is_migration) {
                foreach ($pa->items as $pi) {
                    if ($pi->material && (float) $pi->quantity > 0) {
                        \App\Services\MaterialService::restoreOperationalStock(
                            $pi->material,
                            (float) $pi->quantity,
                            $allocAreaId,
                            $pi->unit
                        );
                    }
                }
            }
            $pa->skipStockRestoreOnDelete = true;
            $pa->items()->delete();
            $pa->delete();
        }
    }

    /**
     * Alokasikan dan potong stok bekal material instalasi ke gudang area.
     */
    private function allocateInstallationBekal(
        Customer $customer,
        array $materialItems,
        ?array $onts = null,
        array $techIds = [],
        ?int $customerAreaId = null
    ): array {
        if (!\Illuminate\Support\Facades\Schema::hasTable('material_transactions')) {
            return ['matLines' => [], 'trxNumbers' => []];
        }
        $custCompany = $customer->company_id ? \App\Models\Company::findSafe((int) $customer->company_id) : \App\Models\Company::resolveActiveCompany();
        if ($custCompany && !$custCompany->hasFeature('material_tracking_enabled')) {
            return ['matLines' => [], 'trxNumbers' => []];
        }
        $targetAreaId = $customerAreaId ?: ($customer->area_id ?: \App\Models\Area::where('name', $customer->area)->value('id'));
        if (!$targetAreaId) {
            return ['matLines' => [], 'trxNumbers' => []];
        }

        // Cegah pemotongan ganda (OUT-BEKAL baru) apabila pelanggan sudah memiliki transaksi penyelesaian instalasi (OUT-INSTALASI)
        $hasCompletedInstallation = \App\Models\MaterialTransaction::where('type', 'out')
            ->where('status', 'approved')
            ->where('transaction_number', 'like', 'OUT-INSTALASI-%')
            ->where(function ($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                  ->orWhere('transaction_number', 'like', 'OUT-INSTALASI-%-' . $customer->id);
            })
            ->exists();

        $deductItems = [];
        $matLines = [];
        $trxNumbers = [];

        foreach ($materialItems as $m) {
            if (empty($m['name'])) continue;
            $qty = isset($m['qty']) ? (float) $m['qty'] : 0;
            if ($qty <= 0) continue;

            $matName = trim($m['name']);
            $unitStr = !empty($m['unit']) ? trim($m['unit']) : 'pcs';

            // Resolusi model Material
            $material = null;
            if (!empty($m['material_id'])) {
                $material = \App\Models\Material::find($m['material_id']);
            }
            if (!$material && !empty($m['id'])) {
                if (str_starts_with((string) $m['id'], 'mat-')) {
                    $material = \App\Models\Material::find(substr((string) $m['id'], 4));
                } elseif (is_numeric($m['id'])) {
                    $trxItem = \App\Models\MaterialTransactionItem::with('material')->find($m['id']);
                    $material = $trxItem?->material;
                }
            }
            if (!$material) {
                $nameLower = strtolower($matName);
                $cleanName = trim(preg_replace('/\s*\(.*?\)\s*/', '', $nameLower));
                $cleanName = trim(preg_replace('/^test\s+/i', '', $cleanName));
                
                // Prioritaskan material yang memiliki stok aktif di area target pelanggan
                $material = \App\Models\Material::where('id', '>', 260)
                    ->where(function ($q) {
                        $q->where('is_active', true)->orWhereNull('is_active');
                    })
                    ->where(function ($q) use ($cleanName, $matName) {
                        $q->where('name', 'like', "%{$matName}%")
                          ->orWhere('name', 'like', "%{$cleanName}%");
                    })
                    ->orderByRaw("
                        (SELECT COALESCE(ms.stock, 0) FROM material_stocks ms WHERE ms.material_id = materials.id AND ms.area_id = ?) DESC,
                        CASE WHEN is_migration = 0 OR is_migration IS NULL THEN 0 ELSE 1 END,
                        id ASC
                    ", [$targetAreaId])
                    ->first();

                if (!$material && (str_contains($cleanName, 'kabel') || str_contains($cleanName, 'frecon'))) {
                    $material = \App\Models\Material::where('id', '>', 260)
                        ->where(function ($q) {
                            $q->where('is_active', true)->orWhereNull('is_active');
                        })
                        ->where(function ($q) {
                            $q->where('category', 'Kabel Drop')
                              ->orWhere('category', 'Kabel')
                              ->orWhere('name', 'like', '%kabel%')
                              ->orWhere('name', 'like', '%frecon%');
                        })
                        ->orderByRaw("
                            (SELECT COALESCE(ms.stock, 0) FROM material_stocks ms WHERE ms.material_id = materials.id AND ms.area_id = ?) DESC,
                            id ASC
                        ", [$targetAreaId])
                        ->first();
                }
            }

            if ($material) {
                $rawInputUnit = strtolower(trim($unitStr));
                if (!$unitStr || $unitStr === 'pcs') {
                    $unitStr = $material->unit ?: 'pcs';
                    if (str_contains(strtolower($material->name), 'kabel') || str_contains(strtolower($material->name), 'frecon')) {
                        $unitStr = 'meter';
                    }
                }

                // Konversi HANYA jika diinput dalam satuan roll/pcs kecil (misal 1-5 roll), JANGAN kalikan meter aktual (misal 50m/150m)!
                if ($material->meter_per_roll > 0) {
                    $isExplicitRoll = in_array($rawInputUnit, ['roll', 'rol', 'haspel'], true)
                        || ($rawInputUnit === 'pcs' && $qty <= 10);

                    if ($isExplicitRoll) {
                        $qty = $qty * $material->meter_per_roll;
                        $unitStr = 'meter';
                    }
                }

                $deductItems[] = [
                    'material' => $material,
                    'qty' => $qty,
                    'unit' => $unitStr,
                    'trx_number' => $m['trx_number'] ?? null,
                ];
            }

            $matLines[] = "Material: " . $matName . " (" . $qty . " " . $unitStr . ")";
            if (!empty($m['trx_number']) && $m['trx_number'] !== 'STOK-UTAMA') {
                $trxNumbers[] = $m['trx_number'];
            }
        }

        // Tambahkan ONT ke alokasi stok bekal jika belum ada di deductItems
        if (!empty($onts)) {
            foreach ($onts as $ont) {
                $ontMaterial = \App\Services\MaterialService::resolveOntMaterial($ont);

                if ($ontMaterial) {
                    $alreadyInDeduct = false;
                    foreach ($deductItems as $di) {
                        if ($di['material']->id === $ontMaterial->id) {
                            $alreadyInDeduct = true;
                            break;
                        }
                    }
                    if (!$alreadyInDeduct) {
                        $deductItems[] = [
                            'material' => $ontMaterial,
                            'qty' => 1,
                            'unit' => 'pcs',
                            'trx_number' => null,
                        ];
                    }
                }
            }
        }

        // Catat pengeluaran stok & buat transaksi MaterialTransaction OUT-BEKAL (hanya jika instalasi belum diselesaikan via OUT-INSTALASI)
        if (!empty($deductItems) && !$hasCompletedInstallation) {
            $techUserNames = !empty($techIds) ? \App\Models\User::whereIn('id', $techIds)->pluck('name')->implode(', ') : auth()->user()->name;
            $transactionOut = \App\Models\MaterialTransaction::create([
                'transaction_number' => 'OUT-BEKAL-' . date('YmdHis') . '-' . $customer->id,
                'type' => 'out',
                'status' => 'approved',
                'date' => now(),
                'technician_name' => $techUserNames,
                'purpose' => 'Bekal Material Jadwal Pasang Pelanggan ' . $customer->name . ' (' . ($customer->customer_code ?? 'ID:' . $customer->id) . ')',
                'source_type' => 'jadwal_instalasi',
                'source_id' => $customer->id,
                'source_reference' => $customer->customer_code ?? ('CUST-' . $customer->id),
                'user_id' => auth()->id(),
                'customer_id' => ($customer && \App\Models\Customer::where('id', $customer->id)->exists()) ? $customer->id : null,
                'area_id' => $targetAreaId,
                'notes' => "Rincian Bekal Material Instalasi:\n" . implode("\n", array_map(function($di) {
                    return "- " . $di['material']->name . ": " . $di['qty'] . " " . $di['unit'];
                }, $deductItems)),
            ]);

            $totalCost = 0;
            foreach ($deductItems as $di) {
                $mat = $di['material'];
                $qty = (float) $di['qty'];
                $unit = $di['unit'];

                $stockRes = \App\Services\MaterialService::deductOperationalStock(
                    $mat,
                    $qty,
                    $targetAreaId,
                    $unit
                );

                $ppu = $mat->selling_price ?: ($mat->price_per_unit ?? 0);
                if (strtolower($mat->category ?? '') === 'kabel' && strtolower($unit) === 'meter') {
                    $mpr = $mat->meter_per_roll > 0 ? $mat->meter_per_roll : 1000;
                    $ppu = $ppu / $mpr;
                }
                $itemTotal = $ppu * $qty;
                $totalCost += $itemTotal;

                \App\Models\MaterialTransactionItem::create([
                    'material_transaction_id' => $transactionOut->id,
                    'material_id' => $mat->id,
                    'quantity' => $qty,
                    'unit' => $unit,
                    'price_per_unit' => $ppu,
                    'total_price' => $itemTotal,
                    'stock_before' => $stockRes['stock_before'],
                    'stock_after' => $stockRes['stock_after'],
                    'condition' => 'Bekal Instalasi',
                ]);
            }

            $transactionOut->update(['total_cost' => $totalCost]);
        }

        return [
            'matLines' => $matLines,
            'trxNumbers' => $trxNumbers,
        ];
    }

    /**
     * 4. Update Jadwal Pasang Inline
     */
    public function updateInstallationSchedule(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerInlineAction(
            ['customers_installed_assign', 'customers_installed_edit', 'customers_all_edit'],
            'Anda tidak memiliki hak akses untuk memperbarui jadwal instalasi pelanggan.'
        );

        $techIds = $request->input('technician_ids', []);
        if (empty($techIds) && $request->filled('technician_id')) {
            $techIds = [$request->input('technician_id')];
        }

        $validated = $request->validate([
            'technician_ids' => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
            'technician_id' => 'nullable|exists:users,id',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'nullable|string',
            'status' => 'required|in:scheduled,on_the_way,working,done,cancelled',
            'notes' => 'nullable|string',
            'ont_id' => 'nullable',
            'material_items' => 'nullable|array',
            'material_items.*.id' => 'nullable',
            'material_items.*.material_id' => 'nullable',
            'material_items.*.name' => 'nullable|string',
            'material_items.*.qty' => 'nullable|numeric',
            'material_items.*.unit' => 'nullable|string',
            'material_items.*.trx_number' => 'nullable|string',
            'send_wa' => 'nullable|boolean',
        ]);

        if (empty($techIds) && !empty($validated['technician_id'])) {
            $techIds = [$validated['technician_id']];
        }

        if (!empty($validated['scheduled_time']) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $validated['scheduled_time'])) {
            $validated['scheduled_time'] = substr($validated['scheduled_time'], 0, 5);
        }

        $customerAreaId = $customer->area_id ?: \App\Models\Area::where('name', $customer->area)->value('id');
        if (!$customer->area_id && $customerAreaId) {
            $customer->update(['area_id' => $customerAreaId]);
        }

        $finalNotes = '';
        DB::transaction(function () use ($customer, $customerAreaId, $techIds, $validated, &$finalNotes) {
            $customNotes = [];

            // 1. Pulihkan alokasi bekal material instalasi sebelumnya jika ada
            $this->restorePreviousInstallationBekal($customer, $customerAreaId);

            // 2. Link / Update ONT jika dipilih (atau lepas jika dibatalkan)
            $selectedOnt = null;
            if ($validated['status'] === 'cancelled') {
                Ont::where('customer_id', $customer->id)
                    ->whereNull('rx_power')
                    ->update(['customer_id' => null]);
            } elseif (!empty($validated['ont_id'])) {
                $selectedOnt = Ont::find($validated['ont_id']);
                if ($selectedOnt) {
                    if ($customer->status === 'installing') {
                        Ont::where('customer_id', $customer->id)
                            ->where('id', '!=', $selectedOnt->id)
                            ->whereNull('rx_power')
                            ->update(['customer_id' => null]);
                    }
                    if ((int) $selectedOnt->customer_id !== (int) $customer->id) {
                        $selectedOnt->update([
                            'customer_id' => $customer->id,
                        ]);
                    }
                    $name = $selectedOnt->brand . ($selectedOnt->model ? ' ' . $selectedOnt->model : '') . ' (SN: ' . $selectedOnt->serial_number . ')';
                    $customNotes[] = "ONT: " . $name;
                }
            }

            // 3. Format Material Items & Alokasikan Bekal jika bukan status cancelled
            if ($validated['status'] !== 'cancelled') {
                $alloc = $this->allocateInstallationBekal(
                    $customer,
                    $validated['material_items'] ?? [],
                    $selectedOnt ? [$selectedOnt] : null,
                    $techIds,
                    $customerAreaId
                );

                if (!empty($alloc['trxNumbers'])) {
                    $customNotes[] = "Material diambil dari Surat Jalan / Order: " . implode(', ', array_unique($alloc['trxNumbers']));
                }
                if (!empty($alloc['matLines'])) {
                    $customNotes = array_merge($customNotes, $alloc['matLines']);
                }
            }

            $cleanNoteLines = [];
            if (!empty($validated['notes'])) {
                foreach (preg_split('/\r\n|\r|\n/', (string) $validated['notes']) as $rawLine) {
                    $trimmed = trim($rawLine);
                    if (
                        $trimmed === '' ||
                        $trimmed === 'Jadwal pasang' ||
                        str_starts_with($trimmed, 'ONT:') ||
                        str_starts_with($trimmed, 'Material:') ||
                        str_starts_with($trimmed, 'Material Terpasang:') ||
                        str_starts_with($trimmed, 'Alokasi Awal:') ||
                        str_starts_with($trimmed, 'Material Dikembalikan:') ||
                        str_starts_with($trimmed, 'Retur Gudang:') ||
                        str_starts_with($trimmed, 'WiFi:') ||
                        str_starts_with($trimmed, 'Material diambil dari Surat Jalan')
                    ) {
                        continue;
                    }
                    $trimmed = trim((string) preg_replace('/^Catatan(\s+(Tambahan|Khusus))?:\s*/i', '', $trimmed));
                    if ($trimmed !== '') {
                        $cleanNoteLines[] = $trimmed;
                    }
                }
            }

            if (!empty($cleanNoteLines)) {
                $customNotes[] = "Catatan Khusus: " . implode("\n", $cleanNoteLines);
            }

            $finalNotes = !empty($customNotes) ? implode("\n", $customNotes) : 'Jadwal pasang';

            // Hapus jadwal instalasi sebelumnya agar penugasan akurat sesuai petugas terpilih tanpa duplikat
            $customer->technicianSchedules()
                ->where('type', 'installation')
                ->delete();

            foreach ($techIds as $tId) {
                \App\Models\TechnicianSchedule::create([
                    'customer_id' => $customer->id,
                    'technician_id' => $tId,
                    'type' => 'installation',
                    'status' => $validated['status'],
                    'scheduled_date' => $validated['scheduled_date'],
                    'scheduled_time' => $validated['scheduled_time'] ?: null,
                    'notes' => $finalNotes,
                    'area_id' => $customerAreaId,
                ]);
            }
        });

        // Kirim notifikasi WA ke teknisi jika diminta
        if ($request->boolean('send_wa', false)) {
            try {
                $waService = app(\App\Services\WhatsAppGatewayService::class);
                $technicians = User::whereIn('id', $techIds)->get();
                foreach ($technicians as $tech) {
                    if (!empty($tech->phone)) {
                        $msg = $this->formatInstallationWaMessage(
                            $customer,
                            $tech,
                            $validated['scheduled_date'],
                            $validated['scheduled_time'] ?? '10:00',
                            $finalNotes
                        );
                        $waService->sendMessage($tech->phone, $msg);
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning('[updateInstallationSchedule] WA Error: ' . $e->getMessage());
            }
        }

        try {
            \App\Models\AuditLog::createLog('Edit Jadwal Pasang', $customer, $customer->status, $customer->status, 'Memperbarui jadwal instalasi, perangkat ONT & alokasi material');
        } catch (\Throwable $e) {
            \Log::warning('[updateInstallationSchedule] AuditLog Error: ' . $e->getMessage());
        }

        return back()->with('success', 'Jadwal pasang & alokasi material berhasil disimpan.');
    }

    /**
     * 5. Update Laporan Instalasi & ONT Inline
     */
    public function updateInstallationReport(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerInlineAction(
            ['customers_installed_report', 'customers_installed_edit', 'customers_all_edit'],
            'Anda tidak memiliki hak akses untuk memperbarui laporan instalasi pelanggan.'
        );

        $custComp = $customer->company_id
            ? \App\Models\Company::findSafe((int) $customer->company_id)
            : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
        $ftthRequired = !$custComp || $custComp->hasFeature('ftth_required');

        $validated = $request->validate([
            'odp_id' => ($ftthRequired ? 'required' : 'nullable') . '|exists:odps,id',
            'port_number' => ($ftthRequired ? 'required' : 'nullable') . '|integer',
            'serial_number' => ($ftthRequired ? 'required' : 'nullable') . '|string',
            'mac_address' => 'nullable|string',
            'model' => 'nullable|string',
            'rx_power' => 'nullable|string',
            'start_time' => 'nullable|string',
            'end_time' => 'nullable|string',
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
            'photo_odp' => 'nullable|image|max:10240',
            'photo_installation' => 'nullable|image|max:10240',
            'photo_ont' => 'nullable|image|max:10240',
            'photo_customer' => 'nullable|image|max:10240',
            'photo_redaman' => 'nullable|image|max:10240',
        ]);

        $photoUpdates = [];
        foreach (['photo_odp', 'photo_installation', 'photo_ont', 'photo_customer', 'photo_redaman'] as $field) {
            if ($request->hasFile($field)) {
                $photoUpdates[$field] = $request->file($field)->store('installations', 'public');
            }
        }

        $existingOnt = $customer->ont;

        $cleanMac = !empty($validated['mac_address']) 
            ? \App\Services\DataMigrationService::sanitizeMacAddress($validated['mac_address']) 
            : null;

        $cleanRx = !empty($validated['rx_power'])
            ? \App\Services\DataMigrationService::parseRxPower($validated['rx_power'])
            : null;

        $wifiSsid = $request->has('wifi_ssid') ? (!empty($validated['wifi_ssid']) ? trim($validated['wifi_ssid']) : null) : null;
        $wifiPass = $request->has('wifi_password') ? (!empty($validated['wifi_password']) ? (string)$validated['wifi_password'] : null) : null;

        $ontPayload = array_merge([
            'odp_id' => $validated['odp_id'],
            'port_number' => $validated['port_number'],
            'serial_number' => $validated['serial_number'],
            'mac_address' => $cleanMac ?: $existingOnt?->mac_address,
            'model' => !empty($validated['model']) ? $validated['model'] : ($existingOnt?->model ?? 'Standard ONT'),
            'rx_power' => $cleanRx !== null ? $cleanRx : $existingOnt?->rx_power,
            'initial_rx_power' => $existingOnt?->initial_rx_power ?? $cleanRx,
            'start_time' => $validated['start_time'] ?? $existingOnt?->start_time,
            'end_time' => $validated['end_time'] ?? $existingOnt?->end_time,
        ], $photoUpdates);

        if ($request->has('wifi_ssid')) {
            $ontPayload['wifi_ssid'] = $wifiSsid;
        }
        if ($request->has('wifi_password')) {
            $ontPayload['wifi_password'] = $wifiPass;
        }

        if (!empty($ontPayload['odp_id']) && !empty($ontPayload['port_number'])) {
            $ont = app(\App\Services\SurveyNetworkService::class)->syncInstallation($customer, $ontPayload);
        } else {
            $fallbackData = array_filter(array_merge($ontPayload, [
                'customer_id' => $customer->id,
                'serial_number' => !empty($ontPayload['serial_number'])
                    ? $ontPayload['serial_number']
                    : ($existingOnt?->serial_number ?: ('MODEM-' . ($customer->customer_code ?: $customer->id))),
                'status' => 'active',
            ]), fn ($v) => $v !== null && $v !== '');
            unset($fallbackData['odp_id'], $fallbackData['port_number']);
            if ($existingOnt) {
                $existingOnt->fill($fallbackData)->save();
                $ont = $existingOnt->fresh();
            } else {
                $ont = Ont::create($fallbackData);
            }
        }

        // Update data Customer jika field WiFi diinput
        $custWifiUpdates = [];
        if ($request->has('wifi_ssid')) $custWifiUpdates['wifi_ssid'] = $wifiSsid;
        if ($request->has('wifi_password')) $custWifiUpdates['wifi_password'] = $wifiPass;
        if (!empty($custWifiUpdates)) {
            $customer->update($custWifiUpdates);
        }

        // Sinkronkan SN ONT pada customer_installed_materials
        if (!empty($ont->serial_number)) {
            \App\Models\CustomerInstalledMaterial::where('customer_id', $customer->id)
                ->where('status', 'installed')
                ->where(function ($q) {
                    $q->where('item_name', 'like', '%ONT%')
                      ->orWhere('item_name', 'like', '%Modem%');
                })
                ->update(['serial_number' => $ont->serial_number]);
        }

        // Sinkronkan catatan jadwal penugasan instalasi teknisi (SN ONT & WiFi)
        $installSchedules = \App\Models\TechnicianSchedule::where('customer_id', $customer->id)
            ->where('type', 'installation')
            ->get();
        $effectiveSsid = $wifiSsid ?? $ont->wifi_ssid ?? $customer->wifi_ssid;
        $effectivePass = $wifiPass ?? $ont->wifi_password ?? $customer->wifi_password;
        foreach ($installSchedules as $sch) {
            $lines = explode("\n", $sch->notes ?? '');
            if (!empty($ont->serial_number)) {
                $lines = array_map(function ($line) use ($ont) {
                    if (str_starts_with(trim($line), 'ONT:')) {
                        return preg_replace('/\(SN:\s*[^)]+\)/i', '(SN: ' . $ont->serial_number . ')', $line);
                    }
                    return $line;
                }, $lines);
            }
            if (!empty($effectiveSsid)) {
                $lines = array_filter($lines, fn($l) => !str_starts_with(trim($l), 'WiFi:'));
                $passText = !empty($effectivePass) ? ", Sandi '{$effectivePass}'" : '';
                $lines[] = "WiFi: SSID '{$effectiveSsid}'{$passText} (Laporan Instalasi)";
            }
            $sch->update(['notes' => implode("\n", $lines)]);
        }

        \App\Models\AuditLog::createLog('Edit Laporan Instalasi', $customer, $customer->status, $customer->status, 'Memperbarui laporan instalasi, ODP & ONT');

        return back()->with('success', 'Laporan instalasi berhasil disimpan dan data jaringan ODP/port tersinkronisasi.');
    }

    /**
     * 6. Update Aktivasi & Konfigurasi Layanan Inline
     */
    public function updateActivation(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerInlineAction(
            ['customers_activation_activate', 'customers_active_edit', 'customers_all_edit'],
            'Anda tidak memiliki hak akses untuk memperbarui konfigurasi aktivasi pelanggan.'
        );

        $validated = $request->validate([
            'activation_date' => 'required|date',
            'service_status' => 'required|in:berbayar,gratis,free_home',
            'portal_affiliate_enabled' => 'nullable|boolean',
            'create_portal_account' => 'nullable|boolean',
            'portal_email' => 'nullable|email|max:255',
            'portal_password' => 'nullable|string|min:6|max:100',
            'portal_send_wa' => 'nullable|boolean',
            'billing_type' => 'required|in:prabayar,pascabayar',
            'billing_cycle' => 'nullable|in:default,anniversary,calendar,custom_date',
            'billing_day' => 'nullable|integer|min:1|max:28',
            'prorata_formula' => 'nullable|in:default,exact_days,fixed_30,mid_month',
            'isolate_mode' => 'nullable|in:default,due_days,fixed_date',
            'isolate_days' => 'nullable|integer|min:0|max:31',
            'isolate_day' => 'nullable|integer|min:1|max:31',
            'isolate_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'package_id' => 'nullable|exists:internet_packages,id',
            'wifi_ssid' => 'nullable|string|max:100',
            'wifi_password' => 'nullable|string|max:100',
            'pppoe_user' => 'nullable|string',
            'pppoe_password' => 'nullable|string',
            'vlan_mode' => 'nullable|string',
            'vlan_id' => 'nullable|string',
            'access_mode' => 'nullable|string',
            'ip_login' => 'nullable|string',
            'login_user' => 'nullable|string',
            'login_password' => 'nullable|string',
            'free_hotspot' => 'nullable|boolean',
            'hotspot_user' => 'nullable|string',
            'hotspot_password' => 'nullable|string',
            'hotspot_vlan_id' => 'nullable|string',
            'sync_fees' => 'nullable|boolean',
            'apply_fee_booking' => 'nullable|boolean',
            'fee_booking_amount' => 'nullable|numeric|min:0|max:100000000',
            'fee_booking_payout' => 'nullable|in:default,payroll,immediate',
            'apply_fee_survey' => 'nullable|boolean',
            'fee_survey_amount' => 'nullable|numeric|min:0|max:100000000',
            'fee_survey_payout' => 'nullable|in:default,payroll,immediate',
            'apply_fee_pasang' => 'nullable|boolean',
            'fee_pasang_amount' => 'nullable|numeric|min:0|max:100000000',
            'fee_pasang_payout' => 'nullable|in:default,payroll,immediate',
        ]);

        $isPureReseller = !empty($customer->is_reseller) && empty($validated['package_id']);
        $scheduleFields = $this->resolveCustomerScheduleFields($validated, $customer, $isPureReseller, $validated['billing_type']);

        // Validasi awal akun Portal Pelanggan (sebelum mutasi DB agar gagal bersih tanpa mutasi parsial)
        $portalPlan = $this->preparePortalAccountPlan($request, $customer, $validated);
        if (!empty($portalPlan['error'])) {
            return redirect()->back()->withErrors($portalPlan['error'])->withInput();
        }

        $custUpdates = [
            'activation_date' => $validated['activation_date'],
            'service_status' => $validated['service_status'],
            'billing_type' => $validated['billing_type'],
            'billing_cycle' => $scheduleFields['billing_cycle'],
            'billing_day' => $scheduleFields['billing_day'],
            'prorata_formula' => $scheduleFields['prorata_formula'],
            'isolate_mode' => $scheduleFields['isolate_mode'],
            'isolate_days' => $scheduleFields['isolate_days'],
            'isolate_day' => $scheduleFields['isolate_day'],
            'isolate_time' => $scheduleFields['isolate_time'],
        ];
        if (Customer::hasPortalAffiliateColumn()) {
            if ($isPureReseller) {
                $custUpdates['portal_affiliate_enabled'] = false;
            } elseif ($request->has('portal_affiliate_enabled')) {
                $custUpdates['portal_affiliate_enabled'] = $request->boolean('portal_affiliate_enabled');
            }
        }
        if ($isPureReseller) {
            $custUpdates['service_status'] = 'gratis';
            $custUpdates['base_amount'] = 0;
            $custUpdates['installation_fee'] = 0;
            $custUpdates['tax_ppn'] = 0;
            $custUpdates['tax_bhp'] = 0;
            $custUpdates['tax_uso'] = 0;
            \App\Models\Invoice::where('customer_id', $customer->id)
                ->where('is_reseller_balance', false)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->delete();
        } elseif (in_array($validated['service_status'], ['gratis', 'free_home'])) {
            $custUpdates['base_amount'] = 0;
            if ($validated['service_status'] === 'free_home') {
                $custUpdates['package_id'] = null;
            }
            // Pelanggan gratis tidak memiliki tagihan berjalan
            \App\Models\Invoice::where('customer_id', $customer->id)
                ->where('is_reseller_balance', false)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->delete();
        } elseif (!empty($validated['package_id'])) {
            $custUpdates['package_id'] = $validated['package_id'];
            $pkg = \App\Models\InternetPackage::find($validated['package_id']);
            if ($pkg) {
                $custUpdates['base_amount'] = $pkg->price;
            }
        }
        $customer->update($custUpdates);
        \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());

        if (!$isPureReseller && !in_array($custUpdates['service_status'], ['gratis', 'free_home'], true)) {
            app(\App\Services\BillingIsolationSchedule::class)->refreshOutstandingForCustomer($customer->fresh());
        }

        $ont = $customer->ont ?: \App\Models\Ont::where('customer_id', $customer->id)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'rusak');
            })
            ->latest('id')
            ->first();

        // Auto-recover ONT pengganti dari tiket PGK/PGS jika ONT sempat terlepas (customer_id = null)
        if (!$ont) {
            $preparedIds = array_values(array_unique(array_filter(array_merge(
                \App\Models\PgkTicket::where('customer_id', $customer->id)
                    ->whereNotNull('prepared_ont_id')
                    ->orderByDesc('id')
                    ->pluck('prepared_ont_id')
                    ->all(),
                \App\Models\PgsTicket::where('customer_id', $customer->id)
                    ->whereNotNull('prepared_ont_id')
                    ->orderByDesc('id')
                    ->pluck('prepared_ont_id')
                    ->all()
            ))));

            if (!empty($preparedIds)) {
                $orphanCandidate = \App\Models\Ont::whereIn('id', $preparedIds)
                    ->whereNull('customer_id')
                    ->whereRaw("LOWER(COALESCE(status, '')) NOT IN ('rusak', 'damaged')")
                    ->latest('id')
                    ->first();
                if ($orphanCandidate) {
                    $orphanCandidate->update([
                        'customer_id' => $customer->id,
                        'status' => 'active',
                    ]);
                    $ont = $orphanCandidate->fresh();
                }
            }
        }

        // Jika pelanggan aktif (bukan reseller murni) belum punya record ONT tapi ada konfigurasi PPPoE/Hotspot, buat record ONT otomatis agar Data ONT 100% sama dengan Aktivasi
        $hasSubmittedCreds = trim((string) ($validated['pppoe_user'] ?? '')) !== ''
            || trim((string) ($validated['hotspot_user'] ?? '')) !== '';
        if (!$ont && !$isPureReseller && $hasSubmittedCreds) {
            $ont = \App\Models\Ont::create([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'area_id' => $customer->area_id,
                'serial_number' => 'AUTO-' . ($customer->customer_code ?: ('CUST' . $customer->id)),
                'brand' => 'Modem ONT',
                'status' => 'active',
                'access_mode' => $validated['access_mode'] ?? 'PPPOE',
            ]);
        }

        if ($ont) {
            $oldPppoeUser = $ont->pppoe_user;
            $oldHotspotUser = $ont->hotspot_user;
            $accessMode = $validated['access_mode'] ?? 'PPPOE';
            $isHotspot = in_array(strtoupper($accessMode), ['HOTSPOT', 'HOTSPOT/MEMBER', 'MEMBER']);

            $pppoeUser = $validated['pppoe_user'] ?? null;
            $pppoePassword = $validated['pppoe_password'] ?? null;
            $hotspotUser = $validated['hotspot_user'] ?? null;
            $hotspotPassword = $validated['hotspot_password'] ?? null;

            $isFreeHotspot = $request->boolean('free_hotspot', false);
            if ($isHotspot) {
                $memberUser = $pppoeUser ?: $hotspotUser;
                $memberPassword = $pppoePassword ?: $hotspotPassword;
                $hotspotUser = $memberUser;
                $hotspotPassword = $memberPassword;
                $pppoeUser = $memberUser;
                $pppoePassword = $memberPassword;
            } elseif (strtoupper($accessMode) === 'PPPOE') {
                if (empty($pppoeUser) && !empty($hotspotUser)) {
                    $pppoeUser = $hotspotUser;
                    $pppoePassword = $hotspotPassword;
                    $hotspotUser = null;
                    $hotspotPassword = null;
                }
                if ($isFreeHotspot || trim((string) ($hotspotUser ?? '')) !== '') {
                    $hsTrim = trim((string) ($hotspotUser ?? ''));
                    $ppTrim = trim((string) ($pppoeUser ?? ''));
                    if ($hsTrim !== '') {
                        $hsConflict = \App\Http\Controllers\OntController::findHotspotUserConflict($hsTrim, $ont->id, $customer->id, $ppTrim);
                        if ($hsConflict) {
                            return back()->withErrors(['hotspot_user' => $hsConflict])->withInput();
                        }
                        $hotspotUser = $hsTrim;
                    } elseif ($isFreeHotspot) {
                        $hotspotUser = app(\App\Services\RadiusService::class)->generateUniqueFreeHotspotUsername($customer, $pppoeUser);
                    }
                    if ($isFreeHotspot && trim((string) ($hotspotPassword ?? '')) === '') {
                        $hotspotPassword = app(\App\Services\RadiusService::class)->generateRandomHotspotPassword($hotspotUser);
                    }
                }
            }

            if (!empty($pppoeUser)) {
                $dup = \App\Http\Controllers\OntController::findPppoeDuplicate($pppoeUser, $ont->id, $customer->id);
                if ($dup) {
                    $detail = $dup->customer ? " (digunakan pelanggan {$dup->customer->name} / {$dup->customer->customer_code})" : " (digunakan ONT SN: {$dup->serial_number})";
                    return back()->withErrors([
                        'pppoe_user' => "Akun Member / PPPoE '{$pppoeUser}' sudah digunakan{$detail}. Sistem otomatis menolak duplikasi akun!"
                    ])->withInput();
                }
            }

            $hotspotVlan = $validated['hotspot_vlan_id'] ?? null;
            if (empty($hotspotVlan) && ($isFreeHotspot || $isHotspot)) {
                $hotspotVlan = $ont->resolveHotspotVlanId();
            }

            $vlanId = $validated['vlan_id'] ?? $ont->vlan_id;
            if (empty($vlanId)) {
                $vlanId = $ont->resolvePppoeVlanId();
            }

            $ont->update([
                'wifi_ssid' => $validated['wifi_ssid'] ?? $ont->wifi_ssid,
                'wifi_password' => $validated['wifi_password'] ?? $ont->wifi_password,
                'pppoe_user' => $pppoeUser,
                'pppoe_password' => $pppoePassword,
                'vlan_mode' => $validated['vlan_mode'],
                'vlan_id' => $vlanId,
                'access_mode' => $accessMode,
                'ip_login' => $validated['ip_login'],
                'login_user' => $validated['login_user'],
                'login_password' => $validated['login_password'],
                'free_hotspot' => $isFreeHotspot,
                'hotspot_user' => $hotspotUser,
                'hotspot_password' => $hotspotPassword,
                'hotspot_vlan_id' => $hotspotVlan,
            ]);

            if (isset($validated['wifi_ssid']) || isset($validated['wifi_password'])) {
                $customer->update(array_filter([
                    'wifi_ssid' => $validated['wifi_ssid'] ?? $customer->wifi_ssid,
                    'wifi_password' => $validated['wifi_password'] ?? $customer->wifi_password,
                ], fn($val) => !is_null($val)));
            }

            $customer->setRelation('ont', $ont->fresh());
            try {
                app(\App\Services\RadiusService::class)->syncCustomer(
                    $customer,
                    array_values(array_unique(array_filter([$oldPppoeUser, $oldHotspotUser])))
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[RADIUS] Activation sync error: ' . $e->getMessage());
            }
        }


        if ($request->boolean('sync_fees')) {
            $custCompany = \App\Models\Company::findSafe($customer->company_id);
            $customer->refresh();
            $this->applyActivationFees($customer, $request, $validated, $custCompany, $isPureReseller, true);
        }

        // Pembuatan / pembaruan akun Login Portal Pelanggan (/my) jika diaktifkan pada Edit Konfigurasi Aktivasi
        $portalWaNote = '';
        if (!empty($portalPlan['active'])) {
            $portalResult = $this->executePortalAccountPlan($customer->fresh(), $portalPlan);
            if (!empty($portalResult['processed'])) {
                $portalWaNote = $this->dispatchPortalAccountWaNotification(
                    $customer->fresh(),
                    (string) $portalResult['email'],
                    $portalResult['password'] ?? null,
                    !empty($portalPlan['send_wa'])
                );
            }
        }

        \App\Models\AuditLog::createLog('Edit Konfigurasi Aktivasi', $customer, $customer->status, $customer->status, 'Memperbarui data aktivasi & konfigurasi layanan' . $portalWaNote);

        return back()->with('success', 'Data aktivasi & konfigurasi layanan berhasil disimpan.' . $portalWaNote);
    }

    /**
     * Validasi awal rencana pembuatan/pembaruan akun Portal Pelanggan (/my).
     * Melindungi akun Admin/Staf internal & mencegah bentrok email antar pelanggan.
     */
    private function preparePortalAccountPlan(Request $request, Customer $customer, array $validated): array
    {
        if (!$request->boolean('create_portal_account')) {
            return ['active' => false];
        }

        $portalEmail = mb_strtolower(trim((string) ($validated['portal_email'] ?? '')));
        $portalPassword = (string) ($validated['portal_password'] ?? '');
        $portalSendWa = $request->boolean('portal_send_wa', false);

        $protectedStaffRoles = [
            'admin', 'superadmin', 'super admin', 'super-admin',
            'noc', 'teknisi', 'teknisi-2', 'maintenance', 'maintenance-1', 'teknisi tim serbu',
            'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'collector', 'penagih',
        ];
        $isUserProtectedStaff = static function (User $u) use ($protectedStaffRoles): bool {
            $existingRole = strtolower(trim((string) ($u->role ?? '')));
            return in_array($existingRole, $protectedStaffRoles, true)
                || (method_exists($u, 'hasAnyRole') && $u->hasAnyRole($protectedStaffRoles));
        };

        $customer->loadMissing(['user']);
        $hasExistingLinkedUser = !empty($customer->user_id) && !empty($customer->user);

        if ($portalEmail === '' && $hasExistingLinkedUser) {
            $portalEmail = mb_strtolower(trim((string) $customer->user->email));
        }
        if ($portalEmail === '') {
            return [
                'active' => false,
                'error' => ['portal_email' => 'Username / Email login Portal Pelanggan wajib diisi jika pengaturan akun diaktifkan.'],
            ];
        }
        if (!$hasExistingLinkedUser && strlen($portalPassword) < 6) {
            return [
                'active' => false,
                'error' => ['portal_password' => 'Password login Portal Pelanggan minimal 6 karakter.'],
            ];
        }

        $existingPortalUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$portalEmail])->first();
        if ($existingPortalUser) {
            if ($isUserProtectedStaff($existingPortalUser) && (int) $customer->user_id !== (int) $existingPortalUser->id) {
                return [
                    'active' => false,
                    'error' => ['portal_email' => 'Email ini sudah terdaftar sebagai akun Admin / Staf internal. Gunakan email khusus pelanggan.'],
                ];
            }

            $otherOwner = Customer::withoutGlobalScopes()
                ->where('user_id', $existingPortalUser->id)
                ->where('id', '!=', $customer->id)
                ->first();
            if ($otherOwner) {
                return [
                    'active' => false,
                    'error' => ['portal_email' => "Email ini sudah dipakai akun pelanggan lain ({$otherOwner->name} - {$otherOwner->customer_code})."],
                ];
            }

            if ($hasExistingLinkedUser && (int) $existingPortalUser->id !== (int) $customer->user_id) {
                return [
                    'active' => false,
                    'error' => ['portal_email' => 'Email ini sudah terdaftar di akun lain. Gunakan email berbeda untuk pelanggan ini.'],
                ];
            }
        }

        $linkedPortalUser = null;
        if ($hasExistingLinkedUser) {
            if ($isUserProtectedStaff($customer->user)) {
                return [
                    'active' => false,
                    'error' => ['portal_email' => 'Akun yang tertaut adalah akun Admin / Staf internal dan tidak dapat diubah dari form aktivasi pelanggan.'],
                ];
            }
            $linkedPortalUser = $customer->user;
        }

        return [
            'active' => true,
            'email' => $portalEmail,
            'password' => $portalPassword,
            'send_wa' => $portalSendWa,
            'existing_user' => $existingPortalUser,
            'linked_user' => $linkedPortalUser,
        ];
    }

    /**
     * Eksekusi pembuatan / pembaruan akun Portal Pelanggan (/my) secara aman & tersinkron.
     */
    private function executePortalAccountPlan(Customer $customer, array $plan): array
    {
        if (empty($plan['active']) || empty($plan['email'])) {
            return ['processed' => false];
        }

        $portalEmail = (string) $plan['email'];
        $portalPassword = (string) ($plan['password'] ?? '');
        $companyIdForUser = (int) ($customer->company_id ?: 1);
        $sanitizedPhone = User::sanitizePhone($customer->phone);
        $targetRoleName = $customer->is_reseller ? 'reseller' : 'customer';
        $targetExistingUser = $plan['linked_user'] ?? $plan['existing_user'] ?? null;

        if ($targetExistingUser instanceof User) {
            $uUpdate = [
                'email' => $portalEmail,
                'is_active' => true,
            ];
            if (empty($targetExistingUser->role)) {
                $uUpdate['role'] = $targetRoleName;
            }
            if (empty($targetExistingUser->company_id) && !empty($customer->company_id)) {
                $uUpdate['company_id'] = $companyIdForUser;
            }
            if (empty($targetExistingUser->phone) && $sanitizedPhone !== null) {
                $uUpdate['phone'] = $sanitizedPhone;
            }
            if ($portalPassword !== '') {
                $uUpdate['password'] = bcrypt($portalPassword);
            }
            $targetExistingUser->update($uUpdate);

            if (\Illuminate\Support\Facades\Schema::hasTable('roles') && method_exists($targetExistingUser, 'hasRole')) {
                $portalRole = \App\Models\Role::firstOrCreate([
                    'name' => $targetRoleName,
                    'company_id' => $companyIdForUser,
                    'guard_name' => 'web',
                ]);
                if (!$targetExistingUser->hasRole($targetRoleName)) {
                    $targetExistingUser->assignRole($portalRole);
                }
            }

            $custPortalUpdate = [
                'user_id' => $targetExistingUser->id,
                'email' => $portalEmail,
            ];
            if ($portalPassword !== '' && \Illuminate\Support\Facades\Schema::hasColumn('customers', 'portal_initial_password')) {
                $custPortalUpdate['portal_initial_password'] = \Illuminate\Support\Facades\Crypt::encryptString($portalPassword);
            }
            $customer->forceFill($custPortalUpdate)->save();
        } else {
            $createdPortalUser = User::create([
                'company_id' => $companyIdForUser,
                'name' => mb_substr(trim((string) $customer->name) ?: ('Pelanggan #' . $customer->id), 0, 255),
                'email' => $portalEmail,
                'phone' => $sanitizedPhone,
                'password' => bcrypt($portalPassword),
                'role' => $targetRoleName,
                'is_active' => true,
            ]);

            if (\Illuminate\Support\Facades\Schema::hasTable('roles') && method_exists($createdPortalUser, 'assignRole')) {
                $portalRole = \App\Models\Role::firstOrCreate([
                    'name' => $targetRoleName,
                    'company_id' => $companyIdForUser,
                    'guard_name' => 'web',
                ]);
                $createdPortalUser->assignRole($portalRole);
            }

            $custPortalUpdate = [
                'user_id' => $createdPortalUser->id,
                'email' => $portalEmail,
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('customers', 'portal_initial_password')) {
                $custPortalUpdate['portal_initial_password'] = \Illuminate\Support\Facades\Crypt::encryptString($portalPassword);
            }
            $customer->forceFill($custPortalUpdate)->save();
        }

        if ($customer->is_reseller && !empty($customer->user_id)) {
            $customer->reseller()->whereNull('user_id')->update(['user_id' => $customer->user_id]);
        }

        try {
            \App\Services\AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[UpdateActivation] syncCustomerPortalAffiliate warning: ' . $e->getMessage());
        }

        return [
            'processed' => true,
            'email' => $portalEmail,
            'password' => $portalPassword !== '' ? $portalPassword : null,
        ];
    }

    /**
     * Kirim notifikasi WhatsApp detail akun Portal Pelanggan (fail-safe non-blocking).
     */
    private function dispatchPortalAccountWaNotification(Customer $customer, string $portalEmail, ?string $portalPassword, bool $sendWa): string
    {
        if (!$sendWa) {
            return " Akun Portal ({$portalEmail}) berhasil disiapkan.";
        }

        $cleanPhone = self::normalizeWaPhone($customer->phone);
        if (empty($cleanPhone)) {
            return " Akun Portal ({$portalEmail}) aktif.";
        }

        try {
            $customer->loadMissing(['package', 'ont', 'onts']);
            $hsUser = ($customer->ont && $customer->ont->free_hotspot && !empty($customer->ont->hotspot_user))
                ? $customer->ont->hotspot_user
                : null;
            $hsPass = $hsUser ? ($customer->ont->hotspot_password ?? null) : null;
            $waPasswordText = $portalPassword;
            if (empty($waPasswordText) && !empty($customer->portal_initial_password)) {
                try {
                    $waPasswordText = \Illuminate\Support\Facades\Crypt::decryptString($customer->portal_initial_password);
                } catch (\Throwable $e) {
                    $waPasswordText = null;
                }
            }
            $waPasswordText = $waPasswordText ?: 'Gunakan password akun Anda saat ini';
            $waText = $this->formatClientAreaAccountWaMessage($customer, $portalEmail, $waPasswordText, $hsUser, $hsPass);
            $waRes = app(\App\Services\WhatsAppGatewayService::class)->sendMessage($cleanPhone, $waText);
            return !empty($waRes['success'])
                ? " Akun Portal ({$portalEmail}) aktif & terkirim via WA."
                : " Akun Portal ({$portalEmail}) aktif (WA Gateway sedang offline).";
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[UpdateActivation] Portal WA send error: ' . $e->getMessage());
            return " Akun Portal ({$portalEmail}) aktif.";
        }
    }

    /**
     * Lampirkan ringkasan fee booking, survey, dan instalasi yang sudah tercatat pada tiap pelanggan.
     */
    private function attachActivationRecordedFees(\Illuminate\Support\Collection $customers): void
    {
        if ($customers->isEmpty() || !\Illuminate\Support\Facades\Schema::hasTable('incentives')) {
            return;
        }

        $custIds = $customers->pluck('id')->filter()->values();
        if ($custIds->isEmpty()) {
            return;
        }

        $cols = ['id', 'user_id', 'amount', 'reference_id', 'status', 'payroll_id'];
        foreach (['payout_mode', 'disbursed_at', 'expense_id'] as $optCol) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('incentives', $optCol)) {
                $cols[] = $optCol;
            }
        }

        $incentives = \App\Models\Incentive::query()
            ->where(function ($q) use ($custIds) {
                foreach ($custIds as $cid) {
                    $q->orWhere('reference_id', 'booking_cust_' . $cid)
                        ->orWhere('reference_id', 'like', 'survey_cust_' . $cid . '_user_%')
                        ->orWhere('reference_id', 'like', 'install_cust_' . $cid . '_user_%');
                }
            })
            ->get($cols);

        foreach ($customers as $cust) {
            $cid = (int) $cust->id;
            $bookingInc = $incentives->firstWhere('reference_id', 'booking_cust_' . $cid);
            $affRec = $cust->affiliate_info['recorded_commission'] ?? null;

            $bookingHasRecord = (bool) $bookingInc || (bool) $affRec;
            $bookingAmount = $bookingInc ? (float) $bookingInc->amount : ($affRec ? (float) ($affRec['amount'] ?? 0) : null);
            $bookingStatus = $bookingInc ? $bookingInc->status : ($affRec['status'] ?? null);

            $surveyPrefix = 'survey_cust_' . $cid . '_user_';
            $surveyIncs = $incentives->filter(fn ($inc) => str_starts_with((string) $inc->reference_id, $surveyPrefix))->values();
            $surveyLocked = $surveyIncs->contains(fn ($inc) => !in_array($inc->status, ['pending', 'ready_to_disburse'], true));
            $firstSurvey = $surveyIncs->first();

            $installPrefix = 'install_cust_' . $cid . '_user_';
            $installIncs = $incentives->filter(fn ($inc) => str_starts_with((string) $inc->reference_id, $installPrefix))->values();
            $installLocked = $installIncs->contains(fn ($inc) => !in_array($inc->status, ['pending', 'ready_to_disburse'], true));
            $installDistinctAmounts = $installIncs->pluck('amount')->map(fn ($v) => (float) $v)->unique()->values();
            $firstInstall = $installIncs->first();

            $byUser = [];
            foreach ($installIncs as $inc) {
                $byUser[(string) $inc->user_id] = [
                    'amount' => (float) $inc->amount,
                    'status' => $inc->status,
                    'payout_mode' => $inc->payout_mode ?? 'payroll',
                ];
            }

            $cust->setAttribute('recorded_fees', [
                'booking' => [
                    'has_record' => $bookingHasRecord,
                    'amount' => $bookingAmount,
                    'status' => $bookingStatus,
                    'payout_mode' => $bookingInc ? ($bookingInc->payout_mode ?? (!empty($bookingInc->expense_id) ? 'immediate' : 'payroll')) : ($affRec ? 'immediate' : 'payroll'),
                    'disbursed_at' => $bookingInc?->disbursed_at ? \Carbon\Carbon::parse($bookingInc->disbursed_at)->toDateString() : null,
                    'is_paid_payroll' => $bookingInc ? ($bookingInc->status === 'paid' && empty($bookingInc->expense_id) && ($bookingInc->payout_mode ?? 'payroll') !== 'immediate') : false,
                    'is_disbursed_cash' => $bookingInc ? ($bookingInc->status === 'paid' && (!empty($bookingInc->expense_id) || ($bookingInc->payout_mode ?? 'payroll') === 'immediate')) : false,
                    'is_ready_to_disburse' => $bookingInc ? ($bookingInc->status === 'ready_to_disburse') : false,
                    'is_locked' => $bookingInc ? (!in_array($bookingInc->status, ['pending', 'ready_to_disburse'], true)) : false,
                ],
                'survey' => [
                    'has_record' => $surveyIncs->isNotEmpty(),
                    'amount' => $firstSurvey ? (float) $firstSurvey->amount : null,
                    'total_amount' => (float) $surveyIncs->sum('amount'),
                    'count' => $surveyIncs->count(),
                    'status' => $surveyLocked ? 'paid' : $firstSurvey?->status,
                    'payout_mode' => $firstSurvey ? ($firstSurvey->payout_mode ?? (!empty($firstSurvey->expense_id) ? 'immediate' : 'payroll')) : 'payroll',
                    'disbursed_at' => $firstSurvey?->disbursed_at ? \Carbon\Carbon::parse($firstSurvey->disbursed_at)->toDateString() : null,
                    'is_paid_payroll' => $surveyLocked && $surveyIncs->contains(fn ($inc) => empty($inc->expense_id) && ($inc->payout_mode ?? 'payroll') !== 'immediate'),
                    'is_disbursed_cash' => $surveyLocked && $surveyIncs->contains(fn ($inc) => !empty($inc->expense_id) || ($inc->payout_mode ?? 'payroll') === 'immediate'),
                    'is_ready_to_disburse' => !$surveyLocked && $surveyIncs->contains(fn ($inc) => $inc->status === 'ready_to_disburse'),
                    'is_locked' => $surveyLocked,
                ],
                'pasang' => [
                    'has_record' => $installIncs->isNotEmpty(),
                    'amount' => $installDistinctAmounts->count() === 1 ? (float) $installDistinctAmounts->first() : null,
                    'total_amount' => (float) $installIncs->sum('amount'),
                    'count' => $installIncs->count(),
                    'status' => $installLocked ? 'paid' : $firstInstall?->status,
                    'payout_mode' => $firstInstall ? ($firstInstall->payout_mode ?? (!empty($firstInstall->expense_id) ? 'immediate' : 'payroll')) : 'payroll',
                    'disbursed_at' => $firstInstall?->disbursed_at ? \Carbon\Carbon::parse($firstInstall->disbursed_at)->toDateString() : null,
                    'is_paid_payroll' => $installLocked && $installIncs->contains(fn ($inc) => empty($inc->expense_id) && ($inc->payout_mode ?? 'payroll') !== 'immediate'),
                    'is_disbursed_cash' => $installLocked && $installIncs->contains(fn ($inc) => !empty($inc->expense_id) || ($inc->payout_mode ?? 'payroll') === 'immediate'),
                    'is_ready_to_disburse' => !$installLocked && $installIncs->contains(fn ($inc) => $inc->status === 'ready_to_disburse'),
                    'is_locked' => $installLocked,
                    'by_user' => $byUser,
                ],
            ]);
        }
    }

    /**
     * Terapkan atau sinkronkan Fee Booking, Fee Survey, dan Fee Instalasi saat aktivasi maupun edit aktivasi.
     */
    private function applyActivationFees(
        Customer $customer,
        Request $request,
        array $validated,
        ?\App\Models\Company $custCompany,
        bool $isResellerVoucher,
        bool $syncExisting = false
    ): void {
        $codeLabel = ($customer->customer_code && !preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/i', $customer->customer_code))
            ? " ({$customer->customer_code})"
            : '';

        $isOperationalFeeEligible = !$isResellerVoucher && \App\Services\AffiliateService::isOperationalFeeEligible($customer);
        $canRecordPayrollIncentive = (!$custCompany || $custCompany->is_holding || $custCompany->hasModule('payroll'))
            && \Illuminate\Support\Facades\Schema::hasTable('incentives');
        $feeBookingEnabled = !$custCompany || $custCompany->hasFeature('fee_booking_enabled');
        $feeSurveyEnabled = $canRecordPayrollIncentive && (!$custCompany || $custCompany->hasFeature('fee_survey_enabled'));
        $feeInstallationEnabled = $canRecordPayrollIncentive && (!$custCompany || $custCompany->hasFeature('fee_installation_enabled'));
        $targetIncentiveDate = $validated['activation_date'] ?? $customer->activation_date ?? now();

        $applyFeeBooking = $request->has('apply_fee_booking') ? $request->boolean('apply_fee_booking') : true;
        $overrideFeeBooking = ($request->has('fee_booking_amount') && ($validated['fee_booking_amount'] ?? null) !== null && $validated['fee_booking_amount'] !== '')
            ? (float) $validated['fee_booking_amount']
            : null;

        $applyFeeSurvey = $request->has('apply_fee_survey') ? $request->boolean('apply_fee_survey') : true;
        $overrideFeeSurvey = ($request->has('fee_survey_amount') && ($validated['fee_survey_amount'] ?? null) !== null && $validated['fee_survey_amount'] !== '')
            ? (float) $validated['fee_survey_amount']
            : null;

        $applyFeePasang = $request->has('apply_fee_pasang') ? $request->boolean('apply_fee_pasang') : true;
        $overrideFeePasang = ($request->has('fee_pasang_amount') && ($validated['fee_pasang_amount'] ?? null) !== null && $validated['fee_pasang_amount'] !== '')
            ? (float) $validated['fee_pasang_amount']
            : null;

        $masterFeeCfg = \App\Models\MasterFee::getActivationFeeConfig($customer->company_id ?: ($custCompany?->id ?: null));
        $resolvePayoutMode = function (string $inputKey, string $cfgKey) use ($validated, $masterFeeCfg): string {
            $raw = strtolower(trim((string) ($validated[$inputKey] ?? 'default')));
            if (in_array($raw, ['payroll', 'immediate'], true)) {
                return $raw;
            }
            $masterPayout = $masterFeeCfg[$cfgKey]['payout_mode'] ?? 'payroll';
            return in_array($masterPayout, ['payroll', 'immediate'], true) ? $masterPayout : 'payroll';
        };

        $bookingPayoutMode = $resolvePayoutMode('fee_booking_payout', 'booking');
        $surveyPayoutMode = $resolvePayoutMode('fee_survey_payout', 'survey');
        $pasangPayoutMode = $resolvePayoutMode('fee_pasang_payout', 'pasang');
        $hasIncPayoutModeCol = \Illuminate\Support\Facades\Schema::hasColumn('incentives', 'payout_mode');
        $actorUserId = auth()->id();

        if (!$customer->sales_id && !empty($customer->referral_code)) {
            $refOwnerId = \App\Models\AffiliateProfile::where('referral_code', trim((string) $customer->referral_code))->value('user_id');
            if ($refOwnerId) {
                $customer->sales_id = $refOwnerId;
                $customer->saveQuietly();
            }
        }

        // 1. Fee Booking (Sales / Referral)
        $bookingRef = 'booking_cust_' . $customer->id;
        $salesUser = $customer->sales_id ? \App\Models\User::find($customer->sales_id) : null;
        $isBookingEligibleNow = $applyFeeBooking
            && $feeBookingEnabled
            && $salesUser
            && $isOperationalFeeEligible
            && !in_array($customer->service_status, ['gratis', 'free_home'], true);

        if ($isBookingEligibleNow) {
            $isEmployee = \App\Services\AffiliateService::isInternalEmployee($salesUser);
            $masterBooking = \App\Models\MasterFee::getFeeNominal('Fee Booking', 35000);
            $resolvedBookingAmount = $overrideFeeBooking !== null
                ? $overrideFeeBooking
                : ($isEmployee
                    ? (($salesUser->booking_fee && (float) $salesUser->booking_fee > 0) ? (float) $salesUser->booking_fee : $masterBooking)
                    : (float) (\App\Services\AffiliateService::getSettings($customer->company_id ?: ($salesUser->company_id ?: null))['affiliate_commission_booking'] ?? 35000));

            if ($isEmployee && $canRecordPayrollIncentive) {
                $existingBookingInc = \App\Models\Incentive::where('reference_id', $bookingRef)->first();
                $targetBookingStatus = $bookingPayoutMode === 'immediate' ? 'ready_to_disburse' : 'pending';
                if ($existingBookingInc) {
                    if ($syncExisting && in_array($existingBookingInc->status, ['pending', 'ready_to_disburse'], true)) {
                        if ($resolvedBookingAmount > 0) {
                            $incUpdate = [
                                'user_id' => $salesUser->id,
                                'amount' => $resolvedBookingAmount,
                                'incentive_date' => $targetIncentiveDate,
                                'status' => $targetBookingStatus,
                            ];
                            if ($hasIncPayoutModeCol) {
                                $incUpdate['payout_mode'] = $bookingPayoutMode;
                            }
                            $existingBookingInc->update($incUpdate);
                        } else {
                            $existingBookingInc->delete();
                        }
                    }
                } elseif ($resolvedBookingAmount > 0) {
                    $alreadyLegacy = \App\Models\Incentive::where('user_id', $salesUser->id)
                        ->where('type', 'auto')
                        ->where('description', 'like', 'Fee Booking Pelanggan:%')
                        ->where(function ($q) use ($customer) {
                            $q->where('description', 'like', '%' . $customer->name . '%')
                                ->orWhere('description', 'like', '%' . ($customer->customer_code ?? '---') . '%');
                        })
                        ->exists();

                    if (!$alreadyLegacy) {
                        $incData = [
                            'user_id' => $salesUser->id,
                            'amount' => $resolvedBookingAmount,
                            'type' => 'auto',
                            'description' => "Fee Booking Pelanggan: {$customer->name}{$codeLabel}",
                            'reference_id' => $bookingRef,
                            'incentive_date' => $targetIncentiveDate,
                            'status' => $targetBookingStatus,
                        ];
                        if ($hasIncPayoutModeCol) {
                            $incData['payout_mode'] = $bookingPayoutMode;
                        }
                        \App\Models\Incentive::create($incData);
                    }
                }
            }

            if (!in_array($customer->service_status, ['gratis', 'free_home'], true)) {
                $existingAffComm = \App\Models\AffiliateCommission::where('customer_id', $customer->id)
                    ->where('type', 'booking')
                    ->where('tier_level', 0)
                    ->first();

                if ($existingAffComm && $syncExisting) {
                    $isPayrollOnly = ($existingAffComm->status === 'payroll');
                    $canMutateAff = !$isPayrollOnly || (\App\Models\Incentive::where('reference_id', $bookingRef)->whereNotIn('status', ['pending', 'ready_to_disburse'])->doesntExist());
                    if ($canMutateAff) {
                        $profile = \App\Models\AffiliateProfile::where('user_id', $existingAffComm->affiliate_id)->first();
                        $oldAmount = (float) $existingAffComm->amount;
                        if ($resolvedBookingAmount <= 0) {
                            if ($profile) {
                                $updates = ['total_earned' => max(0, (float) $profile->total_earned - $oldAmount)];
                                if (!$isPayrollOnly) {
                                    $updates['balance'] = max(0, (float) $profile->balance - $oldAmount);
                                }
                                $profile->update($updates);
                            }
                            $existingAffComm->delete();
                        } else {
                            $commUpdates = [];
                            if ($isPayrollOnly) {
                                $commUpdates['description'] = "Fee Booking Pelanggan: {$customer->name}{$codeLabel} " . ($bookingPayoutMode === 'immediate' ? '[Siap Cair - Validasi Finance]' : '[Masuk Insentif Payroll]');
                            }
                            if (abs($resolvedBookingAmount - $oldAmount) > 0.001) {
                                $diff = $resolvedBookingAmount - $oldAmount;
                                $commUpdates['amount'] = $resolvedBookingAmount;
                                if ($profile) {
                                    $updates = ['total_earned' => max(0, (float) $profile->total_earned + $diff)];
                                    if (!$isPayrollOnly) {
                                        $updates['balance'] = max(0, (float) $profile->balance + $diff);
                                    }
                                    $profile->update($updates);
                                }
                            }
                            if (!empty($commUpdates)) {
                                $existingAffComm->update($commUpdates);
                            }
                        }
                    }
                } elseif (!$existingAffComm && $resolvedBookingAmount > 0) {
                    try {
                        \App\Services\AffiliateService::recordBookingCommission(
                            $customer,
                            $resolvedBookingAmount,
                            $isEmployee ? $bookingPayoutMode : 'immediate'
                        );
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[Affiliate] Activation booking fee error: ' . $e->getMessage());
                    }
                }
            } elseif ($syncExisting) {
                $this->removePendingBookingFees($customer, $bookingRef);
            }
        } elseif ($syncExisting) {
            $this->removePendingBookingFees($customer, $bookingRef);
        }

        // 2. Fee Survey (Surveyor / Teknisi Survey)
        $surveyPrefix = 'survey_cust_' . $customer->id . '_user_';
        if ($applyFeeSurvey && $isOperationalFeeEligible && $feeSurveyEnabled) {
            $surveyorIds = collect();
            foreach ($customer->surveys()->get() as $survey) {
                if ($survey->surveyor_id) {
                    $surveyorIds->push($survey->surveyor_id);
                }
            }
            foreach ($customer->technicianSchedules()->where('type', 'survey')->get() as $sched) {
                if ($sched->technician_id) {
                    $surveyorIds->push($sched->technician_id);
                }
            }
            $surveyorIds = $surveyorIds->unique()->filter()->values();
            $masterFeeSurvey = $overrideFeeSurvey !== null
                ? $overrideFeeSurvey
                : \App\Models\MasterFee::getFeeNominal('Fee Survey', 15000);

            if ($syncExisting && $masterFeeSurvey <= 0) {
                \App\Models\Incentive::where('reference_id', 'like', $surveyPrefix . '%')
                    ->whereIn('status', ['pending', 'ready_to_disburse'])
                    ->delete();
            } else {
                $targetSurveyStatus = $surveyPayoutMode === 'immediate' ? 'ready_to_disburse' : 'pending';
                foreach ($surveyorIds as $srvId) {
                    $surveyorUser = \App\Models\User::find($srvId);
                    if (!$surveyorUser || $masterFeeSurvey <= 0) {
                        continue;
                    }

                    $surveyRef = $surveyPrefix . $surveyorUser->id;
                    $existingSurveyInc = \App\Models\Incentive::where('reference_id', $surveyRef)->first();
                    if ($existingSurveyInc) {
                        if ($syncExisting && in_array($existingSurveyInc->status, ['pending', 'ready_to_disburse'], true)) {
                            $srvUpdate = [
                                'amount' => $masterFeeSurvey,
                                'incentive_date' => $targetIncentiveDate,
                                'status' => $targetSurveyStatus,
                            ];
                            if ($hasIncPayoutModeCol) {
                                $srvUpdate['payout_mode'] = $surveyPayoutMode;
                            }
                            $existingSurveyInc->update($srvUpdate);
                        }
                        continue;
                    }

                    $alreadySurvey = \App\Models\Incentive::where('user_id', $surveyorUser->id)
                        ->where('type', 'auto')
                        ->where('description', 'like', 'Fee Survey Pelanggan:%')
                        ->where(function ($q) use ($customer) {
                            $q->where('description', 'like', '%' . $customer->name . '%')
                                ->orWhere('description', 'like', '%' . ($customer->customer_code ?? '---') . '%');
                        })
                        ->exists();

                    if (!$alreadySurvey) {
                        $srvData = [
                            'user_id' => $surveyorUser->id,
                            'amount' => $masterFeeSurvey,
                            'type' => 'auto',
                            'description' => "Fee Survey Pelanggan: {$customer->name}{$codeLabel}",
                            'reference_id' => $surveyRef,
                            'incentive_date' => $targetIncentiveDate,
                            'status' => $targetSurveyStatus,
                        ];
                        if ($hasIncPayoutModeCol) {
                            $srvData['payout_mode'] = $surveyPayoutMode;
                        }
                        \App\Models\Incentive::create($srvData);
                    }
                }
            }
        } elseif ($syncExisting && $canRecordPayrollIncentive) {
            \App\Models\Incentive::where('reference_id', 'like', $surveyPrefix . '%')
                ->whereIn('status', ['pending', 'ready_to_disburse'])
                ->delete();
        }

        // 3. Fee Pasang / Instalasi (Setiap Teknisi yang bertugas mendapatkan insentif penuh masing-masing)
        $installPrefix = 'install_cust_' . $customer->id . '_user_';
        if ($applyFeePasang && $isOperationalFeeEligible && $feeInstallationEnabled) {
            $installSchedules = $customer->technicianSchedules()
                ->where('type', 'installation')
                ->whereIn('status', ['scheduled', 'on_the_way', 'working', 'done'])
                ->get();

            if ($installSchedules->isEmpty()) {
                $installSchedules = $customer->technicianSchedules()
                    ->where('type', 'installation')
                    ->get();
            }

            $technicianIds = $installSchedules->pluck('technician_id')->unique()->filter()->values();
            $masterFeePasang = \App\Models\MasterFee::getFeeNominal('Fee Pasang', 35000);
            $targetPasangStatus = $pasangPayoutMode === 'immediate' ? 'ready_to_disburse' : 'pending';

            foreach ($technicianIds as $techId) {
                $techUser = \App\Models\User::find($techId);
                if (!$techUser) {
                    continue;
                }

                $feeAmount = $overrideFeePasang !== null
                    ? $overrideFeePasang
                    : (($techUser->installation_fee && (float) $techUser->installation_fee > 0)
                        ? (float) $techUser->installation_fee
                        : $masterFeePasang);

                $installRef = $installPrefix . $techUser->id;
                $existingInstallInc = \App\Models\Incentive::where('reference_id', $installRef)->first();

                if ($existingInstallInc) {
                    if ($syncExisting && in_array($existingInstallInc->status, ['pending', 'ready_to_disburse'], true)) {
                        if ($feeAmount > 0) {
                            $instUpdate = [
                                'amount' => $feeAmount,
                                'incentive_date' => $targetIncentiveDate,
                                'status' => $targetPasangStatus,
                            ];
                            if ($hasIncPayoutModeCol) {
                                $instUpdate['payout_mode'] = $pasangPayoutMode;
                            }
                            $existingInstallInc->update($instUpdate);
                        } else {
                            $existingInstallInc->delete();
                        }
                    }
                    continue;
                }

                if ($feeAmount > 0) {
                    $alreadyExists = \App\Models\Incentive::where('user_id', $techUser->id)
                        ->where('type', 'auto')
                        ->where('description', 'like', 'Fee Pasang Pelanggan:%')
                        ->where(function ($q) use ($customer) {
                            $q->where('description', 'like', '%' . $customer->name . '%')
                                ->orWhere('description', 'like', '%' . ($customer->customer_code ?? '---') . '%');
                        })
                        ->exists();

                    if (!$alreadyExists) {
                        $instData = [
                            'user_id' => $techUser->id,
                            'amount' => $feeAmount,
                            'type' => 'auto',
                            'description' => "Fee Pasang Pelanggan: {$customer->name}{$codeLabel}",
                            'reference_id' => $installRef,
                            'incentive_date' => $targetIncentiveDate,
                            'status' => $targetPasangStatus,
                        ];
                        if ($hasIncPayoutModeCol) {
                            $instData['payout_mode'] = $pasangPayoutMode;
                        }
                        \App\Models\Incentive::create($instData);
                    }
                }
            }
        } elseif ($syncExisting && $canRecordPayrollIncentive) {
            \App\Models\Incentive::where('reference_id', 'like', $installPrefix . '%')
                ->whereIn('status', ['pending', 'ready_to_disburse'])
                ->delete();
        }
    }

    private function removePendingBookingFees(Customer $customer, string $bookingRef): void
    {
        $hasLockedPayroll = \Illuminate\Support\Facades\Schema::hasTable('incentives')
            && \App\Models\Incentive::where('reference_id', $bookingRef)
                ->whereNotIn('status', ['pending', 'ready_to_disburse'])
                ->exists();

        if (!$hasLockedPayroll) {
            if (\Illuminate\Support\Facades\Schema::hasTable('incentives')) {
                \App\Models\Incentive::where('reference_id', $bookingRef)
                    ->whereIn('status', ['pending', 'ready_to_disburse'])
                    ->delete();
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('affiliate_commissions')) {
                $existingAffComm = \App\Models\AffiliateCommission::where('customer_id', $customer->id)
                    ->where('type', 'booking')
                    ->where('tier_level', 0)
                    ->first();

                if ($existingAffComm) {
                    $profile = \App\Models\AffiliateProfile::where('user_id', $existingAffComm->affiliate_id)->first();
                    $oldAmount = (float) $existingAffComm->amount;
                    $isPayrollOnly = ($existingAffComm->status === 'payroll');
                    if ($profile) {
                        $updates = ['total_earned' => max(0, (float) $profile->total_earned - $oldAmount)];
                        if (!$isPayrollOnly) {
                            $updates['balance'] = max(0, (float) $profile->balance - $oldAmount);
                        }
                        $profile->update($updates);
                    }
                    $existingAffComm->delete();
                }
            }
        }
    }

    /**
     * Jadwalkan survey
     */
    public function assignSurvey(Request $request, Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_survey_assign')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menjadwalkan survey.');
        }

        $validated = $request->validate([
            'technician_ids' => 'required|array',
            'technician_ids.*' => 'exists:users,id',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($customer, $validated) {
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $customer->status;

            // Hapus jadwal pending tanpa menghapus riwayat laporan yang selesai.
            $customer->technicianSchedules()
                ->where('type', 'survey')
                ->where('status', 'scheduled')
                ->delete();

            foreach ($validated['technician_ids'] as $techId) {
                TechnicianSchedule::create([
                    'customer_id' => $customer->id,
                    'technician_id' => $techId,
                    'type' => 'survey',
                    'status' => 'scheduled',
                    'scheduled_date' => $validated['scheduled_date'],
                    'scheduled_time' => $validated['scheduled_time'],
                    'notes' => $validated['notes'] ?? null,
                    'area_id' => $customer->area_id,
                ]);
            }

            // Scheduling is not a rollback of an existing installation/activation.
            if ($customer->status === 'booking') {
                $customer->update(['status' => 'survey']);
            }

            \App\Models\AuditLog::createLog('Jadwal Survey', $customer, $previousStatus, $customer->status, 'Menjadwalkan survey');
        });

        return redirect()->route('customers.survey')
            ->with('success', 'Jadwal survey berhasil ditugaskan kepada teknisi.');
    }

    /**
     * Reschedule survey (ganti tanggal, waktu, dan/atau petugas)
     */
    public function rescheduleSurvey(Request $request, Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_survey_assign')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah jadwal survey.');
        }

        $validated = $request->validate([
            'technician_ids' => 'required|array',
            'technician_ids.*' => 'exists:users,id',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string',
        ]);

        // Find existing notes from old schedule if any
        $oldSchedule = $customer->technicianSchedules()
            ->where('type', 'survey')
            ->where('status', 'scheduled')
            ->first();
        $notes = $validated['notes'] ?? ($oldSchedule ? $oldSchedule->notes : null);

        // Hapus jadwal survey sebelumnya
        $customer->technicianSchedules()
            ->where('type', 'survey')
            ->where('status', 'scheduled')
            ->delete();

        foreach ($validated['technician_ids'] as $techId) {
            TechnicianSchedule::create([
                'customer_id' => $customer->id,
                'technician_id' => $techId,
                'type' => 'survey',
                'status' => 'scheduled',
                'scheduled_date' => $validated['scheduled_date'],
                'scheduled_time' => $validated['scheduled_time'],
                'notes' => $notes,
            ]);
        }

        \App\Models\AuditLog::createLog('Reschedule Survey', $customer, 'survey', 'survey', 'Menjadwalkan ulang survey');

        return redirect()->route('customers.survey')
            ->with('success', 'Jadwal survey berhasil di-reschedule.');
    }

    /**
     * Jadwalkan pemasangan
     */
    public function assignInstall(Request $request, Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_installed_assign')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menjadwalkan instalasi.');
        }

        \Log::info('assignInstall called', ['customer_id' => $customer->id, 'data' => $request->all()]);

        // Normalize scheduled_time - remove seconds if browser sends H:i:s
        $time = $request->input('scheduled_time');
        if ($time && preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
            $request->merge(['scheduled_time' => substr($time, 0, 5)]);
        }

        // Normalize ont_models - cast integer IDs to strings for validation
        if ($request->has('ont_models')) {
            $request->merge([
                'ont_models' => array_map(function ($v) {
                    return $v !== null && $v !== '' ? (string) $v : $v;
                }, $request->input('ont_models', []))
            ]);
        }

        $validated = $request->validate([
            'technician_ids' => 'required|array|min:1',
            'technician_ids.*' => 'exists:users,id',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required|date_format:H:i',
            'ont_models' => 'nullable|array',
            'ont_models.*' => 'nullable|string',
            'material_transaction_ids' => 'nullable|array',
            'material_transaction_ids.*' => 'nullable|string',
            'material_items' => 'nullable|array',
            'material_items.*.name' => 'nullable|string',
            'material_items.*.qty' => 'nullable|numeric',
            'material_items.*.unit' => 'nullable|string',
            'material_items.*.trx_number' => 'nullable|string',
            'notes' => 'nullable|string',
            'send_wa' => 'nullable|boolean',
        ]);

        \Log::info('assignInstall validated OK', ['customer_id' => $customer->id]);

        $customNotes = [];
        $ontsToUpdate = collect();
        $transactionsToUpdate = collect();

        $customerAreaId = $customer->area_id ?: \App\Models\Area::where('name', $customer->area)->value('id');
        if (!$customer->area_id && $customerAreaId) {
            $customer->update(['area_id' => $customerAreaId]);
        }

        // 1. VALIDASI ONT
        $ontIds = !empty($validated['ont_models']) ? array_values(array_filter($validated['ont_models'])) : [];
        if (count($ontIds) > 0) {
            $ontsToUpdate = Ont::whereIn('id', $ontIds)->get();

            // VALIDASI AREA ONT
            if ($customerAreaId) {
                foreach ($ontsToUpdate as $ont) {
                    if ($ont->area_id && (int) $ont->area_id !== (int) $customerAreaId) {
                        return redirect()->back()->withErrors(['ont_models' => 'ONT ' . $ont->serial_number . ' tidak sesuai dengan Area/Wilayah pelanggan.'])->with('error', 'Data ONT/Material tidak sesuai dengan Area/Wilayah pelanggan.');
                    }
                }
            }
        }

        // 2. VALIDASI MATERIAL TRANSACTION
        $trxs = !empty($validated['material_transaction_ids']) ? array_values(array_filter($validated['material_transaction_ids'])) : [];
        if (count($trxs) > 0) {
            $transactionsToUpdate = \App\Models\MaterialTransaction::whereIn('transaction_number', $trxs)->get();
            if ($customerAreaId) {
                foreach ($transactionsToUpdate as $trx) {
                    if ($trx->area_id && (int) $trx->area_id !== (int) $customerAreaId) {
                        return redirect()->back()->withErrors(['material_transaction_ids' => 'Material/Surat Jalan ' . $trx->transaction_number . ' tidak sesuai dengan Area/Wilayah pelanggan.'])->with('error', 'Data ONT/Material tidak sesuai dengan Area/Wilayah pelanggan.');
                    }
                }
            }
        }

        // 3. EXECUTE UPDATES
        $finalNotes = '';
        DB::transaction(function () use ($ontsToUpdate, $ontIds, $validated, $customer, $customerAreaId, &$customNotes, &$finalNotes) {
            // 1. Pulihkan alokasi bekal instalasi sebelumnya jika ada
            $this->restorePreviousInstallationBekal($customer, $customerAreaId);

            // Lepaskan ONT lama yang belum terpasang bila diganti saat penjadwalan ulang
            if ($customer->status === 'installing') {
                $unlinkQuery = Ont::where('customer_id', $customer->id)->whereNull('rx_power');
                if (count($ontIds) > 0) {
                    $unlinkQuery->whereNotIn('id', $ontIds);
                }
                $unlinkQuery->update(['customer_id' => null]);
            }

            // Update ONT
            if ($ontsToUpdate->count() > 0) {
                $ontNames = [];
                foreach ($ontsToUpdate as $ont) {
                    if ((int) $ont->customer_id !== (int) $customer->id) {
                        $ont->update([
                            'customer_id' => $customer->id,
                            'rx_power' => null,
                            'start_time' => null,
                            'end_time' => null,
                            'photo_odp' => null,
                            'photo_installation' => null,
                            'photo_ont' => null,
                            'photo_customer' => null,
                            'photo_redaman' => null,
                        ]);
                    }

                    $name = $ont->brand;
                    if ($ont->model) $name .= ' ' . $ont->model;
                    $name .= ' (SN: ' . $ont->serial_number . ')';
                    $ontNames[] = $name;
                }
                if (count($ontNames) > 0) {
                    $customNotes[] = "ONT: " . implode(', ', $ontNames);
                }
            }

            // Alokasikan bekal material & potong stok gudang area
            $alloc = $this->allocateInstallationBekal(
                $customer,
                $validated['material_items'] ?? [],
                $ontsToUpdate->all(),
                $validated['technician_ids'] ?? [],
                $customerAreaId
            );

            $trxNumbers = [];
            if (!empty($validated['material_transaction_ids'])) {
                foreach ($validated['material_transaction_ids'] as $trxNo) {
                    if (!empty($trxNo) && $trxNo !== 'STOK-UTAMA') {
                        $trxNumbers[] = $trxNo;
                    }
                }
            }
            if (!empty($alloc['trxNumbers'])) {
                $trxNumbers = array_merge($trxNumbers, $alloc['trxNumbers']);
            }
            if (!empty($trxNumbers)) {
                $customNotes[] = "Material diambil dari Surat Jalan / Order: " . implode(', ', array_unique($trxNumbers));
            }
            if (!empty($alloc['matLines'])) {
                $customNotes = array_merge($customNotes, $alloc['matLines']);
            }

            $cleanNoteLines = [];
            if (!empty($validated['notes'])) {
                foreach (preg_split('/\r\n|\r|\n/', (string) $validated['notes']) as $rawLine) {
                    $trimmed = trim($rawLine);
                    if (
                        $trimmed === '' ||
                        $trimmed === 'Jadwal pasang' ||
                        str_starts_with($trimmed, 'ONT:') ||
                        str_starts_with($trimmed, 'Material:') ||
                        str_starts_with($trimmed, 'Material Terpasang:') ||
                        str_starts_with($trimmed, 'Alokasi Awal:') ||
                        str_starts_with($trimmed, 'Material Dikembalikan:') ||
                        str_starts_with($trimmed, 'Retur Gudang:') ||
                        str_starts_with($trimmed, 'WiFi:') ||
                        str_starts_with($trimmed, 'Material diambil dari Surat Jalan')
                    ) {
                        continue;
                    }
                    $trimmed = trim((string) preg_replace('/^Catatan(\s+(Tambahan|Khusus))?:\s*/i', '', $trimmed));
                    if ($trimmed !== '') {
                        $cleanNoteLines[] = $trimmed;
                    }
                }
            }
            if (!empty($cleanNoteLines)) {
                $customNotes[] = "Catatan Tambahan: " . implode("\n", $cleanNoteLines);
            }
            $finalNotes = implode("\n\n", $customNotes);

            // Jika pelanggan masih di antrean booking pada alur teknisi sederhana, otomatis majukan ke status installing
            $custComp = $customer->company_id
                ? \App\Models\Company::findSafe((int) $customer->company_id)
                : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
            if ($customer->status === 'booking' && (!$custComp || !$custComp->hasFeature('psb_survey_required')) && (!$custComp || $custComp->hasFeature('psb_install_enabled'))) {
                $customer->update(['status' => 'installing']);
            }

            // Hapus jadwal instalasi sebelumnya agar penugasan baru akurat & menggantikan teknisi lama
            $customer->technicianSchedules()
                ->where('type', 'installation')
                ->whereIn('status', ['scheduled', 'on_the_way', 'working', 'cancelled'])
                ->delete();

            // Create Technician Schedules
            foreach (array_unique($validated['technician_ids']) as $techId) {
                TechnicianSchedule::create([
                    'customer_id' => $customer->id,
                    'technician_id' => $techId,
                    'scheduled_date' => $validated['scheduled_date'],
                    'scheduled_time' => $validated['scheduled_time'],
                    'type' => 'installation',
                    'status' => 'scheduled',
                    'notes' => $finalNotes,
                    'area_id' => $customerAreaId,
                ]);
            }
        });

        try {
            \App\Models\AuditLog::createLog('Jadwal Instalasi', $customer, 'installing', 'installing', 'Menjadwalkan pemasangan');
        } catch (\Throwable $e) {
            \Log::warning('[assignInstall] AuditLog exception: ' . $e->getMessage());
        }

        // 4. Kirim Notifikasi WhatsApp Otomatis ke Teknisi jika diminta
        $waNotifiedCount = 0;
        if ($request->boolean('send_wa', true)) {
            try {
                $waService = app(\App\Services\WhatsAppGatewayService::class);
                $technicians = User::whereIn('id', $validated['technician_ids'])->get();
                foreach ($technicians as $tech) {
                    if (!empty($tech->phone)) {
                        $msg = $this->formatInstallationWaMessage(
                            $customer,
                            $tech,
                            $validated['scheduled_date'],
                            $validated['scheduled_time'],
                            $finalNotes
                        );
                        $res = $waService->sendMessage($tech->phone, $msg);
                        if (!empty($res['success'])) {
                            $waNotifiedCount++;
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning('[assignInstall] Auto WA notification exception: ' . $e->getMessage());
            }
        }

        $successMsg = 'Jadwal pemasangan berhasil ditugaskan kepada teknisi.';
        if ($waNotifiedCount > 0) {
            $successMsg .= " 💬 Notifikasi WhatsApp berhasil terkirim ke {$waNotifiedCount} teknisi.";
        }

        return redirect()->back()
            ->with('success', $successMsg);
    }

    /**
     * Format template pesan WhatsApp notifikasi penugasan jadwal pemasangan ke teknisi
     */
    public function formatInstallationWaMessage(Customer $customer, User $technician, string $date, string $time, ?string $notes = null): string
    {
        $companyName = Setting::get('company_name', config('app.name', 'APM2 Network'));
        $packageName = $customer->package?->name ?? 'Internet Broadband';
        $customerPhone = $customer->phone ?? '-';
        $address = $customer->address ?? '-';
        $areaName = $customer->areaModel?->name ?? $customer->area ?? '-';

        $mapsLink = '';
        if ($customer->latitude && $customer->longitude) {
            $mapsLink = "https://www.google.com/maps?q={$customer->latitude},{$customer->longitude}";
        }

        $survey = $customer->surveys()->latest()->first();
        $odpName = $survey?->odp?->name ?? '-';
        $portOdp = $survey?->port_number ? "Port " . $survey->port_number : '-';
        $cableDist = $survey?->distance_meters ? $survey->distance_meters . " meter" : '-';

        $dateFormatted = date('d-m-Y', strtotime($date));

        $msg = "🛠️ *PENUGASAN INSTALASI PASANG BARU*\n";
        $msg .= "🏢 *{$companyName}*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "Halo Teknisi *{$technician->name}*,\n";
        $msg .= "Anda telah ditugaskan untuk pekerjaan instalasi internet pelanggan baru:\n\n";

        $msg .= "👤 *Data Pelanggan:*\n";
        $msg .= "• Nama: *{$customer->name}*\n";
        $msg .= "• ID Pelanggan: `{$customer->customer_code}`\n";
        $msg .= "• No. HP / WhatsApp: {$customerPhone}\n";
        $msg .= "• Wilayah / Area: {$areaName}\n";
        $msg .= "• Alamat: {$address}\n";
        if ($mapsLink) {
            $msg .= "• Titik Maps: {$mapsLink}\n";
        }

        $msg .= "\n📦 *Paket & Waktu Pasang:*\n";
        $msg .= "• Paket Internet: *{$packageName}*\n";
        $msg .= "• Tanggal Pasang: *{$dateFormatted}*\n";
        $msg .= "• Jam Pemasangan: *{$time}* WIB\n";

        $msg .= "\n📡 *Data ODP / Jaringan (Hasil Survey):*\n";
        $msg .= "• ODP: *{$odpName}* ({$portOdp})\n";
        $msg .= "• Estimasi Jarak Kabel: {$cableDist}\n";

        if (!empty($notes)) {
            $msg .= "\n🔧 *Alokasi Perangkat & Material:*\n";
            $msg .= "{$notes}\n";
        }

        $msg .= "\n━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "⚡ _Silakan hubungi pelanggan untuk konfirmasi sebelum meluncur ke lokasi. Setelah pekerjaan instalasi selesai, mohon submit laporan & foto instalasi di sistem. Terima kasih & utamakan K3!_";

        return $msg;
    }

    /**
     * Kirim Pemberitahuan WhatsApp ke Teknisi untuk Jadwal Pasang (API)
     */
    public function notifyTechnicianInstallationWa(Request $request, Customer $customer)
    {
        if (!auth()->user()->can('customers_installed_assign') && !auth()->user()->can('customers_installed_whatsapp') && !auth()->user()->can('customers_btn_whatsapp')) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki hak akses untuk mengirim notifikasi WhatsApp teknisi.'], 403);
        }

        $validated = $request->validate([
            'technician_ids' => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
            'custom_message' => 'nullable|string',
            'scheduled_date' => 'nullable|string',
            'scheduled_time' => 'nullable|string',
        ]);

        $techIds = $validated['technician_ids'] ?? [];
        if (empty($techIds)) {
            $techIds = $customer->technicianSchedules()
                ->where('type', 'installation')
                ->pluck('technician_id')
                ->unique()
                ->toArray();
        }

        if (empty($techIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada teknisi yang ditugaskan pada jadwal instalasi pelanggan ini.'
            ], 422);
        }

        $technicians = User::whereIn('id', $techIds)->get();
        $latestSchedule = $customer->technicianSchedules()->where('type', 'installation')->latest()->first();
        $date = $validated['scheduled_date'] ?? ($latestSchedule?->scheduled_date?->format('Y-m-d') ?? date('Y-m-d'));
        $time = $validated['scheduled_time'] ?? ($latestSchedule?->scheduled_time?->format('H:i') ?? '10:00');
        $notes = $latestSchedule?->notes ?? '';

        $waService = app(\App\Services\WhatsAppGatewayService::class);
        $results = [];
        $sentCount = 0;

        foreach ($technicians as $tech) {
            $cleanPhone = preg_replace('/[^0-9]/', '', $tech->phone ?? '');
            if (str_starts_with($cleanPhone, '0')) {
                $cleanPhone = '62' . substr($cleanPhone, 1);
            }

            $message = !empty($validated['custom_message'])
                ? str_replace('{nama_teknisi}', $tech->name, $validated['custom_message'])
                : $this->formatInstallationWaMessage($customer, $tech, $date, $time, $notes);

            $sendRes = ['success' => false, 'message' => 'Nomor HP teknisi belum diatur di sistem'];
            if (!empty($tech->phone)) {
                $sendRes = $waService->sendMessage($tech->phone, $message);
                if (!empty($sendRes['success'])) {
                    $sentCount++;
                }
            }

            $results[] = [
                'technician_id' => $tech->id,
                'name' => $tech->name,
                'phone' => $tech->phone,
                'clean_phone' => $cleanPhone,
                'wa_url' => $cleanPhone ? "https://wa.me/{$cleanPhone}?text=" . urlencode($message) : null,
                'message' => $message,
                'success' => !empty($sendRes['success']),
                'status_message' => $sendRes['message'] ?? ($sendRes['success'] ? 'Terkirim via Gateway' : 'Gagal'),
            ];
        }

        return response()->json([
            'success' => $sentCount > 0,
            'message' => $sentCount > 0
                ? "Pemberitahuan WhatsApp berhasil dikirim ke {$sentCount} teknisi via Gateway."
                : "Gateway sedang tidak terhubung atau nomor tidak valid. Anda dapat membuka WhatsApp Web/App secara manual.",
            'sent_count' => $sentCount,
            'results' => $results,
        ]);
    }

    /**
     * Simpan Hasil Survey
     */
    public function storeSurvey(Request $request, Customer $customer): RedirectResponse
    {
        $user = auth()->user();
        $isAssigned = $customer->technicianSchedules()->where('type', 'survey')->where('technician_id', $user?->id)->exists();
        if (!$user?->hasRole('admin') && !$user?->can('customers_survey_report') && !$isAssigned) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengisi laporan survey.');
        }

        $validated = $request->validate([
            'surveyor_id' => 'required|exists:users,id',
            'odp_id' => 'required_if:feasibility,feasible|exists:odps,id',
            'port_number' => 'required_if:feasibility,feasible|integer',
            'distance_meters' => 'required_if:feasibility,feasible|numeric',
            'port_available' => 'nullable|boolean',
            'feasibility' => 'required|in:feasible,not_feasible',
            'notes' => 'nullable|string',
            'photos' => 'nullable|array',
            'photos.*.label' => 'nullable|string',
            'photos.*.file' => 'nullable|image|max:10240',
        ], [
            'odp_id.required_if' => 'ODP harus dipilih jika status Feasible.',
            'port_number.required_if' => 'Port ODP harus dipilih jika status Feasible.',
            'distance_meters.required_if' => 'Jarak kabel harus diisi jika status Feasible.',
        ]);

        $photoPaths = [];
        if ($request->has('photos') && is_array($request->photos)) {
            foreach ($request->photos as $photoItem) {
                if (isset($photoItem['file']) && $photoItem['file'] instanceof \Illuminate\Http\UploadedFile) {
                    $path = $photoItem['file']->store('surveys', 'public');
                    $photoPaths[] = [
                        'label' => $photoItem['label'],
                        'path' => $path,
                    ];
                }
            }
        }

        $validated['customer_id'] = $customer->id;
        $validated['survey_date'] = now()->toDateString();
        $validated['photos'] = empty($photoPaths) ? null : $photoPaths;

        $survey = app(\App\Services\SurveyNetworkService::class)->save($customer, new Survey(), $validated);

        // Sinkronisasi otomatis foto rumah ke pelanggan jika diisi saat survey
        if (!empty($photoPaths)) {
            foreach ($photoPaths as $pItem) {
                $lbl = is_array($pItem) ? ($pItem['label'] ?? '') : '';
                $pth = is_array($pItem) ? ($pItem['path'] ?? '') : '';
                if (stripos($lbl, 'rumah') !== false && !empty($pth)) {
                    $customer->update(['house_photo' => $pth]);
                    if ($customer->ont) {
                        $customer->ont->update(['photo_customer' => $pth]);
                    }
                    break;
                }
            }
        }

        // Update status jadwal teknisi survey ke 'done' untuk semua teknisi yang ditugaskan
        $customer->technicianSchedules()
            ->where('type', 'survey')
            ->where('status', 'scheduled')
            ->update(['status' => 'done']);

        // Catatan: Seluruh insentif (Fee Survey, Fee Booking, Fee Pasang) hanya dibentuk saat pelanggan selesai AKTIVASI di CustomerController::activate

        if ($validated['feasibility'] === 'feasible') {
            $customer->refresh();
            \App\Models\AuditLog::createLog('Laporan Survey', $customer, $customer->status, $customer->status, 'Mengisi laporan survey (feasible)');
            $message = in_array($customer->status, ['active', 'suspended'], true)
                ? 'Hasil survey dan ODP/port ONT berhasil disinkronkan. Status layanan tetap, tanpa Ready Install atau aktivasi ulang.'
                : ($customer->status === 'survey'
                    ? 'Hasil survey berhasil disimpan. Pelanggan kini siap untuk instalasi (Ready Install).'
                    : 'Hasil survey dan ODP/port ONT berhasil disinkronkan. Status pelanggan tetap.');
            return redirect()->route('customers.survey')
                ->with('success', $message);
        } else {
            $customer->update([
                'status' => 'canceled',
                'cancel_stage' => 'survey',
                'cancel_reason' => 'Hasil Survey: Tidak Layak (' . ($validated['notes'] ?? 'Jaringan/port tidak mencukupi') . ')',
                'cancel_date' => now()->toDateString(),
            ]);
            \App\Models\AuditLog::createLog('Laporan Survey', $customer, 'survey', 'canceled', 'Mengisi laporan survey (not feasible)');
            return redirect()->route('customers.survey')
                ->with('success', 'Hasil survey (not feasible) berhasil disimpan. Pelanggan dipindahkan ke menu Dibatalkan.');
        }
    }

    public function updateSurvey(Request $request, Customer $customer): RedirectResponse
    {
        $user = auth()->user();
        $isAssigned = $customer->technicianSchedules()->where('type', 'survey')->where('technician_id', $user?->id)->exists()
            || ($customer->surveys()->first()?->surveyor_id === $user?->id);
        if (!$user?->hasRole('admin') && !$user?->can('customers_survey_report') && !$isAssigned) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah laporan survey.');
        }

        $survey = $customer->surveys()->first();
        if (!$survey) {
            return back()->withErrors(['message' => 'Laporan survey tidak ditemukan.']);
        }

        $validated = $request->validate([
            'surveyor_id' => 'required|exists:users,id',
            'odp_id' => 'required_if:feasibility,feasible|exists:odps,id',
            'port_number' => 'required_if:feasibility,feasible|integer',
            'distance_meters' => 'required_if:feasibility,feasible|numeric',
            'port_available' => 'nullable|boolean',
            'feasibility' => 'required|in:feasible,not_feasible',
            'notes' => 'nullable|string',
            'photos' => 'nullable|array',
            'photos.*.label' => 'nullable|string',
            'photos.*.file' => 'nullable|image|max:10240',
        ]);

        $photoPaths = $survey->photos ?? [];
        if ($request->has('photos') && is_array($request->photos)) {
            $newPhotos = [];
            foreach ($request->photos as $index => $photoItem) {
                if (isset($photoItem['file']) && $photoItem['file'] instanceof \Illuminate\Http\UploadedFile) {
                    $path = $photoItem['file']->store('surveys', 'public');
                    $newPhotos[] = [
                        'label' => $photoItem['label'] ?? ('Foto ' . ($index + 1)),
                        'path' => $path,
                    ];
                } elseif (isset($photoPaths[$index])) {
                    $newPhotos[] = $photoPaths[$index];
                }
            }
            if (count($newPhotos) > 0) {
                $photoPaths = $newPhotos;
            }
        }

        $validated['photos'] = empty($photoPaths) ? null : $photoPaths;

        $survey = app(\App\Services\SurveyNetworkService::class)->save($customer, $survey, $validated);

        // Sinkronisasi otomatis foto rumah ke pelanggan jika diisi saat update survey
        if (!empty($photoPaths)) {
            foreach ($photoPaths as $pItem) {
                $lbl = is_array($pItem) ? ($pItem['label'] ?? '') : '';
                $pth = is_array($pItem) ? ($pItem['path'] ?? '') : '';
                if (stripos($lbl, 'rumah') !== false && !empty($pth)) {
                    $customer->update(['house_photo' => $pth]);
                    if ($customer->ont) {
                        $customer->ont->update(['photo_customer' => $pth]);
                    }
                    break;
                }
            }
        }

        if ($validated['feasibility'] === 'feasible') {
            // Editing a report must never reactivate or roll back the customer lifecycle.
            $customer->refresh();
            \App\Models\AuditLog::createLog('Laporan Survey', $customer, $customer->status, $customer->status, 'Mengubah laporan survey (feasible) dan menyinkronkan ODP/port ONT');
        } else {
            $customer->update([
                'status' => 'canceled',
                'cancel_stage' => 'survey',
                'cancel_reason' => 'Hasil Survey: Tidak Layak (' . ($validated['notes'] ?? 'Jaringan/port tidak mencukupi') . ')',
                'cancel_date' => $customer->cancel_date ?: now()->toDateString(),
            ]);
            \App\Models\AuditLog::createLog('Laporan Survey', $customer, 'survey', 'canceled', 'Mengubah laporan survey (not feasible)');
        }

        return redirect()->route('customers.survey')->with('success', $validated['feasibility'] === 'feasible'
            ? 'Hasil survey dan ODP/port ONT berhasil disinkronkan. Status pelanggan tetap, tanpa aktivasi ulang.'
            : 'Hasil survey berhasil diubah.');
    }

    /**
     * Arsipkan hasil survey dan buka kembali tahap pengisian laporan.
     */
    public function rollbackSurvey(Customer $customer): RedirectResponse
    {
        if (!auth()->user()->can('customers_survey_rollback') && !auth()->user()->can('customers_survey_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengulang laporan survey.');
        }

        if ($customer->status !== 'survey') {
            return back()->with('error', 'Rollback hanya dapat dilakukan pada pelanggan yang masih berada di tahap Survey.');
        }

        $surveys = $customer->surveys()->get();
        if ($surveys->isEmpty()) {
            return back()->with('error', 'Tidak ada laporan survey yang dapat di-roll back.');
        }

        $oldStatus = $customer->status;
        DB::transaction(function () use ($customer, $surveys, $oldStatus) {
            foreach ($surveys as $survey) {
                // Port hanya dilepas bila masih berupa reservasi survey.
                if ($survey->odp_id && $survey->port_number) {
                    \App\Models\OdpPort::where('odp_id', $survey->odp_id)
                        ->where('port_number', $survey->port_number)
                        ->where('status', 'reserved')
                        ->update([
                            'status' => 'available',
                            'description' => null,
                        ]);
                }

                $survey->update([
                    'rolled_back_at' => now(),
                    'rolled_back_by' => auth()->id(),
                ]);
            }

            // Pertahankan teknisi dan jadwal yang sama, tetapi buka kembali tahap pelaporannya.
            $customer->technicianSchedules()
                ->where('type', 'survey')
                ->where('status', 'done')
                ->update(['status' => 'scheduled']);

            $customer->update(['status' => 'survey']);

            \App\Models\AuditLog::createLog(
                'Rollback Survey',
                $customer,
                $oldStatus,
                'survey',
                'Mengarsipkan hasil laporan survey agar teknisi dapat mengisi laporan ulang.'
            );
        });

        return redirect()->route('customers.survey')
            ->with('success', 'Laporan survey lama diarsipkan. Jadwal dan petugas tetap dipertahankan untuk mengisi laporan baru.');
    }

    /**
     * Tandai pelanggan siap diinstalasi (dari Ready Install)
     */
    public function markInstalling(Customer $customer): RedirectResponse
    {
        $user = auth()->user();
        if (!$user || (!$user->hasRole('admin') && !$user->can('customers_survey_mark_ready') && !$user->can('customers_installed_assign') && !$user->can('customers_booking_edit'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status ke Ready Instalasi.');
        }

        $custCompany = $customer->company_id
            ? \App\Models\Company::findSafe((int) $customer->company_id)
            : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
        $psbSurveyRequired = !$custCompany || $custCompany->hasFeature('psb_survey_required');
        $psbInstallEnabled = !$custCompany || $custCompany->hasFeature('psb_install_enabled') || $psbSurveyRequired;

        if ($customer->status === 'survey' || ($customer->status === 'booking' && !$psbSurveyRequired && $psbInstallEnabled)) {
            $oldStatus = $customer->status;
            $customer->update(['status' => 'installing']);
            \App\Models\AuditLog::createLog(
                'Ready Instalasi',
                $customer,
                $oldStatus,
                'installing',
                $oldStatus === 'booking'
                    ? 'Memindahkan booking langsung ke tahap Pasang Teknisi (alur sederhana)'
                    : 'Memindahkan pelanggan ke tahap Ready Instalasi'
            );
        }

        return redirect()->to('/customers/installed?search=' . $customer->customer_code)
            ->with('success', 'Pelanggan berhasil dikirim ke antrean Pasang Teknisi (Instalasi).');
    }
    /**
     * Minta Jadwal Survey (dari Data Booking)
     */
    public function requestSurvey(Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction(request(), ['customers_booking_edit', 'customers_survey_view_all', 'menu_customers_booking', 'menu_customers_survey']);

        $custCompany = $customer->company_id
            ? \App\Models\Company::findSafe((int) $customer->company_id)
            : (\App\Models\Company::resolveActiveCompany() ?: \App\Models\Company::holding());
        if ($custCompany && !$custCompany->hasFeature('psb_survey_required')) {
            return redirect()->route('customers.activation')
                ->with('info', 'Alur wajib Survey PSB sedang dinonaktifkan pada mitra ini — pelanggan dapat langsung diaktivasi di menu Aktivasi Layanan.');
        }

        if ($customer->status === 'booking') {
            $customer->update(['status' => 'survey']);
        }
        
        return redirect()->route('customers.booking')
            ->with('success', 'Permintaan jadwal survey berhasil dikirim.');
    }

    public function cancel(Request $request, Customer $customer): RedirectResponse
    {
        $user = auth()->user();
        $canCancel = $user && (
            $user->hasRole('admin') ||
            $user->can('customers_delete') ||
            $user->can('customers_booking_delete') ||
            $user->can('customers_survey_cancel') ||
            $user->can('customers_installed_cancel') ||
            $user->can('menu_customers_booking') ||
            $user->can('menu_customers_survey') ||
            $user->can('menu_customers_installed') ||
            $user->can('menu_customers_all')
        );

        if (!$canCancel) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk membatalkan pendaftaran/pemasangan pelanggan.');
        }

        $request->validate([
            'cancel_reason' => 'required|string|max:1000',
            'cancel_date' => 'required|date',
            'cancel_stage' => 'nullable|string|max:50',
        ]);

        $oldStatus = $customer->status;

        // Tentukan tahap pembatalan
        $stage = $request->cancel_stage;
        if (!$stage) {
            if ($oldStatus === 'survey') {
                $stage = 'survey';
            } elseif ($oldStatus === 'installing') {
                $stage = 'installing';
            } elseif ($oldStatus === 'audit' || $oldStatus === 'menunggu_aktivasi') {
                $stage = 'activation';
            } else {
                $stage = 'booking';
            }
        }

        $stageLabels = [
            'booking' => 'Batal Booking',
            'survey' => 'Batal Survey',
            'installing' => 'Batal Pasang',
            'activation' => 'Batal Aktivasi',
        ];

        $prefix = $stageLabels[$stage] ?? 'Batal';
        $reason = trim($request->cancel_reason);
        if (!str_starts_with(strtolower($reason), strtolower($prefix))) {
            $reason = "{$prefix}: {$reason}";
        }

        DB::transaction(function () use ($customer, $stage, $reason, $request, $oldStatus) {
            $customer->update([
                'status' => 'canceled',
                'cancel_stage' => $stage,
                'cancel_reason' => $reason,
                'cancel_date' => $request->cancel_date,
            ]);

            // 1. Kembalikan seluruh material pengeluaran instalasi (OUT) ke stok gudang & bersihkan transaksi
            $restoredByMat = [];
            try {
                $restoredByMat = \App\Services\MaterialHandoverService::restoreDispatchedMaterials(
                    'instalasi',
                    $customer->id,
                    $customer->area_id,
                    $customer->customer_code ?? ('CUST-' . $customer->id)
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::cancel] Gagal restore material handover: ' . $e->getMessage());
            }

            // 2. Kembalikan material terpasang (CustomerInstalledMaterial) HANYA jika non-migrasi dan belum dipulihkan dari transaksi OUT di atas
            try {
                $installedMaterials = \App\Models\CustomerInstalledMaterial::where('customer_id', $customer->id)->get();
                foreach ($installedMaterials as $installed) {
                    $matId = (int) $installed->material_id;
                    $isMigrated = strtolower((string) ($installed->installation_source ?? '')) === 'migration';
                    $alreadyRestored = !empty($restoredByMat[$matId]);

                    if ($matId && (float) $installed->quantity > 0 && !$isMigrated && !$alreadyRestored) {
                        \App\Services\CustomerMaterialService::returnMaterialToWarehouse(
                            $matId,
                            (float) $installed->quantity,
                            $customer->area_id,
                            $installed->unit
                        );
                    }
                    try { $installed->dismantles()->delete(); } catch (\Throwable $de) {}
                    $installed->skipStockReturnOnDelete = true;
                    $installed->delete();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[CustomerController::cancel] Gagal restore installed materials: ' . $e->getMessage());
            }

            // 3. Lepaskan port ODP yang di-reservasi oleh survey jika ada
            foreach ($customer->surveys as $survey) {
                if ($survey->odp_id && $survey->port_number) {
                    \App\Models\OdpPort::where('odp_id', $survey->odp_id)
                        ->where('port_number', $survey->port_number)
                        ->where('status', 'reserved')
                        ->update(['status' => 'available']);
                }
            }

            // 4. Lepaskan seluruh ONT terpasang & kembalikan ke status Belum Set (Gudang)
            $customerOnts = \App\Models\Ont::where('customer_id', $customer->id)->get();
            foreach ($customerOnts as $cOnt) {
                if ($cOnt->odp_id && $cOnt->port_number) {
                    \App\Models\OdpPort::where('odp_id', $cOnt->odp_id)
                        ->where('port_number', $cOnt->port_number)
                        ->update(['status' => 'available']);
                }
                $restoredOntStatus = ($cOnt->pppoe_user || $cOnt->hotspot_user || $cOnt->status === 'Sudah Set')
                    ? 'Sudah Set'
                    : 'Belum Set/Baru Input';
                $cOnt->update([
                    'customer_id' => null,
                    'odp_id' => null,
                    'odp_port_id' => null,
                    'port_number' => null,
                    'status' => $restoredOntStatus,
                    'rx_power' => null,
                    'tx_power' => null,
                    'description' => 'Kembali ke Gudang (Batal Instalasi Pelanggan ' . $customer->name . ' [' . ($customer->customer_code ?? $customer->id) . '])',
                ]);
            }

            // 5. Batalkan dan bersihkan jadwal teknisi instalasi
            $customer->technicianSchedules()
                ->where('type', 'installation')
                ->delete();

            $customer->technicianSchedules()
                ->whereIn('status', ['scheduled', 'on_the_way', 'working'])
                ->update(['status' => 'cancelled']);

            \App\Models\AuditLog::createLog('Pelanggan Dibatalkan', $customer, $oldStatus, 'canceled', "Pendaftaran dibatalkan: {$reason}");
        });

        return redirect()->back()->with('success', "Pendaftaran pelanggan berhasil dibatalkan ({$prefix}).");

        return redirect()->back()->with('success', "Pendaftaran pelanggan berhasil dibatalkan ({$prefix}).");
    }

    public function restore(Customer $customer): RedirectResponse
    {
        $this->authorizeCustomerStaffAction(request(), ['customers_delete', 'customers_booking_edit', 'customers_all_edit', 'menu_customers_canceled']);

        $oldStatus = $customer->status;
        $customer->update([
            'status' => 'booking',
            'cancel_stage' => null,
            'cancel_reason' => null,
            'cancel_date' => null,
        ]);

        \App\Models\AuditLog::createLog('Restore Pelanggan', $customer, $oldStatus, 'booking', 'Mengembalikan pelanggan yang dibatalkan ke antrean booking');

        return redirect()->back()->with('success', "Pelanggan {$customer->name} berhasil dikembalikan ke status Booking.");
    }

    public function bulkRestore(Request $request): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_delete', 'customers_booking_edit', 'customers_all_edit', 'menu_customers_canceled']);

        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:customers,id'
        ]);

        $customers = Customer::whereIn('id', $request->ids)->get();
        foreach ($customers as $customer) {
            $oldStatus = $customer->status;
            $customer->update([
                'status' => 'booking',
                'cancel_stage' => null,
                'cancel_reason' => null,
                'cancel_date' => null,
            ]);
            \App\Models\AuditLog::createLog('Restore Pelanggan', $customer, $oldStatus, 'booking', 'Mengembalikan pelanggan yang dibatalkan ke antrean booking');
        }

        return redirect()->back()->with('success', count($request->ids) . ' data pelanggan berhasil dikembalikan ke status Booking.');
    }

    /**
     * Hapus massal data pelanggan beserta seluruh relasi & data terhubung
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $canDelete = $user && (
            $user->hasRole('admin') ||
            $user->hasRole('super admin') ||
            $user->hasRole('superadmin') ||
            $user->can('customers_delete') ||
            $user->can('customers_booking_delete') ||
            $user->can('customers_survey_delete') ||
            $user->can('customers_installed_delete') ||
            $user->can('menu_customers_booking') ||
            $user->can('menu_customers_survey') ||
            $user->can('menu_customers_installed') ||
            $user->can('menu_customers_all')
        );

        if (!$canDelete) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk menghapus data pelanggan.');
        }

        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:customers,id'
        ]);

        $count = 0;
        DB::transaction(function () use ($request, &$count) {
            $customers = Customer::whereIn('id', $request->ids)->get();
            foreach ($customers as $customer) {
                \App\Models\AuditLog::createLog(
                    'Hapus Pelanggan (Massal)',
                    $customer,
                    $customer->status,
                    'deleted',
                    "Pelanggan {$customer->name} ({$customer->customer_code}) dihapus via bulk delete."
                );

                // Customer::deleting event otomatis memicu purgeConnectedData()
                $customer->delete();
                $count++;
            }
        });

        return redirect()->back()->with('success', "$count data pelanggan beserta seluruh data terhubung berhasil dihapus secara permanen.");
    }

    /**
     * Isolir Pelanggan (suspend)
     */
    public function suspend(Request $request, Customer $customer, RadiusService $radius): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_active_suspend', 'customers_all_edit', 'menu_customers_all', 'menu_customers_isolir']);

        if ($customer->status === 'suspended') {
            return redirect()->back()->with('info', 'Pelanggan sudah dalam status isolir.');
        }

        $customer->update([
            'status' => 'suspended',
            'suspend_start' => null,
            'suspend_end' => null,
            'billing_isolated_at' => now(),
            'billing_isolation_pending' => false,
        ]);
        if (\Illuminate\Support\Facades\Schema::hasColumn('customers', 'billing_manual_active_at')) {
            $customer->forceFill(['billing_manual_active_at' => null])->saveQuietly();
        }

        try {
            $radius->syncCustomer($customer);
            $accounts = $radius->customerAccounts($customer);
            foreach (array_keys($accounts) as $username) {
                $radius->disconnect($username);
            }
        } catch (\Throwable $e) {
            \Log::warning('[RADIUS] Suspend sync error: ' . $e->getMessage());
        }

        \App\Models\AuditLog::createLog('Isolir Layanan', $customer, 'active', 'suspended', 'Mengisolir layanan internet pelanggan');

        return redirect()->back()->with('success', "Isolir pelanggan {$customer->name} berhasil diaktifkan.");
    }

    /**
     * Buka Isolir Pelanggan (unsuspend)
     */
    public function unsuspend(Request $request, Customer $customer, RadiusService $radius): RedirectResponse
    {
        $this->authorizeCustomerStaffAction($request, ['customers_active_suspend', 'customers_all_edit', 'menu_customers_all', 'menu_customers_isolir', 'menu_customer_billing']);

        if ($customer->status !== 'suspended') {
            return redirect()->back()->with('info', 'Pelanggan tidak dalam status isolir.');
        }

        $request->validate([
            'promise_date' => 'nullable|date',
        ]);

        if (!empty($customer->suspend_end)) {
            $cutiBilling = app(\App\Services\CutiBillingService::class);
            $cutiBilling->resumeFromCuti($customer, now($cutiBilling->timezone()), auth()->user(), true);
            \App\Models\AuditLog::createLog('Lanjut Berlangganan (Selesai Cuti)', $customer, 'suspended', 'active', 'Menyelesaikan masa cuti berlangganan');
            return redirect()->back()->with('success', "Masa cuti pelanggan {$customer->name} selesai dan koneksi diaktifkan kembali.");
        }

        $billingIsolation = app(\App\Services\BillingIsolationService::class);
        $hasDue = $billingIsolation->hasDueBalance($customer, respectOverrides: false);
        $promiseDate = $request->input('promise_date');

        // Jika ada tanggal janji bayar eksplisit, simpan pada seluruh tagihan terbuka;
        // jika tidak, bebaskan tagihan jatuh tempo saat ini via billing_manual_active_at agar tidak diisolir ulang.
        if ($hasDue && $promiseDate) {
            $billingIsolation->syncPromiseDateAcrossOpenInvoices($customer, (string) $promiseDate);
        }

        $promiseIsPast = $promiseDate
            ? now()->gt(\Carbon\CarbonImmutable::parse((string) $promiseDate, config('billing.timezone', 'Asia/Jakarta'))->endOfDay())
            : false;

        $billingIsolation->setConnectionForBilling(
            $customer,
            true,
            deferSync: false,
            exemptCurrentOverdue: $hasDue && (!$promiseDate || $promiseIsPast),
        );
        $customer->refresh();

        $notes = 'Membuka isolir pelanggan';
        if ($hasDue && $promiseDate) {
            $notes .= " dengan dispensasi s/d {$promiseDate}";
        }
        \App\Models\AuditLog::createLog('Buka Isolir', $customer, 'suspended', 'active', $notes);

        $msg = "Isolir pelanggan {$customer->name} berhasil dibuka.";
        if ($hasDue && $promiseDate) {
            $msg .= " Dispensasi janji bayar aktif hingga {$promiseDate}.";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Helper untuk filter query Customer berdasarkan Area (id, nama, variasi hyphen/space)
     */
    private function applyAreaFilter($query, $areaVal)
    {
        if (!$areaVal) return $query;

        $areaDict = DataScopeService::getAreaDictionary(); // [id => name], cached in memory
        $matchedIds = [];
        $areaName = null;

        if (is_numeric($areaVal)) {
            $id = (int) $areaVal;
            $matchedIds[] = $id;
            $areaName = $areaDict[$id] ?? null;
        } else {
            $areaName = trim((string) $areaVal);
            $normTarget = mb_strtolower(str_replace('-', ' ', $areaName));
            foreach ($areaDict as $id => $name) {
                $normName = mb_strtolower(str_replace('-', ' ', trim((string) $name)));
                if ($normName === $normTarget || mb_strtolower(trim((string) $name)) === mb_strtolower($areaName)) {
                    $matchedIds[] = (int) $id;
                    $areaName = $name;
                }
            }
        }

        $stringVariants = array_values(array_unique(array_filter([
            !is_numeric($areaVal) ? trim((string) $areaVal) : null,
            $areaName,
            !is_numeric($areaVal) ? str_replace(' ', '-', trim((string) $areaVal)) : null,
            !is_numeric($areaVal) ? str_replace('-', ' ', trim((string) $areaVal)) : null,
            $areaName ? str_replace(' ', '-', $areaName) : null,
            $areaName ? str_replace('-', ' ', $areaName) : null,
        ])));

        return $query->where(function ($sub) use ($matchedIds, $stringVariants) {
            if (!empty($matchedIds)) {
                $sub->whereIn('area_id', $matchedIds);
                if (!empty($stringVariants)) {
                    $sub->orWhereIn('area', $stringVariants);
                }
            } elseif (!empty($stringVariants)) {
                $sub->whereIn('area', $stringVariants);
            }
        });
    }

    /**
     * Normalisasi opsi siklus tagihan, rumus prorata, & jadwal isolir per pelanggan.
     */
    private function resolveCustomerScheduleFields(
        array $validated,
        Customer $customer,
        bool $isResellerVoucher = false,
        ?string $effectiveBillingType = null
    ): array {
        if ($isResellerVoucher) {
            return [
                'billing_cycle' => 'default',
                'billing_day' => null,
                'prorata_formula' => null,
                'isolate_mode' => 'default',
                'isolate_days' => null,
                'isolate_day' => null,
                'isolate_time' => null,
            ];
        }

        $companyId = $customer->company_id ?: null;
        $resolvedType = $effectiveBillingType ?? ($validated['billing_type'] ?? $customer->billing_type ?? \App\Models\Setting::forCompany($companyId, 'billing_type', 'prabayar'));

        $billingCycle = $validated['billing_cycle'] ?? $customer->billing_cycle ?? 'default';
        if (!in_array($billingCycle, ['default', 'anniversary', 'calendar', 'custom_date'], true)) {
            $billingCycle = 'default';
        }
        $billingDay = $billingCycle === 'custom_date'
            ? max(1, min(28, (int) ($validated['billing_day'] ?? $customer->billing_day ?: 1)))
            : null;

        $effectiveCycle = $billingCycle === 'default'
            ? (string) \App\Models\Setting::forCompany($companyId, 'billing_cycle', 'anniversary')
            : $billingCycle;

        if (array_key_exists('prorata_formula', $validated)) {
            $rawFormula = $validated['prorata_formula'];
            $prorataFormula = in_array($rawFormula, ['exact_days', 'fixed_30', 'mid_month'], true) ? $rawFormula : null;
        } else {
            $prorataFormula = in_array($customer->prorata_formula, ['exact_days', 'fixed_30', 'mid_month'], true)
                ? $customer->prorata_formula
                : null;
        }

        if (array_key_exists('isolate_mode', $validated)) {
            $rawIsoMode = $validated['isolate_mode'];
            $isolateMode = in_array($rawIsoMode, ['due_days', 'fixed_date'], true) ? $rawIsoMode : 'default';
        } else {
            $isolateMode = in_array($customer->isolate_mode, ['due_days', 'fixed_date'], true)
                ? $customer->isolate_mode
                : 'default';
        }

        $baseIso = app(\App\Services\BillingIsolationSchedule::class)->settings($companyId);
        // Prabayar + Kalender Serentak tidak menggunakan mode H+Hari (due_days)
        if ($resolvedType === 'prabayar' && $effectiveCycle === 'calendar') {
            if ($isolateMode === 'due_days' || ($isolateMode === 'default' && ($baseIso['isolate_mode'] ?? 'due_days') === 'due_days')) {
                $isolateMode = 'fixed_date';
            }
        }

        $isolateDays = $isolateMode === 'due_days'
            ? max(0, min(31, (int) ($validated['isolate_days'] ?? $customer->isolate_days ?? 3)))
            : null;
        $isolateDay = $isolateMode === 'fixed_date'
            ? max(1, min(31, (int) ($validated['isolate_day'] ?? $customer->isolate_day ?: ($baseIso['isolate_day'] ?: 12))))
            : null;

        $rawTime = trim((string) ($validated['isolate_time'] ?? $customer->isolate_time ?? ''));
        $isolateTime = in_array($isolateMode, ['due_days', 'fixed_date'], true)
            ? (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $rawTime) ? $rawTime : ($baseIso['isolate_time'] ?: '00:00'))
            : null;

        return [
            'billing_cycle' => $billingCycle,
            'billing_day' => $billingDay,
            'prorata_formula' => $prorataFormula,
            'isolate_mode' => $isolateMode,
            'isolate_days' => $isolateDays,
            'isolate_day' => $isolateDay,
            'isolate_time' => $isolateTime,
        ];
    }
}

