<?php

namespace App\Services;

use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class PreviousPaidInvoiceLookup
{
    /** Last verified payment for a paid invoice in the previous billing period. */
    public function forInvoices(Collection $invoices): array
    {
        $customerIds = $invoices->pluck('customer_id')->filter()->unique()->values()->all();
        $periods = [];
        foreach ($invoices as $invoice) {
            if (!$invoice->period_year || !$invoice->period_month) continue;
            $prior = CarbonImmutable::create((int) $invoice->period_year, (int) $invoice->period_month, 1, 0, 0, 0)->subMonthNoOverflow();
            $periods[$prior->format('Y-m')] = [$prior->year, $prior->month];
        }
        if (!$customerIds || !$periods) return [];

        $paidInvoices = Invoice::query()
            ->whereIn('customer_id', $customerIds)
            ->where('status', 'paid')
            ->where('is_reseller_balance', false)
            ->where(function ($q) use ($periods) {
                foreach ($periods as [$year, $month]) {
                    $q->orWhere(fn ($p) => $p->where('period_year', $year)->where('period_month', $month));
                }
            })
            ->with(['payments' => fn ($q) => $q->where('status', 'verified')->whereNotNull('payment_date')->with('collector:id,name')])
            ->get(['id', 'customer_id', 'period_year', 'period_month', 'invoice_number']);

        $result = [];
        foreach ($paidInvoices as $invoice) {
            $key = sprintf('%s:%04d-%02d', $invoice->customer_id, $invoice->period_year, $invoice->period_month);
            foreach ($invoice->payments as $payment) {
                $sort = $payment->payment_date->format('Y-m-d') . ':' . str_pad((string) $payment->id, 20, '0', STR_PAD_LEFT);
                if (isset($result[$key]) && $result[$key]['sort'] >= $sort) continue;
                $collector = $payment->collector?->name;
                if (!$collector && $payment->payment_method === 'payment_gateway') $collector = 'Sistem Otomatis (Payment Gateway)';
                if (!$collector && $payment->payment_method === 'reseller_balance' && preg_match('/(?:Reseller|Loket|Agen)\s*:\s*([^|,\n]+)/i', $payment->notes ?? '', $m)) $collector = 'Loket ' . trim($m[1]);
                $result[$key] = [
                    'sort' => $sort,
                    'date' => $payment->payment_date->format('d M Y'),
                    'method' => $payment->payment_method,
                    'collector' => $collector,
                    'notes' => $payment->notes,
                    'period' => sprintf('%04d-%02d', $invoice->period_year, $invoice->period_month),
                    'invoice_number' => $invoice->invoice_number,
                ];
            }
        }
        return $result;
    }

    public static function priorKey(Invoice $invoice): ?string
    {
        if (!$invoice->customer_id || !$invoice->period_year || !$invoice->period_month) return null;
        $prior = CarbonImmutable::create((int) $invoice->period_year, (int) $invoice->period_month, 1, 0, 0, 0)->subMonthNoOverflow();
        return $invoice->customer_id . ':' . $prior->format('Y-m');
    }
}
