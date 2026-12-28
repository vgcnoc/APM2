<?php

namespace App\Models\Radius;

/**
 * Data accounting sesi (ditulis oleh VizBillRadius).
 */
class RadAcct extends RadiusModel
{
    protected $table = 'radacct';

    protected $primaryKey = 'radacctid';

    protected function casts(): array
    {
        return [
            'acctstarttime' => 'datetime',
            'acctupdatetime' => 'datetime',
            'acctstoptime' => 'datetime',
            'acctsessiontime' => 'integer',
            'acctinputoctets' => 'integer',
            'acctoutputoctets' => 'integer',
        ];
    }

    public function scopeOnline($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('acctstoptime')
              ->orWhere('acctstoptime', '0000-00-00 00:00:00')
              ->orWhere('acctstoptime', '');
        });
    }

    public static function freshnessSeconds(): int
    {
        return max(180, (int) config('radius.interim_interval', 60) * 3);
    }

    public function scopeFresh($query, ?int $seconds = null)
    {
        $cutoff = now()->subSeconds($seconds ?? self::freshnessSeconds());

        return $query->where(function ($q) use ($cutoff) {
            $q->where('acctupdatetime', '>=', $cutoff)
              ->orWhere(function ($sub) use ($cutoff) {
                  $sub->whereNull('acctupdatetime')
                      ->where('acctstarttime', '>=', $cutoff);
              });
        });
    }

    /**
     * Tutup otomatis sesi hantu (zombie/stale) yang tidak lagi menerima Interim-Update
     * melewati ambang batas menit tertentu (default 15 menit), menggunakan timestamp terakhir
     * agar durasi sesi tetap akurat.
     */
    public static function closeStaleSessions(int $staleMinutes = 15): int
    {
        $staleMinutes = max(5, $staleMinutes);
        $cutoff = now()->subMinutes($staleMinutes);
        $fallbackNow = now()->format('Y-m-d H:i:s');

        $staleRows = self::online()
            ->where(function ($q) use ($cutoff) {
                $q->where(function ($sub) use ($cutoff) {
                    $sub->whereNotNull('acctupdatetime')
                        ->where('acctupdatetime', '<', $cutoff);
                })->orWhere(function ($sub) use ($cutoff) {
                    $sub->whereNull('acctupdatetime')
                        ->where(function ($s2) use ($cutoff) {
                            $s2->whereNull('acctstarttime')
                               ->orWhere('acctstarttime', '<', $cutoff);
                        });
                });
            })
            ->get(['radacctid', 'acctstarttime', 'acctupdatetime', 'acctterminatecause']);

        $closed = 0;
        foreach ($staleRows as $row) {
            $stopAt = $row->acctupdatetime ?: ($row->acctstarttime ?: $fallbackNow);
            $cause = trim((string) ($row->acctterminatecause ?? ''));
            $updated = self::where('radacctid', $row->radacctid)
                ->where(function ($q) {
                    $q->whereNull('acctstoptime')
                      ->orWhere('acctstoptime', '0000-00-00 00:00:00')
                      ->orWhere('acctstoptime', '');
                })
                ->update([
                    'acctstoptime' => $stopAt,
                    'acctterminatecause' => $cause !== '' ? $cause : 'Lost-Service',
                ]);
            if ($updated > 0) {
                $closed += $updated;
            }
        }

        return $closed;
    }

    /**
     * Durasi sesi "real-time".
     * acctsessiontime hanya diperbarui saat NAS mengirim Interim-Update,
     * sehingga untuk sesi aktif dihitung juga dari acctstarttime.
     *
     * Perlindungan clock-skew: bila jam/timezone router NAS lebih cepat dari server
     * (acctstarttime berada di masa depan), jangan pernah gunakan abs() karena
     * akan membalik selisih negatif menjadi uptime palsu.
     */
    public function liveSessionTime(): int
    {
        $recorded = max(0, (int) ($this->acctsessiontime ?? 0));

        if (!empty($this->acctstarttime) && empty($this->acctstoptime)) {
            try {
                $startTs = $this->acctstarttime instanceof \DateTimeInterface
                    ? $this->acctstarttime->getTimestamp()
                    : strtotime((string) $this->acctstarttime);

                if ($startTs && $startTs > 0) {
                    $nowTs = now()->getTimestamp();

                    // Jika jam/timezone router NAS lebih cepat (start di masa depan),
                    // hindari selisih negatif; gunakan durasi yang diukur langsung oleh NAS.
                    if ($startTs > $nowTs) {
                        if (!empty($this->acctupdatetime)) {
                            $updateTs = $this->acctupdatetime instanceof \DateTimeInterface
                                ? $this->acctupdatetime->getTimestamp()
                                : strtotime((string) $this->acctupdatetime);
                            if ($updateTs && $updateTs >= $startTs) {
                                return max($recorded, $updateTs - $startTs);
                            }
                        }

                        return $recorded;
                    }

                    // Jika router NAS mundur jauh (acctupdatetime terpaut > 10 menit dari now()),
                    // gunakan durasi internal NAS agar uptime tidak melompat palsu.
                    if ($recorded > 0 && !empty($this->acctupdatetime)) {
                        $updateTs = $this->acctupdatetime instanceof \DateTimeInterface
                            ? $this->acctupdatetime->getTimestamp()
                            : strtotime((string) $this->acctupdatetime);
                        if ($updateTs && abs($nowTs - $updateTs) > 600) {
                            return max($recorded, max(0, $updateTs - $startTs));
                        }
                    }

                    $elapsed = $nowTs - $startTs;
                    return max($recorded, $elapsed);
                }
            } catch (\Throwable $e) {
                return $recorded;
            }
        }

        return $recorded;
    }

    /**
     * Waktu mulai sesi yang aman terhadap clock-skew router NAS.
     * Jika acctstarttime berada di masa depan (> 2 menit dari waktu server) atau
     * acctupdatetime terpaut jauh akibat salah timezone NAS, hitung mundur dari now() - liveSessionTime().
     */
    public function effectiveStartTime(): ?\Illuminate\Support\Carbon
    {
        if (empty($this->acctstarttime)) {
            return null;
        }

        try {
            $start = $this->acctstarttime instanceof \Illuminate\Support\Carbon
                ? $this->acctstarttime->copy()
                : \Illuminate\Support\Carbon::parse((string) $this->acctstarttime);

            if (!empty($this->acctstoptime)) {
                return $start;
            }

            $now = now();
            $skewedFuture = $start->getTimestamp() > ($now->getTimestamp() + 120);
            $skewedUpdate = false;

            if (!$skewedFuture && !empty($this->acctupdatetime)) {
                $updateTs = $this->acctupdatetime instanceof \DateTimeInterface
                    ? $this->acctupdatetime->getTimestamp()
                    : strtotime((string) $this->acctupdatetime);
                if ($updateTs && abs($now->getTimestamp() - $updateTs) > 600) {
                    $skewedUpdate = true;
                }
            }

            if ($skewedFuture || $skewedUpdate) {
                return $now->copy()->subSeconds($this->liveSessionTime());
            }

            return $start;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
