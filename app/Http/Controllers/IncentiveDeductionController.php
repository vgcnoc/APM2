<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Incentive;
use App\Models\Deduction;
use App\Models\User;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;

class IncentiveDeductionController extends Controller
{
    /**
     * Resolve daftar area_id yang boleh diakses user login saat ini.
     */
    private function resolveAccessibleAreaIds($authUser): array
    {
        if (!$authUser) {
            return [];
        }
        if (method_exists($authUser, 'getAccessibleAreaIds')) {
            return array_values(array_filter(array_map('intval', $authUser->getAccessibleAreaIds())));
        }
        return $authUser->area_id ? [(int) $authUser->area_id] : [];
    }

    /**
     * Pastikan user login berwenang memodifikasi / mencairkan data milik target user (company & area scope).
     */
    private function authorizeTargetUser(?User $targetUser): void
    {
        $authUser = auth()->user();
        if (!$authUser) {
            abort(403, 'Akses ditolak.');
        }

        $isSuperAdmin = $authUser->isAdmin() || $authUser->hasRole('admin');
        $activeCompanyId = session('active_company_id');
        if ($activeCompanyId === null && app()->has('forced_company_id')) {
            $activeCompanyId = app('forced_company_id');
        }
        $isHoldingSuperAdmin = $isSuperAdmin && (int) ($authUser->company_id ?? 1) === 1;

        if ($targetUser) {
            if ($activeCompanyId && $activeCompanyId !== 'all' && (int) $targetUser->company_id !== (int) $activeCompanyId) {
                abort(403, 'Akses ditolak: karyawan bukan milik perusahaan aktif.');
            }
            if (!$isHoldingSuperAdmin && (int) $targetUser->company_id !== (int) $authUser->company_id) {
                abort(403, 'Akses ditolak: karyawan bukan milik perusahaan Anda.');
            }

            if (!$isSuperAdmin && !$authUser->can('payroll_view_all')) {
                if ($authUser->can('payroll_view_area')) {
                    $accessibleAreas = $this->resolveAccessibleAreaIds($authUser);
                    $targetAreaId = (int) ($targetUser->area_id ?: ($targetUser->employee?->area_id ?? 0));
                    if (empty($accessibleAreas) || !in_array($targetAreaId, $accessibleAreas, true)) {
                        abort(403, 'Akses ditolak: karyawan berada di luar wilayah akses Anda.');
                    }
                } elseif ((int) $targetUser->id !== (int) $authUser->id) {
                    abort(403, 'Akses ditolak: Anda hanya dapat mengelola data milik Anda sendiri.');
                }
            }
        }
    }

    /**
     * Terapkan filter kategori komponen yang komprehensif dan sesuai deskripsi/reference_id live.
     */
    private function applyCategoryFilter($query, string $category): void
    {
        $cat = strtolower(trim($category));
        if ($cat === '') {
            return;
        }

        switch ($cat) {
            case 'psb':
                $query->where('description', 'like', '%Fee Pasang%');
                break;
            case 'survey':
                $query->where('description', 'like', '%Fee Survey%');
                break;
            case 'booking':
                $query->where('description', 'like', '%Fee Booking%');
                break;
            case 'komisi':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Komisi Pasif%')
                      ->orWhere('description', 'like', '%Komisi Downline%')
                      ->orWhere('reference_id', 'like', 'aff_%');
                });
                break;
            case 'reward':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Reward Absen%')
                      ->orWhere('description', 'like', '%Absen Terbaik%')
                      ->orWhere('reference_id', 'like', 'REWARD_%');
                });
                break;
            case 'target':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Bonus Target%')
                      ->orWhere('reference_id', 'like', 'target_market_%');
                });
                break;
            case 'weekly':
                $query->where('description', 'like', '%UANG MINGGUAN%');
                break;
            case 'transport':
                $query->where('description', 'like', '%UANG TRANSPORT%');
                break;
            case 'izin':
                $query->where('description', 'like', '%Izin Tidak Masuk%');
                break;
            case 'sakit':
                $query->where('description', 'like', '%Sakit Tanpa Surat%');
                break;
            case 'late':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Terlambat%')
                      ->orWhere('reference_id', 'like', 'ATT_LATE_%');
                });
                break;
            case 'missing_out':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Lupa Absen Pulang%')
                      ->orWhere('description', 'like', '%Tanpa Absen Pulang%')
                      ->orWhere('reference_id', 'like', 'ATT_NO_OUT_%');
                });
                break;
            case 'early_leave':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Pulang Cepat%')
                      ->orWhere('reference_id', 'like', 'ATT_EARLY_%');
                });
                break;
            case 'alpha':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Alpha%')
                      ->orWhere('reference_id', 'like', 'ATT_ALPHA_%');
                });
                break;
            case 'special':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%TIM SERBU%')
                      ->orWhere('description', 'like', '%TIM KHUSUS%')
                      ->orWhere('reference_id', 'like', 'SPECIAL_%');
                });
                break;
            case 'clawback':
                $query->where(function ($q) {
                    $q->where('description', 'like', '%Stop Dini%')
                      ->orWhere('description', 'like', '%Clawback%')
                      ->orWhere('reference_id', 'like', 'clawback_%');
                });
                break;
            case 'kasbon':
                $query->where('description', 'like', '%Kasbon%');
                break;
            default:
                $query->where('description', 'like', "%{$category}%");
                break;
        }
    }

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'semua');
        $month = $request->query('month', now()->month);
        $year = $request->query('year', now()->year);
        $search = trim((string) $request->query('search', ''));
        $areaId = $request->query('area_id', '');
        $userId = $request->query('user_id', '');
        $type = $request->query('type', '');         // 'insentif' | 'potongan'
        $mode = $request->query('mode', '');         // 'auto' | 'manual'
        $status = $request->query('status', '');     // 'pending' | 'ready_to_disburse' | 'disbursed'
        $category = $request->query('category', ''); // 'psb', 'survey', 'booking', 'izin', etc.
        $startDate = $request->query('start_date', '');
        $endDate = $request->query('end_date', '');

        // Normalisasi rentang tanggal terbalik agar query tidak kosong diam-diam
        if (!empty($startDate) && !empty($endDate) && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->isAdmin() || $authUser->hasRole('admin'));
        $accessibleAreas = $this->resolveAccessibleAreaIds($authUser);

        $incentivesQuery = Incentive::with(['user.area'])
            ->whereHas('user', fn($q) => $q->excludeTokoAndDemo());

        $deductionsQuery = Deduction::with(['user.area'])
            ->whereHas('user', fn($q) => $q->excludeTokoAndDemo());

        // 1. Filter Tanggal (Rentang Spesifik atau Bulan/Tahun)
        if (!empty($startDate) && !empty($endDate)) {
            $incentivesQuery->whereBetween('incentive_date', [$startDate, $endDate]);
            $deductionsQuery->whereBetween('deduction_date', [$startDate, $endDate]);
        } else {
            if ($month) {
                $incentivesQuery->whereMonth('incentive_date', $month);
                $deductionsQuery->whereMonth('deduction_date', $month);
            }
            if ($year) {
                $incentivesQuery->whereYear('incentive_date', $year);
                $deductionsQuery->whereYear('deduction_date', $year);
            }
        }

        // 2. Scope per karyawan jika bukan admin dan tidak memiliki payroll_view_all
        if (!$isSuperAdmin && !$authUser->can('payroll_view_all')) {
            if ($authUser->can('payroll_view_area')) {
                if (!empty($accessibleAreas)) {
                    $incentivesQuery->whereHas('user', fn($q) => $q->whereIn('area_id', $accessibleAreas));
                    $deductionsQuery->whereHas('user', fn($q) => $q->whereIn('area_id', $accessibleAreas));
                } else {
                    $incentivesQuery->where('user_id', $authUser->id);
                    $deductionsQuery->where('user_id', $authUser->id);
                }
            } else {
                $incentivesQuery->where('user_id', $authUser->id);
                $deductionsQuery->where('user_id', $authUser->id);
            }
        }

        // 3. Filter Spesifik Karyawan
        if (!empty($userId)) {
            $incentivesQuery->where('user_id', $userId);
            $deductionsQuery->where('user_id', $userId);
        }

        // 4. Filter Area / Wilayah
        if (!empty($areaId)) {
            $incentivesQuery->whereHas('user', function($q) use ($areaId) {
                $q->where('area_id', $areaId);
            });
            $deductionsQuery->whereHas('user', function($q) use ($areaId) {
                $q->where('area_id', $areaId);
            });
        }

        // 5. Filter Kategori Biaya / Transaksi
        if (!empty($category)) {
            $this->applyCategoryFilter($incentivesQuery, $category);
            $this->applyCategoryFilter($deductionsQuery, $category);
        }

        // 6. Pencarian Teks Bebas
        if ($search !== '') {
            $incentivesQuery->where(function($query) use ($search) {
                $query->whereHas('user', function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%");
                })->orWhere('description', 'like', "%{$search}%");
            });

            $deductionsQuery->where(function($query) use ($search) {
                $query->whereHas('user', function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%");
                })->orWhere('description', 'like', "%{$search}%");
            });
        }

        $cleanDescription = function ($desc) {
            if (!$desc) return '';
            return trim(preg_replace('/\s*\([0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\)/i', '', $desc));
        };

        $disbursedStatuses = ['disbursed', 'approved', 'paid', 'applied'];

        // Dataset dasar (sesuai periode, wilayah, staf, kategori, pencarian) sebelum filter tab/mode/status
        // agar seluruh badge tab & kartu KPI tetap akurat saat pengguna berpindah tab.
        $baseIncentives = $incentivesQuery->get()->map(function ($item) use ($cleanDescription, $disbursedStatuses) {
            $ref = (string) ($item->reference_id ?? '');
            $isDisbursed = in_array($item->status, $disbursedStatuses, true);
            $isCashDisbursed = $isDisbursed && (
                !empty($item->expense_id)
                || str_starts_with($ref, 'exp_')
                || (($item->payout_mode ?? '') === 'immediate' && empty($item->payroll_id))
            );

            return [
                'id' => 'inc_' . $item->id,
                'real_id' => $item->id,
                'user_id' => $item->user_id,
                'user_name' => $item->user->name ?? 'Unknown',
                'area_name' => $item->user?->area?->name ?? 'Pusat / Semua Area',
                'record_type' => 'Insentif',
                'mode' => ucfirst(strtolower((string) ($item->type ?: 'manual'))),
                'payout_mode' => $item->payout_mode ?? 'payroll',
                'reference_id' => $item->reference_id,
                'payroll_id' => $item->payroll_id,
                'expense_id' => $item->expense_id ?? null,
                'is_cash_disbursed' => $isCashDisbursed,
                'amount' => (float) $item->amount,
                'description' => $cleanDescription($item->description),
                'date' => $item->incentive_date ? \Carbon\Carbon::parse($item->incentive_date)->toDateString() : null,
                'status' => $item->status ?: 'pending',
                'disbursed_at' => $item->disbursed_at ? \Carbon\Carbon::parse($item->disbursed_at)->toDateString() : null,
                'created_at' => $item->created_at ? $item->created_at->toIso8601String() : '',
            ];
        });

        $baseDeductions = $deductionsQuery->get()->map(function ($item) use ($cleanDescription) {
            return [
                'id' => 'ded_' . $item->id,
                'real_id' => $item->id,
                'user_id' => $item->user_id,
                'user_name' => $item->user->name ?? 'Unknown',
                'area_name' => $item->user?->area?->name ?? 'Pusat / Semua Area',
                'record_type' => 'Potongan',
                'mode' => ucfirst(strtolower((string) ($item->type ?: 'manual'))),
                'reference_id' => $item->reference_id,
                'payroll_id' => $item->payroll_id,
                'amount' => (float) $item->amount,
                'description' => $cleanDescription($item->description),
                'date' => $item->deduction_date ? \Carbon\Carbon::parse($item->deduction_date)->toDateString() : null,
                'status' => $item->status ?: 'pending',
                'created_at' => $item->created_at ? $item->created_at->toIso8601String() : '',
            ];
        });

        // 7. Hitung KPI & Badge Tab dari dataset dasar (tidak rusak/nol saat ganti tab!)
        $countInsentif = $baseIncentives->count();
        $countPotongan = $baseDeductions->count();
        $countSemua = $countInsentif + $countPotongan;

        $totalIncentive = $baseIncentives->sum('amount');
        $totalDeduction = $baseDeductions->sum('amount');

        $incentiveCountAuto = $baseIncentives->where('mode', 'Auto')->count();
        $incentiveCountManual = $baseIncentives->where('mode', 'Manual')->count();
        $deductionCountAuto = $baseDeductions->where('mode', 'Auto')->count();
        $deductionCountManual = $baseDeductions->where('mode', 'Manual')->count();

        $countAuto = $incentiveCountAuto + $deductionCountAuto;
        $countManual = $incentiveCountManual + $deductionCountManual;

        $countReadyToDisburse = $baseIncentives->where('status', 'ready_to_disburse')->count();
        $countPending = $baseIncentives->where('status', 'pending')->count()
            + $baseDeductions->filter(fn($d) => $d['status'] === 'pending' || empty($d['status']))->count();
        $countDisbursed = $baseIncentives->filter(fn($i) => in_array($i['status'], $disbursedStatuses, true))->count()
            + $baseDeductions->filter(fn($d) => in_array($d['status'], $disbursedStatuses, true))->count();

        $totalReadyToDisburseIncentive = $baseIncentives->where('status', 'ready_to_disburse')->sum('amount');
        $totalPendingIncentive = $baseIncentives->where('status', 'pending')->sum('amount');
        $totalDisbursedIncentive = $baseIncentives->filter(fn($i) => in_array($i['status'], $disbursedStatuses, true))->sum('amount');
        $totalPendingDeduction = $baseDeductions->filter(fn($d) => $d['status'] === 'pending' || empty($d['status']))->sum('amount');
        $totalDisbursedDeduction = $baseDeductions->filter(fn($d) => in_array($d['status'], $disbursedStatuses, true))->sum('amount');

        // 8. Resolusi Dimensi Tabel (Tipe, Mode, Status) dari dropdown & tab
        $effectiveType = $type ?: ($tab === 'insentif' ? 'insentif' : ($tab === 'potongan' ? 'potongan' : ''));
        $effectiveMode = $mode ?: (in_array($tab, ['auto', 'manual'], true) ? $tab : '');
        $effectiveStatus = $status ?: (in_array($tab, ['pending', 'ready_to_disburse', 'disbursed'], true) ? $tab : '');

        if ($effectiveType === 'insentif') {
            $allRecords = $baseIncentives;
        } elseif ($effectiveType === 'potongan') {
            $allRecords = $baseDeductions;
        } else {
            $allRecords = $baseIncentives->concat($baseDeductions);
        }

        if (!empty($effectiveMode)) {
            $modeLabel = ucfirst(strtolower($effectiveMode));
            $allRecords = $allRecords->where('mode', $modeLabel);
        }

        if (!empty($effectiveStatus)) {
            if ($effectiveStatus === 'ready_to_disburse') {
                $allRecords = $allRecords->filter(fn($r) => $r['record_type'] === 'Insentif' && $r['status'] === 'ready_to_disburse');
            } elseif ($effectiveStatus === 'pending') {
                $allRecords = $allRecords->filter(fn($r) => $r['status'] === 'pending' || empty($r['status']));
            } elseif ($effectiveStatus === 'disbursed') {
                $allRecords = $allRecords->filter(fn($r) => in_array($r['status'], $disbursedStatuses, true));
            }
        }

        $allRecords = $allRecords->sort(function ($a, $b) {
            $dateA = (string) ($a['date'] ?? '');
            $dateB = (string) ($b['date'] ?? '');
            if ($dateA !== $dateB) {
                return strcmp($dateB, $dateA);
            }
            $createdCmp = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            if ($createdCmp !== 0) {
                return $createdCmp;
            }
            return ($b['real_id'] ?? 0) <=> ($a['real_id'] ?? 0);
        })->values();

        $perPage = 15;
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $paginated = new LengthAwarePaginator(
            $allRecords->forPage($page, $perPage)->values(),
            $allRecords->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Daftar karyawan dengan data di periode aktif (termasuk yang sudah resign agar bisa difilter)
        $existingIncUserQ = Incentive::query();
        $existingDedUserQ = Deduction::query();
        if (!empty($startDate) && !empty($endDate)) {
            $existingIncUserQ->whereBetween('incentive_date', [$startDate, $endDate]);
            $existingDedUserQ->whereBetween('deduction_date', [$startDate, $endDate]);
        } else {
            if ($month) {
                $existingIncUserQ->whereMonth('incentive_date', $month);
                $existingDedUserQ->whereMonth('deduction_date', $month);
            }
            if ($year) {
                $existingIncUserQ->whereYear('incentive_date', $year);
                $existingDedUserQ->whereYear('deduction_date', $year);
            }
        }
        $existingUserIds = $existingIncUserQ->pluck('user_id')
            ->concat($existingDedUserQ->pluck('user_id'))
            ->unique()->filter()->values();

        $usersQuery = User::forCurrentCompany()->with('area')
            ->excludeTokoAndDemo()
            ->where(function($q) use ($existingUserIds) {
                $q->where(function($sub) {
                    $sub->where('is_active', true);
                    \App\Http\Controllers\PayrollController::applyStaffPayrollScope($sub);
                })->orWhereIn('id', $existingUserIds);
            })
            ->orderByDesc('is_active')
            ->orderBy('name');

        if (!$isSuperAdmin && !$authUser->can('payroll_view_all')) {
            if ($authUser->can('payroll_view_area')) {
                if (!empty($accessibleAreas)) {
                    $usersQuery->whereIn('area_id', $accessibleAreas);
                } else {
                    $usersQuery->where('id', $authUser->id);
                }
            } else {
                $usersQuery->where('id', $authUser->id);
            }
        }
        $users = $usersQuery->get(['id', 'name', 'area_id', 'role', 'is_active']);
        $categories = \App\Models\PayrollCategory::where('is_active', true)->orderBy('name')->get();

        $areasQuery = \App\Models\Area::orderBy('name');
        if (!$isSuperAdmin && !$authUser->can('payroll_view_all') && $authUser->can('payroll_view_area') && !empty($accessibleAreas)) {
            $areasQuery->whereIn('id', $accessibleAreas);
        }
        $areas = $areasQuery->get(['id', 'name']);

        $availableCategories = [
            ['id' => 'psb', 'name' => 'Fee Pasang Pelanggan (PSB)'],
            ['id' => 'survey', 'name' => 'Fee Survey Pelanggan'],
            ['id' => 'booking', 'name' => 'Fee Booking Pelanggan'],
            ['id' => 'komisi', 'name' => 'Komisi Pasif / Affiliate'],
            ['id' => 'reward', 'name' => 'Reward Absen Terbaik'],
            ['id' => 'target', 'name' => 'Bonus Target Market'],
            ['id' => 'weekly', 'name' => 'Uang Mingguan'],
            ['id' => 'transport', 'name' => 'Uang Transport'],
            ['id' => 'izin', 'name' => 'Potongan Izin Tidak Masuk'],
            ['id' => 'sakit', 'name' => 'Potongan Sakit Tanpa Surat Dokter'],
            ['id' => 'late', 'name' => 'Potongan Terlambat'],
            ['id' => 'missing_out', 'name' => 'Potongan Lupa / Tanpa Absen Pulang'],
            ['id' => 'early_leave', 'name' => 'Potongan Pulang Cepat'],
            ['id' => 'alpha', 'name' => 'Potongan Alpha / Mangkir'],
            ['id' => 'special', 'name' => 'Potongan Absen Tim Khusus / Serbu'],
            ['id' => 'clawback', 'name' => 'Potongan Stop Dini / Clawback'],
            ['id' => 'kasbon', 'name' => 'Kasbon / Pinjaman'],
        ];

        return Inertia::render('Payroll/IncentivesDeductions', [
            'records' => $paginated,
            'kpi' => [
                'totalIncentive' => $totalIncentive,
                'totalDeduction' => $totalDeduction,
                'countAuto' => $countAuto,
                'countManual' => $countManual,
                'incentiveCountAuto' => $incentiveCountAuto,
                'incentiveCountManual' => $incentiveCountManual,
                'deductionCountAuto' => $deductionCountAuto,
                'deductionCountManual' => $deductionCountManual,
                'totalReadyToDisburseIncentive' => $totalReadyToDisburseIncentive,
                'totalPendingIncentive' => $totalPendingIncentive,
                'totalDisbursedIncentive' => $totalDisbursedIncentive,
                'totalPendingDeduction' => $totalPendingDeduction,
                'totalDisbursedDeduction' => $totalDisbursedDeduction,
                'countReadyToDisburse' => $countReadyToDisburse,
                'countPending' => $countPending,
                'countDisbursed' => $countDisbursed,
            ],
            'counts' => [
                'semua' => $countSemua,
                'insentif' => $countInsentif,
                'potongan' => $countPotongan,
                'auto' => $countAuto,
                'manual' => $countManual,
                'ready_to_disburse' => $countReadyToDisburse,
                'pending' => $countPending,
                'disbursed' => $countDisbursed,
            ],
            'filters' => [
                'tab' => $tab,
                'month' => $month,
                'year' => $year,
                'search' => $search,
                'area_id' => $areaId,
                'user_id' => $userId,
                'type' => $type,
                'mode' => $mode,
                'status' => $status,
                'category' => $category,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'users' => $users,
            'payrollCategories' => $categories,
            'availableCategories' => $availableCategories,
            'areas' => $areas,
        ]);
    }

    public function destroyRecord(Request $request)
    {
        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->isAdmin() || $authUser->hasRole('admin'));
        $id = (string) $request->input('id', '');

        $deleted = false;
        if (str_starts_with($id, 'inc_')) {
            if (!$isSuperAdmin && !$authUser->can('payroll_incentives') && !$authUser->can('payroll_incentives_delete') && !$authUser->can('payroll_manage')) {
                abort(403, 'Anda tidak memiliki hak akses untuk menghapus data insentif.');
            }
            $realId = (int) str_replace('inc_', '', $id);
            $incentive = Incentive::with('user.employee')->find($realId);
            if (!$incentive) {
                if (Incentive::withoutGlobalScopes()->whereKey($realId)->exists()) {
                    abort(403, 'Akses ditolak: data insentif bukan milik perusahaan aktif.');
                }
                return back()->with('error', 'Data insentif tidak ditemukan.');
            }
            $this->authorizeTargetUser($incentive->user);

            if (!in_array($incentive->status, ['pending', 'ready_to_disburse'], true) || !empty($incentive->payroll_id) || !empty($incentive->expense_id)) {
                return back()->with('error', 'Tidak dapat menghapus insentif yang sudah dicairkan ke kas atau terhubung dengan slip gaji.');
            }

            $deleted = (bool) $incentive->delete();
            if ($deleted && \Illuminate\Support\Facades\Schema::hasTable('target_market_logs')) {
                \App\Models\TargetMarketLog::where('incentive_id', $realId)->update([
                    'status' => 'approved',
                    'incentive_id' => null,
                ]);
            }
        } elseif (str_starts_with($id, 'ded_')) {
            if (!$isSuperAdmin && !$authUser->can('payroll_deductions') && !$authUser->can('payroll_incentives_delete') && !$authUser->can('payroll_manage')) {
                abort(403, 'Anda tidak memiliki hak akses untuk menghapus data potongan.');
            }
            $realId = (int) str_replace('ded_', '', $id);
            $deduction = Deduction::with('user.employee')->find($realId);
            if (!$deduction) {
                if (Deduction::withoutGlobalScopes()->whereKey($realId)->exists()) {
                    abort(403, 'Akses ditolak: data potongan bukan milik perusahaan aktif.');
                }
                return back()->with('error', 'Data potongan tidak ditemukan.');
            }
            $this->authorizeTargetUser($deduction->user);

            if (($deduction->status && $deduction->status !== 'pending') || !empty($deduction->payroll_id)) {
                return back()->with('error', 'Tidak dapat menghapus potongan yang sudah masuk ke slip gaji.');
            }

            $deleted = (bool) $deduction->delete();
        } else {
            return back()->with('error', 'Format ID data insentif/potongan tidak valid.');
        }

        if ($deleted) {
            return back()->with('success', 'Data insentif/potongan berhasil dihapus.');
        }

        return back()->with('error', 'Gagal menghapus data atau data sudah dicairkan ke payroll.');
    }

    /**
     * Pencairan Insentif Manual Langsung ke Kas Operasional (Buku Kas Umum)
     */
    public function disburseIncentive(Request $request)
    {
        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->isAdmin() || $authUser->hasRole('admin'));
        $userRole = strtolower(trim($authUser->role ?? ''));
        $hasAllowedRole = in_array($userRole, ['admin', 'superadmin', 'super admin', 'hrd', 'finance']) 
            || ($authUser->hasAnyRole(['admin', 'superadmin', 'hrd', 'finance']));

        if (!$isSuperAdmin && !$hasAllowedRole && !$authUser->can('payroll_incentives_disburse')) {
            abort(403, 'Akses ditolak. Fitur pencairan insentif hanya dapat diakses oleh akun HRD dan Finance.');
        }

        $ids = $request->input('ids');
        if (empty($ids)) {
            $singleId = $request->input('id');
            if ($singleId) {
                $ids = [$singleId];
            }
        }

        if (empty($ids) || !is_array($ids)) {
            return back()->with('error', 'Pilih minimal satu data insentif yang akan dicairkan.');
        }

        $realIds = array_values(array_filter(array_map(function ($id) {
            if (is_numeric($id)) return (int) $id;
            if (is_string($id) && str_starts_with($id, 'inc_')) {
                return (int) str_replace('inc_', '', $id);
            }
            return null;
        }, $ids)));

        if (empty($realIds)) {
            return back()->with('error', 'Hanya data bertipe Insentif yang dapat dicairkan.');
        }

        // Tanggal pencairan kas yang dipilih user (default: hari ini)
        $disburseDateInput = $request->input('disburse_date');
        $disburseDate = now()->toDateString();
        if (!empty($disburseDateInput)) {
            try {
                $disburseDate = \Carbon\Carbon::parse($disburseDateInput)->toDateString();
            } catch (\Throwable $e) {
                $disburseDate = now()->toDateString();
            }
        }

        // Cek otorisasi multi-company & multi-area untuk seluruh target insentif sebelum pencairan
        $targetIncentives = Incentive::with('user.employee')->whereIn('id', $realIds)->get();
        if ($targetIncentives->count() < count($realIds)) {
            $foundIds = $targetIncentives->pluck('id')->all();
            $missingIds = array_diff($realIds, $foundIds);
            if (!empty($missingIds) && Incentive::withoutGlobalScopes()->whereIn('id', $missingIds)->exists()) {
                abort(403, 'Akses ditolak: terdapat insentif yang bukan milik perusahaan aktif.');
            }
        }
        foreach ($targetIncentives as $targetInc) {
            $this->authorizeTargetUser($targetInc->user);
        }

        // Cek ketat jika ada data yang sudah dicairkan sebelumnya agar tidak bisa dicairkan ulang
        $alreadyPaid = $targetIncentives->filter(function ($item) {
            return !in_array($item->status, ['pending', 'ready_to_disburse'], true)
                || !empty($item->payroll_id)
                || !empty($item->expense_id);
        });
        if ($alreadyPaid->isNotEmpty()) {
            if (count($realIds) === 1) {
                $paidItem = $alreadyPaid->first();
                $cairInfo = $paidItem->disbursed_at ? ' pada tanggal ' . \Carbon\Carbon::parse($paidItem->disbursed_at)->format('d/m/Y') : '';
                return back()->with('error', "Insentif ini sudah dicairkan sebelumnya{$cairInfo} dan tidak dapat dicairkan ulang.");
            }
        }

        return DB::transaction(function () use ($realIds, $authUser, $disburseDate) {
            $incentives = Incentive::with('user.employee')
                ->whereIn('id', $realIds)
                ->whereIn('status', ['pending', 'ready_to_disburse'])
                ->whereNull('payroll_id')
                ->lockForUpdate()
                ->get();

            if ($incentives->isEmpty()) {
                return back()->with('error', 'Semua data insentif yang dipilih sudah dicairkan sebelumnya atau tidak berstatus belum cair / siap cair.');
            }

            $totalDisbursed = 0;
            $count = 0;
            $cairDateStr = \Carbon\Carbon::parse($disburseDate)->format('d/m/Y');

            foreach ($incentives as $inc) {
                // Perlindungan ganda: hanya status pending / ready_to_disburse yang bisa dicairkan
                if (!in_array($inc->status, ['pending', 'ready_to_disburse'], true)) {
                    continue;
                }

                $user = $inc->user;
                if ($user && $user->isExemptFromAttendanceAndPayroll()) {
                    continue;
                }

                $amount = (float) $inc->amount;
                if ($amount <= 0) continue;

                $expense = \App\Services\IncentiveDisbursementService::disburseImmediately(
                    $inc,
                    $disburseDate,
                    $authUser->id,
                    'Pencairan Insentif'
                );

                if ($expense) {
                    $totalDisbursed += $amount;
                    $count++;
                }
            }

            if ($count === 0) {
                return back()->with('error', 'Tidak ada insentif yang berhasil dicairkan (mungkin sudah dicairkan sebelumnya).');
            }

            $formattedTotal = number_format($totalDisbursed, 0, ',', '.');
            return back()->with('success', "Berhasil mencairkan {$count} insentif dengan total Rp {$formattedTotal} ke Buku Kas Umum pada tanggal {$cairDateStr}.");
        });
    }
}
