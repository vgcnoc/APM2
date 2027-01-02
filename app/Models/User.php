<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'company_id',
        'name',
        'email',
        'password',
        'role',
        'phone',
        'address',
        'area_id',
        'accessible_areas',
        'noc_preferences',
        'is_active',
        'is_on_duty',
        'base_salary',
        'incentive_rate',
        'booking_fee',
        'installation_fee',
        'bpjs_kesehatan',
        'bpjs_kesehatan_no',
        'bpjs_ketenagakerjaan',
        'bpjs_tk_no',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'last_latitude',
        'last_longitude',
        'last_location_name',
        'last_location_accuracy',
        'last_gps_updated_at',
        'last_seen_at',
        'is_gps_enabled',
    ];

    /**
     * Extract and clamp the primary phone number so multi-number strings do not exceed DB column width.
     */
    public static function sanitizePhone(?string $raw, int $maxLength = 20): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }

        $parts = preg_split('/[\r\n,;|\/&]+/', $raw) ?: [$raw];
        $chosen = '';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $hasPlus = str_starts_with($part, '+');
            $digits = preg_replace('/[^0-9]/', '', $part);
            if ($digits !== '') {
                $chosen = ($hasPlus ? '+' : '') . $digits;
                break;
            }
        }

        if ($chosen === '') {
            return null;
        }

        return substr($chosen, 0, max(1, $maxLength));
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_on_duty' => 'boolean',
            'accessible_areas' => 'array',
            'noc_preferences' => 'array',
            'bpjs_kesehatan' => 'boolean',
            'bpjs_ketenagakerjaan' => 'boolean',
            'last_latitude' => 'float',
            'last_longitude' => 'float',
            'last_location_accuracy' => 'float',
            'last_gps_updated_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'is_gps_enabled' => 'boolean',
        ];
    }

    protected $appends = [
        'job_position',
        'is_currently_online',
        'online_status',
    ];

    protected static ?array $empPosCache = null;
    protected static ?array $spatieFirstRoleCache = null;

    public const NOC_POLL_ALLOWED = [0, 5, 15, 30, 60];

    public function getNocPollSyncMeta(string $key, int $default = 15): array
    {
        $prefs = is_array($this->noc_preferences) ? $this->noc_preferences : [];
        $fallback = in_array($default, self::NOC_POLL_ALLOWED, true) ? $default : 15;
        $raw = $prefs[$key] ?? null;
        $pollSec = is_numeric($raw) && in_array((int) $raw, self::NOC_POLL_ALLOWED, true)
            ? (int) $raw
            : $fallback;
        $ver = (int) ($prefs["{$key}_ver"] ?? 0);

        return [
            'poll_sec' => $pollSec,
            'ver' => $ver,
        ];
    }

    public function getNocPollInterval(string $key, int $default = 15): int
    {
        return (int) $this->getNocPollSyncMeta($key, $default)['poll_sec'];
    }

    public function setNocPollInterval(string $key, int $value): array
    {
        $normalized = in_array($value, self::NOC_POLL_ALLOWED, true) ? $value : 15;
        $prefs = is_array($this->noc_preferences) ? $this->noc_preferences : [];
        $ver = ((int) ($prefs["{$key}_ver"] ?? 0)) + 1;
        $prefs[$key] = $normalized;
        $prefs["{$key}_ver"] = $ver;

        if (\Illuminate\Support\Facades\Schema::hasColumn($this->getTable(), 'noc_preferences')) {
            $this->noc_preferences = $prefs;
            $this->save();
        }

        return [
            'poll_sec' => $normalized,
            'ver' => $ver,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $u) {
            if ($u->phone !== null && strlen((string) $u->phone) > 20) {
                $u->phone = self::sanitizePhone((string) $u->phone, 20);
            }
            if ($u->name !== null && mb_strlen((string) $u->name) > 255) {
                $u->name = mb_substr((string) $u->name, 0, 255);
            }
        });

        $clearCaches = function (self $u) {
            self::$empPosCache = null;
            self::$spatieFirstRoleCache = null;
            try {
                \Illuminate\Support\Facades\Cache::forget('inertia_on_duty_officers');
                \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);
            } catch (\Throwable $e) {}
        };
        static::saved($clearCaches);
        static::deleted($clearCaches);
    }

    protected static function ensureJobPositionLookupLoaded(): void
    {
        if (self::$empPosCache === null) {
            self::$empPosCache = ['email' => [], 'phone' => [], 'name' => []];
            try {
                $rows = \Illuminate\Support\Facades\DB::table('employees')
                    ->whereNotNull('position')
                    ->where('position', '!=', '')
                    ->get(['email', 'phone', 'name', 'position']);
                foreach ($rows as $r) {
                    $pos = trim((string) $r->position);
                    if ($pos === '') continue;
                    if (!empty($r->email)) {
                        $k = mb_strtolower(trim((string) $r->email));
                        self::$empPosCache['email'][$k] ??= $pos;
                    }
                    if (!empty($r->phone)) {
                        $k = trim((string) $r->phone);
                        self::$empPosCache['phone'][$k] ??= $pos;
                    }
                    if (!empty($r->name)) {
                        $k = mb_strtolower(trim((string) $r->name));
                        self::$empPosCache['name'][$k] ??= $pos;
                    }
                }
            } catch (\Throwable $e) {}
        }

        if (self::$spatieFirstRoleCache === null) {
            self::$spatieFirstRoleCache = [];
            try {
                $roleRows = \Illuminate\Support\Facades\DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('model_has_roles.model_type', static::class)
                    ->get(['model_has_roles.model_id', 'roles.name']);
                foreach ($roleRows as $rr) {
                    self::$spatieFirstRoleCache[$rr->model_id] ??= $rr->name;
                }
            } catch (\Throwable $e) {}
        }
    }

    public function getIsCurrentlyOnlineAttribute(): bool
    {
        return $this->last_seen_at && $this->last_seen_at->gte(now()->subMinutes(5));
    }

    public function getOnlineStatusAttribute(): string
    {
        if ($this->last_seen_at && $this->last_seen_at->gte(now()->subMinutes(5))) {
            return 'online';
        }
        if ($this->last_seen_at && $this->last_seen_at->gte(now()->subMinutes(30))) {
            return 'idle';
        }
        return 'offline';
    }

    public function locationLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeLocationLog::class, 'user_id');
    }

    // ── Relationships ──────────────────────────────────────────

    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Employee::class, 'email', 'email');
    }

    /**
     * Dapatkan posisi/jabatan riil karyawan (dari Employee HR) atau Spatie role / role sistem
     */
    public function getJobPositionAttribute(): string
    {
        // 1. Cek dari relasi data Karyawan (HR) tanpa N+1 query
        if ($this->relationLoaded('employee') && $this->employee && !empty($this->employee->position)) {
            return trim($this->employee->position);
        }

        self::ensureJobPositionLookupLoaded();

        $pos = null;
        if (!empty($this->email)) {
            $pos = self::$empPosCache['email'][mb_strtolower(trim((string) $this->email))] ?? null;
        }
        if (!$pos && !empty($this->phone)) {
            $pos = self::$empPosCache['phone'][trim((string) $this->phone)] ?? null;
        }
        if (!$pos && !empty($this->name)) {
            $pos = self::$empPosCache['name'][mb_strtolower(trim((string) $this->name))] ?? null;
        }
        if (!empty($pos)) {
            return $pos;
        }

        // 2. Cek dari Spatie Roles tanpa N+1 query
        $spatieRole = $this->relationLoaded('roles')
            ? $this->roles->first()?->name
            : (self::$spatieFirstRoleCache[$this->id] ?? null);
        if ($spatieRole && !in_array(strtolower($spatieRole), ['cs', 'karyawan'])) {
            return ucwords(str_replace(['_', '-'], ' ', $spatieRole));
        }

        // 3. Cek dari kolom role bawaan jika bukan 'cs'
        if (!empty($this->role) && !in_array(strtolower($this->role), ['cs', 'karyawan'])) {
            return ucwords(str_replace(['_', '-'], ' ', $this->role));
        }

        if ($spatieRole) {
            return ucwords(str_replace(['_', '-'], ' ', $spatieRole));
        }

        return $this->role ? ucwords(str_replace(['_', '-'], ' ', $this->role)) : 'Karyawan';
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }

    public function area(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function affiliateProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AffiliateProfile::class);
    }

    public function affiliateCommissions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AffiliateCommission::class, 'affiliate_id');
    }

    public function getAccessibleAreaIds(): array
    {
        $areas = array_filter((array) ($this->accessible_areas ?? []));
        if ($this->area_id && !in_array($this->area_id, $areas)) {
            $areas[] = $this->area_id;
        }
        if (empty($areas)) {
            $emp = $this->relationLoaded('employee') ? $this->employee : $this->employee()->first();
            if ($emp && !empty($emp->area_id)) {
                $areas[] = $emp->area_id;
            }
        }
        return array_values(array_unique(array_map('intval', $areas)));
    }

    /**
     * Dapatkan level scope data pengguna: 'all' | 'area' | 'own'
     */
    public function getDataScope(string $module = 'customers_all'): string
    {
        return \App\Services\DataScopeService::getScopeLevel($this, $module);
    }

    public function isOwnDataOnly(string $module = 'customers_all'): bool
    {
        return $this->getDataScope($module) === 'own';
    }

    public function isAreaScoped(string $module = 'customers_all'): bool
    {
        return $this->getDataScope($module) === 'area';
    }

    public function isAllAreaScoped(string $module = 'customers_all'): bool
    {
        return $this->getDataScope($module) === 'all';
    }

    public function technicianSchedules(): HasMany
    {
        return $this->hasMany(TechnicianSchedule::class, 'technician_id');
    }

    public function surveys(): HasMany
    {
        return $this->hasMany(Survey::class, 'surveyor_id');
    }

    public function voucherProfiles()
    {
        return $this->belongsToMany(VoucherProfile::class, 'reseller_voucher_profiles', 'user_id', 'voucher_profile_id')
            ->select('voucher_profiles.*');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    // ── Helpers ────────────────────────────────────────────────

    public function isSuperAdmin(): bool
    {
        // Hanya pengguna di Perusahaan Pusat (Holding / company_id = 1) yang berstatus Super Admin Holding
        $companyId = (int) ($this->company_id ?: 1);
        if ($companyId !== 1) {
            return false;
        }

        return $this->hasRole(['admin', 'super admin', 'superadmin']) || in_array($this->role, ['admin', 'super admin', 'superadmin'], true);
    }

    public function isOwnerMitra(): bool
    {
        $companyId = (int) ($this->company_id ?: 1);
        if ($companyId === 1) {
            return false;
        }
        $roleLower = strtolower(trim((string) ($this->role ?? '')));
        if ($roleLower === 'owner mitra') {
            return true;
        }
        return method_exists($this, 'hasRole') && $this->hasRole('owner mitra');
    }

    public function isAdmin(): bool
    {
        return in_array(strtolower(trim((string) ($this->role ?? ''))), ['admin', 'owner mitra'], true);
    }

    /**
     * Apakah user diizinkan melihat nominal uang / finansial pada modul Data Pelanggan
     * (Potensi omset, tarif paket, total tagihan, tunggakan, biaya pasang, piutang, dll).
     * Dikendalikan melalui izin granular Role & Akses: `customers_field_nominal`.
     */
    public function canViewCustomerNominal(): bool
    {
        if (
            $this->isAdmin()
            || $this->isSuperAdmin()
            || (method_exists($this, 'hasAnyRole') && $this->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
        ) {
            return true;
        }

        return method_exists($this, 'can') && $this->can('customers_field_nominal');
    }

    public function isTeknisi(): bool
    {
        return in_array($this->role, ['teknisi', 'teknisi-2', 'teknisi tim serbu', 'tim serbu'], true) ||
               (method_exists($this, 'hasAnyRole') && $this->hasAnyRole(['teknisi', 'teknisi-2', 'teknisi tim serbu', 'tim serbu']));
    }

    public function isNoc(): bool
    {
        return $this->role === 'noc';
    }

    /**
     * Cek apakah user ini merupakan akun Toko atau Demo yang dibebaskan dari kewajiban Absensi & Penggajian (Payroll).
     */
    public function isExemptFromAttendanceAndPayroll(): bool
    {
        $exemptTokens = ['toko', 'demo', 'akun toko', 'akun demo'];
        $exemptEmails = ['toko@gmail.com', 'demo@gmail.com', 'toko@isp.local', 'demo@isp.local'];

        $role = mb_strtolower(trim((string) ($this->role ?? '')));
        $name = mb_strtolower(trim((string) ($this->name ?? '')));
        $email = mb_strtolower(trim((string) ($this->email ?? '')));

        if (in_array($role, $exemptTokens, true) || in_array($name, $exemptTokens, true) || in_array($email, $exemptEmails, true)) {
            return true;
        }

        if ($this->relationLoaded('roles')) {
            foreach ($this->roles as $r) {
                if (in_array(mb_strtolower(trim((string) $r->name)), $exemptTokens, true)) {
                    return true;
                }
            }
        } else {
            try {
                if ($this->hasAnyRole(['toko', 'demo'])) {
                    return true;
                }
            } catch (\Throwable $e) {}
        }

        return false;
    }

    /**
     * Scope untuk mengecualikan akun Toko dan Demo dari perhitungan Absensi & Penggajian (Payroll).
     */
    public function scopeExcludeTokoAndDemo($query)
    {
        return $query
            ->where(function ($q) {
                $q->whereNull('users.role')
                  ->orWhereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(users.role, '')))"), ['toko', 'demo', 'akun toko', 'akun demo']);
            })
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(users.name, '')))"), ['toko', 'demo', 'akun toko', 'akun demo'])
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(users.email, '')))"), ['toko@gmail.com', 'demo@gmail.com', 'toko@isp.local', 'demo@isp.local'])
            ->whereDoesntHave('roles', function ($rq) {
                $rq->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(name, '')))"), ['toko', 'demo', 'akun toko', 'akun demo']);
            });
    }

    /**
     * Scope untuk memastikan HANYA pengguna yang terdaftar di Data Karyawan (tabel employees)
     * dan masih aktif yang boleh masuk ke list penugasan teknisi/operasional/lapangan.
     * Nama di luar data karyawan sama sekali tidak boleh masuk ke list penugasan.
     */
    public function scopeActiveEmployeeOnly($query)
    {
        $portalOnlyRoles = ['customer', 'pelanggan', 'reseller', 'affiliate', 'mitra'];

        return $query
            ->where(function ($uq) {
                $uq->where('users.is_active', true)->orWhereNull('users.is_active');
            })
            // Harus terdaftar di data karyawan (Employee) aktif
            ->where(function ($sub) {
                $sub->whereHas('employee', function ($eq) {
                    $eq->where(function ($s) {
                        $s->where('status', '!=', 'resigned')->orWhereNull('status');
                    })->excludeTokoAndDemo();
                })
                ->orWhereExists(function ($ex) {
                    $ex->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('employees')
                        ->where(function ($s) {
                            $s->where('employees.status', '!=', 'resigned')->orWhereNull('employees.status');
                        })
                        ->where(function ($cq) {
                            $cq->whereColumn('employees.company_id', 'users.company_id')
                               ->orWhere(function ($cq2) {
                                   $cq2->whereNull('employees.company_id')
                                       ->where(function ($cq3) {
                                           $cq3->where('users.company_id', 1)->orWhereNull('users.company_id');
                                       });
                               });
                        })
                        ->where(function ($m) {
                            $m->whereColumn('employees.email', 'users.email')
                              ->orWhere(function ($m2) {
                                  $m2->whereNotNull('users.phone')
                                     ->where('users.phone', '!=', '')
                                     ->whereColumn('employees.phone', 'users.phone');
                              })
                              ->orWhere(function ($m3) {
                                  $m3->whereNotNull('users.name')
                                     ->where('users.name', '!=', '')
                                     ->whereRaw('LOWER(TRIM(employees.name)) = LOWER(TRIM(users.name))');
                              });
                        })
                        ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(employees.name, '')))"), ['toko', 'demo', 'akun toko', 'akun demo'])
                        ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(employees.position, '')))"), ['toko', 'demo', 'akun toko', 'akun demo'])
                        ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(employees.email, '')))"), ['toko@gmail.com', 'demo@gmail.com', 'toko@isp.local', 'demo@isp.local']);
                });
            })
            // Tolak akun Toko dan Demo
            ->excludeTokoAndDemo()
            // Tolak akun bertipe Customer, Reseller, atau Afiliasi murni.
            // Karyawan aktif yang merangkap role portal (mis. teknisi + customer) tetap diizinkan
            // selama memiliki peran karyawan/operasional non-portal.
            ->where(function ($q) use ($portalOnlyRoles) {
                $q->whereNull('users.role')
                  ->orWhereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(users.role, '')))"), $portalOnlyRoles);
            })
            ->where(function ($q) use ($portalOnlyRoles) {
                $q->whereDoesntHave('roles', function ($rq) use ($portalOnlyRoles) {
                    $rq->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(name, '')))"), $portalOnlyRoles);
                })->orWhereHas('roles', function ($rq) use ($portalOnlyRoles) {
                    $rq->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(name, '')))"), $portalOnlyRoles);
                });
            });
    }

    /**
     * Scope isolasi daftar user berdasarkan perusahaan/mitra yang sedang aktif.
     */
    public function scopeForCurrentCompany($query)
    {
        if (app()->has('forced_company_id')) {
            $forcedId = (int) app('forced_company_id');
            if ($forcedId > 0) {
                if ($forcedId === 1) {
                    return $query->where(function ($q) {
                        $q->where('users.company_id', 1)->orWhereNull('users.company_id');
                    });
                }
                return $query->where('users.company_id', $forcedId);
            }
        }

        if (\Illuminate\Support\Facades\Auth::check()) {
            $user = \Illuminate\Support\Facades\Auth::user();
            if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                $switchCompanyId = session('active_company_id');
                if ($switchCompanyId && $switchCompanyId !== 'all') {
                    $cId = (int) $switchCompanyId;
                    if ($cId === 1) {
                        return $query->where(function ($q) {
                            $q->where('users.company_id', 1)->orWhereNull('users.company_id');
                        });
                    }
                    return $query->where('users.company_id', $cId);
                }
                return $query->where(function ($q) {
                    $q->where('users.company_id', 1)->orWhereNull('users.company_id');
                });
            }

            $companyId = (int) ($user->company_id ?: 1);
            if ($companyId === 1) {
                return $query->where(function ($q) {
                    $q->where('users.company_id', 1)->orWhereNull('users.company_id');
                });
            }
            return $query->where('users.company_id', $companyId);
        }

        return $query;
    }

    /**
     * Alias resmi penugasan: hanya personil yang terdaftar di data karyawan aktif
     * serta otomatis terisolasi berdasarkan company / mitra yang sedang aktif.
     */
    public function scopeForAssignment($query)
    {
        return $this->scopeForCurrentCompany($this->scopeActiveEmployeeOnly($query));
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Customer::class, 'user_id');
    }

    public function reseller(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Reseller::class, 'user_id');
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    public function incentives(): HasMany
    {
        return $this->hasMany(Incentive::class);
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(Deduction::class);
    }
}
