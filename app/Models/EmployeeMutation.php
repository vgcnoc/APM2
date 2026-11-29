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
        'old_base_salary' => 'float',
        'new_base_salary' => 'float',
        'salary_diff' => 'float',
        'sync_to_employee' => 'boolean',
        'approver_signed_at' => 'datetime',
        'employee_signed_at' => 'datetime',
    ];

    protected $appends = [
        'mutation_type_label',
        'is_area_changed',
        'is_salary_changed',
        'is_position_changed',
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

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getMutationTypeLabelAttribute(): string
    {
        return match ($this->mutation_type) {
            'area' => 'Mutasi Wilayah / Cabang',
            'salary' => 'Penyesuaian Gaji Pokok',
            'position' => 'Mutasi / Promosi Jabatan',
            'combined' => 'Mutasi Terpadu (Area, Jabatan & Gaji)',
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
}
