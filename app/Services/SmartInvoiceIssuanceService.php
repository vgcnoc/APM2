<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SmartInvoiceIssuanceService
{
    public function __construct(
        private BillingIsolationSchedule $isolationSchedule,
        private CutiBillingService $cutiBilling,
    ) {}

    /**
     * Audit seluruh pelanggan aktif/isolir pada perusahaan & wilayah akses user,
     * lalu klasifikasikan siapa saja yang BELUM memiliki invoice di periode (month, year) beserta alasannya.
     */
    public function diagnose(
        int $month,
        int $year,
        ?User $actor = null,
        string $search = '',
        ?int $areaId = null,
        string $reasonFilter = ''
    ): array {
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $today = now($tz)->startOfDay();
        $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, $tz);
        $daysInMonth = $periodStart->daysInMonth;

        $customersQuery = Customer::excludeTerminatedAndPencabutan()
            ->whereIn('status', ['active', 'aktif', 'suspended'])
            ->notPureReseller()
            ->with(['package', 'areaModel:id,name']);

        if ($actor && !$this->isUnrestrictedInvoiceUser($actor)) {
            DataScopeService::applyCustomerScope($customersQuery, $actor, 'invoices');
        }

        if ($areaId) {
            $customersQuery->where('area_id', $areaId);
        }

        $customers = $customersQuery->orderBy('name')->get();
        $customerIds = $customers->pluck('id')->all();

        // Preload invoice periode (month, year) secara bulk (0 N+1)
        $existingPeriodInvoices = empty($customerIds)
            ? collect()
            : Invoice::withoutGlobalScopes()
                ->whereIn('customer_id', $customerIds)
                ->where('is_reseller_balance', false)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) {
                    $q->whereNull('invoice_number')
                        ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                })
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->get(['id', 'customer_id', 'invoice_number', 'amount', 'status'])
                ->keyBy('customer_id');

        // Preload invoice yang sudah terbit di bulan/tahun tersebut (mis. tagihan pertama pascabayar/prorata bulan lalu yg terbit tgl 1)
        $periodEndStr = $periodStart->copy()->endOfMonth()->toDateString();
        $periodStartStr = $periodStart->toDateString();
        $firstCycleIssuedInvoices = empty($customerIds)
            ? collect()
            : Invoice::withoutGlobalScopes()
                ->whereIn('customer_id', $customerIds)
                ->where('is_reseller_balance', false)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) {
                    $q->whereNull('invoice_number')
                        ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                })
                ->where(function ($bt) {
                    $bt->whereNull('billing_type')
                        ->orWhereNotIn('billing_type', ['upgrade', 'downgrade']);
                })
                ->whereBetween('issued_date', [$periodStartStr, $periodEndStr])
                ->orderByDesc('id')
                ->get(['id', 'customer_id', 'invoice_number', 'period_month', 'period_year', 'issued_date', 'amount', 'status'])
                ->unique('customer_id')
                ->keyBy('customer_id');

        // Preload jumlah & total tunggakan aktif riil per customer secara bulk (0 N+1)
        $unpaidStats = empty($customerIds)
            ? collect()
            : Invoice::withoutGlobalScopes()
                ->whereIn('customer_id', $customerIds)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->where('is_reseller_balance', false)
                ->where(function ($q) {
                    $q->whereNull('invoice_number')
                        ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                })
                ->selectRaw('customer_id, COUNT(*) as unpaid_count, SUM(amount) as unpaid_amount')
                ->groupBy('customer_id')
                ->get()
                ->keyBy('customer_id');

        $companyCfgCache = [];
        $getCompanyCfg = function (?int $companyId) use (&$companyCfgCache, $periodStart, $daysInMonth, $tz): array {
            $cid = ($companyId && $companyId > 0) ? $companyId : 1;
            if (!isset($companyCfgCache[$cid])) {
                $issueDay = min($daysInMonth, max(1, (int) Setting::forCompany($cid, 'invoice_issue_date', '1')));
                $issueDate = $periodStart->copy()->day($issueDay);
                $isoSettings = $this->isolationSchedule->settings($cid);
                $dueDate = $this->isolationSchedule->forIssueDate($issueDate, $isoSettings)->setTimezone($tz);
                $isoMode = $isoSettings['isolate_mode'] ?? 'due_days';
                $dueSummary = $isoMode === 'fixed_date'
                    ? ('Tgl ' . ($isoSettings['isolate_day'] ?: $this->isolationSchedule->displayDay($isoSettings)) . ' tiap bulan')
                    : ('H+' . (int) ($isoSettings['isolate_days'] ?? 3) . ' hari dari terbit');
                $companyCfgCache[$cid] = [
                    'cycle' => Setting::forCompany($cid, 'billing_cycle', 'calendar'),
                    'billing_type' => Setting::forCompany($cid, 'billing_type', 'pascabayar'),
                    'tax_ppn' => (float) Setting::forCompany($cid, 'tax_ppn', '0'),
                    'issue_day' => $issueDay,
                    'issue_date' => $issueDate,
                    'due_date' => $dueDate,
                    'due_summary' => $dueSummary,
                ];
            }
            return $companyCfgCache[$cid];
        };

        $summary = [
            'total_customers' => $customers->count(),
            'already_issued' => 0,
            'unissued_total' => 0,
            'ready' => 0,
            'scheduled_later' => 0,
            'already_billed_first_cycle' => 0,
            'arrears_2plus' => 0,
            'suspended_no_arrears' => 0,
            'on_cuti' => 0,
            'gratis_or_free' => 0,
        ];

        $searchLower = mb_strtolower(trim($search));
        $candidates = [];

        foreach ($customers as $customer) {
            if ($existingPeriodInvoices->has($customer->id)) {
                $summary['already_issued']++;
                continue;
            }

            $summary['unissued_total']++;
            $cfg = $getCompanyCfg($customer->company_id ?: null);
            $effectiveCycle = ($customer->billing_cycle && $customer->billing_cycle !== 'default')
                ? $customer->billing_cycle
                : $cfg['cycle'];
            $effectiveBillingType = $customer->billing_type ?: $cfg['billing_type'];

            $issueDate = $this->resolveCustomerIssueDate($customer, $periodStart, $cfg, $effectiveCycle);
            $dueDate = in_array($customer->isolate_mode, ['due_days', 'fixed_date'], true)
                ? $this->isolationSchedule->forIssueDate(
                    $issueDate,
                    $this->isolationSchedule->settingsForCustomer($customer, $customer->company_id ?: null)
                )->setTimezone($tz)
                : $this->isolationSchedule->forIssueDate(
                    $issueDate,
                    $this->isolationSchedule->settings($customer->company_id ?: 1)
                )->setTimezone($tz);

            $basePrice = CustomerBillingPrice::monthly($customer);
            $taxPpn = (float) ($customer->tax_ppn ?? $cfg['tax_ppn']);
            $fullAmountWithTax = $basePrice > 0
                ? (int) round($taxPpn > 0 ? ($basePrice + ($basePrice * ($taxPpn / 100))) : $basePrice)
                : 0;

            $cutiSummary = $this->cutiBilling->activeDaysSummaryForMonth($customer, $year, $month);
            $isProrataCuti = $cutiSummary['has_cuti'] && $cutiSummary['days_used'] > 0 && $cutiSummary['days_used'] < $cutiSummary['days_in_month'];
            $suggestedAmount = $isProrataCuti
                ? $this->cutiBilling->calculateProrataAmountWithTax($customer, $cutiSummary['days_used'], $cutiSummary['days_in_month'])
                : $fullAmountWithTax;

            $unpaidStat = $unpaidStats->get($customer->id);
            $unpaidCount = (int) ($unpaidStat->unpaid_count ?? 0);
            $unpaidAmount = (int) ($unpaidStat->unpaid_amount ?? 0);
            $firstCycleInv = $firstCycleIssuedInvoices->get($customer->id);
            $serviceStatus = strtolower(trim((string) ($customer->service_status ?? 'berbayar')));

            // Klasifikasi alasan mengapa belum terbit
            $reasonCode = 'ready';
            $reasonLabel = 'Siap Terbit (Belum Ada Invoice)';
            $canAutoIssue = true;
            $canOverrideIssue = true;

            if ($firstCycleInv) {
                $reasonCode = 'already_billed_first_cycle';
                $reasonLabel = "Sudah Terbit Tagihan Pertama ({$firstCycleInv->invoice_number})";
                $canAutoIssue = false;
                $canOverrideIssue = false;
            } elseif (in_array($serviceStatus, ['gratis', 'free_home'], true) || $basePrice <= 0) {
                $reasonCode = 'gratis_or_free';
                $reasonLabel = $serviceStatus === 'free_home'
                    ? 'Layanan Free Home (Non-Tagihan)'
                    : ($serviceStatus === 'gratis' ? 'Layanan Gratis (Rp 0)' : 'Paket Rp 0 / Belum Ada Paket');
                $canAutoIssue = false;
                $canOverrideIssue = false;
            } elseif ($customer->isOnActiveCuti($issueDate) || ($cutiSummary['has_cuti'] && $cutiSummary['days_used'] <= 0)) {
                $reasonCode = 'on_cuti';
                $cutiRange = ($customer->suspend_start ? $customer->suspend_start->format('d/m') : '?')
                    . ' - '
                    . ($customer->suspend_end ? $customer->suspend_end->format('d/m/Y') : '?');
                $reasonLabel = "Sedang Cuti / Stop Sementara ({$cutiRange})";
                $canAutoIssue = false;
                $canOverrideIssue = true;
            } elseif ($unpaidCount >= 2) {
                $reasonCode = 'arrears_2plus';
                $reasonLabel = "Tertahan: Menunggak {$unpaidCount} Bulan";
                $canAutoIssue = false;
                $canOverrideIssue = true;
            } elseif (strtolower((string) $customer->status) === 'suspended' && $unpaidCount === 0) {
                $reasonCode = 'suspended_no_arrears';
                $reasonLabel = 'Status Terisolir Manual (Tanpa Tunggakan)';
                $canAutoIssue = false;
                $canOverrideIssue = true;
            } elseif ($issueDate->gt($today)) {
                $reasonCode = 'scheduled_later';
                $cycleText = $effectiveCycle === 'anniversary' ? 'Anniversary' : ($effectiveCycle === 'custom_date' ? 'Tanggal Kustom' : 'Kalender');
                $reasonLabel = 'Jadwal Terbit ' . $issueDate->translatedFormat('d M Y') . " ({$cycleText})";
                $canAutoIssue = false;
                $canOverrideIssue = true;
            }

            $summary[$reasonCode]++;

            if ($reasonFilter !== '' && $reasonFilter !== 'all' && $reasonCode !== $reasonFilter) {
                continue;
            }

            if ($searchLower !== '') {
                $haystack = mb_strtolower(
                    ($customer->name ?? '') . ' ' .
                    ($customer->customer_code ?? '') . ' ' .
                    ($customer->phone ?? '') . ' ' .
                    ($customer->areaModel?->name ?? $customer->area ?? '') . ' ' .
                    ($customer->package?->name ?? '')
                );
                if (!str_contains($haystack, $searchLower)) {
                    continue;
                }
            }

            $candidates[] = [
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'area_id' => $customer->area_id,
                'area_name' => $customer->areaModel?->name ?? ($customer->area ?: '-'),
                'package_name' => $customer->package?->name ?? '-',
                'status' => $customer->status,
                'service_status' => $customer->service_status ?: 'berbayar',
                'billing_type' => $effectiveBillingType,
                'billing_cycle' => $effectiveCycle,
                'activation_date' => $customer->activation_date ? $customer->activation_date->format('d M Y') : null,
                'reason_code' => $reasonCode,
                'reason_label' => $reasonLabel,
                'can_auto_issue' => $canAutoIssue,
                'can_override_issue' => $canOverrideIssue,
                'unpaid_count' => $unpaidCount,
                'unpaid_amount' => $unpaidAmount,
                'base_price' => (int) round($basePrice),
                'tax_ppn' => $taxPpn,
                'full_amount_with_tax' => $fullAmountWithTax,
                'suggested_amount' => $suggestedAmount,
                'is_prorata_cuti' => $isProrataCuti,
                'cuti_days_used' => $cutiSummary['days_used'],
                'days_in_month' => $daysInMonth,
                'suggested_issued_date' => $issueDate->toDateString(),
                'suggested_due_date' => $dueDate->toDateString(),
                'existing_first_invoice_number' => $firstCycleInv?->invoice_number,
                'existing_first_invoice_amount' => $firstCycleInv ? (int) $firstCycleInv->amount : null,
            ];
        }

        // Urutkan: Siap Terbit paling atas, lalu Tunggakan >=2, Terisolir Manual, Cuti, Tagihan Pertama, Gratis
        $priorityOrder = [
            'ready' => 1,
            'arrears_2plus' => 2,
            'suspended_no_arrears' => 3,
            'on_cuti' => 4,
            'scheduled_later' => 5,
            'already_billed_first_cycle' => 6,
            'gratis_or_free' => 7,
        ];
        usort($candidates, function ($a, $b) use ($priorityOrder) {
            $pa = $priorityOrder[$a['reason_code']] ?? 9;
            $pb = $priorityOrder[$b['reason_code']] ?? 9;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $activeCfg = $getCompanyCfg($activeCompanyId);

        return [
            'period_month' => $month,
            'period_year' => $year,
            'days_in_month' => $daysInMonth,
            'summary' => $summary,
            'billing_config' => [
                'cycle' => $activeCfg['cycle'],
                'billing_type' => $activeCfg['billing_type'],
                'issue_day' => $activeCfg['issue_day'],
                'due_summary' => $activeCfg['due_summary'],
                'tax_ppn' => $activeCfg['tax_ppn'],
            ],
            'candidates' => array_values($candidates),
        ];
    }

    /**
     * Terbitkan invoice secara atomik & anti-dobel untuk 1 atau banyak pelanggan terpilih.
     */
    public function issueForCustomers(
        array $customerIds,
        int $month,
        int $year,
        array $options = [],
        ?User $actor = null
    ): array {
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $today = now($tz)->startOfDay();
        $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, $tz);
        $daysInMonth = $periodStart->daysInMonth;

        $allowOverride = !empty($options['allow_override']);
        $isSingleCustom = count($customerIds) === 1 && !empty($options['custom_mode']);
        $customAmount = isset($options['custom_amount']) && $options['custom_amount'] !== null && $options['custom_amount'] !== ''
            ? (int) round((float) $options['custom_amount'])
            : null;
        $prorataDays = isset($options['prorata_days']) && $options['prorata_days'] !== null && $options['prorata_days'] !== ''
            ? (int) $options['prorata_days']
            : null;
        $customIssuedDate = !empty($options['issued_date'])
            ? Carbon::parse($options['issued_date'], $tz)->startOfDay()
            : null;
        $customDueDate = !empty($options['due_date'])
            ? Carbon::parse($options['due_date'], $tz)->startOfDay()
            : null;
        $customNotes = trim((string) ($options['notes'] ?? ''));

        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $customerIds))));
        if (empty($uniqueIds)) {
            return [
                'issued_count' => 0,
                'skipped_count' => 0,
                'total_amount' => 0,
                'issued_items' => [],
                'skipped_items' => [],
            ];
        }

        // Validasi scope akses pelanggan sekali di awal (multi-company & multi-area isolation)
        $allowedCustomerIdsQuery = Customer::whereIn('id', $uniqueIds);
        if ($actor && !$this->isUnrestrictedInvoiceUser($actor)) {
            DataScopeService::applyCustomerScope($allowedCustomerIdsQuery, $actor, 'invoices');
        }
        $allowedIdsSet = $allowedCustomerIdsQuery->pluck('id')->flip();

        $issuedItems = [];
        $skippedItems = [];
        $totalAmount = 0;

        foreach ($uniqueIds as $custId) {
            if (!isset($allowedIdsSet[$custId])) {
                $skippedItems[] = [
                    'customer_id' => $custId,
                    'customer_name' => 'Pelanggan #' . $custId,
                    'reason' => 'Tidak termasuk wilayah atau perusahaan aktif Anda.',
                ];
                continue;
            }

            $txResult = DB::transaction(function () use (
                $custId,
                $month,
                $year,
                $periodStart,
                $daysInMonth,
                $tz,
                $today,
                $allowOverride,
                $isSingleCustom,
                $customAmount,
                $prorataDays,
                $customIssuedDate,
                $customDueDate,
                $customNotes,
                $actor
            ) {
                $customer = Customer::with('package')
                    ->whereKey($custId)
                    ->lockForUpdate()
                    ->first();

                if (!$customer) {
                    return ['status' => 'skipped', 'name' => 'Pelanggan #' . $custId, 'reason' => 'Data pelanggan tidak ditemukan.'];
                }

                if (in_array(strtolower((string) $customer->status), Customer::TERMINATED_STATUSES, true)
                    || strtolower((string) ($customer->service_status ?? '')) === 'berhenti') {
                    return ['status' => 'skipped', 'name' => $customer->name, 'reason' => 'Pelanggan sudah berhenti / stop permanen.'];
                }

                // 1. Cek mutlak anti-dobel periode (month, year) di dalam lock
                $existsSamePeriod = Invoice::withoutGlobalScopes()
                    ->where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->where('status', '!=', 'cancelled')
                    ->where(function ($q) {
                        $q->whereNull('invoice_number')
                            ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                    })
                    ->where('period_month', $month)
                    ->where('period_year', $year)
                    ->exists();

                if ($existsSamePeriod) {
                    return ['status' => 'skipped', 'name' => $customer->name, 'reason' => "Invoice periode {$periodStart->translatedFormat('M Y')} sudah ada (anti-dobel)."];
                }

                // 2. Cek tagihan pertama pascabayar/prorata yang sudah terbit di bulan ini (anti dobel bulan pertama)
                $firstCycleExists = Invoice::withoutGlobalScopes()
                    ->where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->where('status', '!=', 'cancelled')
                    ->where(function ($q) {
                        $q->whereNull('invoice_number')
                            ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                    })
                    ->where(function ($bt) {
                        $bt->whereNull('billing_type')
                            ->orWhereNotIn('billing_type', ['upgrade', 'downgrade']);
                    })
                    ->whereBetween('issued_date', [$periodStart->toDateString(), $periodStart->copy()->endOfMonth()->toDateString()])
                    ->value('invoice_number');

                if ($firstCycleExists) {
                    return ['status' => 'skipped', 'name' => $customer->name, 'reason' => "Sudah memiliki tagihan pertama terbit bulan ini ({$firstCycleExists})."];
                }

                $cid = (int) ($customer->company_id ?: 1);
                $globalCycle = Setting::forCompany($cid, 'billing_cycle', 'calendar');
                $globalBillingType = Setting::forCompany($cid, 'billing_type', 'pascabayar');
                $globalTaxPpn = (float) Setting::forCompany($cid, 'tax_ppn', '0');
                $issueDay = min($daysInMonth, max(1, (int) Setting::forCompany($cid, 'invoice_issue_date', '1')));
                $effectiveCycle = ($customer->billing_cycle && $customer->billing_cycle !== 'default')
                    ? $customer->billing_cycle
                    : $globalCycle;

                $issueDate = $customIssuedDate
                    ?: $this->resolveCustomerIssueDate($customer, $periodStart, ['issue_day' => $issueDay], $effectiveCycle);
                $dueDate = $customDueDate
                    ?: $this->isolationSchedule->forIssueDate(
                        $issueDate,
                        $this->isolationSchedule->settingsForCustomer($customer, $cid)
                    )->setTimezone($tz);

                // 3. Evaluasi aturan proteksi jika bukan override eksplisit
                $serviceStatus = strtolower(trim((string) ($customer->service_status ?? 'berbayar')));
                if (!$isSingleCustom && in_array($serviceStatus, ['gratis', 'free_home'], true)) {
                    return ['status' => 'skipped', 'name' => $customer->name, 'reason' => "Pelanggan berstatus {$serviceStatus} (non-tagihan)."];
                }

                $unpaidCount = Invoice::withoutGlobalScopes()
                    ->where('customer_id', $customer->id)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->where('is_reseller_balance', false)
                    ->where(function ($q) {
                        $q->whereNull('invoice_number')
                            ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                    })
                    ->count();

                if (!$allowOverride) {
                    if ($customer->isOnActiveCuti($issueDate)) {
                        return ['status' => 'skipped', 'name' => $customer->name, 'reason' => 'Pelanggan sedang dalam masa Cuti / Stop Sementara.'];
                    }
                    if ($unpaidCount >= 2) {
                        return ['status' => 'skipped', 'name' => $customer->name, 'reason' => "Pelanggan memiliki {$unpaidCount} tunggakan (aktifkan Override jika ingin tetap menerbitkan)."];
                    }
                    if (strtolower((string) $customer->status) === 'suspended' && $unpaidCount === 0) {
                        return ['status' => 'skipped', 'name' => $customer->name, 'reason' => 'Pelanggan terisolir manual tanpa tunggakan (aktifkan Override jika ingin tetap menerbitkan).'];
                    }
                    if (!$isSingleCustom && $issueDate->gt($today)) {
                        return ['status' => 'skipped', 'name' => $customer->name, 'reason' => "Jadwal terbit pelanggan ini baru tanggal {$issueDate->translatedFormat('d M Y')} (aktifkan Override jika ingin menerbitkan lebih awal)."];
                    }
                }

                // 4. Hitung nominal tagihan (Otomatis paket+PPN / Cuti prorata / Prorata kustom / Nominal kustom)
                $basePrice = CustomerBillingPrice::monthly($customer);
                $taxPpn = (float) ($customer->tax_ppn ?? $globalTaxPpn);
                $isProrata = false;
                $autoNotes = null;

                if ($isSingleCustom && $customAmount !== null && $customAmount > 0) {
                    $amount = $customAmount;
                } elseif ($isSingleCustom && $prorataDays !== null && $prorataDays > 0 && $prorataDays < $daysInMonth) {
                    $amount = $this->cutiBilling->calculateProrataAmountWithTax($customer, $prorataDays, $daysInMonth);
                    $isProrata = true;
                    $autoNotes = "Tagihan Prorata Manual ({$prorataDays}/{$daysInMonth} hari - {$periodStart->translatedFormat('M Y')})";
                } else {
                    $currSummary = $this->cutiBilling->activeDaysSummaryForMonth($customer, $year, $month);
                    $isCutiProrata = $currSummary['has_cuti'] && $currSummary['days_used'] > 0 && $currSummary['days_used'] < $currSummary['days_in_month'];
                    if ($isCutiProrata) {
                        $amount = $this->cutiBilling->calculateProrataAmountWithTax($customer, $currSummary['days_used'], $currSummary['days_in_month']);
                        $isProrata = true;
                        $autoNotes = "Tagihan Pemakaian Aktif (Prorata {$currSummary['days_used']}/{$currSummary['days_in_month']} hr: bulan Stop Sementara {$periodStart->format('m/Y')})";
                    } else {
                        $amount = $basePrice;
                        if ($amount > 0 && $taxPpn > 0) {
                            $amount = $amount + ($amount * ($taxPpn / 100));
                        }
                        $amount = (int) round($amount);
                    }
                }

                if ($amount <= 0) {
                    return ['status' => 'skipped', 'name' => $customer->name, 'reason' => 'Nominal tagihan Rp 0 (paket belum diatur / harga Rp 0).'];
                }

                $finalNotes = $customNotes !== ''
                    ? ($autoNotes ? "{$autoNotes} | {$customNotes}" : $customNotes)
                    : $autoNotes;

                $invoicePayload = [
                    'company_id' => $cid,
                    'customer_id' => $customer->id,
                    'billing_type' => $isProrata ? 'prorata' : ($customer->billing_type ?: $globalBillingType),
                    'billing_cycle' => $effectiveCycle,
                    'period_month' => $month,
                    'period_year' => $year,
                    'amount' => $amount,
                    'issued_date' => $issueDate->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'is_prorata' => $isProrata,
                    'status' => 'unpaid',
                    'notes' => $finalNotes,
                ];

                $invoice = Invoice::create($invoicePayload);

                AuditLog::createLog(
                    'Terbit Invoice Cerdas',
                    $invoice,
                    null,
                    'unpaid',
                    "Menerbitkan invoice #{$invoice->invoice_number} untuk {$customer->name} periode {$periodStart->translatedFormat('M Y')} sebesar Rp "
                        . number_format($amount, 0, ',', '.')
                        . ($allowOverride ? ' [Override]' : '')
                        . ($finalNotes ? " ({$finalNotes})" : '')
                        . ' oleh ' . ($actor?->name ?? 'Admin')
                );

                return [
                    'status' => 'issued',
                    'item' => [
                        'invoice_id' => $invoice->id,
                        'invoice_number' => $invoice->invoice_number,
                        'customer_id' => $customer->id,
                        'customer_name' => $customer->name,
                        'amount' => $amount,
                        'due_date' => $dueDate->toDateString(),
                    ],
                ];
            });

            if ($txResult['status'] === 'issued') {
                $issuedItems[] = $txResult['item'];
                $totalAmount += (int) $txResult['item']['amount'];
            } else {
                $skippedItems[] = [
                    'customer_id' => $custId,
                    'customer_name' => $txResult['name'] ?? ('Pelanggan #' . $custId),
                    'reason' => $txResult['reason'] ?? 'Dilewati.',
                ];
            }
        }

        return [
            'issued_count' => count($issuedItems),
            'skipped_count' => count($skippedItems),
            'total_amount' => $totalAmount,
            'issued_items' => $issuedItems,
            'skipped_items' => $skippedItems,
        ];
    }

    private function resolveCustomerIssueDate(Customer $customer, Carbon $periodStart, array $cfg, string $effectiveCycle): Carbon
    {
        $daysInMonth = $periodStart->daysInMonth;
        if ($effectiveCycle === 'anniversary') {
            $actDate = $customer->activation_date
                ? Carbon::parse($customer->activation_date)
                : ($customer->registration_date ? Carbon::parse($customer->registration_date) : null);
            $day = $actDate ? $actDate->day : (int) ($cfg['issue_day'] ?? 1);
            return $periodStart->copy()->day(min($day, $daysInMonth));
        }
        if ($effectiveCycle === 'custom_date') {
            $day = max(1, (int) ($customer->billing_day ?: 1));
            return $periodStart->copy()->day(min($day, $daysInMonth));
        }
        $day = max(1, (int) ($cfg['issue_day'] ?? 1));
        return $periodStart->copy()->day(min($day, $daysInMonth));
    }

    private function isUnrestrictedInvoiceUser(User $user): bool
    {
        $roleStr = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($roleStr, ['admin', 'super admin', 'superadmin', 'super-admin', 'finance', 'keuangan', 'hrd & finance', 'hrd & keuangan'], true)) {
            return true;
        }
        return $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin', 'finance', 'keuangan', 'hrd & finance', 'hrd & keuangan'])
            || $user->canAny(['invoices_view_all', 'customers_all_view_all']);
    }
}
