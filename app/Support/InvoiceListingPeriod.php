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

    /**
     * Scope periode khusus tab Pelanggan Prorata:
     * Mengelompokkan berdasarkan bulan terbit (issued_date) agar tagihan prorata pascabayar
     * yang baru terbit tanggal 1 bulan berjalan (mis. pemakaian Des terbit 1 Jan) langsung muncul
     * pada periode bulan berjalan tanpa duplikasi di bulan sebelumnya.
     */
    public static function applyForProrata($query, string $period): void
    {
        [$year, $month] = array_map('intval', explode('-', $period));
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $query->where(function ($q) use ($year, $month, $startDate, $endDate) {
            $q->where(function ($issuedQ) use ($startDate, $endDate) {
                $issuedQ->whereNotNull('issued_date')
                    ->whereDate('issued_date', '>=', $startDate)
                    ->whereDate('issued_date', '<=', $endDate);
            })->orWhere(function ($fallbackQ) use ($year, $month) {
                $fallbackQ->whereNull('issued_date')
                    ->where('period_year', $year)
                    ->where('period_month', $month);
            });
        });
    }

    public static function applyCurrent($query): void
    {
        self::apply($query, now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->format('Y-m'));
    }
}
