<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Olt extends Model
{
    use HasFactory, \App\Traits\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'area_id',
        'name',
        'hostname',
        'ip_address',
        'brand',
        'model',
        'total_pon_ports',
        'pon_vlans',
        'location',
        'latitude',
        'longitude',
        'status',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'total_pon_ports' => 'integer',
            'pon_vlans' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Olt $olt) {
            // Lepas relasi ODC dan ODP direct agar penghapusan OLT tetap aman
            Odc::where('olt_id', $olt->id)->update(['olt_id' => null, 'pon_id' => null]);
            if (\Illuminate\Support\Facades\Schema::hasColumn('odps', 'olt_id')) {
                Odp::where('olt_id', $olt->id)->update(['olt_id' => null, 'pon_port' => null]);
            }
        });
    }

    // ── Relationships ──────────────────────────────────────────

    /**
     * OLT memiliki banyak ODC (1:N)
     */
    public function pons(): HasMany
    {
        return $this->hasMany(OltPon::class);
    }

    public function odcs(): HasMany
    {
        return $this->hasMany(Odc::class);
    }

    /**
     * ODP yang terhubung langsung ke OLT tanpa melalui ODC (alur fleksibel Mitra)
     */
    public function directOdps(): HasMany
    {
        return $this->hasMany(Odp::class, 'olt_id')->whereNull('odc_id');
    }

    /**
     * Area utama lama. Dipertahankan untuk kompatibilitas data jaringan lama.
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Seluruh area/wilayah layanan OLT.
     */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'area_olt')->orderBy('areas.name');
    }

    // ── Computed ───────────────────────────────────────────────

    /**
     * Hitung total ODP di bawah OLT ini (baik melalui ODC maupun langsung)
     */
    public function getTotalOdpsAttribute(): int
    {
        $viaOdc = $this->odcs->sum(fn ($odc) => $odc->odps->count());
        $direct = \Illuminate\Support\Facades\Schema::hasColumn('odps', 'olt_id')
            ? $this->directOdps()->count()
            : 0;
        return $viaOdc + $direct;
    }

    /**
     * Hitung total pelanggan aktif terhubung ke OLT ini
     */
    public function getTotalCustomersAttribute(): int
    {
        return Ont::whereHas('odp', function ($oq) {
                $oq->whereHas('odc', fn ($cq) => $cq->where('olt_id', $this->id));
                if (\Illuminate\Support\Facades\Schema::hasColumn('odps', 'olt_id')) {
                    $oq->orWhere('olt_id', $this->id);
                }
            })
            ->whereNotNull('customer_id')
            ->count();
    }
}
