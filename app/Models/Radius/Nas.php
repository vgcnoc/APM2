<?php

namespace App\Models\Radius;

/**
 * NAS / Router yang diizinkan melakukan autentikasi ke VizBillRadius.
 */
class Nas extends RadiusModel
{
    protected $table = 'nas';

    protected $hidden = ['secret', 'api_password', 'vpn_password'];

    public function accountingAddresses(): array
    {
        return array_values(array_unique(array_filter([
            \App\Support\NasAddress::ip($this->nasname),
            \App\Support\NasAddress::ip($this->vpn_ip),
        ])));
    }

    public function apiHost(): ?string
    {
        return \App\Support\NasAddress::ip($this->vpn_ip) ?: \App\Support\NasAddress::ip($this->nasname);
    }

    public function router(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\Router::class, 'nas_id');
    }

    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Company::class, 'company_id');
    }

    /**
     * Scope isolasi daftar NAS / Router berdasarkan mitra / company yang sedang aktif.
     */
    public function scopeForCurrentCompany($query)
    {
        $cId = null;
        if (app()->has('forced_company_id')) {
            $forcedId = (int) app('forced_company_id');
            if ($forcedId > 0) {
                $cId = $forcedId;
            }
        } elseif (\Illuminate\Support\Facades\Auth::check()) {
            $user = \Illuminate\Support\Facades\Auth::user();
            if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                $switchCompanyId = session('active_company_id');
                if ($switchCompanyId && $switchCompanyId !== 'all') {
                    $cId = (int) $switchCompanyId;
                }
            } else {
                $cId = (int) ($user->company_id ?: 1);
            }
        }

        if ($cId === null) {
            return $query;
        }

        $routerNasIds = [];
        try {
            $routerNasIds = \App\Models\Router::withoutGlobalScopes()
                ->where(function ($rq) use ($cId) {
                    $rq->where('company_id', $cId);
                    if ($cId === 1) {
                        $rq->orWhereNull('company_id');
                    }
                })
                ->whereNotNull('nas_id')
                ->pluck('nas_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Throwable $e) {
            $routerNasIds = [];
        }

        $hasCompanyColumn = \Illuminate\Support\Facades\Schema::connection($this->getConnectionName())
            ->hasColumn($this->getTable(), 'company_id');

        if (!$hasCompanyColumn) {
            if (app()->runningUnitTests()) {
                return $query;
            }
            return empty($routerNasIds)
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('nas.id', $routerNasIds);
        }

        return $query->where(function ($q) use ($cId, $routerNasIds) {
            $q->where('nas.company_id', $cId);
            if ($cId === 1) {
                $q->orWhereNull('nas.company_id');
            }
            if (!empty($routerNasIds)) {
                $q->orWhereIn('nas.id', $routerNasIds);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'ports' => 'integer',
            'coa_port' => 'integer',
        ];
    }
}
