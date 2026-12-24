<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Models\Ont;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Survey;
use App\Models\Ticket;
use App\Models\TechnicianSchedule;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Voucher;
use App\Models\PgsTicket;
use App\Models\PgkTicket;
use App\Models\CbpRequest;
use App\Models\Reseller;
use App\Models\AffiliateCommission;
use App\Models\TargetMarketLog;
use App\Models\MaterialTransaction;
use App\Models\User;
use App\Models\WaLog;
use App\Models\AuditLog;
use App\Services\RadiusService;

class Customer extends Model
{
    use HasFactory, \App\Traits\HasDataScope, \App\Traits\BelongsToCompany;

    public const TERMINATED_STATUSES = ['terminated', 'canceled', 'berhenti'];
    public const OPEN_CBP_STATUSES = ['pending', 'assigned'];

    protected $fillable = [
        'company_id',
        'customer_code',
        'name',
        'email',
        'phone',
        'address',
        'user_id',
        'area',
        'identity_photo',
        'house_photo',
        'latitude',
        'longitude',
        'package_id',
        'billing_type',
        'billing_cycle',
        'billing_day',
        'prorata_formula',
        'isolate_mode',
        'isolate_days',
        'isolate_day',
        'isolate_time',
        'is_reseller',
        'status',
        'service_status',
        'portal_affiliate_enabled',
        'registration_date',
        'activation_date',
        'notes',
        'base_amount',
        'installation_fee',
        'psb_payment_status',
        'psb_paid_at',
        'psb_payment_method',
        'psb_received_by',
        'psb_income_id',
        'psb_notes',
        'sales_id',
        'referral_code',
        'wifi_ssid',
        'wifi_password',
        'is_migrated',
        'is_audited',
        'area_id',
        'tax_ppn',
        'tax_bhp',
        'tax_uso',
        'cancel_reason',
        'cancel_stage',
        'cancel_date',
        'suspend_start',
        'suspend_end',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'registration_date' => 'date:Y-m-d',
            'activation_date' => 'date:Y-m-d',
            'psb_paid_at' => 'datetime',
            'cancel_date' => 'date:Y-m-d',
            'suspend_start' => 'date:Y-m-d',
            'suspend_end' => 'date:Y-m-d',
            'is_reseller' => 'boolean',
            'is_audited' => 'boolean',
            'is_migrated' => 'boolean',
            'portal_affiliate_enabled' => 'boolean',
            'connection_disabled' => 'boolean',
            'connection_access_pending' => 'boolean',
            'connection_disable_state' => 'array',
            'billing_isolated_at' => 'datetime',
            'billing_manual_active_at' => 'datetime',
            'billing_isolation_pending' => 'boolean',
            'isolate_days' => 'integer',
            'isolate_day' => 'integer',
        ];
    }

    public static function hasPortalAffiliateColumn(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::hasColumn((new static())->getTable(), 'portal_affiliate_enabled');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function isPortalAffiliateEnabled(): bool
    {
        if (!array_key_exists('portal_affiliate_enabled', $this->attributes) || $this->attributes['portal_affiliate_enabled'] === null) {
            return true;
        }

        return (bool) $this->attributes['portal_affiliate_enabled'];
    }

    /**
     * Rumus prorata efektif pelanggan (custom pelanggan atau fallback default perusahaan).
     */
    public function effectiveProrataFormula(): string
    {
        $formula = trim((string) ($this->prorata_formula ?? ''));
        if (in_array($formula, ['exact_days', 'fixed_30', 'mid_month'], true)) {
            return $formula;
        }

        return (string) \App\Models\Setting::forCompany(
            $this->company_id ?: null,
            'prorata_formula',
            'exact_days'
        );
    }

    protected $appends = [
        'customer_id',
    ];

    protected $hidden = ['connection_disable_state'];

    public static bool $isPurging = false;
    public static bool $isMigrating = false;
    public static bool $migrationBypassRadius = true;
    public static bool $migrationBypassCommission = true;
    public static bool $migrationBypassWhatsapp = true;


    /**
     * Alias customer_id attribute returning customer_code for frontend compatibility
     */
    public function getCustomerIdAttribute(): ?string
    {
        return $this->customer_code;
    }

    /**
     * Resolves billing_type defaulting to the system setting if empty
     */
    public function getBillingTypeAttribute(?string $value): string
    {
        if (empty($value)) {
            return Setting::get('billing_type', 'prabayar');
        }
        return $value;
    }

    /**
     * Mutator untuk memastikan latitude valid desimal atau null jika kosong/tidak valid
     */
    public function setLatitudeAttribute($value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['latitude'] = null;
            return;
        }
        $clean = is_string($value) ? trim(str_replace(',', '.', $value)) : $value;
        $this->attributes['latitude'] = (is_numeric($clean) && $clean !== '') ? (string) $clean : null;
    }

    /**
     * Mutator untuk memastikan longitude valid desimal atau null jika kosong/tidak valid
     */
    public function setLongitudeAttribute($value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['longitude'] = null;
            return;
        }
        $clean = is_string($value) ? trim(str_replace(',', '.', $value)) : $value;
        $this->attributes['longitude'] = (is_numeric($clean) && $clean !== '') ? (string) $clean : null;
    }

    // ── Relationships ──────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Area tempat pelanggan berada
     */
    public function areaModel(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * Alias area untuk relasi ke Area
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * Alias areaRef untuk kompatibilitas WhatsApp Blast & Notifikasi
     */
    public function areaRef(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    /**
     * Paket internet yang diambil pelanggan
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'package_id');
    }

    /**
     * Sales / Marketing yang mendaftarkan pelanggan
     */
    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    /**
     * Petugas Booking (Sales / Karyawan pendaftar booking)
     */
    public function getBookingOfficerAttribute(): ?User
    {
        if ($this->relationLoaded('sales') && $this->sales) {
            return $this->sales;
        }

        if ($this->sales_id) {
            return User::find($this->sales_id);
        }

        return null;
    }

    /**
     * ONT yang terpasang di pelanggan (1:1 secara logika)
     */
    public function ont(): HasOne
    {
        return $this->hasOne(Ont::class)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'rusak');
            })
            ->latest('id');
    }

    public function onts(): HasMany
    {
        return $this->hasMany(Ont::class);
    }

    /**
     * Riwayat invoice pelanggan
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Riwayat pembayaran pelanggan
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Pencatatan kas masuk PSB di Buku Kas Umum
     */
    public function psbIncome(): BelongsTo
    {
        return $this->belongsTo(Income::class, 'psb_income_id');
    }

    /**
     * Admin/Teknisi penerima pembayaran PSB
     */
    public function psbReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'psb_received_by');
    }

    /**
     * Tiket gangguan pelanggan
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Riwayat survey lokasi pelanggan
     */
    public function surveys(): HasMany
    {
        return $this->hasMany(Survey::class)->whereNull('rolled_back_at');
    }

    /**
     * Arsip hasil survey yang dikembalikan untuk diisi ulang.
     */
    public function archivedSurveys(): HasMany
    {
        return $this->hasMany(Survey::class)->whereNotNull('rolled_back_at');
    }

    /**
     * Jadwal teknisi untuk pelanggan ini
     */
    public function technicianSchedules(): HasMany
    {
        return $this->hasMany(TechnicianSchedule::class);
    }

    /**
     * Data reseller (jika is_reseller = true)
     */
    public function reseller(): HasOne
    {
        return $this->hasOne(Reseller::class);
    }

    /**
     * Tiket Penanganan Sigap (PGS) untuk pelanggan ini
     */
    public function pgsTickets(): HasMany
    {
        return $this->hasMany(PgsTicket::class);
    }

    /**
     * Riwayat periode Stop Sementara (Cuti Berlangganan)
     */
    public function cutiPeriods(): HasMany
    {
        return $this->hasMany(CustomerCutiPeriod::class);
    }

    /**
     * Riwayat Permintaan CBP / Cabut Perangkat
     */
    public function cbpRequests(): HasMany
    {
        return $this->hasMany(CbpRequest::class);
    }

    /**
     * Permintaan CBP terbaru untuk pelanggan ini
     */
    public function latestCbpRequest(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CbpRequest::class)->latestOfMany();
    }

    /**
     * Catatan komisi pinalti / clawback fee booking jika berhenti < 4 bulan
     */
    public function clawbackCommission(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AffiliateCommission::class, 'customer_id')->where('type', 'clawback_booking');
    }

    /**
     * Catatan komisi pinalti / clawback fee survey jika berhenti < 4 bulan
     */
    public function clawbackSurveyCommission(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AffiliateCommission::class, 'customer_id')->where('type', 'clawback_survey');
    }

    /**
     * Catatan komisi pinalti / clawback komisi pasif bulanan jika berhenti < 4 bulan
     */
    public function clawbackMonthlyCommission(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AffiliateCommission::class, 'customer_id')->where('type', 'clawback_monthly');
    }

    public function pgkTickets(): HasMany
    {
        return $this->hasMany(PgkTicket::class);
    }

    public function socializationVisits(): HasMany
    {
        return $this->hasMany(CustomerSocializationVisit::class);
    }

    public function installedMaterials(): HasMany
    {
        return $this->hasMany(CustomerInstalledMaterial::class);
    }

    public function activeInstalledMaterials(): HasMany
    {
        return $this->hasMany(CustomerInstalledMaterial::class)->whereIn('status', ['installed', 'partially_replaced']);
    }

    public function materialDismantles(): HasMany
    {
        return $this->hasMany(CustomerMaterialDismantle::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function affiliateCommissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class, 'customer_id');
    }

    public function targetMarketLogs(): HasMany
    {
        return $this->hasMany(TargetMarketLog::class);
    }

    public function materialTransactions(): HasMany
    {
        return $this->hasMany(MaterialTransaction::class);
    }

    // ── Computed ───────────────────────────────────────────────

    /**
     * Hitung durasi masa aktif pelanggan
     */
    public function getActiveDurationAttribute(): array
    {
        $startDate = $this->activation_date 
            ? \Carbon\Carbon::parse($this->activation_date) 
            : ($this->registration_date ? \Carbon\Carbon::parse($this->registration_date) : ($this->created_at ? \Carbon\Carbon::parse($this->created_at) : now()));
        
        $endDate = $this->cancel_date ? \Carbon\Carbon::parse($this->cancel_date) : now();

        $diffInDays = max(1, (int) $startDate->diffInDays($endDate));
        $diffInMonths = (int) $startDate->diffInMonths($endDate);
        $remainingDays = $diffInDays % 30;

        if ($diffInMonths >= 12) {
            $years = floor($diffInMonths / 12);
            $months = $diffInMonths % 12;
            $text = "{$years} tahun " . ($months > 0 ? "{$months} bulan " : '') . ($remainingDays > 0 ? "{$remainingDays} hari" : '');
        } elseif ($diffInMonths > 0) {
            $text = "{$diffInMonths} bulan" . ($remainingDays > 0 ? " {$remainingDays} hari" : '');
        } else {
            $text = "{$diffInDays} hari";
        }

        return [
            'months' => $diffInMonths,
            'days' => $diffInDays,
            'text' => trim($text),
            'is_under_4_months' => $diffInMonths < 4,
            'start_date' => $startDate->format('d M Y'),
            'end_date' => $endDate->format('d M Y'),
        ];
    }

    /**
     * Informasi ONT & ODP yang terhubung
     */
    public function getNetworkInfoAttribute(): ?array
    {
        $ont = $this->ont;
        if (!$ont) return null;

        return [
            'ont_sn' => $ont->serial_number,
            'ont_status' => $ont->status,
            'rx_power' => $ont->rx_power,
            'odp' => $ont->odp?->name,
            'odc' => $ont->odp?->odc?->name,
            'olt' => $ont->odp?->odc?->olt?->name,
        ];
    }

    /**
     * Status label yang readable
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'booking' => 'Booking',
            'survey' => 'Proses Survey',
            'installing' => 'Proses Pemasangan',
            'active' => 'Aktif',
            'suspended' => $this->suspend_end ? 'Stop Sementara (Cuti)' : 'ISOLIR',
            'terminated' => 'Berhenti',
            default => $this->status,
        };
    }

    /**
     * Warna badge status
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'booking' => 'yellow',
            'survey' => 'blue',
            'installing' => 'indigo',
            'active' => 'green',
            'suspended' => $this->suspend_end ? 'amber' : 'orange',
            'terminated' => 'red',
            default => 'gray',
        };
    }

    // ── Scopes & Helpers Reseller / Hybrid ─────────────────────

    /**
     * Apakah pelanggan ini Khusus Reseller Voucher Murni (Tanpa Paket Internet)?
     */
    public function isPureReseller(): bool
    {
        return (bool) ($this->is_reseller && empty($this->package_id));
    }

    protected static function hasCbpRequestsTable(?string $connectionName = null): bool
    {
        $conn = DB::connection($connectionName);
        $pdo = $conn->getPdo();
        $key = $conn->getName() . ':' . ($pdo ? spl_object_id($pdo) : '0');
        static $cache = [];
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = \Illuminate\Support\Facades\Schema::connection($connectionName)->hasTable('cbp_requests');
        }
        return $cache[$key];
    }

    /**
     * Kecualikan pelanggan yang sedang dalam antrean pencabutan perangkat (CBP pending/assigned).
     */
    public function scopeWithoutOpenCbp($query)
    {
        if (!static::hasCbpRequestsTable($query->getModel()->getConnectionName())) {
            return $query;
        }

        return $query->whereDoesntHave('cbpRequests', function ($q) {
            $q->whereIn('status', self::OPEN_CBP_STATUSES);
        });
    }

    /**
     * Kecualikan pelanggan yang sudah berhenti permanen / dibatalkan / sedang progress pencabutan.
     */
    public function scopeExcludeTerminatedAndPencabutan($query)
    {
        return $query->whereNotIn('status', self::TERMINATED_STATUSES)
            ->where(function ($q) {
                $q->whereNull('service_status')
                  ->orWhere('service_status', '!=', 'berhenti');
            })
            ->withoutOpenCbp();
    }

    /**
     * Kecualikan pelanggan yang sedang dalam masa Stop Sementara (Cuti aktif).
     */
    public function scopeExcludeActiveCuti($query)
    {
        $today = now(config('billing.timezone', 'Asia/Jakarta'))->toDateString();
        return $query->where(function ($q) use ($today) {
            $q->where('status', '!=', 'suspended')
              ->orWhereNull('suspend_end')
              ->orWhereDate('suspend_end', '<', $today);
        });
    }

    /**
     * Scope untuk menyaring pelanggan yang memiliki layanan internet
     * (Pelanggan Internet Biasa MAUPUN Pelanggan Internet + Reseller Voucher),
     * dan mengecualikan Khusus Reseller Voucher Murni (tanpa paket internet).
     */
    public function scopeNotPureReseller($query)
    {
        return $query->where(function ($q) {
            $q->where('is_reseller', false)
              ->orWhereNull('is_reseller')
              ->orWhereNotNull('package_id');
        });
    }

    /**
     * Scope pelanggan aktif terhitung program afiliasi & marketing (aktivasi mulai Oktober 2026).
     */
    public function scopeActiveOct2026($query)
    {
        return $query->where('status', 'active')
            ->notPureReseller()
            ->where(function ($q) {
                $q->whereDate('activation_date', '>=', '2026-10-01')
                  ->orWhere(function ($sub) {
                      $sub->whereNull('activation_date')
                          ->whereDate('registration_date', '>=', '2026-10-01');
                  });
            });
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeBooking($query)
    {
        return $query->whereIn('status', ['booking', 'survey', 'installing', 'active']);
    }

    public function scopeSurvey($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('status', ['survey', 'installing', 'active'])
              ->orWhere(function ($sub) {
                  $sub->where('status', 'terminated')
                      ->where('cancel_stage', 'survey')
                      ->whereHas('surveys', fn($sq) => $sq->where('feasibility', 'not_feasible'));
              });
        });
    }

    public function scopeInstalled($query)
    {
        return $query->where('status', 'installing');
    }

    public function scopeSearch($query, ?string $search)
    {
        $term = trim((string) $search);
        if ($term === '') return $query;

        // Clean digits for smart phone matching
        $digits = preg_replace('/[^0-9]/', '', $term);
        $phoneSuffix = '';
        if (strlen($digits) >= 6) {
            $phoneSuffix = preg_replace('/^(62|0)/', '', $digits);
        }

        return $query->where(function ($q) use ($term, $digits, $phoneSuffix) {
            $q->where('name', 'like', "%{$term}%")
              ->orWhere('customer_code', 'like', "%{$term}%")
              ->orWhere('email', 'like', "%{$term}%")
              ->orWhere('address', 'like', "%{$term}%")
              ->orWhere('phone', 'like', "%{$term}%");

            // Smart phone number matching (stripping symbols +, -, space, etc.)
            if ($phoneSuffix !== '') {
                $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), '-', ''), ' ', ''), '.', '') LIKE ?", ["%{$phoneSuffix}%"]);
            } elseif ($digits !== '' && strlen($digits) >= 4) {
                $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), '-', ''), ' ', ''), '.', '') LIKE ?", ["%{$digits}%"]);
            }

            // Search by Area name
            $q->orWhere('area', 'like', "%{$term}%")
              ->orWhereHas('areaModel', fn ($aq) => $aq->where('name', 'like', "%{$term}%"));

            // Search by Package name
            $q->orWhereHas('package', fn ($pq) => $pq->where('name', 'like', "%{$term}%"));

            // Search by ONT info (PPPoE user, Hotspot user, ONT ID, serial number, IP, MAC)
            $q->orWhereHas('ont', function ($oq) use ($term) {
                $oq->where('pppoe_user', 'like', "%{$term}%")
                   ->orWhere('hotspot_user', 'like', "%{$term}%")
                   ->orWhere('ont_id', 'like', "%{$term}%")
                   ->orWhere('serial_number', 'like', "%{$term}%")
                   ->orWhere('ip_login', 'like', "%{$term}%")
                   ->orWhere('mac_address', 'like', "%{$term}%");
            });

            // Search by ODP name (assigned ONT ODP or Survey ODP)
            $q->orWhereHas('ont.odp', fn ($odpq) => $odpq->where('name', 'like', "%{$term}%"))
              ->orWhereHas('surveys.odp', fn ($sodpq) => $sodpq->where('name', 'like', "%{$term}%"));

            // Search by Affiliate referral_code or Referrer / Sales name
            $q->orWhere('referral_code', 'like', "%{$term}%")
              ->orWhereHas('sales', fn ($sq) => $sq->where('name', 'like', "%{$term}%"));
        });
    }

    // ── Auto-generate customer code & Area Sync ────────────────

    /**
     * Generate unique global customer code across all companies.
     * Mengabaikan CompanyScope karena customer_code memiliki Unique Constraint global pada tabel customers.
     */
    public static function generateNextCustomerCode(): string
    {
        $maxNum = (int) (static::withoutGlobalScopes()
            ->where('customer_code', 'like', 'CUS-%')
            ->selectRaw("MAX(CAST(SUBSTRING(customer_code, 5) AS UNSIGNED)) as max_num")
            ->value('max_num') ?? 0);

        $nextNumber = max($maxNum + 1, 1);
        $candidate = 'CUS-' . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);

        while (static::withoutGlobalScopes()->where('customer_code', $candidate)->exists()) {
            $nextNumber++;
            $candidate = 'CUS-' . str_pad($nextNumber, 6, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Tentukan apakah pelanggan benar-benar sedang dalam status isolir aktif saat ini.
     * Mencegah pelanggan berstatus 'active' salah dianggap terisolir akibat timestamp billing_isolated_at lama.
     */
    public function isCurrentlyIsolated(): bool
    {
        return (strtolower(trim((string) ($this->status ?? ''))) === 'suspended' && empty($this->suspend_end))
            || strtolower(trim((string) ($this->service_status ?? ''))) === 'isolir';
    }

    public function isOnActiveCuti(?\Carbon\CarbonInterface $now = null): bool
    {
        if (strtolower(trim((string) ($this->status ?? ''))) !== 'suspended' || empty($this->suspend_end)) {
            return false;
        }

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $localNow = ($now ? \Carbon\CarbonImmutable::instance($now) : now())->setTimezone($tz);
        $end = \Carbon\CarbonImmutable::parse(substr((string) $this->suspend_end, 0, 10), $tz)->endOfDay();

        return $end->gte($localNow);
    }

    public function hasScheduledCuti(?\Carbon\CarbonInterface $now = null): bool
    {
        if (strtolower(trim((string) ($this->status ?? ''))) !== 'active'
            || empty($this->suspend_start)
            || empty($this->suspend_end)) {
            return false;
        }

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $localToday = ($now ? \Carbon\CarbonImmutable::instance($now) : now())->setTimezone($tz)->startOfDay();
        $start = \Carbon\CarbonImmutable::parse(substr((string) $this->suspend_start, 0, 10), $tz)->startOfDay();
        $end = \Carbon\CarbonImmutable::parse(substr((string) $this->suspend_end, 0, 10), $tz)->startOfDay();

        return $start->gt($localToday) && $end->gte($start);
    }

    public function isInPencabutanOrTerminated(): bool
    {
        $status = strtolower(trim((string) ($this->status ?? '')));
        $serviceStatus = strtolower(trim((string) ($this->service_status ?? '')));

        if (in_array($status, self::TERMINATED_STATUSES, true) || $serviceStatus === 'berhenti') {
            return true;
        }

        if (!static::hasCbpRequestsTable($this->getConnectionName())) {
            return false;
        }

        return $this->cbpRequests()->whereIn('status', self::OPEN_CBP_STATUSES)->exists();
    }

    /**
     * Apakah pelanggan sudah menyelesaikan pencabutan (CBP completed)
     * dan BELUM memiliki perangkat baru / instalasi baru setelahnya.
     */
    public function hasCompletedDismantleWithoutNewEquipment(): bool
    {
        if (
            $this->ont()->exists()
            || $this->onts()->exists()
            || $this->activeInstalledMaterials()->exists()
        ) {
            return false;
        }

        if (!static::hasCbpRequestsTable($this->getConnectionName())) {
            return false;
        }

        $latestCompletedCbp = $this->cbpRequests()
            ->where('status', 'completed')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->first();

        if (!$latestCompletedCbp) {
            return false;
        }

        $completedAt = $latestCompletedCbp->completed_at ?? $latestCompletedCbp->updated_at ?? $latestCompletedCbp->created_at;

        if ($completedAt) {
            $hasNewerInstall = $this->technicianSchedules()
                ->where('type', 'installation')
                ->whereIn('status', ['completed', 'done'])
                ->where(function ($q) use ($completedAt) {
                    $q->where('created_at', '>', $completedAt)
                      ->orWhere('scheduled_date', '>', \Carbon\Carbon::parse($completedAt)->toDateString());
                })
                ->exists();

            if ($hasNewerInstall) {
                return false;
            }

            if (!empty($this->activation_date)) {
                try {
                    if (\Carbon\Carbon::parse($this->activation_date)->toDateString() > \Carbon\Carbon::parse($completedAt)->toDateString()) {
                        return false;
                    }
                } catch (\Throwable $e) {
                    // abaikan format tanggal tidak valid
                }
            }
        }

        return true;
    }

    /**
     * Apakah pelanggan masih memiliki perangkat fisik / instalasi yang perlu dicabut melalui tiket CBP.
     */
    public function needsDeviceDismantleCbp(): bool
    {
        $hasEquipmentHistoryOrCurrent = $this->ont()->exists()
            || $this->onts()->exists()
            || !empty($this->activation_date)
            || $this->activeInstalledMaterials()->exists()
            || $this->installedMaterials()->exists()
            || $this->technicianSchedules()->where('type', 'installation')->whereIn('status', ['completed', 'done'])->exists();

        if (!$hasEquipmentHistoryOrCurrent) {
            return false;
        }

        return !$this->hasCompletedDismantleWithoutNewEquipment();
    }

    /**
     * Bersihkan flag isolir/cuti sementara ketika pelanggan beralih ke status berhenti permanen.
     */
    public function clearTransientSuspensionFields(): void
    {
        $this->billing_isolated_at = null;
        $this->billing_manual_active_at = null;
        $this->billing_isolation_pending = false;
        $this->suspend_start = null;
        $this->suspend_end = null;
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer) {
            $normalizedStatus = strtolower(trim((string) ($customer->status ?? '')));
            $normalizedServiceStatus = strtolower(trim((string) ($customer->service_status ?? '')));

            if (in_array($normalizedStatus, self::TERMINATED_STATUSES, true) || $normalizedServiceStatus === 'berhenti') {
                $customer->clearTransientSuspensionFields();
            } elseif ($normalizedStatus === 'active' && $normalizedServiceStatus !== 'isolir') {
                // Jika status pelanggan aktif (bukan isolir), pastikan timestamp isolir dan cuti lama dibersihkan (kecuali jadwal cuti mendatang)
                if (!empty($customer->billing_isolated_at)) {
                    $customer->billing_isolated_at = null;
                }
                if (!$customer->hasScheduledCuti()) {
                    $customer->suspend_start = null;
                    $customer->suspend_end = null;
                }
            } elseif ($normalizedStatus === 'suspended' && !empty($customer->suspend_end)) {
                // Pelanggan Stop Sementara (Cuti) tidak boleh menyimpan flag isolir tunggakan
                $customer->billing_isolated_at = null;
            }

            // Sinkronisasi otomatis dua arah antara area_id dan area string
            if ($customer->isDirty('area_id') && !empty($customer->area_id)) {
                $areaName = \App\Models\Area::where('id', $customer->area_id)->value('name');
                if ($areaName) {
                    $customer->area = $areaName;
                }
            } elseif ($customer->isDirty('area') && !empty($customer->area)) {
                $trimmed = trim($customer->area);
                $areaModel = \App\Models\Area::findOrCreateFlexible($trimmed);
                $customer->area_id = $areaModel->id;
                $customer->area = $areaModel->name;
            } elseif (empty($customer->area_id) && !empty($customer->area)) {
                $trimmed = trim($customer->area);
                $areaModel = \App\Models\Area::findOrCreateFlexible($trimmed);
                $customer->area_id = $areaModel->id;
                $customer->area = $areaModel->name;
            } elseif (!empty($customer->area_id) && empty($customer->area)) {
                $areaName = \App\Models\Area::where('id', $customer->area_id)->value('name');
                if ($areaName) {
                    $customer->area = $areaName;
                }
            }
        });
        static::creating(function (Customer $customer) {
            if (static::$isMigrating) {
                $customer->is_migrated = true;
            }
            if (empty($customer->customer_code)) {
                $customer->customer_code = static::generateNextCustomerCode();
            }

            if (empty($customer->registration_date)) {
                $customer->registration_date = now()->toDateString();
            }
        });

        static::created(function (Customer $customer) {
            if ($customer->referral_code && !$customer->sales_id) {
                $aff = \App\Models\AffiliateProfile::where('referral_code', $customer->referral_code)->first();
                if ($aff) {
                    $customer->sales_id = $aff->user_id;
                    $customer->saveQuietly();
                }
            }

            // Seluruh insentif (Booking, Survey, Pasang) hanya dibentuk saat pelanggan selesai AKTIVASI
            if (false && !static::$isMigrating && !$customer->is_migrated && $customer->sales_id && !in_array($customer->service_status, ['gratis', 'free_home'])) {
                try {
                    \App\Services\AffiliateService::recordBookingCommission($customer);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Affiliate] Booking commission error: ' . $e->getMessage());
                }
            }
        });

        static::updated(function (Customer $customer) {
            $bypassCommission = static::$isMigrating && static::$migrationBypassCommission;

            // 1. Sinkronisasi Affiliate Booking Commission jika sales_id berubah
            if ($customer->status === 'active' && !$bypassCommission && \App\Services\AffiliateService::isOperationalFeeEligible($customer) && $customer->wasChanged('sales_id') && $customer->sales_id && !in_array($customer->service_status, ['gratis', 'free_home'])) {
                try {
                    \App\Services\AffiliateService::recordBookingCommission($customer);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Affiliate] Booking commission error: ' . $e->getMessage());
                }
            }

            // 1b. Sinkronisasi Otomatis Bonus Target Market jika status berubah ke active atau tanggal aktivasi/sales berubah
            $dateVal = $customer->activation_date ?: ($customer->registration_date ?: $customer->created_at);
            $isOct2026Eligible = !$customer->is_migrated || ($dateVal && \Carbon\Carbon::parse($dateVal)->startOfDay()->gte(\Carbon\Carbon::parse('2026-10-01')->startOfDay()));

            if ($customer->status === 'active' && !$bypassCommission && $isOct2026Eligible && ($customer->wasChanged('status') || $customer->wasChanged('activation_date') || $customer->wasChanged('sales_id') || $customer->wasChanged('area_id'))) {
                try {
                    \App\Services\TargetMarketService::processCustomerActivation($customer);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[TargetMarket Auto Hook] ' . $e->getMessage());
                }
            }

            if ($customer->wasChanged('status') && $customer->status !== 'active' && $customer->getOriginal('status') === 'active' && !$bypassCommission) {
                try {
                    \App\Services\TargetMarketService::handleCustomerDeactivation($customer);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[TargetMarket Deactivation Hook] ' . $e->getMessage());
                }
            }

            // 2. Sinkronisasi Menyeluruh Area ke ONT, Jadwal Teknisi, Survey, PGS, PGK, Transaksi Material, Reseller, & User
            if ($customer->wasChanged('area_id') || $customer->wasChanged('area')) {
                try {
                    $newAreaId = $customer->area_id;
                    $areaName = $customer->area;
                    if (!$newAreaId && $areaName) {
                        $newAreaId = \App\Models\Area::where('name', $areaName)->value('id');
                    }
                    if (!$areaName && $newAreaId) {
                        $areaName = \App\Models\Area::where('id', $newAreaId)->value('name');
                    }

                    if ($newAreaId) {
                        // 1. Perangkat ONT Pelanggan
                        if (\Illuminate\Support\Facades\Schema::hasColumn('onts', 'area_id')) {
                            \App\Models\Ont::where('customer_id', $customer->id)->update(['area_id' => $newAreaId]);
                        }
                        // 2. Jadwal Kerja Teknisi
                        if (\Illuminate\Support\Facades\Schema::hasColumn('technician_schedules', 'area_id')) {
                            \App\Models\TechnicianSchedule::where('customer_id', $customer->id)->update(['area_id' => $newAreaId]);
                        }
                        // 3. Data Survey Lokasi Pelanggan
                        if (\Illuminate\Support\Facades\Schema::hasColumn('surveys', 'area_id')) {
                            \App\Models\Survey::where('customer_id', $customer->id)->update(['area_id' => $newAreaId]);
                        }
                        // 4. Riwayat Transaksi Material & Surat Jalan Gudang
                        if (\Illuminate\Support\Facades\Schema::hasTable('material_transactions')) {
                            $mtUpdates = ['area_id' => $newAreaId];
                            if (\Illuminate\Support\Facades\Schema::hasColumn('material_transactions', 'area') && $areaName) {
                                $mtUpdates['area'] = $areaName;
                            }
                            \App\Models\MaterialTransaction::where(function ($q) use ($customer) {
                                $q->where('customer_id', $customer->id)
                                  ->orWhere(function ($sub) use ($customer) {
                                      $sub->where('source_type', 'instalasi')->where('source_id', $customer->id);
                                  });
                            })->update($mtUpdates);
                        }
                        // 5. Tiket PGS (Penanganan Sigap)
                        if (\Illuminate\Support\Facades\Schema::hasTable('pgs_tickets') && \Illuminate\Support\Facades\Schema::hasColumn('pgs_tickets', 'area_id')) {
                            \App\Models\PgsTicket::where('customer_id', $customer->id)->update(['area_id' => $newAreaId]);
                        }
                        // 6. Tiket PGK (Penanganan Gangguan Komplain)
                        if (\Illuminate\Support\Facades\Schema::hasTable('pgk_tickets') && \Illuminate\Support\Facades\Schema::hasColumn('pgk_tickets', 'area_id')) {
                            \App\Models\PgkTicket::where('customer_id', $customer->id)->update(['area_id' => $newAreaId]);
                        }
                        // 7. Akun Login Portal Client Pelanggan
                        if ($customer->user_id && \Illuminate\Support\Facades\Schema::hasColumn('users', 'area_id')) {
                            \App\Models\User::where('id', $customer->user_id)->update(['area_id' => $newAreaId]);
                        }
                        // 8. Reseller (jika pelanggan reseller)
                        if (\Illuminate\Support\Facades\Schema::hasTable('resellers') && \Illuminate\Support\Facades\Schema::hasColumn('resellers', 'area_id')) {
                            \App\Models\Reseller::where('customer_id', $customer->id)->update(['area_id' => $newAreaId]);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Customer::updated] Area cascading sync error: ' . $e->getMessage());
                }
            }

            // 3. Sinkronisasi Profil Akun Login Portal Pelanggan jika nama/email/telepon diedit (Requirement 4)
            if ($customer->wasChanged(['name', 'email', 'phone']) && $customer->user_id) {
                try {
                    $user = \App\Models\User::find($customer->user_id);
                    if ($user) {
                        $userUpdates = [];
                        if ($customer->wasChanged('name')) {
                            $userUpdates['name'] = mb_substr(trim((string) $customer->name) ?: ('Pelanggan #' . $customer->id), 0, 255);
                        }
                        if ($customer->wasChanged('email') && $customer->email) {
                            $userUpdates['email'] = $customer->email;
                        }
                        if ($customer->wasChanged('phone')) {
                            $sanitizedPhone = \App\Models\User::sanitizePhone($customer->phone);
                            if ($sanitizedPhone !== null) {
                                $userUpdates['phone'] = $sanitizedPhone;
                            }
                        }
                        if (!empty($userUpdates)) {
                            $user->update($userUpdates);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Customer::updated] User portal sync error: ' . $e->getMessage());
                }
            }

            // 4. Otomatis buat tiket Cabut Perangkat (CBP) jika status menjadi terminated / berhenti
            // HANYA jika pelanggan masih memiliki perangkat yang belum selesai dicabut
            if (($customer->wasChanged('status') && $customer->status === 'terminated') ||
                ($customer->wasChanged('service_status') && $customer->service_status === 'berhenti')) {

                if ($customer->needsDeviceDismantleCbp()) {
                    $hasCbp = \App\Models\CbpRequest::where('customer_id', $customer->id)
                        ->whereIn('status', ['pending', 'assigned'])
                        ->exists();
                    if (!$hasCbp) {
                        try {
                            \App\Models\CbpRequest::create([
                                'customer_id' => $customer->id,
                                'status' => 'pending',
                                'notes' => 'Otomatis dibuat saat status pelanggan diubah menjadi Terminated / Berhenti.',
                                'created_by' => auth()->id() ?? 1,
                            ]);
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('[CbpRequest] Auto-create CBP error: ' . $e->getMessage());
                        }
                    }
                }
            }

            // 5. Sinkronisasi RADIUS jika paket atau status layanan berubah
            if (!(static::$isMigrating && static::$migrationBypassRadius)
                && $customer->wasChanged(['package_id', 'service_status', 'status'])) {
                try {
                    if (class_exists(\App\Services\RadiusService::class)) {
                        $radius = app(\App\Services\RadiusService::class);
                        if ($radius && $radius->enabled()) {
                            $radius->syncCustomer($customer);
                            foreach (array_keys($radius->customerAccounts($customer)) as $username) {
                                $radius->disconnect($username);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Customer::updated] Radius sync error: ' . $e->getMessage());
                }
            }

            // 6. Otomatis Pinalti Stop Dini (< 4 Bulan) jika status menjadi terminated / canceled atau service_status berhenti
            if (($customer->wasChanged('status') && in_array($customer->status, ['terminated', 'canceled'])) ||
                ($customer->wasChanged('service_status') && $customer->service_status === 'berhenti')) {
                try {
                    $cancelDate = $customer->cancel_date ? $customer->cancel_date->toDateString() : now()->toDateString();
                    \App\Services\AffiliateService::handleEarlyTerminationPenalty($customer, $cancelDate);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Customer::updated] Early termination penalty error: ' . $e->getMessage());
                }
            }
        });

        static::deleting(function (Customer $customer) {
            static::$isPurging = true;
            try {
                \App\Services\TargetMarketService::handleCustomerDeactivation($customer);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[TargetMarket Delete Hook] ' . $e->getMessage());
            }
            try {
                $customer->purgeConnectedData();
            } finally {
                static::$isPurging = false;
            }
        });
    }

    /**
     * Hapus seluruh data dan perangkat yang terhubung dengan pelanggan secara cerdas dan bersih:
     * 1. Kembalikan semua perangkat ONT ke stok gudang (status: 'Belum Set/Baru Input'), bersihkan kredensial & foto instalasi
     * 2. Bebaskan port ODP yang sedang digunakan oleh ONT & perbarui status ODP
     * 3. Bebaskan port ODP yang sempat di-reservasi oleh riwayat survey & hapus foto survey dari storage
     * 4. Hapus user & putuskan koneksi aktif di VizBillRadius (PPPoE, Hotspot Gratis, Voucher)
     * 5. Hapus voucher hotspot gratis milik pelanggan
     * 6. Hapus riwayat pembayaran beserta foto bukti transfer dari storage
     * 7. Hapus seluruh invoice pelanggan
     * 8. Hapus tiket gangguan & jadwal teknisi
     * 9. Hapus tiket penanganan sigap (PGS) beserta material, permintaan material, pivot teknisi & foto dokumentasi
     * 10. Hapus tiket keluhan pelanggan (PGK) beserta material, permintaan material, pivot teknisi & foto dokumentasi
     * 11. Hapus permintaan cabut perangkat (CBP) beserta pivot teknisi & foto
     * 12. Kembalikan seluruh material terpasang dan transaksi material pelanggan ke stok gudang (Area & Global)
     * 13. Hapus data reseller & akun pengguna reseller (jika tipe reseller)
     * 14. Hapus komisi afiliasi & log target market & komisi insentif
     * 15. Hapus akun login portal pelanggan (User dengan role customer)
     * 16. Hapus foto identitas / KTP dari storage
     * 17. Hapus riwayat log pesan WhatsApp yang ditujukan ke pelanggan ini
     */
    public function purgeConnectedData(): void
    {
        $radius = app(\App\Services\RadiusService::class);

        // 1 & 2. Tangani semua ONT yang terhubung: kembalikan ke data ONT status 'Belum Set/Baru Input' (Gudang) (Requirement 3)
        try {
            $onts = Ont::where('customer_id', $this->id)->get();
            foreach ($onts as $ont) {
                // Bebaskan port ODP
                try {
                    if ($ont->odp_port_id) {
                        OdpPort::where('id', $ont->odp_port_id)->update([
                            'status' => 'available',
                            'description' => null,
                        ]);
                    } elseif ($ont->odp_id && $ont->port_number) {
                        OdpPort::where('odp_id', $ont->odp_id)
                            ->where('port_number', $ont->port_number)
                            ->update([
                                'status' => 'available',
                                'description' => null,
                            ]);
                    }

                    // Sinkronisasi counter used_ports pada ODP
                    if ($ont->odp_id && ($odp = Odp::find($ont->odp_id))) {
                        $usedPorts = OdpPort::where('odp_id', $odp->id)->where('status', 'used')->count();
                        $odpStatus = ($usedPorts >= $odp->total_ports) ? 'full' : 'active';
                        $odp->update([
                            'used_ports' => $usedPorts,
                            'status' => $odpStatus,
                        ]);
                    }
                } catch (\Throwable $e) {
                    Log::warning('[Customer::purgeConnectedData] Error releasing ODP port: ' . $e->getMessage());
                }

                // Hapus akun RADIUS PPPoE dan Hotspot dari VizBillRadius
                if ($radius && $radius->enabled()) {
                    $radius->guard(function ($rad) use ($ont) {
                        if ($ont->pppoe_user) {
                            $rad->removeUser($ont->pppoe_user);
                            $rad->disconnect($ont->pppoe_user);
                        }
                        if ($ont->hotspot_user) {
                            $rad->removeUser($ont->hotspot_user);
                            $rad->disconnect($ont->hotspot_user);
                        }
                    });
                }

                // Hapus file foto instalasi ONT dari storage
                $ontPhotos = ['photo_odp', 'photo_installation', 'photo_ont', 'photo_customer', 'photo_redaman'];
                foreach ($ontPhotos as $photoField) {
                    try {
                        if ($ont->{$photoField} && Storage::disk('public')->exists($ont->{$photoField})) {
                            Storage::disk('public')->delete($ont->{$photoField});
                        }
                    } catch (\Throwable $e) {
                        // ignore
                    }
                }

                // Kembalikan ONT ke status 'Belum Set/Baru Input' dan unassign dari pelanggan & ODP (Requirement 3)
                $sn = trim((string)$ont->serial_number);
                $isDummyOrNameOnly = !preg_match('/[0-9]/', $sn) || str_starts_with($sn, 'SN-') || strcasecmp($sn, trim((string)$this->name)) === 0;

                // Jika ONT hanya dummy/nama orang tanpa SN fisik nyata, hapus agar tidak menimbulkan ghost records
                if ($isDummyOrNameOnly) {
                    $ont->skipStockReturnOnDelete = true;
                    $ont->delete();
                } else {
                    $ont->update([
                        'customer_id' => null,
                        'status' => 'Belum Set/Baru Input', // Status Belum Set (Gudang)
                        'odp_id' => null,
                        'odp_port_id' => null,
                        'port_number' => null,
                        'rx_power' => null,
                        'tx_power' => null,
                        'pppoe_user' => null,
                        'pppoe_password' => null,
                        'hotspot_user' => null,
                        'hotspot_password' => null,
                        'vlan_id' => null,
                        'hotspot_vlan_id' => null,
                        'access_mode' => 'PPPOE',
                        'ip_login' => null,
                        'login_user' => null,
                        'login_password' => null,
                        'free_hotspot' => false,
                        'photo_odp' => null,
                        'photo_installation' => null,
                        'photo_ont' => null,
                        'photo_customer' => null,
                        'photo_redaman' => null,
                        'description' => 'Kembali ke data ONT dengan status Belum Set (Gudang) karena pelanggan ' . $this->name . ' (' . $this->customer_code . ') dihapus pada ' . now()->format('d/m/Y H:i'),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling ONTs: ' . $e->getMessage());
        }

        // 3. Tangani riwayat Survey & Port ODP yang di-reservasi
        try {
            $surveys = Survey::where('customer_id', $this->id)->get();
            foreach ($surveys as $survey) {
                if ($survey->odp_id && $survey->port_number) {
                    OdpPort::where('odp_id', $survey->odp_id)
                        ->where('port_number', $survey->port_number)
                        ->where('status', 'reserved')
                        ->update([
                            'status' => 'available',
                            'description' => null,
                        ]);
                }

                if (is_array($survey->photos)) {
                    foreach ($survey->photos as $photo) {
                        try {
                            if ($photo && Storage::disk('public')->exists($photo)) {
                                Storage::disk('public')->delete($photo);
                            }
                        } catch (\Throwable $e) {
                            // ignore
                        }
                    }
                }
                $survey->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling surveys: ' . $e->getMessage());
        }

        // 4. Tangani Voucher Hotspot
        try {
            $vouchers = Voucher::where('customer_id', $this->id)->get();
            foreach ($vouchers as $voucher) {
                if ($radius && $radius->enabled() && $voucher->username) {
                    $radius->guard(function ($rad) use ($voucher) {
                        $rad->removeUser($voucher->username);
                        $rad->disconnect($voucher->username);
                    });
                }
                $voucher->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling vouchers: ' . $e->getMessage());
        }

        // 5. Tangani Pembayaran & Bukti Transfer, Insentif, lalu Invoices (Termasuk Kasbon Reseller)
        try {
            $invoices = Invoice::where('customer_id', $this->id)->get();
            foreach ($invoices as $inv) {
                foreach ($inv->payments as $payment) {
                    \App\Models\Incentive::where('reference_id', 'payment_' . $payment->id)->delete();
                    try {
                        if ($payment->proof_image && Storage::disk('public')->exists($payment->proof_image)) {
                            Storage::disk('public')->delete($payment->proof_image);
                        }
                    } catch (\Throwable $e) {}
                    $payment->delete();
                }
            }

            $payments = Payment::where('customer_id', $this->id)->get();
            foreach ($payments as $payment) {
                \App\Models\Incentive::where('reference_id', 'payment_' . $payment->id)->delete();
                try {
                    if ($payment->proof_image && Storage::disk('public')->exists($payment->proof_image)) {
                        Storage::disk('public')->delete($payment->proof_image);
                    }
                } catch (\Throwable $e) {}
                $payment->delete();
            }

            $invoiceIds = $invoices->pluck('id');
            if ($invoiceIds->isNotEmpty()) {
                AffiliateCommission::whereIn('invoice_id', $invoiceIds)->delete();
            }
            Invoice::where('customer_id', $this->id)->delete();
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling invoices/payments: ' . $e->getMessage());
        }

        // 6. Tangani Tiket Gangguan & Jadwal Teknisi
        try {
            TechnicianSchedule::where('customer_id', $this->id)->delete();
            Ticket::where('customer_id', $this->id)->delete();
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling tickets: ' . $e->getMessage());
        }

        // 7. Tangani Tiket Penanganan Sigap (PGS)
        try {
            $pgsTickets = PgsTicket::where('customer_id', $this->id)->get();
            foreach ($pgsTickets as $pgs) {
                try {
                    if ($pgs->photo_before && Storage::disk('public')->exists($pgs->photo_before)) {
                        Storage::disk('public')->delete($pgs->photo_before);
                    }
                    if ($pgs->photo_after && Storage::disk('public')->exists($pgs->photo_after)) {
                        Storage::disk('public')->delete($pgs->photo_after);
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
                if (!in_array((string) $pgs->status, ['completed', 'closed'], true)) {
                    if ($pgs->prepared_ont_id) {
                        $prepOnt = Ont::find($pgs->prepared_ont_id);
                        if ($prepOnt) {
                            $prepOnt->update(['status' => 'Sudah Set', 'customer_id' => null]);
                        }
                    }
                    \App\Services\MaterialHandoverService::restoreDispatchedMaterials(
                        'pgs',
                        $pgs->id,
                        $pgs->area_id ?: $this->area_id,
                        $pgs->ticket_number
                    );
                }
                $pgs->technicians()->detach();
                $pgs->materials()->delete();
                $pgs->materialRequests()->delete();
                $pgs->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling PGS tickets: ' . $e->getMessage());
        }

        // 8. Tangani Tiket Keluhan (PGK)
        try {
            $pgkTickets = PgkTicket::where('customer_id', $this->id)->get();
            foreach ($pgkTickets as $pgk) {
                try {
                    if ($pgk->photo_before && Storage::disk('public')->exists($pgk->photo_before)) {
                        Storage::disk('public')->delete($pgk->photo_before);
                    }
                    if ($pgk->photo_after && Storage::disk('public')->exists($pgk->photo_after)) {
                        Storage::disk('public')->delete($pgk->photo_after);
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
                if (!in_array((string) $pgk->status, ['completed', 'closed'], true)) {
                    if ($pgk->prepared_ont_id) {
                        $prepOnt = Ont::find($pgk->prepared_ont_id);
                        if ($prepOnt) {
                            $prepOnt->update(['status' => 'Sudah Set', 'customer_id' => null]);
                        }
                    }
                    \App\Services\MaterialHandoverService::restoreDispatchedMaterials(
                        'pgk',
                        $pgk->id,
                        $pgk->area_id ?: $this->area_id,
                        $pgk->ticket_number
                    );
                }
                $pgk->technicians()->detach();
                $pgk->materials()->delete();
                $pgk->materialRequests()->delete();
                $pgk->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling PGK tickets: ' . $e->getMessage());
        }

        // 9. Tangani Permintaan CBP (Cabut Perangkat)
        try {
            $cbpRequests = CbpRequest::where('customer_id', $this->id)->get();
            foreach ($cbpRequests as $cbp) {
                try {
                    if ($cbp->photo && Storage::disk('public')->exists($cbp->photo)) {
                        Storage::disk('public')->delete($cbp->photo);
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
                $cbp->technicians()->detach();
                $cbp->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling CBP requests: ' . $e->getMessage());
        }

        // 10. Tangani Transaksi Material Pengeluaran (type: out) ke pelanggan ini & kembalikan stok ke gudang
        $restoredByMat = [];
        try {
            $restoredByMat = \App\Services\MaterialHandoverService::restoreDispatchedMaterials(
                'instalasi',
                $this->id,
                $this->area_id,
                $this->customer_code ?? ('CUST-' . $this->id)
            );
            if (\Illuminate\Support\Facades\Schema::hasTable('material_requests')) {
                DB::table('material_requests')->where('customer_id', $this->id)->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling material transactions: ' . $e->getMessage());
        }

        // 11. Tangani Material Terpasang (CustomerInstalledMaterial) HANYA jika non-migrasi dan belum dipulihkan dari transaksi OUT di atas
        try {
            $installedMaterials = CustomerInstalledMaterial::where('customer_id', $this->id)->get();
            foreach ($installedMaterials as $installed) {
                $matId = (int) $installed->material_id;
                $isMigrated = strtolower((string) ($installed->installation_source ?? '')) === 'migration';
                $alreadyRestored = !empty($restoredByMat[$matId]);

                if ($matId && (float) $installed->quantity > 0 && !$isMigrated && !$alreadyRestored) {
                    \App\Services\CustomerMaterialService::returnMaterialToWarehouse(
                        $matId,
                        (float) $installed->quantity,
                        $this->area_id,
                        $installed->unit
                    );
                }
                $installed->dismantles()->delete();
                $installed->skipStockReturnOnDelete = true;
                $installed->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error returning installed materials: ' . $e->getMessage());
        }

        // 12. Tangani Data Reseller & Seluruh Keuangan Reseller jika ada
        try {
            $resellers = Reseller::where('customer_id', $this->id)->get();
            foreach ($resellers as $reseller) {
                $reseller->delete(); // Otomatis memicu Reseller::deleting hook
            }

            // Cleanup ekstra cerdas: pastikan tidak ada mutasi saldo, request saldo, kasbon, atau voucher nyangkut
            ResellerTransaction::whereHas('reseller', fn($r) => $r->where('customer_id', $this->id))->delete();
            ResellerBalanceRequest::whereHas('reseller', fn($r) => $r->where('customer_id', $this->id))->delete();
            Voucher::where('customer_id', $this->id)->orWhereHas('reseller', fn($r) => $r->where('customer_id', $this->id))->delete();
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling reseller: ' . $e->getMessage());
        }

        // 13. Tangani Komisi Afiliasi, Insentif & Target Market
        try {
            AffiliateCommission::where('customer_id', $this->id)->delete();
            TargetMarketLog::where('customer_id', $this->id)->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('incentives')) {
                DB::table('incentives')
                    ->where('reference_id', 'like', "customer_{$this->id}%")
                    ->orWhere('reference_id', 'like', "%cust_{$this->id}%")
                    ->orWhere('reference_id', 'like', "%_{$this->customer_code}%")
                    ->orWhere('description', 'like', "%({$this->customer_code})%")
                    ->orWhere('description', 'like', "%: {$this->name}%")
                    ->delete();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('deductions')) {
                DB::table('deductions')
                    ->where('reference_id', 'like', "%cust_{$this->id}%")
                    ->orWhere('reference_id', 'like', "%_{$this->customer_code}%")
                    ->orWhere('description', 'like', "%({$this->customer_code})%")
                    ->orWhere('description', 'like', "%: {$this->name}%")
                    ->orWhere('description', 'like', "% {$this->name} (%")
                    ->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error handling affiliate/target market: ' . $e->getMessage());
        }

        // 14. Tangani Akun Login Portal Pelanggan (User)
        try {
            if ($this->user_id && ($user = User::find($this->user_id))) {
                if ($user->hasRole('customer') || $user->role === 'customer') {
                    $user->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error deleting customer user: ' . $e->getMessage());
        }

        // 15. Hapus Foto Identitas / KTP Pelanggan dari Storage
        try {
            if ($this->identity_photo && Storage::disk('public')->exists($this->identity_photo)) {
                Storage::disk('public')->delete($this->identity_photo);
            }
            if ($this->house_photo && Storage::disk('public')->exists($this->house_photo)) {
                Storage::disk('public')->delete($this->house_photo);
            }
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error deleting identity photo: ' . $e->getMessage());
        }

        // 16. Hapus Log WhatsApp Terkait Pelanggan
        try {
            WaLog::where('recipient_type', 'customer')->where('recipient_id', $this->id)->delete();
        } catch (\Throwable $e) {
            Log::warning('[Customer::purgeConnectedData] Error deleting WaLog: ' . $e->getMessage());
        }
    }

    /**
     * Relasi ke Dokumen Syarat & Ketentuan (Customer Agreements)
     */
    public function agreements()
    {
        return $this->hasMany(CustomerAgreement::class);
    }

    /**
     * Perjanjian terbaru pelanggan
     */
    public function latestAgreement()
    {
        return $this->hasOne(CustomerAgreement::class)->latestOfMany();
    }

}

