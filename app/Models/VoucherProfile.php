<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToCompany;

class VoucherProfile extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'name',
        'price',
        'fee_admin',
        'fee_reseller',
        'fee_partner',
        'duration',
        'limit_rate',
        'shared_users',
        'is_customer_free',
        'is_public_hotspot',
        'require_kasbon',
        'description',
    ];

    protected $casts = [
        'is_customer_free' => 'boolean',
        'is_public_hotspot' => 'boolean',
        'require_kasbon' => 'boolean',
        'shared_users' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (VoucherProfile $profile) {
            if ($profile->is_customer_free || $profile->duration === 'Mengikuti Pelanggan') {
                $profile->shared_users = 1;
            }
        });
    }

    public function sessionLimit(): int
    {
        // Also enforce the single-session rule for legacy or directly imported free profiles.
        return $this->is_customer_free || $this->duration === 'Mengikuti Pelanggan'
            ? 1 : max(1, (int) $this->shared_users);
    }

    public static function isUnlimitedDuration(?string $duration): bool
    {
        if (!$duration) {
            return false;
        }

        $normalized = strtolower(trim($duration));
        return in_array($normalized, [
            'unlimited',
            'tanpa batas',
            'tanpa limit',
            'lifetime',
            'selamanya',
        ], true);
    }

    public function isUnlimited(): bool
    {
        return self::isUnlimitedDuration($this->duration);
    }

    /**
     * Scope profil hotspot berbayar yang boleh dijual oleh reseller (mengecualikan gratis & unlimited).
     */
    public function scopeResellerSellable($query)
    {
        return $query->where('voucher_profiles.is_customer_free', false)
            ->where('voucher_profiles.duration', '!=', 'Mengikuti Pelanggan')
            ->where('voucher_profiles.name', '!=', 'Hotspot Gratis Pelanggan')
            ->where('voucher_profiles.price', '>', 0);
    }

    /**
     * Scope profil berbayar yang diizinkan tampil di portal pembelian mandiri (/hotspot/beli).
     */
    public function scopePublicHotspotSellable($query)
    {
        return $query->resellerSellable()
            ->where('voucher_profiles.is_public_hotspot', true);
    }

    /**
     * Ambil daftar profil voucher yang boleh dijual oleh akun reseller:
     * - Mode Akses Dibatasi: jika reseller punya daftar profil terpilih di pivot reseller_voucher_profiles
     * - Mode Akses Penuh (Default): semua profil berbayar aktif
     */
    public static function allowedForResellerUser(?User $user)
    {
        if (!$user) {
            return collect();
        }

        $userCompanyId = (int) ($user->company_id ?: 1);

        if ($user->voucherProfiles()->exists()) {
            return $user->voucherProfiles()
                ->withoutGlobalScopes()
                ->where('voucher_profiles.company_id', $userCompanyId)
                ->resellerSellable()
                ->orderBy('voucher_profiles.price')
                ->orderBy('voucher_profiles.name')
                ->get();
        }

        $reseller = ($user->relationLoaded('reseller') ? $user->reseller : null)
            ?: Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
        if (!$reseller) {
            $customer = ($user->relationLoaded('customer') ? $user->customer : null)
                ?: Customer::withoutGlobalScopes()->where('user_id', $user->id)->first();
            if ($customer) {
                $reseller = Reseller::withoutGlobalScopes()->where('customer_id', $customer->id)->first();
            }
        }

        $fallbackIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($reseller?->allowed_voucher_profile_ids ?? [])),
            fn (int $id) => $id > 0
        )));
        if (!empty($fallbackIds)) {
            return static::withoutGlobalScopes()
                ->where('voucher_profiles.company_id', $userCompanyId)
                ->resellerSellable()
                ->whereIn('voucher_profiles.id', $fallbackIds)
                ->orderBy('price')
                ->orderBy('name')
                ->get();
        }

        // Jika akun adalah mitra binaan (downline) dari Master Biller, samakan dengan pembatasan profil voucher Master Biller
        if (!empty($reseller?->parent_id)) {
            $master = Reseller::withoutGlobalScopes()
                ->with(['user', 'customer.user'])
                ->find($reseller->parent_id);
            if ($master) {
                $masterProfileIds = $master->resolveRestrictedVoucherProfileIds();
                if (!empty($masterProfileIds)) {
                    return static::withoutGlobalScopes()
                        ->where('voucher_profiles.company_id', $userCompanyId)
                        ->resellerSellable()
                        ->whereIn('voucher_profiles.id', $masterProfileIds)
                        ->orderBy('price')
                        ->orderBy('name')
                        ->get();
                }
            }
        }

        return static::withoutGlobalScopes()
            ->where('voucher_profiles.company_id', $userCompanyId)
            ->resellerSellable()
            ->orderBy('price')
            ->orderBy('name')
            ->get();
    }

    /**
     * Cek apakah sebuah ID profil voucher boleh dijual oleh akun reseller tertentu.
     */
    public static function isAllowedForResellerUser(?User $user, int $profileId): bool
    {
        if (!$user || $profileId <= 0) {
            return false;
        }

        return static::allowedForResellerUser($user)->contains('id', $profileId);
    }

    protected $appends = [
        'reseller_buy_price',
        'reseller_margin',
    ];

    /**
     * Harga modal / beli reseller (Harga Jual - Reseller Margin).
     * Contoh: Harga Jual Rp 3.000, Margin Rp 1.000 -> Modal Rp 2.000.
     */
    public function getResellerBuyPriceAttribute(): float
    {
        $sellPrice = (float) $this->price;
        $margin = (float) ($this->fee_reseller ?? 0);
        return max(0, $sellPrice - $margin);
    }

    /**
     * Margin / keuntungan reseller per voucher.
     */
    public function getResellerMarginAttribute(): float
    {
        return (float) ($this->fee_reseller ?? 0);
    }

    public function vouchers()
    {
        return $this->hasMany(Voucher::class);
    }
}
