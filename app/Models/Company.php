<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Company extends Model
{
    use HasFactory, SoftDeletes;

    public const MITRA_TYPES = [
        'mitra_reseller' => 'Mitra Reseller',
        'pop' => 'POP',
    ];

    protected $fillable = [
        'name',
        'code',
        'brand_name',
        'tagline',
        'logo_url',
        'favicon_url',
        'phone',
        'email',
        'address',
        'website',
        'invoice_kop_header',
        'invoice_footer_notes',
        'status',
        'max_customers',
        'allowed_modules',
        'is_holding',
        'mitra_type',
    ];

    public function resolveMitraType(): ?string
    {
        if ($this->is_holding) {
            return null;
        }
        $val = $this->mitra_type ?: $this->getOwnSetting('mitra_type');
        return array_key_exists((string) $val, self::MITRA_TYPES) ? (string) $val : null;
    }

    public function getMitraTypeLabel(): ?string
    {
        $type = $this->resolveMitraType();
        return $type ? (self::MITRA_TYPES[$type] ?? null) : null;
    }

    protected $casts = [
        'allowed_modules' => 'array',
        'is_holding' => 'boolean',
        'max_customers' => 'integer',
    ];

    /**
     * Normalisasi nama modul tersimpan (mendukung backward-compatibility seperti 'invoices' -> 'billing')
     */
    public function getAllowedModulesAttribute($value): ?array
    {
        if ($value === null) {
            return null;
        }
        $modules = is_string($value) ? json_decode($value, true) : $value;
        if (!is_array($modules)) {
            return [];
        }
        $normalized = [];
        foreach ($modules as $mod) {
            if ($mod === 'invoices') {
                $normalized[] = 'billing';
            } elseif ($mod === 'monitoring') {
                continue;
            } else {
                $normalized[] = $mod;
            }
        }
        return array_values(array_unique($normalized));
    }

    public function setAllowedModulesAttribute($value): void
    {
        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $mod) {
                if ($mod === 'invoices') {
                    $normalized[] = 'billing';
                } elseif ($mod === 'monitoring') {
                    continue;
                } else {
                    $normalized[] = $mod;
                }
            }
            $this->attributes['allowed_modules'] = json_encode(array_values(array_unique($normalized)));
        } else {
            $this->attributes['allowed_modules'] = $value;
        }
    }

    /**
     * Relasi ke company settings
     */
    public function settings(): HasMany
    {
        return $this->hasMany(CompanySetting::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Dapatkan instance Perusahaan Pusat (Holding)
     */
    public static function holding(): ?self
    {
        return Cache::remember('company_holding_record', 3600, function () {
            $isTest = app()->runningUnitTests() || config('app.env') === 'testing';
            if ($isTest && !\Illuminate\Support\Facades\Schema::hasTable('companies')) {
                return null;
            }
            $query = ($isTest && !\Illuminate\Support\Facades\Schema::hasColumn('companies', 'deleted_at'))
                ? self::withoutGlobalScope(\Illuminate\Database\Eloquent\SoftDeletingScope::class)
                : self::query();
            return (clone $query)->where('is_holding', true)->first() ?: (clone $query)->find(1);
        });
    }

    /**
     * Ambil Company secara aman (tahan terhadap schema minimal saat unit testing)
     */
    private static array $findSafeMemo = [];

    public static function clearFindSafeMemo(?int $companyId = null): void
    {
        if ($companyId === null) {
            self::$findSafeMemo = [];
        } else {
            unset(self::$findSafeMemo[$companyId]);
        }
    }

    public static function findSafe(?int $companyId): ?self
    {
        if (!$companyId) {
            return null;
        }
        if (app()->runningUnitTests() || config('app.env') === 'testing') {
            if (!\Illuminate\Support\Facades\Schema::hasTable('companies')) {
                return null;
            }
            if (!\Illuminate\Support\Facades\Schema::hasColumn('companies', 'deleted_at')) {
                return self::withoutGlobalScope(\Illuminate\Database\Eloquent\SoftDeletingScope::class)->find($companyId);
            }
            return self::find($companyId);
        }
        if (array_key_exists($companyId, self::$findSafeMemo)) {
            return self::$findSafeMemo[$companyId];
        }
        return self::$findSafeMemo[$companyId] = self::find($companyId);
    }

    /**
     * Ambil instance perusahaan milik user secara aman (tahan jika tabel companies belum ada di test).
     */
    public static function forUser(?User $user): ?self
    {
        if (!$user || empty($user->company_id)) {
            return null;
        }

        return self::findSafe((int) $user->company_id);
    }

    /**
     * Jalankan eksekusi query / fungsi dalam lingkup company tertentu secara terisolasi
     */
    public static function scoped(int $companyId, callable $callback)
    {
        $previous = app()->has('forced_company_id') ? app('forced_company_id') : null;
        app()->instance('forced_company_id', $companyId);
        try {
            return $callback();
        } finally {
            if ($previous !== null) {
                app()->instance('forced_company_id', $previous);
            } else {
                app()->forgetInstance('forced_company_id');
            }
        }
    }

    /**
     * Definisi saklar fitur granular per perusahaan mitra
     */
    public const FEATURE_KEYS = [
        'psb_survey_required',
        'psb_install_enabled',
        'fee_booking_enabled',
        'fee_survey_enabled',
        'fee_installation_enabled',
        'material_tracking_enabled',
        'ftth_required',
        'cbp_dismantle_enabled',
        'network_data_enabled',
        'radar_tikor_enabled',
        'dashboard_finance_enabled',
        'dashboard_vouchers_enabled',
        'dashboard_ftth_enabled',
        'dashboard_tickets_enabled',
        'dashboard_attendance_enabled',
        'affiliate_customer_booking_enabled',
        'mitra_self_manage_features',
    ];

    public static function featureDefinitions(): array
    {
        return [
            [
                'key' => 'psb_survey_required',
                'label' => 'Alur Wajib Survey Lokasi (PSB)',
                'desc' => 'Jika aktif, booking wajib disurvey dahulu sebelum dijadwalkan pasang teknisi. Matikan untuk alur teknisi sederhana tanpa survey.',
                'default' => true,
            ],
            [
                'key' => 'psb_install_enabled',
                'label' => 'Alur Pasang Teknisi (PSB)',
                'desc' => 'Jika aktif, pelanggan baru dapat dijadwalkan ke Teknisi sebelum aktivasi (otomatis mode sederhana bila Survey Lokasi dimatikan).',
                'default' => true,
            ],
            [
                'key' => 'fee_booking_enabled',
                'label' => 'Auto Fee Booking Sales / Karyawan',
                'desc' => 'Catat insentif fee booking otomatis saat pelanggan baru diaktifkan.',
                'default' => true,
            ],
            [
                'key' => 'fee_survey_enabled',
                'label' => 'Auto Fee Survey Teknisi',
                'desc' => 'Catat insentif fee survey teknisi otomatis saat pelanggan diaktifkan.',
                'default' => true,
            ],
            [
                'key' => 'fee_installation_enabled',
                'label' => 'Auto Fee Instalasi / Pasang Teknisi',
                'desc' => 'Catat insentif fee pasang teknisi otomatis saat pelanggan diaktifkan.',
                'default' => true,
            ],
            [
                'key' => 'material_tracking_enabled',
                'label' => 'Pemotongan & Pelacakan Material Gudang',
                'desc' => 'Wajib potong stok gudang saat pasang dan catat material terpasang pelanggan.',
                'default' => true,
            ],
            [
                'key' => 'ftth_required',
                'label' => 'Wajib Data Jaringan FTTH (ODP / ONT)',
                'desc' => 'Wajib pilih ODP, port, dan serial ONT saat instalasi/aktivasi (matikan untuk mitra non-FTTH/wireless).',
                'default' => true,
            ],
            [
                'key' => 'cbp_dismantle_enabled',
                'label' => 'Antrean Tarik Perangkat (CBP) saat Stop Permanen',
                'desc' => 'Jika dimatikan, Stop Permanen langsung menutup layanan tanpa membuat tiket CBP.',
                'default' => true,
            ],
            [
                'key' => 'network_data_enabled',
                'label' => 'Alur Data Jaringan (/network-data)',
                'desc' => 'Tampilkan menu & akses rekap Data Jaringan; matikan secara mandiri jika mitra sedang tidak membutuhkannya (butuh modul Data Jaringan).',
                'default' => true,
            ],
            [
                'key' => 'radar_tikor_enabled',
                'label' => 'Alur Radar Tikor & Peta Koordinat (/network-radar)',
                'desc' => 'Tampilkan menu & pemindaian Radar Tikor serta jarak rute lapangan; matikan jika mitra belum menggunakan tikor (butuh modul Radar Tikor).',
                'default' => true,
            ],
            [
                'key' => 'dashboard_finance_enabled',
                'label' => 'Dashboard: Kartu Jatuh Tempo & Ringkasan Billing',
                'desc' => 'Tampilkan kartu pelanggan jatuh tempo & shortcut tagihan pada Dashboard Utama mitra.',
                'default' => true,
            ],
            [
                'key' => 'dashboard_vouchers_enabled',
                'label' => 'Dashboard: Cek Cepat Voucher & Statistik Hotspot',
                'desc' => 'Tampilkan tab pengecekan cepat Voucher pada Dashboard Utama (membutuhkan modul Voucher).',
                'default' => true,
            ],
            [
                'key' => 'dashboard_tickets_enabled',
                'label' => 'Dashboard: Kartu Tiket Gangguan & Komplain',
                'desc' => 'Tampilkan statistik antrean tiket gangguan pada Dashboard Utama (membutuhkan modul Tiket).',
                'default' => true,
            ],
            [
                'key' => 'dashboard_ftth_enabled',
                'label' => 'Dashboard: Kartu Infrastruktur ODP / FTTH',
                'desc' => 'Tampilkan kartu jumlah ODP/OLT/ONT pada Dashboard Utama (membutuhkan modul Jaringan).',
                'default' => true,
            ],
            [
                'key' => 'dashboard_attendance_enabled',
                'label' => 'Dashboard: Widget Presensi & Evaluasi Absen',
                'desc' => 'Tampilkan widget presensi staf & evaluasi kedisiplinan pada Dashboard (membutuhkan modul Absensi).',
                'default' => true,
            ],
            [
                'key' => 'affiliate_customer_booking_enabled',
                'label' => 'Afiliasi & Booking Pelanggan dari Portal Pelanggan (/my)',
                'desc' => 'Izinkan pelanggan merekomendasikan pemasangan baru dan mendapat komisi di Portal Pelanggan (butuh modul Afiliasi & Portal Pelanggan).',
                'default' => true,
            ],
            [
                'key' => 'mitra_self_manage_features',
                'label' => 'Izinkan Admin Mitra Atur Alur Kerja & Tampilan Dashboard Sendiri',
                'desc' => 'Jika aktif, Admin Mitra dapat menyalakan/mematikan saklar alur kerja & widget dashboard di menu Manajemen Mitra.',
                'default' => true,
            ],
        ];
    }

    public static function resolveActiveCompany(): ?self
    {
        if (app()->has('forced_company_id')) {
            $forcedId = (int) app('forced_company_id');
            if ($forcedId > 0) {
                return self::findSafe($forcedId);
            }
        }

        $switchId = session('active_company_id');
        if ($switchId && $switchId !== 'all') {
            $company = self::findSafe((int) $switchId);
            if ($company) {
                return $company;
            }
        }

        if (auth()->check() && auth()->user()->company_id) {
            return self::findSafe((int) auth()->user()->company_id);
        }

        return self::holding();
    }

    /**
     * Ambil setting HANYA milik perusahaan ini (tanpa fallback ke global Holding)
     */
    public function getOwnSetting(string $key, $default = null)
    {
        if ((app()->runningUnitTests() || config('app.env') === 'testing') && !\Illuminate\Support\Facades\Schema::hasTable('company_settings')) {
            return $default;
        }

        $cacheKey = "company_own_setting_{$this->id}_{$key}";
        $sentinel = '__NULL_SETTING__';
        $val = Cache::remember($cacheKey, 3600, function () use ($key, $sentinel) {
            $record = $this->settings()->where('key', $key)->first();
            if ($record && $record->value !== null) {
                return $record->value;
            }
            return $sentinel;
        });

        return $val === $sentinel ? $default : $val;
    }

    /**
     * Ambil setting spesifik untuk perusahaan ini dengan fallback ke Holding/Global
     */
    public function getSetting(string $key, $default = null)
    {
        $own = $this->getOwnSetting($key, null);
        if ($own !== null) {
            return $own;
        }
        return Setting::get($key, $default);
    }

    /**
     * Simpan / Update setting untuk perusahaan ini
     */
    public function setSetting(string $key, $value): void
    {
        $this->settings()->updateOrInsert(
            ['company_id' => $this->id, 'key' => $key],
            ['value' => is_array($value) ? json_encode($value) : $value, 'updated_at' => now()]
        );
        Cache::forget("company_setting_{$this->id}_{$key}");
        Cache::forget("company_own_setting_{$this->id}_{$key}");
    }

    /**
     * Mode Rekening Bank Mitra: inherit_holding | custom | disabled
     */
    public function getBankMode(): string
    {
        $mode = $this->getOwnSetting('bank_mode');
        if (in_array($mode, ['inherit_holding', 'custom', 'disabled'], true)) {
            return $mode;
        }

        $rawBanks = $this->getOwnSetting('payment_banks');
        $decoded = $rawBanks ? json_decode((string) $rawBanks, true) : [];
        if (is_array($decoded) && !empty($decoded)) {
            return 'custom';
        }

        return 'inherit_holding';
    }

    /**
     * Daftar rekening bank efektif sesuai mode rekening (disabled -> [], custom -> own only, inherit_holding -> fallback Pusat)
     */
    public function getEffectivePaymentBanks(): array
    {
        $savedBanks = null;

        if (!$this->is_holding) {
            $bankMode = $this->getBankMode();
            if ($bankMode === 'disabled') {
                return [];
            }
            if ($bankMode === 'custom') {
                $decoded = json_decode((string) ($this->getOwnSetting('payment_banks', '[]') ?: '[]'), true);
                $savedBanks = is_array($decoded) ? $decoded : [];
            } else {
                $decoded = json_decode((string) ($this->getOwnSetting('payment_banks', '[]') ?: '[]'), true);
                if (is_array($decoded) && !empty($decoded)) {
                    $savedBanks = $decoded;
                }
            }
        } else {
            $decoded = json_decode((string) ($this->getOwnSetting('payment_banks', '[]') ?: '[]'), true);
            if (is_array($decoded) && !empty($decoded)) {
                $savedBanks = $decoded;
            }
        }

        if ($savedBanks === null) {
            $decodedGlobal = json_decode((string) Setting::get('payment_banks', '[]'), true);
            $savedBanks = is_array($decodedGlobal) ? $decodedGlobal : [];
        }

        return collect($savedBanks)
            ->filter(fn ($b) => is_array($b) && trim((string) ($b['account_number'] ?? '')) !== '')
            ->map(fn ($b) => [
                'bank_name' => trim((string) ($b['bank_name'] ?? 'Transfer Bank')),
                'account_number' => trim((string) ($b['account_number'] ?? '')),
                'account_name' => trim((string) ($b['account_name'] ?? '')),
            ])
            ->values()
            ->all();
    }

    /**
     * Apakah perusahaan mitra berstatus aktif dan boleh beroperasi.
     */
    public function isOperational(): bool
    {
        if ($this->is_holding) {
            return true;
        }
        return ($this->status ?: 'active') === 'active';
    }

    /**
     * Periksa apakah jumlah pelanggan aktif/terdaftar telah mencapai batas max_customers mitra.
     */
    public function hasReachedCustomerLimit(): bool
    {
        if ($this->is_holding || !$this->max_customers || $this->max_customers <= 0) {
            return false;
        }

        return Customer::withoutGlobalScopes()
            ->where('company_id', $this->id)
            ->whereNull('deleted_at')
            ->count() >= (int) $this->max_customers;
    }

    /**
     * Mode Payment Gateway Mitra: disabled | inherit_holding | custom
     */
    public function getPgMode(): string
    {
        if ($this->is_holding) {
            $globalProvider = (string) Setting::get('pg_provider', 'none');
            return ($globalProvider !== '' && $globalProvider !== 'none') ? 'custom' : 'disabled';
        }

        $mode = $this->getOwnSetting('pg_mode');
        if (in_array($mode, ['disabled', 'inherit_holding', 'custom'], true)) {
            return $mode;
        }

        $ownProvider = $this->getOwnSetting('pg_provider');
        if ($ownProvider === 'none') {
            return 'disabled';
        }
        if ($ownProvider && $ownProvider !== 'none') {
            return 'custom';
        }
        if ($this->getOwnSetting('midtrans_server_key') || $this->getOwnSetting('tripay_api_key')) {
            return 'custom';
        }

        return 'inherit_holding';
    }

    /**
     * Periksa apakah modul diizinkan untuk perusahaan ini
     */
    public function hasModule(string $module): bool
    {
        if ($this->is_holding) {
            return true;
        }

        if (empty($this->allowed_modules)) {
            // Default modul dasar jika belum diset khusus
            return in_array($module, ['billing', 'customers', 'tickets', 'customer_portal']);
        }

        return in_array($module, $this->allowed_modules);
    }

    /**
     * Evaluasi tunggal kelayakan akses perusahaan mitra (status aktif + izin modul).
     * Mengembalikan pesan penolakan jika diblokir, atau null jika diizinkan.
     */
    public static function resolveAccessDenialMessage(?User $user, ?self $company, ?string $module = null): ?string
    {
        if ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return null;
        }

        if (!$company || $company->is_holding) {
            return null;
        }

        if (!$company->isOperational()) {
            $statusLabel = $company->status === 'suspended' ? 'ditangguhkan (Suspend)' : 'dinonaktifkan';
            return "Akses perusahaan mitra ({$company->name}) sedang {$statusLabel}. Silakan hubungi Holding Pusat.";
        }

        if ($module !== null) {
            $candidates = array_values(array_filter(array_map('trim', explode('|', $module))));
            $hasAny = false;
            foreach ($candidates as $candidate) {
                if ($company->hasModule($candidate)) {
                    $hasAny = true;
                    break;
                }
            }
            if (!$hasAny) {
                return "Akses modul '{$module}' belum diaktifkan oleh Administrator Holding untuk perusahaan Anda.";
            }
        }

        return null;
    }

    /**
     * Periksa apakah fitur granular aktif untuk perusahaan ini
     */
    public function hasFeature(string $feature): bool
    {
        $raw = $this->getOwnSetting("feature_{$feature}");
        $explicitValue = $raw !== null ? filter_var($raw, FILTER_VALIDATE_BOOLEAN) : null;

        if ($this->is_holding) {
            return $explicitValue ?? true;
        }

        if (in_array($feature, ['psb_survey_required', 'psb_install_enabled'], true) && !$this->hasModule('customers')) {
            return false;
        }
        if ($feature === 'material_tracking_enabled' && !$this->hasModule('materials')) {
            return false;
        }
        if ($feature === 'ftth_required' && !$this->hasModule('network') && !$this->hasModule('network_data')) {
            return false;
        }
        if ($feature === 'dashboard_ftth_enabled' && !$this->hasModule('network') && !$this->hasModule('network_data') && !$this->hasModule('radar_tikor')) {
            return false;
        }
        if ($feature === 'network_data_enabled' && !$this->hasModule('network_data')) {
            return false;
        }
        if ($feature === 'radar_tikor_enabled' && !$this->hasModule('radar_tikor')) {
            return false;
        }
        if ($feature === 'dashboard_finance_enabled' && !$this->hasModule('billing')) {
            return false;
        }
        if ($feature === 'dashboard_vouchers_enabled' && !$this->hasModule('vouchers')) {
            return false;
        }
        if ($feature === 'dashboard_tickets_enabled' && !$this->hasModule('tickets')) {
            return false;
        }
        if ($feature === 'dashboard_attendance_enabled' && !$this->hasModule('attendance')) {
            return false;
        }
        if ($feature === 'affiliate_customer_booking_enabled' && (!$this->hasModule('affiliates') || !$this->hasModule('customer_portal'))) {
            return false;
        }

        return $explicitValue ?? true;
    }

    /**
     * Periksa apakah perusahaan aktif adalah Mitra dengan alur jaringan OLT/ODC/ODP fleksibel.
     */
    public static function isFlexibleNetworkFlow(?self $company = null): bool
    {
        $company = $company ?? static::resolveActiveCompany();
        return $company !== null && !$company->is_holding;
    }

    /**
     * Dapatkan map seluruh fitur granular beserta status efektifnya
     */
    public function getFeatures(): array
    {
        $result = [];
        foreach (self::FEATURE_KEYS as $key) {
            $result[$key] = $this->hasFeature($key);
        }
        return $result;
    }
}
