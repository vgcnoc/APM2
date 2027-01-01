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
        $monthStartStr = $localNow->copy()->startOfMonth()->toDateString();
        $tableName = self::resolveTableName($query);
        $hasIssuedDateCol = Schema::hasColumn($tableName, 'issued_date');

        $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where(function ($p) use ($localTodayStr) {
                $p->whereNull('promise_date')
                  ->orWhereDate('promise_date', '<', $localTodayStr);
            })
            ->where(function ($q) use ($year, $month) {
                $q->where('period_year', '<', $year)
                    ->orWhere(fn ($p) => $p->where('period_year', $year)->where('period_month', '<', $month));
            });

        // Tagihan bulan lalu yang BARU TERBIT bulan berjalan (mis. prorata/pascabayar pertama terbit tgl 1 bulan ini)
        // bukan tunggakan bulan lalu, melainkan masuk Daftar Tagihan bulan berjalan.
        if ($hasIssuedDateCol) {
            $query->where(function ($q) use ($monthStartStr) {
                $q->whereNull('issued_date')
                  ->orWhereDate('issued_date', '<', $monthStartStr);
            });
        }
    }

    public static function applyCurrentDue($query, CarbonInterface $now): void
    {
        $localNow = $now->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'));
        $dbNow = $now->copy()->setTimezone(config('app.timezone', 'UTC'));
        $localTodayStr = $localNow->toDateString();
        $monthStartStr = $localNow->copy()->startOfMonth()->toDateString();
        $monthEndStr = $localNow->copy()->endOfMonth()->toDateString();
        $tableName = self::resolveTableName($query);
        $hasDueDateCol = Schema::hasColumn($tableName, 'due_date');
        $hasIssuedDateCol = Schema::hasColumn($tableName, 'issued_date');

        $query->whereIn('status', ['unpaid', 'overdue'])
            ->where(function ($periodQ) use ($localNow, $hasIssuedDateCol, $monthStartStr, $monthEndStr) {
                $periodQ->where(function ($curr) use ($localNow) {
                    $curr->where('period_year', $localNow->year)
                        ->where('period_month', $localNow->month);
                });
                if ($hasIssuedDateCol) {
                    $periodQ->orWhere(function ($priorIssued) use ($localNow, $monthStartStr, $monthEndStr) {
                        $priorIssued->where(function ($p) use ($localNow) {
                            $p->where('period_year', '<', $localNow->year)
                                ->orWhere(fn ($s) => $s->where('period_year', $localNow->year)->where('period_month', '<', $localNow->month));
                        })
                        ->whereNotNull('issued_date')
                        ->whereDate('issued_date', '>=', $monthStartStr)
                        ->whereDate('issued_date', '<=', $monthEndStr);
                    });
                }
            })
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

    private static function resolveTableName($query): string
    {
        if (method_exists($query, 'getModel') && $query->getModel()) {
            return $query->getModel()->getTable();
        }
        return is_string($query->from ?? null) ? $query->from : 'invoices';
    }
}
