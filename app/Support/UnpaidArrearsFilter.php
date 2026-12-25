<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;

class UnpaidArrearsFilter
{
    public static function apply($query, CarbonInterface $now): void
    {
        $localNow = $now->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'));
        $year = $localNow->year;
        $month = $localNow->month;
        $localTodayStr = $localNow->toDateString();

        $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where(function ($p) use ($localTodayStr) {
                $p->whereNull('promise_date')
                  ->orWhereDate('promise_date', '<', $localTodayStr);
            })
            ->where(function ($q) use ($year, $month) {
                $q->where('period_year', '<', $year)
                    ->orWhere(fn ($p) => $p->where('period_year', $year)->where('period_month', '<', $month));
            });
    }

    public static function applyCurrentDue($query, CarbonInterface $now): void
    {
        $localNow = $now->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'));
        $dbNow = $now->copy()->setTimezone(config('app.timezone', 'UTC'));
        $localTodayStr = $localNow->toDateString();
        $hasDueDateCol = Schema::hasColumn('invoices', 'due_date');

        $query->whereIn('status', ['unpaid', 'overdue'])
            ->where('period_year', $localNow->year)->where('period_month', $localNow->month)
            ->where(function ($q) use ($dbNow, $localTodayStr, $hasDueDateCol) {
                $q->where(function ($sub) use ($dbNow) {
                    $sub->whereNotNull('isolation_at')->where('isolation_at', '<=', $dbNow);
                });
                if ($hasDueDateCol) {
                    $q->orWhere(function ($sub) use ($localTodayStr) {
                        $sub->whereNull('isolation_at')
                            ->whereNotNull('due_date')
                            ->whereDate('due_date', '<', $localTodayStr);
                    });
                }
            })
            ->whereDoesntHave('payments', fn ($p) => $p->where('status', 'verified')->where('amount', '>', 0));
    }
}
