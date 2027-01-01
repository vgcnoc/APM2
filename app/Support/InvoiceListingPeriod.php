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
     * Scope periode untuk Daftar Tagihan, Total Belum Lunas, Piutang, dan Jatuh Tempo Bulan Ini:
     * - Tagihan reguler (non-prorata) periode bulan berjalan (YYYY-MM), PLUS
     * - Tagihan bulan sebelumnya (termasuk prorata bulan lalu & tagihan pertama pascabayar)
     *   yang tanggal terbitnya (issued_date) jatuh pada bulan berjalan (YYYY-MM).
     */
    public static function applyForDaftarTagihan($query, string $period): void
    {
        [$year, $month] = array_map('intval', explode('-', $period));
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $query->where(function ($q) use ($year, $month, $startDate, $endDate) {
            $q->where(function ($currReg) use ($year, $month, $endDate) {
                $currReg->where('period_year', $year)
                    ->where('period_month', $month)
                    ->where(function ($iq) use ($endDate) {
                        $iq->whereNull('issued_date')
                            ->orWhereDate('issued_date', '<=', $endDate);
                    });
                InvoiceProrataFilter::exclude($currReg);
            })->orWhere(function ($priorIssued) use ($year, $month, $startDate, $endDate) {
                $priorIssued->where(function ($p) use ($year, $month) {
                    $p->where('period_year', '<', $year)
                        ->orWhere(fn ($s) => $s->where('period_year', $year)->where('period_month', '<', $month));
                })
                ->whereNotNull('issued_date')
                ->whereDate('issued_date', '>=', $startDate)
                ->whereDate('issued_date', '<=', $endDate);
            });
        });
    }

    /**
     * Scope periode untuk tab Lunas & kartu Pendapatan:
     * Mencakup seluruh invoice periode YYYY-MM yang sudah terbit s/d akhir bulan YYYY-MM
     * ditambah invoice bulan sebelumnya (mis. prorata/tagihan pertama pascabayar) yang terbit di bulan YYYY-MM.
     */
    public static function applyForPeriodWithIssuedPrior($query, string $period): void
    {
        [$year, $month] = array_map('intval', explode('-', $period));
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = \Carbon\Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $query->where(function ($q) use ($year, $month, $startDate, $endDate) {
            $q->where(function ($curr) use ($year, $month, $endDate) {
                $curr->where('period_year', $year)
                    ->where('period_month', $month)
                    ->where(function ($iq) use ($endDate) {
                        $iq->whereNull('issued_date')
                            ->orWhereDate('issued_date', '<=', $endDate);
                    });
            })->orWhere(function ($priorIssued) use ($year, $month, $startDate, $endDate) {
                $priorIssued->where(function ($p) use ($year, $month) {
                    $p->where('period_year', '<', $year)
                        ->orWhere(fn ($s) => $s->where('period_year', $year)->where('period_month', '<', $month));
                })
                ->whereNotNull('issued_date')
                ->whereDate('issued_date', '>=', $startDate)
                ->whereDate('issued_date', '<=', $endDate);
            });
        });
    }

    public static function applyCurrent($query): void
    {
        self::apply($query, now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->format('Y-m'));
    }
}
