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
use App\Models\Router;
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

        // Hormati portal yang dipilih saat login (termasuk akun hybrid teknisi/staf + pelanggan/reseller)
        if ($currentUser) {
            $loginPortal = $request->session()->get('login_portal');
            if ($loginPortal === 'customer') {
                return redirect()->route('customer-area.dashboard');
            }
            if ($loginPortal === 'reseller') {
                return redirect()->route('client-area.dashboard');
            }
        }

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
            in_array(strtolower(trim((string) auth()->user()->role)), [
                'admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'teknisi', 'teknisi-2', 'cs', 'customer care',
                'finance', 'manager', 'hrd', 'hrd & finance', 'kepala teknisi', 'maintenance', 'maintenance-1',
                'infrastruktur', 'marketing', 'gudang', 'dispatcher', 'auditor', 'management', 'teknisi lapangan',
                'teknisi tim serbu', 'tim serbu',
            ], true) ||
            (method_exists(auth()->user(), 'hasAnyRole') && auth()->user()->hasAnyRole([
                'admin', 'super admin', 'superadmin', 'super-admin', 'dispatcher', 'auditor', 'management',
            ]))
        );

        if (!$isAdminOrStaff && auth()->check() && (
            in_array(strtolower(trim((string) auth()->user()->role)), ['reseller', 'biller', 'customer', 'pelanggan'], true) ||
            (method_exists(auth()->user(), 'hasAnyRole') && auth()->user()->hasAnyRole(['customer', 'pelanggan', 'reseller', 'biller']))
        )) {
            $user = auth()->user();
            $customer = $user->customer ?: \App\Models\Customer::withoutGlobalScopes()->where('user_id', $user->id)->first();
            $reseller = $user->reseller ?: \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
            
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
            if (in_array(strtolower(trim((string) $user->role)), ['reseller', 'biller'], true) || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))) {
                return redirect()->route('client-area.dashboard');
            }
            if (in_array(strtolower(trim((string) $user->role)), ['customer', 'pelanggan'], true) || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['customer', 'pelanggan']))) {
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

        $companyId = $this->resolveActiveCompanyCacheKey($user);
        $scopeKey = $canViewAllAreas ? 'all' : md5(implode(',', $userAccessibleAreaIds));
        $bypassCache = $request->boolean('refresh') || $request->boolean('_refresh');
        $rtVersion = (int) \Illuminate\Support\Facades\Cache::get("realtime_dash_ver_{$companyId}", 1);

        $coreCacheKey = "dash_core_v2_c{$companyId}_v{$rtVersion}_s{$scopeKey}_a{$selectedAreaId}";
        if ($bypassCache) {
            \Illuminate\Support\Facades\Cache::forget($coreCacheKey);
        }

        $coreData = \Illuminate\Support\Facades\Cache::remember($coreCacheKey, 90, function () use (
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
                ->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());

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

            // ── 9B. Statistik Voucher & Realtime (Ringan & Teragregasi) ──
            $todayStart = Carbon::now('Asia/Jakarta')->startOfDay();
            $monthStart = Carbon::now('Asia/Jakarta')->startOfMonth();
            $chartStart = Carbon::now('Asia/Jakarta')->subDays(13)->startOfDay();

            $voucherAgg = Voucher::query()
                ->where(function ($q) {
                    $q->whereNull('is_free')->orWhere('is_free', false);
                })
                ->selectRaw("
                    COUNT(*) as total_vouchers,
                    COALESCE(SUM(CASE WHEN status = 'unused' THEN 1 ELSE 0 END), 0) as stock_available,
                    COALESCE(SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END), 0) as expired_count,
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END), 0) as printed_today,
                    COALESCE(SUM(CASE WHEN used_at >= ? THEN 1 ELSE 0 END), 0) as active_today,
                    COALESCE(SUM(CASE WHEN used_at >= ? THEN COALESCE(sell_price, 0) ELSE 0 END), 0) as revenue_today,
                    COALESCE(SUM(CASE WHEN used_at >= ? THEN 1 ELSE 0 END), 0) as active_month,
                    COALESCE(SUM(CASE WHEN used_at >= ? THEN COALESCE(sell_price, 0) ELSE 0 END), 0) as revenue_month
                ", [$todayStart, $todayStart, $todayStart, $monthStart, $monthStart])
                ->first();

            $rawVoucherDaily = Voucher::query()
                ->where(function ($q) {
                    $q->whereNull('is_free')->orWhere('is_free', false);
                })
                ->whereNotNull('used_at')
                ->where('used_at', '>=', $chartStart)
                ->selectRaw('DATE(used_at) as dt, COUNT(*) as qty, COALESCE(SUM(sell_price), 0) as total')
                ->groupBy('dt')
                ->get()
                ->keyBy('dt');

            $voucherDailyChart = [];
            for ($d = 13; $d >= 0; $d--) {
                $day = Carbon::now('Asia/Jakarta')->subDays($d);
                $dtKey = $day->format('Y-m-d');
                $row = $rawVoucherDaily[$dtKey] ?? null;
                $voucherDailyChart[] = [
                    'date'  => $dtKey,
                    'label' => $day->format('d M'),
                    'qty'   => (int) ($row->qty ?? 0),
                    'total' => (float) ($row->total ?? 0),
                ];
            }

            $voucherStats = [
                'total_vouchers'  => (int) ($voucherAgg->total_vouchers ?? 0),
                'stock_available' => (int) ($voucherAgg->stock_available ?? 0),
                'expired_count'   => (int) ($voucherAgg->expired_count ?? 0),
                'printed_today'   => (int) ($voucherAgg->printed_today ?? 0),
                'active_today'    => (int) ($voucherAgg->active_today ?? 0),
                'revenue_today'   => (float) ($voucherAgg->revenue_today ?? 0),
                'active_month'    => (int) ($voucherAgg->active_month ?? 0),
                'revenue_month'   => (float) ($voucherAgg->revenue_month ?? 0),
                'daily_chart'     => $voucherDailyChart,
            ];

            // Port ODP capacity
            $odpPortAgg = $applyInfraArea(Odp::query())
                ->selectRaw('COALESCE(SUM(total_ports), 0) as total_ports, COALESCE(SUM(used_ports), 0) as used_ports')
                ->first();

            // Isolated customers count
            $isolatedCount = (clone $custBase)
                ->where(function ($q) {
                    $q->where('status', 'suspended')->orWhereNotNull('billing_isolated_at');
                })
                ->excludeTerminatedAndPencabutan()
                ->count();

            // Billing payments today & this month + 14-day daily chart
            $payBase = Payment::query()
                ->where('status', 'verified')
                ->whereHas('invoice', function ($iq) use ($applyInvoiceArea) {
                    $iq->where('is_reseller_balance', false);
                    $applyInvoiceArea($iq);
                });

            $payAgg = (clone $payBase)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN DATE(payment_date) = ? THEN 1 ELSE 0 END), 0) as today_count,
                    COALESCE(SUM(CASE WHEN DATE(payment_date) = ? THEN amount ELSE 0 END), 0) as today_revenue,
                    COALESCE(SUM(CASE WHEN payment_date >= ? THEN 1 ELSE 0 END), 0) as month_count,
                    COALESCE(SUM(CASE WHEN payment_date >= ? THEN amount ELSE 0 END), 0) as month_revenue
                ", [$todayDateStr, $todayDateStr, $monthStart->toDateString(), $monthStart->toDateString()])
                ->first();

            $rawBillingDaily = (clone $payBase)
                ->where('payment_date', '>=', $chartStart->toDateString())
                ->selectRaw('DATE(payment_date) as dt, COUNT(*) as qty, COALESCE(SUM(amount), 0) as total')
                ->groupBy('dt')
                ->get()
                ->keyBy('dt');

            $billingDailyChart = [];
            for ($d = 13; $d >= 0; $d--) {
                $day = Carbon::now('Asia/Jakarta')->subDays($d);
                $dtKey = $day->format('Y-m-d');
                $row = $rawBillingDaily[$dtKey] ?? null;
                $billingDailyChart[] = [
                    'date'  => $dtKey,
                    'label' => $day->format('d M'),
                    'qty'   => (int) ($row->qty ?? 0),
                    'total' => (float) ($row->total ?? 0),
                ];
            }

            // Realtime RADIUS online & NAS summary (fail-safe)
            $onlineTotal = 0;
            $onlinePppoe = 0;
            $onlineVoucher = 0;
            $nasTotal = 0;
            $nasActive = 0;
            try {
                $nases = Nas::forCurrentCompany()->get(['id', 'nasname', 'vpn_ip']);
                $nasTotal = $nases->count();
                $allowedNasIps = $nases->flatMap(fn ($n) => $n->accountingAddresses())->filter()->values()->all();
                if (!empty($allowedNasIps)) {
                    $onlineRows = RadAcct::online()->fresh()
                        ->whereIn('nasipaddress', $allowedNasIps)
                        ->get(['username', 'nasipaddress', 'framedprotocol']);
                    $onlineTotal = $onlineRows->count();
                    $nasActive = $onlineRows->pluck('nasipaddress')->unique()->count();
                    $onlinePppoe = $onlineRows->filter(fn ($r) => strcasecmp((string) ($r->framedprotocol ?? ''), 'PPP') === 0 || str_contains((string) $r->username, '@'))->count();
                    $onlineVoucher = max(0, $onlineTotal - $onlinePppoe);
                }
            } catch (\Throwable $e) {
                $nasTotal = Router::count();
                $nasActive = $nasTotal;
            }

            $realtimeStats = [
                'online_total'          => $onlineTotal,
                'online_pppoe'          => $onlinePppoe,
                'online_voucher'        => $onlineVoucher,
                'nas_total'             => $nasTotal,
                'nas_active'            => $nasActive,
                'odp_ports_total'       => (int) ($odpPortAgg->total_ports ?? 0),
                'odp_ports_used'        => (int) ($odpPortAgg->used_ports ?? 0),
                'isolated_count'        => (int) $isolatedCount,
                'billing_today_count'   => (int) ($payAgg->today_count ?? 0),
                'billing_today_revenue' => (float) ($payAgg->today_revenue ?? 0),
                'billing_month_count'   => (int) ($payAgg->month_count ?? 0),
                'billing_month_revenue' => (float) ($payAgg->month_revenue ?? 0),
                'billing_daily_chart'   => $billingDailyChart,
            ];

            return compact(
                'customerStats', 'billingStats', 'infraStats', 'ticketStats', 'invoiceStats',
                'voucherStats', 'realtimeStats',
                'resellerUnpaidCount', 'resellerUnpaidAmount', 'monthlyRevenue', 'totalRevenue',
                'avgMonthly', 'totalInvoices', 'newCustomersThisMonth', 'revenueChart',
                'recentCustomers', 'recentTickets', 'recentActivities', 'packageDistribution',
                'topAreas', 'totalCustomersInAreas', 'selectedAreaDetail'
            );
        });

        // ── 10. Data Presensi Widget (Selalu Real-Time Per-User) & Absen Terburuk (Cached) ──
        $worstMonth = $request->input('worst_month', Carbon::now('Asia/Jakarta')->format('Y-m'));
        $empFilter = $request->input('employee_id');

        $worstCacheKey = "dash_worst_v1_c{$companyId}_a{$selectedAreaId}_m{$worstMonth}";

        if ($bypassCache) {
            \Illuminate\Support\Facades\Cache::forget($worstCacheKey);
        }

        // PENTING: Jangan cache getAttendanceDashboardData() secara global karena bersifat personal per-user
        // dan wajib langsung berubah seketika setelah karyawan melakukan Absen Masuk / Pulang.
        $activeCompany = \App\Models\Company::resolveActiveCompany();
        $showDashAttendance = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasFeature('dashboard_attendance_enabled');

        $attendanceData = $showDashAttendance
            ? $this->getAttendanceDashboardData($empFilter ? (int) $empFilter : null)
            : ['employee' => null, 'today' => null];
        $worstAttendanceData = $showDashAttendance
            ? \Illuminate\Support\Facades\Cache::remember($worstCacheKey, 30, fn () => $this->getWorstAttendanceData($selectedAreaId, $worstMonth))
            : ['summary' => [], 'worst_employees' => []];

        return Inertia::render('Dashboard', [
            'customerStats'        => $coreData['customerStats'],
            'billingStats'         => $coreData['billingStats'],
            'infraStats'           => $coreData['infraStats'],
            'ticketStats'          => $coreData['ticketStats'],
            'invoiceStats'         => $coreData['invoiceStats'],
            'voucherStats'         => $coreData['voucherStats'] ?? [],
            'realtimeStats'        => $coreData['realtimeStats'] ?? [],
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
        ]);
    }

    private function teknisiDashboard(Request $request): Response
    {
        $userId = auth()->id();
        $companyId = $this->resolveActiveCompanyCacheKey(auth()->user());
        $worstMonth = $request->input('worst_month', Carbon::now('Asia/Jakarta')->format('Y-m'));
        $empFilter = $request->input('employee_id');
        // PENTING: Selalu ambil presensi secara real-time per-user agar status Absen Masuk/Pulang langsung ter-update
        // dan tidak pernah tertukar antar akun teknisi/karyawan.
        $activeCompany = \App\Models\Company::resolveActiveCompany();
        $hasAttendanceMod = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasModule('attendance');
        $hasDashAttendanceFeat = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasFeature('dashboard_attendance_enabled');

        $attendanceData = $hasAttendanceMod
            ? $this->getAttendanceDashboardData($empFilter ? (int) $empFilter : null)
            : ['employee' => null, 'today' => null];
        $worstAttendanceData = ($hasAttendanceMod && $hasDashAttendanceFeat)
            ? \Illuminate\Support\Facades\Cache::remember("dash_worst_v1_c{$companyId}_aall_m{$worstMonth}", 30, fn () => $this->getWorstAttendanceData('all', $worstMonth))
            : ['summary' => [], 'worst_employees' => []];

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

        $psbSurveyRequired = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasFeature('psb_survey_required');
        $psbInstallEnabled = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasFeature('psb_install_enabled') || $psbSurveyRequired;
        $hasTicketsMod = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasModule('tickets');
        $hasMaintenanceMod = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasModule('tickets') || $activeCompany->hasModule('network') || $activeCompany->hasModule('network_data');

        return Inertia::render('DashboardTeknisi', [
            'stats' => $stats,
            'surveyTasks' => $surveyTasks,
            'installationTasks' => $installationTasks,
            'ticketTasks' => $ticketTasks,
            'maintenanceTasks' => $maintenanceTasks,
            'attendanceData' => $attendanceData,
            'worstAttendanceData' => $worstAttendanceData,
            'worstMonth' => $worstMonth,
            'teknisiConfig' => [
                'psb_survey_required' => $psbSurveyRequired,
                'psb_install_enabled' => $psbInstallEnabled,
                'has_attendance' => $hasAttendanceMod && $hasDashAttendanceFeat,
                'has_tickets' => $hasTicketsMod,
                'has_maintenance' => $hasMaintenanceMod,
            ],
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

        $companyScope = session('active_company_id') ?: ($user?->company_id ?: 'default');
        $allShifts = \Illuminate\Support\Facades\Cache::remember("dash_shifts_v1_c{$companyScope}", 120, function () {
            return Shift::where('is_active', true)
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
                })->values()->all();
        });

        $allEmployees = [];
        if ($user && in_array($user->role, ['superadmin', 'admin', 'hrd'])) {
            $allEmployees = \Illuminate\Support\Facades\Cache::remember("dash_employees_v1_c{$companyScope}", 120, function () {
                return Employee::with(['area', 'shift', 'specialTeams'])
                    ->excludeTokoAndDemo()
                    ->orderBy('name')
                    ->get(['id', 'name', 'position', 'branch', 'area_id', 'shift_id', 'email', 'iak_number'])
                    ->map(function ($emp) {
                        $activeSpecialTeam = $emp->specialTeams->where('is_active', true)->first();
                        $empArr = $emp->toArray();
                        $empArr['is_special_team'] = !empty($activeSpecialTeam);
                        $empArr['special_team_name'] = $activeSpecialTeam ? $activeSpecialTeam->name : null;
                        return $empArr;
                    })->values()->all();
            });
        }

        if ($isSpecialTeam) {
            $teamId = $specialTeam->id;
            [$totalEmployees, $presentToday, $lateToday, $completedToday] = \Illuminate\Support\Facades\Cache::remember("dash_att_sum_sp_{$teamId}_{$today}", 45, function () use ($teamId, $today) {
                return [
                    SpecialTeamMember::where('special_team_id', $teamId)->count(),
                    SpecialAttendance::where('special_team_id', $teamId)->where('date', $today)->whereNotNull('clock_in')->count(),
                    SpecialAttendance::where('special_team_id', $teamId)->where('date', $today)->where('status', 'late')->count(),
                    SpecialAttendance::where('special_team_id', $teamId)->where('date', $today)->whereNotNull('clock_out')->count(),
                ];
            });
        } else {
            [$totalEmployees, $presentToday, $lateToday, $completedToday] = \Illuminate\Support\Facades\Cache::remember("dash_att_sum_reg_c{$companyScope}_{$today}", 45, function () use ($today) {
                return [
                    Employee::excludeTokoAndDemo()->count(),
                    Attendance::where('date', $today)->whereNotNull('clock_in')->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())->count(),
                    Attendance::where('date', $today)->where('status', 'late')->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())->count(),
                    Attendance::where('date', $today)->whereNotNull('clock_out')->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())->count(),
                ];
            });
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
        $feedPage = max(1, (int) $request->input('feed_page', 1));
        $feedPerPage = min(100, max(10, (int) $request->input('feed_per_page', 10)));
        $tableStatus = (string) $request->input('table_status', 'all');

        // List NAS Router MikroTik yang tersedia
        $availableNas = [];
        try {
            if (class_exists(Nas::class)) {
                $allowedNasIds = app(RouterCapacityService::class)->nasIdsForScope($selectedAreaId, $canViewAllAreas, $userAccessibleAreaIds);
                $availableNas = Nas::forCurrentCompany()->when($allowedNasIds !== null, fn ($q) => $q->whereIn('id', $allowedNasIds ?: [0]))->orderBy('shortname')->get(['id', 'shortname', 'nasname', 'type']);
            }
        } catch (\Throwable $e) {}

        $realtimeStats = $this->getRealtimeData(
            $user,
            $selectedAreaId,
            $selectedNasId,
            $selectedPeriod,
            $selectedService,
            $selectedStatus,
            $searchQuery,
            false,
            $feedPage,
            $feedPerPage,
            $tableStatus
        );

        $pollMeta = $user?->getNocPollSyncMeta('realtime_poll_sec', 30) ?? ['poll_sec' => 30, 'ver' => 0];

        return Inertia::render('DashboardRealtime', [
            'realtimeStats'      => $realtimeStats,
            'availableAreas'     => $availableAreas,
            'availableNas'       => $availableNas,
            'selectedAreaId'     => $selectedAreaId,
            'selectedNasId'      => $selectedNasId,
            'selectedPeriod'     => $selectedPeriod,
            'selectedService'    => $selectedService,
            'selectedStatus'     => $selectedStatus,
            'searchQuery'        => $searchQuery,
            'nasStats'           => ['total_nas' => max(1, count($availableNas))],
            'initialPollInterval'=> (int) ($pollMeta['poll_sec'] ?? 30),
            'initialPollVersion' => (int) ($pollMeta['ver'] ?? 0),
        ]);
    }

    /**
     * API Polling data realtime untuk AJAX / live poll
     */
    public function realtimeApi(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Anda tidak memiliki hak akses.');
        }

        $roleLower = strtolower(trim((string) $user->role));
        $loginPortal = $request->hasSession() ? (string) $request->session()->get('login_portal', '') : '';
        if (in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
            || in_array($roleLower, ['customer', 'pelanggan', 'reseller', 'biller', 'affiliate'], true)) {
            abort(403, 'Anda tidak memiliki hak akses ke API Dashboard Realtime.');
        }

        if (!$user->isAdmin()
            && !(method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
            && !in_array($roleLower, ['admin', 'superadmin', 'super admin', 'super-admin'], true)) {
            if (!$user->can('menu_dashboard_realtime') && !$user->can('dashboard_card_realtime') && !$user->can('menu_dashboard')) {
                abort(403, 'Anda tidak memiliki hak akses ke Dashboard Realtime.');
            }
        }
        $selectedAreaId = $request->input('area_id', 'all');
        $selectedNasId = $request->input('nas_id', 'all');
        $selectedPeriod = $request->input('period', 'today');
        $selectedService = $request->input('service', 'all');
        $selectedStatus = $request->input('status', 'all');
        $searchQuery = (string) $request->input('search', '');
        $forceRefresh = $request->boolean('force');
        $pollSec = $request->filled('poll_sec') ? max(4, min(45, (int) $request->input('poll_sec'))) : null;
        $feedPage = max(1, (int) $request->input('feed_page', 1));
        $feedPerPage = min(100, max(10, (int) $request->input('feed_per_page', 10)));
        $tableStatus = (string) $request->input('table_status', 'all');

        $stats = $this->getRealtimeData(
            $user,
            $selectedAreaId,
            $selectedNasId,
            $selectedPeriod,
            $selectedService,
            $selectedStatus,
            $searchQuery,
            $forceRefresh,
            $feedPage,
            $feedPerPage,
            $tableStatus,
            $pollSec
        );

        if ($request->boolean('summary')) {
            return response()->json(self::realtimeWidgetSummary($stats));
        }

        $stats['sync_poll'] = $user->getNocPollSyncMeta('realtime_poll_sec', 30);

        return response()->json($stats);
    }

    /** Keep the dashboard card small; the dedicated realtime page uses the full dataset. */
    public static function realtimeWidgetSummary(array $stats): array
    {
        return array_intersect_key($stats, array_flip([
            'real_online', 'total_active_customers', 'max_capacity', 'capacity_source', 'capacity_cpu_load', 'capacity_devices',
            'online_voucher', 'online_voucher_paid', 'online_voucher_free', 'online_voucher_external',
            'online_billing', 'online_pppoe', 'offline_pppoe', 'isolir_pppoe',
            'online_hotspot_member', 'offline_hotspot_member', 'isolir_hotspot_member',
            'offline_voucher', 'available_voucher',
            'pending_count', 'expired_voucher_count', 'expired_deletable_count', 'expired_protected_count',
            'expired_vouchers', 'unpaid_count', 'isolir_count', 'unpaid_customers', 'isolir_customers',
        ]));
    }

    /**
     * Pencarian Cepat Nama Pelanggan beserta Alamat Lengkap & Foto Rumah (Tampil di Dashboard untuk Semua User)
     */
    public function searchCustomer(Request $request)
    {
        $user = auth()->user();
        $userRole = strtolower(trim((string) ($user?->role ?? '')));
        $loginPortal = (string) $request->session()->get('login_portal', '');
        if (
            !$user
            || in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
            || in_array($userRole, ['customer', 'reseller', 'affiliate', 'biller'], true)
        ) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $rawQuery = $request->input('q', '');
        $query = is_scalar($rawQuery) ? trim((string) $rawQuery) : '';
        if (mb_strlen($query) < 2) {
            return response()->json([
                'success' => true,
                'count' => 0,
                'customers' => [],
            ]);
        }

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

        if (!$canViewAllAreas) {
            if (count($userAccessibleAreaIds) > 0) {
                $customerQuery->whereIn('area_id', $userAccessibleAreaIds);
            } else {
                $customerQuery->whereRaw('1 = 0');
            }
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
     * Cek Cepat Mandiri Pelanggan / PPPoE / Voucher langsung di Dashboard (tanpa redirect).
     */
    public function quickLookup(Request $request)
    {
        $user = auth()->user();
        $userRole = strtolower(trim((string) ($user?->role ?? '')));
        $loginPortal = (string) $request->session()->get('login_portal', '');
        if (
            !$user
            || in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
            || in_array($userRole, ['customer', 'reseller', 'affiliate', 'biller'], true)
        ) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $mode = strtolower(trim((string) $request->input('mode', 'customer')));
        if (!in_array($mode, ['customer', 'voucher'], true)) {
            $mode = 'customer';
        }

        $rawQuery = $request->input('q', '');
        $query = is_scalar($rawQuery) ? trim((string) $rawQuery) : '';
        if ($query === '') {
            return response()->json([
                'success' => false,
                'mode' => $mode,
                'count' => 0,
                'items' => [],
                'message' => 'Masukkan kata kunci pencarian terlebih dahulu.',
            ]);
        }

        $tz = 'Asia/Jakarta';
        $formatDuration = static function (?int $seconds): string {
            if ($seconds === null || $seconds <= 0) {
                return '-';
            }
            $d = intdiv($seconds, 86400);
            $h = intdiv($seconds % 86400, 3600);
            $m = intdiv($seconds % 3600, 60);
            if ($d > 0) {
                return "{$d}h {$h}j {$m}m";
            }
            if ($h > 0) {
                return "{$h}j {$m}m";
            }
            return max(1, $m) . ' mnt';
        };

        // ── MODE 1: VOUCHER HOTSPOT ───────────────────────────────────────────
        if ($mode === 'voucher') {
            $activeCompany = \App\Models\Company::resolveActiveCompany();
            if ($activeCompany && !$activeCompany->is_holding && !$activeCompany->hasModule('vouchers')) {
                return response()->json(['success' => false, 'message' => 'Modul Voucher tidak aktif untuk perusahaan ini.'], 403);
            }

            $canViewVouchers = (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super admin')))
                || in_array($userRole, ['admin', 'super admin'], true)
                || (method_exists($user, 'can') && $user->can('menu_vouchers'));

            if (!$canViewVouchers) {
                return response()->json(['success' => false, 'message' => 'Anda tidak memiliki izin melihat data voucher.'], 403);
            }

            $vouchers = Voucher::query()
                ->with([
                    'profile:id,name,duration,limit_rate,shared_users,is_customer_free',
                    'reseller:id,user_id,customer_id,outlet_name',
                    'reseller.user:id,name',
                    'reseller.customer:id,name',
                    'customer:id,name,customer_code,phone',
                ])
                ->where(function ($sub) use ($query) {
                    $sub->where('code', 'like', "%{$query}%")
                        ->orWhere('username', 'like', "%{$query}%")
                        ->orWhere('buyer_name', 'like', "%{$query}%")
                        ->orWhere('buyer_phone', 'like', "%{$query}%")
                        ->orWhereHas('customer', function ($cq) use ($query) {
                            $cq->where('name', 'like', "%{$query}%")
                                ->orWhere('customer_code', 'like', "%{$query}%");
                        });
                })
                ->orderByRaw("CASE
                    WHEN code = ? OR username = ? THEN 1
                    WHEN code LIKE ? OR username LIKE ? THEN 2
                    ELSE 3
                END", [$query, $query, "{$query}%", "{$query}%"])
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            $usernames = [];
            foreach ($vouchers as $v) {
                foreach ([$v->username, $v->code] as $cand) {
                    $clean = trim((string) $cand);
                    if ($clean !== '') {
                        $usernames[] = $clean;
                    }
                }
            }
            $usernames = array_values(array_unique($usernames));

            $onlineMap = [];
            $lastMap = [];
            $firstStartMap = [];
            if (!empty($usernames) && class_exists(RadAcct::class)) {
                try {
                    $onlineRows = RadAcct::online()
                        ->fresh()
                        ->whereIn('username', $usernames)
                        ->orderByDesc('acctstarttime')
                        ->get(['username', 'acctstarttime', 'framedipaddress', 'callingstationid', 'nasipaddress', 'acctsessiontime', 'acctinputoctets', 'acctoutputoctets']);
                    foreach ($onlineRows as $row) {
                        $k = strtolower(trim((string) $row->username));
                        if (!isset($onlineMap[$k])) {
                            $onlineMap[$k] = $row;
                        }
                    }

                    $lastRows = RadAcct::whereIn('username', $usernames)
                        ->whereNotNull('acctstoptime')
                        ->orderByDesc('acctstoptime')
                        ->get(['username', 'acctstarttime', 'acctstoptime', 'framedipaddress', 'callingstationid', 'nasipaddress', 'acctsessiontime', 'acctterminatecause', 'acctinputoctets', 'acctoutputoctets']);
                    foreach ($lastRows as $row) {
                        $k = strtolower(trim((string) $row->username));
                        if (!isset($lastMap[$k])) {
                            $lastMap[$k] = $row;
                        }
                    }

                    $firstRows = RadAcct::whereIn('username', $usernames)
                        ->selectRaw('LOWER(TRIM(username)) as ukey, MIN(acctstarttime) as first_start')
                        ->groupBy('ukey')
                        ->get();
                    foreach ($firstRows as $fr) {
                        if (!empty($fr->first_start)) {
                            $firstStartMap[(string) $fr->ukey] = $fr->first_start;
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Dashboard quickLookup voucher radacct skipped: ' . $e->getMessage());
                }
            }

            $parseDurationSeconds = static function (?string $dur): ?int {
                if (!$dur) {
                    return null;
                }
                if (\App\Models\VoucherProfile::isUnlimitedDuration($dur) || stripos($dur, 'pelanggan') !== false) {
                    return null;
                }
                if (preg_match('/(\d+)\s*(hari|day|days|d)\b/i', $dur, $m)) {
                    return ((int) $m[1]) * 86400;
                }
                if (preg_match('/(\d+)\s*(jam|hour|hours|h)\b/i', $dur, $m)) {
                    return ((int) $m[1]) * 3600;
                }
                if (preg_match('/(\d+)\s*(menit|mnt|min|m)\b/i', $dur, $m)) {
                    return ((int) $m[1]) * 60;
                }
                return null;
            };

            $items = $vouchers->map(function (Voucher $v) use ($onlineMap, $lastMap, $firstStartMap, $tz, $formatDuration, $parseDurationSeconds) {
                $uKey = strtolower(trim((string) ($v->username ?: $v->code)));
                $cKey = strtolower(trim((string) $v->code));
                $activeSession = $onlineMap[$uKey] ?? $onlineMap[$cKey] ?? null;
                $lastSession = $lastMap[$uKey] ?? $lastMap[$cKey] ?? null;
                $firstStart = $firstStartMap[$uKey] ?? $firstStartMap[$cKey] ?? null;

                $isOnline = !is_null($activeSession);
                $usedAtRaw = $firstStart ?: ($v->used_at ? $v->used_at->toDateTimeString() : null);
                $usedAtCarbon = $usedAtRaw ? Carbon::parse($usedAtRaw, $tz)->timezone($tz) : null;

                $durLabel = (string) ($v->profile?->duration ?? '-');
                $durSec = $parseDurationSeconds($durLabel);
                $expiresAtCarbon = ($usedAtCarbon && $durSec) ? $usedAtCarbon->copy()->addSeconds($durSec) : null;

                $effectiveStatus = strtolower((string) ($v->status ?? 'available'));
                if ($isOnline) {
                    $effectiveStatus = 'online';
                } elseif ($expiresAtCarbon && $expiresAtCarbon->isPast() && $effectiveStatus !== 'available') {
                    $effectiveStatus = 'expired';
                }

                $sessionRef = $activeSession ?: $lastSession;
                $uptimeSec = null;
                if ($activeSession && !empty($activeSession->acctstarttime)) {
                    $uptimeSec = max(0, Carbon::now($tz)->timestamp - Carbon::parse($activeSession->acctstarttime, $tz)->timestamp);
                } elseif ($lastSession && !empty($lastSession->acctsessiontime)) {
                    $uptimeSec = (int) $lastSession->acctsessiontime;
                }

                $ownerName = $v->reseller?->outlet_name
                    ?: ($v->reseller?->user?->name
                        ?? $v->reseller?->customer?->name
                        ?? ($v->customer?->name ? ('Pelanggan: ' . $v->customer->name) : 'Kantor Pusat'));

                $expiresLabel = '-';
                if (\App\Models\VoucherProfile::isUnlimitedDuration($durLabel)) {
                    $expiresLabel = 'Unlimited';
                } elseif (stripos($durLabel, 'pelanggan') !== false) {
                    $expiresLabel = 'Mengikuti Pelanggan';
                } elseif ($expiresAtCarbon) {
                    $expiresLabel = $expiresAtCarbon->translatedFormat('d M Y, H:i') . ' WIB';
                } elseif ($effectiveStatus === 'available') {
                    $expiresLabel = 'Belum diaktifkan';
                }

                $lastSeenLabel = '-';
                if ($isOnline && !empty($activeSession->acctstarttime)) {
                    $lastSeenLabel = 'Login ' . Carbon::parse($activeSession->acctstarttime, $tz)->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB';
                } elseif ($lastSession && !empty($lastSession->acctstoptime)) {
                    $lastSeenLabel = Carbon::parse($lastSession->acctstoptime, $tz)->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB';
                }

                return [
                    'id' => $v->id,
                    'type' => 'voucher',
                    'code' => (string) $v->code,
                    'username' => (string) ($v->username ?: $v->code),
                    'password' => (string) ($v->password ?: $v->code),
                    'status' => $effectiveStatus,
                    'raw_status' => (string) ($v->status ?? 'available'),
                    'is_free' => (bool) ($v->is_free || $v->profile?->is_customer_free),
                    'profile_name' => (string) ($v->profile?->name ?? 'Hotspot Reguler'),
                    'duration' => $durLabel,
                    'limit_rate' => (string) ($v->profile?->limit_rate ?: '-'),
                    'shared_users' => (int) ($v->profile?->shared_users ?? 1),
                    'owner_name' => (string) $ownerName,
                    'buyer_name' => (string) ($v->buyer_name ?: ($v->customer?->name ?? '-')),
                    'buyer_phone' => (string) ($v->buyer_phone ?: ($v->customer?->phone ?? '-')),
                    'used_at_label' => $usedAtCarbon ? ($usedAtCarbon->translatedFormat('d M Y, H:i') . ' WIB') : 'Belum dipakai',
                    'expires_at_label' => $expiresLabel,
                    'is_online' => $isOnline,
                    'ip_address' => (string) ($sessionRef?->framedipaddress ?: '-'),
                    'mac_address' => (string) ($sessionRef?->callingstationid ?: '-'),
                    'nas_ip' => (string) ($sessionRef?->nasipaddress ?: '-'),
                    'uptime_label' => $formatDuration($uptimeSec),
                    'last_seen_label' => $lastSeenLabel,
                    'disconnect_cause' => $isOnline ? 'Sesi Aktif' : (string) ($lastSession?->acctterminatecause ?: ($effectiveStatus === 'available' ? 'Belum pernah login' : 'Offline')),
                    'download_mb' => $sessionRef ? round(((float) ($sessionRef->acctoutputoctets ?? 0)) / 1048576, 1) : 0,
                    'upload_mb' => $sessionRef ? round(((float) ($sessionRef->acctinputoctets ?? 0)) / 1048576, 1) : 0,
                ];
            })->values();

            return response()->json([
                'success' => true,
                'mode' => 'voucher',
                'count' => $items->count(),
                'items' => $items,
            ]);
        }

        // ── MODE 2: PELANGGAN / PPPoE ─────────────────────────────────────────
        $areaId = $request->input('area_id', 'all');

        $customerQuery = Customer::query()
            ->with([
                'package:id,name,speed_mbps',
                'areaModel:id,name',
                'ont:id,customer_id,odp_id,port_number,serial_number,rx_power,access_mode,pppoe_user,hotspot_user',
                'ont.odp:id,name',
            ]);

        $canViewAllAreas = $user && (
            (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super admin')))
            || in_array($userRole, ['admin', 'super admin'], true)
            || (method_exists($user, 'can') && ($user->can('dashboard_view_all') || $user->can('customers_all_view_all')))
        );

        $userAccessibleAreaIds = ($user && method_exists($user, 'getAccessibleAreaIds')) ? $user->getAccessibleAreaIds() : [];
        if (!$canViewAllAreas) {
            if (count($userAccessibleAreaIds) > 0) {
                $customerQuery->whereIn('area_id', $userAccessibleAreaIds);
            } else {
                $customerQuery->whereRaw('1 = 0');
            }
        }

        if (is_numeric($areaId) && (int) $areaId > 0) {
            $customerQuery->where('area_id', (int) $areaId);
        }

        $customerQuery->where(function ($sub) use ($query) {
            $sub->where('name', 'like', "%{$query}%")
                ->orWhere('customer_code', 'like', "%{$query}%")
                ->orWhere('phone', 'like', "%{$query}%")
                ->orWhere('address', 'like', "%{$query}%")
                ->orWhereHas('ont', function ($oq) use ($query) {
                    $oq->where('pppoe_user', 'like', "%{$query}%")
                        ->orWhere('hotspot_user', 'like', "%{$query}%")
                        ->orWhere('serial_number', 'like', "%{$query}%");
                });
        });

        $customers = $customerQuery
            ->orderByRaw("CASE
                WHEN customer_code = ? THEN 1
                WHEN name LIKE ? THEN 2
                WHEN customer_code LIKE ? THEN 3
                ELSE 4
            END", [$query, "{$query}%", "{$query}%"])
            ->limit(10)
            ->get();

        $custIds = $customers->pluck('id')->all();
        $unpaidCounts = [];
        if (!empty($custIds)) {
            $unpaidRows = Invoice::whereIn('customer_id', $custIds)
                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->selectRaw('customer_id, COUNT(*) as cnt')
                ->groupBy('customer_id')
                ->get();
            foreach ($unpaidRows as $ur) {
                $unpaidCounts[(int) $ur->customer_id] = (int) $ur->cnt;
            }
        }

        $radUsernames = [];
        foreach ($customers as $c) {
            foreach ([$c->ont?->pppoe_user, $c->ont?->hotspot_user, $c->customer_code] as $cand) {
                $clean = trim((string) $cand);
                if ($clean !== '') {
                    $radUsernames[] = $clean;
                }
            }
        }
        $radUsernames = array_values(array_unique($radUsernames));

        $onlineMap = [];
        $lastMap = [];
        if (!empty($radUsernames) && class_exists(RadAcct::class)) {
            try {
                $onlineRows = RadAcct::online()
                    ->fresh()
                    ->whereIn('username', $radUsernames)
                    ->orderByDesc('acctstarttime')
                    ->get(['username', 'acctstarttime', 'framedipaddress', 'callingstationid', 'nasipaddress', 'acctsessiontime', 'acctinputoctets', 'acctoutputoctets']);
                foreach ($onlineRows as $row) {
                    $k = strtolower(trim((string) $row->username));
                    if (!isset($onlineMap[$k])) {
                        $onlineMap[$k] = $row;
                    }
                }

                $lastRows = RadAcct::whereIn('username', $radUsernames)
                    ->whereNotNull('acctstoptime')
                    ->orderByDesc('acctstoptime')
                    ->get(['username', 'acctstoptime', 'framedipaddress', 'callingstationid', 'nasipaddress', 'acctsessiontime', 'acctterminatecause', 'acctinputoctets', 'acctoutputoctets']);
                foreach ($lastRows as $row) {
                    $k = strtolower(trim((string) $row->username));
                    if (!isset($lastMap[$k])) {
                        $lastMap[$k] = $row;
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Dashboard quickLookup customer radacct skipped: ' . $e->getMessage());
            }
        }

        $items = $customers->map(function (Customer $c) use ($onlineMap, $lastMap, $unpaidCounts, $tz, $formatDuration) {
            $keys = array_filter([
                strtolower(trim((string) ($c->ont?->pppoe_user ?? ''))),
                strtolower(trim((string) ($c->ont?->hotspot_user ?? ''))),
                strtolower(trim((string) ($c->customer_code ?? ''))),
            ]);

            $activeSession = null;
            $lastSession = null;
            foreach ($keys as $k) {
                if (!$activeSession && isset($onlineMap[$k])) {
                    $activeSession = $onlineMap[$k];
                }
                if (!$lastSession && isset($lastMap[$k])) {
                    $lastSession = $lastMap[$k];
                }
            }

            $isOnline = !is_null($activeSession);
            $sessionRef = $activeSession ?: $lastSession;

            $uptimeSec = null;
            if ($activeSession && !empty($activeSession->acctstarttime)) {
                $uptimeSec = max(0, Carbon::now($tz)->timestamp - Carbon::parse($activeSession->acctstarttime, $tz)->timestamp);
            } elseif ($lastSession && !empty($lastSession->acctsessiontime)) {
                $uptimeSec = (int) $lastSession->acctsessiontime;
            }

            $lastSeenLabel = '-';
            if ($isOnline && !empty($activeSession->acctstarttime)) {
                $lastSeenLabel = 'Online sejak ' . Carbon::parse($activeSession->acctstarttime, $tz)->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB';
            } elseif ($lastSession && !empty($lastSession->acctstoptime)) {
                $lastSeenLabel = 'Putus ' . Carbon::parse($lastSession->acctstoptime, $tz)->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB';
            }

            $waNumber = preg_replace('/[^0-9]/', '', (string) ($c->phone ?? ''));
            if (\Illuminate\Support\Str::startsWith($waNumber, '0')) {
                $waNumber = '62' . substr($waNumber, 1);
            }

            $pppoeUser = trim((string) ($c->ont?->pppoe_user ?? ''));
            $hotspotUser = trim((string) ($c->ont?->hotspot_user ?? ''));
            $accessMode = $c->ont?->access_mode
                ? strtoupper((string) $c->ont->access_mode)
                : ($pppoeUser !== '' ? 'PPPOE' : ($hotspotUser !== '' ? 'HOTSPOT' : '-'));

            return [
                'id' => $c->id,
                'type' => 'customer',
                'customer_code' => (string) ($c->customer_code ?: '-'),
                'name' => (string) $c->name,
                'initial' => strtoupper(mb_substr((string) $c->name, 0, 1)),
                'phone' => (string) ($c->phone ?: '-'),
                'wa_url' => $waNumber ? "https://wa.me/{$waNumber}" : null,
                'address' => (string) ($c->address ?: '-'),
                'status' => (string) ($c->status ?? '-'),
                'service_status' => (string) ($c->service_status ?? 'active'),
                'area_name' => (string) ($c->areaModel?->name ?? $c->area ?? '-'),
                'package_name' => (string) ($c->package?->name ?? '-'),
                'speed_mbps' => $c->package?->speed_mbps ? ($c->package->speed_mbps . ' Mbps') : null,
                'access_mode' => $accessMode,
                'pppoe_user' => $pppoeUser ?: ($hotspotUser ?: '-'),
                'ont_sn' => (string) ($c->ont?->serial_number ?: '-'),
                'rx_power' => $c->ont?->rx_power !== null && $c->ont?->rx_power !== '' ? (string) $c->ont->rx_power : null,
                'odp_name' => (string) ($c->ont?->odp?->name ?: '-'),
                'port_number' => $c->ont?->port_number ? ('Port ' . $c->ont->port_number) : null,
                'activation_date' => $c->activation_date ? Carbon::parse($c->activation_date)->translatedFormat('d M Y') : '-',
                'unpaid_count' => $unpaidCounts[(int) $c->id] ?? 0,
                'is_online' => $isOnline,
                'ip_address' => (string) ($sessionRef?->framedipaddress ?: '-'),
                'mac_address' => (string) ($sessionRef?->callingstationid ?: '-'),
                'nas_ip' => (string) ($sessionRef?->nasipaddress ?: '-'),
                'uptime_label' => $formatDuration($uptimeSec),
                'last_seen_label' => $lastSeenLabel,
                'disconnect_cause' => $isOnline ? 'Koneksi Aktif' : (string) ($lastSession?->acctterminatecause ?: 'Tidak ada sesi aktif'),
                'download_mb' => $sessionRef ? round(((float) ($sessionRef->acctoutputoctets ?? 0)) / 1048576, 1) : 0,
                'upload_mb' => $sessionRef ? round(((float) ($sessionRef->acctinputoctets ?? 0)) / 1048576, 1) : 0,
                'detail_url' => '/customers/' . $c->id,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'mode' => 'customer',
            'count' => $items->count(),
            'items' => $items,
        ]);
    }

    /**
     * Format satu item sesi koneksi (Carbon WIB + diffForHumans + WhatsApp URL) HANYA untuk baris yang tampil.
     */
    private function formatRealtimeFeedItem(array $item): array
    {
        if (!empty($item['_formatted'])) {
            return $item;
        }

        $tz = 'Asia/Jakarta';
        $eventTs = (int) ($item['event_ts'] ?? 0);
        $eventTime = $eventTs > 0 ? Carbon::createFromTimestamp($eventTs, $tz) : Carbon::now($tz);
        $mode = $item['time_mode'] ?? 'down_none';

        if ($mode === 'online_session') {
            $fullTimeStr = $eventTime->translatedFormat('d M Y, H:i:s') . ' WIB';
            $timeAgoStr = 'Aktif ' . $eventTime->diffForHumans(null, true);
        } elseif ($mode === 'online_router') {
            $actLabel = !empty($item['activation_date'])
                ? Carbon::parse($item['activation_date'])->timezone($tz)->translatedFormat('d M Y')
                : 'Live';
            $fullTimeStr = "Sesi Aktif ({$actLabel})";
            $timeAgoStr = 'Sedang Online (Live Router)';
        } elseif ($mode === 'down_session') {
            $fullTimeStr = $eventTime->translatedFormat('d M Y, H:i:s') . ' WIB';
            $timeAgoStr = 'Down ' . $eventTime->diffForHumans();
        } elseif ($mode === 'hotspot') {
            $fullTimeStr = $eventTime->translatedFormat('d M Y, H:i:s') . ' WIB';
            $timeAgoStr = $eventTime->diffForHumans();
        } else {
            $fullTimeStr = !empty($item['activation_date'])
                ? 'Aktivasi: ' . Carbon::parse($item['activation_date'])->timezone($tz)->translatedFormat('d M Y')
                : 'Belum Tercatat Sesi';
            $timeAgoStr = 'Belum ada log disconnect RADIUS';
        }

        $waUrl = null;
        if (in_array(($item['service_type'] ?? 'pppoe'), ['pppoe', 'hotspot_member'], true) && !empty($item['phone']) && $item['phone'] !== '-') {
            $phoneClean = preg_replace('/[^0-9]/', '', (string) $item['phone']);
            if (str_starts_with($phoneClean, '0')) {
                $phoneClean = '62' . substr($phoneClean, 1);
            }
            if ($phoneClean !== '') {
                $waStatusText = ($item['status'] ?? '') === 'up'
                    ? 'aktif normal'
                    : ($mode === 'down_session'
                        ? "terputus sejak {$fullTimeStr}"
                        : 'sedang tidak terhubung (offline)');
                $waMsg = rawurlencode("Halo Bpk/Ibu {$item['name']} ({$item['customer_code']}), kami mendeteksi koneksi internet Anda {$waStatusText}. Apakah membutuhkan bantuan teknisi?");
                $waUrl = "https://wa.me/{$phoneClean}?text={$waMsg}";
            }
        }

        return [
            'id'               => $item['id'],
            'service_type'     => $item['service_type'],
            'access_label'     => $item['access_label'],
            'customer_code'    => $item['customer_code'],
            'name'             => $item['name'],
            'phone'            => $item['phone'],
            'username'         => $item['username'],
            'area_name'        => $item['area_name'],
            'odp_name'         => $item['odp_name'],
            'ip_address'       => $item['ip_address'],
            'mac_address'      => $item['mac_address'],
            'status'           => $item['status'],
            'has_real_event'   => $item['has_real_event'],
            'exact_timestamp'  => $eventTime->toIso8601String(),
            'full_time'        => $fullTimeStr,
            'time_ago'         => $timeAgoStr,
            'disconnect_cause' => $item['disconnect_cause'],
            'package_name'     => $item['package_name'],
            'whatsapp_url'     => $waUrl,
        ];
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
        bool $forceRefresh = false,
        int $feedPage = 1,
        int $feedPerPage = 10,
        string $tableStatus = 'all',
        ?int $maxFreshSeconds = null
    ): array {
        $user = $user ?? auth()->user();
        Carbon::setLocale('id');

        $canViewAllAreas = $user && (
            $user->hasRole('admin') ||
            $user->role === 'admin' ||
            $user->hasRole('super admin') ||
            $user->role === 'super admin' ||
            $user->can('dashboard_view_all') ||
            $user->can('customers_all_view_all')
        );

        $userAccessibleAreaIds = $user ? array_values(array_map('intval', $user->getAccessibleAreaIds())) : [];
        sort($userAccessibleAreaIds);
        $companyKey = $this->resolveActiveCompanyCacheKey($user);
        $rtVersion = (int) \Illuminate\Support\Facades\Cache::get("realtime_dash_ver_{$companyKey}", 1);

        // Cache dataset dasar per-scope (berbagi antar admin/NOC pada scope yang sama, bukan per user_id)
        $baseCacheKey = 'realtime_dash_v8_' . md5(json_encode([
            $companyKey,
            $rtVersion,
            $canViewAllAreas ? 'all' : $userAccessibleAreaIds,
            $areaId,
            $nasId,
            $period,
        ]));

        $ttlBase = $maxFreshSeconds !== null ? $maxFreshSeconds : 75;
        $bypassForPoll = false;
        if (!$forceRefresh && $maxFreshSeconds !== null) {
            $freshOrStale = \Illuminate\Support\Facades\Cache::get($baseCacheKey)
                ?? \Illuminate\Support\Facades\Cache::get($baseCacheKey . ':stale');
            if (!is_array($freshOrStale) || (time() - (int) ($freshOrStale['cached_at'] ?? 0)) >= $maxFreshSeconds) {
                $bypassForPoll = true;
            }
        }

        $base = app(\App\Services\RouterProbeCache::class)->rememberStaleWhileRevalidate(
            $baseCacheKey,
            $ttlBase,
            function () use ($user, $areaId, $nasId, $period, $canViewAllAreas, $userAccessibleAreaIds, $forceRefresh, $companyKey, $maxFreshSeconds) {
            Carbon::setLocale('id');

            $isSpecificNasFilter = is_numeric($nasId);
            $nasAreaIdsForFilter = null;
            if (!is_numeric($areaId) && $isSpecificNasFilter) {
                $nasAreaIdsForFilter = Router::where('nas_id', (int) $nasId)->whereNotNull('area_id')->pluck('area_id')->all();
            }

            // Scope filter helper untuk tabel dengan kolom area_id
            $applyAreaScope = function ($query, $tablePrefix = '', bool $includeNasFallback = true) use ($areaId, $nasAreaIdsForFilter, $canViewAllAreas, $userAccessibleAreaIds) {
                $col = $tablePrefix ? "{$tablePrefix}.area_id" : 'area_id';
                if (!$canViewAllAreas) $query->whereIn($col, $userAccessibleAreaIds ?: [0]);
                if (is_numeric($areaId)) {
                    $query->where($col, (int) $areaId);
                } elseif ($includeNasFallback && !empty($nasAreaIdsForFilter)) {
                    $query->whereIn($col, $nasAreaIdsForFilter);
                }
                return $query;
            };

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
            $capacityService = app(RouterCapacityService::class);
            $allowedNasIds = $capacityService->nasIdsForScope($areaId, $canViewAllAreas, $userAccessibleAreaIds);
            $realTraffic = $trafficService->getRealTraffic($nasId, $allowedNasIds, $forceRefresh, $maxFreshSeconds);

            // ── 1. Ambil Sesi RADIUS Online & Disconnect Terakhir (Flat toBase, nol hidrasi Eloquent) ──
            $onlineLookup = [];
            $lastDisconnectLookup = [];
            $scopedNas = Nas::forCurrentCompany()
                ->when($allowedNasIds !== null, fn ($q) => $q->whereIn('id', $allowedNasIds ?: [0]))
                ->when(is_numeric($nasId), fn ($q) => $q->where('id', (int) $nasId))
                ->when(!is_numeric($nasId) && !in_array($nasId, [null, '', 'all'], true), fn ($q) => $q->whereRaw('1 = 0'))
                ->get();
            $nasAddresses = $scopedNas->flatMap(fn ($nas) => $nas->accountingAddresses())->unique()->values()->all();
            $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
            $isScopedToCompany = app()->has('forced_company_id')
                || (session('active_company_id') && session('active_company_id') !== 'all')
                || $activeCompanyId > 1;
            $hasNasScopeFilter = ($allowedNasIds !== null || is_numeric($nasId) || $isScopedToCompany);
            $shouldFilterByNasIp = $hasNasScopeFilter && !empty($nasAddresses);
            $hasEmptyNasScope = $hasNasScopeFilter && empty($nasAddresses);

            // Hanya strip @realm jika '@' berada di tengah username (posisi > 0), bukan prefix seperti '@VIR576'
            $stripRealm = static function (string $u): string {
                $atPos = strpos($u, '@');
                return ($atPos !== false && $atPos > 0) ? substr($u, 0, $atPos) : $u;
            };
            $normalizeValidMac = static function (?string $raw): ?string {
                if (empty($raw)) return null;
                $clean = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) $raw));
                if (strlen($clean) !== 12 || $clean === '000000000000' || $clean === 'ffffffffffff') {
                    return null;
                }
                return $clean;
            };

            try {
                if (class_exists(RadAcct::class) && !$hasEmptyNasScope) {
                    $radQuery = RadAcct::online()->fresh()->orderByDesc('acctstarttime');
                    if ($shouldFilterByNasIp) {
                        $radQuery->whereIn('nasipaddress', $nasAddresses);
                    }
                    $radOnlineRows = $radQuery->toBase()->get([
                        'username', 'framedipaddress', 'callingstationid', 'acctstarttime',
                    ]);

                    foreach ($radOnlineRows as $rs) {
                        $rawUser = trim((string) $rs->username);
                        if ($rawUser === '') continue;
                        $k = strtolower($rawUser);
                        $kNoRealm = $stripRealm($k);
                        if (!isset($onlineLookup[$k])) $onlineLookup[$k] = $rs;
                        if ($kNoRealm !== '' && $kNoRealm !== $k && !isset($onlineLookup[$kNoRealm])) {
                            $onlineLookup[$kNoRealm] = $rs;
                        }
                        if ($cleanMac = $normalizeValidMac($rs->callingstationid ?? null)) {
                            if (!isset($onlineLookup['mac_' . $cleanMac])) {
                                $onlineLookup['mac_' . $cleanMac] = $rs;
                            }
                        }
                    }

                    // Sesi disconnect terakhir per username (flat toBase, dibatasi 2.000 terbaru)
                    $lastDisconnectQuery = RadAcct::whereNotNull('acctstoptime');
                    if ($shouldFilterByNasIp) {
                        $lastDisconnectQuery->whereIn('nasipaddress', $nasAddresses);
                    }
                    $lastDisconnectRows = $lastDisconnectQuery
                        ->orderByDesc('acctstoptime')
                        ->limit(2000)
                        ->toBase()
                        ->get(['username', 'acctstoptime', 'callingstationid', 'framedipaddress', 'acctterminatecause']);

                    foreach ($lastDisconnectRows as $ld) {
                        $rawUser = trim((string) $ld->username);
                        if ($rawUser === '') continue;
                        $k = strtolower($rawUser);
                        $kNoRealm = $stripRealm($k);
                        if (!isset($lastDisconnectLookup[$k])) $lastDisconnectLookup[$k] = $ld;
                        if ($kNoRealm !== '' && $kNoRealm !== $k && !isset($lastDisconnectLookup[$kNoRealm])) {
                            $lastDisconnectLookup[$kNoRealm] = $ld;
                        }
                        if ($cleanMac = $normalizeValidMac($ld->callingstationid ?? null)) {
                            if (!isset($lastDisconnectLookup['mac_' . $cleanMac])) {
                                $lastDisconnectLookup['mac_' . $cleanMac] = $ld;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {}

            // Peta kepemilikan user per NAS saat filter Router NAS spesifik dipilih (lintas area tetap akurat!)
            $nasOwnedUserMap = [];
            $allRadUsersMap = [];
            if ($isSpecificNasFilter && !$hasEmptyNasScope && !empty($nasAddresses)) {
                try {
                    $nasIpSet = array_flip($nasAddresses);
                    $latestNasRows = \Illuminate\Support\Facades\DB::connection('radius')->select(
                        'SELECT r.username, r.nasipaddress FROM radacct r INNER JOIN (SELECT username, MAX(radacctid) AS max_id FROM radacct GROUP BY username) latest ON latest.max_id = r.radacctid'
                    );
                    foreach ($latestNasRows as $lr) {
                        $rawU = trim((string) ($lr->username ?? ''));
                        if ($rawU === '') continue;
                        $k = strtolower($rawU);
                        $kNoRealm = $stripRealm($k);
                        $allRadUsersMap[$k] = true;
                        if ($kNoRealm !== '' && $kNoRealm !== $k) {
                            $allRadUsersMap[$kNoRealm] = true;
                        }
                        if (isset($nasIpSet[(string) ($lr->nasipaddress ?? '')])) {
                            $nasOwnedUserMap[$k] = true;
                            if ($kNoRealm !== '' && $kNoRealm !== $k) {
                                $nasOwnedUserMap[$kNoRealm] = true;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[DashboardRealtime] latestNasPerUser lookup failed: ' . $e->getMessage());
                }
            }

            // O(1) hash map untuk pencocokan sesi aktif RouterOS
            $activeRouterMap = [];
            foreach (($realTraffic['active_ppp_users'] ?? []) as $u) {
                $k = strtolower(trim((string) $u));
                if ($k !== '') {
                    $activeRouterMap[$k] = true;
                    if ($isSpecificNasFilter) {
                        $nasOwnedUserMap[$k] = true;
                        $kNoRealm = $stripRealm($k);
                        if ($kNoRealm !== '' && $kNoRealm !== $k) $nasOwnedUserMap[$kNoRealm] = true;
                    }
                }
            }
            $activeHotspotMap = [];
            $activeHotspotDisplay = [];
            foreach (($realTraffic['active_hotspot_users'] ?? []) as $u) {
                $rawDisp = trim((string) $u);
                $k = strtolower($rawDisp);
                if ($k !== '') {
                    $activeRouterMap[$k] = true;
                    $activeHotspotMap[$k] = true;
                    $activeHotspotDisplay[$k] ??= $rawDisp;
                    if ($isSpecificNasFilter) {
                        $nasOwnedUserMap[$k] = true;
                        $kNoRealm = $stripRealm($k);
                        if ($kNoRealm !== '' && $kNoRealm !== $k) $nasOwnedUserMap[$kNoRealm] = true;
                    }
                }
            }
            if ($isSpecificNasFilter) {
                foreach (array_keys($onlineLookup) as $ok) {
                    if (!str_starts_with($ok, 'mac_')) {
                        $nasOwnedUserMap[$ok] = true;
                    }
                }
            }

            // ── 2. Data Pelanggan PPPoE / Member Hotspot via Flat SQL JOIN (0 hidrasi Eloquent) ──
            $custQuery = Customer::query()
                ->join('onts', function ($join) {
                    $join->on('onts.customer_id', '=', 'customers.id')
                        ->where(function ($q) {
                            $q->whereNull('onts.status')->orWhere('onts.status', '!=', 'rusak');
                        });
                })
                ->leftJoin('internet_packages as pkg', 'pkg.id', '=', 'customers.package_id')
                ->leftJoin('areas as ar', 'ar.id', '=', 'customers.area_id')
                ->leftJoin('odps', 'odps.id', '=', 'onts.odp_id')
                ->whereNotNull('customers.package_id')
                ->whereIn('customers.status', ['active', 'suspended'])
                ->where(function ($q) {
                    $q->whereNull('pkg.access_mode')->orWhere('pkg.access_mode', '!=', 'voucher');
                });
            // Saat filter Router NAS spesifik dipilih tanpa filter area eksplisit, jangan potong lintas area berdasarkan area_id router saja
            $applyAreaScope($custQuery, 'customers', !$isSpecificNasFilter);

            $rawCustomers = $custQuery
                ->orderByDesc('onts.id')
                ->applyScopes()
                ->toBase()
                ->get([
                    'customers.id',
                    'customers.area_id',
                    'customers.customer_code',
                    'customers.name',
                    'customers.phone',
                    'customers.status',
                    'customers.service_status',
                    'customers.activation_date',
                    'customers.created_at',
                    'onts.pppoe_user',
                    'onts.hotspot_user',
                    'onts.mac_address',
                    'onts.access_mode as ont_access_mode',
                    'pkg.name as package_name',
                    'pkg.access_mode as pkg_access_mode',
                    'ar.name as area_name',
                    'odps.name as odp_name',
                ]);

            $pppoeRaw = [];
            $hotspotMemberRaw = [];
            $seenCust = [];
            $matchedCustomerKeys = [];
            $pppoeOnlineCount = 0;
            $pppoeDownCount = 0;
            $pppoeIsolirCount = 0;
            $memberHotspotOnlineCount = 0;
            $memberHotspotDownCount = 0;
            $memberHotspotIsolirCount = 0;

            $causeLabels = [
                'User-Request'    => 'Klien Memutuskan Koneksi (User-Request)',
                'Lost-Carrier'    => 'Kabel Fiber Putus / ONT Padam (Lost-Carrier)',
                'Session-Timeout' => 'Batas Waktu Sesi Habis (Session-Timeout)',
                'Admin-Reset'     => 'Direset Admin / Sistem (Admin-Reset)',
                'NAS-Request'     => 'Permintaan Router NAS (NAS-Request)',
                'Port-Error'      => 'Gangguan Port / Fisik (Port-Error)',
            ];

            foreach ($rawCustomers as $c) {
                if (isset($seenCust[$c->id])) continue;
                $seenCust[$c->id] = true;

                $modeRaw = strtolower((string) ($c->pkg_access_mode ?? $c->ont_access_mode ?? 'pppoe'));
                $isMemberHotspot = str_contains($modeRaw, 'hotspot');
                $primaryUser = $isMemberHotspot
                    ? ($c->hotspot_user ?: $c->pppoe_user ?: $c->customer_code)
                    : ($c->pppoe_user ?: $c->hotspot_user ?: $c->customer_code);

                $s = null;
                $matchedRouterOnline = false;
                $last = null;

                foreach ([$primaryUser, $c->pppoe_user, $c->hotspot_user, $c->customer_code] as $cand) {
                    if ($cand === null || $cand === '') continue;
                    $candKey = strtolower(trim((string) $cand));
                    if ($candKey === '') continue;
                    $candNoRealm = $stripRealm($candKey);
                    $matchedCustomerKeys[$candKey] = true;
                    if ($candNoRealm !== '' && $candNoRealm !== $candKey) {
                        $matchedCustomerKeys[$candNoRealm] = true;
                    }

                    if (!$s) {
                        if (isset($onlineLookup[$candKey])) {
                            $s = $onlineLookup[$candKey];
                        } elseif ($candNoRealm !== '' && $candNoRealm !== $candKey && isset($onlineLookup[$candNoRealm])) {
                            $s = $onlineLookup[$candNoRealm];
                        } elseif (isset($activeRouterMap[$candKey]) || ($candNoRealm !== '' && $candNoRealm !== $candKey && isset($activeRouterMap[$candNoRealm]))) {
                            $matchedRouterOnline = true;
                        }
                    }
                    if (!$last) {
                        if (isset($lastDisconnectLookup[$candKey])) {
                            $last = $lastDisconnectLookup[$candKey];
                        } elseif ($candNoRealm !== '' && $candNoRealm !== $candKey && isset($lastDisconnectLookup[$candNoRealm])) {
                            $last = $lastDisconnectLookup[$candNoRealm];
                        }
                    }
                    if ($s && $last) break;
                }

                if ((!$s || !$last) && ($cleanMac = $normalizeValidMac($c->mac_address ?? null))) {
                    if (!$s && isset($onlineLookup['mac_' . $cleanMac])) $s = $onlineLookup['mac_' . $cleanMac];
                    if (!$last && isset($lastDisconnectLookup['mac_' . $cleanMac])) $last = $lastDisconnectLookup['mac_' . $cleanMac];
                }

                $isOnline = !is_null($s) || $matchedRouterOnline;
                $isIsolir = ($c->status === 'suspended') || ($c->service_status === 'isolir');

                // Saat filter Router NAS spesifik aktif, hanya sertakan pelanggan yang benar-benar terhubung / terakhir tercatat di NAS ini
                // (atau pelanggan baru tanpa riwayat RADIUS yang berada di area default router tersebut)
                if ($isSpecificNasFilter && !$isOnline) {
                    if ($hasEmptyNasScope) {
                        continue;
                    }
                    $belongsToSelectedNas = false;
                    $hasAnyRadHistory = false;
                    foreach ([$primaryUser, $c->pppoe_user, $c->hotspot_user, $c->customer_code] as $cand) {
                        if ($cand === null || $cand === '') continue;
                        $candKey = strtolower(trim((string) $cand));
                        if ($candKey === '') continue;
                        $candNoRealm = $stripRealm($candKey);
                        if (isset($nasOwnedUserMap[$candKey]) || ($candNoRealm !== '' && isset($nasOwnedUserMap[$candNoRealm]))) {
                            $belongsToSelectedNas = true;
                            break;
                        }
                        if (isset($allRadUsersMap[$candKey]) || ($candNoRealm !== '' && isset($allRadUsersMap[$candNoRealm]))) {
                            $hasAnyRadHistory = true;
                        }
                    }
                    if (!$belongsToSelectedNas) {
                        $inFallbackArea = !empty($nasAreaIdsForFilter) && in_array((int) ($c->area_id ?? 0), array_map('intval', $nasAreaIdsForFilter), true);
                        if ($hasAnyRadHistory || !$inFallbackArea) {
                            continue;
                        }
                    }
                }

                if ($isIsolir) {
                    $statusKey = 'isolir';
                    if ($isMemberHotspot) {
                        $memberHotspotIsolirCount++;
                    } else {
                        $pppoeIsolirCount++;
                    }
                } elseif ($isOnline) {
                    $statusKey = 'up';
                    if ($isMemberHotspot) {
                        $memberHotspotOnlineCount++;
                    } else {
                        $pppoeOnlineCount++;
                    }
                } else {
                    $statusKey = 'down';
                    if ($isMemberHotspot) {
                        $memberHotspotDownCount++;
                    } else {
                        $pppoeDownCount++;
                    }
                }

                $hasRealSessionTime = $isOnline ? !empty($s?->acctstarttime) : !empty($last?->acctstoptime);
                if ($isOnline) {
                    if (!empty($s?->acctstarttime)) {
                        $eventTs = (int) strtotime((string) $s->acctstarttime);
                        $timeMode = 'online_session';
                    } else {
                        $eventTs = (int) strtotime((string) ($c->activation_date ?: $c->created_at ?: 'now'));
                        $timeMode = 'online_router';
                    }
                } elseif (!empty($last?->acctstoptime)) {
                    $eventTs = (int) strtotime((string) $last->acctstoptime);
                    $timeMode = 'down_session';
                } else {
                    $eventTs = (int) strtotime((string) ($c->activation_date ?: $c->created_at ?: '2026-01-01'));
                    $timeMode = 'down_none';
                }

                $cause = $last?->acctterminatecause ?? null;
                if ($isIsolir && !$isOnline) {
                    $causeDesc = 'Layanan Diisolir (Suspended)';
                } elseif ($isOnline) {
                    $causeDesc = 'Koneksi Normal (Sesi Aktif)';
                } elseif ($cause && isset($causeLabels[$cause])) {
                    $causeDesc = $causeLabels[$cause];
                } elseif (!empty($last?->acctstoptime)) {
                    $causeDesc = 'Koneksi Terputus (' . ($cause ?: 'Offline') . ')';
                } else {
                    $causeDesc = 'Belum Terhubung / Offline';
                }

                $rowItem = [
                    'id'               => $c->id,
                    'service_type'     => $isMemberHotspot ? 'hotspot_member' : 'pppoe',
                    'access_label'     => $isMemberHotspot ? 'MEMBER HOTSPOT' : 'PPPOE',
                    'customer_code'    => (string) ($c->customer_code ?? '-'),
                    'name'             => (string) ($c->name ?? 'Pelanggan'),
                    'phone'            => (string) ($c->phone ?? '-'),
                    'username'         => (string) ($primaryUser ?? '-'),
                    'area_name'        => (string) ($c->area_name ?? 'Default Area'),
                    'odp_name'         => (string) ($c->odp_name ?? 'Belum Ada ODP'),
                    'ip_address'       => (string) ($s?->framedipaddress ?? $last?->framedipaddress ?? '-'),
                    'mac_address'      => (string) ($s?->callingstationid ?? $last?->callingstationid ?? $c->mac_address ?? '-'),
                    'status'           => $statusKey,
                    'has_real_event'   => $hasRealSessionTime,
                    'event_ts'         => $eventTs,
                    'time_mode'        => $timeMode,
                    'activation_date'  => $c->activation_date,
                    'disconnect_cause' => $causeDesc,
                    'package_name'     => (string) ($c->package_name ?? 'Paket Reguler'),
                ];

                if ($isMemberHotspot) {
                    $hotspotMemberRaw[] = $rowItem;
                } else {
                    $pppoeRaw[] = $rowItem;
                }
            }

            $sortByEvent = static function ($a, $b) {
                $realCmp = ((int) $b['has_real_event']) <=> ((int) $a['has_real_event']);
                return $realCmp !== 0 ? $realCmp : ($b['event_ts'] <=> $a['event_ts']);
            };
            usort($pppoeRaw, $sortByEvent);
            usort($hotspotMemberRaw, $sortByEvent);

            $pppoeTotal = count($pppoeRaw);
            $pppoeUptimeRate = $pppoeTotal > 0 ? round(($pppoeOnlineCount / $pppoeTotal) * 100, 1) : 100;

            $memberHotspotTotal = count($hotspotMemberRaw);
            $memberHotspotUptimeRate = $memberHotspotTotal > 0 ? round(($memberHotspotOnlineCount / $memberHotspotTotal) * 100, 1) : 100;

            // ── 3. Data Hotspot & Voucher Terjual Hari Ini ──────────────────────────────
            $hotspotRaw = [];
            $hotspotOnlineCount = 0;
            $hotspotOnlinePaidCount = 0;
            $hotspotOnlineFreeCount = 0;
            $hotspotOnlineExternalCount = 0;
            $hotspotDownCount = 0;
            $voucherAvailableCount = 0;
            $voucherSalesToday = 0;
            $voucherCountToday = 0;
            $voucherBreakdown = [];
            $recentVouchers = [];
            $expiredVoucherCount = 0;
            $expiredDeletableCount = 0;
            $expiredProtectedCount = 0;
            $expiredVouchersList = [];

            try {
                if (class_exists(Voucher::class)) {
                    // Throttle expire sync maksimal 1x per 60 detik per-company agar tidak memblokir tenant lain
                    if (\Illuminate\Support\Facades\Cache::add("rt_voucher_expire_lock_{$companyKey}", 1, 60)) {
                        try {
                            \App\Http\Controllers\VoucherController::checkAndExpireVouchers();
                        } catch (\Throwable $e) {}
                    }

                    $resolveVoucherReseller = static function ($reseller): string {
                        if (!$reseller) return 'Admin / Langsung';
                        return $reseller->outlet_name ?: ($reseller->user?->name ?? $reseller->customer?->name ?? ('Mitra #' . $reseller->id));
                    };

                    $notRenewalArchive = static function ($q) {
                        $q->whereNull('vouchers.is_renewal_archive')
                          ->orWhere('vouchers.is_renewal_archive', false);
                    };

                    $bulkExpiredEligibleScope = static function ($q) {
                        $q->whereNull('vouchers.reseller_id')
                          ->orWhere('vouchers.is_free', true)
                          ->orWhere('vouchers.payment_method', 'free');
                    };

                    $expiredCountsRow = Voucher::where('status', 'expired')
                        ->where($notRenewalArchive)
                        ->selectRaw("COUNT(*) as total_expired, COALESCE(SUM(CASE WHEN (vouchers.reseller_id IS NULL OR vouchers.is_free = 1 OR vouchers.payment_method = 'free') THEN 1 ELSE 0 END), 0) as deletable_expired")
                        ->first();
                    $voucherAvailableCount = (int) Voucher::where('status', 'available')
                        ->where($notRenewalArchive)
                        ->count();
                    $expiredVoucherCount = (int) ($expiredCountsRow->total_expired ?? 0);
                    $expiredDeletableCount = (int) ($expiredCountsRow->deletable_expired ?? 0);
                    $expiredProtectedCount = max(0, $expiredVoucherCount - $expiredDeletableCount);

                    $deletionService = app(\App\Services\VoucherDeletionService::class);
                    $expiredPortal = (string) session('login_portal', '');

                    $expiredVouchersList = Voucher::with([
                            'profile:id,name,duration,price',
                            'reseller:id,user_id,customer_id,outlet_name',
                            'reseller.customer:id,name',
                            'reseller.user:id,name',
                            'customer.areaModel:id,name',
                        ])
                        ->where('status', 'expired')
                        ->where($notRenewalArchive)
                        ->orderByRaw("CASE WHEN (vouchers.reseller_id IS NULL OR vouchers.is_free = 1 OR vouchers.payment_method = 'free') THEN 0 ELSE 1 END ASC")
                        ->orderByDesc('updated_at')
                        ->limit(50)
                        ->get([
                            'id', 'company_id', 'code', 'username', 'voucher_profile_id', 'reseller_id',
                            'customer_id', 'is_free', 'payment_method', 'sell_price',
                            'consignment_settled_at', 'consignment_paid_amount',
                            'kasbon_paid_at', 'kasbon_invoice_id',
                            'status', 'used_at', 'updated_at',
                        ])
                        ->map(function ($v) use ($resolveVoucherReseller, $deletionService, $user, $expiredPortal) {
                            $effPrice = ($v->is_free ?? false) ? 0 : (float) ($v->sell_price > 0 ? $v->sell_price : ($v->profile?->price ?? 0));
                            $isBulkPurgable = ($v->reseller_id === null)
                                || (bool) ($v->is_free ?? false)
                                || ((string) ($v->payment_method ?? '') === 'free');
                            $lockReason = $deletionService->validateDeletable($v, $user, $expiredPortal);
                            $pm = (string) ($v->payment_method ?? ($v->reseller_id ? 'balance' : 'system'));
                            $pmLabel = match ($pm) {
                                'consignment' => 'Konsinyasi',
                                'kasbon' => 'Kasbon',
                                'balance' => 'Saldo Reseller',
                                'cash' => 'Tunai Reseller',
                                'free' => 'Gratis',
                                default => $v->reseller_id ? strtoupper($pm) : 'Kantor / System',
                            };
                            $protectionReason = $lockReason
                                ?: (!$isBulkPurgable ? 'Arsip penjualan reseller (dilindungi saat Hapus Semua Expired)' : null);

                            return [
                                'id'                => $v->id,
                                'code'              => $v->code,
                                'username'          => $v->username ?: $v->code,
                                'profile_name'      => $v->profile?->name ?? 'Hotspot Reguler',
                                'duration'          => $v->profile?->duration ?? '-',
                                'price'             => $effPrice,
                                'price_formatted'   => 'Rp ' . number_format($effPrice, 0, ',', '.'),
                                'reseller_id'       => $v->reseller_id,
                                'reseller_name'     => $resolveVoucherReseller($v->reseller),
                                'area_name'         => $v->customer?->areaModel?->name ?? 'Hotspot Area',
                                'is_free'           => (bool) ($v->is_free ?? false),
                                'payment_method'    => $pm,
                                'payment_label'     => $pmLabel,
                                'is_deletable'      => $lockReason === null,
                                'is_bulk_purgable'  => $isBulkPurgable && ($lockReason === null),
                                'protection_reason' => $protectionReason,
                                'used_at'           => $v->used_at ? Carbon::parse($v->used_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB' : '-',
                                'expired_at'        => Carbon::parse($v->updated_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
                                'time_ago'          => Carbon::parse($v->updated_at)->diffForHumans(),
                            ];
                        })->values()->all();

                    // Agregasi voucher berbayar terjual/diaktifkan per profil langsung di SQL
                    $salesRows = Voucher::query()
                        ->leftJoin('voucher_profiles as vp', 'vp.id', '=', 'vouchers.voucher_profile_id')
                        ->whereIn('vouchers.status', ['used', 'expired'])
                        ->where('vouchers.is_free', false)
                        ->where($notRenewalArchive)
                        ->whereNotNull('vouchers.used_at')
                        ->where('vouchers.used_at', '>=', $periodStart)
                        ->selectRaw("COALESCE(vp.name, 'Hotspot Reguler') as profile_name, COALESCE(NULLIF(vouchers.sell_price, 0), vp.price, 0) as price, COUNT(*) as cnt, SUM(COALESCE(NULLIF(vouchers.sell_price, 0), vp.price, 0)) as subtotal")
                        ->groupBy('vp.name', 'vp.price', 'vouchers.sell_price')
                        ->applyScopes()
                        ->toBase()
                        ->get();

                    $breakdownByProfile = [];
                    foreach ($salesRows as $sr) {
                        $cnt = (int) $sr->cnt;
                        $price = (float) $sr->price;
                        $subTotal = (float) $sr->subtotal;
                        $voucherCountToday += $cnt;
                        $voucherSalesToday += $subTotal;
                        $pName = $sr->profile_name;
                        if (!isset($breakdownByProfile[$pName])) {
                            $breakdownByProfile[$pName] = [
                                'profile_name' => $pName,
                                'count'        => 0,
                                'price'        => $price,
                                'subtotal'     => 0,
                            ];
                        }
                        $breakdownByProfile[$pName]['count'] += $cnt;
                        $breakdownByProfile[$pName]['subtotal'] += $subTotal;
                    }
                    foreach ($breakdownByProfile as $bk) {
                        $voucherBreakdown[] = [
                            'profile_name'       => $bk['profile_name'],
                            'count'              => $bk['count'],
                            'price'              => $bk['price'],
                            'price_formatted'    => 'Rp ' . number_format($bk['price'], 0, ',', '.'),
                            'subtotal'           => $bk['subtotal'],
                            'subtotal_formatted' => 'Rp ' . number_format($bk['subtotal'], 0, ',', '.'),
                        ];
                    }

                    // Rincian transaksi penjualan voucher berbayar terbaru dalam periode aktif
                    $recentSoldVouchers = Voucher::with([
                            'profile:id,name,price',
                            'reseller:id,user_id,customer_id,outlet_name',
                            'reseller.user:id,name',
                            'reseller.customer:id,name',
                        ])
                        ->whereIn('status', ['used', 'expired'])
                        ->where('is_free', false)
                        ->where($notRenewalArchive)
                        ->whereNotNull('used_at')
                        ->where('used_at', '>=', $periodStart)
                        ->orderByDesc('used_at')
                        ->take(20)
                        ->get(['id', 'code', 'username', 'voucher_profile_id', 'reseller_id', 'is_free', 'sell_price', 'used_at']);

                    foreach ($recentSoldVouchers as $sv) {
                        $effPrice = (float) ($sv->sell_price > 0 ? $sv->sell_price : ($sv->profile?->price ?? 0));
                        $usedTime = Carbon::parse($sv->used_at)->timezone('Asia/Jakarta');
                        $recentVouchers[] = [
                            'id'              => $sv->id,
                            'code'            => $sv->code,
                            'profile_name'    => $sv->profile?->name ?? 'Hotspot Reguler',
                            'price'           => $effPrice,
                            'price_formatted' => 'Rp ' . number_format($effPrice, 0, ',', '.'),
                            'full_time'       => $usedTime->translatedFormat('d M Y, H:i:s') . ' WIB',
                            'time_ago'        => $usedTime->diffForHumans(),
                            'reseller_name'   => $resolveVoucherReseller($sv->reseller),
                        ];
                    }

                    // Hitung akurat SELURUH voucher aktif/terpakai (Online vs Offline + pisahkan Berbayar vs Gratis)
                    $usedVouchersAll = Voucher::query()
                        ->leftJoin('voucher_profiles as vp_meta', 'vp_meta.id', '=', 'vouchers.voucher_profile_id')
                        ->where('vouchers.status', 'used')
                        ->where($notRenewalArchive)
                        ->applyScopes()
                        ->toBase()
                        ->get([
                            'vouchers.id',
                            'vouchers.code',
                            'vouchers.username',
                            'vouchers.is_free',
                            'vouchers.customer_id',
                            'vp_meta.is_customer_free as profile_is_free',
                        ]);

                    $onlineVoucherIds = [];
                    $nasMatchedVoucherIds = [];
                    $matchedVoucherKeys = [];
                    $hotspotOnlinePaidCount = 0;
                    $hotspotOnlineFreeCount = 0;
                    $hotspotOnlineExternalCount = 0;
                    foreach ($usedVouchersAll as $uv) {
                        $vUser = $uv->username ?: $uv->code;
                        $vKey = strtolower(trim((string) $vUser));
                        if ($vKey !== '') {
                            $matchedVoucherKeys[$vKey] = true;
                        }
                        foreach ([$uv->username, $uv->code] as $vkRaw) {
                            $vk = strtolower(trim((string) $vkRaw));
                            if ($vk !== '') {
                                $matchedVoucherKeys[$vk] = true;
                            }
                        }
                        $isVOnline = ($vKey !== '') && (isset($onlineLookup[$vKey]) || isset($activeHotspotMap[$vKey]));
                        if ($isVOnline) {
                            $hotspotOnlineCount++;
                            $isFreeVoucher = ((int) ($uv->is_free ?? 0) === 1)
                                || ((int) ($uv->profile_is_free ?? 0) === 1)
                                || !empty($uv->customer_id);
                            if ($isFreeVoucher) {
                                $hotspotOnlineFreeCount++;
                            } else {
                                $hotspotOnlinePaidCount++;
                            }
                            $onlineVoucherIds[] = (int) $uv->id;
                            $nasMatchedVoucherIds[] = (int) $uv->id;
                        } else {
                            if ($isSpecificNasFilter) {
                                if ($vKey !== '' && isset($nasOwnedUserMap[$vKey])) {
                                    $hotspotDownCount++;
                                    $nasMatchedVoucherIds[] = (int) $uv->id;
                                }
                            } else {
                                $hotspotDownCount++;
                            }
                        }
                    }

                    // Cek juga voucher berstatus available yang baru saja login di Hotspot aktif sebelum cron sync
                    if (!empty($activeHotspotMap)) {
                        $activeHotspotLookupKeys = array_values(array_unique(array_merge(
                            array_keys($activeHotspotMap),
                            array_values($activeHotspotDisplay)
                        )));
                        $newlyOnlineAvail = Voucher::query()
                            ->leftJoin('voucher_profiles as vp_avail', 'vp_avail.id', '=', 'vouchers.voucher_profile_id')
                            ->where('vouchers.status', 'available')
                            ->where(function ($q) use ($activeHotspotLookupKeys) {
                                $q->whereIn('vouchers.username', $activeHotspotLookupKeys)
                                  ->orWhereIn('vouchers.code', $activeHotspotLookupKeys);
                            })
                            ->applyScopes()
                            ->toBase()
                            ->get([
                                'vouchers.id',
                                'vouchers.code',
                                'vouchers.username',
                                'vouchers.is_free',
                                'vouchers.customer_id',
                                'vp_avail.is_customer_free as profile_is_free',
                            ]);
                        foreach ($newlyOnlineAvail as $nav) {
                            $hotspotOnlineCount++;
                            $isFreeNav = ((int) ($nav->is_free ?? 0) === 1)
                                || ((int) ($nav->profile_is_free ?? 0) === 1)
                                || !empty($nav->customer_id);
                            if ($isFreeNav) {
                                $hotspotOnlineFreeCount++;
                            } else {
                                $hotspotOnlinePaidCount++;
                            }
                            $onlineVoucherIds[] = (int) $nav->id;
                            foreach ([$nav->username, $nav->code] as $vkRaw) {
                                $vk = strtolower(trim((string) $vkRaw));
                                if ($vk !== '') {
                                    $matchedVoucherKeys[$vk] = true;
                                }
                            }
                        }

                        // Hitung juga sesi /ip/hotspot/active MikroTik yang belum tercatat di DB Customer/Voucher (misal voucher lokal Mikhmon/RouterOS)
                        $candidateExternalKeys = [];
                        $unmatchedVoucherLookup = [];
                        foreach (array_keys($activeHotspotMap) as $hKey) {
                            $hNoRealm = $stripRealm($hKey);
                            if (isset($matchedCustomerKeys[$hKey]) || ($hNoRealm !== '' && isset($matchedCustomerKeys[$hNoRealm]))) {
                                continue;
                            }
                            if (isset($matchedVoucherKeys[$hKey]) || ($hNoRealm !== '' && isset($matchedVoucherKeys[$hNoRealm]))) {
                                continue;
                            }
                            $candidateExternalKeys[] = $hKey;
                            $disp = $activeHotspotDisplay[$hKey] ?? $hKey;
                            $unmatchedVoucherLookup[] = $hKey;
                            $unmatchedVoucherLookup[] = $disp;
                            $unmatchedVoucherLookup[] = strtoupper($disp);
                            if ($hNoRealm !== '' && $hNoRealm !== $hKey) {
                                $unmatchedVoucherLookup[] = $hNoRealm;
                                $unmatchedVoucherLookup[] = strtoupper($hNoRealm);
                            }
                        }
                        $unmatchedVoucherLookup = array_values(array_unique(array_filter($unmatchedVoucherLookup)));

                        if (!empty($candidateExternalKeys) && !empty($unmatchedVoucherLookup)) {
                            $dbVoucherMatches = Voucher::query()
                                ->where(function ($q) use ($unmatchedVoucherLookup) {
                                    $q->whereIn('username', $unmatchedVoucherLookup)
                                      ->orWhereIn('code', $unmatchedVoucherLookup);
                                })
                                ->applyScopes()
                                ->toBase()
                                ->get(['username', 'code']);
                            foreach ($dbVoucherMatches as $dvm) {
                                foreach ([$dvm->username, $dvm->code] as $vkRaw) {
                                    $vk = strtolower(trim((string) $vkRaw));
                                    if ($vk !== '') {
                                        $matchedVoucherKeys[$vk] = true;
                                    }
                                }
                            }

                            foreach ($candidateExternalKeys as $hKey) {
                                $hNoRealm = $stripRealm($hKey);
                                if (isset($matchedVoucherKeys[$hKey]) || ($hNoRealm !== '' && isset($matchedVoucherKeys[$hNoRealm]))) {
                                    continue;
                                }
                                $displayUser = $activeHotspotDisplay[$hKey] ?? $hKey;
                                $vSession = $onlineLookup[$hKey] ?? ($hNoRealm !== '' ? ($onlineLookup[$hNoRealm] ?? null) : null);
                                $hotspotOnlineCount++;
                                $hotspotOnlineExternalCount++;
                                $hotspotRaw[] = [
                                    'id'               => 'mk_' . substr(md5($hKey), 0, 12),
                                    'service_type'     => 'hotspot',
                                    'access_label'     => 'HOTSPOT MIKROTIK',
                                    'customer_code'    => (string) $displayUser,
                                    'name'             => 'Hotspot: ' . $displayUser,
                                    'phone'            => '-',
                                    'username'         => (string) $displayUser,
                                    'area_name'        => 'Hotspot RouterOS',
                                    'odp_name'         => 'MikroTik Active',
                                    'ip_address'       => (string) ($vSession?->framedipaddress ?? '-'),
                                    'mac_address'      => (string) ($vSession?->callingstationid ?? '-'),
                                    'status'           => 'up',
                                    'has_real_event'   => true,
                                    'event_ts'         => $vSession?->acctstarttime ? (int) strtotime((string) $vSession->acctstarttime) : time(),
                                    'time_mode'        => 'hotspot',
                                    'activation_date'  => null,
                                    'disconnect_cause' => 'Sesi Aktif MikroTik (Non-DB)',
                                    'package_name'     => 'Hotspot RouterOS Aktif',
                                ];
                            }
                        }
                    }

                    // Daftar sesi Voucher Hotspot terbaru (prioritaskan yang sedang online, lalu terbaru used/expired, max 50)
                    $previewIds = array_slice($onlineVoucherIds, 0, 30);
                    $onlinePreviewVouchers = !empty($previewIds)
                        ? Voucher::with(['profile:id,name,price', 'reseller:id,user_id,customer_id,outlet_name', 'reseller.user:id,name', 'reseller.customer:id,name'])
                            ->whereIn('id', $previewIds)
                            ->get(['id', 'code', 'username', 'status', 'voucher_profile_id', 'reseller_id', 'is_free', 'sell_price', 'used_at', 'updated_at'])
                        : collect();

                    $remainingLimit = max(0, 50 - $onlinePreviewVouchers->count());
                    $nasOfflinePreviewIds = $isSpecificNasFilter
                        ? array_values(array_diff($nasMatchedVoucherIds, $previewIds))
                        : null;
                    $recentSampleVouchers = ($remainingLimit > 0 && (!$isSpecificNasFilter || !empty($nasOfflinePreviewIds)))
                        ? Voucher::with(['profile:id,name,price', 'reseller:id,user_id,customer_id,outlet_name', 'reseller.user:id,name', 'reseller.customer:id,name'])
                            ->whereIn('status', ['used', 'expired'])
                            ->where($notRenewalArchive)
                            ->when($isSpecificNasFilter, fn($q) => $q->whereIn('id', array_slice($nasOfflinePreviewIds, 0, $remainingLimit)))
                            ->when(!$isSpecificNasFilter && !empty($previewIds), fn($q) => $q->whereNotIn('id', $previewIds))
                            ->orderByDesc('used_at')
                            ->take($remainingLimit)
                            ->get(['id', 'code', 'username', 'status', 'voucher_profile_id', 'reseller_id', 'is_free', 'sell_price', 'used_at', 'updated_at'])
                        : collect();

                    $sampleVouchers = $onlinePreviewVouchers->concat($recentSampleVouchers);

                    foreach ($sampleVouchers as $v) {
                        $vUser = $v->username ?: $v->code;
                        $vUserKey = strtolower(trim((string) $vUser));
                        $vSession = $onlineLookup[$vUserKey] ?? null;
                        $vLast = $lastDisconnectLookup[$vUserKey] ?? null;
                        $isVOnline = !is_null($vSession) || isset($activeHotspotMap[$vUserKey]);
                        if ($isVOnline) {
                            $vStatus = 'up';
                        } elseif ($v->status === 'expired') {
                            $vStatus = 'expired';
                        } else {
                            $vStatus = 'down';
                        }

                        $usedRaw = $vSession?->acctstarttime ?: ($vLast?->acctstoptime ?: ($v->used_at ?: $v->updated_at));
                        $usedTs = (int) strtotime((string) $usedRaw);
                        $disconnectCause = $vStatus === 'up' ? 'Sesi Aktif' : ($vStatus === 'expired' ? 'Masa Aktif Habis (Expired)' : 'Sesi Offline / Terputus');
                        $hotspotRaw[] = [
                            'id'               => $v->id,
                            'service_type'     => 'hotspot',
                            'access_label'     => 'VOUCHER',
                            'customer_code'    => (string) $v->code,
                            'name'             => 'Voucher: ' . $v->code,
                            'phone'            => '-',
                            'username'         => (string) $vUser,
                            'area_name'        => 'Hotspot Area',
                            'odp_name'         => 'Access Point',
                            'ip_address'       => (string) ($vSession?->framedipaddress ?? $vLast?->framedipaddress ?? '-'),
                            'mac_address'      => (string) ($vSession?->callingstationid ?? $vLast?->callingstationid ?? '-'),
                            'status'           => $vStatus,
                            'has_real_event'   => true,
                            'event_ts'         => $usedTs,
                            'time_mode'        => 'hotspot',
                            'activation_date'  => null,
                            'disconnect_cause' => $disconnectCause,
                            'package_name'     => (string) ($v->profile?->name ?? 'Hotspot Reguler'),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('DashboardRealtime voucher query error: ' . $e->getMessage());
            }

            $hotspotTotal = $hotspotOnlineCount + $hotspotDownCount;
            $hotspotUptimeRate = $hotspotTotal > 0 ? round(($hotspotOnlineCount / $hotspotTotal) * 100, 1) : 0;

            // ── 4. Isi Saldo Reseller / Agen Hari Ini ─────────────────────────────────────
            $topupAmountToday = 0;
            $topupCountToday = 0;
            $topupTotalAll = 0;
            $recentTopups = [];

            try {
                if (class_exists(ResellerTransaction::class)) {
                    $topupAgg = ResellerTransaction::where('type', 'credit')
                        ->selectRaw('SUM(amount) as total_all, SUM(CASE WHEN created_at >= ? THEN amount ELSE 0 END) as today_amount, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as today_count', [$periodStart, $periodStart])
                        ->first();
                    $topupTotalAll = (float) ($topupAgg->total_all ?? 0);
                    $topupAmountToday = (float) ($topupAgg->today_amount ?? 0);
                    $topupCountToday = (int) ($topupAgg->today_count ?? 0);

                    $recentTx = ResellerTransaction::where('type', 'credit')
                        ->with(['reseller:id,user_id,customer_id,outlet_name', 'reseller.user:id,name', 'reseller.customer:id,name'])
                        ->orderByDesc('created_at')
                        ->take(6)
                        ->get(['id', 'reseller_id', 'amount', 'description', 'created_at']);

                    foreach ($recentTx as $tx) {
                        $tTime = Carbon::parse($tx->created_at)->timezone('Asia/Jakarta');
                        $resellerLabel = $tx->reseller?->outlet_name
                            ?: ($tx->reseller?->user?->name ?? $tx->reseller?->customer?->name ?? ('Mitra #' . $tx->reseller_id));
                        $recentTopups[] = [
                            'id'               => $tx->id,
                            'reseller_name'    => $resellerLabel,
                            'amount'           => (float) $tx->amount,
                            'amount_formatted' => 'Rp ' . number_format($tx->amount, 0, ',', '.'),
                            'description'      => $tx->description ?: 'Top Up Saldo Mandiri / Payment Gateway',
                            'full_time'        => $tTime->translatedFormat('d M Y, H:i:s') . ' WIB',
                            'time_ago'         => $tTime->diffForHumans(),
                        ];
                    }
                }
            } catch (\Throwable $e) {}

            // ── 5. Deteksi Cerdas Gangguan 3-Tier (ODP Massal, Area/Feeder, NAS Offline, & Single Down Baru) ──
            $downClusters = [];
            $outageDetected = false;
            $outageSummary = '';
            $recentSingleDownsRaw = [];
            $nowTs = time();

            $allCustomerRaw = array_merge($pppoeRaw, $hotspotMemberRaw);
            $totalCustomerCount = $pppoeTotal + $memberHotspotTotal;
            $totalCustomerOnline = $pppoeOnlineCount + $memberHotspotOnlineCount;

            $isGlobalOutageOrNoRadius = ($totalCustomerCount > 20 && $totalCustomerOnline === 0);
            if (!$isGlobalOutageOrNoRadius) {
                $odpGroups = [];
                $areaGroups = [];
                foreach ($allCustomerRaw as $item) {
                    if ($item['status'] !== 'down' || empty($item['has_real_event'])) continue;
                    $ageSec = $item['event_ts'] > 0 ? ($nowTs - $item['event_ts']) : 999999;
                    if ($ageSec < 0) $ageSec = 0;

                    // Tier 2: Pelanggan tunggal yang baru saja putus dalam 15 menit terakhir
                    if ($ageSec <= 900 && count($recentSingleDownsRaw) < 15) {
                        $recentSingleDownsRaw[] = $item;
                    }

                    // Tier 1: Evaluasi korelasi gangguan massal dalam 2 jam terakhir
                    if ($ageSec <= 7200) {
                        $odp = $item['odp_name'] ?? '';
                        if ($odp !== '' && $odp !== 'Belum Ada ODP' && $odp !== 'ODP Default') {
                            $odpGroups[$odp][] = $item;
                        }
                        $area = $item['area_name'] ?? '';
                        if ($area !== '' && $area !== 'Default Area') {
                            $areaGroups[$area][] = $item;
                        }
                    }
                }

                // Helper format label mode akses (PPPoE vs Member/Hotspot)
                $formatAccessMode = static fn(array $it): string => (($it['service_type'] ?? 'pppoe') === 'hotspot_member') ? 'Member/Hotspot' : 'PPPoE';

                // 5a. Klaster ODP (>= 2 pelanggan di ODP sama putus dalam <= 30 menit)
                $clusteredCustIds = [];
                foreach ($odpGroups as $odpName => $itemsInOdp) {
                    if (count($itemsInOdp) < 2) continue;
                    $timestamps = array_column($itemsInOdp, 'event_ts');
                    sort($timestamps);
                    $hasSimultaneous = false;
                    for ($i = 0, $n = count($timestamps) - 1; $i < $n; $i++) {
                        if (($timestamps[$i + 1] - $timestamps[$i]) <= 1800) {
                            $hasSimultaneous = true;
                            break;
                        }
                    }
                    if ($hasSimultaneous) {
                        $custNames = array_map(
                            fn($it) => $it['name'] . ' (' . $it['customer_code'] . ') [' . $formatAccessMode($it) . ']',
                            $itemsInOdp
                        );
                        $custItems = array_map(
                            fn($it) => [
                                'name'          => (string) $it['name'],
                                'customer_code' => (string) $it['customer_code'],
                                'service_type'  => (string) ($it['service_type'] ?? 'pppoe'),
                                'access_mode'   => $formatAccessMode($it),
                            ],
                            $itemsInOdp
                        );
                        foreach ($itemsInOdp as $it) $clusteredCustIds[$it['id']] = true;
                        $outageDetected = true;
                        $downClusters[] = [
                            'target_type'    => 'ODP',
                            'severity'       => 'critical',
                            'target_name'    => $odpName,
                            'affected_count' => count($custNames),
                            'customers'      => $custNames,
                            'customer_items' => $custItems,
                            'message'        => "Potensi putus jalur kabel dropcore/distribusi atau listrik padam di {$odpName}.",
                        ];
                    }
                }

                // 5b. Klaster Area/Feeder (>= 4 pelanggan di Area sama putus dalam <= 15 menit, termasuk yang belum punya ODP)
                foreach ($areaGroups as $areaName => $itemsInArea) {
                    $unclustered = array_values(array_filter($itemsInArea, fn($it) => !isset($clusteredCustIds[$it['id']])));
                    if (count($unclustered) < 4) continue;
                    $timestamps = array_column($unclustered, 'event_ts');
                    sort($timestamps);
                    // Sliding window 15 menit (900 detik) mencari minimal 4 pelanggan
                    $hasBurst = false;
                    for ($i = 0, $n = count($timestamps); $i <= $n - 4; $i++) {
                        if (($timestamps[$i + 3] - $timestamps[$i]) <= 900) {
                            $hasBurst = true;
                            break;
                        }
                    }
                    if ($hasBurst) {
                        $slicedArea = array_slice($unclustered, 0, 25);
                        $custNames = array_map(
                            fn($it) => $it['name'] . ' (' . $it['customer_code'] . ') [' . $formatAccessMode($it) . ']',
                            $slicedArea
                        );
                        $custItems = array_map(
                            fn($it) => [
                                'name'          => (string) $it['name'],
                                'customer_code' => (string) $it['customer_code'],
                                'service_type'  => (string) ($it['service_type'] ?? 'pppoe'),
                                'access_mode'   => $formatAccessMode($it),
                            ],
                            $slicedArea
                        );
                        $outageDetected = true;
                        $downClusters[] = [
                            'target_type'    => 'AREA',
                            'severity'       => 'critical',
                            'target_name'    => $areaName,
                            'affected_count' => count($unclustered),
                            'customers'      => $custNames,
                            'customer_items' => $custItems,
                            'message'        => "Lonjakan " . count($unclustered) . " pelanggan putus serentak di wilayah {$areaName} (indikasi jalur feeder / OLT / listrik padam).",
                        ];
                    }
                }
            }

            // ── 6. Gabung & Urutkan Feed Mentah ────────────────────────────────────────
            $allEventsRaw = array_merge($pppoeRaw, $hotspotMemberRaw, $hotspotRaw);
            usort($allEventsRaw, static function ($a, $b) {
                $realCmp = ((int) $b['has_real_event']) <=> ((int) $a['has_real_event']);
                return $realCmp !== 0 ? $realCmp : ($b['event_ts'] <=> $a['event_ts']);
            });

            // ── 7. Unpaid & Isolir Billing & Pending Count ─────────────────────────────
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
                ->with(['customer:id,name,customer_code,phone,area_id', 'customer.areaModel:id,name'])
                ->orderByDesc('id')
                ->limit(10)
                ->get(['id', 'customer_id', 'invoice_number', 'amount'])
                ->map(fn($inv) => [
                    'id'             => $inv->id,
                    'customer_name'  => $inv->customer?->name ?? 'Pelanggan',
                    'customer_code'  => $inv->customer?->customer_code ?? '-',
                    'invoice_number' => $inv->invoice_number,
                    'area_name'      => $inv->customer?->areaModel?->name ?? 'Area Default',
                    'amount'         => $inv->amount,
                    'customer_phone' => $inv->customer?->phone ?? '-',
                ])->values()->all();

            $isolirBase = Customer::query()->where(function ($q) {
                $q->where('status', 'suspended')->orWhere('service_status', 'isolir');
            });
            $applyAreaScope($isolirBase);
            $isolirCount = (clone $isolirBase)->count();

            $isolirCustomers = (clone $isolirBase)
                ->with(['areaModel:id,name'])
                ->orderByDesc('id')
                ->limit(10)
                ->get(['id', 'name', 'customer_code', 'phone', 'area_id'])
                ->map(fn($c) => [
                    'id'            => $c->id,
                    'name'          => $c->name,
                    'customer_code' => $c->customer_code,
                    'area_name'     => $c->areaModel?->name ?? 'Area Default',
                    'phone'         => $c->phone ?? '-',
                ])->values()->all();

            $pendingQuery = Customer::query()->whereNotNull('package_id')->whereIn('status', ['booking', 'survey', 'installing', 'menunggu_aktivasi']);
            $applyAreaScope($pendingQuery);
            $pendingCount = $pendingQuery->count();

            // ── 8. Kapasitas CPU Router MikroTik (mengikuti filter Router NAS spesifik jika dipilih!) ──
            try {
                $capacityNasIds = $allowedNasIds;
                if ($isSpecificNasFilter) {
                    $targetNasId = (int) $nasId;
                    $capacityNasIds = ($allowedNasIds === null || in_array($targetNasId, array_map('intval', $allowedNasIds), true))
                        ? [$targetNasId]
                        : [];
                }
                $capacity = $capacityService->detect($capacityNasIds);
            } catch (\Throwable $e) {
                $capacity = ['max_capacity' => 0, 'source' => 'unknown', 'cpu_load' => null, 'devices' => []];
            }

            // 8b. Evaluasi Router NAS Offline & Finalisasi Smart Outage 3-Tier
            $nasOfflineList = [];
            $onlineNasCount = 0;
            $totalNasCount = 0;
            foreach (($capacity['devices'] ?? []) as $dev) {
                if (($dev['type'] ?? '') !== 'router') continue;
                $totalNasCount++;
                if (($dev['status'] ?? '') === 'online') {
                    $onlineNasCount++;
                } else {
                    $nasOfflineList[] = [
                        'nas_id' => $dev['nas_id'] ?? null,
                        'name'   => $dev['name'] ?? 'Router NAS',
                        'error'  => $dev['error'] ?? 'Tidak terjangkau via API/VPN',
                    ];
                }
            }

            $allNasDown = ($totalNasCount > 0 && $onlineNasCount === 0);
            if ($allNasDown) {
                $outageDetected = true;
                array_unshift($downClusters, [
                    'target_type'    => 'ROUTER_NAS',
                    'severity'       => 'critical',
                    'target_name'    => implode(', ', array_column($nasOfflineList, 'name')),
                    'affected_count' => $totalNasCount,
                    'customers'      => array_map(fn($n) => $n['name'] . ' (' . $n['error'] . ')', $nasOfflineList),
                    'message'        => 'Seluruh Router NAS tidak dapat dijangkau. Periksa koneksi VPN / API / listrik router utama!',
                ]);
            }

            if ($outageDetected) {
                $parts = [];
                if ($allNasDown) {
                    $parts[] = 'Seluruh Router NAS offline (' . implode(', ', array_column($nasOfflineList, 'name')) . ')';
                }
                $custClusters = array_values(array_filter($downClusters, fn($c) => ($c['target_type'] ?? '') !== 'ROUTER_NAS'));
                if (!empty($custClusters)) {
                    $totalAffected = array_sum(array_column($custClusters, 'affected_count'));
                    $targetNames = implode(', ', array_column($custClusters, 'target_name'));
                    $parts[] = "{$totalAffected} pelanggan offline bersamaan pada {$targetNames}";
                }
                $outageSummary = '⚠️ ' . implode(' · ', $parts) . '. Segera lakukan pengecekan NOC.';
            } elseif (!empty($nasOfflineList)) {
                $outageSummary = 'Sebagian Router NAS tidak terjangkau: ' . implode(', ', array_column($nasOfflineList, 'name')) . '.';
            }

            $recentSingleDowns = array_map(function ($it) {
                $f = $this->formatRealtimeFeedItem($it);
                $f['is_fiber_cut'] = str_contains($f['disconnect_cause'], 'Lost-Carrier') || str_contains($f['disconnect_cause'], 'Port-Error');
                $f['access_mode'] = (($it['service_type'] ?? 'pppoe') === 'hotspot_member') ? 'Member/Hotspot' : 'PPPoE';
                return $f;
            }, $recentSingleDownsRaw);

            $alertSeverity = $outageDetected
                ? 'critical'
                : ((!empty($recentSingleDowns) || !empty($nasOfflineList)) ? 'warning' : 'normal');

            $fingerprintParts = array_map(
                fn($c) => ($c['target_type'] ?? '') . ':' . ($c['target_name'] ?? '') . ':' . ($c['affected_count'] ?? 0),
                $downClusters
            );
            $alertFingerprint = !empty($fingerprintParts) ? md5(implode('|', $fingerprintParts)) : '';

            // Siapkan preview modal PPPoE & Hotspot Member (50 teratas: prioritaskan yang down terbaru agar sample kartu selalu terisi)
            $buildCustomerPreview = static function (array $rows, int $downCount): array {
                $preview = array_slice($rows, 0, 50);
                $hasDown = false;
                foreach ($preview as $pItem) {
                    if ($pItem['status'] === 'down') { $hasDown = true; break; }
                }
                if (!$hasDown && $downCount > 0) {
                    $downSamples = array_slice(array_values(array_filter($rows, fn($i) => $i['status'] === 'down')), 0, 5);
                    $preview = array_slice(array_merge($downSamples, $preview), 0, 50);
                }
                return $preview;
            };
            $pppoePreviewRaw = $buildCustomerPreview($pppoeRaw, $pppoeDownCount);
            $hotspotMemberPreviewRaw = $buildCustomerPreview($hotspotMemberRaw, $memberHotspotDownCount);

            return [
                'all_events_raw'             => $allEventsRaw,
                'pppoe_preview_raw'          => $pppoePreviewRaw,
                'hotspot_member_preview_raw' => $hotspotMemberPreviewRaw,
                'hotspot_preview_raw'        => array_slice($hotspotRaw, 0, 50),
                'capacity'                   => $capacity,
                'traffic'                    => $realTraffic,
                'pppoe_meta'                 => [
                    'online'      => $pppoeOnlineCount,
                    'down'        => $pppoeDownCount,
                    'isolir'      => $pppoeIsolirCount,
                    'total'       => $pppoeTotal,
                    'uptime_rate' => $pppoeUptimeRate,
                ],
                'hotspot_member_meta'        => [
                    'online'      => $memberHotspotOnlineCount,
                    'down'        => $memberHotspotDownCount,
                    'isolir'      => $memberHotspotIsolirCount,
                    'total'       => $memberHotspotTotal,
                    'uptime_rate' => $memberHotspotUptimeRate,
                ],
                'hotspot_meta'               => [
                    'online'          => $hotspotOnlineCount,
                    'online_paid'     => $hotspotOnlinePaidCount ?? 0,
                    'online_free'     => $hotspotOnlineFreeCount ?? 0,
                    'online_external' => $hotspotOnlineExternalCount ?? 0,
                    'down'            => $hotspotDownCount,
                    'expired'         => $expiredVoucherCount,
                    'available'       => $voucherAvailableCount,
                    'total'           => $hotspotTotal,
                    'uptime_rate'     => $hotspotUptimeRate,
                ],
                'pending_count'           => $pendingCount,
                'expired_voucher_count'   => $expiredVoucherCount,
                'expired_deletable_count' => $expiredDeletableCount,
                'expired_protected_count' => $expiredProtectedCount,
                'expired_vouchers'        => $expiredVouchersList,
                'unpaid_count'          => $unpaidCount,
                'isolir_count'          => $isolirCount,
                'unpaid_customers'      => $unpaidCustomers,
                'isolir_customers'      => $isolirCustomers,
                'period_label'          => $periodLabel,
                'topup'                 => [
                    'today_amount'           => $topupAmountToday,
                    'today_amount_formatted' => 'Rp ' . number_format($topupAmountToday, 0, ',', '.'),
                    'today_count'            => $topupCountToday,
                    'total_all_time'         => $topupTotalAll,
                    'total_all_formatted'    => 'Rp ' . number_format($topupTotalAll, 0, ',', '.'),
                    'recent_topups'          => $recentTopups,
                    'period_label'           => $periodLabel,
                ],
                'voucher_sales'         => [
                    'today_amount'           => $voucherSalesToday,
                    'today_amount_formatted' => 'Rp ' . number_format($voucherSalesToday, 0, ',', '.'),
                    'today_count'            => $voucherCountToday,
                    'breakdown'              => $voucherBreakdown,
                    'recent_vouchers'        => $recentVouchers,
                    'period_label'           => $periodLabel,
                ],
                'smart_outage'          => [
                    'detected'            => $outageDetected,
                    'severity'            => $alertSeverity,
                    'fingerprint'         => $alertFingerprint,
                    'summary'             => $outageSummary,
                    'clusters'            => $downClusters,
                    'nas_offline'         => $nasOfflineList,
                    'recent_single_downs' => $recentSingleDowns,
                    'recent_down_count'   => count($recentSingleDowns),
                ],
                'last_updated'          => now()->timezone('Asia/Jakarta')->format('H:i:s'),
                'last_updated_full'     => now()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i:s') . ' WIB',
                'cached_at'             => time(),
            ];
        }, 300, $forceRefresh || $bypassForPoll);

        // ── 9. Filter & Paginasi Feed di Server (Hanya kirim 10-100 baris aktif, bukan 1.579 baris!) ──
        $events = $base['all_events_raw'];

        $searchTrim = trim($search);
        if ($searchTrim !== '') {
            $qLower = strtolower($searchTrim);
            $events = array_values(array_filter($events, static function ($ev) use ($qLower) {
                return str_contains(strtolower($ev['name']), $qLower) ||
                       str_contains(strtolower($ev['customer_code']), $qLower) ||
                       str_contains(strtolower($ev['username']), $qLower) ||
                       str_contains(strtolower($ev['ip_address']), $qLower) ||
                       str_contains(strtolower($ev['mac_address']), $qLower) ||
                       str_contains(strtolower($ev['odp_name']), $qLower) ||
                       str_contains(strtolower($ev['phone']), $qLower);
            }));
        }

        if ($service !== 'all') {
            $serviceLower = strtolower((string) $service);
            if ($serviceLower === 'voucher') {
                $serviceLower = 'hotspot';
            }
            $events = array_values(array_filter($events, static fn($ev) => $ev['service_type'] === $serviceLower));
        }

        if ($statusFilter !== 'all') {
            $events = array_values(array_filter($events, static fn($ev) => $ev['status'] === $statusFilter));
        }

        // Hitung counter tab status sebelum menerapkan quick-tab tabel
        $tabCounts = ['all' => count($events), 'up' => 0, 'down' => 0, 'isolir' => 0, 'expired' => 0];
        foreach ($events as $ev) {
            $st = $ev['status'] ?? '';
            if (isset($tabCounts[$st])) $tabCounts[$st]++;
        }

        if ($tableStatus !== 'all' && in_array($tableStatus, ['up', 'down', 'isolir', 'expired'], true)) {
            $events = array_values(array_filter($events, static fn($ev) => $ev['status'] === $tableStatus));
        }

        $feedTotal = count($events);
        $feedPerPage = min(100, max(10, $feedPerPage));
        $feedLastPage = max(1, (int) ceil($feedTotal / $feedPerPage));
        $feedPage = min($feedLastPage, max(1, $feedPage));
        $feedOffset = ($feedPage - 1) * $feedPerPage;
        $pageSlice = array_slice($events, $feedOffset, $feedPerPage);

        $connectionFeed = array_map(fn($it) => $this->formatRealtimeFeedItem($it), $pageSlice);
        $pppoePreview = array_map(fn($it) => $this->formatRealtimeFeedItem($it), $base['pppoe_preview_raw']);
        $hotspotMemberPreview = array_map(fn($it) => $this->formatRealtimeFeedItem($it), $base['hotspot_member_preview_raw'] ?? []);
        $hotspotPreview = array_map(fn($it) => $this->formatRealtimeFeedItem($it), $base['hotspot_preview_raw']);

        $capacity = $base['capacity'];
        $maxCapacity = max(1, (int) ($capacity['max_capacity'] ?? 0));
        $pppoeMeta = $base['pppoe_meta'];
        $hotspotMemberMeta = $base['hotspot_member_meta'] ?? ['online' => 0, 'down' => 0, 'isolir' => 0, 'total' => 0, 'uptime_rate' => 100];
        $hotspotMeta = $base['hotspot_meta'];

        $pppoeActiveTarget = max(0, (int) ($pppoeMeta['online'] ?? 0) + (int) ($pppoeMeta['down'] ?? 0));
        $hotspotMemberActiveTarget = max(0, (int) ($hotspotMemberMeta['online'] ?? 0) + (int) ($hotspotMemberMeta['down'] ?? 0));
        $hotspotActiveTarget = max(0, (int) ($hotspotMeta['total'] ?? 0));

        if ($service === 'pppoe') {
            $effectiveOnline = $pppoeMeta['online'];
            $effectiveTotalActive = $pppoeActiveTarget;
        } elseif ($service === 'hotspot_member') {
            $effectiveOnline = $hotspotMemberMeta['online'];
            $effectiveTotalActive = $hotspotMemberActiveTarget;
        } elseif ($service === 'hotspot' || $service === 'voucher') {
            $effectiveOnline = $hotspotMeta['online'];
            $effectiveTotalActive = $hotspotActiveTarget;
        } else {
            $effectiveOnline = $pppoeMeta['online'] + $hotspotMemberMeta['online'] + $hotspotMeta['online'];
            $effectiveTotalActive = $pppoeActiveTarget + $hotspotMemberActiveTarget + $hotspotActiveTarget;
        }

        return [
            'real_online'            => $effectiveOnline,
            'total_active_customers' => $effectiveTotalActive,
            'max_capacity'           => $maxCapacity,
            'capacity_source'       => $capacity['source'] ?? 'unknown',
            'capacity_cpu_load'     => $capacity['cpu_load'] ?? null,
            'capacity_devices'      => $capacity['devices'] ?? [],
            'online_voucher'          => $hotspotMeta['online'],
            'online_voucher_paid'     => $hotspotMeta['online_paid'] ?? 0,
            'online_voucher_free'     => $hotspotMeta['online_free'] ?? 0,
            'online_voucher_external' => $hotspotMeta['online_external'] ?? 0,
            'offline_voucher'         => $hotspotMeta['down'],
            'available_voucher'     => $hotspotMeta['available'],
            'online_billing'        => $pppoeMeta['online'] + $hotspotMemberMeta['online'],
            'online_pppoe'          => $pppoeMeta['online'],
            'offline_pppoe'         => $pppoeMeta['down'],
            'isolir_pppoe'          => $pppoeMeta['isolir'],
            'online_hotspot_member' => $hotspotMemberMeta['online'],
            'offline_hotspot_member'=> $hotspotMemberMeta['down'],
            'isolir_hotspot_member' => $hotspotMemberMeta['isolir'],
            'pending_count'           => $base['pending_count'],
            'expired_voucher_count'   => $base['expired_voucher_count'],
            'expired_deletable_count' => $base['expired_deletable_count'] ?? 0,
            'expired_protected_count' => $base['expired_protected_count'] ?? 0,
            'expired_vouchers'        => $base['expired_vouchers'],
            'unpaid_count'          => $base['unpaid_count'],
            'isolir_count'          => $base['isolir_count'],
            'unpaid_customers'      => $base['unpaid_customers'],
            'isolir_customers'      => $base['isolir_customers'],
            'period_label'          => $base['period_label'],
            'traffic'               => $base['traffic'],
            'pppoe'                 => array_merge($pppoeMeta, ['items' => $pppoePreview]),
            'hotspot_member'        => array_merge($hotspotMemberMeta, ['items' => $hotspotMemberPreview]),
            'hotspot'               => array_merge($hotspotMeta, ['items' => $hotspotPreview]),
            'topup'                 => $base['topup'],
            'voucher_sales'         => $base['voucher_sales'],
            'connection_feed'       => $connectionFeed,
            'connection_feed_meta'  => [
                'total'        => $feedTotal,
                'per_page'     => $feedPerPage,
                'current_page' => $feedPage,
                'last_page'    => $feedLastPage,
                'from'         => $feedTotal > 0 ? ($feedOffset + 1) : 0,
                'to'           => min($feedOffset + $feedPerPage, $feedTotal),
                'counts'       => $tabCounts,
            ],
            'smart_outage'          => $base['smart_outage'],
            'last_updated'          => $base['last_updated'],
            'last_updated_full'     => $base['last_updated_full'],
        ];
    }

    /**
     * Hapus satu atau banyak/semua voucher expired sekaligus dan bersihkan dari VizBillRadius
     */
    public function deleteExpiredVouchers(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $portal = (string) session('login_portal', '');
        $ids = $request->input('ids'); // array ID voucher yang dipilih, atau kosong/null untuk hapus SEMUA expired kantor/gratis
        $query = app(\App\Services\VoucherDeletionAccess::class)
            ->scope(Voucher::query(), $user, $portal)
            ->where('status', 'expired');

        $hasRenewalArchiveCol = \Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'is_renewal_archive');
        $computeRemainingSummary = static function () use ($hasRenewalArchiveCol): array {
            $baseQ = Voucher::query()->where('status', 'expired');
            if ($hasRenewalArchiveCol) {
                $baseQ->where(function ($q) {
                    $q->whereNull('vouchers.is_renewal_archive')
                      ->orWhere('vouchers.is_renewal_archive', false);
                });
            }
            $row = $baseQ
                ->selectRaw("COUNT(*) as total_expired, COALESCE(SUM(CASE WHEN (vouchers.reseller_id IS NULL OR vouchers.is_free = 1 OR vouchers.payment_method = 'free') THEN 1 ELSE 0 END), 0) as deletable_expired")
                ->first();
            $total = (int) ($row->total_expired ?? 0);
            $deletable = (int) ($row->deletable_expired ?? 0);

            return [
                'remaining_expired_count'   => $total,
                'remaining_deletable_count' => $deletable,
                'remaining_protected_count' => max(0, $total - $deletable),
            ];
        };

        if (is_array($ids) && count($ids) > 0) {
            $query->whereIn('id', $ids);
        } else {
            // Lindungi riwayat penjualan & kewajiban reseller: "Hapus Semua Expired" tidak boleh menghapus voucher berbayar milik reseller
            $query->where(function ($q) {
                $q->whereNull('reseller_id')
                  ->orWhere('is_free', true)
                  ->orWhere('payment_method', 'free');
            });
        }

        $vouchersToDelete = $query->get();
        $count = $vouchersToDelete->count();

        if ($count === 0) {
            $summary = $computeRemainingSummary();
            $msg = $summary['remaining_protected_count'] > 0 && (!is_array($ids) || count($ids) === 0)
                ? "Tidak ada voucher kantor/gratis untuk dihapus. {$summary['remaining_protected_count']} voucher expired lainnya adalah arsip penjualan reseller yang dilindungi."
                : 'Tidak ada voucher expired yang ditemukan untuk dihapus.';

            return response()->json(array_merge([
                'success' => true,
                'deleted_count' => 0,
                'message' => $msg,
            ], $summary));
        }

        $result = app(\App\Services\VoucherDeletionService::class)
            ->deleteVouchers($vouchersToDelete, $user, $portal, $vouchersToDelete->count() > 1);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 422);
        }

        // Invalidate cache realtime per-company dan cache holding 'all' agar angka expired langsung sinkron
        $activeKey = $this->resolveActiveCompanyCacheKey($user);
        $this->invalidateCompanyRealtimeCache($activeKey);
        if ($activeKey !== 'all') {
            $this->invalidateCompanyRealtimeCache('all');
        }

        $summary = $computeRemainingSummary();

        return response()->json(array_merge([
            'success' => true,
            'deleted_count' => $result['deleted_count'],
            'message' => $result['message'],
        ], $summary));
    }

    /**
     * Hapus satuan voucher expired dari dashboard realtime
     */
    public function deleteSingleVoucher(Voucher $voucher)
    {
        $user = auth()->user();
        if (!$user || (!$user->isAdmin() && !$user->can('vouchers_delete') && !$user->can('vouchers_free_delete'))) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        if (!app(\App\Services\VoucherDeletionAccess::class)
            ->scope(Voucher::query(), $user, (string) session('login_portal', ''))
            ->whereKey($voucher->getKey())->exists()) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        if ($voucher->status !== 'expired' && !$user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Hanya voucher berstatus expired yang dapat dihapus dari dashboard realtime.'], 422);
        }

        $portal = (string) session('login_portal', '');
        $result = app(\App\Services\VoucherDeletionService::class)
            ->deleteVouchers(collect([$voucher]), $user, $portal);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 422);
        }

        // Invalidate cache realtime per-company dan cache holding 'all'
        $activeKey = $this->resolveActiveCompanyCacheKey($user);
        $this->invalidateCompanyRealtimeCache($activeKey);
        if ($activeKey !== 'all') {
            $this->invalidateCompanyRealtimeCache('all');
        }

        $hasRenewalArchiveCol = \Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'is_renewal_archive');
        $baseQ = Voucher::query()->where('status', 'expired');
        if ($hasRenewalArchiveCol) {
            $baseQ->where(function ($q) {
                $q->whereNull('vouchers.is_renewal_archive')
                  ->orWhere('vouchers.is_renewal_archive', false);
            });
        }
        $row = $baseQ
            ->selectRaw("COUNT(*) as total_expired, COALESCE(SUM(CASE WHEN (vouchers.reseller_id IS NULL OR vouchers.is_free = 1 OR vouchers.payment_method = 'free') THEN 1 ELSE 0 END), 0) as deletable_expired")
            ->first();
        $remainingExpired = (int) ($row->total_expired ?? 0);
        $remainingDeletable = (int) ($row->deletable_expired ?? 0);

        return response()->json([
            'success' => true,
            'deleted_count' => $result['deleted_count'],
            'remaining_expired_count' => $remainingExpired,
            'remaining_deletable_count' => $remainingDeletable,
            'remaining_protected_count' => max(0, $remainingExpired - $remainingDeletable),
            'message' => $result['message'],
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

        $companyKey = $this->resolveActiveCompanyCacheKey(auth()->user());
        $cacheKey = "worst_att_rankings_v6_c{$companyKey}_{$selectedAreaId}_{$selectedMonth}";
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

    /**
     * Resolve cache key prefix matching active tenant isolation priority (forced_company_id > session > user).
     */
    private function resolveActiveCompanyCacheKey(?User $user = null): string
    {
        if (app()->has('forced_company_id') && (int) app('forced_company_id') > 0) {
            return (string) ((int) app('forced_company_id'));
        }

        $switchCompanyId = session('active_company_id');
        if ($switchCompanyId !== null && $switchCompanyId !== '') {
            return (string) $switchCompanyId;
        }

        return (string) ($user?->company_id ?: 'default');
    }

    /**
     * Bump per-company realtime cache version instead of wiping traffic history across tenants.
     */
    private function invalidateCompanyRealtimeCache(string $companyKey): void
    {
        try {
            $verKey = "realtime_dash_ver_{$companyKey}";
            $nextVer = ((int) \Illuminate\Support\Facades\Cache::get($verKey, 1)) + 1;
            \Illuminate\Support\Facades\Cache::put($verKey, $nextVer, now()->endOfDay());
        } catch (\Throwable $e) {
        }
    }
}
