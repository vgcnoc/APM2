<?php

namespace App\Services;

use App\Models\NasDowntimeLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class DowntimeRecorderService
{
    /**
     * Sinkronkan status probe router MikroTik ke log downtime persisten.
     * Nol DB write saat seluruh router online & tidak ada insiden terbuka.
     *
     * @param array<int, array{company_id: int, nas_id: int, router_name: string, status: string, error: ?string}> $observations
     */
    public function syncRouterStates(array $observations, ?Carbon $now = null): void
    {
        if (empty($observations) || !Schema::hasTable('nas_downtime_logs')) {
            return;
        }

        $now = ($now ?: now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $nasIds = array_values(array_unique(array_filter(array_map(
            fn ($obs) => (int) ($obs['nas_id'] ?? 0),
            $observations
        ))));

        if (empty($nasIds)) {
            return;
        }

        $openLogs = NasDowntimeLog::query()
            ->whereIn('nas_id', $nasIds)
            ->where('is_resolved', false)
            ->get()
            ->keyBy('nas_id');

        foreach ($observations as $obs) {
            $nasId = (int) ($obs['nas_id'] ?? 0);
            if ($nasId <= 0) {
                continue;
            }

            $status = (string) ($obs['status'] ?? 'online');
            $companyId = isset($obs['company_id']) && (int) $obs['company_id'] > 0 ? (int) $obs['company_id'] : null;
            $routerName = trim((string) ($obs['router_name'] ?? "NAS #{$nasId}"));
            $errorText = isset($obs['error']) ? mb_substr(trim((string) $obs['error']), 0, 250) : null;
            /** @var NasDowntimeLog|null $open */
            $open = $openLogs->get($nasId);

            if ($status === 'online') {
                if ($open) {
                    $effectiveStart = $open->started_at;
                    if ($open->created_at && (!$effectiveStart || $open->created_at->lt($effectiveStart))) {
                        $effectiveStart = $open->created_at;
                    }
                    $duration = $effectiveStart
                        ? max(1, (int) $effectiveStart->diffInSeconds($now, false))
                        : max(1, (int) $open->duration_seconds);
                    $open->update([
                        'started_at' => $effectiveStart ?? $now,
                        'ended_at' => $now,
                        'duration_seconds' => $duration,
                        'is_resolved' => true,
                    ]);
                }
                continue;
            }

            // Status offline / radius_only
            $isDownType = $status === 'offline' ? 'offline' : 'radius_only';
            if (!$open) {
                NasDowntimeLog::create([
                    'company_id' => $companyId,
                    'nas_id' => $nasId,
                    'router_name' => $routerName,
                    'downtime_type' => $isDownType,
                    'started_at' => $now,
                    'ended_at' => null,
                    'duration_seconds' => 0,
                    'period_month' => $now->format('Y-m'),
                    'last_error' => $errorText,
                    'is_resolved' => false,
                ]);
            } else {
                $effectiveStart = $open->started_at;
                if ($open->created_at && (!$effectiveStart || $open->created_at->lt($effectiveStart))) {
                    $effectiveStart = $open->created_at;
                }
                $elapsed = $effectiveStart ? max(0, (int) $effectiveStart->diffInSeconds($now, false)) : (int) $open->duration_seconds;
                // Escalate radius_only -> offline if total outage occurs
                $nextType = ($open->downtime_type === 'offline' || $isDownType === 'offline') ? 'offline' : 'radius_only';
                $open->update([
                    'company_id' => $companyId ?? $open->company_id,
                    'router_name' => $routerName ?: $open->router_name,
                    'downtime_type' => $nextType,
                    'started_at' => $effectiveStart ?? $now,
                    'duration_seconds' => $elapsed,
                    'last_error' => $errorText ?: $open->last_error,
                ]);
            }
        }
    }

    /**
     * Ringkasan downtime teragregasi per perusahaan & global (1H, 3H, 7H, 30H, + rekap bulanan).
     *
     * @param array<int, int> $companyIds
     * @param array<int, string> $companyNames
     * @return array{companies: array<int, array<string, mixed>>, global: array<string, mixed>}
     */
    public function buildSummaryForCompanies(array $companyIds, ?Carbon $now = null, array $companyNames = []): array
    {
        $now = ($now ?: now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $companyIds = array_values(array_unique(array_filter(array_map('intval', $companyIds))));

        $emptySummary = $this->emptyDowntimeSummary($now);
        if (empty($companyIds) || !Schema::hasTable('nas_downtime_logs')) {
            return [
                'companies' => array_fill_keys($companyIds, $emptySummary),
                'global' => $emptySummary,
            ];
        }

        // Ambil seluruh log 12 bulan terakhir (cukup ringan karena hanya event downtime)
        $cutoffYear = $now->copy()->subMonths(12)->startOfMonth();
        $logs = NasDowntimeLog::query()
            ->whereIn('company_id', $companyIds)
            ->where('started_at', '>=', $cutoffYear)
            ->orderByDesc('started_at')
            ->get();

        $byCompany = [];
        foreach ($companyIds as $cid) {
            $byCompany[$cid] = $this->summarizeCollection(
                $logs->where('company_id', $cid)->values(),
                $now,
                $companyNames
            );
        }

        $global = $this->summarizeCollection($logs->values(), $now, $companyNames);

        return [
            'companies' => $byCompany,
            'global' => $global,
        ];
    }

    /**
     * Query log downtime terfilter untuk endpoint /mitra-monitoring/downtime.
     */
    public function queryLogs(
        ?int $companyId = null,
        ?string $month = null,
        ?string $window = null,
        ?array $scopedCompanyIds = null,
        array $companyNames = [],
        ?Carbon $now = null
    ): array {
        $now = ($now ?: now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        if (!Schema::hasTable('nas_downtime_logs')) {
            return $this->emptyDowntimeSummary($now);
        }

        $q = NasDowntimeLog::query()->orderByDesc('started_at');
        if ($scopedCompanyIds !== null) {
            $q->whereIn('company_id', $scopedCompanyIds ?: [0]);
        }
        if ($companyId !== null && $companyId > 0) {
            $q->where('company_id', $companyId);
        }

        // Ambil semua log 12 bulan terakhir agar summary window & month chips tetap sinkron, lalu slice daftar sesuai filter
        $logsAll = (clone $q)->where('started_at', '>=', $now->copy()->subMonths(12)->startOfMonth())->get();

        $filtered = $logsAll->filter(function (NasDowntimeLog $log) use ($month, $window, $now) {
            if ($month && $month !== 'all' && $log->period_month !== $month) {
                return false;
            }
            if ($window && $window !== 'all') {
                $cutoff = match ($window) {
                    '1d' => $now->copy()->subDay(),
                    '3d' => $now->copy()->subDays(3),
                    '7d' => $now->copy()->subDays(7),
                    '30d' => $now->copy()->subDays(30),
                    default => null,
                };
                if ($cutoff && (!$log->started_at || $log->started_at->lt($cutoff))) {
                    return false;
                }
            }
            return true;
        })->values();

        $summary = $this->summarizeCollection($logsAll, $now, $companyNames);
        $summary['recent_events'] = $filtered->take(100)->map(
            fn (NasDowntimeLog $log) => $this->formatLogRow($log, $now, $companyNames)
        )->all();
        $summary['filtered_count'] = $filtered->count();
        $summary['filtered_duration_seconds'] = $filtered->sum(fn (NasDowntimeLog $l) => $l->resolveDurationSeconds($now));
        $summary['filtered_duration_label'] = NasDowntimeLog::formatDuration((int) $summary['filtered_duration_seconds']);

        return $summary;
    }

    /**
     * @param \Illuminate\Support\Collection<int, NasDowntimeLog> $logs
     * @param array<int, string> $companyNames
     */
    protected function summarizeCollection($logs, Carbon $now, array $companyNames): array
    {
        $cut1d = $now->copy()->subDay();
        $cut3d = $now->copy()->subDays(3);
        $cut7d = $now->copy()->subDays(7);
        $cut30d = $now->copy()->subDays(30);

        $windows = [
            '1d' => $this->initBucket(),
            '3d' => $this->initBucket(),
            '7d' => $this->initBucket(),
            '30d' => $this->initBucket(),
        ];
        $months = [];
        $ongoingCount = 0;

        foreach ($logs as $log) {
            if (!$log->is_resolved) {
                $ongoingCount++;
            }
            $dur = $log->resolveDurationSeconds($now);
            $isOffline = $log->downtime_type === 'offline';
            $started = $log->started_at ? $log->started_at->copy()->timezone('Asia/Jakarta') : null;

            if ($started) {
                if ($started->greaterThanOrEqualTo($cut1d)) {
                    $this->pushBucket($windows['1d'], $isOffline, $dur);
                }
                if ($started->greaterThanOrEqualTo($cut3d)) {
                    $this->pushBucket($windows['3d'], $isOffline, $dur);
                }
                if ($started->greaterThanOrEqualTo($cut7d)) {
                    $this->pushBucket($windows['7d'], $isOffline, $dur);
                }
                if ($started->greaterThanOrEqualTo($cut30d)) {
                    $this->pushBucket($windows['30d'], $isOffline, $dur);
                }
            }

            $pm = $log->period_month ?: ($started ? $started->format('Y-m') : $now->format('Y-m'));
            if (!isset($months[$pm])) {
                $months[$pm] = array_merge($this->initBucket(), [
                    'month_key' => $pm,
                    'month_label' => NasDowntimeLog::formatMonthLabel($pm),
                ]);
            }
            $this->pushBucket($months[$pm], $isOffline, $dur);
        }

        // Pastikan bulan aktif selalu muncul pada pilihan bulan
        $currYm = $now->format('Y-m');
        if (!isset($months[$currYm])) {
            $months[$currYm] = array_merge($this->initBucket(), [
                'month_key' => $currYm,
                'month_label' => NasDowntimeLog::formatMonthLabel($currYm),
            ]);
        }

        foreach ($windows as $k => $b) {
            $windows[$k]['duration_label'] = NasDowntimeLog::formatDuration($b['duration_seconds']);
        }

        krsort($months);
        $byMonth = array_values(array_map(function ($b) {
            $b['duration_label'] = NasDowntimeLog::formatDuration($b['duration_seconds']);
            return $b;
        }, $months));

        return [
            'ongoing_count' => $ongoingCount,
            'windows' => $windows,
            'by_month' => $byMonth,
            'recent_events' => $logs->take(30)->map(
                fn (NasDowntimeLog $l) => $this->formatLogRow($l, $now, $companyNames)
            )->all(),
        ];
    }

    protected function initBucket(): array
    {
        return [
            'count' => 0,
            'offline_count' => 0,
            'api_down_count' => 0,
            'duration_seconds' => 0,
            'duration_label' => '0 dtk',
        ];
    }

    protected function pushBucket(array &$bucket, bool $isOffline, int $durationSeconds): void
    {
        $bucket['count']++;
        if ($isOffline) {
            $bucket['offline_count']++;
        } else {
            $bucket['api_down_count']++;
        }
        $bucket['duration_seconds'] += max(0, $durationSeconds);
    }

    /**
     * @param array<int, string> $companyNames
     */
    protected function formatLogRow(NasDowntimeLog $log, Carbon $now, array $companyNames): array
    {
        $dur = $log->resolveDurationSeconds($now);
        $started = $log->started_at ? $log->started_at->copy()->timezone('Asia/Jakarta') : null;
        $ended = $log->ended_at ? $log->ended_at->copy()->timezone('Asia/Jakarta') : null;
        $pm = $log->period_month ?: ($started ? $started->format('Y-m') : $now->format('Y-m'));

        return [
            'id' => (int) $log->id,
            'company_id' => $log->company_id ? (int) $log->company_id : null,
            'company_name' => $companyNames[(int) $log->company_id] ?? ($log->company?->name ?? 'Perusahaan'),
            'nas_id' => (int) $log->nas_id,
            'router_name' => $log->router_name ?: ("NAS #{$log->nas_id}"),
            'downtime_type' => $log->downtime_type,
            'downtime_label' => $log->downtime_type === 'offline' ? 'Offline Total' : 'API Putus (RADIUS Aktif)',
            'started_at' => $started ? $started->toIso8601String() : null,
            'started_at_label' => $started ? $started->translatedFormat('d M Y H:i:s') . ' WIB' : '-',
            'ended_at' => $ended ? $ended->toIso8601String() : null,
            'ended_at_label' => $ended ? $ended->translatedFormat('d M Y H:i:s') . ' WIB' : 'Sedang Berlangsung',
            'duration_seconds' => $dur,
            'duration_label' => NasDowntimeLog::formatDuration($dur),
            'period_month' => $pm,
            'month_label' => NasDowntimeLog::formatMonthLabel($pm),
            'is_resolved' => (bool) $log->is_resolved,
            'last_error' => $log->last_error,
        ];
    }

    protected function emptyDowntimeSummary(Carbon $now): array
    {
        $currYm = $now->format('Y-m');
        return [
            'ongoing_count' => 0,
            'windows' => [
                '1d' => $this->initBucket(),
                '3d' => $this->initBucket(),
                '7d' => $this->initBucket(),
                '30d' => $this->initBucket(),
            ],
            'by_month' => [
                array_merge($this->initBucket(), [
                    'month_key' => $currYm,
                    'month_label' => NasDowntimeLog::formatMonthLabel($currYm),
                ]),
            ],
            'recent_events' => [],
        ];
    }
}
