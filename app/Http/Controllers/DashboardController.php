<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Odp;
use App\Models\Odc;
use App\Models\Olt;
use App\Models\Ont;
use App\Models\Ticket;
use App\Models\AuditLog;
use App\Models\InternetPackage;
use App\Models\Area;
use App\Models\Employee;
use App\Models\Attendance;
use App\Models\SpecialAttendance;
use App\Models\SpecialTeam;
use App\Models\SpecialTeamMember;
use App\Models\WorkSchedule;
use App\Models\Shift;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Models\ResellerTransaction;
use App\Models\Radius\RadAcct;
use App\Models\Radius\Nas;
use App\Models\User;
use App\Models\Setting;
use App\Models\Deduction;
use App\Models\NetworkMaintenance;
use App\Services\RouterTrafficService;
use App\Services\RouterCapacityService;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $currentUser = auth()->user();
        if ($currentUser && (
            in_array($currentUser->role, ['teknisi', 'teknisi-2', 'maintenance', 'teknisi tim serbu', 'maintenance-1']) ||
            (method_exists($currentUser, 'hasAnyRole') && $currentUser->hasAnyRole(['teknisi', 'teknisi-2', 'maintenance', 'teknisi tim serbu', 'Maintenance-1', 'maintenance-1']))
        )) {
            return $this->teknisiDashboard($request);
        }

        if (auth()->check() && (auth()->user()->role === 'sales' || auth()->user()->role === 'affiliate')) {
            return redirect()->route('affiliate.dashboard');
        }

        $isAdminOrStaff = auth()->check() && (
            in_array(strtolower(trim((string) auth()->user()->role)), ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'teknisi', 'teknisi-2', 'cs', 'finance', 'manager']) ||
            (method_exists(auth()->user(), 'hasRole') && (
                auth()->user()->hasRole('admin') || 
                auth()->user()->hasRole('super admin') || 
                auth()->user()->hasRole('super-admin')
            ))
        );

        if (!$isAdminOrStaff && auth()->check() && (
            auth()->user()->role === 'reseller' || 
            auth()->user()->role === 'customer' || 
            (method_exists(auth()->user(), 'hasRole') && (auth()->user()->hasRole('customer') || auth()->user()->hasRole('reseller')))
        )) {
            $user = auth()->user();
            $customer = $user->customer ?: \App\Models\Customer::where('user_id', $user->id)->first();
            $reseller = $user->reseller ?: \App\Models\Reseller::where('user_id', $user->id)->first();
            
            if ($customer && $customer->package_id) {
                return redirect()->route('customer-area.dashboard');
            }
            
            if ($reseller) {
                return redirect()->route('client-area.dashboard');
            }
            
            if ($customer) {
                return redirect()->route('customer-area.dashboard');
            }

            // Fallback to role-based routing if no record found
            if ($user->role === 'reseller' || (method_exists($user, 'hasRole') && $user->hasRole('reseller'))) {
                return redirect()->route('client-area.dashboard');
            }
            if ($user->role === 'customer' || (method_exists($user, 'hasRole') && $user->hasRole('customer'))) {
                return redirect()->route('customer-area.dashboard');
            }
        }

        $user = auth()->user();

        // ── 0. Hak Akses & Filter Wilayah (Auto, Cerdas, Sempurna) ──
        $canViewAllAreas = $user && (
            $user->hasRole('admin') || 
            $user->role === 'admin' || 
            $user->hasRole('super admin') || 
            $user->role === 'super admin' || 
            $user->can('dashboard_view_all') || 
            $user->can('customers_all_view_all')
        );

        $canFilterArea = $user && (
            $canViewAllAreas ||
            $user->can('dashboard_filter_area') ||
            $user->can('dashboard_filter_period')
        );

        $userAccessibleAreaIds = $user ? $user->getAccessibleAreaIds() : [];

        // Daftar Wilayah yang Diizinkan untuk Dipilih
        if ($canViewAllAreas) {
            $availableAreas = Area::orderBy('name')->get(['id', 'name', 'address', 'radius_meters']);
        } else {
            $availableAreas = Area::whereIn('id', $userAccessibleAreaIds)->orderBy('name')->get(['id', 'name', 'address', 'radius_meters']);
        }

        // Penentuan Wilayah Terpilih
        $selectedAreaId = 'all';
        if ($request->filled('area_id') && $canFilterArea) {
            $reqArea = $request->input('area_id');
            if ($reqArea === 'all') {
                $selectedAreaId = 'all';
            } else {
                $reqAreaId = (int) $reqArea;
                if ($canViewAllAreas || in_array($reqAreaId, $userAccessibleAreaIds)) {
                    $selectedAreaId = $reqAreaId;
                } else {
                    $selectedAreaId = $canViewAllAreas ? 'all' : (count($userAccessibleAreaIds) > 0 ? $userAccessibleAreaIds[0] : 'all');
                }
            }
        } else {
            // Otomatis & Cerdas: Jika user hanya memiliki 1 area yang ditugaskan atau tidak memiliki izin filter, default langsung ke areanya
            if ((!$canViewAllAreas || !$canFilterArea) && count($userAccessibleAreaIds) === 1) {
                $selectedAreaId = $userAccessibleAreaIds[0];
            } else {
                $selectedAreaId = 'all';
            }
        }

        // Closures untuk scoping query per area
        $applyCustomerArea = function ($query) use ($selectedAreaId, $canViewAllAreas, $userAccessibleAreaIds) {
            if (is_numeric($selectedAreaId)) {
                $query->where('area_id', $selectedAreaId);
            } elseif (!$canViewAllAreas && count($userAccessibleAreaIds) > 0) {
                $query->whereIn('area_id', $userAccessibleAreaIds);
            }
            return $query;
        };

        $applyInvoiceArea = function ($query) use ($selectedAreaId, $canViewAllAreas, $userAccessibleAreaIds) {
            if (is_numeric($selectedAreaId)) {
                $query->whereHas('customer', fn($q) => $q->where('area_id', $selectedAreaId));
            } elseif (!$canViewAllAreas && count($userAccessibleAreaIds) > 0) {
                $query->whereHas('customer', fn($q) => $q->whereIn('area_id', $userAccessibleAreaIds));
            }
            return $query;
        };

        $applyTicketArea = function ($query) use ($selectedAreaId, $canViewAllAreas, $userAccessibleAreaIds) {
            if (is_numeric($selectedAreaId)) {
                $query->whereHas('customer', fn($q) => $q->where('area_id', $selectedAreaId));
            } elseif (!$canViewAllAreas && count($userAccessibleAreaIds) > 0) {
                $query->whereHas('customer', fn($q) => $q->whereIn('area_id', $userAccessibleAreaIds));
            }
            return $query;
        };

        $applyInfraArea = function ($query) use ($selectedAreaId, $canViewAllAreas, $userAccessibleAreaIds) {
            if (is_numeric($selectedAreaId)) {
                $query->where('area_id', $selectedAreaId);
            } elseif (!$canViewAllAreas && count($userAccessibleAreaIds) > 0) {
                $query->whereIn('area_id', $userAccessibleAreaIds);
            }
            return $query;
        };

        $companyId = session('active_company_id') ?: ($user?->company_id ?: 'default');
        $scopeKey = $canViewAllAreas ? 'all' : md5(implode(',', $userAccessibleAreaIds));
        $bypassCache = $request->boolean('refresh') || $request->boolean('_refresh');

        $coreCacheKey = "dash_core_v1_c{$companyId}_s{$scopeKey}_a{$selectedAreaId}";
        if ($bypassCache) {
            \Illuminate\Support\Facades\Cache::forget($coreCacheKey);
        }

        $coreData = \Illuminate\Support\Facades\Cache::remember($coreCacheKey, 45, function () use (
            $applyCustomerArea,
            $applyInfraArea,
            $applyTicketArea,
            $applyInvoiceArea,
            $canViewAllAreas,
            $userAccessibleAreaIds,
            $selectedAreaId
        ) {
            // ── 1. Statistik Pelanggan ──────────────────────────
            $custBase = Customer::query();
            $applyCustomerArea($custBase);

            $custAgg = (clone $custBase)->selectRaw("
                COUNT(*) as total_all,
                COALESCE(SUM(CASE WHEN status = 'active' AND package_id IS NOT NULL THEN 1 ELSE 0 END), 0) as total_active,
                COALESCE(SUM(CASE WHEN status = 'booking' THEN 1 ELSE 0 END), 0) as total_booking,
                COALESCE(SUM(CASE WHEN status = 'survey' THEN 1 ELSE 0 END), 0) as total_survey,
                COALESCE(SUM(CASE WHEN status = 'installing' THEN 1 ELSE 0 END), 0) as total_installing,
                COALESCE(SUM(CASE WHEN status = 'menunggu_aktivasi' THEN 1 ELSE 0 END), 0) as total_activation,
                COALESCE(SUM(CASE WHEN status = 'terminated' THEN 1 ELSE 0 END), 0) as total_terminated
            ")->first();

            $customerStats = [
                'total_active'     => (int) ($custAgg->total_active ?? 0),
                'total_booking'    => (int) ($custAgg->total_booking ?? 0),
                'total_survey'     => (int) ($custAgg->total_survey ?? 0),
                'total_installing' => (int) ($custAgg->total_installing ?? 0),
                'total_activation' => (int) ($custAgg->total_activation ?? 0),
                'total_terminated' => (int) ($custAgg->total_terminated ?? 0),
                'total_all'        => (int) ($custAgg->total_all ?? 0),
            ];

            // ── 2. Statistik Infrastruktur ─────────────────────
            $oltAgg = $applyInfraArea(Olt::query())->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) as active")->first();
            $odcAgg = $applyInfraArea(Odc::query())->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) as active")->first();
            $odpAgg = $applyInfraArea(Odp::query())->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status != 'full' OR status IS NULL THEN 1 ELSE 0 END), 0) as active")->first();
            $ontAgg = $applyInfraArea(Ont::query())->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) as active")->first();

            $infraStats = [
                'olt_total'   => (int) ($oltAgg->total ?? 0),
                'olt_active'  => (int) ($oltAgg->active ?? 0),
                'odc_total'   => (int) ($odcAgg->total ?? 0),
                'odc_active'  => (int) ($odcAgg->active ?? 0),
                'odp_total'   => (int) ($odpAgg->total ?? 0),
                'odp_active'  => (int) ($odpAgg->active ?? 0),
                'ont_total'   => (int) ($ontAgg->total ?? 0),
                'ont_active'  => (int) ($ontAgg->active ?? 0),
            ];

            // ── 3. Tiket ───────────────────────────────────────
            $ticketBase = Ticket::query();
            $applyTicketArea($ticketBase);
            $todayDateStr = today()->toDateString();
            $ticketAgg = (clone $ticketBase)->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END), 0) as open_cnt,
                COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_prog_cnt,
                COALESCE(SUM(CASE WHEN status = 'resolved' AND DATE(resolved_at) = ? THEN 1 ELSE 0 END), 0) as resolved_today
            ", [$todayDateStr])->first();

            $ticketStats = [
                'open'           => (int) ($ticketAgg->open_cnt ?? 0),
                'in_progress'    => (int) ($ticketAgg->in_prog_cnt ?? 0),
                'resolved_today' => (int) ($ticketAgg->resolved_today ?? 0),
            ];

            // ── 4. Pendapatan & Invoice ────────────────────────
            $currentMonth = now()->month;
            $currentYear  = now()->year;

            $invoiceBase = Invoice::query();
            $applyInvoiceArea($invoiceBase);

            $invAgg = (clone $invoiceBase)->selectRaw("
                COALESCE(SUM(CASE WHEN period_month = ? AND period_year = ? AND status = 'paid' THEN 1 ELSE 0 END), 0) as paid_this_month,
                COALESCE(SUM(CASE WHEN period_month = ? AND period_year = ? AND status IN ('unpaid', 'overdue') THEN 1 ELSE 0 END), 0) as unpaid_this_month,
                COALESCE(SUM(CASE WHEN period_month = ? AND period_year = ? AND status = 'paid' THEN amount ELSE 0 END), 0) as monthly_revenue,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as total_revenue,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as total_paid_invoices
            ", [$currentMonth, $currentYear, $currentMonth, $currentYear, $currentMonth, $currentYear])->first();

            $invoiceStats = [
                'paid_this_month'   => (int) ($invAgg->paid_this_month ?? 0),
                'unpaid_this_month' => (int) ($invAgg->unpaid_this_month ?? 0),
            ];

            // ── Tagihan & Pelanggan Jatuh Tempo (Overdue) ──────
            $today = today();
            $now = now();
            $overdueInvoiceBase = (clone $invoiceBase)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->where('status', '!=', 'cancelled')
                ->where('is_reseller_balance', false)
                ->where(function ($q) use ($now, $today) {
                    $q->where(function ($sub) use ($now) {
                        $sub->whereNotNull('isolation_at')
                            ->where('isolation_at', '<=', $now);
                    })->orWhere(function ($sub) use ($today) {
                        $sub->whereNull('isolation_at')
                            ->where('due_date', '<', $today);
                    });
                })
                ->whereHas('customer', fn($q) => $q->where('status', '!=', 'terminated'));

            $overdueAgg = (clone $overdueInvoiceBase)->selectRaw("
                COUNT(DISTINCT customer_id) as cust_cnt,
                COUNT(*) as inv_cnt,
                COALESCE(SUM(amount), 0) as gross_amt
            ")->first();
            $overdueCustomersCount = (int) ($overdueAgg->cust_cnt ?? 0);
            $overdueInvoicesCount  = (int) ($overdueAgg->inv_cnt ?? 0);
            $overdueGross          = (float) ($overdueAgg->gross_amt ?? 0);
            $partialPaidOverdue    = (float) Payment::whereIn(
                'invoice_id',
                (clone $overdueInvoiceBase)->where('status', 'partial')->select('id')
            )->where('status', 'verified')->sum('amount');
            $overdueRemainingAmount = max(0.0, $overdueGross - $partialPaidOverdue);

            $customerStats['total_overdue']          = $overdueCustomersCount;
            $customerStats['total_overdue_invoices'] = $overdueInvoicesCount;
            $customerStats['total_overdue_amount']   = $overdueRemainingAmount;

            $billingStats = [
                'overdue_customers' => $overdueCustomersCount,
                'overdue_invoices'  => $overdueInvoicesCount,
                'overdue_amount'    => $overdueRemainingAmount,
            ];

            // ── Reseller Voucher Belum Bayar ────────────────────
            $resellerUnpaidInvoices = (clone $invoiceBase)->where('is_reseller_balance', true)
                ->whereHas('customer', fn($c) => $c->where('is_reseller', true))
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->with(['payments' => function ($q) {
                    $q->where('status', 'verified')->select('id', 'invoice_id', 'amount');
                }])
                ->get(['id', 'amount']);

            $resellerUnpaidCount = $resellerUnpaidInvoices->count();
            $resellerUnpaidAmount = (float) $resellerUnpaidInvoices->sum(function ($inv) {
                $paid = $inv->payments->sum('amount');
                return max(0, (float) $inv->amount - (float) $paid);
            });

            $monthlyRevenue = (float) ($invAgg->monthly_revenue ?? 0);
            $totalRevenue = (float) ($invAgg->total_revenue ?? 0);
            $totalInvoices = (int) ($invAgg->total_paid_invoices ?? 0);

            // Pendapatan per bulan (6 bulan terakhir) - 1 query teragregasi
            $sixMonthsAgo = now()->subMonths(5)->startOfMonth();
            $rawMonthlyRevenues = (clone $invoiceBase)
                ->where('status', 'paid')
                ->where(function($q) use ($sixMonthsAgo) {
                    $q->where('period_year', '>', $sixMonthsAgo->year)
                      ->orWhere(function($sub) use ($sixMonthsAgo) {
                          $sub->where('period_year', $sixMonthsAgo->year)
                              ->where('period_month', '>=', $sixMonthsAgo->month);
                      });
                })
                ->selectRaw('period_year, period_month, SUM(amount) as total')
                ->groupBy('period_year', 'period_month')
                ->get()
                ->keyBy(fn($r) => "{$r->period_year}-{$r->period_month}");

            $revenueChart = [];
            for ($i = 5; $i >= 0; $i--) {
                $date  = now()->subMonths($i);
                $month = $date->month;
                $year  = $date->year;
                $key   = "{$year}-{$month}";
                $total = isset($rawMonthlyRevenues[$key]) ? (float) $rawMonthlyRevenues[$key]->total : 0.0;

                $revenueChart[] = [
                    'period_month' => $month,
                    'period_year'  => $year,
                    'total'        => $total,
                ];
            }

            $avgMonthly = count($revenueChart) > 0 ? collect($revenueChart)->avg('total') : 0;

            $newCustomersThisMonth = (clone $custBase)->whereMonth('created_at', $currentMonth)
                ->whereYear('created_at', $currentYear)
                ->count();

            // ── 5. Pipeline Pelanggan (Terbaru) ─────────────────
            $recentCustomers = (clone $custBase)->with(['package:id,name', 'areaModel:id,name'])
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(['id', 'name', 'package_id', 'area_id', 'area', 'status', 'created_at'])
                ->map(fn($c) => [
                    'id'         => $c->id,
                    'name'       => $c->name,
                    'package'    => $c->package?->name ?? '-',
                    'area_name'  => $c->areaModel?->name ?? ($c->area ?: '-'),
                    'status'     => $c->status,
                    'initial'    => strtoupper(substr($c->name, 0, 1)),
                    'created_at' => $c->created_at->format('d M Y'),
                ])->all();

            // ── 6. Tiket Terbaru (5) ────────────────────────────
            $recentTickets = (clone $ticketBase)->with(['customer:id,name', 'assignee:id,name'])
                ->where('status', '!=', 'closed')
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(['id', 'ticket_number', 'customer_id', 'category', 'priority', 'status', 'assigned_to', 'created_at'])
                ->map(fn($t) => [
                    'id'            => $t->id,
                    'ticket_number' => $t->ticket_number,
                    'customer_name' => $t->customer?->name,
                    'category'      => $t->category,
                    'priority'      => $t->priority,
                    'status'        => $t->status,
                    'assignee_name' => $t->assignee?->name,
                    'created_at'    => $t->created_at->format('d M Y'),
                ])->all();

            // ── 7. Aktivitas Terbaru ────────────────────────────
            $recentActivities = AuditLog::orderByDesc('created_at')
                ->limit(6)
                ->get(['id', 'user_name', 'action', 'entity_type', 'notes', 'role', 'created_at'])
                ->map(fn($a) => [
                    'id'          => $a->id,
                    'user_name'   => $a->user_name,
                    'action'      => $a->action,
                    'entity_type' => class_basename($a->entity_type ?? ''),
                    'notes'       => $a->notes,
                    'role'        => $a->role,
                    'created_at'  => $a->created_at->format('H:i'),
                    'created_date' => $a->created_at->format('d M Y H:i'),
                ])->all();

            // ── 8. Distribusi Paket Pelanggan ───────────────────
            $packageDistribution = (clone $custBase)->where('status', 'active')
                ->select('package_id', DB::raw('COUNT(*) as total'))
                ->groupBy('package_id')
                ->with('package:id,name')
                ->get()
                ->map(fn($item) => [
                    'name'  => $item->package?->name ?? 'Tanpa Paket',
                    'total' => $item->total,
                ])
                ->sortByDesc('total')
                ->values()
                ->all();

            // ── 9. Top 5 Area vs Detail Wilayah Terpilih ────────
            $topAreasQuery = Customer::select('area_id', DB::raw('COUNT(*) as total'))
                ->whereNotNull('area_id');
            if (!$canViewAllAreas && count($userAccessibleAreaIds) > 0) {
                $topAreasQuery->whereIn('area_id', $userAccessibleAreaIds);
            }
            $rawTopAreas = $topAreasQuery->groupBy('area_id')
                ->orderByDesc('total')
                ->limit(5)
                ->get();
            $areaIds = $rawTopAreas->pluck('area_id')->filter()->all();
            $areaNames = Area::whereIn('id', $areaIds)->pluck('name', 'id');
            $topAreas = $rawTopAreas->map(function ($item) use ($areaNames) {
                return [
                    'id'    => $item->area_id,
                    'name'  => $areaNames[$item->area_id] ?? 'Unknown',
                    'total' => $item->total,
                ];
            })->all();

            $totalCustomersInAreas = collect($topAreas)->sum('total');

            $selectedAreaDetail = null;
            if (is_numeric($selectedAreaId)) {
                $curArea = Area::find($selectedAreaId);
                if ($curArea) {
                    $curAreaCust = Customer::where('area_id', $curArea->id);
                    $selectedAreaDetail = [
                        'id'               => $curArea->id,
                        'name'             => $curArea->name,
                        'address'          => $curArea->address ?: 'Wilayah Operasional',
                        'radius_meters'    => $curArea->radius_meters ?? 0,
                        'total_customers'  => (clone $curAreaCust)->count(),
                        'active_customers' => (clone $curAreaCust)->where('status', 'active')->count(),
                        'total_odp'        => Odp::where('area_id', $curArea->id)->count(),
                        'total_odc'        => Odc::where('area_id', $curArea->id)->count(),
                        'total_olt'        => Olt::where('area_id', $curArea->id)->count(),
                        'total_ont'        => Ont::where('area_id', $curArea->id)->count(),
                    ];
                }
            }

            return compact(
                'customerStats', 'billingStats', 'infraStats', 'ticketStats', 'invoiceStats',
                'resellerUnpaidCount', 'resellerUnpaidAmount', 'monthlyRevenue', 'totalRevenue',
                'avgMonthly', 'totalInvoices', 'newCustomersThisMonth', 'revenueChart',
                'recentCustomers', 'recentTickets', 'recentActivities', 'packageDistribution',
                'topAreas', 'totalCustomersInAreas', 'selectedAreaDetail'
            );
        });

        // ── 10. Data Presensi Widget & Absen Terburuk / Potongan (Cached) ──────
        $worstMonth = $request->input('worst_month', Carbon::now('Asia/Jakarta')->format('Y-m'));
        $empFilter = $request->input('employee_id');
        $todayKey = Carbon::now('Asia/Jakarta')->toDateString();

        $attCacheKey = "dash_att_v1_c{$companyId}_d{$todayKey}_e" . ($empFilter ?: 'all');
        $worstCacheKey = "dash_worst_v1_c{$companyId}_a{$selectedAreaId}_m{$worstMonth}";
        $rtSummaryKey = "dash_rt_sum_v1_c{$companyId}_s{$scopeKey}_a{$selectedAreaId}";

        if ($bypassCache) {
            \Illuminate\Support\Facades\Cache::forget($attCacheKey);
            \Illuminate\Support\Facades\Cache::forget($worstCacheKey);
            \Illuminate\Support\Facades\Cache::forget($rtSummaryKey);
        }

        $attendanceData = \Illuminate\Support\Facades\Cache::remember($attCacheKey, 90, fn () => $this->getAttendanceDashboardData($empFilter ? (int) $empFilter : null));
        $worstAttendanceData = \Illuminate\Support\Facades\Cache::remember($worstCacheKey, 180, fn () => $this->getWorstAttendanceData($selectedAreaId, $worstMonth));
        $realtimeSummary = \Illuminate\Support\Facades\Cache::remember($rtSummaryKey, 45, fn () => self::realtimeWidgetSummary($this->getRealtimeData($user, $selectedAreaId)));

        return Inertia::render('Dashboard', [
            'customerStats'        => $coreData['customerStats'],
            'billingStats'         => $coreData['billingStats'],
            'infraStats'           => $coreData['infraStats'],
            'ticketStats'          => $coreData['ticketStats'],
            'invoiceStats'         => $coreData['invoiceStats'],
            'resellerUnpaidCount'  => $coreData['resellerUnpaidCount'],
            'resellerUnpaidAmount' => $coreData['resellerUnpaidAmount'],
            'monthlyRevenue'       => (float) $coreData['monthlyRevenue'],
            'totalRevenue'         => (float) $coreData['totalRevenue'],
            'avgMonthlyRevenue'    => (float) $coreData['avgMonthly'],
            'totalInvoices'        => $coreData['totalInvoices'],
            'newCustomersThisMonth' => $coreData['newCustomersThisMonth'],
            'revenueChart'         => $coreData['revenueChart'],
            'recentCustomers'      => $coreData['recentCustomers'],
            'recentTickets'        => $coreData['recentTickets'],
            'recentActivities'     => $coreData['recentActivities'],
            'packageDistribution'  => $coreData['packageDistribution'],
            'topAreas'             => $coreData['topAreas'],
            'totalCustomersInAreas' => $coreData['totalCustomersInAreas'],
            'attendanceData'       => $attendanceData,
            'worstAttendanceData'  => $worstAttendanceData,
            'worstMonth'           => $worstMonth,
            'selectedAreaId'       => $selectedAreaId,
            'availableAreas'       => $availableAreas,
            'selectedAreaDetail'   => $coreData['selectedAreaDetail'],
            'canViewAllAreas'      => $canViewAllAreas,
            'canFilterArea'        => $canFilterArea,
            'realtimeStats'        => $realtimeSummary,
        ]);
    }

    private function teknisiDashboard(Request $request): Response
    {
        $userId = auth()->id();
        $companyId = session('active_company_id') ?: (auth()->user()?->company_id ?: 'default');
        $worstMonth = $request->input('worst_month', Carbon::now('Asia/Jakarta')->format('Y-m'));
        $empFilter = $request->input('employee_id');
        $todayKey = Carbon::now('Asia/Jakarta')->toDateString();
        $attendanceData = \Illuminate\Support\Facades\Cache::remember("dash_att_v1_c{$companyId}_d{$todayKey}_e" . ($empFilter ?: 'all'), 90, fn () => $this->getAttendanceDashboardData($empFilter ? (int) $empFilter : null));
        $worstAttendanceData = \Illuminate\Support\Facades\Cache::remember("dash_worst_v1_c{$companyId}_aall_m{$worstMonth}", 180, fn () => $this->getWorstAttendanceData('all', $worstMonth));

        // ── Statistik Tugas ─────────────────────────────────
        $stats = [
            'survey_assigned' => Customer::where('status', 'survey')
                ->whereHas('technicianSchedules', function($q) use ($userId) {
                    $q->where('type', 'survey')->where('technician_id', $userId)->whereIn('status', ['scheduled', 'on_the_way', 'working']);
                })->count(),
            'installation_assigned' => Customer::where('status', 'installing')
                ->whereHas('technicianSchedules', function($q) use ($userId) {
                    $q->where('type', 'installation')->where('technician_id', $userId)->whereIn('status', ['scheduled', 'on_the_way', 'working']);
                })->count(),
            'tickets_assigned' => Ticket::where('assigned_to', $userId)
                ->where('status', '!=', 'closed')->count(),
            'maintenance_assigned' => NetworkMaintenance::whereHas('technicians', function($q) use ($userId) {
                    $q->where('users.id', $userId);
                })
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->count(),
        ];

        // ── Tugas Pemeliharaan & Perapihan Jalur (Maintenance ODP/ODC/Jalur) ──
        $maintenanceTasks = NetworkMaintenance::whereHas('technicians', function($q) use ($userId) {
                $q->where('users.id', $userId);
            })
            ->where(function($q) {
                $q->where('status', '!=', 'completed')
                  ->orWhereDate('scheduled_date', Carbon::today())
                  ->orWhereDate('completed_at', Carbon::today());
            })
            ->with(['area', 'odp', 'odc'])
            ->orderBy('scheduled_date', 'desc')
            ->limit(10)
            ->get()
            ->map(fn($m) => [
                'id' => $m->id,
                'maintenance_number' => $m->maintenance_number,
                'category' => $m->category,
                'category_label' => $m->category_label,
                'category_icon' => $m->category_icon,
                'title' => $m->title,
                'location' => $m->location_name ?: ($m->odp?->name ?: ($m->odc?->name ?: ($m->area?->name ?? '-'))),
                'area_name' => $m->area?->name ?? '-',
                'status' => $m->status,
                'priority' => $m->priority,
                'scheduled_date' => $m->scheduled_date ? Carbon::parse($m->scheduled_date)->format('Y-m-d') : null,
            ]);

        // ── Daftar Tugas Survey ──────────────────────────────
        $surveyTasks = Customer::where('status', 'survey')
            ->whereHas('technicianSchedules', function($q) use ($userId) {
                $q->where('type', 'survey')->where('technician_id', $userId)->whereIn('status', ['scheduled', 'on_the_way', 'working']);
            })
            ->with(['technicianSchedules' => function($q) use ($userId) {
                $q->where('type', 'survey')->where('technician_id', $userId)->whereIn('status', ['scheduled', 'on_the_way', 'working']);
            }])
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'address' => $c->address,
                'schedule_date' => $c->technicianSchedules->first()?->scheduled_date 
                    ? \Carbon\Carbon::parse($c->technicianSchedules->first()->scheduled_date)->format('Y-m-d') 
                    : null,
            ]);

        // ── Daftar Tugas Instalasi ───────────────────────────
        $installationTasks = Customer::where('status', 'installing')
            ->whereHas('technicianSchedules', function($q) use ($userId) {
                $q->where('type', 'installation')->where('technician_id', $userId)->whereIn('status', ['scheduled', 'on_the_way', 'working']);
            })
            ->with(['technicianSchedules' => function($q) use ($userId) {
                $q->where('type', 'installation')->where('technician_id', $userId)->whereIn('status', ['scheduled', 'on_the_way', 'working']);
            }])
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'address' => $c->address,
                'schedule_date' => $c->technicianSchedules->first()?->scheduled_date 
                    ? \Carbon\Carbon::parse($c->technicianSchedules->first()->scheduled_date)->format('Y-m-d') 
                    : null,
            ]);

        // ── Daftar Tiket Gangguan ────────────────────────────
        $ticketTasks = Ticket::where('assigned_to', $userId)
            ->where('status', '!=', 'closed')
            ->with('customer')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn($t) => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'customer_name' => $t->customer?->name,
                'priority' => $t->priority,
                'status' => $t->status,
                'category' => $t->category,
            ]);

        return Inertia::render('DashboardTeknisi', [
            'stats' => $stats,
            'surveyTasks' => $surveyTasks,
            'installationTasks' => $installationTasks,
            'ticketTasks' => $ticketTasks,
            'maintenanceTasks' => $maintenanceTasks,
            'attendanceData' => $attendanceData,
            'worstAttendanceData' => $worstAttendanceData,
            'worstMonth' => $worstMonth,
        ]);
    }

    /**
     * Ambil data presensi hari ini untuk widget dashboard (Reguler atau Tim Khusus)
     */
    protected function getAttendanceDashboardData(?int $employeeId = null): array
    {
        $user = auth()->user();
        $today = Carbon::today('Asia/Jakarta')->format('Y-m-d');
        $yesterday = Carbon::yesterday('Asia/Jakarta')->format('Y-m-d');
        $now = Carbon::now('Asia/Jakarta');

        $currentEmployee = null;
        if ($employeeId && $user && in_array($user->role, ['superadmin', 'admin', 'hrd'])) {
            $currentEmployee = Employee::with(['area', 'shift'])->excludeTokoAndDemo()->find($employeeId);
        }

        if (!$currentEmployee && $user && !$user->isExemptFromAttendanceAndPayroll()) {
            $currentEmployee = Employee::with(['area', 'shift'])->excludeTokoAndDemo()->where('email', $user->email)->first();
        }

        if (!$currentEmployee && $user && in_array($user->role, ['superadmin', 'admin', 'hrd'])) {
            $currentEmployee = Employee::with(['area', 'shift'])->excludeTokoAndDemo()->first();
        }

        // Cek apakah karyawan ini terdaftar di grup Tim Khusus aktif
        $specialTeamMember = null;
        $specialTeam = null;
        $isSpecialTeam = false;

        if ($currentEmployee) {
            $specialTeamMember = SpecialTeamMember::with('team')
                ->where('employee_id', $currentEmployee->id)
                ->whereHas('team', function ($q) {
                    $q->where('is_active', true);
                })
                ->first();

            if ($specialTeamMember && $specialTeamMember->team) {
                $isSpecialTeam = true;
                $specialTeam = $specialTeamMember->team;
            }
        }

        $todaySchedule = null;
        $shiftToday = null;
        $todayAttendance = null;
        $officeLocation = null;
        $officeLocations = [];
        $isDayOff = false;
        $dayOffReason = null;
        $activeBaseDate = $today;
        $isCrossMidnightSession = false;
        $canBypassAreaLock = (bool) ($user && (
            $user->hasRole('admin')
            || $user->hasRole('super admin')
            || in_array($user->role, ['superadmin', 'admin', 'hrd'])
            || $user->can('attendance_bypass_area_restriction')
            || $user->can('attendances_manage')
        ));

        if ($currentEmployee) {
            if ($isSpecialTeam) {
                // Absensi Tim Khusus
                $todayAttendance = SpecialAttendance::where('special_team_id', $specialTeam->id)
                    ->where('employee_id', $currentEmployee->id)
                    ->where('date', $today)
                    ->first();

                // Cek sesi absen kemarin (lintas tengah malam) jika grup khusus beroperasi lewat 00:00
                if (!$todayAttendance || !$todayAttendance->clock_in) {
                    $yesterdaySpecialOpen = SpecialAttendance::where('special_team_id', $specialTeam->id)
                        ->where('employee_id', $currentEmployee->id)
                        ->where('date', $yesterday)
                        ->whereNotNull('clock_in')
                        ->whereNull('clock_out')
                        ->first();
                    if ($yesterdaySpecialOpen) {
                        $ySpecialDeadline = AttendanceCalculatorService::resolveSpecialCheckoutDeadline($yesterday, $specialTeam);
                        $autoLockCheckout = Setting::get('attendance_checkout_auto_lock', '1') === '1';
                        if ($now->lessThanOrEqualTo($ySpecialDeadline) || (!$autoLockCheckout && $ySpecialDeadline->format('Y-m-d') === $today)) {
                            $todayAttendance = $yesterdaySpecialOpen;
                            $activeBaseDate = $yesterday;
                            $isCrossMidnightSession = true;
                        }
                    }
                }

                // Shift khusus dari aturan Tim Khusus
                $startTimeStr = $specialTeam->start_time ? substr($specialTeam->start_time, 0, 5) : '08:30';
                $endTimeStr = $specialTeam->end_time ? substr($specialTeam->end_time, 0, 5) : '18:00';

                $shiftToday = (object) [
                    'id' => null,
                    'name' => $specialTeam->name,
                    'start_time' => $specialTeam->start_time,
                    'end_time' => $specialTeam->end_time,
                    'formatted_time' => "{$startTimeStr} - {$endTimeStr} WIB",
                    'color' => 'indigo',
                    'tolerance_minutes' => (int) $specialTeam->tolerance_minutes,
                    'without_radius' => (bool) $specialTeam->without_radius,
                    'is_special' => true,
                ];

                $officeLocation = [
                    'id' => null,
                    'name' => $specialTeam->name . ' (Penugasan Lapangan)',
                    'address' => 'Absensi Bebas Radius Kantor',
                    'latitude' => null,
                    'longitude' => null,
                    'radius_meters' => 999999,
                    'without_radius' => true,
                ];
                $officeLocations = [$officeLocation];
            } else {
                // Absensi Reguler Standar
                $todaySchedule = WorkSchedule::with('shift')
                    ->where('employee_id', $currentEmployee->id)
                    ->where('date', $today)
                    ->first();

                if ($todaySchedule) {
                    if ($todaySchedule->status === 'off' || empty($todaySchedule->shift_id)) {
                        $isDayOff = true;
                        $dayOffReason = $todaySchedule->notes ?: 'Jadwal Libur Rutin (Day Off)';
                        $shiftToday = null;
                    } else {
                        $shiftToday = $todaySchedule->shift ?: $currentEmployee->shift;
                        $dayOffReason = $todaySchedule->notes;
                    }
                } else {
                    if ($now->isSunday()) {
                        $isDayOff = true;
                        $dayOffReason = 'Hari Libur Mingguan (Minggu)';
                        $shiftToday = null;
                    } else {
                        $shiftToday = $currentEmployee->shift;
                    }
                }

                $todayAttendance = Attendance::with('shift')
                    ->where('employee_id', $currentEmployee->id)
                    ->where('date', $today)
                    ->first();

                // Deteksi Cerdas Sesi Shift Malam / Lintas Hari Kemarin yang Masih Berjalan
                if (!$todayAttendance || !$todayAttendance->clock_in) {
                    $yesterdayOpen = Attendance::with('shift')
                        ->where('employee_id', $currentEmployee->id)
                        ->where('date', $yesterday)
                        ->whereNotNull('clock_in')
                        ->whereNull('clock_out')
                        ->first();

                    if ($yesterdayOpen) {
                        $yesterdayDeadline = AttendanceCalculatorService::resolveCheckoutDeadline($yesterdayOpen, null, null, 'Asia/Jakarta');
                        $autoLockCheckout = Setting::get('attendance_checkout_auto_lock', '1') === '1';
                        if ($now->lessThanOrEqualTo($yesterdayDeadline) || (!$autoLockCheckout && $yesterdayDeadline->format('Y-m-d') === $today)) {
                            $todayAttendance = $yesterdayOpen;
                            $shiftToday = $yesterdayOpen->shift ?: ($shiftToday ?: $currentEmployee->shift);
                            $activeBaseDate = $yesterday;
                            $isCrossMidnightSession = true;
                            $isDayOff = false;
                            $dayOffReason = null;
                        }
                    } else {
                        // Cek jika kemarin ada jadwal Shift Malam yang belum diabsen sama sekali dan karyawan datang terlambat lewat 00:00
                        $yesterdayAnyAtt = Attendance::where('employee_id', $currentEmployee->id)
                            ->where('date', $yesterday)
                            ->first();

                        if (!$yesterdayAnyAtt) {
                            $yesterdaySchedule = WorkSchedule::with('shift')
                                ->where('employee_id', $currentEmployee->id)
                                ->where('date', $yesterday)
                                ->first();

                            $yesterdayShift = null;
                            if ($yesterdaySchedule && $yesterdaySchedule->status !== 'off' && !empty($yesterdaySchedule->shift_id)) {
                                $yesterdayShift = $yesterdaySchedule->shift;
                            } elseif (!$yesterdaySchedule) {
                                $yesterdayShift = $currentEmployee->shift;
                            }

                            if ($yesterdayShift && $yesterdayShift->isCrossMidnight()) {
                                $yWin = AttendanceCalculatorService::resolveShiftWindow($yesterday, $yesterdayShift, 'Asia/Jakarta');
                                if ($yWin && $now->greaterThanOrEqualTo($yWin['start']) && $now->lessThanOrEqualTo($yWin['end'])) {
                                    $closerToYesterday = true;
                                    if ($shiftToday) {
                                        $tWin = AttendanceCalculatorService::resolveShiftWindow($today, $shiftToday, 'Asia/Jakarta');
                                        if ($tWin && abs($now->diffInMinutes($tWin['start'])) < abs($now->diffInMinutes($yWin['start']))) {
                                            $closerToYesterday = false;
                                        }
                                    }
                                    if ($closerToYesterday) {
                                        $todaySchedule = $yesterdaySchedule ?: $todaySchedule;
                                        $shiftToday = $yesterdayShift;
                                        $activeBaseDate = $yesterday;
                                        $isCrossMidnightSession = true;
                                        $isDayOff = false;
                                        $dayOffReason = null;
                                    }
                                }
                            }
                        }
                    }
                }

                $allowedAreaIds = $currentEmployee->getAllowedAttendanceAreaIds();
                $officeLocationsQuery = Area::whereNotNull('latitude')->whereNotNull('longitude');
                if (!$canBypassAreaLock && !empty($allowedAreaIds)) {
                    $officeLocationsQuery->whereIn('id', $allowedAreaIds);
                }
                $officeLocations = $officeLocationsQuery->get()
                    ->sortBy(fn ($a) => ((int) $a->id === (int) $currentEmployee->area_id) ? 0 : 1)
                    ->map(function ($a) {
                        return [
                            'id' => $a->id,
                            'name' => $a->name,
                            'address' => $a->address,
                            'latitude' => $a->latitude ? (float) $a->latitude : null,
                            'longitude' => $a->longitude ? (float) $a->longitude : null,
                            'radius_meters' => $a->radius_meters ? (int) $a->radius_meters : 200,
                            'without_radius' => false,
                        ];
                    })->values()->all();

                if (empty($officeLocations) && $currentEmployee->area) {
                    $officeLocations = [[
                        'id' => $currentEmployee->area->id,
                        'name' => $currentEmployee->area->name,
                        'address' => $currentEmployee->area->address,
                        'latitude' => $currentEmployee->area->latitude ? (float) $currentEmployee->area->latitude : null,
                        'longitude' => $currentEmployee->area->longitude ? (float) $currentEmployee->area->longitude : null,
                        'radius_meters' => $currentEmployee->area->radius_meters ? (int) $currentEmployee->area->radius_meters : 200,
                        'without_radius' => false,
                    ]];
                }

                $officeLocation = $officeLocations[0] ?? null;
            }
        }

        $allShifts = Shift::where('is_active', true)
            ->orderBy('start_time')
            ->get()
            ->map(function ($s) {
                $start = substr($s->start_time ?? '', 0, 5);
                $end = substr($s->end_time ?? '', 0, 5);
                return [
                    'id'                => $s->id,
                    'name'              => $s->name,
                    'start_time'        => $start,
                    'end_time'          => $end,
                    'formatted_time'    => "{$start} - {$end} WIB",
                    'tolerance_minutes' => (int) ($s->tolerance_minutes ?? 15),
                    'color'             => $s->color ?? 'blue',
                    'duration_text'     => $s->duration_text ?? null,
                ];
            });

        $allEmployees = [];
        if ($user && in_array($user->role, ['superadmin', 'admin', 'hrd'])) {
            $allEmployees = Employee::with(['area', 'shift', 'specialTeams'])
                ->excludeTokoAndDemo()
                ->orderBy('name')
                ->get(['id', 'name', 'position', 'branch', 'area_id', 'shift_id', 'email', 'iak_number'])
                ->map(function ($emp) {
                    $activeSpecialTeam = $emp->specialTeams->where('is_active', true)->first();
                    $empArr = $emp->toArray();
                    $empArr['is_special_team'] = !empty($activeSpecialTeam);
                    $empArr['special_team_name'] = $activeSpecialTeam ? $activeSpecialTeam->name : null;
                    return $empArr;
                });
        }

        if ($isSpecialTeam) {
            $totalEmployees = SpecialTeamMember::where('special_team_id', $specialTeam->id)->count();
            $presentToday = SpecialAttendance::where('special_team_id', $specialTeam->id)->where('date', $today)->whereNotNull('clock_in')->count();
            $lateToday = SpecialAttendance::where('special_team_id', $specialTeam->id)->where('date', $today)->where('status', 'late')->count();
            $completedToday = SpecialAttendance::where('special_team_id', $specialTeam->id)->where('date', $today)->whereNotNull('clock_out')->count();
        } else {
            $totalEmployees = Employee::excludeTokoAndDemo()->count();
            $presentToday = Attendance::where('date', $today)->whereNotNull('clock_in')->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())->count();
            $lateToday = Attendance::where('date', $today)->where('status', 'late')->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())->count();
            $completedToday = Attendance::where('date', $today)->whereNotNull('clock_out')->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())->count();
        }

        // Jendela Waktu Buka Absen Masuk (Early Clock-in Limit)
        $clockInEarlyLimitEnabled = Setting::get('attendance_clock_in_early_limit_enabled', '1') === '1';
        $clockInEarlyLimitMinutes = max(1, (int) Setting::get('attendance_clock_in_early_limit_minutes', 60));
        $clockInWindowInfo = null;

        if (!$isSpecialTeam && !$isDayOff && $shiftToday && !empty($shiftToday->start_time) && (!$todayAttendance || !$todayAttendance->clock_in)) {
            $rawShift = ($shiftToday instanceof Shift) ? $shiftToday : Shift::find($shiftToday->id ?? null);
            if ($rawShift) {
                $clockInWindow = AttendanceCalculatorService::isClockInWindowOpen(
                    $activeBaseDate,
                    $rawShift,
                    $now,
                    $clockInEarlyLimitMinutes,
                    $clockInEarlyLimitEnabled
                );

                $clockInWindowInfo = [
                    'enabled' => $clockInEarlyLimitEnabled,
                    'early_limit_minutes' => $clockInEarlyLimitMinutes,
                    'is_restricted' => $clockInWindow['is_restricted'],
                    'is_open' => $clockInWindow['is_open'],
                    'earliest_time' => $clockInWindow['earliest_time'] ? $clockInWindow['earliest_time']->format('H:i') : null,
                    'earliest_full_label' => $clockInWindow['earliest_time'] ? $clockInWindow['earliest_time']->format('H:i') . ' WIB' : null,
                    'minutes_until_open' => $clockInWindow['minutes_until_open'],
                    'shift_start' => $clockInWindow['shift_start'] ? $clockInWindow['shift_start']->format('H:i') : null,
                    'shift_end' => $clockInWindow['shift_end'] ? $clockInWindow['shift_end']->format('H:i') : null,
                    'shift_name' => $rawShift->name,
                ];
            }
        }

        // Jendela Waktu Buka Absen Pulang (Batas Jam Pulang Lebih Awal / Early Clock-out Restriction)
        $clockOutEarlyRestrictionEnabled = Setting::get('attendance_clock_out_early_restriction_enabled', '1') === '1';
        $clockOutEarlyToleranceMinutes = (int) Setting::get('attendance_clock_out_early_tolerance_minutes', 0);
        $activeShiftForOut = $todayAttendance?->shift ?: ($shiftToday ?: $currentEmployee?->shift);
        $clockOutWindowInfo = null;

        if (!$isSpecialTeam && $activeShiftForOut && !empty($activeShiftForOut->end_time)) {
            $rawShiftOut = ($activeShiftForOut instanceof Shift) ? $activeShiftForOut : Shift::find($activeShiftForOut->id ?? null);
            if ($rawShiftOut) {
                $clockOutWindow = AttendanceCalculatorService::isClockOutWindowOpen(
                    $activeBaseDate,
                    $rawShiftOut,
                    $now,
                    $clockOutEarlyToleranceMinutes,
                    $clockOutEarlyRestrictionEnabled
                );

                $clockOutWindowInfo = [
                    'enabled' => $clockOutEarlyRestrictionEnabled,
                    'early_tolerance_minutes' => $clockOutEarlyToleranceMinutes,
                    'is_restricted' => $clockOutWindow['is_restricted'],
                    'is_open' => $clockOutWindow['is_open'],
                    'earliest_time' => $clockOutWindow['earliest_time'] ? $clockOutWindow['earliest_time']->format('H:i') : null,
                    'earliest_full_label' => $clockOutWindow['earliest_time'] ? $clockOutWindow['earliest_time']->format('H:i') . ' WIB' : null,
                    'minutes_until_open' => $clockOutWindow['minutes_until_open'],
                    'shift_start' => $clockOutWindow['shift_start'] ? $clockOutWindow['shift_start']->format('H:i') : null,
                    'shift_end' => $clockOutWindow['shift_end'] ? $clockOutWindow['shift_end']->format('H:i') : null,
                    'shift_name' => $rawShiftOut->name,
                ];
            }
        }

        // Informasi Batas Waktu Terakhir Absen Pulang (Deadline Checkout)
        if ($isSpecialTeam && $specialTeam) {
            $activeCheckoutDeadline = AttendanceCalculatorService::resolveSpecialCheckoutDeadline($activeBaseDate, $specialTeam);
        } else {
            $effectiveShiftForDeadline = $todayAttendance?->shift ?: ($shiftToday ?: $currentEmployee?->shift);
            $activeCheckoutDeadline = AttendanceCalculatorService::resolveCheckoutDeadlineForShift($activeBaseDate, $effectiveShiftForDeadline);
        }
        $checkoutDeadlineInfo = [
            'mode' => Setting::get('attendance_checkout_deadline_mode', 'shift_relative'),
            'deadline_hours' => max(1, (int) Setting::get('attendance_checkout_deadline_hours', 4)),
            'deadline_formatted' => $activeCheckoutDeadline->format('H:i'),
            'deadline_full_label' => $activeCheckoutDeadline->format('Y-m-d') !== $now->format('Y-m-d')
                ? $activeCheckoutDeadline->translatedFormat('d M Y, H:i') . ' WIB (Lintas Hari)'
                : $activeCheckoutDeadline->format('H:i') . ' WIB',
            'is_cross_midnight_session' => $isCrossMidnightSession,
            'session_date_label' => $isCrossMidnightSession
                ? Carbon::parse($activeBaseDate)->translatedFormat('d M Y')
                : null,
        ];

        return [
            'todayDateStr' => $now->translatedFormat('l, d F Y'),
            'todayIso' => $today,
            'activeBaseDate' => $activeBaseDate,
            'isCrossMidnightSession' => $isCrossMidnightSession,
            'clockInWindowInfo' => $clockInWindowInfo,
            'clockOutWindowInfo' => $clockOutWindowInfo,
            'checkoutDeadlineInfo' => $checkoutDeadlineInfo,
            'isSpecialTeam' => $isSpecialTeam,
            'specialTeam' => $specialTeam ? [
                'id' => $specialTeam->id,
                'name' => $specialTeam->name,
                'code' => $specialTeam->code,
                'start_time' => $specialTeam->start_time,
                'end_time' => $specialTeam->end_time,
                'tolerance_minutes' => (int) $specialTeam->tolerance_minutes,
                'without_radius' => (bool) $specialTeam->without_radius,
                'late_deduction_amount' => (float) $specialTeam->late_deduction_amount,
                'no_out_deduction_amount' => (float) $specialTeam->no_out_deduction_amount,
            ] : null,
            'specialTeamMember' => $specialTeamMember ? [
                'role' => $specialTeamMember->role,
                'is_leader' => (bool) $specialTeamMember->is_leader,
            ] : null,
            'currentEmployee' => $currentEmployee,
            'allEmployees' => $allEmployees,
            'allShifts' => $allShifts,
            'todaySchedule' => $todaySchedule ? [
                'id'       => $todaySchedule->id,
                'status'   => $todaySchedule->status,
                'notes'    => $todaySchedule->notes,
                'shift_id' => $todaySchedule->shift_id,
                'is_off'   => (bool) ($isDayOff ?? false),
            ] : null,
            'shiftToday' => $shiftToday ? [
                'id'                => $shiftToday->id,
                'name'              => $shiftToday->name,
                'start_time'        => substr($shiftToday->start_time ?? '08:00', 0, 5),
                'end_time'          => substr($shiftToday->end_time ?? '17:00', 0, 5),
                'formatted_time'    => $shiftToday->formatted_time ?? (substr($shiftToday->start_time ?? '08:00', 0, 5) . ' - ' . substr($shiftToday->end_time ?? '17:00', 0, 5) . ' WIB'),
                'tolerance_minutes' => (int) ($shiftToday->tolerance_minutes ?? 15),
                'color'             => $shiftToday->color ?? 'blue',
                'duration_text'     => $shiftToday->duration_text ?? null,
            ] : null,
            'isDayOff' => (bool) ($isDayOff ?? false),
            'dayOffReason' => $dayOffReason ?? null,
            'todayAttendance' => $todayAttendance,
            'officeLocation' => $officeLocation,
            'officeLocations' => $officeLocations ?? ($officeLocation ? [$officeLocation] : []),
            'attendanceSummary' => [
                'total_employees' => $totalEmployees,
                'present_today' => $presentToday,
                'late_today' => $lateToday,
                'completed_today' => $completedToday,
            ],
        ];
    }

    /**
     * Halaman Menu Dashboard Realtime
     */
    public function realtime(Request $request)
    {
        $user = auth()->user();

        // Hak akses view dashboard realtime
        if ($user && !$user->hasRole('admin') && !$user->hasRole('super admin') && $user->role !== 'admin' && $user->role !== 'super admin') {
            if (!$user->can('menu_dashboard_realtime') && !$user->can('dashboard_card_realtime')) {
                abort(403, 'Anda tidak memiliki hak akses untuk membuka Dashboard Realtime.');
            }
        }

        $canViewAllAreas = $user && (
            $user->hasRole('admin') || 
            $user->role === 'admin' || 
            $user->hasRole('super admin') || 
            $user->role === 'super admin' || 
            $user->can('dashboard_view_all') || 
            $user->can('customers_all_view_all')
        );

        $userAccessibleAreaIds = $user ? $user->getAccessibleAreaIds() : [];

        if ($canViewAllAreas) {
            $availableAreas = Area::orderBy('name')->get(['id', 'name', 'address', 'radius_meters']);
        } else {
            $availableAreas = Area::whereIn('id', $userAccessibleAreaIds)->orderBy('name')->get(['id', 'name', 'address', 'radius_meters']);
        }

        $selectedAreaId = 'all';
        if ($request->filled('area_id')) {
            $reqArea = $request->input('area_id');
            if ($reqArea === 'all') {
                $selectedAreaId = 'all';
            } else {
                $reqAreaId = (int) $reqArea;
                if ($canViewAllAreas || in_array($reqAreaId, $userAccessibleAreaIds)) {
                    $selectedAreaId = $reqAreaId;
                } else {
                    $selectedAreaId = $canViewAllAreas ? 'all' : (count($userAccessibleAreaIds) > 0 ? $userAccessibleAreaIds[0] : 'all');
                }
            }
        } elseif (!$canViewAllAreas && count($userAccessibleAreaIds) === 1) {
            $selectedAreaId = $userAccessibleAreaIds[0];
        }

        $selectedNasId = $request->input('nas_id', 'all');
        $selectedPeriod = $request->input('period', 'today');
        $selectedService = $request->input('service', 'all');
        $selectedStatus = $request->input('status', 'all');
        $searchQuery = (string) $request->input('search', '');

        // List NAS Router MikroTik yang tersedia
        $availableNas = [];
        try {
            if (class_exists(Nas::class)) {
                $allowedNasIds = app(RouterCapacityService::class)->nasIdsForScope($selectedAreaId, $canViewAllAreas, $userAccessibleAreaIds);
                $availableNas = Nas::when($allowedNasIds !== null, fn ($q) => $q->whereIn('id', $allowedNasIds))->orderBy('shortname')->get(['id', 'shortname', 'nasname', 'type']);
            }
        } catch (\Throwable $e) {}

        $realtimeStats = $this->getRealtimeData(
            $user,
            $selectedAreaId,
            $selectedNasId,
            $selectedPeriod,
            $selectedService,
            $selectedStatus,
            $searchQuery
        );

        return Inertia::render('DashboardRealtime', [
            'realtimeStats'   => $realtimeStats,
            'availableAreas'  => $availableAreas,
            'availableNas'    => $availableNas,
            'selectedAreaId'  => $selectedAreaId,
            'selectedNasId'   => $selectedNasId,
            'selectedPeriod'  => $selectedPeriod,
            'selectedService' => $selectedService,
            'selectedStatus'  => $selectedStatus,
            'searchQuery'     => $searchQuery,
            'nasStats'        => ['total_nas' => max(1, count($availableNas))],
        ]);
    }

    /**
     * API Polling data realtime untuk AJAX / live poll
     */
    public function realtimeApi(Request $request)
    {
        $user = auth()->user();
        $selectedAreaId = $request->input('area_id', 'all');
        $selectedNasId = $request->input('nas_id', 'all');
        $selectedPeriod = $request->input('period', 'today');
        $selectedService = $request->input('service', 'all');
        $selectedStatus = $request->input('status', 'all');
        $searchQuery = (string) $request->input('search', '');
        $forceRefresh = $request->boolean('force') || $request->has('_refresh');

        $stats = $this->getRealtimeData(
            $user,
            $selectedAreaId,
            $selectedNasId,
            $selectedPeriod,
            $selectedService,
            $selectedStatus,
            $searchQuery,
            $forceRefresh
        );

        return response()->json($request->boolean('summary') ? self::realtimeWidgetSummary($stats) : $stats);
    }

    /** Keep the dashboard card small; the dedicated realtime page uses the full dataset. */
    public static function realtimeWidgetSummary(array $stats): array
    {
        return array_intersect_key($stats, array_flip([
            'real_online', 'max_capacity', 'capacity_source', 'capacity_cpu_load', 'capacity_devices',
            'online_voucher', 'online_billing', 'pending_count', 'expired_voucher_count',
            'expired_vouchers', 'unpaid_count', 'isolir_count', 'unpaid_customers', 'isolir_customers',
        ]));
    }

    /**
     * Pencarian Cepat Nama Pelanggan beserta Alamat Lengkap & Foto Rumah (Tampil di Dashboard untuk Semua User)
     */
    public function searchCustomer(Request $request)
    {
        $query = trim((string) $request->input('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json([
                'success' => true,
                'count' => 0,
                'customers' => [],
            ]);
        }

        $user = auth()->user();
        $areaId = $request->input('area_id', 'all');

        $customerQuery = Customer::query()
            ->with([
                'package:id,name,price,speed_mbps',
                'areaModel:id,name',
                'surveys' => fn($q) => $q->latest()->select('id', 'customer_id', 'odp_id', 'photos', 'survey_date', 'notes')->with('odp:id,name'),
                'ont' => fn($q) => $q->select('id', 'customer_id', 'odp_id', 'port_number', 'photo_odp', 'photo_installation', 'photo_ont', 'photo_customer', 'photo_redaman')->with('odp:id,name'),
            ]);

        $canViewAllAreas = $user && (
            (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super admin'))) || 
            $user->role === 'admin' || 
            $user->role === 'super admin' || 
            (method_exists($user, 'can') && ($user->can('dashboard_view_all') || $user->can('customers_all_view_all')))
        );

        $userAccessibleAreaIds = ($user && method_exists($user, 'getAccessibleAreaIds')) ? $user->getAccessibleAreaIds() : [];

        if (!$canViewAllAreas && count($userAccessibleAreaIds) > 0) {
            $customerQuery->whereIn('area_id', $userAccessibleAreaIds);
        }

        if (is_numeric($areaId) && (int) $areaId > 0) {
            $customerQuery->where('area_id', (int) $areaId);
        }

        // Pencarian multi-kolom cerdas: prioritas nama pelanggan, didukung juga ID pelanggan, alamat, dan nomor telepon
        $customerQuery->where(function ($sub) use ($query) {
            $sub->where('name', 'like', "%{$query}%")
                ->orWhere('customer_code', 'like', "%{$query}%")
                ->orWhere('address', 'like', "%{$query}%")
                ->orWhere('phone', 'like', "%{$query}%");
        });

        $customers = $customerQuery
            ->orderByRaw("CASE 
                WHEN name LIKE ? THEN 1 
                WHEN name LIKE ? THEN 2 
                WHEN customer_code LIKE ? THEN 3 
                ELSE 4 
            END", ["{$query}%", "%{$query}%", "%{$query}%"])
            ->limit(24)
            ->get();

        $results = $customers->map(function ($cust) {
            $housePhotoUrl = null;
            $housePhotoSource = null;
            $allPhotos = [];

            // 0. Ekstraksi langsung dari profil pelanggan (house_photo)
            if (!empty($cust->house_photo)) {
                $clean = ltrim($cust->house_photo, '/');
                $housePhotoUrl = \Illuminate\Support\Str::startsWith($clean, ['http://', 'https://']) ? $clean : asset('storage/' . $clean);
                $housePhotoSource = 'Foto Rumah Pelanggan';
                $allPhotos[] = ['type' => 'house', 'label' => 'Foto Rumah Pelanggan', 'url' => $housePhotoUrl];
            }

            // 1. Ekstraksi dari dokumentasi survey (label 'Foto Rumah' atau foto survey)
            if ($cust->surveys) {
                foreach ($cust->surveys as $survey) {
                    if (is_array($survey->photos)) {
                        foreach ($survey->photos as $p) {
                            $label = is_array($p) ? ($p['label'] ?? '') : '';
                            $path = is_array($p) ? ($p['path'] ?? '') : (is_string($p) ? $p : '');
                            if (!empty($path)) {
                                $cleanPath = ltrim($path, '/');
                                $fullUrl = \Illuminate\Support\Str::startsWith($cleanPath, ['http://', 'https://']) 
                                    ? $cleanPath 
                                    : asset('storage/' . $cleanPath);
                                
                                $photoLabel = $label ?: 'Foto Survey Lokasi';
                                $allPhotos[] = [
                                    'type' => 'survey',
                                    'label' => $photoLabel,
                                    'url' => $fullUrl,
                                ];

                                if (!$housePhotoUrl && stripos($photoLabel, 'rumah') !== false) {
                                    $housePhotoUrl = $fullUrl;
                                    $housePhotoSource = $photoLabel;
                                }
                            }
                        }
                    }
                }
            }

            // 2. Ekstraksi dari dokumentasi instalasi ONT pelanggan
            if ($cust->ont) {
                if (!empty($cust->ont->photo_installation)) {
                    $clean = ltrim($cust->ont->photo_installation, '/');
                    $url = \Illuminate\Support\Str::startsWith($clean, ['http://', 'https://']) ? $clean : asset('storage/' . $clean);
                    $allPhotos[] = ['type' => 'installation', 'label' => 'Foto Instalasi Rumah', 'url' => $url];
                    if (!$housePhotoUrl) {
                        $housePhotoUrl = $url;
                        $housePhotoSource = 'Foto Instalasi Rumah';
                    }
                }
                if (!empty($cust->ont->photo_customer)) {
                    $clean = ltrim($cust->ont->photo_customer, '/');
                    $url = \Illuminate\Support\Str::startsWith($clean, ['http://', 'https://']) ? $clean : asset('storage/' . $clean);
                    $allPhotos[] = ['type' => 'customer', 'label' => 'Foto Pelanggan & Rumah', 'url' => $url];
                    if (!$housePhotoUrl) {
                        $housePhotoUrl = $url;
                        $housePhotoSource = 'Foto Pelanggan & Rumah';
                    }
                }
                if (!empty($cust->ont->photo_ont)) {
                    $clean = ltrim($cust->ont->photo_ont, '/');
                    $url = \Illuminate\Support\Str::startsWith($clean, ['http://', 'https://']) ? $clean : asset('storage/' . $clean);
                    $allPhotos[] = ['type' => 'ont', 'label' => 'Foto Posisi ONT', 'url' => $url];
                    if (!$housePhotoUrl) {
                        $housePhotoUrl = $url;
                        $housePhotoSource = 'Foto Posisi ONT';
                    }
                }
                if (!empty($cust->ont->photo_odp)) {
                    $clean = ltrim($cust->ont->photo_odp, '/');
                    $url = \Illuminate\Support\Str::startsWith($clean, ['http://', 'https://']) ? $clean : asset('storage/' . $clean);
                    $allPhotos[] = ['type' => 'odp', 'label' => 'Foto ODP / Port', 'url' => $url];
                }
            }

            // 3. Fallback jika tidak ada label eksplisit 'rumah', pakai foto dokumentasi survey pertama
            if (!$housePhotoUrl && count($allPhotos) > 0) {
                $housePhotoUrl = $allPhotos[0]['url'];
                $housePhotoSource = $allPhotos[0]['label'];
            }

            // 4. Foto KTP / Identitas jika ada
            $identityPhotoUrl = null;
            if (!empty($cust->identity_photo)) {
                $clean = ltrim($cust->identity_photo, '/');
                $identityPhotoUrl = \Illuminate\Support\Str::startsWith($clean, ['http://', 'https://']) ? $clean : asset('storage/' . $clean);
                $allPhotos[] = ['type' => 'identity', 'label' => 'Foto KTP / Identitas', 'url' => $identityPhotoUrl];
            }

            // URL Navigasi Google Maps
            $mapsUrl = null;
            if ($cust->latitude && $cust->longitude) {
                $mapsUrl = "https://www.google.com/maps?q={$cust->latitude},{$cust->longitude}";
            } elseif (!empty($cust->address)) {
                $mapsUrl = "https://www.google.com/maps/search/?api=1&query=" . urlencode($cust->address);
            }

            // Format nomor WhatsApp internasional (62xxx)
            $waNumber = preg_replace('/[^0-9]/', '', (string)$cust->phone);
            if (\Illuminate\Support\Str::startsWith($waNumber, '0')) {
                $waNumber = '62' . substr($waNumber, 1);
            }

            return [
                'id' => $cust->id,
                'customer_code' => $cust->customer_code,
                'name' => $cust->name,
                'phone' => $cust->phone,
                'wa_url' => $waNumber ? "https://wa.me/{$waNumber}" : null,
                'address' => $cust->address ?: 'Alamat belum diisi',
                'area_name' => $cust->areaModel?->name ?? $cust->area ?? '-',
                'package_name' => $cust->package?->name ?? '-',
                'package_price' => (float) ($cust->package?->price ?? $cust->base_amount ?? 0),
                'status' => $cust->status,
                'service_status' => $cust->service_status ?? 'active',
                'house_photo_url' => $housePhotoUrl,
                'house_photo_source' => $housePhotoSource,
                'identity_photo_url' => $identityPhotoUrl,
                'all_photos' => $allPhotos,
                'latitude' => $cust->latitude,
                'longitude' => $cust->longitude,
                'maps_url' => $mapsUrl,
                'odp_name' => $cust->ont?->odp?->name ?? ($cust->surveys?->first()?->odp?->name ?? null),
                'port_number' => $cust->ont?->port_number ?? null,
                'registration_date' => $cust->registration_date ? \Carbon\Carbon::parse($cust->registration_date)->translatedFormat('d M Y') : null,
                'activation_date' => $cust->activation_date ? \Carbon\Carbon::parse($cust->activation_date)->translatedFormat('d M Y') : null,
            ];
        });

        return response()->json([
            'success' => true,
            'count' => $results->count(),
            'customers' => $results,
        ]);
    }

    /**
     * Helper komprehensif perhitungan statistik realtime, trafik internet, UP/DOWN lengkap,
     * PPPoE & Hotspot, isi saldo & penjualan voucher hari ini, serta deteksi gangguan cerdas.
     */
    public function getRealtimeData(
        ?User $user = null,
        $areaId = 'all',
        $nasId = 'all',
        $period = 'today',
        $service = 'all',
        $statusFilter = 'all',
        string $search = '',
        bool $forceRefresh = false
    ): array {
        $user = $user ?? auth()->user();
        $cacheKey = 'realtime_dash_' . md5(json_encode([
            $user?->id,
            $areaId,
            $nasId,
            $period,
            $service,
            $statusFilter,
            $search
        ]));

        if ($forceRefresh) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        }

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 15, function () use ($user, $areaId, $nasId, $period, $service, $statusFilter, $search) {
            Carbon::setLocale('id');

        $canViewAllAreas = $user && (
            $user->hasRole('admin') || 
            $user->role === 'admin' || 
            $user->hasRole('super admin') || 
            $user->role === 'super admin' || 
            $user->can('dashboard_view_all') || 
            $user->can('customers_all_view_all')
        );

        $userAccessibleAreaIds = $user ? $user->getAccessibleAreaIds() : [];

        // Scope filter helper untuk tabel dengan kolom area_id (mendukung filter area spesifik maupun Router NAS spesifik)
        $applyAreaScope = function ($query, $tablePrefix = '') use ($areaId, $nasId, $canViewAllAreas, $userAccessibleAreaIds) {
            $col = $tablePrefix ? "{$tablePrefix}.area_id" : 'area_id';
            if (!$canViewAllAreas) $query->whereIn($col, $userAccessibleAreaIds);
            if (is_numeric($areaId)) {
                $query->where($col, (int) $areaId);
            } elseif (is_numeric($nasId)) {
                $nasAreaIds = Router::where('nas_id', (int) $nasId)->whereNotNull('area_id')->pluck('area_id')->all();
                if (!empty($nasAreaIds)) {
                    $query->whereIn($col, $nasAreaIds);
                }
            }
            return $query;
        };

        // Hitung batas periode waktu (Periode: Hari Ini, 24 Jam Terakhir, 7 Hari Terakhir, Bulan Ini)
        $periodStart = match ($period) {
            '24h' => now()->subHours(24),
            '7d'  => now()->subDays(7)->startOfDay(),
            '30d' => now()->startOfMonth(),
            default => today()->startOfDay(),
        };
        $periodLabel = match ($period) {
            '24h' => '24 Jam Terakhir',
            '7d'  => '7 Hari Terakhir',
            '30d' => 'Bulan Ini',
            default => 'Hari Ini',
        };

        // ── 0. Pengukuran Trafik Jaringan Internet 100% Real (RouterOS API / RADIUS) ──
        $trafficService = app(RouterTrafficService::class);
        $allowedNasIds = app(RouterCapacityService::class)->nasIdsForScope($areaId, $canViewAllAreas, $userAccessibleAreaIds);
        $realTraffic = $trafficService->getRealTraffic($nasId, $allowedNasIds);

        // ── 1. Ambil Sesi RADIUS Online & Disconnect Terakhir ───────────────────────
        $onlineLookup = [];
        $lastDisconnectLookup = [];
        $scopedNas = Nas::when($allowedNasIds !== null, fn ($q) => $q->whereIn('id', $allowedNasIds))
            ->when(is_numeric($nasId), fn ($q) => $q->where('id', (int) $nasId))
            ->when(!is_numeric($nasId) && !in_array($nasId, [null, '', 'all'], true), fn ($q) => $q->whereRaw('1 = 0'))->get();
        $nasAddresses = $scopedNas->flatMap(fn ($nas) => $nas->accountingAddresses())->unique()->values()->all();
        $shouldFilterByNasIp = ($allowedNasIds !== null || is_numeric($nasId)) && !empty($nasAddresses);

        try {
            if (class_exists(RadAcct::class)) {
                $radQuery = RadAcct::online()->orderByDesc('acctstarttime');
                if ($shouldFilterByNasIp) {
                    $radQuery->whereIn('nasipaddress', $nasAddresses);
                }
                $radOnlineRows = $radQuery->get([
                    'radacctid', 'username', 'framedipaddress', 'callingstationid',
                    'nasipaddress', 'acctstarttime', 'acctupdatetime', 'acctsessiontime',
                    'acctinputoctets', 'acctoutputoctets'
                ]);

                foreach ($radOnlineRows as $rs) {
                    $rawUser = trim((string) $rs->username);
                    if ($rawUser === '') continue;
                    $k = mb_strtolower($rawUser);
                    $kNoRealm = explode('@', $k)[0];
                    if (!isset($onlineLookup[$k])) {
                        $onlineLookup[$k] = $rs;
                    }
                    if (!isset($onlineLookup[$kNoRealm])) {
                        $onlineLookup[$kNoRealm] = $rs;
                    }
                    if (!empty($rs->callingstationid)) {
                        $cleanMac = mb_strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $rs->callingstationid));
                        if ($cleanMac && !isset($onlineLookup['mac_' . $cleanMac])) {
                            $onlineLookup['mac_' . $cleanMac] = $rs;
                        }
                    }
                }

                // Sesi disconnect terakhir per username
                $lastDisconnectQuery = RadAcct::whereNotNull('acctstoptime');
                if ($shouldFilterByNasIp) {
                    $lastDisconnectQuery->whereIn('nasipaddress', $nasAddresses);
                }
                $lastDisconnectRows = $lastDisconnectQuery
                    ->orderByDesc('acctstoptime')
                    ->limit(5000)
                    ->get(['username', 'acctstoptime', 'callingstationid', 'framedipaddress', 'acctterminatecause', 'acctsessiontime', 'acctinputoctets', 'acctoutputoctets']);

                foreach ($lastDisconnectRows as $ld) {
                    $rawUser = trim((string) $ld->username);
                    if ($rawUser === '') continue;
                    $k = mb_strtolower($rawUser);
                    $kNoRealm = explode('@', $k)[0];
                    if (!isset($lastDisconnectLookup[$k])) {
                        $lastDisconnectLookup[$k] = $ld;
                    }
                    if (!isset($lastDisconnectLookup[$kNoRealm])) {
                        $lastDisconnectLookup[$kNoRealm] = $ld;
                    }
                    if (!empty($ld->callingstationid)) {
                        $cleanMac = mb_strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $ld->callingstationid));
                        if ($cleanMac && !isset($lastDisconnectLookup['mac_' . $cleanMac])) {
                            $lastDisconnectLookup['mac_' . $cleanMac] = $ld;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {}

        $activePppLower = array_map(fn($u) => mb_strtolower(trim((string) $u)), $realTraffic['active_ppp_users'] ?? []);
        $activeHotspotLower = array_map(fn($u) => mb_strtolower(trim((string) $u)), $realTraffic['active_hotspot_users'] ?? []);
        $allActiveRouterUsersLower = array_unique(array_merge($activePppLower, $activeHotspotLower));

        // ── 2. Data Pelanggan PPPoE / Member Hotspot & Status UP/DOWN Lengkap (100% Real) ──
        $custBase = Customer::query()
            ->whereNotNull('package_id')
            ->with(['areaModel', 'ont.odp', 'package']);
        $applyAreaScope($custBase);

        if (!empty($search)) {
            $custBase->where(function ($sub) use ($search) {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhereHas('ont', function ($oq) use ($search) {
                        $oq->where('pppoe_user', 'like', "%{$search}%")
                           ->orWhere('hotspot_user', 'like', "%{$search}%")
                           ->orWhere('mac_address', 'like', "%{$search}%");
                    });
            });
        }

        // Monitoring realtime hanya untuk layanan yang masih berjalan atau
        // sedang diisolir (memiliki ONT dan bukan paket voucher). Pelanggan booking,
        // survey, instalasi, terminated, maupun canceled adalah arsip proses layanan
        // dan tidak boleh tampil sebagai koneksi DOWN.
        $rawCustomers = (clone $custBase)
            ->whereIn('status', ['active', 'suspended'])
            ->whereDoesntHave('package', fn ($q) => $q->where('access_mode', 'voucher'))
            ->whereHas('ont')
            ->get();

        $pppoeItems = [];
        $pppoeOnlineCount = 0;
        $pppoeDownCount = 0;
        $pppoeIsolirCount = 0;

        foreach ($rawCustomers as $c) {
            $modeRaw = mb_strtolower((string) ($c->package?->access_mode ?? $c->ont?->access_mode ?? 'pppoe'));
            $isMemberHotspot = str_contains($modeRaw, 'hotspot');
            $primaryUser = $isMemberHotspot
                ? ($c->ont?->hotspot_user ?: $c->ont?->pppoe_user ?: $c->customer_code)
                : ($c->ont?->pppoe_user ?: $c->ont?->hotspot_user ?: $c->customer_code);

            $candidates = array_values(array_unique(array_filter([
                $primaryUser,
                $c->ont?->pppoe_user,
                $c->ont?->hotspot_user,
                $c->customer_code,
            ])));

            $s = null;
            $matchedRouterOnline = false;
            foreach ($candidates as $cand) {
                $candKey = mb_strtolower(trim((string) $cand));
                $candNoRealm = explode('@', $candKey)[0];
                if (isset($onlineLookup[$candKey])) {
                    $s = $onlineLookup[$candKey];
                    break;
                }
                if (isset($onlineLookup[$candNoRealm])) {
                    $s = $onlineLookup[$candNoRealm];
                    break;
                }
                if (in_array($candKey, $allActiveRouterUsersLower, true) || in_array($candNoRealm, $allActiveRouterUsersLower, true)) {
                    $matchedRouterOnline = true;
                }
            }

            if (!$s && !empty($c->ont?->mac_address)) {
                $cleanMac = mb_strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $c->ont->mac_address));
                if ($cleanMac && isset($onlineLookup['mac_' . $cleanMac])) {
                    $s = $onlineLookup['mac_' . $cleanMac];
                }
            }

            $isOnline = !is_null($s) || $matchedRouterOnline;

            $last = null;
            foreach ($candidates as $cand) {
                $candKey = mb_strtolower(trim((string) $cand));
                $candNoRealm = explode('@', $candKey)[0];
                if (isset($lastDisconnectLookup[$candKey])) {
                    $last = $lastDisconnectLookup[$candKey];
                    break;
                }
                if (isset($lastDisconnectLookup[$candNoRealm])) {
                    $last = $lastDisconnectLookup[$candNoRealm];
                    break;
                }
            }
            if (!$last && !empty($c->ont?->mac_address)) {
                $cleanMac = mb_strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $c->ont->mac_address));
                if ($cleanMac && isset($lastDisconnectLookup['mac_' . $cleanMac])) {
                    $last = $lastDisconnectLookup['mac_' . $cleanMac];
                }
            }

            $isIsolir = in_array($c->status, ['suspended']) || $c->service_status === 'isolir';

            if ($isIsolir) {
                $statusKey = 'isolir';
                $pppoeIsolirCount++;
            } elseif ($isOnline) {
                $statusKey = 'up';
                $pppoeOnlineCount++;
            } else {
                $statusKey = 'down';
                $pppoeDownCount++;
            }

            // Waktu Lengkap WIB dan Waktu Relatif (Hanya gunakan waktu sesi RADIUS asli, jangan gunakan updated_at edit profil sebagai waktu putus!)
            $hasRealSessionTime = $isOnline ? !empty($s?->acctstarttime) : !empty($last?->acctstoptime);
            if ($isOnline) {
                $eventTime = $s?->acctstarttime
                    ? Carbon::parse($s->acctstarttime)
                    : Carbon::parse($c->activation_date ?? $c->created_at);
                $fullTimeStr = $s?->acctstarttime
                    ? $eventTime->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB'
                    : 'Sesi Aktif (' . ($c->activation_date ? Carbon::parse($c->activation_date)->timezone('Asia/Jakarta')->translatedFormat('d M Y') : 'Live') . ')';
                $timeAgoStr = $s?->acctstarttime
                    ? 'Aktif ' . $eventTime->diffForHumans(null, true)
                    : 'Sedang Online (Live Router)';
            } elseif ($last?->acctstoptime) {
                $eventTime = Carbon::parse($last->acctstoptime);
                $fullTimeStr = $eventTime->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB';
                $timeAgoStr = 'Down ' . $eventTime->diffForHumans();
            } else {
                $fallbackDate = $c->activation_date ? Carbon::parse($c->activation_date)->startOfDay() : Carbon::parse($c->created_at ?? '2026-01-01');
                $eventTime = $fallbackDate;
                $fullTimeStr = $c->activation_date
                    ? 'Aktivasi: ' . Carbon::parse($c->activation_date)->timezone('Asia/Jakarta')->translatedFormat('d M Y')
                    : 'Belum Tercatat Sesi';
                $timeAgoStr = 'Belum ada log disconnect RADIUS';
            }

            // Keterangan Penyebab Disconnect (Up/Down/Isolir)
            $cause = $last?->acctterminatecause ?? null;
            if ($isIsolir && !$isOnline) {
                $causeDesc = 'Layanan Diisolir (Suspended)';
            } elseif ($isOnline) {
                $causeDesc = 'Koneksi Normal (Sesi Aktif)';
            } else {
                if ($cause === 'User-Request') {
                    $causeDesc = 'Klien Memutuskan Koneksi (User-Request)';
                } elseif ($cause === 'Lost-Carrier') {
                    $causeDesc = 'Kabel Fiber Putus / ONT Padam (Lost-Carrier)';
                } elseif ($cause === 'Session-Timeout') {
                    $causeDesc = 'Batas Waktu Sesi Habis (Session-Timeout)';
                } elseif ($cause === 'Admin-Reset') {
                    $causeDesc = 'Direset Admin / Sistem (Admin-Reset)';
                } elseif ($cause === 'NAS-Request') {
                    $causeDesc = 'Permintaan Router NAS (NAS-Request)';
                } elseif ($cause === 'Port-Error') {
                    $causeDesc = 'Gangguan Port / Fisik (Port-Error)';
                } elseif ($last?->acctstoptime) {
                    $causeDesc = 'Koneksi Terputus (' . ($cause ?: 'Offline') . ')';
                } else {
                    $causeDesc = 'Belum Terhubung / Offline';
                }
            }

            // Nomor telepon & Link WhatsApp Follow-up Cerdas
            $phoneClean = preg_replace('/[^0-9]/', '', (string) $c->phone);
            if (str_starts_with($phoneClean, '0')) {
                $phoneClean = '62' . substr($phoneClean, 1);
            }
            $waStatusText = $isOnline
                ? "aktif normal"
                : ($last?->acctstoptime
                    ? "terputus sejak {$eventTime->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s')} WIB"
                    : "sedang tidak terhubung (offline)");
            $waMsg = rawurlencode("Halo Bpk/Ibu {$c->name} ({$c->customer_code}), kami mendeteksi koneksi internet Anda {$waStatusText}. Apakah membutuhkan bantuan teknisi?");
            $waUrl = !empty($phoneClean) ? "https://wa.me/{$phoneClean}?text={$waMsg}" : null;

            $pppoeItems[] = [
                'id'               => $c->id,
                'service_type'     => 'pppoe',
                'access_label'     => $isMemberHotspot ? 'HOTSPOT' : 'PPPOE',
                'customer_code'    => $c->customer_code,
                'name'             => $c->name,
                'phone'            => $c->phone ?? '-',
                'username'         => $primaryUser,
                'area_name'        => $c->areaModel?->name ?? 'Default Area',
                'odp_name'         => $c->ont?->odp?->name ?? 'Belum Ada ODP',
                'ip_address'       => $s?->framedipaddress ?? $last?->framedipaddress ?? '-',
                'mac_address'      => $s?->callingstationid ?? $last?->callingstationid ?? $c->ont?->mac_address ?? '-',
                'status'           => $statusKey,
                'has_real_event'   => $hasRealSessionTime,
                'exact_timestamp'  => $eventTime->toIso8601String(),
                'full_time'        => $fullTimeStr,
                'time_ago'         => $timeAgoStr,
                'disconnect_cause' => $causeDesc,
                'package_name'     => $c->package?->name ?? 'Paket Reguler',
                'whatsapp_url'     => $waUrl,
            ];
        }

        usort($pppoeItems, function ($a, $b) {
            $realA = !empty($a['has_real_event']) ? 1 : 0;
            $realB = !empty($b['has_real_event']) ? 1 : 0;
            if ($realA !== $realB) {
                return $realB <=> $realA;
            }
            return strcmp($b['exact_timestamp'], $a['exact_timestamp']);
        });

        $pppoeTotal = count($pppoeItems);
        $pppoeUptimeRate = $pppoeTotal > 0 ? round(($pppoeOnlineCount / $pppoeTotal) * 100, 1) : 100;

        // ── 3. Data Hotspot & Voucher Terjual Hari Ini ──────────────────────────────
        $hotspotItems = [];
        $hotspotOnlineCount = 0;
        $hotspotDownCount = 0;
        $voucherAvailableCount = 0;
        $voucherSalesToday = 0;
        $voucherCountToday = 0;
        $voucherBreakdown = [];
        $recentVouchers = [];
        $expiredVoucherCount = 0;
        $expiredVouchersList = [];

        try {
            if (class_exists(Voucher::class)) {
                // Auto sinkronkan status voucher yang durasinya telah habis menjadi expired
                try {
                    \App\Http\Controllers\VoucherController::checkAndExpireVouchers();
                } catch (\Throwable $e) {}

                $voucherAvailableCount = Voucher::where('status', 'available')->count();
                $expiredVoucherCount = Voucher::where('status', 'expired')->count();

                $expiredVouchersList = Voucher::with(['profile', 'reseller.customer', 'reseller.user', 'customer.areaModel'])
                    ->where('status', 'expired')
                    ->orderByDesc('updated_at')
                    ->limit(50)
                    ->get()
                    ->map(fn($v) => [
                        'id'              => $v->id,
                        'code'            => $v->code,
                        'username'        => $v->username ?: $v->code,
                        'profile_name'    => $v->profile?->name ?? 'Hotspot Reguler',
                        'duration'        => $v->profile?->duration ?? '-',
                        'price'           => (float) ($v->profile?->price ?? 0),
                        'price_formatted' => 'Rp ' . number_format($v->profile?->price ?? 0, 0, ',', '.'),
                        'reseller_name'   => $v->reseller?->customer?->name ?? $v->reseller?->user?->name ?? $v->reseller?->name ?? 'Admin / Langsung',
                        'area_name'       => $v->customer?->areaModel?->name ?? 'Hotspot Area',
                        'is_free'         => (bool) ($v->is_free ?? false),
                        'used_at'         => $v->used_at ? Carbon::parse($v->used_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB' : '-',
                        'expired_at'      => Carbon::parse($v->updated_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
                        'time_ago'        => Carbon::parse($v->updated_at)->diffForHumans(),
                    ]);

                // Voucher yang digunakan / terjual sesuai periode
                $todayUsedVouchers = Voucher::with(['profile', 'reseller.user'])
                    ->where('status', 'used')
                    ->where('used_at', '>=', $periodStart)
                    ->get();

                $voucherCountToday = $todayUsedVouchers->count();
                $voucherSalesToday = (float) $todayUsedVouchers->sum(fn($v) => (float) ($v->profile?->price ?? 0));

                // Breakdown per profile HANYA untuk voucher yang benar-benar terjual hari ini (100% Real)
                $targetBreakdownVouchers = $todayUsedVouchers;

                $grouped = $targetBreakdownVouchers->groupBy(fn($v) => $v->profile?->name ?? 'Hotspot Reguler');
                foreach ($grouped as $profName => $groupItems) {
                    $itemPrice = (float) ($groupItems->first()->profile?->price ?? 0);
                    $subTotal = (float) $groupItems->sum(fn($v) => (float) ($v->profile?->price ?? 0));
                    $voucherBreakdown[] = [
                        'profile_name' => $profName,
                        'count'        => $groupItems->count(),
                        'price'        => $itemPrice,
                        'price_formatted' => 'Rp ' . number_format($itemPrice, 0, ',', '.'),
                        'subtotal'     => $subTotal,
                        'subtotal_formatted' => 'Rp ' . number_format($subTotal, 0, ',', '.'),
                    ];
                }

                // Ambil daftar sesi Hotspot terbaru (50 item)
                $sampleVouchers = Voucher::with(['profile', 'reseller.user'])
                    ->whereIn('status', ['used', 'expired'])
                    ->orderByDesc('used_at')
                    ->take(50)
                    ->get();

                foreach ($sampleVouchers as $v) {
                    $vUser = $v->username ?: $v->code;
                    $vUserKey = mb_strtolower(trim((string) $vUser));
                    $vSession = $onlineLookup[$vUserKey] ?? null;
                    $vLast = $lastDisconnectLookup[$vUserKey] ?? null;
                    $isVOnline = !is_null($vSession) || in_array($vUserKey, $activeHotspotLower, true);
                    if ($isVOnline) {
                        $vStatus = 'up';
                        $hotspotOnlineCount++;
                    } elseif ($v->status === 'expired') {
                        $vStatus = 'expired';
                        $hotspotDownCount++;
                    } else {
                        $vStatus = 'down';
                        $hotspotDownCount++;
                    }

                    $usedTime = $vSession?->acctstarttime
                        ? Carbon::parse($vSession->acctstarttime)
                        : ($vLast?->acctstoptime
                            ? Carbon::parse($vLast->acctstoptime)
                            : ($v->used_at ? Carbon::parse($v->used_at) : Carbon::parse($v->updated_at)));
                    $disconnectCause = $vStatus === 'up' ? 'Sesi Aktif' : ($vStatus === 'expired' ? 'Masa Aktif Habis (Expired)' : 'Masa Aktif Selesai / Offline');
                    $hotspotItems[] = [
                        'id'               => $v->id,
                        'service_type'     => 'hotspot',
                        'access_label'     => 'HOTSPOT',
                        'customer_code'    => $v->code,
                        'name'             => 'Hotspot: ' . $v->code,
                        'phone'            => '-',
                        'username'         => $vUser,
                        'area_name'        => 'Hotspot Area',
                        'odp_name'         => 'Access Point',
                        'ip_address'       => $vSession?->framedipaddress ?? $vLast?->framedipaddress ?? '-',
                        'mac_address'      => $vSession?->callingstationid ?? $vLast?->callingstationid ?? '-',
                        'status'           => $vStatus,
                        'has_real_event'   => true,
                        'exact_timestamp'  => $usedTime->toIso8601String(),
                        'full_time'        => $usedTime->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
                        'time_ago'         => $usedTime->diffForHumans(),
                        'disconnect_cause' => $disconnectCause,
                        'package_name'     => $v->profile?->name ?? 'Hotspot Reguler',
                        'price'            => (float) ($v->profile?->price ?? 0),
                        'price_formatted'  => 'Rp ' . number_format($v->profile?->price ?? 0, 0, ',', '.'),
                        'reseller_name'    => $v->reseller?->name ?? $v->reseller?->user?->name ?? 'Admin / Langsung',
                        'whatsapp_url'     => null,
                    ];

                    if (count($recentVouchers) < 15) {
                        $recentVouchers[] = [
                            'id'               => $v->id,
                            'code'             => $v->code,
                            'profile_name'     => $v->profile?->name ?? 'Hotspot Reguler',
                            'price'            => (float) ($v->profile?->price ?? 0),
                            'price_formatted'  => 'Rp ' . number_format($v->profile?->price ?? 0, 0, ',', '.'),
                            'full_time'        => $usedTime->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
                            'time_ago'         => $usedTime->diffForHumans(),
                            'reseller_name'    => $v->reseller?->name ?? $v->reseller?->user?->name ?? 'Admin / Langsung',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {}

        $hotspotTotal = $hotspotOnlineCount + $hotspotDownCount;
        $hotspotUptimeRate = $hotspotTotal > 0 ? round(($hotspotOnlineCount / $hotspotTotal) * 100, 1) : 100;

        // ── 4. Isi Saldo Reseller / Agen Hari Ini ─────────────────────────────────────
        $topupAmountToday = 0;
        $topupCountToday = 0;
        $topupTotalAll = 0;
        $recentTopups = [];

        try {
            if (class_exists(ResellerTransaction::class)) {
                $topupTodayQuery = ResellerTransaction::where('type', 'credit')->where('created_at', '>=', $periodStart);
                $topupAmountToday = (float) $topupTodayQuery->sum('amount');
                $topupCountToday = $topupTodayQuery->count();

                $topupTotalAll = (float) ResellerTransaction::where('type', 'credit')->sum('amount');

                $recentTx = ResellerTransaction::where('type', 'credit')
                    ->with(['reseller.user'])
                    ->orderByDesc('created_at')
                    ->take(6)
                    ->get();

                foreach ($recentTx as $tx) {
                    $tTime = Carbon::parse($tx->created_at);
                    $recentTopups[] = [
                        'id'               => $tx->id,
                        'reseller_name'    => $tx->reseller?->name ?? $tx->reseller?->user?->name ?? ('Mitra #' . $tx->reseller_id),
                        'amount'           => (float) $tx->amount,
                        'amount_formatted' => 'Rp ' . number_format($tx->amount, 0, ',', '.'),
                        'description'      => $tx->description ?: 'Top Up Saldo Mandiri / Payment Gateway',
                        'full_time'        => $tTime->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
                        'time_ago'         => $tTime->diffForHumans(),
                    ];
                }
            }
        } catch (\Throwable $e) {}

        // ── 6. Deteksi Cerdas Gangguan Massal (Smart Outage Detection) ────────────────
        $downClusters = [];
        $outageDetected = false;
        $outageSummary = '';

        // Hindari false alarm jika seluruh sistem / RADIUS belum memiliki sesi aktif sama sekali
        $isGlobalOutageOrNoRadius = ($pppoeTotal > 20 && $pppoeOnlineCount === 0);

        if (!$isGlobalOutageOrNoRadius) {
            $now = Carbon::now();
            // Hanya evaluasi pelanggan yang benar-benar memiliki sesi RADIUS terputus baru-baru ini (maksimal 2 jam terakhir) dengan ODP valid
            $recentDownPPPoE = array_filter($pppoeItems, function ($item) use ($now) {
                if ($item['status'] !== 'down' || empty($item['has_real_event'])) return false;
                $odp = $item['odp_name'] ?? '';
                if (empty($odp) || $odp === 'Belum Ada ODP' || $odp === 'ODP Default') return false;

                // Pastikan disconnect baru terjadi (dalam 2 jam terakhir)
                if (!empty($item['exact_timestamp'])) {
                    try {
                        $diffMinutes = $now->diffInMinutes(Carbon::parse($item['exact_timestamp']));
                        return $diffMinutes <= 120; // 2 jam terakhir
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
                return false;
            });

            // Kelompokkan pelanggan DOWN berdasarkan ODP
            $odpGroups = [];
            foreach ($recentDownPPPoE as $item) {
                $odpKey = $item['odp_name'];
                $odpGroups[$odpKey][] = $item;
            }

            foreach ($odpGroups as $odpName => $itemsInOdp) {
                // Periksa apakah ada minimal 2 pelanggan yang terputus bersamaan dalam selisih <= 30 menit
                if (count($itemsInOdp) >= 2) {
                    $timestamps = array_map(fn($it) => Carbon::parse($it['exact_timestamp'])->timestamp, $itemsInOdp);
                    sort($timestamps);
                    $hasSimultaneous = false;
                    for ($i = 0; $i < count($timestamps) - 1; $i++) {
                        if (($timestamps[$i + 1] - $timestamps[$i]) <= 1800) { // 30 menit
                            $hasSimultaneous = true;
                            break;
                        }
                    }

                    if ($hasSimultaneous) {
                        $custNames = array_map(fn($it) => $it['name'] . ' (' . $it['customer_code'] . ')', $itemsInOdp);
                        $outageDetected = true;
                        $downClusters[] = [
                            'target_type'    => 'ODP',
                            'target_name'    => $odpName,
                            'affected_count' => count($custNames),
                            'customers'      => $custNames,
                            'message'        => "Potensi putus jalur kabel dropcore/distribusi atau listrik padam di {$odpName}.",
                        ];
                    }
                }
            }

            if ($outageDetected) {
                $totalAffected = array_sum(array_column($downClusters, 'affected_count'));
                $odpListStr = implode(', ', array_column($downClusters, 'target_name'));
                $outageSummary = "⚠️ Terdeteksi {$totalAffected} pelanggan offline bersamaan pada ODP: {$odpListStr}. Segera periksa jalur distribusi.";
            }
        }

        // ── 7. Feed Aktivitas Koneksi UP & DOWN Terkini ──────────────────────────────
        $allEvents = array_merge($pppoeItems, $hotspotItems);
        // Prioritaskan sesi yang memiliki riwayat waktu RADIUS nyata (has_real_event = true), lalu urutkan waktu terbaru
        usort($allEvents, function ($a, $b) {
            $realA = !empty($a['has_real_event']) ? 1 : 0;
            $realB = !empty($b['has_real_event']) ? 1 : 0;
            if ($realA !== $realB) {
                return $realB <=> $realA;
            }
            return strcmp($b['exact_timestamp'], $a['exact_timestamp']);
        });

        // Filter penerapan Search & Service & Status jika ada parameter
        if (!empty($search)) {
            $qLower = mb_strtolower($search);
            $allEvents = array_values(array_filter($allEvents, function ($ev) use ($qLower) {
                return str_contains(mb_strtolower($ev['name']), $qLower) ||
                       str_contains(mb_strtolower($ev['customer_code']), $qLower) ||
                       str_contains(mb_strtolower($ev['username']), $qLower) ||
                       str_contains(mb_strtolower($ev['ip_address']), $qLower) ||
                       str_contains(mb_strtolower($ev['mac_address']), $qLower) ||
                       str_contains(mb_strtolower($ev['odp_name']), $qLower) ||
                       str_contains(mb_strtolower($ev['phone']), $qLower);
            }));
        }

        if ($service !== 'all') {
            $allEvents = array_values(array_filter($allEvents, fn($ev) => $ev['service_type'] === $service || mb_strtolower($ev['access_label'] ?? '') === $service));
        }

        if ($statusFilter !== 'all') {
            $allEvents = array_values(array_filter($allEvents, fn($ev) => $ev['status'] === $statusFilter));
        }

        // Sediakan seluruh feed aktivitas agar tab filter (Semua/UP/DOWN/ISOLIR/EXPIRED) & paginasi lengkap 100%
        $connectionFeed = $allEvents;

        // ── 8. Unpaid & Isolir Billing ──────────────────────────────────────────────
        $invoiceBase = Invoice::query()
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where(function ($q) {
                $q->where('period_year', '>', 2026)
                  ->orWhere(function ($sub) {
                      $sub->where('period_year', 2026)->where('period_month', '>', 10);
                  })
                  ->orWhere(function ($sub) {
                      $sub->where('is_prorata', true)->orWhere('billing_type', 'prorata');
                  });
            });
        $invoiceBase->whereHas('customer', fn ($q) => $applyAreaScope($q)->where('status', '!=', 'terminated')->whereNotIn('service_status', ['gratis', 'free_home']));
        $unpaidCount = (clone $invoiceBase)->count();

        $unpaidCustomers = (clone $invoiceBase)
            ->with(['customer.areaModel'])
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn($inv) => [
                'id'             => $inv->id,
                'customer_name'  => $inv->customer?->name ?? 'Pelanggan',
                'customer_code'  => $inv->customer?->customer_code ?? '-',
                'invoice_number' => $inv->invoice_number,
                'area_name'      => $inv->customer?->areaModel?->name ?? 'Area Default',
                'amount'         => $inv->amount,
                'customer_phone' => $inv->customer?->phone ?? '-',
            ]);

        $isolirBase = Customer::query()->where(function ($q) {
            $q->where('status', 'suspended')->orWhere('service_status', 'isolir');
        });
        $applyAreaScope($isolirBase);
        $isolirCount = (clone $isolirBase)->count();

        $isolirCustomers = (clone $isolirBase)
            ->with(['areaModel'])
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn($c) => [
                'id'            => $c->id,
                'name'          => $c->name,
                'customer_code' => $c->customer_code,
                'area_name'     => $c->areaModel?->name ?? 'Area Default',
                'phone'         => $c->phone ?? '-',
            ]);

        // ── 9. Deteksi Kapasitas Maksimal CPU Router MikroTik (Cerdas) ──────────────
        $capacityService = app(\App\Services\RouterCapacityService::class);
        try {
            $capacity = $capacityService->detect(
                $capacityService->nasIdsForScope($areaId, $canViewAllAreas, $userAccessibleAreaIds)
            );
        } catch (\Throwable $e) {
            $capacity = ['max_capacity' => 0, 'source' => 'unknown', 'cpu_load' => null, 'devices' => []];
        }
        $maxCapacity = max(1, (int) $capacity['max_capacity']);
        if ($service === 'pppoe') {
            $effectiveOnline = $pppoeOnlineCount;
        } elseif ($service === 'hotspot') {
            $effectiveOnline = $hotspotOnlineCount;
        } else {
            $effectiveOnline = $pppoeOnlineCount + $hotspotOnlineCount;
        }

        return [
            // Metrik Utama Realtime
            'real_online'           => $effectiveOnline,
            'max_capacity'          => $maxCapacity,
            'capacity_source'       => $capacity['source'],
            'capacity_cpu_load'     => $capacity['cpu_load'],
            'capacity_devices'      => $capacity['devices'],
            'online_voucher'        => $hotspotOnlineCount,
            'online_billing'        => $pppoeOnlineCount,
            'pending_count'         => (clone $custBase)->whereIn('status', ['booking', 'survey', 'installing', 'menunggu_aktivasi'])->count(),
            'expired_voucher_count' => $expiredVoucherCount,
            'expired_vouchers'      => $expiredVouchersList,
            'unpaid_count'          => $unpaidCount,
            'isolir_count'          => $isolirCount,
            'unpaid_customers'      => $unpaidCustomers,
            'isolir_customers'      => $isolirCustomers,
            'period_label'          => $periodLabel,

            // Trafik Internet Lengkap (100% Real)
            // Preserve unavailable/null and coverage metadata all the way to the UI.
            'traffic' => $realTraffic,

            // PPPoE Stats & Items
            'pppoe' => [
                'online'      => $pppoeOnlineCount,
                'down'        => $pppoeDownCount,
                'isolir'      => $pppoeIsolirCount,
                'total'       => $pppoeTotal,
                'uptime_rate' => $pppoeUptimeRate,
                'items'       => array_slice($pppoeItems, 0, 200),
            ],

            // Hotspot Stats & Items
            'hotspot' => [
                'online'      => $hotspotOnlineCount,
                'down'        => $hotspotDownCount,
                'expired'     => $expiredVoucherCount,
                'available'   => $voucherAvailableCount,
                'total'       => $hotspotTotal,
                'uptime_rate' => $hotspotUptimeRate,
                'items'       => array_slice($hotspotItems, 0, 100),
            ],

            // Transaksi Isi Saldo
            'topup' => [
                'today_amount'           => $topupAmountToday,
                'today_amount_formatted' => 'Rp ' . number_format($topupAmountToday, 0, ',', '.'),
                'today_count'            => $topupCountToday,
                'total_all_time'         => $topupTotalAll,
                'total_all_formatted'    => 'Rp ' . number_format($topupTotalAll, 0, ',', '.'),
                'recent_topups'          => $recentTopups,
                'period_label'           => $periodLabel,
            ],

            // Voucher Terjual Sesuai Periode
            'voucher_sales' => [
                'today_amount'           => $voucherSalesToday,
                'today_amount_formatted' => 'Rp ' . number_format($voucherSalesToday, 0, ',', '.'),
                'today_count'            => $voucherCountToday,
                'breakdown'              => $voucherBreakdown,
                'recent_vouchers'        => $recentVouchers,
                'period_label'           => $periodLabel,
            ],

            // Live Connection Events Feed (UP & DOWN dengan Waktu Lengkap)
            'connection_feed' => $connectionFeed,

            // Deteksi Gangguan Massal Cerdas
            'smart_outage' => [
                'detected' => $outageDetected,
                'summary'  => $outageSummary,
                'clusters' => $downClusters,
            ],

            'last_updated'      => now()->timezone('Asia/Jakarta')->format('H:i:s'),
            'last_updated_full' => now()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
        ];
        });
    }

    /**
     * Hapus satu atau banyak/semua voucher expired sekaligus dan bersihkan dari FreeRADIUS
     */
    public function deleteExpiredVouchers(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $ids = $request->input('ids'); // array ID voucher yang dipilih, atau kosong/null untuk hapus SEMUA expired
        $query = Voucher::where('status', 'expired');

        if (is_array($ids) && count($ids) > 0) {
            $query->whereIn('id', $ids);
        }

        $vouchersToDelete = $query->get();
        $count = $vouchersToDelete->count();

        if ($count === 0) {
            return response()->json([
                'success' => true,
                'deleted_count' => 0,
                'message' => 'Tidak ada voucher expired yang ditemukan untuk dihapus.',
            ]);
        }

        // Hapus dari database
        Voucher::whereIn('id', $vouchersToDelete->pluck('id'))->delete();

        // Bersihkan dari FreeRADIUS
        try {
            $radius = app(\App\Services\RadiusService::class);
            if ($radius && $radius->enabled()) {
                foreach ($vouchersToDelete as $v) {
                    $u = $v->username ?: $v->code;
                    $radius->removeUser($u);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[DashboardController] Error membersihkan FreeRADIUS: ' . $e->getMessage());
        }

        // Invalidate realtime cache agar counter segera terupdate
        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) {}

        return response()->json([
            'success' => true,
            'deleted_count' => $count,
            'message' => "Berhasil menghapus {$count} voucher expired.",
        ]);
    }

    /**
     * Hapus satuan voucher expired dari dashboard realtime
     */
    public function deleteSingleVoucher(Voucher $voucher)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $code = $voucher->code;
        $username = $voucher->username ?: $voucher->code;

        $voucher->delete();

        try {
            $radius = app(\App\Services\RadiusService::class);
            if ($radius && $radius->enabled()) {
                $radius->removeUser($username);
            }
        } catch (\Throwable $e) {}

        // Invalidate realtime cache agar counter segera terupdate
        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) {}

        return response()->json([
            'success' => true,
            'message' => "Voucher {$code} berhasil dihapus permanen.",
        ]);
    }

    /**
     * Hitung Papan Peringkat Absen Terburuk & Proyeksi Potongan Denda Absensi Karyawan Bulan Ini / Periode Terpilih
     * Menggunakan AttendanceCalculatorService::calculateMonthlyRecap sebagai Single Source of Truth
     * agar 100% sinkron dengan Laporan Absensi dan Penggajian (Payroll).
     */
    protected function getWorstAttendanceData($selectedAreaId = 'all', ?string $selectedMonth = null): array
    {
        $now = Carbon::now('Asia/Jakarta');
        if ($selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $monthCarbon = Carbon::parse($selectedMonth . '-01', 'Asia/Jakarta');
        } else {
            $monthCarbon = $now->copy();
            $selectedMonth = $now->format('Y-m');
        }

        $cacheKey = "worst_att_rankings_v5_{$selectedAreaId}_{$selectedMonth}";
        $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 30, function () use ($selectedAreaId, $selectedMonth, $monthCarbon) {
            $periodDetails = AttendanceCalculatorService::getMonthPeriodDetails($selectedMonth);
            $attSettings = AttendanceCalculatorService::getAttendanceSettings();

            // Ambil Data Karyawan Aktif
            $empQuery = Employee::with(['area', 'shift'])
                ->activeOnly();

            if ($selectedAreaId && $selectedAreaId !== 'all') {
                $hasAreaEmployees = (clone $empQuery)->where('area_id', $selectedAreaId)->exists();
                if ($hasAreaEmployees) {
                    $empQuery->where('area_id', $selectedAreaId);
                }
            }

            $employees = $empQuery->get();

            // Ambil Presensi Bulan Ini (Reguler, Tim Khusus & Jadwal Kerja)
            $attendances = Attendance::with('shift')
                ->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->get();

            $specialAttendances = SpecialAttendance::with(['employee', 'team'])
                ->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->get();

            $workSchedules = WorkSchedule::with('shift')
                ->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->get();

            $recap = AttendanceCalculatorService::calculateMonthlyRecap(
                $employees,
                $attendances,
                $periodDetails,
                $attSettings,
                $workSchedules,
                $specialAttendances
            );

            $summary = [
                'month' => $selectedMonth,
                'month_name' => $monthCarbon->translatedFormat('F Y'),
                'total_deductions_amount' => 0,
                'total_late_deductions' => 0,
                'total_missing_out_deductions' => 0,
                'total_early_leave_deductions' => 0,
                'total_alpha_deductions' => 0,
                'total_sick_no_cert_deductions' => 0,
                'total_permit_deductions' => 0,
                'total_lates_count' => 0,
                'total_late_minutes' => 0,
                'total_missing_outs_count' => 0,
                'total_early_leaves_count' => 0,
                'total_alphas_count' => 0,
                'total_sick_no_cert_count' => 0,
                'total_permits_count' => 0,
                'total_infractions_count' => 0,
                'total_employees_with_penalties' => 0,
                'total_monitored_employees' => $recap->count(),
            ];

            $employeeStats = [];

            foreach ($recap as $row) {
                $lateCount = (int) ($row['total_late'] ?? 0);
                $lateMinutes = (int) ($row['total_late_minutes'] ?? 0);
                $missingOutCount = (int) ($row['total_missing_out'] ?? 0);
                $earlyLeaveCount = (int) ($row['total_early_leave'] ?? 0);
                $alphas = (int) ($row['total_alpha'] ?? 0);
                $sickNoCert = (int) ($row['total_sick_no_cert'] ?? 0);
                $permits = (int) ($row['total_permit'] ?? 0);

                $penalties = $row['penalties'] ?? [];
                $lateDeduction = (float) ($penalties['total_late_combined'] ?? (($penalties['late'] ?? 0) + ($penalties['special_late'] ?? 0)));
                $missingOutDeduction = (float) ($penalties['total_missing_out_combined'] ?? (($penalties['missing_out'] ?? 0) + ($penalties['special_missing_out'] ?? 0)));
                $earlyLeaveDeduction = (float) ($penalties['early_leave'] ?? 0);
                $alphaDeduction = (float) ($penalties['alpha'] ?? 0);
                $sickNoCertDeduction = (float) ($penalties['sick_no_cert'] ?? 0);
                $permitDeduction = (float) ($penalties['permit'] ?? 0);

                $totalEmpDeduction = (float) ($row['estimated_penalty'] ?? 0);
                $totalInfractions = (int) ($row['total_infractions'] ?? ($lateCount + $missingOutCount + $earlyLeaveCount + $alphas + $sickNoCert + $permits));
                $score = (float) ($row['discipline_score'] ?? 100);

                $summary['total_deductions_amount'] += $totalEmpDeduction;
                $summary['total_late_deductions'] += $lateDeduction;
                $summary['total_missing_out_deductions'] += $missingOutDeduction;
                $summary['total_early_leave_deductions'] += $earlyLeaveDeduction;
                $summary['total_alpha_deductions'] += $alphaDeduction;
                $summary['total_sick_no_cert_deductions'] += $sickNoCertDeduction;
                $summary['total_permit_deductions'] += $permitDeduction;

                $summary['total_lates_count'] += $lateCount;
                $summary['total_late_minutes'] += $lateMinutes;
                $summary['total_missing_outs_count'] += $missingOutCount;
                $summary['total_early_leaves_count'] += $earlyLeaveCount;
                $summary['total_alphas_count'] += $alphas;
                $summary['total_sick_no_cert_count'] += $sickNoCert;
                $summary['total_permits_count'] += $permits;
                $summary['total_infractions_count'] += $totalInfractions;

                if ($totalEmpDeduction > 0 || $totalInfractions > 0) {
                    $summary['total_employees_with_penalties']++;
                }

                $rawPhoto = $row['photo'] ?? null;
                $photoUrl = $rawPhoto
                    ? (str_starts_with($rawPhoto, 'http') ? $rawPhoto : asset('storage/' . $rawPhoto))
                    : null;

                $targetDays = max(1, (int) ($row['elapsed_work_days'] ?? $row['total_work_days'] ?? 1));

                $employeeStats[] = [
                    'id' => $row['employee_id'],
                    'name' => $row['name'],
                    'email' => $row['email'] ?? null,
                    'phone' => $row['phone'] ?? '-',
                    'photo_url' => $photoUrl,
                    'position' => $row['position'] ?: 'Karyawan',
                    'branch' => $row['area_name'] ?: 'Pusat',
                    'area_id' => $row['area_id'] ?? null,
                    'target_days' => $targetDays,
                    'presents' => (int) ($row['total_present'] ?? 0),
                    'lates' => $lateCount,
                    'late_minutes' => $lateMinutes,
                    'late_deduction' => $lateDeduction,
                    'missing_outs' => $missingOutCount,
                    'missing_out_deduction' => $missingOutDeduction,
                    'early_leaves' => $earlyLeaveCount,
                    'early_leave_deduction' => $earlyLeaveDeduction,
                    'alphas' => $alphas,
                    'alpha_deduction' => $alphaDeduction,
                    'sick_no_cert' => $sickNoCert,
                    'sick_no_cert_deduction' => $sickNoCertDeduction,
                    'permits' => $permits,
                    'permit_deduction' => $permitDeduction,
                    'total_deduction' => $totalEmpDeduction,
                    'infractions_count' => $totalInfractions,
                    'score' => $score,
                ];
            }

            // Urutkan Peringkat Absen Terburuk:
            // 1. Total potongan tertinggi
            // 2. Jumlah pelanggaran terbanyak
            // 3. Menit telat terbanyak
            // 4. Skor terendah
            $sortedWorst = collect($employeeStats)->sort(function ($a, $b) {
                if ($b['total_deduction'] != $a['total_deduction']) {
                    return $b['total_deduction'] <=> $a['total_deduction'];
                }
                if ($b['infractions_count'] != $a['infractions_count']) {
                    return $b['infractions_count'] <=> $a['infractions_count'];
                }
                if ($b['late_minutes'] != $a['late_minutes']) {
                    return $b['late_minutes'] <=> $a['late_minutes'];
                }
                return $a['score'] <=> $b['score'];
            })->values();

            // Tambahkan nomor rank
            $rankedWorst = $sortedWorst->map(function ($item, $index) {
                $item['worst_rank'] = $index + 1;
                return $item;
            });

            // Tampilkan seluruh karyawan yang memiliki pelanggaran/potongan agar sinkron dengan badge "X Karyawan Perlu Evaluasi"
            $withViolations = $rankedWorst->filter(fn($e) => $e['infractions_count'] > 0 || $e['total_deduction'] > 0)->values();
            $topWorstEmployees = $withViolations->isNotEmpty()
                ? $withViolations->all()
                : $rankedWorst->take(5)->all();

            return [
                'summary' => $summary,
                'rankedWorst' => $rankedWorst,
                'topWorstEmployees' => $topWorstEmployees,
                'selectedMonth' => $selectedMonth,
            ];
        });

        // Cari data presensi / disiplin user yang sedang login
        $currentEmpStat = null;
        $currentUser = auth()->user();
        if ($currentUser && isset($data['rankedWorst'])) {
            $currentEmpStat = $data['rankedWorst']->first(function ($item) use ($currentUser) {
                return (isset($item['email']) && !empty($item['email']) && strtolower($item['email']) === strtolower($currentUser->email))
                    || (isset($item['name']) && !empty($item['name']) && strtolower(trim($item['name'])) === strtolower(trim($currentUser->name)));
            });
        }

        return [
            'summary' => $data['summary'] ?? [],
            'worst_employees' => $data['topWorstEmployees'] ?? [],
            'my_infraction_stat' => $currentEmpStat,
            'all_infractions_count' => isset($data['rankedWorst']) ? $data['rankedWorst']->filter(fn($e) => $e['infractions_count'] > 0 || $e['total_deduction'] > 0)->count() : 0,
            'selectedMonth' => $selectedMonth,
        ];
    }
}
