<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Area;
use App\Models\Customer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CustomerBillingController extends Controller
{
    /**
     * Cek apakah user memiliki hak akses penuh sebagai Admin / Finance / Validator Setoran
     * (mendukung role gabungan seperti 'hrd & finance', 'hrd & keuangan', serta izin granular Spatie).
     */
    private function canValidateSettlements(?\App\Models\User $user): bool
    {
        if (!$user) {
            return false;
        }

        $allowedRoles = [
            'admin',
            'superadmin',
            'super admin',
            'super-admin',
            'finance',
            'keuangan',
            'hrd & finance',
            'hrd & keuangan',
            'manager',
            'management',
            'manajer operasional',
        ];

        $userRole = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($userRole, $allowedRoles, true) || str_contains($userRole, 'finance') || str_contains($userRole, 'keuangan')) {
            return true;
        }

        if (method_exists($user, 'getRoleNames')) {
            foreach ($user->getRoleNames() as $rName) {
                $r = strtolower(trim((string) $rName));
                if (in_array($r, $allowedRoles, true) || str_contains($r, 'finance') || str_contains($r, 'keuangan')) {
                    return true;
                }
            }
        }

        // Hormati izin granular Spatie: akun yang diberi hak approve validasi setoran wajib bisa melihat seluruh setoran
        if (method_exists($user, 'can') && $user->can('customer_settlements_approve')) {
            return true;
        }

        return false;
    }

    /**
     * Cek apakah user berhak membatalkan/menghapus record setoran tertentu.
     * - Setoran 'verified' hanya boleh dibatalkan oleh Admin / Finance / Validator atau pemilik izin 'customer_settlements_cancel'.
     * - Setoran 'pending' boleh dibatalkan oleh Validator ATAU oleh petugas penagih yang menginput setoran tersebut sendiri.
     */
    private function canCancelSettlement(?\App\Models\User $user, Payment $payment): bool
    {
        if (!$user) {
            return false;
        }

        if ($this->canValidateSettlements($user)) {
            return true;
        }

        if (method_exists($user, 'can') && $user->can('customer_settlements_cancel')) {
            return true;
        }

        if ($payment->status === 'pending' && $payment->collected_by && (int) $payment->collected_by === (int) $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Terapkan filter pencarian, petugas/sumber, metode, bukti foto, dan tanggal secara konsisten
     * di halaman Validasi Setoran, kartu statistik, dan Cetak/PDF.
     */
    private function applySettlementCommonFilters($query, Request $request, bool $includeDateFilter = true): void
    {
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->whereHas('customer', function ($cq) use ($search) {
                    $cq->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%");
                })->orWhereHas('invoice', function ($iq) use ($search) {
                    $iq->where('invoice_number', 'like', "%{$search}%");
                })->orWhereHas('collector', function ($colq) use ($search) {
                    $colq->where('name', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%")
                  ->orWhere('payment_channel', 'like', "%{$search}%");
            });
        }

        if ($request->filled('collector_id')) {
            $colFilter = (string) $request->collector_id;
            if ($colFilter === 'self_transfer') {
                $query->whereNull('collected_by')
                    ->where(function ($q) {
                        $q->whereNull('payment_method')->orWhere('payment_method', '!=', 'payment_gateway');
                    });
            } elseif ($colFilter === 'payment_gateway') {
                $query->where('payment_method', 'payment_gateway');
            } elseif (is_numeric($colFilter)) {
                $query->where('collected_by', (int) $colFilter);
            }
        }

        if ($request->filled('payment_method')) {
            $method = strtolower(trim((string) $request->payment_method));
            if (in_array($method, ['loket', 'reseller_balance'], true)) {
                $query->whereIn('payment_method', ['loket', 'reseller_balance']);
            } elseif (in_array($method, ['cash', 'tunai'], true)) {
                $query->whereIn('payment_method', ['cash', 'tunai']);
            } else {
                $query->where('payment_method', $method);
            }
        }

        if ($request->filled('has_proof')) {
            if ($request->has_proof === 'with_proof') {
                $query->whereNotNull('proof_image')->where('proof_image', '!=', '');
            } elseif ($request->has_proof === 'without_proof') {
                $query->where(function ($q) {
                    $q->whereNull('proof_image')->orWhere('proof_image', '');
                });
            }
        }

        if ($includeDateFilter) {
            if ($request->filled('start_date')) {
                $query->whereDate('payment_date', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->whereDate('payment_date', '<=', $request->end_date);
            }
        }
    }

    /**
     * Format nama bulan Indonesia lengkap / singkat.
     */
    private function formatIndonesianMonth(int $year, int $month, bool $short = false): string
    {
        $full = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $abbr = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $name = $short ? ($abbr[$month] ?? (string) $month) : ($full[$month] ?? (string) $month);
        return $name . ' ' . $year;
    }

    /**
     * Resolusi filter pilihan bulan/periode (default: Sudah Lunas bulan berjalan, Belum Lunas semua tunggakan aktif).
     */
    private function resolvePeriodFilter(Request $request): array
    {
        $raw = trim((string) $request->get('period', ''));
        $now = Carbon::today();
        $curYear = (int) $now->year;
        $curMonth = (int) $now->month;
        $hasManualDate = $request->filled('start_date') || $request->filled('end_date');

        if ($raw === 'all') {
            return [
                'raw' => 'all',
                'mode' => 'all',
                'year' => null,
                'month' => null,
                'paid_badge' => $hasManualDate ? 'Filter Tgl' : 'Semua',
                'label' => 'Semua Bulan (Akumulasi)',
                'current_short' => $this->formatIndonesianMonth($curYear, $curMonth, true),
            ];
        }

        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $raw, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            return [
                'raw' => sprintf('%04d-%02d', $year, $month),
                'mode' => 'month',
                'year' => $year,
                'month' => $month,
                'paid_badge' => $this->formatIndonesianMonth($year, $month, true),
                'label' => $this->formatIndonesianMonth($year, $month, false),
                'current_short' => $this->formatIndonesianMonth($curYear, $curMonth, true),
            ];
        }

        // Default mode: tab belum lunas/nunggak tetap tampil semua agar tunggakan bulan lalu tidak hilang,
        // sedangkan tab & kartu Sudah Lunas fokus ke bulan berjalan (kecuali user mengisi filter tanggal manual).
        return [
            'raw' => '',
            'mode' => 'default',
            'year' => $curYear,
            'month' => $curMonth,
            'paid_badge' => $hasManualDate ? 'Filter Tgl' : $this->formatIndonesianMonth($curYear, $curMonth, true),
            'label' => $hasManualDate
                ? 'Otomatis (Filter Tanggal)'
                : 'Bulan Ini (Lunas ' . $this->formatIndonesianMonth($curYear, $curMonth, true) . ')',
            'current_short' => $this->formatIndonesianMonth($curYear, $curMonth, true),
        ];
    }

    /**
     * Terapkan filter bulan/periode ke query tagihan sesuai tab.
     */
    private function applyPeriodFilter($query, string $tabType, array $periodInfo, bool $hasManualDate): void
    {
        if ($periodInfo['mode'] === 'month' && $periodInfo['year'] && $periodInfo['month']) {
            $query->where('period_year', $periodInfo['year'])
                  ->where('period_month', $periodInfo['month']);
            return;
        }

        if ($periodInfo['mode'] === 'default' && $tabType === 'paid' && !$hasManualDate) {
            $query->where('period_year', $periodInfo['year'])
                  ->where('period_month', $periodInfo['month']);
        }
    }

    /**
     * Daftar bulan/periode tagihan yang tersedia untuk dropdown filter (cached 5 menit).
     */
    private function getAvailablePeriods(): array
    {
        $companyKey = session('active_company_id') ?: (auth()->user()?->company_id ?: 'default');
        $curYear = (int) Carbon::today()->year;
        $curMonth = (int) Carbon::today()->month;
        $curKey = sprintf('%04d-%02d', $curYear, $curMonth);

        return \Illuminate\Support\Facades\Cache::remember("cb_periods_v1_c{$companyKey}_{$curKey}", 300, function () use ($curYear, $curMonth) {
            $rows = Invoice::where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->where('status', '!=', 'cancelled')
                ->whereNotNull('period_year')
                ->whereNotNull('period_month')
                ->where(function ($sq) {
                    $sq->where('period_year', '>', 2026)
                        ->orWhere(function ($sub) {
                            $sub->where('period_year', 2026)->where('period_month', '>', 10);
                        })
                        ->orWhere(function ($sub) {
                            $sub->where('is_prorata', true)
                                ->orWhere('billing_type', 'prorata');
                        });
                })
                ->selectRaw('period_year, period_month')
                ->groupBy('period_year', 'period_month')
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->get();

            $map = [];
            $curVal = sprintf('%04d-%02d', $curYear, $curMonth);
            $map[$curVal] = [
                'value' => $curVal,
                'label' => $this->formatIndonesianMonth($curYear, $curMonth, false),
                'short' => $this->formatIndonesianMonth($curYear, $curMonth, true),
            ];

            foreach ($rows as $row) {
                $y = (int) $row->period_year;
                $m = (int) $row->period_month;
                if ($y < 2020 || $m < 1 || $m > 12) {
                    continue;
                }
                $val = sprintf('%04d-%02d', $y, $m);
                if (!isset($map[$val])) {
                    $map[$val] = [
                        'value' => $val,
                        'label' => $this->formatIndonesianMonth($y, $m, false),
                        'short' => $this->formatIndonesianMonth($y, $m, true),
                    ];
                }
            }

            krsort($map);
            return array_values($map);
        });
    }

    /**
     * Menu Penagihan Lapangan (Untuk Penagih/Kolektor Pelanggan Reguler)
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'unpaid');
        if (!in_array($activeTab, ['unpaid', 'partial', 'promise', 'overdue', 'paid'])) {
            $activeTab = 'unpaid';
        }

        $userAccessibleAreaIds = auth()->user()->getAccessibleAreaIds();
        $periodInfo = $this->resolvePeriodFilter($request);
        $hasManualDate = $request->filled('start_date') || $request->filled('end_date');

        // Helper untuk membangun query dengan filter bulan, area, desa, tanggal, dan search
        $buildFilteredQuery = function ($tabType) use ($request, $userAccessibleAreaIds, $periodInfo, $hasManualDate) {
            $q = Invoice::where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->where('status', '!=', 'cancelled')
                ->where(function($sq) {
                    $sq->where('period_year', '>', 2026)
                      ->orWhere(function($sub) {
                          $sub->where('period_year', 2026)->where('period_month', '>', 10);
                      })
                      ->orWhere(function($sub) {
                          $sub->where('is_prorata', true)
                              ->orWhere('billing_type', 'prorata');
                      });
                })
                ->whereHas('customer', function ($c) use ($tabType) {
                    $c->where(function ($sq) {
                        $sq->whereNull('service_status')
                           ->orWhereNotIn('service_status', ['gratis', 'free_home']);
                    });
                    if ($tabType !== 'paid') {
                        $c->excludeTerminatedAndPencabutan()->excludeActiveCuti();
                    }
                });

            // Terapkan filter Bulan / Periode (default: Sudah Lunas = bulan berjalan, tab lain = semua tunggakan aktif)
            $this->applyPeriodFilter($q, $tabType, $periodInfo, $hasManualDate);

            // Tagihan belum lunas yang tanggal terbitnya masih di masa depan (bulan depan, misal pascabayar terbit 1 Des 2026)
            // tidak boleh muncul di daftar kerja penagih lapangan sebelum tanggal terbit resminya tiba
            if ($tabType !== 'paid') {
                $q->where(function($sq) {
                    $sq->whereNull('issued_date')
                       ->orWhereDate('issued_date', '<=', Carbon::today());
                });
            }

            // Terapkan penyamaran data penagihan jika aktif untuk akun ini
            \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($q, 'invoices.customer_id', null, 'billing');

            if (!empty($userAccessibleAreaIds)) {
                $q->whereHas('customer', fn($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
            }

            if ($request->filled('area_id')) {
                $areaId = $request->area_id;
                $q->whereHas('customer', fn($c) => $c->where('area_id', $areaId));
            }

            // Filter Desa / Kelurahan berdasarkan alamat pelanggan
            if ($request->filled('desa')) {
                $desa = trim($request->desa);
                $desaNoSpace = str_replace(' ', '', $desa);
                $q->whereHas('customer', function($cq) use ($desa, $desaNoSpace) {
                    $cq->where(function($sub) use ($desa, $desaNoSpace) {
                        $sub->where('address', 'like', "%{$desa}%")
                            ->orWhere('address', 'like', "%{$desaNoSpace}%");
                    });
                });
            }

            if ($request->filled('search')) {
                $search = trim($request->search);
                $q->where(function($sq) use ($search) {
                    $sq->where('invoice_number', 'like', "%{$search}%")
                       ->orWhereHas('customer', function($cq) use ($search) {
                           $cq->where('name', 'like', "%{$search}%")
                              ->orWhere('phone', 'like', "%{$search}%")
                              ->orWhere('customer_code', 'like', "%{$search}%")
                              ->orWhere('address', 'like', "%{$search}%");
                       });
                });
            }

            // Filter Tanggal
            if ($tabType === 'paid') {
                if ($request->filled('start_date')) {
                    $q->whereHas('payments', fn($pq) => $pq->where('status', 'verified')->whereDate('payment_date', '>=', $request->start_date));
                }
                if ($request->filled('end_date')) {
                    $q->whereHas('payments', fn($pq) => $pq->where('status', 'verified')->whereDate('payment_date', '<=', $request->end_date));
                }
                $q->where('status', 'paid');
            } elseif ($tabType === 'overdue') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $billingTz = config('billing.timezone', 'Asia/Jakarta');
                $billingTodayStr = Carbon::today($billingTz)->toDateString();
                $dbNow = now()->copy()->setTimezone(config('app.timezone', 'UTC'));
                $q->whereIn('status', ['unpaid', 'overdue'])
                  ->where(function ($dueQ) use ($dbNow, $billingTodayStr) {
                      $dueQ->where(fn ($sub) => $sub->whereNotNull('isolation_at')->where('isolation_at', '<=', $dbNow))
                           ->orWhere(fn ($sub) => $sub->whereNull('isolation_at')->whereDate('due_date', '<', $billingTodayStr));
                  })
                  ->where(function($sq) use ($billingTodayStr) {
                      // Janji bayar aktif mendatang difokuskan ke tab Janji Bayar agar tidak duplikasi
                      $sq->whereNull('promise_date')
                         ->orWhereDate('promise_date', '<', $billingTodayStr);
                  });
            } elseif ($tabType === 'partial') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->where('status', 'partial');
            } elseif ($tabType === 'promise') {
                if ($request->filled('start_date')) {
                    $q->whereDate('promise_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('promise_date', '<=', $request->end_date);
                }
                $q->whereNotNull('promise_date')->where('status', '!=', 'paid');
            } else { // unpaid
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial', 'overdue']);
            }

            return $q;
        };

        // Hitung statistik untuk kelima tab dengan SQL agregat murni (tanpa hidrasi ribuan model Eloquent + payments)
        $aggregateRemaining = function (string $tabName) use ($buildFilteredQuery): array {
            $baseQ = $buildFilteredQuery($tabName);
            $row = $baseQ->toBase()
                ->leftJoin(\Illuminate\Support\Facades\DB::raw("(SELECT invoice_id, SUM(amount) AS verified_paid FROM payments WHERE status = 'verified' GROUP BY invoice_id) AS p_sum"), 'p_sum.invoice_id', '=', 'invoices.id')
                ->selectRaw('COUNT(invoices.id) AS cnt, COALESCE(SUM(GREATEST(0, invoices.amount - COALESCE(p_sum.verified_paid, 0))), 0) AS rem_total, COALESCE(SUM(invoices.amount), 0) AS gross_total')
                ->first();
            return [
                'count' => (int) ($row->cnt ?? 0),
                'remaining' => (float) ($row->rem_total ?? 0),
                'gross' => (float) ($row->gross_total ?? 0),
            ];
        };

        $unpaidAgg = $aggregateRemaining('unpaid');
        $unpaidCount = $unpaidAgg['count'];
        $unpaidTotal = $unpaidAgg['remaining'];

        $partialAgg = $aggregateRemaining('partial');
        $partialCount = $partialAgg['count'];
        $partialTotal = $partialAgg['remaining'];

        $promiseAgg = $aggregateRemaining('promise');
        $promiseCount = $promiseAgg['count'];
        $promiseTotal = $promiseAgg['remaining'];

        $overdueAgg = $aggregateRemaining('overdue');
        $overdueCount = $overdueAgg['count'];
        $overdueTotal = $overdueAgg['remaining'];

        $paidAgg = $aggregateRemaining('paid');
        $paidCount = $paidAgg['count'];
        $paidTotal = $paidAgg['gross'];

        // Uang yang sudah diterima hari ini
        $todayPaymentsQuery = Payment::whereDate('payment_date', Carbon::today())
            ->whereHas('invoice', fn($q) => $q->where('is_reseller_balance', false));

        if (!empty($userAccessibleAreaIds)) {
            $todayPaymentsQuery->whereHas('customer', fn($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
        }

        if ($request->filled('area_id')) {
            $todayPaymentsQuery->whereHas('customer', fn($c) => $c->where('area_id', $request->area_id));
        }

        if ($request->filled('desa')) {
            $desa = trim($request->desa);
            $desaNoSpace = str_replace(' ', '', $desa);
            $todayPaymentsQuery->whereHas('customer', function($cq) use ($desa, $desaNoSpace) {
                $cq->where(function($sub) use ($desa, $desaNoSpace) {
                    $sub->where('address', 'like', "%{$desa}%")
                        ->orWhere('address', 'like', "%{$desaNoSpace}%");
                });
            });
        }

        $todayVerifiedAmount = (float) (clone $todayPaymentsQuery)->where('status', 'verified')->sum('amount');
        $todayVerifiedCount = (clone $todayPaymentsQuery)->where('status', 'verified')->count();
        $todayPendingAmount = (float) (clone $todayPaymentsQuery)->where('status', 'pending')->sum('amount');
        $todayPendingCount = (clone $todayPaymentsQuery)->where('status', 'pending')->count();

        // ── Evaluasi Hak Akses Admin vs Karyawan & Nominal Terima Setoran Petugas ──
        $user = auth()->user();
        $userId = $user ? $user->id : 0;
        $isAdmin = $this->canValidateSettlements($user);

        // Hitung nominal uang yang ditagih / diterima oleh akun petugas ini (collected_by)
        $myPaymentsQuery = Payment::where('collected_by', $userId)
            ->whereHas('invoice', fn($q) => $q->where('is_reseller_balance', false));

        $todayDate = Carbon::today()->toDateString();
        $currentMonth = Carbon::today()->month;
        $currentYear = Carbon::today()->year;

        // 1. Terima Setoran Hari Ini - Menunggu Validasi (Fisik uang tunai di tangan penagih)
        $myTodayPendingAmount = (float) (clone $myPaymentsQuery)
            ->whereDate('payment_date', $todayDate)
            ->where('status', 'pending')
            ->sum('amount');
        $myTodayPendingCount = (clone $myPaymentsQuery)
            ->whereDate('payment_date', $todayDate)
            ->where('status', 'pending')
            ->count();

        // 2. Terima Setoran Hari Ini - Terverifikasi (Sudah disetorkan & divalidasi kantor hari ini)
        $myTodayVerifiedAmount = (float) (clone $myPaymentsQuery)
            ->whereDate('payment_date', $todayDate)
            ->where('status', 'verified')
            ->sum('amount');
        $myTodayVerifiedCount = (clone $myPaymentsQuery)
            ->whereDate('payment_date', $todayDate)
            ->where('status', 'verified')
            ->count();

        // 3. Total Terima Setoran Hari Ini (Pending + Verified)
        $myTodayTotalAmount = $myTodayPendingAmount + $myTodayVerifiedAmount;
        $myTodayTotalCount = $myTodayPendingCount + $myTodayVerifiedCount;

        // 4. Terima Setoran Bulan Ini
        $myMonthAmount = (float) (clone $myPaymentsQuery)
            ->whereYear('payment_date', $currentYear)
            ->whereMonth('payment_date', $currentMonth)
            ->sum('amount');
        $myMonthCount = (clone $myPaymentsQuery)
            ->whereYear('payment_date', $currentYear)
            ->whereMonth('payment_date', $currentMonth)
            ->count();

        // 5. Total Seluruh Riwayat Setoran Petugas
        $myAllAmount = (float) (clone $myPaymentsQuery)->sum('amount');
        $myAllCount = (clone $myPaymentsQuery)->count();

        $collectorStats = [
            'today_pending_amount' => $myTodayPendingAmount,
            'today_pending_count' => $myTodayPendingCount,
            'today_verified_amount' => $myTodayVerifiedAmount,
            'today_verified_count' => $myTodayVerifiedCount,
            'today_total_amount' => $myTodayTotalAmount,
            'today_total_count' => $myTodayTotalCount,
            'month_amount' => $myMonthAmount,
            'month_count' => $myMonthCount,
            'all_amount' => $myAllAmount,
            'all_count' => $myAllCount,
        ];

        // Data Invoice dengan pagination dan eager loading customer detail
        $invoices = $buildFilteredQuery($activeTab)
            ->with(['customer.areaModel', 'customer.package', 'customer.surveys', 'customer.ont', 'payments'])
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function ($invoice) {
                $verifiedPaid = $invoice->payments->where('status', 'verified')->sum('amount');
                $pendingPaid = $invoice->payments->where('status', 'pending')->sum('amount');
                $customer = $invoice->customer;

                // Ekstraksi Foto KTP
                $identityPhotoUrl = null;
                if ($customer?->identity_photo) {
                    $identityPhotoUrl = str_starts_with($customer->identity_photo, 'http')
                        ? $customer->identity_photo
                        : asset('storage/' . $customer->identity_photo);
                }

                // Ekstraksi Foto Rumah (dari customer langsung, atau survey, atau ONT)
                $housePhotoUrl = null;
                if ($customer?->house_photo) {
                    $housePhotoUrl = str_starts_with($customer->house_photo, 'http')
                        ? $customer->house_photo
                        : asset('storage/' . $customer->house_photo);
                }
                if (!$housePhotoUrl && $customer?->surveys) {
                    foreach ($customer->surveys as $survey) {
                        if (is_array($survey->photos)) {
                            foreach ($survey->photos as $p) {
                                $label = is_array($p) ? ($p['label'] ?? '') : '';
                                $path = is_array($p) ? ($p['path'] ?? '') : (is_string($p) ? $p : '');
                                if (stripos($label, 'rumah') !== false && !empty($path)) {
                                    $housePhotoUrl = str_starts_with($path, 'http') ? $path : asset('storage/' . $path);
                                    break 2;
                                }
                            }
                        }
                    }
                }
                if (!$housePhotoUrl && $customer?->ont?->photo_customer) {
                    $path = $customer->ont->photo_customer;
                    $housePhotoUrl = str_starts_with($path, 'http') ? $path : asset('storage/' . $path);
                }
                if (!$housePhotoUrl && $customer?->ont?->photo_installation) {
                    $path = $customer->ont->photo_installation;
                    $housePhotoUrl = str_starts_with($path, 'http') ? $path : asset('storage/' . $path);
                }

                $customerDetails = [
                    'id' => $customer?->id,
                    'customer_code' => $customer?->customer_code,
                    'name' => $customer?->name,
                    'phone' => $customer?->phone,
                    'address' => $customer?->address,
                    'area' => $customer?->areaModel?->name ?? $customer?->area,
                    'package' => $customer?->package?->name,
                    'latitude' => $customer?->latitude,
                    'longitude' => $customer?->longitude,
                    'identity_photo_url' => $identityPhotoUrl,
                    'house_photo_url' => $housePhotoUrl,
                ];
                
                return array_merge($invoice->toArray(), [
                    'remaining' => max(0, $invoice->amount - $verifiedPaid),
                    'total_paid' => $verifiedPaid,
                    'pending_amount' => $pendingPaid,
                    'effective_remaining' => max(0, $invoice->amount - $verifiedPaid - $pendingPaid),
                    'customer_details' => $customerDetails,
                ]);
            });

        // Daftar Area untuk dropdown
        $areasQuery = Area::orderBy('name');
        if (!empty($userAccessibleAreaIds)) {
            $areasQuery->whereIn('id', $userAccessibleAreaIds);
        }
        $areas = $areasQuery->get(['id', 'name']);

        // Mapping desa dinamis (cached 10 menit agar tidak regex-scan ribuan alamat di setiap klik menu)
        $companyKey = session('active_company_id') ?: (auth()->user()?->company_id ?: 'default');
        $areaHash = md5($areas->pluck('id')->implode(','));
        $desaCache = \Illuminate\Support\Facades\Cache::remember("cb_desas_v1_c{$companyKey}_{$areaHash}", 600, function () use ($areas) {
            $areaDesasMap = [];
            $allDesasCollection = collect();

            foreach ($areas as $areaItem) {
                $areaId = $areaItem->id;
                $dList = collect();

                $areaCustAddrs = Customer::where(function($q) use ($areaId, $areaItem) {
                    $q->where('area_id', $areaId)
                      ->orWhere('area', $areaItem->name);
                })->whereNotNull('address')->pluck('address');

                foreach ($areaCustAddrs as $addr) {
                    if (preg_match_all('/(?:Kel\.?|Kelurahan|Desa)\s*([a-zA-Z0-9\s]+?)(?=\s+(?:Kec|Kab|RT|RW|No|\d)|[,\n\r\.\-]|$)/i', $addr, $matches)) {
                        foreach ($matches[1] as $m) {
                            $val = trim($m);
                            if (strlen($val) >= 2 && strlen($val) <= 40 && !in_array(strtolower($val), ['kec', 'kab', 'rt', 'rw', 'jalan', 'jl'])) {
                                $dList->push(ucwords(strtolower($val)));
                            }
                        }
                    }
                }

                $cleanList = $dList->unique()->sort()->values()->all();
                $areaDesasMap[$areaId] = $cleanList;
                $allDesasCollection = $allDesasCollection->merge($cleanList);
            }

            $allCustAddrs = Customer::whereNotNull('address')->pluck('address');
            foreach ($allCustAddrs as $addr) {
                if (preg_match_all('/(?:Kel\.?|Kelurahan|Desa)\s*([a-zA-Z0-9\s]+?)(?=\s+(?:Kec|Kab|RT|RW|No|\d)|[,\n\r\.\-]|$)/i', $addr, $matches)) {
                    foreach ($matches[1] as $m) {
                        $val = trim($m);
                        if (strlen($val) >= 2 && strlen($val) <= 40 && !in_array(strtolower($val), ['kec', 'kab', 'rt', 'rw', 'jalan', 'jl'])) {
                            $allDesasCollection->push(ucwords(strtolower($val)));
                        }
                    }
                }
            }

            return [
                'map' => $areaDesasMap,
                'all' => $allDesasCollection->unique()->sort()->values()->all(),
            ];
        });

        $areaDesasMap = $desaCache['map'];
        $allDesas = $desaCache['all'];

        // Jika ada filter area_id aktif, opsi desa disesuaikan dengan area tersebut
        $activeDesas = $request->filled('area_id') && isset($areaDesasMap[$request->area_id])
            ? $areaDesasMap[$request->area_id]
            : $allDesas;

        return Inertia::render('CustomerBilling/Index', [
            'invoices' => $invoices,
            'activeTab' => $activeTab,
            'areas' => $areas,
            'desas' => $activeDesas,
            'area_desas' => $areaDesasMap,
            'available_periods' => $this->getAvailablePeriods(),
            'paid_period_badge' => $periodInfo['paid_badge'],
            'current_month_short' => $periodInfo['current_short'],
            'is_admin' => $isAdmin,
            'collector_stats' => $collectorStats,
            'filters' => [
                'tab' => $activeTab,
                'period' => $periodInfo['raw'],
                'area_id' => $request->area_id ?? '',
                'desa' => $request->desa ?? '',
                'start_date' => $request->start_date ?? '',
                'end_date' => $request->end_date ?? '',
                'search' => $request->search ?? '',
            ],
            'stats' => [
                // Jika bukan admin (akun karyawan/petugas), sembunyikan nominal total belum lunas perusahaan
                'unpaid' => [
                    'total' => $isAdmin ? $unpaidTotal : 0,
                    'count' => $unpaidCount,
                ],
                'partial' => [
                    'total' => $isAdmin ? $partialTotal : 0,
                    'count' => $partialCount,
                ],
                'promise' => [
                    'total' => $isAdmin ? $promiseTotal : 0,
                    'count' => $promiseCount,
                ],
                'overdue' => [
                    'total' => $isAdmin ? $overdueTotal : 0,
                    'count' => $overdueCount,
                ],
                'paid' => [
                    'total' => $isAdmin ? $paidTotal : 0,
                    'count' => $paidCount,
                ],
                'today' => [
                    'verified_amount' => $todayVerifiedAmount,
                    'verified_count' => $todayVerifiedCount,
                    'pending_amount' => $todayPendingAmount,
                    'pending_count' => $todayPendingCount,
                    'total_amount' => $todayVerifiedAmount + $todayPendingAmount,
                ],
            ]
        ]);
    }

    /**
     * Penagih menerima uang di lapangan (Submit Pembayaran Pending)
     */
    public function collect(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_date' => 'required|date',
            'payment_method' => 'required|string',
            'notes' => 'nullable|string',
            'is_direct_payment' => 'nullable|boolean',
            'internet_action' => 'nullable|in:on,off',
        ]);
        $internetAction = $validated['internet_action'] ?? null;

        $user = auth()->user();
        $isAdmin = $this->canValidateSettlements($user);

        if (!$user || (!$isAdmin && !$user->canAny(['customer_billing_collect', 'invoices_pay', 'menu_customer_billing']))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menerima setoran tagihan pelanggan.');
        }

        if (!$isAdmin && !$user->canAny(['customer_billing_view_all', 'invoices_view_all', 'customers_all_view_all'])) {
            $accessibleAreaIds = array_values(array_filter(array_map('intval', $user->getAccessibleAreaIds())));
            if (!empty($accessibleAreaIds) && $invoice->customer_id) {
                $invoice->loadMissing('customer');
                $cust = $invoice->customer;
                $inArea = $cust && $cust->area_id && in_array((int) $cust->area_id, $accessibleAreaIds, true);
                if (!$inArea) {
                    $areaNames = Area::whereIn('id', $accessibleAreaIds)->pluck('name')->filter()->all();
                    $inArea = $cust && !empty($areaNames) && in_array($cust->area, $areaNames, true);
                }
                if (!$inArea) {
                    abort(403, 'Anda tidak memiliki akses wilayah untuk menerima setoran tagihan pelanggan ini.');
                }
            }
        }

        // Pelunasan langsung tanpa validasi (is_direct_payment) hanya diizinkan untuk Admin/Finance/Kasir
        $isDirect = !empty($validated['is_direct_payment']) && $isAdmin;

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();

            if ($lockedInvoice->is_reseller_balance) {
                DB::rollBack();
                return back()->with('error', 'Tagihan saldo/kasbon reseller tidak dapat ditagih melalui menu penagihan pelanggan internet.');
            }

            if ($lockedInvoice->status === 'cancelled') {
                DB::rollBack();
                return back()->with('error', 'Tagihan ini sudah dibatalkan dan tidak dapat menerima pembayaran.');
            }

            $customerModel = \App\Models\Customer::withoutGlobalScopes()->find($lockedInvoice->customer_id);
            if ($cutiBlockMsg = app(\App\Services\CutiBillingService::class)->paymentBlockMessage($customerModel)) {
                DB::rollBack();
                return back()->with('error', $cutiBlockMsg);
            }

            $verifiedPaid = (float) $lockedInvoice->payments()->where('status', 'verified')->sum('amount');
            $pendingPaid = (float) $lockedInvoice->payments()->where('status', 'pending')->sum('amount');
            $effectiveRemaining = max(0, (float) $lockedInvoice->amount - $verifiedPaid - $pendingPaid);

            if ($validated['amount'] > $effectiveRemaining) {
                DB::rollBack();
                $msg = 'Nominal melebihi sisa tagihan yang dapat diterima (Rp ' . number_format($effectiveRemaining, 0, ',', '.') . ').';
                if ($pendingPaid > 0) {
                    $msg .= ' Terdapat setoran pending sebesar Rp ' . number_format($pendingPaid, 0, ',', '.') . ' yang menunggu validasi — harap validasi atau batalkan terlebih dahulu di menu Validasi Setoran agar tidak terjadi dobel kas.';
                }
                return back()->with('error', $msg);
            }

            $invoice = $lockedInvoice;

            $paymentData = [
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'payment_date' => $validated['payment_date'],
                'notes' => $validated['notes'],
                'status' => $isDirect ? 'verified' : 'pending',
                'collected_by' => auth()->id()
            ];
            if (Payment::hasInternetActionColumn() && in_array($internetAction, ['on', 'off'], true)) {
                $paymentData['internet_action'] = $internetAction;
            }
            if ($isDirect && Payment::hasVerifiedColumns()) {
                $paymentData['verified_by'] = auth()->id();
                $paymentData['verified_at'] = now();
            }
            $payment = Payment::create($paymentData);

            $billingIsolation = app(\App\Services\BillingIsolationService::class);
            $connectionResult = null;
            $applyExplicitInternetAction = function () use ($customerModel, $internetAction, $billingIsolation, $invoice, $isDirect, &$connectionResult): void {
                if (!$customerModel || !in_array($internetAction, ['on', 'off'], true)) {
                    return;
                }
                $beforeStatus = $customerModel->fresh()?->status;
                $connectionResult = $billingIsolation->setConnectionForBilling(
                    $customerModel,
                    $internetAction === 'on',
                    deferSync: true,
                    exemptCurrentOverdue: $internetAction === 'on'
                );
                $afterStatus = $customerModel->fresh()?->status;
                if ($beforeStatus !== $afterStatus) {
                    \App\Models\AuditLog::createLog(
                        $internetAction === 'on' ? 'Nyalakan Internet (Penagihan)' : 'Matikan Internet (Penagihan)',
                        $customerModel,
                        $beforeStatus,
                        $afterStatus,
                        ($internetAction === 'on' ? 'Membuka isolir / menyalakan internet' : 'Mematikan / mengisolir internet')
                            . " saat penerimaan pembayaran #{$invoice->invoice_number}"
                            . ($isDirect ? ' (Bayar Langsung Kantor)' : ' (Pending Validasi)')
                            . ' oleh ' . (auth()->user()?->name ?? 'Petugas')
                    );
                }
            };

            $connectionNote = '';
            $formatConnectionNote = function (?array $res, ?string $action): string {
                if (!$res || !$action) {
                    return '';
                }
                if (($res['state'] ?? '') === 'blocked') {
                    return ' Catatan: Internet pelanggan tetap diblokir oleh penonaktifan manual atau status isolir khusus.';
                }
                return $action === 'on'
                    ? ' Koneksi internet pelanggan langsung diaktifkan (sync MikroTik & RADIUS).'
                    : ' Koneksi internet pelanggan dimatikan / tetap terisolir (sync MikroTik & RADIUS).';
            };

            if ($isDirect) {
                // If it's a direct payment at the office, settle immediately
                $totalPaid = $invoice->payments()->where('status', 'verified')->sum('amount');
                $newStatus = $totalPaid >= $invoice->amount ? 'paid' : 'partial';
                $oldStatus = $invoice->status;

                if ($totalPaid >= $invoice->amount) {
                    $invoice->update(['status' => 'paid']);
                    if (in_array($internetAction, ['on', 'off'], true)) {
                        $applyExplicitInternetAction();
                    } elseif ($invoice->customer) {
                        $billingIsolation->releaseAfterPayment($invoice->customer);
                    }
                } elseif ($totalPaid > 0) {
                    $invoice->update(['status' => 'partial']);
                    if (in_array($internetAction, ['on', 'off'], true)) {
                        $applyExplicitInternetAction();
                    }
                }

                \App\Models\AuditLog::createLog(
                    'Pelunasan Tagihan Langsung (' . ($newStatus === 'paid' ? 'Lunas' : 'Sebagian') . ')',
                    $invoice,
                    $oldStatus,
                    $newStatus,
                    "Penerimaan pembayaran tagihan #{$invoice->invoice_number} sebesar Rp " . number_format($validated['amount'], 0, ',', '.') . " secara langsung oleh " . (auth()->user()?->name ?? 'Petugas') . ($internetAction ? ' [Internet: ' . strtoupper($internetAction) . ']' : '') . ($validated['notes'] ? " ({$validated['notes']})" : "")
                );

                $connectionNote = $formatConnectionNote($connectionResult, $internetAction);
                DB::commit();
                return back()->with('success', 'Pembayaran langsung di kantor berhasil diproses dan invoice diperbarui.' . $connectionNote);
            } else {
                if (in_array($internetAction, ['on', 'off'], true)) {
                    $applyExplicitInternetAction();
                }

                \App\Models\AuditLog::createLog(
                    'Penerimaan Setoran Tagihan (Pending)',
                    $invoice,
                    $invoice->status,
                    $invoice->status,
                    "Penerimaan uang tagihan #{$invoice->invoice_number} sebesar Rp " . number_format($validated['amount'], 0, ',', '.') . " dicatat oleh " . (auth()->user()?->name ?? 'Petugas') . ($internetAction ? ' [Internet: ' . strtoupper($internetAction) . ']' : '') . " (Menunggu Validasi Kasir/Admin)"
                );
            }

            $connectionNote = $formatConnectionNote($connectionResult, $internetAction);
            DB::commit();
            return back()->with('success', 'Penerimaan pembayaran dari pelanggan berhasil dicatat. Menunggu validasi admin.' . $connectionNote);
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Menu Validasi Setoran Pelanggan (Untuk Admin)
     */
    public function settlements(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $this->canValidateSettlements($user);
        $canCancelVerified = $isAdmin || ($user && method_exists($user, 'can') && $user->can('customer_settlements_cancel'));
        $hasGlobalSettlementView = $user && (
            $user->isAdmin()
            || $user->isSuperAdmin()
            || (method_exists($user, 'can') && (
                $user->can('invoices_view_all')
                || $user->can('customer_billing_view_all')
                || $user->can('customers_all_view_all')
            ))
            || ($isAdmin && !(method_exists($user, 'can') && ($user->can('customer_billing_view_area') || $user->can('invoices_view_area'))))
        );
        $userAccessibleAreaIds = ($user && !$hasGlobalSettlementView)
            ? $user->getAccessibleAreaIds()
            : [];

        $activeTab = in_array($request->get('tab'), ['pending', 'verified'], true)
            ? $request->get('tab')
            : 'pending';

        $makeBaseQuery = function () use ($isAdmin, $user, $userAccessibleAreaIds) {
            $q = Payment::whereHas('invoice', function ($iq) {
                $iq->where('is_reseller_balance', false);
            });

            if (!$isAdmin && $user) {
                $q->where('collected_by', $user->id);
            } elseif (!empty($userAccessibleAreaIds)) {
                $q->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
            }

            return $q;
        };

        // Base query dengan filter non-tanggal (untuk kartu Hari Ini & Bulan Ini)
        $statsNoDateQuery = $makeBaseQuery();
        $this->applySettlementCommonFilters($statsNoDateQuery, $request, false);

        // Base query dengan seluruh filter aktif termasuk tanggal (agar kartu & badge tab Menunggu/Tervalidasi 100% cocok dengan isi tabel)
        $statsFilteredQuery = $makeBaseQuery();
        $this->applySettlementCommonFilters($statsFilteredQuery, $request, true);

        $todayStr = now()->toDateString();
        $nowObj = now();
        $stats = [
            'pending_count' => (clone $statsFilteredQuery)->where('status', 'pending')->count(),
            'pending_amount' => (float) (clone $statsFilteredQuery)->where('status', 'pending')->sum('amount'),
            'today_verified_count' => (clone $statsNoDateQuery)->where('status', 'verified')->whereDate('payment_date', $todayStr)->count(),
            'today_verified_amount' => (float) (clone $statsNoDateQuery)->where('status', 'verified')->whereDate('payment_date', $todayStr)->sum('amount'),
            'month_verified_count' => (clone $statsNoDateQuery)->where('status', 'verified')->whereYear('payment_date', $nowObj->year)->whereMonth('payment_date', $nowObj->month)->count(),
            'month_verified_amount' => (float) (clone $statsNoDateQuery)->where('status', 'verified')->whereYear('payment_date', $nowObj->year)->whereMonth('payment_date', $nowObj->month)->sum('amount'),
            'total_verified_count' => (clone $statsFilteredQuery)->where('status', 'verified')->count(),
            'total_verified_amount' => (float) (clone $statsFilteredQuery)->where('status', 'verified')->sum('amount'),
            'today_date' => $todayStr,
            'month_start' => $nowObj->copy()->startOfMonth()->toDateString(),
            'month_end' => $nowObj->copy()->endOfMonth()->toDateString(),
        ];

        $query = $makeBaseQuery()->with(['invoice.payments', 'customer', 'collector:id,name', 'verifier:id,name']);
        $this->applySettlementCommonFilters($query, $request, true);

        if ($activeTab === 'verified') {
            $query->where('status', 'verified')
                ->orderByDesc('payment_date')
                ->orderByDesc('id');
        } else {
            $query->where('status', 'pending')
                ->orderByDesc('id');
        }

        $perPage = max(10, min(100, (int) ($request->get('per_page', 10))));
        $payments = $query->paginate($perPage)
            ->withQueryString()
            ->through(function ($payment) use ($user) {
                if ($payment->invoice) {
                    $verifiedPaid = $payment->invoice->payments->where('status', 'verified')->sum('amount');
                    $pendingPaid = $payment->invoice->payments->where('status', 'pending')->sum('amount');

                    $payment->invoice->setAttribute('remaining', max(0, $payment->invoice->amount - $verifiedPaid));
                    $payment->invoice->setAttribute('total_paid', $verifiedPaid);
                    $payment->invoice->setAttribute('pending_amount', $pendingPaid);
                }
                $payment->setAttribute('payment_date_ymd', $payment->payment_date ? Carbon::parse($payment->payment_date)->format('Y-m-d') : null);
                $payment->setAttribute('created_date_ymd', $payment->created_at ? $payment->created_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d') : null);
                $payment->setAttribute('created_time_wib', $payment->created_at ? $payment->created_at->copy()->timezone('Asia/Jakarta')->format('H:i') : null);
                $payment->setAttribute('created_short_wib', $payment->created_at ? $payment->created_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M, H:i') : null);
                $payment->setAttribute('verifier_name', $payment->verifier?->name ?: ($payment->payment_method === 'payment_gateway' ? 'Payment Gateway Otomatis' : null));
                $payment->setAttribute('verified_at_wib', $payment->verified_at ? $payment->verified_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB' : null);
                $payment->setAttribute('can_cancel', $this->canCancelSettlement($user, $payment));
                return $payment;
            });

        // Daftar penagih untuk opsi filter (termasuk seluruh user perusahaan yang pernah mencatat pembayaran + karyawan aktif)
        if (!$isAdmin && $user) {
            $collectors = \App\Models\User::where('id', $user->id)->get(['id', 'name']);
        } else {
            $collectorUserIds = Payment::whereNotNull('collected_by')->distinct()->pluck('collected_by');
            $eligibleCollectorIds = \App\Models\User::forAssignment()
                ->where('is_active', true)
                ->whereHas('roles', fn ($rq) => $rq->whereIn('name', ['penagih', 'kolektor', 'kolektor & sales', 'sales', 'admin', 'super admin', 'biller', 'teknisi', 'teknisi-2', 'hrd & finance', 'finance']))
                ->pluck('id');

            $mergedIds = $collectorUserIds->merge($eligibleCollectorIds)->filter()->unique()->values();
            $collectors = $mergedIds->isEmpty()
                ? collect()
                : \App\Models\User::forCurrentCompany()
                    ->whereIn('id', $mergedIds)
                    ->orderBy('name')
                    ->get(['id', 'name']);
        }

        return Inertia::render('CustomerBilling/Settlements', [
            'payments' => $payments,
            'activeTab' => $activeTab,
            'stats' => $stats,
            'is_admin' => $isAdmin,
            'can_approve' => $isAdmin,
            'can_cancel_verified' => $canCancelVerified,
            'filters' => [
                'search' => (string) $request->get('search', ''),
                'collector_id' => (string) $request->get('collector_id', ''),
                'payment_method' => (string) $request->get('payment_method', ''),
                'has_proof' => (string) $request->get('has_proof', ''),
                'start_date' => (string) $request->get('start_date', ''),
                'end_date' => (string) $request->get('end_date', ''),
                'per_page' => $perPage,
                'tab' => $activeTab,
            ],
            'collectors' => $collectors,
        ]);
    }

    /**
     * Admin / Finance menyetujui setoran penagih atau bukti transfer mandiri pelanggan.
     */
    public function approve(Request $request, Payment $payment)
    {
        $user = $request->user();
        if (!$this->canValidateSettlements($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memvalidasi setoran pelanggan.');
        }

        DB::beginTransaction();
        try {
            $lockedPayment = Payment::with(['invoice.customer', 'collector'])->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== 'pending') {
                DB::rollBack();
                return back()->with('error', 'Pembayaran ini sudah diproses sebelumnya dan tidak lagi berstatus menunggu.');
            }

            $invoice = $lockedPayment->invoice_id
                ? Invoice::withoutGlobalScopes()->with('customer')->whereKey($lockedPayment->invoice_id)->lockForUpdate()->first()
                : null;
            if (!$invoice || $invoice->is_reseller_balance) {
                DB::rollBack();
                return back()->with('error', 'Tagihan pelanggan tidak valid atau bukan merupakan tagihan pelanggan reguler.');
            }

            if ($invoice->status === 'cancelled') {
                DB::rollBack();
                return back()->with('error', "Validasi ditolak: Invoice #{$invoice->invoice_number} sudah dibatalkan. Silakan batalkan setoran pending ini.");
            }

            $verifiedPaid = (float) $invoice->payments()->withoutGlobalScopes()->where('status', 'verified')->sum('amount');
            $remainingInvoice = max(0, (float) $invoice->amount - $verifiedPaid);

            if ($remainingInvoice <= 0.01) {
                DB::rollBack();
                return back()->with(
                    'error',
                    "Validasi ditolak: Invoice #{$invoice->invoice_number} sudah berstatus LUNAS (terverifikasi Rp "
                    . number_format($verifiedPaid, 0, ',', '.')
                    . "). Batalkan setoran pending duplikat ini agar pembukuan kas tidak dobel."
                );
            }

            if ((float) $lockedPayment->amount > $remainingInvoice + 0.01) {
                DB::rollBack();
                return back()->with(
                    'error',
                    "Validasi ditolak: Nominal setoran pending (Rp "
                    . number_format((float) $lockedPayment->amount, 0, ',', '.')
                    . ") melebihi sisa tagihan Invoice #{$invoice->invoice_number} (sisa Rp "
                    . number_format($remainingInvoice, 0, ',', '.')
                    . "). Periksa riwayat pembayaran atau batalkan setoran ini agar kas tidak dobel."
                );
            }

            // Payment::saved() otomatis menyinkronkan status invoice & membuka isolir jika lunas (kecuali internet_action === 'off')
            $approveData = [
                'status' => 'verified',
            ];
            if (Payment::hasVerifiedColumns()) {
                $approveData['verified_by'] = auth()->id();
                $approveData['verified_at'] = now();
            }
            $lockedPayment->update($approveData);

            // Terapkan / sinkronkan ulang pilihan aksi internet yang dicatat saat penagihan (on/off)
            if ($invoice->customer && in_array($lockedPayment->internet_action, ['on', 'off'], true)) {
                app(\App\Services\BillingIsolationService::class)->setConnectionForBilling(
                    $invoice->customer,
                    $lockedPayment->internet_action === 'on',
                    deferSync: true,
                    exemptCurrentOverdue: $lockedPayment->internet_action === 'on'
                );
            }

            // AUTO INCENTIVE GENERATION (idempoten via firstOrCreate agar tidak pernah dobel)
            $collectorId = $lockedPayment->collected_by ?? $lockedPayment->collector?->id;
            if ($lockedPayment->collector && $lockedPayment->collector->incentive_rate > 0 && $collectorId) {
                \App\Models\Incentive::firstOrCreate(
                    ['reference_id' => 'payment_' . $lockedPayment->id],
                    [
                        'user_id' => $collectorId,
                        'amount' => $lockedPayment->collector->incentive_rate,
                        'type' => 'auto',
                        'description' => 'Insentif penagihan Invoice: ' . $invoice->invoice_number,
                        'incentive_date' => now(),
                        'status' => 'pending',
                    ]
                );
            }

            try {
                \App\Models\AuditLog::create([
                    'user_id' => $user?->id,
                    'user_name' => $user?->name ?? 'System',
                    'role' => $user?->role ?? 'admin',
                    'action' => 'approve_customer_settlement',
                    'entity_type' => 'Payment',
                    'entity_id' => $lockedPayment->id,
                    'notes' => "Memvalidasi setoran pelanggan {$invoice->invoice_number} sebesar Rp " . number_format((float) $lockedPayment->amount, 0, ',', '.'),
                    'ip_address' => $request->ip(),
                ]);
            } catch (\Throwable $logErr) {
            }

            DB::commit();
            return back()->with('success', 'Setoran pelanggan berhasil divalidasi dan tersinkronisasi ke Invoice.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses validasi: ' . $e->getMessage());
        }
    }

    /**
     * Admin / Finance membatalkan setoran (atau penagih membatalkan setoran pending miliknya sendiri).
     */
    public function cancel(Request $request, Payment $payment)
    {
        $user = $request->user();
        if (!$this->canCancelSettlement($user, $payment)) {
            abort(403, 'Anda tidak memiliki hak akses untuk membatalkan setoran ini.');
        }

        DB::beginTransaction();
        try {
            $lockedPayment = Payment::with('invoice')->lockForUpdate()->findOrFail($payment->id);
            $invoice = $lockedPayment->invoice;

            if ($invoice && $invoice->is_reseller_balance) {
                DB::rollBack();
                return back()->with('error', 'Pembayaran ini bukan merupakan setoran tagihan pelanggan reguler.');
            }

            if (!$this->canCancelSettlement($user, $lockedPayment)) {
                DB::rollBack();
                abort(403, 'Setoran sudah tervalidasi dan hanya dapat dibatalkan oleh Finance / Admin.');
            }

            // Hapus insentif pending jika ada yang terhubung
            \App\Models\Incentive::where('reference_id', 'payment_' . $lockedPayment->id)
                ->where('status', 'pending')
                ->delete();

            $amountCopy = (float) $lockedPayment->amount;
            $invNumCopy = $invoice?->invoice_number ?? ('INV#' . $lockedPayment->invoice_id);
            $wasVerified = ($lockedPayment->status === 'verified');
            $wasInternetOn = ($lockedPayment->internet_action === 'on');
            $customerForReconcile = $invoice?->customer ?: ($lockedPayment->customer_id ? \App\Models\Customer::withoutGlobalScopes()->find($lockedPayment->customer_id) : null);
            $payIdCopy = $lockedPayment->id;

            // Payment::deleted() otomatis menyinkronkan ulang status invoice & menghapus file proof_image
            $lockedPayment->delete();

            // Jika setoran yang dibatalkan sebelumnya mengaktifkan kompensasi internet (`on`), cabut exempt manual agar auto-isolir kembali berlaku!
            if ($customerForReconcile && ($wasInternetOn || $wasVerified) && \Illuminate\Support\Facades\Schema::hasColumn('customers', 'billing_manual_active_at')) {
                $hasOtherActiveOn = Payment::hasInternetActionColumn()
                    ? Payment::withoutGlobalScopes()
                        ->where('customer_id', $customerForReconcile->id)
                        ->where('internet_action', 'on')
                        ->whereIn('status', ['pending', 'verified'])
                        ->whereHas('invoice', fn ($iq) => $iq->whereIn('status', ['unpaid', 'partial', 'overdue']))
                        ->exists()
                    : false;
                if (!$hasOtherActiveOn && $customerForReconcile->billing_manual_active_at !== null) {
                    $customerForReconcile->forceFill(['billing_manual_active_at' => null])->saveQuietly();
                }
            }

            try {
                \App\Models\AuditLog::create([
                    'user_id' => $user?->id,
                    'user_name' => $user?->name ?? 'System',
                    'role' => $user?->role ?? 'admin',
                    'action' => 'cancel_customer_settlement',
                    'entity_type' => 'Payment',
                    'entity_id' => $payIdCopy,
                    'notes' => 'Membatalkan/menghapus setoran ' . ($wasVerified ? 'tervalidasi' : 'pending') . " {$invNumCopy} sebesar Rp " . number_format($amountCopy, 0, ',', '.'),
                    'ip_address' => $request->ip(),
                ]);
            } catch (\Throwable $logErr) {
            }

            DB::commit();

            if ($customerForReconcile) {
                try {
                    app(\App\Services\BillingIsolationService::class)->reconcile($customerForReconcile);
                } catch (\Throwable $recErr) {
                    \Illuminate\Support\Facades\Log::warning('[BILLING] Reconcile after customer settlement cancel failed: ' . $recErr->getMessage());
                }
            }

            return back()->with('success', 'Setoran pembayaran berhasil dibatalkan dan status Invoice serta isolir telah disinkronkan.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $httpEx) {
            throw $httpEx;
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal membatalkan setoran: ' . $e->getMessage());
        }
    }

    /**
     * Cetak (Print) & Download PDF Laporan Penagihan Pelanggan / Lembar Kerja Kolektor / Rekap Setoran
     */
    public function exportReport(Request $request)
    {
        $activeTab = $request->get('tab', 'unpaid');
        if (!in_array($activeTab, ['unpaid', 'partial', 'promise', 'overdue', 'paid'])) {
            $activeTab = 'unpaid';
        }

        $scope = $request->get('scope', 'active');
        if (!in_array($scope, ['active', 'collector_sheet', 'my_collections', 'all_summary'])) {
            $scope = 'active';
        }

        $isPdf = ($request->get('mode') === 'pdf');
        $user = auth()->user();
        $userId = $user ? $user->id : 0;
        $isAdmin = $this->canValidateSettlements($user);

        $userAccessibleAreaIds = $user ? $user->getAccessibleAreaIds() : [];
        $periodInfo = $this->resolvePeriodFilter($request);
        $hasManualDate = $request->filled('start_date') || $request->filled('end_date');

        $buildFilteredQuery = function ($tabType) use ($request, $userAccessibleAreaIds, $periodInfo, $hasManualDate) {
            $q = Invoice::where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->where('status', '!=', 'cancelled')
                ->where(function ($sq) {
                    $sq->where('period_year', '>', 2026)
                        ->orWhere(function ($sub) {
                            $sub->where('period_year', 2026)->where('period_month', '>', 10);
                        })
                        ->orWhere(function ($sub) {
                            $sub->where('is_prorata', true)
                                ->orWhere('billing_type', 'prorata');
                        });
                })
                ->whereHas('customer', function ($c) {
                    $c->where('status', '!=', 'terminated')
                      ->where(function ($sq) {
                          $sq->whereNull('service_status')
                             ->orWhereNotIn('service_status', ['gratis', 'free_home']);
                      });
                });

            // Terapkan filter Bulan / Periode yang sama dengan halaman utama
            $this->applyPeriodFilter($q, $tabType, $periodInfo, $hasManualDate);

            // Tagihan belum lunas yang tanggal terbitnya masih di masa depan tidak boleh muncul di lembar kerja kolektor
            if ($tabType !== 'paid') {
                $q->where(function ($sq) {
                    $sq->whereNull('issued_date')
                       ->orWhereDate('issued_date', '<=', Carbon::today());
                });
            }

            if (!empty($userAccessibleAreaIds)) {
                $q->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
            }

            if ($request->filled('area_id')) {
                $areaId = $request->area_id;
                $q->whereHas('customer', fn ($c) => $c->where('area_id', $areaId));
            }

            if ($request->filled('desa')) {
                $desa = trim($request->desa);
                $desaNoSpace = str_replace(' ', '', $desa);
                $q->whereHas('customer', function ($cq) use ($desa, $desaNoSpace) {
                    $cq->where(function ($sub) use ($desa, $desaNoSpace) {
                        $sub->where('address', 'like', "%{$desa}%")
                            ->orWhere('address', 'like', "%{$desaNoSpace}%");
                    });
                });
            }

            if ($request->filled('search')) {
                $search = trim($request->search);
                $q->where(function ($sq) use ($search) {
                    $sq->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%")
                                ->orWhere('customer_code', 'like', "%{$search}%")
                                ->orWhere('address', 'like', "%{$search}%");
                        });
                });
            }

            if ($tabType === 'paid') {
                if ($request->filled('start_date')) {
                    $q->whereHas('payments', fn ($pq) => $pq->where('status', 'verified')->whereDate('payment_date', '>=', $request->start_date));
                }
                if ($request->filled('end_date')) {
                    $q->whereHas('payments', fn ($pq) => $pq->where('status', 'verified')->whereDate('payment_date', '<=', $request->end_date));
                }
                $q->where('status', 'paid');
            } elseif ($tabType === 'overdue') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $billingTz = config('billing.timezone', 'Asia/Jakarta');
                $billingTodayStr = Carbon::today($billingTz)->toDateString();
                $dbNow = now()->copy()->setTimezone(config('app.timezone', 'UTC'));
                $q->whereIn('status', ['unpaid', 'overdue'])
                  ->where(function ($dueQ) use ($dbNow, $billingTodayStr) {
                      $dueQ->where(fn ($sub) => $sub->whereNotNull('isolation_at')->where('isolation_at', '<=', $dbNow))
                           ->orWhere(fn ($sub) => $sub->whereNull('isolation_at')->whereDate('due_date', '<', $billingTodayStr));
                  })
                  ->where(function ($sq) use ($billingTodayStr) {
                      $sq->whereNull('promise_date')
                         ->orWhereDate('promise_date', '<', $billingTodayStr);
                  });
            } elseif ($tabType === 'partial') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->where('status', 'partial');
            } elseif ($tabType === 'promise') {
                if ($request->filled('start_date')) {
                    $q->whereDate('promise_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('promise_date', '<=', $request->end_date);
                }
                $q->whereNotNull('promise_date')->where('status', '!=', 'paid');
            } else {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial', 'overdue']);
            }

            return $q;
        };

        // Statistik KPI
        $unpaidItems = $buildFilteredQuery('unpaid')->with('payments')->get(['id', 'amount', 'status']);
        $unpaidCount = $unpaidItems->count();
        $unpaidTotal = (float) $unpaidItems->sum(fn ($inv) => max(0, $inv->amount - $inv->payments->where('status', 'verified')->sum('amount')));

        $partialItems = $buildFilteredQuery('partial')->with('payments')->get(['id', 'amount', 'status']);
        $partialCount = $partialItems->count();
        $partialTotal = (float) $partialItems->sum(fn ($inv) => max(0, $inv->amount - $inv->payments->where('status', 'verified')->sum('amount')));

        $promiseItems = $buildFilteredQuery('promise')->with('payments')->get(['id', 'amount', 'status']);
        $promiseCount = $promiseItems->count();
        $promiseTotal = (float) $promiseItems->sum(fn ($inv) => max(0, $inv->amount - $inv->payments->where('status', 'verified')->sum('amount')));

        $overdueItems = $buildFilteredQuery('overdue')->with('payments')->get(['id', 'amount', 'status']);
        $overdueCount = $overdueItems->count();
        $overdueTotal = (float) $overdueItems->sum(fn ($inv) => max(0, $inv->amount - $inv->payments->where('status', 'verified')->sum('amount')));

        $paidItems = $buildFilteredQuery('paid')->with('payments')->get(['id', 'amount', 'status']);
        $paidCount = $paidItems->count();
        $paidTotal = (float) $paidItems->sum('amount');

        $todayPaymentsQuery = Payment::whereDate('payment_date', Carbon::today())
            ->whereHas('invoice', fn ($q) => $q->where('is_reseller_balance', false));
        if (!empty($userAccessibleAreaIds)) {
            $todayPaymentsQuery->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
        }
        if ($request->filled('area_id')) {
            $todayPaymentsQuery->whereHas('customer', fn ($c) => $c->where('area_id', $request->area_id));
        }
        if ($request->filled('desa')) {
            $desa = trim($request->desa);
            $desaNoSpace = str_replace(' ', '', $desa);
            $todayPaymentsQuery->whereHas('customer', function ($cq) use ($desa, $desaNoSpace) {
                $cq->where(function ($sub) use ($desa, $desaNoSpace) {
                    $sub->where('address', 'like', "%{$desa}%")
                        ->orWhere('address', 'like', "%{$desaNoSpace}%");
                });
            });
        }

        $todayVerifiedAmount = (float) (clone $todayPaymentsQuery)->where('status', 'verified')->sum('amount');
        $todayVerifiedCount = (clone $todayPaymentsQuery)->where('status', 'verified')->count();
        $todayPendingAmount = (float) (clone $todayPaymentsQuery)->where('status', 'pending')->sum('amount');
        $todayPendingCount = (clone $todayPaymentsQuery)->where('status', 'pending')->count();

        $myPaymentsQuery = Payment::where('collected_by', $userId)
            ->whereHas('invoice', fn ($q) => $q->where('is_reseller_balance', false));
        $todayDate = Carbon::today()->toDateString();
        $currentMonth = Carbon::today()->month;
        $currentYear = Carbon::today()->year;

        $myTodayPendingAmount = (float) (clone $myPaymentsQuery)->whereDate('payment_date', $todayDate)->where('status', 'pending')->sum('amount');
        $myTodayPendingCount = (clone $myPaymentsQuery)->whereDate('payment_date', $todayDate)->where('status', 'pending')->count();
        $myTodayVerifiedAmount = (float) (clone $myPaymentsQuery)->whereDate('payment_date', $todayDate)->where('status', 'verified')->sum('amount');
        $myTodayVerifiedCount = (clone $myPaymentsQuery)->whereDate('payment_date', $todayDate)->where('status', 'verified')->count();
        $myMonthAmount = (float) (clone $myPaymentsQuery)->whereYear('payment_date', $currentYear)->whereMonth('payment_date', $currentMonth)->sum('amount');
        $myMonthCount = (clone $myPaymentsQuery)->whereYear('payment_date', $currentYear)->whereMonth('payment_date', $currentMonth)->count();
        $myAllAmount = (float) (clone $myPaymentsQuery)->sum('amount');
        $myAllCount = (clone $myPaymentsQuery)->count();

        $collectorStats = [
            'today_pending_amount' => $myTodayPendingAmount,
            'today_pending_count' => $myTodayPendingCount,
            'today_verified_amount' => $myTodayVerifiedAmount,
            'today_verified_count' => $myTodayVerifiedCount,
            'today_total_amount' => $myTodayPendingAmount + $myTodayVerifiedAmount,
            'today_total_count' => $myTodayPendingCount + $myTodayVerifiedCount,
            'month_amount' => $myMonthAmount,
            'month_count' => $myMonthCount,
            'all_amount' => $myAllAmount,
            'all_count' => $myAllCount,
        ];

        $stats = [
            'unpaid' => ['total' => $unpaidTotal, 'count' => $unpaidCount],
            'partial' => ['total' => $partialTotal, 'count' => $partialCount],
            'promise' => ['total' => $promiseTotal, 'count' => $promiseCount],
            'overdue' => ['total' => $overdueTotal, 'count' => $overdueCount],
            'paid' => ['total' => $paidTotal, 'count' => $paidCount],
            'today' => [
                'verified_amount' => $todayVerifiedAmount,
                'verified_count' => $todayVerifiedCount,
                'pending_amount' => $todayPendingAmount,
                'pending_count' => $todayPendingCount,
                'total_amount' => $todayVerifiedAmount + $todayPendingAmount,
            ],
        ];

        $mapInvoiceToRow = function ($invoice) {
            $verifiedPaid = (float) $invoice->payments->where('status', 'verified')->sum('amount');
            $pendingPaid = (float) $invoice->payments->where('status', 'pending')->sum('amount');
            $customer = $invoice->customer;
            $lastPaidPayment = $invoice->payments->where('status', 'verified')->sortByDesc('payment_date')->first();

            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'period_label' => $invoice->period_label,
                'status' => $invoice->status,
                'amount' => (float) $invoice->amount,
                'total_paid' => $verifiedPaid,
                'pending_amount' => $pendingPaid,
                'remaining' => max(0, (float) $invoice->amount - $verifiedPaid),
                'due_date_formatted' => $invoice->due_date ? Carbon::parse($invoice->due_date)->format('d/m/Y') : '-',
                'promise_date' => $invoice->promise_date,
                'promise_date_formatted' => $invoice->promise_date ? Carbon::parse($invoice->promise_date)->format('d/m/Y') : null,
                'paid_date_formatted' => $lastPaidPayment && $lastPaidPayment->payment_date ? Carbon::parse($lastPaidPayment->payment_date)->format('d/m/Y') : null,
                'customer_name' => $customer?->name ?? 'Pelanggan',
                'customer_code' => $customer?->customer_code ?? '-',
                'customer_phone' => $customer?->phone ?? '-',
                'customer_address' => $customer?->address ?? '-',
                'customer_area' => $customer?->areaModel?->name ?? $customer?->area ?? '-',
                'customer_package' => $customer?->package?->name ?? '-',
            ];
        };

        // Data baris untuk tab aktif
        $invoiceRows = [];
        if ($scope === 'active' || $scope === 'all_summary') {
            $invoiceRows = $buildFilteredQuery($activeTab)
                ->with(['customer.areaModel', 'customer.package', 'payments'])
                ->latest('id')
                ->limit(600)
                ->get()
                ->map($mapInvoiceToRow)
                ->values()
                ->all();
        }

        // Data baris untuk Lembar Kerja Kolektor Lapangan (Tagihan Belum Lunas)
        $collectorSheetInvoices = [];
        if ($scope === 'collector_sheet') {
            $sheetTab = in_array($activeTab, ['unpaid', 'partial', 'promise', 'overdue']) ? $activeTab : 'unpaid';
            $collectorSheetInvoices = $buildFilteredQuery($sheetTab)
                ->with(['customer.areaModel', 'customer.package', 'payments'])
                ->get()
                ->sortBy(fn ($inv) => ($inv->customer?->areaModel?->name ?? '') . '|' . ($inv->customer?->address ?? '') . '|' . ($inv->customer?->name ?? ''))
                ->take(600)
                ->map($mapInvoiceToRow)
                ->values()
                ->all();
        }

        // Data baris untuk Rekap Setoran Saya / Petugas
        $myCollectionRows = [];
        if ($scope === 'my_collections' || $scope === 'all_summary') {
            $colQuery = Payment::with(['invoice', 'customer.areaModel', 'collector'])
                ->whereHas('invoice', fn ($q) => $q->where('is_reseller_balance', false));

            if (!$isAdmin) {
                $colQuery->where('collected_by', $userId);
            } elseif (!empty($userAccessibleAreaIds)) {
                $colQuery->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
            }

            if ($request->filled('area_id')) {
                $colQuery->whereHas('customer', fn ($c) => $c->where('area_id', $request->area_id));
            }
            if ($request->filled('desa')) {
                $desa = trim($request->desa);
                $desaNoSpace = str_replace(' ', '', $desa);
                $colQuery->whereHas('customer', function ($cq) use ($desa, $desaNoSpace) {
                    $cq->where(function ($sub) use ($desa, $desaNoSpace) {
                        $sub->where('address', 'like', "%{$desa}%")
                            ->orWhere('address', 'like', "%{$desaNoSpace}%");
                    });
                });
            }
            if ($request->filled('start_date')) {
                $colQuery->whereDate('payment_date', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $colQuery->whereDate('payment_date', '<=', $request->end_date);
            }
            if (!$request->filled('start_date') && !$request->filled('end_date')) {
                if ($periodInfo['mode'] === 'month' && $periodInfo['year'] && $periodInfo['month']) {
                    $colQuery->whereYear('payment_date', $periodInfo['year'])->whereMonth('payment_date', $periodInfo['month']);
                } elseif ($periodInfo['mode'] === 'default') {
                    // Default tampilkan bulan berjalan agar ringkas dan relevan
                    $colQuery->whereYear('payment_date', $currentYear)->whereMonth('payment_date', $currentMonth);
                }
            }

            $myCollectionRows = $colQuery->latest('payment_date')->latest('id')->limit(500)->get()->map(function ($pay) {
                return [
                    'id' => $pay->id,
                    'payment_date_formatted' => $pay->payment_date ? Carbon::parse($pay->payment_date)->format('d/m/Y') : '-',
                    'invoice_number' => $pay->invoice?->invoice_number ?? '-',
                    'customer_name' => $pay->customer?->name ?? 'Pelanggan',
                    'customer_code' => $pay->customer?->customer_code ?? '-',
                    'customer_phone' => $pay->customer?->phone ?? '-',
                    'customer_area' => $pay->customer?->areaModel?->name ?? $pay->customer?->area ?? '-',
                    'payment_method' => $pay->payment_method ?? 'cash',
                    'collector_name' => $pay->collector?->name ?? 'Kasir / Admin',
                    'status' => $pay->status,
                    'amount' => (float) $pay->amount,
                ];
            })->values()->all();
        }

        $tabLabels = [
            'unpaid' => 'Belum Lunas',
            'partial' => 'Bayar Sebagian (Cicilan)',
            'promise' => 'Janji Bayar',
            'overdue' => 'Lewat Jatuh Tempo',
            'paid' => 'Sudah Lunas',
        ];
        $activeTabLabel = $tabLabels[$activeTab] ?? 'Belum Lunas';

        $scopeTitles = [
            'active' => 'LAPORAN DAFTAR TAGIHAN PELANGGAN (' . strtoupper($activeTabLabel) . ')',
            'collector_sheet' => 'LEMBAR KERJA PENAGIHAN LAPANGAN (FORM TAGIH KOLEKTOR)',
            'my_collections' => 'BERITA ACARA & REKAPITULASI SETORAN PENAGIH',
            'all_summary' => 'LAPORAN LENGKAP PENAGIHAN & SETORAN PELANGGAN',
        ];
        $reportTitle = $scopeTitles[$scope] ?? $scopeTitles['active'];

        $filterAreaName = 'Semua Wilayah / Area';
        if ($request->filled('area_id')) {
            $areaObj = Area::find($request->area_id);
            if ($areaObj) {
                $filterAreaName = $areaObj->name;
            }
        }
        $filterDesaName = $request->filled('desa') ? $request->desa : 'Semua Desa / Kelurahan';
        $filterDateRange = 'Semua Tanggal';
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $filterDateRange = Carbon::parse($request->start_date)->format('d/m/Y') . ' s/d ' . Carbon::parse($request->end_date)->format('d/m/Y');
        } elseif ($request->filled('start_date')) {
            $filterDateRange = 'Mulai ' . Carbon::parse($request->start_date)->format('d/m/Y');
        } elseif ($request->filled('end_date')) {
            $filterDateRange = 'Sampai ' . Carbon::parse($request->end_date)->format('d/m/Y');
        }

        $company = [
            'name' => \App\Models\Setting::get('company_name', config('app.name', 'VIZBILL ISP NETWORK')),
            'address' => \App\Models\Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
            'phone' => \App\Models\Setting::get('company_phone', ''),
            'email' => \App\Models\Setting::get('company_email', ''),
            'logo' => \App\Models\Setting::get('company_logo', null),
        ];
        $logoBase64 = $this->resolveCompanyLogoBase64($company['logo'] ?? null);

        $viewData = [
            'isPdf' => $isPdf,
            'scope' => $scope,
            'activeTab' => $activeTab,
            'activeTabLabel' => $activeTabLabel,
            'reportTitle' => $reportTitle,
            'printDate' => now()->format('d/m/Y H:i'),
            'operatorName' => $user?->name ?? 'Petugas Penagihan',
            'isAdmin' => $isAdmin,
            'company' => $company,
            'logoBase64' => $logoBase64,
            'filters' => $request->all(),
            'filterPeriodLabel' => $periodInfo['label'],
            'paidPeriodBadge' => $periodInfo['paid_badge'],
            'filterAreaName' => $filterAreaName,
            'filterDesaName' => $filterDesaName,
            'filterDateRange' => $filterDateRange,
            'stats' => $stats,
            'collectorStats' => $collectorStats,
            'invoiceRows' => $invoiceRows,
            'collectorSheetInvoices' => $collectorSheetInvoices,
            'myCollectionRows' => $myCollectionRows,
        ];

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.customer-billing-report', $viewData)
                ->setPaper('a4', 'landscape');
            $slug = match ($scope) {
                'collector_sheet' => 'Lembar_Kerja_Kolektor',
                'my_collections' => 'Rekap_Setoran_Penagih',
                'all_summary' => 'Rekap_Lengkap_Penagihan',
                default => 'Daftar_Penagihan_' . ucfirst($activeTab),
            };
            return $pdf->download($slug . '_' . now()->format('Ymd_His') . '.pdf');
        }

        return view('print.customer-billing-report', $viewData);
    }

    /**
     * Cetak (Print) & Download PDF Nota Tagihan / Kwitansi Pembayaran dari Menu Penagihan Pelanggan
     */
    public function printInvoice(Request $request, Invoice $invoice)
    {
        return app(InvoiceController::class)->print($invoice, $request);
    }

    /**
     * Cetak (Print) & Download PDF Laporan Validasi Setoran Pelanggan (/customer-settlements/export)
     */
    public function exportSettlements(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $this->canValidateSettlements($user);
        $hasGlobalSettlementView = $user && (
            $user->isAdmin()
            || $user->isSuperAdmin()
            || (method_exists($user, 'can') && (
                $user->can('invoices_view_all')
                || $user->can('customer_billing_view_all')
                || $user->can('customers_all_view_all')
            ))
            || ($isAdmin && !(method_exists($user, 'can') && ($user->can('customer_billing_view_area') || $user->can('invoices_view_area'))))
        );
        $userAccessibleAreaIds = ($user && !$hasGlobalSettlementView)
            ? $user->getAccessibleAreaIds()
            : [];

        $scope = $request->get('scope', $request->get('tab', 'pending'));
        if (!in_array($scope, ['pending', 'verified', 'all'])) {
            $scope = 'pending';
        }
        $isPdf = ($request->get('mode') === 'pdf');

        $makeBaseQuery = function () use ($isAdmin, $user, $userAccessibleAreaIds) {
            $q = Payment::whereHas('invoice', function ($iq) {
                $iq->where('is_reseller_balance', false);
            });
            if (!$isAdmin && $user) {
                $q->where('collected_by', $user->id);
            } elseif (!empty($userAccessibleAreaIds)) {
                $q->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
            }
            return $q;
        };

        $statsNoDateQuery = $makeBaseQuery();
        $this->applySettlementCommonFilters($statsNoDateQuery, $request, false);

        $statsFilteredQuery = $makeBaseQuery();
        $this->applySettlementCommonFilters($statsFilteredQuery, $request, true);

        $todayStr = now()->toDateString();
        $nowObj = now();
        $stats = [
            'pending_count' => (clone $statsFilteredQuery)->where('status', 'pending')->count(),
            'pending_amount' => (float) (clone $statsFilteredQuery)->where('status', 'pending')->sum('amount'),
            'today_verified_count' => (clone $statsNoDateQuery)->where('status', 'verified')->whereDate('payment_date', $todayStr)->count(),
            'today_verified_amount' => (float) (clone $statsNoDateQuery)->where('status', 'verified')->whereDate('payment_date', $todayStr)->sum('amount'),
            'month_verified_count' => (clone $statsNoDateQuery)->where('status', 'verified')->whereYear('payment_date', $nowObj->year)->whereMonth('payment_date', $nowObj->month)->count(),
            'month_verified_amount' => (float) (clone $statsNoDateQuery)->where('status', 'verified')->whereYear('payment_date', $nowObj->year)->whereMonth('payment_date', $nowObj->month)->sum('amount'),
            'total_verified_count' => (clone $statsFilteredQuery)->where('status', 'verified')->count(),
            'total_verified_amount' => (float) (clone $statsFilteredQuery)->where('status', 'verified')->sum('amount'),
        ];

        $query = $makeBaseQuery()->with(['invoice.payments', 'customer', 'collector:id,name', 'verifier:id,name']);
        $this->applySettlementCommonFilters($query, $request, true);

        if ($scope === 'verified') {
            $query->where('status', 'verified');
        } elseif ($scope === 'pending') {
            $query->where('status', 'pending');
        }

        $collectorFilterName = null;
        if ($request->filled('collector_id')) {
            if ($request->collector_id === 'self_transfer') {
                $collectorFilterName = 'Upload Mandiri Pelanggan (Client Area)';
            } elseif ($request->collector_id === 'payment_gateway') {
                $collectorFilterName = 'Payment Gateway Otomatis';
            } elseif (is_numeric($request->collector_id)) {
                $colUser = \App\Models\User::find((int) $request->collector_id);
                if ($colUser) {
                    $collectorFilterName = $colUser->name;
                }
            }
        }

        $totalMatchingCount = (clone $query)->count();
        $maxExportRows = $isPdf ? 800 : 3000;

        $paymentRows = $query->orderByDesc('payment_date')->orderByDesc('id')->limit($maxExportRows)->get()->map(function ($payment) {
            $inv = $payment->invoice;
            $verifiedPaid = $inv ? (float) $inv->payments->where('status', 'verified')->sum('amount') : 0;
            $invRemaining = $inv ? max(0, (float) $inv->amount - $verifiedPaid) : 0;

            $collectorLabel = $payment->collector?->name;
            if (!$collectorLabel) {
                $collectorLabel = ($payment->payment_method === 'payment_gateway')
                    ? 'Payment Gateway'
                    : 'Upload Mandiri (Client Area)';
            }

            $rawMethod = strtolower((string) ($payment->payment_method ?? 'cash'));
            $methodLabel = match ($rawMethod) {
                'cash', 'tunai' => 'TUNAI',
                'transfer' => 'TRANSFER',
                'payment_gateway' => 'PAYMENT GATEWAY',
                'qris' => 'QRIS',
                'loket', 'reseller_balance' => 'LOKET MITRA',
                default => strtoupper(str_replace('_', ' ', $rawMethod ?: 'TUNAI')),
            };

            return [
                'id' => $payment->id,
                'payment_date_formatted' => $payment->payment_date ? Carbon::parse($payment->payment_date)->format('d/m/Y') : '-',
                'invoice_number' => $inv?->invoice_number ?? '-',
                'customer_name' => $payment->customer?->name ?? 'Pelanggan',
                'customer_code' => $payment->customer?->customer_code ?? '-',
                'customer_phone' => $payment->customer?->phone ?? '-',
                'collector_name' => $collectorLabel,
                'payment_method' => $methodLabel,
                'amount' => (float) $payment->amount,
                'invoice_remaining' => $invRemaining,
                'status' => $payment->status,
            ];
        })->values()->all();

        $company = [
            'name' => \App\Models\Setting::get('company_name', config('app.name', 'VIZBILL ISP NETWORK')),
            'address' => \App\Models\Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
            'phone' => \App\Models\Setting::get('company_phone', ''),
            'email' => \App\Models\Setting::get('company_email', ''),
            'logo' => \App\Models\Setting::get('company_logo', null),
        ];
        $logoBase64 = $this->resolveCompanyLogoBase64($company['logo'] ?? null);

        $reportTitle = match ($scope) {
            'verified' => 'LAPORAN SETORAN PENAGIH TERVALIDASI (MASUK KAS)',
            'all' => 'LAPORAN LENGKAP SETORAN & PELUNASAN PELANGGAN',
            default => 'BERITA ACARA SERAH TERIMA SETORAN PENAGIH (MENUNGGU VALIDASI)',
        };

        $viewData = [
            'isPdf' => $isPdf,
            'scope' => $scope,
            'reportTitle' => $reportTitle,
            'printDate' => now()->format('d/m/Y H:i'),
            'operatorName' => $user?->name ?? 'Admin / Petugas',
            'collectorFilterName' => $collectorFilterName,
            'isAdmin' => $isAdmin,
            'company' => $company,
            'logoBase64' => $logoBase64,
            'stats' => $stats,
            'paymentRows' => $paymentRows,
            'totalMatchingCount' => $totalMatchingCount,
        ];

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.customer-settlements-report', $viewData)
                ->setPaper('a4', 'landscape');
            return $pdf->download('Laporan_Setoran_Pelanggan_' . ucfirst($scope) . '_' . now()->format('Ymd_His') . '.pdf');
        }

        return view('print.customer-settlements-report', $viewData);
    }

    private function resolveCompanyLogoBase64(?string $logoPath): ?string
    {
        if (empty($logoPath)) {
            return null;
        }
        $clean = ltrim(preg_replace('#^/?storage/#', '', $logoPath), '/');
        $candidates = [
            storage_path('app/public/' . $clean),
            public_path('storage/' . $clean),
            public_path($logoPath),
        ];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                $mime = @mime_content_type($file) ?: 'image/png';
                return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file));
            }
        }
        return null;
    }
}
