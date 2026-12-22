<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use App\Traits\BelongsToCompany;

class Employee extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected $casts = [
        'join_date' => 'date',
        'resign_date' => 'date',
        'base_salary' => 'integer',
        'allowed_attendance_areas' => 'array',
        'attendance_required' => 'boolean',
    ];

    protected $appends = [
        'lama_bekerja',
        'tenure_level',
        'tenure_badge_label',
        'tenure_months',
        'is_resigned',
        'is_active',
        'allowed_attendance_area_ids',
        'allowed_attendance_areas_text',
    ];

    /**
     * Ambil array ID Area yang diizinkan untuk absensi reguler.
     * Prioritas:
     * 1. Kolom allowed_attendance_areas (jika diatur khusus)
     * 2. Kolom area_id penempatan utama karyawan
     * 3. Kosong (berarti belum dikunci, atau mengikuti aturan global)
     */
    public function getAllowedAttendanceAreaIds(): array
    {
        $allowed = [];
        if (!empty($this->allowed_attendance_areas) && is_array($this->allowed_attendance_areas)) {
            $allowed = array_values(array_unique(array_filter(array_map('intval', $this->allowed_attendance_areas))));
        }
        // Area penempatan utama karyawan selalu sah sebagai area presensi
        if (!empty($this->area_id) && !in_array((int) $this->area_id, $allowed, true)) {
            $allowed[] = (int) $this->area_id;
        }
        return $allowed;
    }

    public function getAllowedAttendanceAreaIdsAttribute(): array
    {
        return $this->getAllowedAttendanceAreaIds();
    }

    /**
     * Label teks deskriptif area yang diizinkan untuk absensi
     */
    public function getAllowedAttendanceAreasTextAttribute(): string
    {
        $ids = $this->getAllowedAttendanceAreaIds();
        if (empty($ids)) {
            return 'Bebas Semua Area';
        }
        // Reuse an already eager-loaded area for the common single-area case.
        // Keep the existing scoped query for multiple areas or an unloaded relation.
        if (count($ids) === 1 && $this->relationLoaded('area')) {
            $area = $this->getRelation('area');
            if ($area && (int) $area->id === (int) $ids[0]) {
                return (string) ($area->name ?? '');
            }
        }
        $names = Area::whereIn('id', $ids)->pluck('name')->toArray();
        return !empty($names) ? implode(', ', $names) : '-';
    }

    /**
     * Cek apakah karyawan berhak melakukan absensi di Area tertentu
     */
    public function canAttendInArea($areaId): bool
    {
        $allowed = $this->getAllowedAttendanceAreaIds();
        if (empty($allowed)) {
            return true;
        }
        return in_array((int) $areaId, $allowed, true);
    }

    public function getIsResignedAttribute(): bool
    {
        return $this->status === 'resigned';
    }

    public function getIsActiveAttribute(): bool
    {
        return $this->status === 'active' || empty($this->status);
    }

    /**
     * Hitung teks deskriptif lama bekerja (contoh: "2 Tahun 4 Bulan" atau "5 Bulan 12 Hari")
     * Jika karyawan sudah resign, hitung hingga tanggal resign (bukan tanggal hari ini).
     */
    public function getLamaBekerjaAttribute(): string
    {
        if (!$this->join_date) {
            return '-';
        }

        $join = Carbon::parse($this->join_date)->startOfDay();
        $endDate = ($this->status === 'resigned' && $this->resign_date)
            ? Carbon::parse($this->resign_date)->startOfDay()
            : Carbon::now()->startOfDay();

        if ($join->isAfter($endDate)) {
            return 'Belum Mulai';
        }

        $diff = $join->diff($endDate);
        $parts = [];
        if ($diff->y > 0) {
            $parts[] = $diff->y . ' Tahun';
        }
        if ($diff->m > 0) {
            $parts[] = $diff->m . ' Bulan';
        }
        if (empty($parts) || ($diff->y === 0 && $diff->m === 0)) {
            $parts[] = max(1, $diff->d) . ' Hari';
        }

        return implode(' ', $parts);
    }

    /**
     * Kategori level masa kerja:
     * - senior: > 3 Tahun
     * - middle: 1 - 3 Tahun
     * - junior: 3 Bulan - 1 Tahun
     * - new: < 3 Bulan
     * - unset: Belum diset tanggal gabung
     */
    public function getTenureLevelAttribute(): string
    {
        if (!$this->join_date) {
            return 'unset';
        }

        $join = Carbon::parse($this->join_date)->startOfDay();
        $now = Carbon::now()->startOfDay();

        if ($join->isAfter($now)) {
            return 'future';
        }

        $months = $join->diffInMonths($now);

        if ($months >= 36) {
            return 'senior';
        } elseif ($months >= 12) {
            return 'middle';
        } elseif ($months >= 3) {
            return 'junior';
        } else {
            return 'new';
        }
    }

    /**
     * Label teks badge masa kerja
     */
    public function getTenureBadgeLabelAttribute(): string
    {
        return match ($this->tenure_level) {
            'senior' => 'Senior',
            'middle' => 'Menengah',
            'junior' => 'Junior',
            'new' => 'Karyawan Baru',
            'future' => 'Akan Mulai',
            default => 'Belum Diset',
        };
    }

    /**
     * Hitung total bulan masa kerja untuk sorting/filter
     */
    public function getTenureMonthsAttribute(): int
    {
        if (!$this->join_date) {
            return 0;
        }

        $join = Carbon::parse($this->join_date)->startOfDay();
        $now = Carbon::now()->startOfDay();

        return $join->isFuture() ? 0 : (int) $join->diffInMonths($now);
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    public function schedules()
    {
        return $this->hasMany(WorkSchedule::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function specialTeamMembers()
    {
        return $this->hasMany(SpecialTeamMember::class);
    }

    public function specialTeams()
    {
        return $this->belongsToMany(SpecialTeam::class, 'special_team_members')
            ->withPivot('role', 'is_leader')
            ->withTimestamps();
    }

    public function leaves()
    {
        return $this->hasMany(AttendanceLeave::class);
    }

    public function mutations()
    {
        return $this->hasMany(EmployeeMutation::class);
    }

    /**
     * Cek apakah data karyawan ini merupakan akun Toko atau Demo yang dibebaskan dari kewajiban Absensi & Penggajian.
     */
    public function isExemptFromAttendanceAndPayroll(): bool
    {
        $exemptTokens = ['toko', 'demo', 'akun toko', 'akun demo'];
        $exemptEmails = ['toko@gmail.com', 'demo@gmail.com', 'toko@isp.local', 'demo@isp.local'];

        $name = mb_strtolower(trim((string) ($this->name ?? '')));
        $position = mb_strtolower(trim((string) ($this->position ?? '')));
        $email = mb_strtolower(trim((string) ($this->email ?? '')));

        if (
            in_array($name, $exemptTokens, true)
            || in_array($position, $exemptTokens, true)
            || in_array($email, $exemptEmails, true)
        ) {
            return true;
        }

        return false;
    }

    /**
     * Scope untuk mengecualikan akun Toko dan Demo dari daftar Absensi, Jadwal Kerja, dan Evaluasi Disiplin.
     */
    public function scopeExcludeTokoAndDemo($query)
    {
        return $query
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(employees.name, '')))"), ['toko', 'demo', 'akun toko', 'akun demo'])
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(employees.position, '')))"), ['toko', 'demo', 'akun toko', 'akun demo'])
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(employees.email, '')))"), ['toko@gmail.com', 'demo@gmail.com', 'toko@isp.local', 'demo@isp.local']);
    }

    /**
     * Scope untuk mengambil hanya karyawan aktif (bukan resigned/keluar dan bukan akun toko/demo).
     */
    public function scopeActiveOnly($query)
    {
        return $query->excludeTokoAndDemo()
            ->where(function ($q) {
                $q->where('status', '!=', 'resigned')->orWhereNull('status');
            });
    }
}


