<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToCompany;

class EmployeeMutation extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected $casts = [
        'effective_date' => 'date',
        'letter_date' => 'date',
        'old_allowed_areas' => 'array',
        'new_allowed_areas' => 'array',
        'work_days' => 'array',
        'off_days' => 'array',
        'old_base_salary' => 'float',
        'new_base_salary' => 'float',
        'salary_diff' => 'float',
        'old_user_is_active' => 'boolean',
        'new_user_is_active' => 'boolean',
        'sync_to_employee' => 'boolean',
        'sync_work_schedule' => 'boolean',
        'approver_signed_at' => 'datetime',
        'employee_signed_at' => 'datetime',
    ];

    protected $appends = [
        'mutation_type_label',
        'is_area_changed',
        'is_salary_changed',
        'is_position_changed',
        'is_role_changed',
        'is_shift_changed',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function oldArea()
    {
        return $this->belongsTo(Area::class, 'old_area_id');
    }

    public function newArea()
    {
        return $this->belongsTo(Area::class, 'new_area_id');
    }

    public function oldShift()
    {
        return $this->belongsTo(Shift::class, 'old_shift_id');
    }

    public function newShift()
    {
        return $this->belongsTo(Shift::class, 'new_shift_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getMutationTypeLabelAttribute(): string
    {
        return match ($this->mutation_type) {
            'area' => 'Mutasi Wilayah / Cabang',
            'salary' => 'Penyesuaian Gaji Pokok',
            'position' => 'Mutasi Jabatan & Role User',
            'role' => 'Perubahan Role & Akses Manajemen User',
            'schedule' => 'Perubahan Shift & Jadwal Kerja',
            'combined' => 'Mutasi Terpadu (Area, Jabatan, Jadwal & Gaji)',
            default => 'Mutasi & Penyesuaian Pegawai',
        };
    }

    public function getIsAreaChangedAttribute(): bool
    {
        if ((int) ($this->old_area_id ?? 0) !== (int) ($this->new_area_id ?? 0)) {
            return true;
        }
        $oldAllowed = is_array($this->old_allowed_areas) ? array_map('intval', $this->old_allowed_areas) : [];
        $newAllowed = is_array($this->new_allowed_areas) ? array_map('intval', $this->new_allowed_areas) : [];
        sort($oldAllowed);
        sort($newAllowed);
        return $oldAllowed !== $newAllowed;
    }

    public function getIsSalaryChangedAttribute(): bool
    {
        return round((float) $this->old_base_salary) !== round((float) $this->new_base_salary);
    }

    public function getIsPositionChangedAttribute(): bool
    {
        $posChanged = mb_strtolower(trim((string) $this->old_position)) !== mb_strtolower(trim((string) $this->new_position));
        $typeChanged = mb_strtolower(trim((string) $this->old_employee_type)) !== mb_strtolower(trim((string) $this->new_employee_type));
        return $posChanged || $typeChanged;
    }

    public function getIsRoleChangedAttribute(): bool
    {
        $oldR = mb_strtolower(trim((string) $this->old_user_role));
        $newR = mb_strtolower(trim((string) $this->new_user_role));
        if ($newR !== '' && $oldR !== $newR) {
            return true;
        }
        if ($this->old_user_is_active !== null && $this->new_user_is_active !== null && (bool) $this->old_user_is_active !== (bool) $this->new_user_is_active) {
            return true;
        }
        return false;
    }

    public function getIsShiftChangedAttribute(): bool
    {
        return (int) ($this->old_shift_id ?? 0) !== (int) ($this->new_shift_id ?? 0)
            || (!empty($this->new_shift_name) && $this->old_shift_name !== $this->new_shift_name);
    }
}
