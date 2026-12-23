<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Setting;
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
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where('is_reseller_balance', false)
            ->whereNotNull('issued_date')
            ->when($companyId && $companyId > 0, fn ($q) => $q->where('company_id', $companyId))
            ->chunkById(200, function ($invoices) use (&$settingsCache, &$count) {
                foreach ($invoices as $invoice) {
                    $cid = (int) ($invoice->company_id ?: \App\Models\Role::resolveActiveCompanyId());
                    $settings = $settingsCache[$cid] ??= $this->settings($cid);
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
