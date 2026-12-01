<?php

namespace App\Support;

use Carbon\CarbonInterface;

class UnpaidArrearsFilter
{
    public static function apply($query, CarbonInterface $now): void
    {
        $localNow = $now->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'));
        $year = $localNow->year;
        $month = $localNow->month;

        $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->whereNull('promise_date')
            ->where(function ($q) use ($year, $month) {
                $q->where('period_year', '<', $year)
                    ->orWhere(fn ($p) => $p->where('period_year', $year)->where('period_month', '<', $month));
            });
    }

    public static function applyCurrentDue($query, CarbonInterface $now): void
    {
        $localNow = $now->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'));
        $query->whereIn('status', ['unpaid', 'overdue'])
            ->where('period_year', $localNow->year)->where('period_month', $localNow->month)
            ->whereNotNull('isolation_at')->where('isolation_at', '<=', $localNow)
            ->whereDoesntHave('payments', fn ($p) => $p->where('status', 'verified')->where('amount', '>', 0));
    }
}
