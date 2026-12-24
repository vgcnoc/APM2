<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class BillingIsolationSchedule
{
    public function settings(?int $companyId = null): array
    {
        $targetCompanyId = ($companyId && $companyId > 0) ? $companyId : \App\Models\Role::resolveActiveCompanyId();
        $isolateDayRaw = Setting::forCompany($targetCompanyId, 'isolate_day', null);
        $isolateDay = $isolateDayRaw !== null && $isolateDayRaw !== '' ? (int) $isolateDayRaw : null;
        $isolateModeRaw = (string) Setting::forCompany($targetCompanyId, 'isolate_mode', '');
        $isolateMode = in_array($isolateModeRaw, ['fixed_date', 'due_days'], true)
            ? $isolateModeRaw
            : ($isolateDay !== null ? 'fixed_date' : 'due_days');

        return [
            'isolate_mode' => $isolateMode,
            'isolate_day' => $isolateDay,
            'isolate_days' => max(0, (int) Setting::forCompany($targetCompanyId, 'isolate_days', 3)),
            'isolate_time' => Setting::forCompany($targetCompanyId, 'isolate_time', '00:00') ?: '00:00',
            'invoice_issue_date' => max(1, min(28, (int) Setting::forCompany($targetCompanyId, 'invoice_issue_date', 1))),
        ];
    }

    /**
     * Resolusi jadwal isolir efektif untuk pelanggan tertentu:
     * menggunakan override per-pelanggan bila diatur ('due_days' / 'fixed_date'),
     * atau mengikuti pengaturan default perusahaan bila 'default'/null.
     */
    public function settingsForCustomer(?Customer $customer, ?int $fallbackCompanyId = null): array
    {
        $base = $this->settings($customer?->company_id ?: $fallbackCompanyId);
        if (!$customer) {
            return $base;
        }

        $effectiveIssueDay = $base['invoice_issue_date'];
        if ($customer->billing_cycle === 'custom_date' && !empty($customer->billing_day)) {
            $effectiveIssueDay = max(1, min(28, (int) $customer->billing_day));
        } elseif ($customer->billing_cycle === 'anniversary' && !empty($customer->activation_date)) {
            $effectiveIssueDay = max(1, min(31, (int) Carbon::parse($customer->activation_date)->day));
        }

        $targetCompanyId = $customer->company_id ?: $fallbackCompanyId;
        $rawCycle = trim((string) ($customer->billing_cycle ?? 'default'));
        $effectiveCycle = ($rawCycle === '' || $rawCycle === 'default')
            ? (string) Setting::forCompany($targetCompanyId, 'billing_cycle', 'anniversary')
            : $rawCycle;
        $effectiveBillingType = trim((string) ($customer->billing_type ?: Setting::forCompany($targetCompanyId, 'billing_type', 'prabayar')));
        $disallowDueDays = ($effectiveBillingType === 'prabayar' && $effectiveCycle === 'calendar');

        $customMode = trim((string) ($customer->isolate_mode ?? ''));
        $customTime = $this->normalizeTime($customer->isolate_time);

        if ($customMode === 'due_days' && !$disallowDueDays) {
            return [
                'isolate_mode' => 'due_days',
                'isolate_day' => null,
                'isolate_days' => $customer->isolate_days !== null
                    ? max(0, min(31, (int) $customer->isolate_days))
                    : $base['isolate_days'],
                'isolate_time' => $customTime ?? $base['isolate_time'],
                'invoice_issue_date' => $effectiveIssueDay,
            ];
        }

        if ($customMode === 'fixed_date' || ($disallowDueDays && ($customMode === 'due_days' || ($base['isolate_mode'] ?? 'due_days') === 'due_days'))) {
            $fixedDay = $customer->isolate_day !== null
                ? max(1, min(31, (int) $customer->isolate_day))
                : ($base['isolate_day'] ?: 12);

            return [
                'isolate_mode' => 'fixed_date',
                'isolate_day' => $fixedDay,
                'isolate_days' => $base['isolate_days'],
                'isolate_time' => $customTime ?? $base['isolate_time'],
                'invoice_issue_date' => $effectiveIssueDay,
            ];
        }

        $base['invoice_issue_date'] = $effectiveIssueDay;
        return $base;
    }

    private function normalizeTime(?string $time): ?string
    {
        $val = trim((string) $time);
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $val) ? $val : null;
    }

    public function timezone(): string { return config('billing.timezone', 'Asia/Jakarta'); }

    /** Returns an instant in the app/database timezone; the issue date is a billing calendar date. */
    public function forIssueDate(CarbonInterface|string $issuedDate, ?array $settings = null): CarbonImmutable
    {
        $settings ??= $this->settings();
        $date = $issuedDate instanceof CarbonInterface ? $issuedDate->format('Y-m-d') : substr($issuedDate, 0, 10);
        $issued = CarbonImmutable::parse($date, $this->timezone())->startOfDay();
        $day = $settings['isolate_day'] ?? null;
        $mode = in_array($settings['isolate_mode'] ?? null, ['fixed_date', 'due_days'], true)
            ? $settings['isolate_mode']
            : ($day !== null ? 'fixed_date' : 'due_days');

        if ($mode === 'fixed_date' && $day !== null) {
            $day = max(1, min(31, (int) $day));
            $month = $issued->startOfMonth();
            $target = $month->day(min($day, $month->daysInMonth));
            if ($target->lt($issued)) {
                $month = $month->addMonthNoOverflow();
                $target = $month->day(min($day, $month->daysInMonth));
            }
        } else {
            // Mode H+Hari dari tanggal terbit / aktivasi (termasuk H+0 hari yang sama).
            $target = $issued->addDays(max(0, (int) ($settings['isolate_days'] ?? 3)));
        }
        $time = preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $settings['isolate_time'] ?? '', $parts) ? [$parts[1], $parts[2]] : [0, 0];
        return $target->setTime((int) $time[0], (int) $time[1], 0)->setTimezone(config('app.timezone', 'UTC'));
    }

    public function displayDay(?array $settings = null): int
    {
        $settings ??= $this->settings();
        return $settings['isolate_day'] ?? $this->forIssueDate(now()->startOfMonth()->day($settings['invoice_issue_date']), $settings)->setTimezone($this->timezone())->day;
    }

    public function deadline(Invoice $invoice, ?array $settings = null): CarbonImmutable
    {
        return $invoice->isolation_at ? CarbonImmutable::instance($invoice->isolation_at)
            : $this->forIssueDate($invoice->issued_date, $settings);
    }

    /** Recalculate outstanding invoices only; paid/cancelled/top-up records stay historical. */
    public function refreshOutstanding(?int $companyId = null): int
    {
        $settingsCache = [];
        $count = 0;
        Invoice::withoutGlobalScopes()
            ->with('customer')
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where('is_reseller_balance', false)
            ->whereNotNull('issued_date')
            ->when($companyId && $companyId > 0, fn ($q) => $q->where('company_id', $companyId))
            ->chunkById(200, function ($invoices) use (&$settingsCache, &$count) {
                foreach ($invoices as $invoice) {
                    $cid = (int) ($invoice->company_id ?: \App\Models\Role::resolveActiveCompanyId());
                    $customer = $invoice->customer;
                    if ($customer && in_array($customer->isolate_mode, ['due_days', 'fixed_date'], true)) {
                        $settings = $this->settingsForCustomer($customer, $cid);
                    } else {
                        $settings = $settingsCache[$cid] ??= $this->settings($cid);
                    }
                    $isolationAt = $this->forIssueDate($invoice->issued_date, $settings);
                    $invoice->forceFill([
                        'isolation_at' => $isolationAt,
                        'due_date' => $isolationAt->setTimezone($this->timezone())->toDateString(),
                    ])->saveQuietly();
                    $count++;
                }
            });
        return $count;
    }

    /** Recalculate outstanding invoices for one customer after editing their individual schedule. */
    public function refreshOutstandingForCustomer(Customer $customer): int
    {
        $count = 0;
        $settings = $this->settingsForCustomer($customer, $customer->company_id ?: null);
        Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where('is_reseller_balance', false)
            ->where(function ($q) {
                $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%');
            })
            ->whereNotNull('issued_date')
            ->chunkById(100, function ($invoices) use ($settings, &$count) {
                foreach ($invoices as $invoice) {
                    $isolationAt = $this->forIssueDate($invoice->issued_date, $settings);
                    $invoice->forceFill([
                        'isolation_at' => $isolationAt,
                        'due_date' => $isolationAt->setTimezone($this->timezone())->toDateString(),
                    ])->saveQuietly();
                    $count++;
                }
            });
        return $count;
    }
}
