<?php

namespace App\Traits;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToCompany
{
    /**
     * Boot trait BelongsToCompany
     */
    protected static function bootBelongsToCompany(): void
    {
        // 1. Terapkan Global Scope isolasi otomatis
        static::addGlobalScope(new CompanyScope);

        // 2. Saat create data baru, otomatis pasang company_id yang sedang aktif
        static::creating(function ($model) {
            if ((app()->runningUnitTests() || config('app.env') === 'testing') && !\Illuminate\Support\Facades\Schema::hasColumn($model->getTable(), 'company_id')) {
                return;
            }
            if (empty($model->company_id)) {
                $forcedId = app()->has('forced_company_id') ? (int) app('forced_company_id') : 0;
                $activeId = session('active_company_id');
                if ($forcedId > 0) {
                    $model->company_id = $forcedId;
                } elseif ($activeId && $activeId !== 'all') {
                    $model->company_id = (int) $activeId;
                } elseif (Auth::check() && Auth::user()->company_id) {
                    $model->company_id = (int) Auth::user()->company_id;
                } else {
                    // Konteks tanpa sesi (cron/queue/CLI): turunkan company_id dari pemilik data
                    // agar insentif/potongan karyawan Mitra tidak salah tercatat ke Holding.
                    $model->company_id = static::resolveOwnerCompanyId($model) ?? 1; // Default Holding
                }
            }
        });
    }

    /**
     * Cari company_id dari relasi pemilik (user_id / employee_id) saat tidak ada sesi login.
     */
    protected static function resolveOwnerCompanyId($model): ?int
    {
        try {
            if (!empty($model->user_id) && !($model instanceof \App\Models\User)) {
                $cid = \App\Models\User::withoutGlobalScopes()->whereKey($model->user_id)->value('company_id');
                if ($cid) {
                    return (int) $cid;
                }
            }
            if (!empty($model->employee_id) && !($model instanceof \App\Models\Employee)) {
                $cid = \App\Models\Employee::withoutGlobalScopes()->whereKey($model->employee_id)->value('company_id');
                if ($cid) {
                    return (int) $cid;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan: fallback ke Holding
        }
        return null;
    }

    /**
     * Relasi ke Master Company
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

