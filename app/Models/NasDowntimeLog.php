<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasDowntimeLog extends Model
{
    protected $table = 'nas_downtime_logs';

    protected $fillable = [
        'company_id',
        'nas_id',
        'router_name',
        'downtime_type',
        'started_at',
        'ended_at',
        'duration_seconds',
        'period_month',
        'last_error',
        'is_resolved',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'duration_seconds' => 'integer',
        'is_resolved' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function resolveDurationSeconds(?Carbon $now = null): int
    {
        if ($this->is_resolved || $this->ended_at) {
            return max(0, (int) $this->duration_seconds);
        }

        if (!$this->started_at) {
            return max(0, (int) $this->duration_seconds);
        }

        $ref = $now ?: now('Asia/Jakarta');
        return max(0, (int) $this->started_at->diffInSeconds($ref, false));
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds === 0) {
            return '0 dtk';
        }
        if ($seconds < 60) {
            return "{$seconds} dtk";
        }
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $mins = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        $parts = [];
        if ($days > 0) {
            $parts[] = "{$days}h";
        }
        if ($hours > 0) {
            $parts[] = "{$hours}j";
        }
        if ($mins > 0) {
            $parts[] = "{$mins}m";
        }
        if ($days === 0 && $hours === 0 && $secs > 0) {
            $parts[] = "{$secs}d";
        }

        return implode(' ', $parts) ?: '0 dtk';
    }

    public static function formatMonthLabel(string $periodMonth): string
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
            return $periodMonth;
        }
        try {
            return Carbon::createFromFormat('Y-m', $periodMonth, 'Asia/Jakarta')
                ->locale('id')
                ->translatedFormat('F Y');
        } catch (\Throwable $e) {
            return $periodMonth;
        }
    }
}
