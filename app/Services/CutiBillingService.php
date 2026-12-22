<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCutiPeriod;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CutiBillingService
{
    public function __construct(
        private BillingIsolationSchedule $schedule,
        private RadiusService $radius,
    ) {}

    public function timezone(): string
    {
        return $this->schedule->timezone();
    }

    public static function hasCutiPeriodsTable(?string $connectionName = null): bool
    {
        $conn = DB::connection($connectionName);
        $pdo = $conn->getPdo();
        $key = $conn->getName() . ':' . ($pdo ? spl_object_id($pdo) : '0');
        static $cache = [];
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = Schema::connection($connectionName)->hasTable('customer_cuti_periods');
        }
        return $cache[$key];
    }

    public function paymentBlockMessage(?Customer $customer): ?string
    {
        if (!$customer || !$customer->isOnActiveCuti()) {
            return null;
        }

        $endDisplay = $customer->suspend_end
            ? CarbonImmutable::parse($customer->suspend_end->format('Y-m-d'), $this->timezone())->format('d/m/Y')
            : '-';

        return "Pelanggan {$customer->name} sedang dalam masa Stop Sementara (Cuti s/d {$endDisplay}). Pembayaran dibekukan selama cuti — klik 'Lanjut Langganan' setelah selesai cuti agar hanya sisa waktu pemakaian yang dibayarkan.";
    }

    /**
     * Mulai atau ubah/perpanjang jadwal Stop Sementara (Cuti).
     * Jika start_date <= hari ini: langsung nonaktifkan layanan, bersihkan billing_isolated_at,
     * dan sesuaikan tagihan bulan berjalan agar hanya menagih hari pemakaian aktif sebelum cuti.
     * Jika start_date > hari ini: jadwalkan sebagai cuti mendatang tanpa memutus internet sebelum waktunya.
     */
    public function startOrUpdateCuti(
        Customer $customer,
        string $startDate,
        string $endDate,
        ?string $reason = null,
        ?User $actor = null,
        bool $syncRadiusNow = true,
    ): array {
        $tz = $this->timezone();
        $start = CarbonImmutable::parse(substr($startDate, 0, 10), $tz)->startOfDay();
        $end = CarbonImmutable::parse(substr($endDate, 0, 10), $tz)->startOfDay();
        if ($end->lt($start)) {
            $end = $start;
        }
        $today = CarbonImmutable::now($tz)->startOfDay();
        $startsImmediately = $start->lte($today) && $end->gte($today);

        $outcome = DB::transaction(function () use ($customer, $start, $end, $startsImmediately, $reason, $actor) {
            $locked = Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($locked->isInPencabutanOrTerminated()) {
                return ['skipped' => true, 'scheduled' => false, 'adjusted_invoice' => null];
            }

            $oldStatus = $locked->status;
            $cleanReason = trim((string) ($reason ?? ''));
            $notes = $locked->notes;
            if ($cleanReason !== '') {
                $cutiTag = "[Cuti {$start->toDateString()} s/d {$end->toDateString()}: {$cleanReason}]";
                if (!$notes || !str_contains($notes, $cutiTag)) {
                    $notes = $notes ? ($notes . ' | ' . $cutiTag) : $cutiTag;
                }
            }

            $locked->forceFill([
                'status' => $startsImmediately ? 'suspended' : 'active',
                'suspend_start' => $start->toDateString(),
                'suspend_end' => $end->toDateString(),
                'billing_isolated_at' => null,
                'billing_isolation_pending' => false,
                'billing_manual_active_at' => null,
                'notes' => $notes,
            ])->saveQuietly();

            if (self::hasCutiPeriodsTable($locked->getConnectionName())) {
                $period = CustomerCutiPeriod::withoutGlobalScopes()
                    ->where('customer_id', $locked->id)
                    ->whereIn('status', ['active', 'scheduled'])
                    ->latest('id')
                    ->first();

                $payload = [
                    'company_id' => $locked->company_id ?: 1,
                    'customer_id' => $locked->id,
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'actual_end_date' => null,
                    'status' => $startsImmediately ? 'active' : 'scheduled',
                    'reason' => $cleanReason !== '' ? $cleanReason : ($period?->reason ?: 'Cuti berlangganan sementara'),
                    'created_by' => $actor?->id ?? $period?->created_by ?? auth()->id(),
                ];

                if ($period) {
                    $period->update($payload);
                } else {
                    CustomerCutiPeriod::create($payload);
                }
            }

            $adjustedInvoice = null;
            if ($startsImmediately) {
                $adjustedInvoice = $this->adjustMonthInvoiceForCuti($locked, $start, $end);
            }

            return [
                'skipped' => false,
                'old_status' => $oldStatus,
                'scheduled' => !$startsImmediately,
                'adjusted_invoice' => $adjustedInvoice,
            ];
        });

        $customer->refresh();

        if (empty($outcome['skipped']) && !$outcome['scheduled'] && $syncRadiusNow) {
            $this->radius->guard(function ($r) use ($customer) {
                $r->syncCustomer($customer);
                foreach (array_keys($r->customerAccounts($customer)) as $username) {
                    $r->disconnect($username);
                }
            });
        }

        return $outcome;
    }

    /**
     * Aktifkan jadwal Stop Sementara yang tanggal mulainya sudah tiba (untuk scheduler / reconcile).
     */
    public function activateScheduledCutiIfDue(Customer $customer): bool
    {
        if ($customer->status !== 'active' || empty($customer->suspend_start) || empty($customer->suspend_end)) {
            return false;
        }

        $tz = $this->timezone();
        $today = CarbonImmutable::now($tz)->startOfDay();
        $start = CarbonImmutable::parse($customer->suspend_start->format('Y-m-d'), $tz)->startOfDay();
        $end = CarbonImmutable::parse($customer->suspend_end->format('Y-m-d'), $tz)->startOfDay();

        if ($today->lt($start) || $today->gt($end)) {
            return false;
        }

        $customer->forceFill([
            'status' => 'suspended',
            'billing_isolated_at' => null,
            'billing_isolation_pending' => true,
            'billing_manual_active_at' => null,
        ])->saveQuietly();

        if (self::hasCutiPeriodsTable($customer->getConnectionName())) {
            CustomerCutiPeriod::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->where('status', 'scheduled')
                ->update(['status' => 'active']);
        }

        $this->adjustMonthInvoiceForCuti($customer, $start, $end);

        return true;
    }

    /**
     * Selesaikan Stop Sementara (otomatis ketika suspend_end lewat atau manual lewat Lanjut Langganan):
     * - Tutup periode cuti & catat actual_end_date (sampai H-1 aktif kembali)
     * - Bersihkan flag cuti & isolir
     * - Geser isolation_at tunggakan/prorata yang terlewat saat cuti ke tenggang baru (+3 hari, selaras isolate_day)
     */
    public function resumeFromCuti(
        Customer $customer,
        ?CarbonInterface $resumeDate = null,
        ?User $actor = null,
        bool $syncRadiusNow = true,
        bool $deferConnectionSync = false,
    ): array {
        $tz = $this->timezone();
        $localToday = ($resumeDate ? CarbonImmutable::instance($resumeDate) : CarbonImmutable::now($tz))
            ->setTimezone($tz)
            ->startOfDay();

        $oldSuspendEnd = $customer->suspend_end?->format('Y-m-d');
        $hadScheduledOnly = $customer->hasScheduledCuti($localToday);

        if (self::hasCutiPeriodsTable($customer->getConnectionName())) {
            $openPeriods = CustomerCutiPeriod::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->whereIn('status', ['active', 'scheduled'])
                ->get();

            foreach ($openPeriods as $period) {
                $pStart = CarbonImmutable::parse($period->start_date->format('Y-m-d'), $tz)->startOfDay();
                $pEnd = CarbonImmutable::parse($period->end_date->format('Y-m-d'), $tz)->startOfDay();

                if ($localToday->lte($pStart)) {
                    $period->update([
                        'status' => 'cancelled',
                        'actual_end_date' => null,
                        'resumed_by' => $actor?->id ?? auth()->id(),
                        'resumed_at' => now(),
                    ]);
                } else {
                    $yesterday = $localToday->subDay();
                    $actualEnd = $yesterday->lt($pEnd) ? $yesterday->toDateString() : $pEnd->toDateString();
                    $period->update([
                        'status' => 'completed',
                        'actual_end_date' => $actualEnd,
                        'resumed_by' => $actor?->id ?? auth()->id(),
                        'resumed_at' => now(),
                    ]);
                }
            }
        }

        $customer->forceFill([
            'status' => 'active',
            'suspend_start' => null,
            'suspend_end' => null,
            'billing_isolated_at' => null,
            'billing_manual_active_at' => null,
            'billing_isolation_pending' => !$syncRadiusNow && $deferConnectionSync,
        ])->saveQuietly();

        // Beri jadwal isolir baru untuk tagihan belum lunas yang tanggal isolirnya lewat saat cuti
        $companyIsolationSettings = $this->schedule->settings($customer->company_id ?: null);
        $graceIsolationAt = $this->schedule->forIssueDate($localToday->addDays(3), $companyIsolationSettings);
        $graceDueDate = $graceIsolationAt->setTimezone($tz)->toDateString();
        $nowUtc = now();
        $deferredCount = 0;

        $overdueInvoices = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->get();

        foreach ($overdueInvoices as $inv) {
            $deadline = $this->schedule->deadline($inv);
            $isPastDue = $deadline->lte($nowUtc)
                || ($inv->due_date && $inv->due_date->format('Y-m-d') < $localToday->toDateString());

            if ($isPastDue) {
                $inv->forceFill([
                    'due_date' => $graceDueDate,
                    'isolation_at' => $graceIsolationAt,
                    'status' => $inv->status === 'overdue' ? 'unpaid' : $inv->status,
                ])->saveQuietly();
                $deferredCount++;
            }
        }

        if ($syncRadiusNow && !$hadScheduledOnly) {
            try {
                $this->radius->syncCustomer($customer);
                foreach (array_keys($this->radius->customerAccounts($customer)) as $username) {
                    $this->radius->disconnect($username);
                }
            } catch (\Throwable $e) {
                Log::warning('[RADIUS] Resume from cuti sync error: ' . $e->getMessage(), ['customer_id' => $customer->id]);
            }
        }

        return [
            'old_suspend_end' => $oldSuspendEnd,
            'deferred_invoices_count' => $deferredCount,
            'grace_isolation_date' => $graceDueDate,
        ];
    }

    /**
     * Hitung ringkasan hari pemakaian aktif vs hari cuti pada satu bulan kalender.
     */
    public function activeDaysSummaryForMonth(Customer $customer, int $year, int $month): array
    {
        $tz = $this->timezone();
        $monthStart = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $tz)->startOfDay();
        $daysInMonth = (int) $monthStart->daysInMonth;
        $monthEnd = $monthStart->endOfMonth()->startOfDay();

        $activeMask = array_fill(1, $daysInMonth, true);

        if ($customer->activation_date) {
            $actDate = CarbonImmutable::parse($customer->activation_date->format('Y-m-d'), $tz)->startOfDay();
            if ($actDate->year === $year && $actDate->month === $month && $actDate->day > 1) {
                for ($d = 1; $d < $actDate->day; $d++) {
                    $activeMask[$d] = false;
                }
            }
        }

        $periods = collect();
        if (self::hasCutiPeriodsTable($customer->getConnectionName())) {
            $periods = CustomerCutiPeriod::withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->whereIn('status', ['active', 'completed'])
                ->whereDate('start_date', '<=', $monthEnd->toDateString())
                ->whereDate('end_date', '>=', $monthStart->toDateString())
                ->get();
        }

        if ($periods->isEmpty() && $customer->suspend_start && $customer->suspend_end) {
            $periods = collect([(object) [
                'start_date' => $customer->suspend_start,
                'end_date' => $customer->suspend_end,
                'actual_end_date' => null,
                'status' => 'active',
            ]]);
        }

        $hasCutiOverlap = false;
        foreach ($periods as $period) {
            $pStart = CarbonImmutable::parse(substr((string) $period->start_date, 0, 10), $tz)->startOfDay();
            $rawEnd = ($period->status === 'completed' && !empty($period->actual_end_date))
                ? $period->actual_end_date
                : $period->end_date;
            $pEnd = CarbonImmutable::parse(substr((string) $rawEnd, 0, 10), $tz)->startOfDay();

            if ($pEnd->lt($pStart) || $pEnd->lt($monthStart) || $pStart->gt($monthEnd)) {
                continue;
            }

            $hasCutiOverlap = true;
            $clipStart = $pStart->gt($monthStart) ? $pStart : $monthStart;
            $clipEnd = $pEnd->lt($monthEnd) ? $pEnd : $monthEnd;
            for ($d = $clipStart->day; $d <= $clipEnd->day; $d++) {
                $activeMask[$d] = false;
            }
        }

        $daysUsed = count(array_filter($activeMask));
        $cutiDays = $daysInMonth - $daysUsed;

        return [
            'year' => $year,
            'month' => $month,
            'days_in_month' => $daysInMonth,
            'days_used' => $daysUsed,
            'cuti_days' => $cutiDays,
            'has_cuti' => $hasCutiOverlap,
        ];
    }

    public function calculateProrataAmountWithTax(Customer $customer, int $daysUsed, int $daysInMonth): int
    {
        if ($daysUsed <= 0 || $daysInMonth <= 0) {
            return 0;
        }

        $monthlyBase = CustomerBillingPrice::monthly($customer);
        if ($monthlyBase <= 0) {
            return 0;
        }

        $preTax = ProrataCalculator::amountForDays(
            $monthlyBase,
            $daysUsed,
            $daysInMonth,
            Setting::get('prorata_formula', 'exact_days'),
        );

        $globalTaxPpn = (float) Setting::get('tax_ppn', '0');
        $taxPpn = (float) ($customer->tax_ppn ?? $globalTaxPpn);
        if ($taxPpn > 0) {
            $preTax = $preTax + ($preTax * ($taxPpn / 100));
        }

        return (int) round($preTax);
    }

    /**
     * Sesuaikan invoice bulan berjalan (saat cuti dimulai) menjadi prorata hari aktif sebelum cuti.
     * Invoice yang sudah berstatus paid tidak disentuh.
     */
    private function adjustMonthInvoiceForCuti(Customer $customer, CarbonImmutable $start, CarbonImmutable $end): ?Invoice
    {
        $summary = $this->activeDaysSummaryForMonth($customer, $start->year, $start->month);
        if (!$summary['has_cuti']) {
            return null;
        }

        $invoice = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->where('period_month', $start->month)
            ->where('period_year', $start->year)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->orderByDesc('id')
            ->first();

        if (!$invoice) {
            return null;
        }

        $verifiedPaid = (int) round($invoice->payments()->withoutGlobalScopes()->where('status', 'verified')->sum('amount'));
        $daysUsed = $summary['days_used'];
        $daysInMonth = $summary['days_in_month'];

        $deferredIsolation = $this->schedule->forIssueDate($end->addDays(4), $this->schedule->settings($customer->company_id ?: null));
        $deferredDue = $deferredIsolation->setTimezone($this->timezone())->toDateString();

        if ($daysUsed <= 0) {
            $noteTag = "[Stop Sementara: Cuti penuh {$start->format('d/m/Y')} s/d {$end->format('d/m/Y')} -> Tagihan dibatalkan (Rp 0)]";
            if ($verifiedPaid <= 0) {
                $invoice->forceFill([
                    'status' => 'cancelled',
                    'amount' => 0,
                    'notes' => $invoice->notes ? ($invoice->notes . ' | ' . $noteTag) : $noteTag,
                ])->saveQuietly();
            }
            return $invoice;
        }

        $prorataAmount = $this->calculateProrataAmountWithTax($customer, $daysUsed, $daysInMonth);
        $finalAmount = max($verifiedPaid, $prorataAmount);
        $newStatus = $verifiedPaid >= $finalAmount
            ? 'paid'
            : ($verifiedPaid > 0 ? 'partial' : 'unpaid');
        $noteTag = "[Prorata Stop Sementara: {$daysUsed}/{$daysInMonth} hr pakai aktif sebelum cuti {$start->format('d/m/Y')}]";
        $notes = $invoice->notes && str_contains($invoice->notes, '[Prorata Stop Sementara:')
            ? preg_replace('/\[Prorata Stop Sementara:[^\]]+\]/', $noteTag, $invoice->notes)
            : ($invoice->notes ? ($invoice->notes . ' | ' . $noteTag) : $noteTag);

        $invoice->forceFill([
            'amount' => $finalAmount,
            'is_prorata' => true,
            'billing_type' => 'prorata',
            'status' => $newStatus,
            'due_date' => $deferredDue,
            'isolation_at' => $deferredIsolation,
            'notes' => $notes,
        ])->saveQuietly();

        return $invoice;
    }
}
