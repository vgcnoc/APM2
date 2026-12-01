<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InvoiceListingPeriod
{
    public static function resolve(Request $request): string
    {
        $period = trim((string) $request->query('period', ''));
        if ($period === '') {
            return now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->format('Y-m');
        }

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw ValidationException::withMessages(['period' => 'Periode tagihan harus menggunakan format tahun-bulan yang valid.']);
        }

        return $period;
    }

    public static function apply($query, string $period): void
    {
        [$year, $month] = array_map('intval', explode('-', $period));
        $query->where('period_year', $year)->where('period_month', $month);
    }

    public static function applyCurrent($query): void
    {
        self::apply($query, now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->format('Y-m'));
    }
}
