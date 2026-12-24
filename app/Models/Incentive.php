<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToCompany;

class Incentive extends Model
{
    use HasFactory, BelongsToCompany;

    protected $guarded = [];

    protected $casts = [
        'incentive_date' => 'date',
        'disbursed_at' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payroll()
    {
        return $this->belongsTo(Payroll::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    /**
     * Prefix reference_id insentif sistem yang TIDAK terkait pelanggan
     * (Target Market, Presensi, Tugas Luar, Reward Absensi Terbaik, Tim Khusus, Komisi Affiliate).
     */
    public const SYSTEM_REFERENCE_PREFIXES = [
        'target_market_',
        'attendance_',
        'FIELD_DUTY_',
        'ATT_',
        'SPECIAL_',
        'REWARD_',
        'aff_',
    ];

    /**
     * Apakah insentif ini insentif sistem yang wajib dilindungi dari pembersihan "tanpa pelanggan".
     */
    public static function isProtectedSystemIncentive(?string $referenceId, ?string $description = null): bool
    {
        $ref = (string) ($referenceId ?? '');
        foreach (self::SYSTEM_REFERENCE_PREFIXES as $prefix) {
            if (str_starts_with($ref, $prefix)) {
                return true;
            }
        }
        return str_contains((string) $description, '[Bonus Target Market]');
    }

    protected static function booted(): void
    {
        static::creating(function (Incentive $incentive) {
            if (empty($incentive->company_id) && !empty($incentive->user_id)) {
                $user = User::withoutGlobalScopes()->find($incentive->user_id);
                if ($user && $user->company_id) {
                    $incentive->company_id = (int) $user->company_id;
                }
            }
        });
    }
}
