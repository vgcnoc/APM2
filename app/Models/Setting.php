<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value'];

    /**
     * In-memory cache for settings during request lifecycle
     */
    protected static ?array $cachedSettings = null;

    /**
     * Get all settings as key-value array (cached)
     */
    public static function getAllSettings(): array
    {
        if (self::$cachedSettings !== null) {
            return self::$cachedSettings;
        }

        try {
            return self::$cachedSettings = Cache::remember('app_settings_all_dict', 3600, function () {
                try {
                    return self::query()->pluck('value', 'key')->toArray();
                } catch (\Throwable $e) {
                    return [];
                }
            });
        } catch (\Throwable $e) {
            try {
                return self::$cachedSettings = self::query()->pluck('value', 'key')->toArray();
            } catch (\Throwable $e2) {
                return [];
            }
        }
    }

    /**
     * Get a setting value by key
     */
    public static function get(string $key, $default = null)
    {
        $settings = self::getAllSettings();
        if (array_key_exists($key, $settings)) {
            return $settings[$key];
        }

        return $default;
    }

    /**
     * Set a setting value by key
     */
    public static function set(string $key, $value)
    {
        self::$cachedSettings = null;
        try {
            Cache::forget('app_settings_all_dict');
        } catch (\Throwable $e) {}

        return self::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }

    /**
     * Clear the cache
     */
    public static function clearCache(): void
    {
        self::$cachedSettings = null;
        try {
            Cache::forget('app_settings_all_dict');
        } catch (\Throwable $e) {}
    }

    /**
     * Resolve ID perusahaan target (eksplisit atau aktif dari session/user).
     */
    protected static function resolveTargetCompanyId(?int $companyId = null): int
    {
        if ($companyId && $companyId > 0) {
            return $companyId;
        }
        return \App\Models\Role::resolveActiveCompanyId();
    }

    /**
     * Ambil instance Company cabang/mitra (non-holding) bila target bukan Holding Pusat.
     */
    protected static function resolveBranchCompany(?int $companyId = null): ?Company
    {
        $targetId = self::resolveTargetCompanyId($companyId);
        if ($targetId <= 1) {
            return null;
        }
        $company = Company::findSafe($targetId);
        if (!$company || $company->is_holding) {
            return null;
        }
        return $company;
    }

    /**
     * Ambil setting untuk company tertentu (jatuh ke global Holding jika cabang belum mengatur sendiri).
     */
    public static function forCompany(?int $companyId, string $key, $default = null)
    {
        if ($branch = self::resolveBranchCompany($companyId)) {
            return $branch->getSetting($key, $default);
        }
        return static::get($key, $default);
    }

    /**
     * Ambil setting KHUSUS milik company tertentu tanpa fallback ke secret Holding.
     */
    public static function ownForCompany(?int $companyId, string $key, $default = null)
    {
        if ($branch = self::resolveBranchCompany($companyId)) {
            return $branch->getOwnSetting($key, $default);
        }
        return static::get($key, $default);
    }

    /**
     * Simpan setting untuk company tertentu (cabang -> company_settings, holding -> settings global).
     */
    public static function setForCompany(?int $companyId, string $key, $value)
    {
        if ($branch = self::resolveBranchCompany($companyId)) {
            $branch->setSetting($key, $value);
            try {
                Cache::forget("inertia_company_{$branch->id}");
            } catch (\Throwable $e) {}
            return null;
        }
        return static::set($key, $value);
    }

    /**
     * Helper setting untuk company yang sedang aktif saat ini.
     */
    public static function forActiveCompany(string $key, $default = null)
    {
        return static::forCompany(null, $key, $default);
    }

    /**
     * Helper setting sensitif KHUSUS milik company yang sedang aktif (tanpa fallback ke Holding).
     */
    public static function ownForActiveCompany(string $key, $default = null)
    {
        return static::ownForCompany(null, $key, $default);
    }

    /**
     * Helper simpan setting untuk company yang sedang aktif saat ini.
     */
    public static function setForActiveCompany(string $key, $value)
    {
        return static::setForCompany(null, $key, $value);
    }
}
