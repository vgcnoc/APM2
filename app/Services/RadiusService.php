<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Radius\RadCheck;
use App\Models\Radius\RadGroupCheck;
use App\Models\Radius\RadGroupReply;
use App\Models\Radius\RadReply;
use App\Models\Radius\RadUserGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Jembatan antara data aplikasi (paket, pelanggan, voucher) dan tabel VizBillRadius.
 *
 * Pemetaan:
 *  - InternetPackage  -> group "pkg_{id}"  (radgroupreply / radgroupcheck)
 *  - VoucherProfile   -> group "vcp_{id}"
 *  - Customer (ONT pppoe_user / hotspot_user) -> radcheck + radusergroup
 *  - Voucher          -> radcheck + radusergroup
 *  - Customer suspended -> group isolir
 */
class RadiusService
{
    // Status pelanggan yang boleh login (selain ini user dihapus dari RADIUS)
    public const LOGIN_STATUSES = ['active', 'suspended'];

    public function enabled(): bool
    {
        return (bool) config('radius.enabled');
    }

    /**
     * Jalankan callback hanya jika RADIUS aktif. Error dicatat ke log
     * agar operasi utama aplikasi tidak ikut gagal.
     */
    public function guard(callable $callback, mixed $default = null): mixed
    {
        if (Customer::$isMigrating && Customer::$migrationBypassRadius) {
            return $default;
        }
        if (!$this->enabled()) {
            return $default;
        }

        try {
            return $callback($this);
        } catch (\Throwable $e) {
            Log::error('[RADIUS] ' . $e->getMessage(), ['exception' => $e]);
            return $default;
        }
    }

    protected function db()
    {
        return DB::connection(config('radius.connection', 'radius'));
    }

    // â”€â”€ Nama Group â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function packageGroup(int $packageId): string
    {
        return config('radius.group_prefix.package', 'pkg_') . $packageId;
    }

    public function voucherGroup(int $profileId): string
    {
        return config('radius.group_prefix.voucher', 'vcp_') . $profileId;
    }

    public function isolirGroup(): string
    {
        return config('radius.isolir.group', 'isolir');
    }

    // â”€â”€ Group (Paket / Profil Voucher / Isolir) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    /**
     * Tulis ulang atribut sebuah group.
     *
     * @param array<string,string|int|null> $replies  atribut reply  (op :=)
     * @param array<string,string|int|null> $checks   atribut check  (op :=)
     */
    public function writeGroup(string $group, array $replies, array $checks = []): void
    {
        $this->db()->transaction(function () use ($group, $replies, $checks) {
            RadGroupReply::where('groupname', $group)->delete();
            RadGroupCheck::where('groupname', $group)->delete();

            foreach (array_filter($replies, fn ($v) => $v !== null && $v !== '') as $attr => $value) {
                RadGroupReply::create(['groupname' => $group, 'attribute' => $attr, 'op' => ':=', 'value' => (string) $value]);
            }
            foreach (array_filter($checks, fn ($v) => $v !== null && $v !== '') as $attr => $value) {
                RadGroupCheck::create(['groupname' => $group, 'attribute' => $attr, 'op' => ':=', 'value' => (string) $value]);
            }
        });
    }

    public function removeGroup(string $group): void
    {
        RadGroupReply::where('groupname', $group)->delete();
        RadGroupCheck::where('groupname', $group)->delete();
    }

    public function syncPackage(InternetPackage $package): void
    {
        $rateLimit = $package->rate_limit;
        if (!$rateLimit && $package->speed_mbps > 0) {
            $rateLimit = "{$package->speed_mbps}M/{$package->speed_mbps}M";
        }

        $shared = max(1, (int) ($package->shared_device ?? 1));

        $this->writeGroup($this->packageGroup($package->id), [
            'Mikrotik-Rate-Limit' => $rateLimit,
            'Mikrotik-Group' => $package->is_mikrotik_group_custom ? $package->mikrotik_group : null,
            'Mikrotik-Address-List' => $package->is_mikrotik_address_list_custom ? $package->mikrotik_address_list : null,
            'Acct-Interim-Interval' => config('radius.interim_interval', 60),
            'Port-Limit' => $shared,
        ], [
            'Simultaneous-Use' => $shared,
        ]);
    }

    public function syncVoucherProfile(VoucherProfile $profile): void
    {
        $sharedUsers = $profile->sessionLimit();
        $durationSeconds = self::parseDuration($profile->duration);

        // 1. Check Items (VizBillRadius Layer)
        $checks = [
            'Simultaneous-Use' => $sharedUsers,
        ];

        $isUnlimited = $profile->is_customer_free
            || $profile->duration === 'Mengikuti Pelanggan'
            || $profile->isUnlimited();

        if (!$isUnlimited && $durationSeconds > 0) {
            $checks['Max-All-Session'] = $durationSeconds;
        }

        // 2. Reply Items (MikroTik RouterOS & Hotspot Layer)
        $replies = [
            // Standard RFC 2865 attribute: MikroTik Hotspot uses Port-Limit as strict shared-users per login!
            'Port-Limit' => $sharedUsers,
            'Acct-Interim-Interval' => config('radius.interim_interval', 60),
        ];

        // Rate Limit (Upload/Download bandwidth queue)
        if (!empty($profile->limit_rate)) {
            $replies['Mikrotik-Rate-Limit'] = trim($profile->limit_rate);
        }

        // Session Timeout (Countdown timer on MikroTik Hotspot session)
        if (!$isUnlimited && $durationSeconds > 0) {
            $replies['Session-Timeout'] = $durationSeconds;
        }

        $this->writeGroup($this->voucherGroup($profile->id), $replies, $checks);
    }

    public function syncIsolirGroup(): void
    {
        $this->writeGroup($this->isolirGroup(), [
            'Mikrotik-Address-List' => config('radius.isolir.address_list'),
            'Mikrotik-Rate-Limit' => config('radius.isolir.rate_limit'),
            'Framed-Pool' => config('radius.isolir.pool'),
        ]);
    }

    // â”€â”€ User â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function upsertUser(string $username, string $password, string $group): void
    {
        $this->db()->transaction(function () use ($username, $password, $group) {
            RadCheck::where('username', $username)->delete();
            RadUserGroup::where('username', $username)->delete();

            RadCheck::create(['username' => $username, 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => $password]);
            RadUserGroup::create(['username' => $username, 'groupname' => $group, 'priority' => 1]);
        });
    }

    public function removeUser(?string $username): void
    {
        if (!$username) {
            return;
        }
        RadCheck::where('username', $username)->delete();
        RadReply::where('username', $username)->delete();
        RadUserGroup::where('username', $username)->delete();
    }

    public function blockUser(string $username): void
    {
        $this->db()->transaction(function () use ($username) {
            $this->removeUser($username);
            RadCheck::create(['username' => $username, 'attribute' => 'Auth-Type', 'op' => ':=', 'value' => 'Reject']);
        });
    }

    /**
     * Cek apakah pelanggan/ONT adalah paket Hotspot Berlangganan (Hotspot/Member), bukan PPPoE.
     */
    public function isHotspotPackageCustomer(Customer $customer, ?\App\Models\Ont $ont = null): bool
    {
        $ont = $ont ?? $customer->ont;
        return strtolower($customer->package?->access_mode ?? '') === 'hotspot'
            || str_contains(strtoupper($ont?->access_mode ?? ''), 'HOTSPOT')
            || strtoupper($ont?->access_mode ?? '') === 'MEMBER';
    }

    /**
     * Cek apakah hotspot_user bentrok (sama persis) dengan pppoe_user pada pelanggan PPPoE.
     */
    public function isFreeHotspotConflictingWithPppoe(?\App\Models\Ont $ont, bool $isHotspotPackage = false): bool
    {
        if ($isHotspotPackage || !$ont) {
            return false;
        }
        $pppoe = trim((string) ($ont->pppoe_user ?? ''));
        $hotspot = trim((string) ($ont->hotspot_user ?? ''));

        return $pppoe !== '' && $hotspot !== '' && strcasecmp($pppoe, $hotspot) === 0;
    }

    /**
     * Cek apakah username sedang digunakan sebagai akun PPPoE pelanggan pada tabel ONT.
     * Dipakai agar operasi hapus/rename voucher tidak pernah menghapus akun PPPoE pelanggan.
     */
    public function isActiveCustomerPppoeUsername(?string $username, ?int $ignoreOntId = null): bool
    {
        $username = strtolower(trim((string) $username));
        if ($username === '') {
            return false;
        }

        return \App\Models\Ont::withoutGlobalScopes()
            ->whereRaw('LOWER(TRIM(COALESCE(pppoe_user, ""))) = ?', [$username])
            ->when($ignoreOntId, fn ($q) => $q->where('id', '!=', $ignoreOntId))
            ->exists();
    }

    /**
     * Cek apakah username dipakai oleh akun PPPoE maupun Hotspot/Member pelanggan aktif di tabel ONT.
     */
    public function isActiveCustomerCredentialUsername(?string $username, ?int $ignoreOntId = null): bool
    {
        $username = strtolower(trim((string) $username));
        if ($username === '') {
            return false;
        }

        return \App\Models\Ont::withoutGlobalScopes()
            ->where(function ($q) use ($username) {
                $q->whereRaw('LOWER(TRIM(COALESCE(pppoe_user, ""))) = ?', [$username])
                  ->orWhereRaw('LOWER(TRIM(COALESCE(hotspot_user, ""))) = ?', [$username]);
            })
            ->when($ignoreOntId, fn ($q) => $q->where('id', '!=', $ignoreOntId))
            ->exists();
    }

    /**
     * Cek apakah username pada voucher menabrak kredensial pelanggan aktif (PPPoE atau Hotspot/Member paket bulanan)
     * sehingga aksi sync/disconnect/kick/hapus pada voucher tidak boleh menyentuh akun pelanggan di RADIUS.
     */
    public function isProtectedCustomerCredentialForVoucher(Voucher $voucher, ?string $overrideUsername = null): bool
    {
        $target = trim((string) ($overrideUsername ?? $voucher->username ?? $voucher->code ?? ''));
        if ($target === '') {
            return false;
        }

        if ($this->isActiveCustomerPppoeUsername($target)) {
            return true;
        }

        $isCustomerOntFreeVoucher = !empty($voucher->customer_id) || (bool) ($voucher->profile?->is_customer_free);
        if (!$isCustomerOntFreeVoucher && $this->isActiveCustomerCredentialUsername($target)) {
            return true;
        }

        return false;
    }

    /**
     * Pastikan grup VizBillRadius untuk profil voucher (vcp_{id}) sudah ada sebelum sinkronisasi voucher.
     */
    public function ensureVoucherProfileGroupSynced(VoucherProfile $profile): void
    {
        if (!$this->enabled()) {
            return;
        }
        $group = $this->voucherGroup($profile->id);
        if (RadGroupReply::where('groupname', $group)->doesntExist() || RadGroupCheck::where('groupname', $group)->doesntExist()) {
            $this->syncVoucherProfile($profile);
        }
    }

    /**
     * Cek detail bentrok username secara case-insensitive terhadap Voucher lain, ONT pelanggan (PPPoE/Hotspot), dan radcheck.
     * Mengembalikan pesan alasan penolakan jika sudah terpakai, atau null jika aman digunakan.
     */
    public function findUsernameCollisionDetail(
        string $username,
        ?int $ignoreVoucherId = null,
        ?int $ignoreOntId = null,
        ?string $ownVoucherUsername = null
    ): ?string {
        $username = trim($username);
        if ($username === '') {
            return 'Username / kode voucher tidak boleh kosong.';
        }

        $lower = strtolower($username);

        $existingVoucher = Voucher::withoutGlobalScopes()
            ->when($ignoreVoucherId, fn ($q) => $q->where('id', '!=', $ignoreVoucherId))
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(COALESCE(code, ""))) = ?', [$lower])
                  ->orWhereRaw('LOWER(TRIM(COALESCE(username, ""))) = ?', [$lower]);
            })
            ->first(['id', 'code', 'username']);

        if ($existingVoucher) {
            return "Username/Kode '{$username}' sudah digunakan oleh voucher lain ({$existingVoucher->code}). Silakan gunakan username lain.";
        }

        $existingOnt = \App\Models\Ont::withoutGlobalScopes()
            ->with('customer:id,name,customer_code')
            ->when($ignoreOntId, fn ($q) => $q->where('id', '!=', $ignoreOntId))
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(COALESCE(pppoe_user, ""))) = ?', [$lower])
                  ->orWhereRaw('LOWER(TRIM(COALESCE(hotspot_user, ""))) = ?', [$lower]);
            })
            ->first(['id', 'customer_id', 'pppoe_user', 'hotspot_user']);

        if ($existingOnt) {
            $custLabel = $existingOnt->customer
                ? "{$existingOnt->customer->name} ({$existingOnt->customer->customer_code})"
                : 'pelanggan aktif';
            return "Username/Kode '{$username}' sudah terpakai sebagai akun PPPoE/Hotspot {$custLabel}. Sistem menolak duplikasi agar koneksi pelanggan tidak terganggu.";
        }

        $isSameOwnUsername = $ownVoucherUsername !== null && strtolower(trim($ownVoucherUsername)) === $lower;
        if (!$isSameOwnUsername) {
            try {
                if ($this->enabled() && RadCheck::whereRaw('LOWER(TRIM(username)) = ?', [$lower])->exists()) {
                    return "Username/Kode '{$username}' sudah terdaftar di sistem RADIUS (radcheck). Silakan gunakan username lain.";
                }
            } catch (\Throwable $e) {
                // Abaikan jika koneksi RADIUS tidak tersedia saat testing/dev
            }
        }

        return null;
    }

    /**
     * Cek apakah username/kode sudah dipakai oleh voucher lain, ONT pelanggan (PPPoE/Hotspot), atau radcheck.
     */
    public function isUsernameTakenAcrossSystem(
        string $username,
        ?int $ignoreVoucherId = null,
        ?int $ignoreOntId = null,
        ?string $ownVoucherUsername = null
    ): bool {
        return $this->findUsernameCollisionDetail($username, $ignoreVoucherId, $ignoreOntId, $ownVoucherUsername) !== null;
    }

    /**
     * Pastikan profil Voucher "Hotspot Gratis Pelanggan" dan grup VizBillRadius-nya selalu ada.
     */
    public function ensureCustomerFreeProfile(): VoucherProfile
    {
        $hasCompanyCol = \Illuminate\Support\Facades\Schema::hasColumn('voucher_profiles', 'company_id');
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $query = VoucherProfile::withoutGlobalScopes()->where('is_customer_free', true);
        if ($hasCompanyCol) {
            $query->where('company_id', $companyId);
        }
        $freeProfile = $query->first();
        if (!$freeProfile) {
            $attrs = [
                'name' => 'Hotspot Gratis Pelanggan',
                'price' => 0,
                'fee_admin' => 0,
                'fee_reseller' => 0,
                'fee_partner' => 0,
                'duration' => 'Mengikuti Pelanggan',
                'limit_rate' => '5M/5M',
                'shared_users' => 1,
                'description' => 'Voucher khusus gratis 1 user hotspot saat aktivasi pelanggan (masa aktif mengikuti data pelanggan)',
                'is_customer_free' => true,
            ];
            if ($hasCompanyCol) {
                $attrs['company_id'] = $companyId;
            }
            $freeProfile = VoucherProfile::create($attrs);
        }

        $group = $this->voucherGroup($freeProfile->id);
        if (RadGroupReply::where('groupname', $group)->doesntExist() || RadGroupCheck::where('groupname', $group)->doesntExist()) {
            $this->syncVoucherProfile($freeProfile);
        }

        return $freeProfile;
    }

    /**
     * Generate password acak aman untuk Hotspot Gratis (dijamin berbeda dari username).
     */
    public function generateRandomHotspotPassword(?string $avoidUsername = null, int $length = 6): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $avoid = trim((string) $avoidUsername);

        do {
            $pass = '';
            for ($i = 0; $i < $length; $i++) {
                $pass .= $alphabet[random_int(0, $max)];
            }
        } while ($avoid !== '' && strcasecmp($pass, $avoid) === 0);

        return $pass;
    }

    /**
     * Generate username Hotspot Gratis acak yang unik, tidak berurutan, mudah diketik di HP,
     * dan dijamin tidak bentrok dengan PPPoE, ONT lain, tabel vouchers, maupun radcheck.
     */
    public function generateUniqueFreeHotspotUsername(?Customer $customer = null, ?string $avoidUsername = null): string
    {
        $avoid = trim((string) ($avoidUsername ?? $customer?->ont?->pppoe_user ?? ''));
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $randomSuffix = static function (int $len) use ($alphabet): string {
            $out = '';
            $max = strlen($alphabet) - 1;
            for ($i = 0; $i < $len; $i++) {
                $out .= $alphabet[random_int(0, $max)];
            }
            return $out;
        };

        $isTaken = function (string $cand) use ($avoid): bool {
            if ($avoid !== '' && strcasecmp($cand, $avoid) === 0) {
                return true;
            }
            return $this->isUsernameTakenAcrossSystem($cand);
        };

        do {
            $cand = 'HS-' . $randomSuffix(6);
        } while ($isTaken($cand));

        return $cand;
    }

    /**
     * Akun RADIUS milik pelanggan (diambil dari data ONT).
     *
     * @return array<string,string> username => password
     */
    public function customerAccounts(Customer $customer): array
    {
        $ont = $customer->ont;
        if (!$ont) {
            return [];
        }

        $accounts = [];
        if ($ont->pppoe_user && $ont->pppoe_password) {
            $accounts[$ont->pppoe_user] = $ont->pppoe_password;
        }

        // Akun hotspot aktif jika paket bertipe hotspot atau fitur free_hotspot aktif atau access_mode HOTSPOT/MEMBER
        $isHotspotPackage = $this->isHotspotPackageCustomer($customer, $ont);
        if (
            ($ont->free_hotspot || $isHotspotPackage)
            && $ont->hotspot_user
            && $ont->hotspot_password
            && !$this->isFreeHotspotConflictingWithPppoe($ont, $isHotspotPackage)
        ) {
            $accounts[$ont->hotspot_user] = $ont->hotspot_password;
        }

        return $accounts;
    }

    /**
     * Sinkronkan akun pelanggan berdasarkan status & paketnya.
     * PPPoE / Hotspot mengikuti paket langganan / isolir.
     * Hotspot gratis mengikuti VoucherProfile khusus (is_customer_free) dan aktif selama pelanggan aktif & tidak isolir.
     *
     * @param string[] $staleUsernames username lama yang harus dihapus (mis. setelah rename)
     */
    public function syncCustomer(Customer $customer, array $staleUsernames = []): void
    {
        $customer->loadMissing('ont', 'package');
        $accounts = $this->customerAccounts($customer);

        foreach ($staleUsernames as $old) {
            if ($old && !array_key_exists($old, $accounts) && !$this->isActiveCustomerPppoeUsername($old)) {
                $this->removeUser($old);
                $this->disconnect($old);
            }
        }

        $ont = $customer->ont;

        // Manual disable is independent of billing/isolir and survives every resync.
        if ($customer->connection_disabled) {
            foreach ($customer->onts as $device) {
                foreach (array_filter([$device->pppoe_user, $device->hotspot_user]) as $username) {
                    $this->blockUser($username);
                }
            }
            foreach (Voucher::where('customer_id', $customer->id)->where('is_free', true)->get() as $voucher) {
                if ($voucher->username) $this->blockUser($voucher->username);
            }
            $this->syncLocalBackupMirror($customer, $staleUsernames);
            return;
        }

        $targetGroup = match (true) {
            $customer->status === 'suspended' || $customer->service_status === 'isolir' => $this->isolirGroup(),
            $customer->status === 'active' && $customer->service_status !== 'isolir' && $customer->package_id => $this->packageGroup($customer->package_id),
            default => null,
        };

        $isHotspotPackage = $this->isHotspotPackageCustomer($customer, $ont);

        // 1. Sinkronkan akun PPPoE / Primary Connection
        if ($ont && $ont->pppoe_user && $ont->pppoe_password) {
            if ($targetGroup) {
                $this->upsertUser($ont->pppoe_user, $ont->pppoe_password, $targetGroup);
            } else {
                $this->removeUser($ont->pppoe_user);
                $this->disconnect($ont->pppoe_user);
            }
        }

        // 2. Sinkronkan akun Hotspot
        if ($ont && $ont->hotspot_user && $ont->hotspot_password) {
            if ($isHotspotPackage) {
                // Pelanggan paket Mode Hotspot Berlangganan:
                // Akun hotspot masuk ke group paket pelanggan (pkg_{id}), mengikuti Port-Limit & Simultaneous-Use sesuai shared_device!
                if ($targetGroup) {
                    $this->upsertUser($ont->hotspot_user, $ont->hotspot_password, $targetGroup);
                } else {
                    $this->removeUser($ont->hotspot_user);
                    $this->disconnect($ont->hotspot_user);
                }
            } elseif ($ont->free_hotspot) {
                // PROTEKSI BENTROK: Jangan pernah menimpa atau menghapus grup paket PPPoE jika hotspot_user == pppoe_user!
                if ($this->isFreeHotspotConflictingWithPppoe($ont, false)) {
                    Log::warning("[VizBillRadius] Lewati sinkron hotspot gratis pelanggan #{$customer->id} ({$customer->customer_code}) karena hotspot_user '{$ont->hotspot_user}' bentrok dengan pppoe_user.");
                    return;
                }

                // Pelanggan dengan add-on Hotspot Gratis (1 user, profile gratis)
                $freeProfile = $this->ensureCustomerFreeProfile();
                $isEligible = ($customer->status === 'active' && $customer->service_status !== 'isolir');

                if ($isEligible) {
                    $this->upsertUser($ont->hotspot_user, $ont->hotspot_password, $this->voucherGroup($freeProfile->id));

                    // Pastikan voucher record tersimpan di tabel vouchers tanpa memicu observer ganda
                    $safeUsedAt = now();
                    if ($customer->activation_date) {
                        try {
                            $parsedDate = \Illuminate\Support\Carbon::parse($customer->activation_date);
                            if ($parsedDate->year >= 1971 && $parsedDate->year <= 2037) {
                                $safeUsedAt = $parsedDate;
                            }
                        } catch (\Throwable $e) {
                            $safeUsedAt = now();
                        }
                    }

                    Voucher::withoutEvents(function () use ($customer, $ont, $freeProfile, $safeUsedAt) {
                        Voucher::withoutGlobalScopes()->updateOrCreate(
                            [
                                'customer_id' => $customer->id,
                                'is_free' => true,
                            ],
                            [
                                'company_id' => $customer->company_id ?: 1,
                                'voucher_profile_id' => $freeProfile->id,
                                'code' => $ont->hotspot_user,
                                'username' => $ont->hotspot_user,
                                'password' => $ont->hotspot_password,
                                'status' => 'used',
                                'is_active' => true,
                                'payment_method' => 'free',
                                'used_at' => $safeUsedAt,
                            ]
                        );
                    });
                } else {
                    // Pelanggan suspend/isolir atau tidak aktif -> nonaktifkan hotspot gratis
                    $this->removeUser($ont->hotspot_user);
                    $this->disconnect($ont->hotspot_user);

                    Voucher::withoutEvents(function () use ($customer, $ont) {
                        Voucher::where('customer_id', $customer->id)
                            ->where('is_free', true)
                            ->update([
                                'code' => $ont->hotspot_user,
                                'username' => $ont->hotspot_user,
                                'password' => $ont->hotspot_password,
                                'is_active' => false,
                                'status' => ($customer->status === 'suspended' || $customer->service_status === 'isolir') ? 'used' : 'expired',
                            ]);
                    });
                }
            } else {
                // Free hotspot tidak aktif & bukan paket hotspot -> bersihkan (JANGAN sentuh jika sama dengan pppoe_user!)
                if (!$this->isFreeHotspotConflictingWithPppoe($ont, false)) {
                    $this->removeUser($ont->hotspot_user);
                    $this->disconnect($ont->hotspot_user);
                }
                Voucher::withoutEvents(function () use ($customer) {
                    Voucher::where('customer_id', $customer->id)->where('is_free', true)->delete();
                });
            }
        }

        $this->syncLocalBackupMirror($customer, $staleUsernames);
    }

    /**
     * Sinkronkan salinan secret backup lokal ke router yang mengaktifkan backup failover.
     */
    protected function syncLocalBackupMirror(Customer $customer, array $staleUsernames = []): void
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('routers') || !\Illuminate\Support\Facades\Schema::hasColumn('routers', 'local_backup_enabled')) {
                return;
            }
            app(PppSecretBackupService::class)->syncCustomer($customer, $staleUsernames);
        } catch (\Throwable $e) {
            Log::warning('[VizBillRadius] Local backup mirror skipped: ' . $e->getMessage(), [
                'customer_id' => $customer->id,
            ]);
        }
    }

    /**
     * Perbaiki & sinkronkan fasilitas Hotspot Gratis pelanggan PPPoE ONT secara menyeluruh:
     * - Memastikan profil grup VizBillRadius (vcp_{id}) valid.
     * - Memisahkan hotspot_user yang bentrok dengan pppoe_user (mengembalikan PPPoE ke paket aslinya).
     * - Membuatkan username & password hotspot gratis unik bagi ONT yang masih kosong.
     * - Menyinkronkan status aktif / isolir / nonaktif ke VizBillRadius & tabel vouchers.
     */
    public function repairAndSyncFreeHotspots(bool $generateMissing = true, bool $dryRun = false, ?Customer $onlyCustomer = null, bool $randomizeSequential = false): array
    {
        $summary = [
            'checked' => 0,
            'repaired_conflicts' => 0,
            'generated_missing' => 0,
            'randomized_sequential' => 0,
            'synced_active' => 0,
            'deactivated_inactive' => 0,
            'skipped_hotspot_package' => 0,
            'errors' => 0,
            'samples' => [],
        ];

        if (!$dryRun && $this->enabled()) {
            $this->ensureCustomerFreeProfile();
        }

        $query = \App\Models\Ont::with(['customer.package'])
            ->whereNotNull('customer_id')
            ->when($onlyCustomer, fn ($q) => $q->where('customer_id', $onlyCustomer->id))
            ->when(!$onlyCustomer, fn ($q) => $q->where('free_hotspot', true))
            ->orderBy('id');

        foreach ($query->cursor() as $ont) {
            $customer = $ont->customer;
            if (!$customer) {
                continue;
            }
            $summary['checked']++;

            $isHotspotPackage = $this->isHotspotPackageCustomer($customer, $ont);
            if ($isHotspotPackage) {
                $summary['skipped_hotspot_package']++;
                continue;
            }

            try {
                $dirtyOnt = false;
                $action = null;
                $oldHotspot = trim((string) ($ont->hotspot_user ?? ''));
                $staleOldHotspot = null;

                if (!$ont->free_hotspot && $onlyCustomer) {
                    $ont->free_hotspot = true;
                    $dirtyOnt = true;
                }

                $isSequentialAuto = $randomizeSequential && (bool) preg_match('/^HS\d+$/i', $oldHotspot);

                if ($this->isFreeHotspotConflictingWithPppoe($ont, false)) {
                    $newUsername = $this->generateUniqueFreeHotspotUsername($customer, $ont->pppoe_user);
                    $newPassword = $this->generateRandomHotspotPassword($newUsername);

                    $ont->hotspot_user = $newUsername;
                    $ont->hotspot_password = $newPassword;
                    if (empty($ont->hotspot_vlan_id)) {
                        $ont->hotspot_vlan_id = $ont->resolveHotspotVlanId();
                    }
                    $dirtyOnt = true;
                    $action = 'repaired_conflict';
                    $summary['repaired_conflicts']++;
                } elseif ($oldHotspot === '' && $generateMissing) {
                    $newUsername = $this->generateUniqueFreeHotspotUsername($customer, $ont->pppoe_user);
                    $newPassword = $this->generateRandomHotspotPassword($newUsername);

                    $ont->hotspot_user = $newUsername;
                    $ont->hotspot_password = $newPassword;
                    if (empty($ont->hotspot_vlan_id)) {
                        $ont->hotspot_vlan_id = $ont->resolveHotspotVlanId();
                    }
                    $dirtyOnt = true;
                    $action = 'generated_missing';
                    $summary['generated_missing']++;
                } elseif ($isSequentialAuto) {
                    $staleOldHotspot = $oldHotspot;
                    $newUsername = $this->generateUniqueFreeHotspotUsername($customer, $ont->pppoe_user);
                    $newPassword = $this->generateRandomHotspotPassword($newUsername);

                    $ont->hotspot_user = $newUsername;
                    $ont->hotspot_password = $newPassword;
                    $dirtyOnt = true;
                    $action = 'randomized_sequential';
                    $summary['randomized_sequential']++;
                } elseif ($oldHotspot !== '' && trim((string) ($ont->hotspot_password ?? '')) === '') {
                    $ont->hotspot_password = $this->generateRandomHotspotPassword($oldHotspot);
                    $dirtyOnt = true;
                }

                if (count($summary['samples']) < 15 && $action !== null) {
                    $summary['samples'][] = [
                        'customer_code' => $customer->customer_code,
                        'name' => $customer->name,
                        'action' => $action,
                        'pppoe_user' => $ont->pppoe_user,
                        'old_hotspot' => $oldHotspot ?: '(kosong)',
                        'new_hotspot' => $ont->hotspot_user . ' / ' . $ont->hotspot_password,
                    ];
                }

                $isEligible = !$customer->connection_disabled
                    && $customer->status === 'active'
                    && $customer->service_status !== 'isolir';

                if ($dryRun) {
                    if ($ont->hotspot_user) {
                        $isEligible ? $summary['synced_active']++ : $summary['deactivated_inactive']++;
                    }
                    continue;
                }

                if ($dirtyOnt) {
                    $ont->saveQuietly();
                    $customer->setRelation('ont', $ont);
                }

                if ($ont->hotspot_user) {
                    if ($this->enabled()) {
                        $this->syncCustomer($customer, $staleOldHotspot ? [$staleOldHotspot] : []);
                    }
                    $isEligible ? $summary['synced_active']++ : $summary['deactivated_inactive']++;
                }
            } catch (\Throwable $e) {
                $summary['errors']++;
                Log::warning("[VizBillRadius] repairAndSyncFreeHotspots error customer #{$customer->id}: " . $e->getMessage());
            }
        }

        return $summary;
    }

    public function removeCustomer(Customer $customer): void
    {
        foreach (array_keys($this->customerAccounts($customer)) as $username) {
            $this->removeUser($username);
            $this->disconnect($username);
        }
        Voucher::withoutEvents(function () use ($customer) {
            Voucher::where('customer_id', $customer->id)->delete();
        });
    }

    /**
     * @param iterable<Voucher> $vouchers
     */
    public function syncVouchers(iterable $vouchers): void
    {
        $toUpsert = [];
        $toRemove = [];
        $toBlock = [];
        $byCompany = [];

        foreach ($vouchers as $voucher) {
            if (!$voucher->username) {
                continue;
            }
            $byCompany[(int) ($voucher->company_id ?: 1)][] = $voucher;
            // Jangan pernah menimpa/menghapus/memblokir akun PPPoE/Hotspot aktif milik pelanggan
            if ($this->isProtectedCustomerCredentialForVoucher($voucher)) {
                Log::warning("[VizBillRadius] syncVouchers melewati '{$voucher->username}' karena sama dengan akun PPPoE/Hotspot pelanggan.");
                continue;
            }
            if ($voucher->customer_id && $voucher->customer?->connection_disabled) {
                $toBlock[] = $voucher->username;
                continue;
            }
            if (
                $voucher->is_free
                && $voucher->customer_id
                && $voucher->profile?->is_customer_free
                && ($voucher->customer?->status !== 'active' || $voucher->customer?->service_status === 'isolir')
            ) {
                $toRemove[] = $voucher->username;
                continue;
            }
            if ($voucher->status === 'expired' || !$voucher->is_active) {
                $toRemove[] = $voucher->username;
                continue;
            }
            $toUpsert[] = [
                'username' => $voucher->username,
                'password' => (string) ($voucher->password ?: $voucher->username),
                'group' => $this->voucherGroup($voucher->voucher_profile_id),
            ];
        }

        if (!empty($toBlock)) {
            foreach ($toBlock as $u) {
                $this->blockUser($u);
            }
        }

        if (!empty($toRemove)) {
            foreach (array_chunk($toRemove, 100) as $chunk) {
                RadCheck::whereIn('username', $chunk)->delete();
                RadReply::whereIn('username', $chunk)->delete();
                RadUserGroup::whereIn('username', $chunk)->delete();
            }
        }

        if (!empty($toUpsert)) {
            if (count($toUpsert) <= 3) {
                // Untuk Single Voucher kustom (1-3 voucher), gunakan upsertUser langsung
                foreach ($toUpsert as $item) {
                    $this->upsertUser($item['username'], $item['password'], $item['group']);
                }
            } else {
                // Batch bulk insert untuk performa tinggi (mencegah timeout pada ratusan voucher)
                $usernames = array_column($toUpsert, 'username');
                foreach (array_chunk($usernames, 200) as $chunkUsers) {
                    RadCheck::whereIn('username', $chunkUsers)->delete();
                    RadUserGroup::whereIn('username', $chunkUsers)->delete();
                }

                $radChecks = [];
                $radGroups = [];
                foreach ($toUpsert as $item) {
                    $radChecks[] = [
                        'username' => $item['username'],
                        'attribute' => 'Cleartext-Password',
                        'op' => ':=',
                        'value' => $item['password'],
                    ];
                    $radGroups[] = [
                        'username' => $item['username'],
                        'groupname' => $item['group'],
                        'priority' => 1,
                    ];
                }

                foreach (array_chunk($radChecks, 200) as $chunkChecks) {
                    RadCheck::insert($chunkChecks);
                }
                foreach (array_chunk($radGroups, 200) as $chunkGroups) {
                    RadUserGroup::insert($chunkGroups);
                }
            }
        }

        if (!empty($byCompany)) {
            $this->syncLocalVoucherBackupMirror($byCompany);
        }
    }

    /**
     * Sinkronkan salinan voucher hotspot ke router backup lokal perusahaan (non-blocking).
     */
    protected function syncLocalVoucherBackupMirror(array $byCompany): void
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('routers') || !\Illuminate\Support\Facades\Schema::hasColumn('routers', 'local_backup_enabled')) {
                return;
            }
            $backup = app(PppSecretBackupService::class);
            foreach ($byCompany as $companyId => $companyVouchers) {
                $backup->syncVouchersBatch((int) $companyId, $companyVouchers);
            }
        } catch (\Throwable $e) {
            Log::warning('[VizBillRadius] Local voucher backup mirror skipped: ' . $e->getMessage());
        }
    }

    /**
     * Hapus voucher yang didelete dari mirror backup hotspot lokal (non-blocking).
     */
    public function syncDeletedVoucherBackupMirror(Voucher $voucher): void
    {
        if (!$voucher->username) {
            return;
        }
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('routers') || !\Illuminate\Support\Facades\Schema::hasColumn('routers', 'local_backup_enabled')) {
                return;
            }
            app(PppSecretBackupService::class)->syncVouchersBatch((int) ($voucher->company_id ?: 1), [], [$voucher->username]);
        } catch (\Throwable $e) {
            Log::warning('[VizBillRadius] Local deleted voucher backup cleanup skipped: ' . $e->getMessage());
        }
    }

    // â”€â”€ Sesi & NAS â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    /**
     * Putuskan semua sesi aktif user (Disconnect-Request ke NAS, port CoA).
     * User akan reconnect dan mendapat atribut terbaru (paket baru / isolir).
     */
    /** Billing only: contact actual fresh sessions, never broadcast to every NAS. */
    public function disconnectKnownSessions(string $username): int
    {
        $count = 0;
        foreach (RadAcct::online()->fresh()->where('username', $username)->get() as $session) {
            if (!$this->disconnectSession($session)) continue;
            // Do not close other/new sessions, or claim a disconnect without an ACK.
            RadAcct::online()->whereKey($session->getKey())->update([
                'acctstoptime' => now(), 'acctterminatecause' => 'Admin-Reset',
            ]);
            $count++;
        }
        return $count;
    }

    public function disconnect(string $username): int
    {
        $scopedNases = Nas::forCurrentCompany()->get();
        $scopedNasIps = $scopedNases->flatMap->accountingAddresses()->filter()->values()->all();

        $sessionsQuery = RadAcct::online()->where('username', $username);
        if ((auth()->check() || app()->has('forced_company_id')) && !empty($scopedNasIps)) {
            $sessionsQuery->whereIn('nasipaddress', $scopedNasIps);
        } elseif (auth()->check() || app()->has('forced_company_id')) {
            return 0;
        }
        $sessions = $sessionsQuery->get();
        $count = 0;

        foreach ($sessions as $session) {
            if ($this->disconnectSession($session)) {
                $session->acctstoptime = now();
                $session->acctterminatecause = 'Admin-Reset';
                $session->save();
                $count++;
            }
        }

        // Jika berhasil disconnect, bersihkan sisa sesi stale/ghost untuk user ini di RadAcct
        if ($count > 0) {
            $cleanup = RadAcct::online()->where('username', $username);
            if (!empty($scopedNasIps)) {
                $cleanup->whereIn('nasipaddress', $scopedNasIps);
            }
            $cleanup->update([
                'acctstoptime' => now(),
                'acctterminatecause' => 'Admin-Reset',
            ]);
        }

        // Jika tidak ada sesi di RadAcct atau belum berhasil, coba kirim ke NAS router terdaftar secara paralel
        if ($count === 0) {
            $nases = $scopedNases->filter(function ($n) {
                return !empty($n->vpn_ip) || $n->nasname !== '0.0.0.0/0';
            });

            $targets = [];
            foreach ($nases as $nas) {
                $ip = $nas->vpn_ip ?: $nas->nasname;
                if (!$ip || $ip === '0.0.0.0' || str_contains($ip, '/')) {
                    continue;
                }
                $targets[] = ['nas' => $nas, 'ip' => $ip, 'port' => $nas->coa_port ?: 3799];
            }

            if (count($targets) > 1) {
                $radclient = config('radius.radclient', '/usr/bin/radclient');
                $attrs = "User-Name = \"" . addslashes($username) . "\"\n";
                try {
                    $poolResults = Process::pool(function (\Illuminate\Process\Pool $pool) use ($targets, $radclient, $attrs) {
                        foreach ($targets as $idx => $t) {
                            $pool->as((string) $idx)
                                ->timeout(4)
                                ->input($attrs)
                                ->command([$radclient, '-r', '1', '-t', '1', "{$t['ip']}:{$t['port']}", 'disconnect', $t['nas']->secret]);
                        }
                    })->start()->wait();

                    foreach ($targets as $idx => $t) {
                        $res = $poolResults[(string) $idx] ?? null;
                        $ok = $res && $res->successful() && str_contains($res->output(), 'Disconnect-ACK');
                        if ($ok) {
                            $count++;
                            Log::info("[RADIUS] Disconnect {$username} pada NAS {$t['ip']}:{$t['port']} BERHASIL (Disconnect-ACK).");
                        } else {
                            $msg = $res ? trim($res->output() . ' ' . $res->errorOutput()) : 'timeout';
                            Log::warning("[RADIUS] Disconnect {$username} pada NAS {$t['ip']}:{$t['port']} gagal: {$msg}");
                        }
                    }

                    if ($count > 0) {
                        $cleanupPool = RadAcct::online()->where('username', $username);
                        if (!empty($scopedNasIps)) {
                            $cleanupPool->whereIn('nasipaddress', $scopedNasIps);
                        }
                        $cleanupPool->update([
                            'acctstoptime' => now(),
                            'acctterminatecause' => 'Admin-Reset',
                        ]);
                    }
                } catch (\Throwable $e) {
                    foreach ($targets as $t) {
                        if ($this->sendDisconnectToNas($t['nas'], $username, null, $t['ip'])) {
                            $count++;
                            $cleanupFallback = RadAcct::online()->where('username', $username);
                            if (!empty($scopedNasIps)) {
                                $cleanupFallback->whereIn('nasipaddress', $scopedNasIps);
                            }
                            $cleanupFallback->update([
                                'acctstoptime' => now(),
                                'acctterminatecause' => 'Admin-Reset',
                            ]);
                        }
                    }
                }
            } elseif (count($targets) === 1) {
                $t = $targets[0];
                if ($this->sendDisconnectToNas($t['nas'], $username, null, $t['ip'])) {
                    $count++;
                    $cleanupSingle = RadAcct::online()->where('username', $username);
                    if (!empty($scopedNasIps)) {
                        $cleanupSingle->whereIn('nasipaddress', $scopedNasIps);
                    }
                    $cleanupSingle->update([
                        'acctstoptime' => now(),
                        'acctterminatecause' => 'Admin-Reset',
                    ]);
                }
            }
        }

        return $count;
    }

    /**
     * Putuskan 1 sesi perangkat spesifik (mis. 1 device dari akun Hotspot multi-device)
     * tanpa memutus perangkat lain milik username yang sama.
     */
    public function disconnectSingleDevice(
        string $username,
        ?string $framedIp = null,
        ?string $callingStationId = null,
        ?int $radacctId = null,
        ?string $nasIp = null
    ): int {
        $framedIp = $framedIp !== null ? trim($framedIp) : null;
        $callingStationId = $callingStationId !== null ? trim($callingStationId) : null;
        $nasIp = $nasIp !== null ? trim($nasIp) : null;

        $normTargetMac = $callingStationId
            ? strtolower(preg_replace('/[^a-f0-9]/i', '', $callingStationId))
            : null;
        if ($normTargetMac !== null && strlen($normTargetMac) !== 12) {
            $normTargetMac = null;
        }

        $matchedSessions = collect();
        if ($radacctId) {
            $byId = RadAcct::online()->where('radacctid', $radacctId)->first();
            if ($byId) {
                $matchedSessions = collect([$byId]);
            }
        }

        if ($matchedSessions->isEmpty()) {
            $candidates = RadAcct::online()->where('username', $username)->orderByDesc('acctstarttime')->get();
            $matchedSessions = $candidates->filter(function (RadAcct $s) use ($framedIp, $normTargetMac) {
                $sIp = trim((string) ($s->framedipaddress ?? ''));
                if ($framedIp && $sIp !== '' && $sIp === $framedIp) {
                    return true;
                }
                if ($normTargetMac) {
                    $sMac = strtolower(preg_replace('/[^a-f0-9]/i', '', (string) ($s->callingstationid ?? '')));
                    if (strlen($sMac) === 12 && $sMac === $normTargetMac) {
                        return true;
                    }
                }
                return false;
            })->values();
        }

        $count = 0;
        foreach ($matchedSessions as $session) {
            // Strict single-device CoA (jangan retry tanpa Framed-IP-Address agar device lain tidak ikut terputus)
            if ($this->disconnectSession($session, false)) {
                $session->acctstoptime = now();
                $session->acctterminatecause = 'Admin-Reset';
                $session->save();
                $count++;
            }
        }

        // Jika tidak ada record RadAcct yang cocok, coba kirim CoA langsung dengan User-Name + Framed-IP-Address
        if ($count === 0 && $framedIp) {
            $nases = collect();
            if ($nasIp) {
                $cleanNas = \App\Support\NasAddress::ip($nasIp) ?: $nasIp;
                $exactNas = Nas::where('nasname', $cleanNas)->orWhere('vpn_ip', $cleanNas)->first();
                if ($exactNas) {
                    $nases = collect([$exactNas]);
                }
            }
            if ($nases->isEmpty()) {
                $nases = Nas::whereNotNull('vpn_ip')
                    ->orWhere('nasname', '!=', '0.0.0.0/0')
                    ->get();
            }
            foreach ($nases as $nas) {
                if ($this->sendDisconnectToNas($nas, $username, $framedIp, null, false)) {
                    $count++;
                    RadAcct::online()
                        ->where('username', $username)
                        ->where('framedipaddress', $framedIp)
                        ->update([
                            'acctstoptime' => now(),
                            'acctterminatecause' => 'Admin-Reset',
                        ]);
                    break;
                }
            }
        }

        return $count;
    }

    public function disconnectSession(RadAcct $session, bool $allowFallbackWithoutIp = true): bool
    {
        // 1. Cari NAS berdasarkan nasname atau vpn_ip
        $nas = Nas::where('nasname', $session->nasipaddress)
            ->orWhere('vpn_ip', $session->nasipaddress)
            ->first();

        if (!$nas) {
            Log::warning("[RADIUS] NAS {$session->nasipaddress} tidak terdaftar, tidak bisa disconnect {$session->username}");
            return false;
        }

        // Tentukan IP tujuan pengiriman paket CoA (jangan kirim ke 0.0.0.0/0)
        $targetIp = $session->nasipaddress;
        if (!$targetIp || $targetIp === '0.0.0.0' || str_contains($targetIp, '/')) {
            $targetIp = $nas->vpn_ip ?: $nas->nasname;
        }

        if (!$targetIp || str_contains($targetIp, '/')) {
            Log::warning("[RADIUS] IP tujuan NAS tidak valid ({$targetIp}), tidak bisa disconnect {$session->username}");
            return false;
        }

        return $this->sendDisconnectToNas($nas, $session->username, $session->framedipaddress, $targetIp, $allowFallbackWithoutIp);
    }

    /**
     * Kirim paket Disconnect-Request ke NAS via radclient
     */
    public function sendDisconnectToNas(
        Nas $nas,
        string $username,
        ?string $framedIp = null,
        ?string $targetIp = null,
        bool $allowFallbackWithoutIp = true
    ): bool {
        $ip = $targetIp ?: ($nas->vpn_ip ?: $nas->nasname);
        if (!$ip || $ip === '0.0.0.0' || str_contains($ip, '/')) {
            return false;
        }

        $port = $nas->coa_port ?: 3799;
        $secret = $nas->secret;
        $radclient = config('radius.radclient', '/usr/bin/radclient');

        // CATATAN PENTING UNTUK MIKROTIK ROUTEROS:
        // Jangan sertakan Acct-Session-Id! MikroTik RouterOS akan merespons
        // dengan "Disconnect-NAK: Error-Cause = Unsupported-Extension".
        // Gunakan User-Name dan (opsional) Framed-IP-Address.
        $attrs = "User-Name = \"" . addslashes($username) . "\"\n";
        if ($framedIp) {
            $attrs .= "Framed-IP-Address = {$framedIp}\n";
        }

        $result = Process::timeout(10)->input($attrs)->run([
            $radclient, '-r', '2', '-t', '3',
            "{$ip}:{$port}",
            'disconnect', $secret,
        ]);

        $ok = $result->successful() && str_contains($result->output(), 'Disconnect-ACK');

        // Jika kombinasi gagal dan mode bukan strict single-device, coba kirim kembali hanya dengan User-Name
        if (!$ok && $framedIp && $allowFallbackWithoutIp) {
            $retryAttrs = "User-Name = \"" . addslashes($username) . "\"\n";
            $retryResult = Process::timeout(10)->input($retryAttrs)->run([
                $radclient, '-r', '2', '-t', '3',
                "{$ip}:{$port}",
                'disconnect', $secret,
            ]);
            $ok = $retryResult->successful() && str_contains($retryResult->output(), 'Disconnect-ACK');
        }

        if (!$ok) {
            Log::warning("[RADIUS] Disconnect {$username} pada NAS {$ip}:{$port} gagal: " . trim($result->output() . ' ' . $result->errorOutput()));
        } else {
            Log::info("[RADIUS] Disconnect {$username} pada NAS {$ip}:{$port} BERHASIL (Disconnect-ACK).");
        }

        return $ok;
    }

    /**
     * Normalisasi MAC address ke format MikroTik uppercase berpemisah titik dua (XX:XX:XX:XX:XX:XX).
     */
    public function normalizeMacColon(?string $mac): ?string
    {
        if ($mac === null) {
            return null;
        }
        $hex = strtoupper(preg_replace('/[^a-f0-9]/i', '', trim($mac)));
        if (strlen($hex) !== 12) {
            return null;
        }

        return implode(':', str_split($hex, 2));
    }

    /**
     * Hasilkan variasi case (asli, UPPER, lower) untuk query filter RouterOS API (?user=...) yang case-sensitive.
     *
     * @param  string[]  $usernames
     * @return string[]
     */
    private function buildRouterUserQueryVariants(array $usernames): array
    {
        $variants = [];
        foreach ($usernames as $u) {
            $clean = trim((string) $u);
            if ($clean === '') {
                continue;
            }
            $variants[$clean] = $clean;
            $upper = mb_strtoupper($clean);
            $lower = mb_strtolower($clean);
            $variants[$upper] = $upper;
            $variants[$lower] = $lower;
        }

        return array_values($variants);
    }

    /**
     * Hapus cookie Hotspot (/ip/hotspot/cookie) secara cepat dengan query terfilter (?user= & ?mac-address=),
     * menghindari full-table scan ribuan cookie yang rawan timeout di RouterOS.
     *
     * @param  string[]  $userQueries
     * @param  string[]  $macQueries
     * @param  string[]  $targetLowers
     * @param  array<string, bool>  $removedCookieIds
     */
    public function purgeHotspotCookiesOnClient(
        RouterOsApiClient $client,
        array $userQueries,
        array $macQueries,
        array $targetLowers,
        array &$removedCookieIds,
        bool $allowByUser = true
    ): int {
        $removed = 0;
        $macLookup = [];
        foreach ($macQueries as $m) {
            $norm = $this->normalizeMacColon($m);
            if ($norm !== null) {
                $macLookup[$norm] = true;
            }
        }

        $candidateRows = [];
        if ($allowByUser) {
            foreach ($userQueries as $uq) {
                try {
                    $rows = $client->command('/ip/hotspot/cookie/print', [
                        '?user' => $uq,
                        '.proplist' => '.id,user,mac-address',
                    ])['rows'] ?? [];
                    foreach ($rows as $r) {
                        $candidateRows[] = $r;
                    }
                } catch (\Throwable $e) {
                    Log::debug("[RADIUS] Filtered hotspot cookie print (?user={$uq}) error: " . $e->getMessage());
                }
            }
        }

        foreach (array_keys($macLookup) as $mac) {
            try {
                $rows = $client->command('/ip/hotspot/cookie/print', [
                    '?mac-address' => $mac,
                    '.proplist' => '.id,user,mac-address',
                ])['rows'] ?? [];
                foreach ($rows as $r) {
                    $candidateRows[] = $r;
                }
            } catch (\Throwable $e) {
                Log::debug("[RADIUS] Filtered hotspot cookie print (?mac-address={$mac}) error: " . $e->getMessage());
            }
        }

        foreach ($candidateRows as $cr) {
            $id = (string) ($cr['.id'] ?? '');
            if ($id === '' || isset($removedCookieIds[$id])) {
                continue;
            }

            $u = mb_strtolower(trim((string) ($cr['user'] ?? '')));
            $rowMac = $this->normalizeMacColon($cr['mac-address'] ?? null);

            $userMatch = $allowByUser && $u !== '' && in_array($u, $targetLowers, true);
            $macMatch = $rowMac !== null && isset($macLookup[$rowMac]);

            if ($userMatch || $macMatch) {
                $client->command('/ip/hotspot/cookie/remove', ['.id' => $id]);
                $removedCookieIds[$id] = true;
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Hapus entri /ip/hotspot/host perangkat yang di-kick (skip bypassed=true) agar Universal 1:1 NAT
     * dan status host langsung ter-reset serta memaksa perangkat memicu Captive Portal login ulang.
     *
     * @param  string[]  $macQueries
     * @param  string[]  $ipQueries
     * @param  array<string, bool>  $removedHostIds
     */
    public function purgeHotspotHostsOnClient(
        RouterOsApiClient $client,
        array $macQueries,
        array $ipQueries,
        array &$removedHostIds
    ): int {
        $removed = 0;
        $macLookup = [];
        foreach ($macQueries as $m) {
            $norm = $this->normalizeMacColon($m);
            if ($norm !== null) {
                $macLookup[$norm] = true;
            }
        }
        $ipLookup = [];
        foreach ($ipQueries as $ip) {
            $cleanIp = trim((string) $ip);
            if ($cleanIp !== '' && $cleanIp !== '-' && $cleanIp !== '0.0.0.0') {
                $ipLookup[$cleanIp] = true;
            }
        }

        if (empty($macLookup) && empty($ipLookup)) {
            return 0;
        }

        $candidateRows = [];
        foreach (array_keys($macLookup) as $mac) {
            try {
                $rows = $client->command('/ip/hotspot/host/print', [
                    '?mac-address' => $mac,
                    '.proplist' => '.id,mac-address,address,to-address,bypassed',
                ])['rows'] ?? [];
                foreach ($rows as $r) {
                    $candidateRows[] = $r;
                }
            } catch (\Throwable $e) {
                Log::debug("[RADIUS] Hotspot host print (?mac-address={$mac}) error: " . $e->getMessage());
            }
        }

        if (empty($candidateRows)) {
            foreach (array_keys($ipLookup) as $ip) {
                try {
                    $rows = $client->command('/ip/hotspot/host/print', [
                        '?to-address' => $ip,
                        '.proplist' => '.id,mac-address,address,to-address,bypassed',
                    ])['rows'] ?? [];
                    foreach ($rows as $r) {
                        $candidateRows[] = $r;
                    }
                } catch (\Throwable $e) {
                    Log::debug("[RADIUS] Hotspot host print (?to-address={$ip}) error: " . $e->getMessage());
                }
            }
        }

        foreach ($candidateRows as $hr) {
            $id = (string) ($hr['.id'] ?? '');
            if ($id === '' || isset($removedHostIds[$id])) {
                continue;
            }
            // Jangan pernah menghapus host yang sengaja di-bypass oleh admin
            if (strtolower(trim((string) ($hr['bypassed'] ?? ''))) === 'true') {
                continue;
            }

            $rowMac = $this->normalizeMacColon($hr['mac-address'] ?? null);
            $rowAddr = trim((string) ($hr['address'] ?? ''));
            $rowToAddr = trim((string) ($hr['to-address'] ?? ''));

            $matched = ($rowMac !== null && isset($macLookup[$rowMac]))
                || ($rowToAddr !== '' && isset($ipLookup[$rowToAddr]))
                || ($rowAddr !== '' && isset($ipLookup[$rowAddr]));

            if ($matched) {
                $client->command('/ip/hotspot/host/remove', ['.id' => $id]);
                $removedHostIds[$id] = true;
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Pembersihan Hotspot menyeluruh pada 1 koneksi RouterOS API aktif dengan urutan anti-race:
     * 1. Cek /ip/hotspot/active untuk kumpulkan ID, exact username, MAC, & IP perangkat.
     * 2. Hapus /ip/hotspot/cookie LEBIH DULU (baik mac-cookie maupun http-cookie) SEBELUM memutus sesi aktif.
     * 3. Hapus /ip/hotspot/active yang cocok.
     * 4. Hapus /ip/hotspot/host untuk reset 1:1 NAT & memaksa captive portal.
     * 5. Post-kick sweep: sapu ulang cookie & active jika perangkat sempat auto-relogin saat pemutusan berlangsung.
     *
     * @param  string[]  $usernames
     * @param  string[]  $knownMacs
     * @param  string[]  $knownIps
     * @return array{api_kicked: int, cookies_removed: int, hosts_removed: int, matched_users: string[]}
     */
    public function purgeHotspotStateOnClient(
        RouterOsApiClient $client,
        array $usernames,
        array $knownMacs = [],
        array $knownIps = [],
        bool $removeHotspotCookies = true,
        bool $isSingleDevice = false
    ): array {
        $result = [
            'api_kicked' => 0,
            'cookies_removed' => 0,
            'hosts_removed' => 0,
            'matched_users' => [],
        ];

        $targets = array_values(array_unique(array_filter(
            array_map(static fn ($u) => trim((string) $u), $usernames),
            static fn ($u) => $u !== ''
        )));
        if (empty($targets)) {
            return $result;
        }

        $targetLowers = array_values(array_unique(array_map('mb_strtolower', $targets)));
        $macSet = [];
        foreach ($knownMacs as $m) {
            $norm = $this->normalizeMacColon($m);
            if ($norm !== null) {
                $macSet[$norm] = true;
            }
        }
        $ipSet = [];
        foreach ($knownIps as $ip) {
            $cleanIp = trim((string) $ip);
            if ($cleanIp !== '' && $cleanIp !== '-' && $cleanIp !== '0.0.0.0') {
                $ipSet[$cleanIp] = true;
            }
        }

        $removedCookieIds = [];
        $removedActiveIds = [];
        $removedHostIds = [];

        // Langkah 1: Scan /ip/hotspot/active (ringan ~400 baris, case-insensitive) untuk identifikasi perangkat aktif
        $matchedActives = [];
        $matchedExactUsers = $targets;
        try {
            $hsRows = $client->command('/ip/hotspot/active/print', [
                '.proplist' => '.id,user,address,mac-address',
            ])['rows'] ?? [];
            foreach ($hsRows as $hr) {
                $id = (string) ($hr['.id'] ?? '');
                $rawUser = trim((string) ($hr['user'] ?? ''));
                $u = mb_strtolower($rawUser);
                if ($id === '' || $u === '' || !in_array($u, $targetLowers, true)) {
                    continue;
                }

                $rowIp = trim((string) ($hr['address'] ?? ''));
                $rowMac = $this->normalizeMacColon($hr['mac-address'] ?? null);

                if ($isSingleDevice) {
                    $ipOk = $rowIp !== '' && isset($ipSet[$rowIp]);
                    $macOk = $rowMac !== null && isset($macSet[$rowMac]);
                    if (!$ipOk && !$macOk) {
                        continue;
                    }
                }

                $matchedActives[] = $hr;
                $matchedExactUsers[] = $rawUser;
                $result['matched_users'][] = $u;
                if ($rowMac !== null) {
                    $macSet[$rowMac] = true;
                }
                if ($rowIp !== '') {
                    $ipSet[$rowIp] = true;
                }
            }
        } catch (\Throwable $e) {
            Log::debug('[RADIUS] Hotspot active inspect error: ' . $e->getMessage());
        }

        $userQueries = $this->buildRouterUserQueryVariants($matchedExactUsers);
        $macQueries = array_keys($macSet);
        $ipQueries = array_keys($ipSet);
        // Pada mode single-device, hapus cookie HANYA milik MAC perangkat target (jangan ganggu device lain akun sama)
        $allowCookieByUser = !$isSingleDevice;

        // Langkah 2: Hapus /ip/hotspot/cookie LEBIH DULU sebelum memutus sesi aktif (mencegah auto-relogin mac-cookie!)
        if ($removeHotspotCookies) {
            $result['cookies_removed'] += $this->purgeHotspotCookiesOnClient(
                $client,
                $userQueries,
                $macQueries,
                $targetLowers,
                $removedCookieIds,
                $allowCookieByUser
            );
        }

        // Langkah 3: Putuskan seluruh sesi /ip/hotspot/active yang cocok
        foreach ($matchedActives as $hr) {
            $id = (string) ($hr['.id'] ?? '');
            if ($id === '' || isset($removedActiveIds[$id])) {
                continue;
            }
            try {
                $client->command('/ip/hotspot/active/remove', ['.id' => $id]);
                $removedActiveIds[$id] = true;
                $result['api_kicked']++;
            } catch (\Throwable $e) {
                Log::debug("[RADIUS] Hotspot active remove {$id} error: " . $e->getMessage());
            }
        }

        // Langkah 4: Hapus /ip/hotspot/host perangkat yang di-kick agar 1:1 NAT & host state bersih total
        if (!empty($macQueries) || !empty($ipQueries)) {
            $result['hosts_removed'] += $this->purgeHotspotHostsOnClient(
                $client,
                $macQueries,
                $ipQueries,
                $removedHostIds
            );
        }

        // Langkah 5: Post-kick anti-race sweep (hanya jika ada sesi aktif/host yang baru saja diputus)
        if ($result['api_kicked'] > 0 || $result['hosts_removed'] > 0) {
            if ($removeHotspotCookies) {
                $result['cookies_removed'] += $this->purgeHotspotCookiesOnClient(
                    $client,
                    $userQueries,
                    $macQueries,
                    $targetLowers,
                    $removedCookieIds,
                    $allowCookieByUser
                );
            }

            foreach ($userQueries as $uq) {
                try {
                    $recheckRows = $client->command('/ip/hotspot/active/print', [
                        '?user' => $uq,
                        '.proplist' => '.id,user,address,mac-address',
                    ])['rows'] ?? [];
                    foreach ($recheckRows as $rr) {
                        $id = (string) ($rr['.id'] ?? '');
                        $u = mb_strtolower(trim((string) ($rr['user'] ?? '')));
                        if ($id === '' || isset($removedActiveIds[$id]) || !in_array($u, $targetLowers, true)) {
                            continue;
                        }
                        if ($isSingleDevice) {
                            $rIp = trim((string) ($rr['address'] ?? ''));
                            $rMac = $this->normalizeMacColon($rr['mac-address'] ?? null);
                            if (($rIp === '' || !isset($ipSet[$rIp])) && ($rMac === null || !isset($macSet[$rMac]))) {
                                continue;
                            }
                        }
                        $client->command('/ip/hotspot/active/remove', ['.id' => $id]);
                        $removedActiveIds[$id] = true;
                        $result['api_kicked']++;
                    }
                } catch (\Throwable $e) {
                    Log::debug("[RADIUS] Hotspot post-kick active recheck error: " . $e->getMessage());
                }
            }
        }

        $result['matched_users'] = array_values(array_unique($result['matched_users']));

        return $result;
    }

    /**
     * Putuskan seluruh sesi aktif (multi-device) untuk daftar username milik pelanggan secara menyeluruh:
     * 1. MikroTik RouterOS API LEBIH DULU (cegah race condition mac-cookie!):
     *    hapus /ip/hotspot/cookie (filter ?user= & ?mac-address=), lalu hapus /ip/hotspot/active,
     *    hapus /ip/hotspot/host perangkat, lakukan post-kick sweep, dan (opsional) hapus /ppp/active.
     * 2. RADIUS CoA Disconnect-Request (radclient) setelah cookie bersih untuk NAS yang belum terputus via API.
     * 3. Penutupan sesi online di tabel radacct (case-insensitive & hormati $includePpp) dan pembersihan cache sesi live.
     *
     * @param  string[]  $usernames
     * @return array{kicked: int, coa_kicked: int, api_kicked: int, cookies_removed: int, hosts_removed: int, radacct_closed: int}
     */
    public function forceDisconnectUsernames(
        ?Customer $customer,
        array $usernames,
        bool $removeHotspotCookies = true,
        bool $includePpp = true,
        string $terminateCause = 'User-Request',
        ?int $fallbackCompanyId = null
    ): array {
        $targets = array_values(array_unique(array_filter(
            array_map(static fn ($u) => trim((string) $u), $usernames),
            static fn ($u) => $u !== ''
        )));

        $summary = [
            'kicked' => 0,
            'coa_kicked' => 0,
            'api_kicked' => 0,
            'cookies_removed' => 0,
            'hosts_removed' => 0,
            'radacct_closed' => 0,
        ];

        if (empty($targets)) {
            return $summary;
        }

        $targetLowers = array_values(array_unique(array_map('mb_strtolower', $targets)));
        $onlineSessions = collect();
        $acctNasIps = [];
        $knownHotspotMacs = [];
        $knownHotspotIps = [];
        $exactUsernamePool = $targets;
        $customerLabel = $customer ? "customer #{$customer->id} ({$customer->customer_code})" : 'standalone voucher';

        if ($this->enabled()) {
            try {
                $onlineQuery = RadAcct::online()
                    ->whereIn(DB::raw('LOWER(TRIM(username))'), $targetLowers);
                if (!$includePpp) {
                    $onlineQuery->whereRaw("UPPER(COALESCE(framedprotocol, '')) != 'PPP'");
                }
                $onlineSessions = $onlineQuery
                    ->orderByDesc('acctstarttime')
                    ->get();

                $acctNasIps = $onlineSessions->pluck('nasipaddress')->filter()->unique()->values()->all();

                foreach ($onlineSessions as $os) {
                    $osUser = trim((string) ($os->username ?? ''));
                    if ($osUser !== '') {
                        $exactUsernamePool[] = $osUser;
                    }
                    if (strtoupper(trim((string) ($os->framedprotocol ?? ''))) !== 'PPP') {
                        $normMac = $this->normalizeMacColon($os->callingstationid ?? null);
                        if ($normMac !== null) {
                            $knownHotspotMacs[$normMac] = true;
                        }
                        $fip = trim((string) ($os->framedipaddress ?? ''));
                        if ($fip !== '' && $fip !== '0.0.0.0') {
                            $knownHotspotIps[$fip] = true;
                        }
                    }
                }

                // Ambil riwayat sesi terbaru untuk melengkapi NAS roaming & MAC perangkat (hanya Hotspot, bukan PPPoE)
                $recentQuery = RadAcct::whereIn(DB::raw('LOWER(TRIM(username))'), $targetLowers);
                if (!$includePpp) {
                    $recentQuery->whereRaw("UPPER(COALESCE(framedprotocol, '')) != 'PPP'");
                }
                $recentRows = $recentQuery
                    ->orderByDesc('radacctid')
                    ->limit(10)
                    ->get(['nasipaddress', 'callingstationid', 'framedipaddress', 'framedprotocol', 'username']);

                if (empty($acctNasIps)) {
                    $acctNasIps = $recentRows->pluck('nasipaddress')->filter()->unique()->values()->all();
                }
                foreach ($recentRows as $rr) {
                    $rrUser = trim((string) ($rr->username ?? ''));
                    if ($rrUser !== '') {
                        $exactUsernamePool[] = $rrUser;
                    }
                    if (strtoupper(trim((string) ($rr->framedprotocol ?? ''))) !== 'PPP') {
                        $normMac = $this->normalizeMacColon($rr->callingstationid ?? null);
                        if ($normMac !== null) {
                            $knownHotspotMacs[$normMac] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[RADIUS] Gagal membaca radacct untuk kick {$customerLabel}: " . $e->getMessage());
            }
        }

        $exactUsernamePool = array_values(array_unique($exactUsernamePool));

        // Petakan NAS prioritas (NAS sesi accounting dahulu agar roaming Hotspot langsung kena, lalu router area pelanggan)
        // dan siapkan NAS company lainnya sebagai fallback jika sesi roaming belum tercatat di radacct.
        $nasTargets = [];
        $fallbackNasTargets = [];
        try {
            $ports = \App\Models\Router::withoutGlobalScopes()
                ->whereNotNull('nas_id')
                ->pluck('api_port', 'nas_id');

            $allNases = Nas::all();

            // Prioritas 1: NAS yang tercatat di radacct (paling akurat untuk Hotspot roaming)
            if (!empty($acctNasIps)) {
                foreach ($allNases as $nas) {
                    if (!empty(array_intersect($acctNasIps, $nas->accountingAddresses()))) {
                        $nasTargets[$nas->id] = [
                            'nas' => $nas,
                            'port' => (int) ($ports->get($nas->id) ?: 8728),
                        ];
                    }
                }
            }

            // Prioritas 2: Router pada area pelanggan
            if ($customer && $customer->area_id) {
                $areaRouters = \App\Models\Router::withoutGlobalScopes()
                    ->with('nas')
                    ->where('area_id', $customer->area_id)
                    ->whereNotNull('nas_id')
                    ->get();

                foreach ($areaRouters as $router) {
                    if ($router->nas && !isset($nasTargets[$router->nas->id])) {
                        $nasTargets[$router->nas->id] = [
                            'nas' => $router->nas,
                            'port' => (int) ($router->api_port ?: 8728),
                        ];
                    }
                }
            }

            // Prioritas 3 (fallback roaming): NAS lain dalam company yang sama
            $companyId = (int) ($customer?->company_id ?: ($fallbackCompanyId ?: (auth()->user()?->company_id ?: 1)));
            foreach ($allNases as $nas) {
                if (isset($nasTargets[$nas->id])) {
                    continue;
                }
                $nasCompanyId = $nas->company_id ? (int) $nas->company_id : 1;
                if ($nasCompanyId !== $companyId && $nas->company_id !== null) {
                    continue;
                }
                if ($nas->apiHost()) {
                    $fallbackNasTargets[$nas->id] = [
                        'nas' => $nas,
                        'port' => (int) ($ports->get($nas->id) ?: 8728),
                    ];
                }
            }

            if (empty($nasTargets)) {
                $nasTargets = $fallbackNasTargets;
                $fallbackNasTargets = [];
            }
        } catch (\Throwable $e) {
            Log::warning("[RADIUS] Gagal memetakan NAS untuk kick {$customerLabel}: " . $e->getMessage());
        }

        // Track NAS yang berhasil ditangani langsung oleh RouterOS API agar CoA tidak redundan
        $apiKickedNasIds = [];
        $apiKickedUserKeys = [];

        // Layer 1 (PRIORITAS UTAMA — ANTI-RACE): MikroTik RouterOS API
        // Hapus /ip/hotspot/cookie LEBIH DULU (mencegah mac-cookie auto-relogin!), lalu kick /ip/hotspot/active & /ip/hotspot/host, lalu post-sweep.
        $kickViaRouterApi = function (array $entries) use (
            &$summary,
            &$apiKickedNasIds,
            &$apiKickedUserKeys,
            $exactUsernamePool,
            $targetLowers,
            $knownHotspotMacs,
            $knownHotspotIps,
            $removeHotspotCookies,
            $includePpp,
            $customerLabel
        ): void {
            foreach ($entries as $entry) {
                /** @var Nas $nas */
                $nas = $entry['nas'];
                $port = $entry['port'];
                $host = $nas->apiHost();
                $apiUser = $nas->api_user;
                $apiPass = (string) $nas->api_password;

                if (!$host || !$apiUser || !$apiPass) {
                    continue;
                }

                $client = app(RouterOsApiClient::class);
                try {
                    $client->connect($host, $port, $apiUser, $apiPass, (float) config('radius.api_timeout', 3.0));

                    $hsRes = $this->purgeHotspotStateOnClient(
                        $client,
                        $exactUsernamePool,
                        array_keys($knownHotspotMacs),
                        array_keys($knownHotspotIps),
                        $removeHotspotCookies,
                        false
                    );

                    $summary['cookies_removed'] += $hsRes['cookies_removed'];
                    $summary['api_kicked'] += $hsRes['api_kicked'];
                    $summary['hosts_removed'] += $hsRes['hosts_removed'];

                    if ($hsRes['api_kicked'] > 0) {
                        $apiKickedNasIds[$nas->id] = true;
                        foreach ($hsRes['matched_users'] as $mu) {
                            $apiKickedUserKeys[$mu] = true;
                        }
                    }

                    if ($includePpp) {
                        try {
                            $pppRows = $client->command('/ppp/active/print', ['.proplist' => '.id,name'])['rows'] ?? [];
                            foreach ($pppRows as $pr) {
                                $u = mb_strtolower(trim((string) ($pr['name'] ?? '')));
                                if (!empty($pr['.id']) && $u !== '' && in_array($u, $targetLowers, true)) {
                                    $client->command('/ppp/active/remove', ['.id' => $pr['.id']]);
                                    $summary['api_kicked']++;
                                    $apiKickedNasIds[$nas->id] = true;
                                    $apiKickedUserKeys[$u] = true;
                                }
                            }
                        } catch (\Throwable $e) {
                            Log::debug("[RADIUS] PPP active kick error on {$host}: " . $e->getMessage());
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("[RADIUS] RouterOS API kick {$host}:{$port} {$customerLabel} gagal: " . $e->getMessage());
                } finally {
                    try {
                        $client->close();
                    } catch (\Throwable $e) {
                    }
                }
            }
        };

        $kickViaRouterApi($nasTargets);

        // Layer 2 (SETELAH COOKIE BERSIH): RADIUS CoA Disconnect-Request untuk NAS/sesi yang belum terputus via API
        // (mis. API port diblokir/kredensial kosong atau sesi baru terdeteksi via RADIUS).
        $coaAckUsers = $apiKickedUserKeys;
        if ($this->enabled()) {
            foreach ($onlineSessions as $session) {
                $sessUserKey = mb_strtolower(trim((string) $session->username));
                // Cari apakah NAS sesi ini sudah berhasil di-kick bersih via RouterOS API
                $alreadyKickedOnThisNas = false;
                foreach ($nasTargets as $nasId => $entry) {
                    if (!empty($apiKickedNasIds[$nasId]) && in_array($session->nasipaddress, $entry['nas']->accountingAddresses(), true)) {
                        $alreadyKickedOnThisNas = true;
                        break;
                    }
                }
                if ($alreadyKickedOnThisNas) {
                    continue;
                }
                try {
                    if ($this->disconnectSession($session)) {
                        $summary['coa_kicked']++;
                        $coaAckUsers[$sessUserKey] = true;
                    }
                } catch (\Throwable $e) {
                    Log::warning("[RADIUS] CoA disconnectSession error {$customerLabel}: " . $e->getMessage());
                }
            }

            $coaPairs = [];
            foreach ($targets as $targetUser) {
                $tKey = mb_strtolower($targetUser);
                if (!empty($coaAckUsers[$tKey])) {
                    continue;
                }
                foreach ($nasTargets as $nasId => $entry) {
                    if (!empty($apiKickedNasIds[$nasId])) {
                        continue;
                    }
                    $coaPairs[] = ['nas' => $entry['nas'], 'username' => $targetUser, 'key' => $tKey];
                }
            }
            foreach ($this->runConcurrentDisconnectPairs($coaPairs, $customerLabel) as $ackedKey) {
                $summary['coa_kicked']++;
                $coaAckUsers[$ackedKey] = true;
            }
        }

        // Jika belum ada sesi yang terputus di NAS prioritas dan masih ada NAS company lain (roaming Hotspot),
        // jalankan fallback RouterOS API (cookie-first) lalu CoA paralel ke NAS tersisa.
        if ($summary['coa_kicked'] === 0 && $summary['api_kicked'] === 0 && !empty($fallbackNasTargets)) {
            $kickViaRouterApi($fallbackNasTargets);

            if ($summary['api_kicked'] === 0 && $this->enabled()) {
                $fallbackPairs = [];
                foreach ($targets as $targetUser) {
                    $tKey = mb_strtolower($targetUser);
                    foreach ($fallbackNasTargets as $nasId => $entry) {
                        if (!empty($apiKickedNasIds[$nasId])) {
                            continue;
                        }
                        $fallbackPairs[] = ['nas' => $entry['nas'], 'username' => $targetUser, 'key' => $tKey];
                    }
                }
                $summary['coa_kicked'] += count($this->runConcurrentDisconnectPairs($fallbackPairs, $customerLabel));
            }
        }

        // Layer 3: Tutup sesi online di radacct (case-insensitive, jangan sentuh PPPoE jika $includePpp = false) & bersihkan cache live
        if ($this->enabled()) {
            try {
                $closeQuery = RadAcct::online()
                    ->whereIn(DB::raw('LOWER(TRIM(username))'), $targetLowers);
                if (!$includePpp) {
                    $closeQuery->whereRaw("UPPER(COALESCE(framedprotocol, '')) != 'PPP'");
                }
                $summary['radacct_closed'] = $closeQuery->update([
                    'acctstoptime' => now(),
                    'acctterminatecause' => $terminateCause,
                ]);
            } catch (\Throwable $e) {
                Log::warning("[RADIUS] Gagal menutup radacct {$customerLabel}: " . $e->getMessage());
            }
        }

        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v3');
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v3:stale');
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v2');
        \Illuminate\Support\Facades\Cache::forget('live_connection_sessions_v1');

        $summary['kicked'] = max($summary['coa_kicked'], $summary['api_kicked']);

        Log::info("[RADIUS] Force disconnect selesai untuk {$customerLabel}", [
            'usernames' => $targets,
            'include_ppp' => $includePpp,
            'terminate_cause' => $terminateCause,
            'summary' => $summary,
        ]);

        return $summary;
    }

    /**
     * Send RADIUS CoA Disconnect-Request packets concurrently across multiple (NAS, username) pairs.
     *
     * @param array<int, array{nas: Nas, username: string, key: string}> $pairs
     * @return array<int, string> List of matched lowercase username keys that returned Disconnect-ACK
     */
    private function runConcurrentDisconnectPairs(array $pairs, string $customerLabel): array
    {
        if (empty($pairs)) {
            return [];
        }

        $ackedKeys = [];
        $validJobs = [];
        foreach ($pairs as $pair) {
            /** @var Nas $nas */
            $nas = $pair['nas'];
            $ip = $nas->vpn_ip ?: $nas->nasname;
            if (!$ip || $ip === '0.0.0.0' || str_contains($ip, '/')) {
                continue;
            }
            $validJobs[] = [
                'nas' => $nas,
                'ip' => $ip,
                'port' => $nas->coa_port ?: 3799,
                'username' => $pair['username'],
                'key' => $pair['key'],
            ];
        }

        if (empty($validJobs)) {
            return [];
        }

        if (count($validJobs) === 1 || static::class !== self::class) {
            foreach ($validJobs as $job) {
                try {
                    if ($this->sendDisconnectToNas($job['nas'], $job['username'], null, $job['ip'])) {
                        $ackedKeys[] = $job['key'];
                    }
                } catch (\Throwable $e) {
                    Log::warning("[RADIUS] CoA sendDisconnectToNas error {$customerLabel}: " . $e->getMessage());
                }
            }
            return $ackedKeys;
        }

        $radclient = config('radius.radclient', '/usr/bin/radclient');
        try {
            $poolResults = Process::pool(function (\Illuminate\Process\Pool $pool) use ($validJobs, $radclient) {
                foreach ($validJobs as $idx => $job) {
                    $attrs = "User-Name = \"" . addslashes($job['username']) . "\"\n";
                    $pool->as((string) $idx)
                        ->timeout(4)
                        ->input($attrs)
                        ->command([$radclient, '-r', '1', '-t', '1', "{$job['ip']}:{$job['port']}", 'disconnect', $job['nas']->secret]);
                }
            })->start()->wait();

            foreach ($validJobs as $idx => $job) {
                $res = $poolResults[(string) $idx] ?? null;
                $ok = $res && $res->successful() && str_contains($res->output(), 'Disconnect-ACK');
                if ($ok) {
                    $ackedKeys[] = $job['key'];
                    Log::info("[RADIUS] Disconnect {$job['username']} pada NAS {$job['ip']}:{$job['port']} BERHASIL (Disconnect-ACK).");
                }
            }
        } catch (\Throwable $e) {
            Log::warning("[RADIUS] CoA pool error {$customerLabel}: " . $e->getMessage());
        }

        return $ackedKeys;
    }

    /**
     * Restart VizBillRadius (diperlukan agar perubahan tabel "nas" terbaca).
     *
     * @return array{0: bool, 1: string}
     */
    public function restartServer(): array
    {
        $result = Process::timeout(30)->run(config('radius.restart_command'));

        return [$result->successful(), trim($result->output() . ' ' . $result->errorOutput())];
    }

    // â”€â”€ Full Sync â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    /**
     * Sinkron ulang seluruh data ke RADIUS (dipakai saat setup awal / cutover migrasi / perbaikan).
     * Bila $companyId diberikan (> 0), sinkronisasi diisolasi khusus perusahaan target tersebut.
     *
     * @return array<string,int>
     */
    public function syncAll(?int $companyId = null): array
    {
        $runner = function (): array {
            $stats = ['packages' => 0, 'voucher_profiles' => 0, 'customers' => 0, 'vouchers' => 0];

            $this->syncIsolirGroup();

            foreach (InternetPackage::all() as $package) {
                $this->syncPackage($package);
                $stats['packages']++;
            }

            foreach (VoucherProfile::all() as $profile) {
                $this->syncVoucherProfile($profile);
                $stats['voucher_profiles']++;
            }

            Customer::with(['ont', 'package'])->whereHas('ont')->chunkById(200, function ($customers) use (&$stats) {
                foreach ($customers as $customer) {
                    $this->syncCustomer($customer);
                    $stats['customers']++;
                }
            });

            Voucher::whereNotNull('username')->chunkById(500, function ($vouchers) use (&$stats) {
                $this->syncVouchers($vouchers);
                $stats['vouchers'] += $vouchers->count();
            });

            return $stats;
        };

        if ($companyId && $companyId > 0) {
            return \App\Models\Company::scoped($companyId, $runner);
        }

        return $runner();
    }

    /**
     * Eksekusi sinkronisasi massal dengan validasi status layanan RADIUS & format ringkasan hasil.
     *
     * @return array{success:bool, message:string, stats?:array<string,int>}
     */
    public function syncAllForCutover(?int $companyId = null): array
    {
        if (!$this->enabled()) {
            return [
                'success' => false,
                'message' => 'Integrasi VizBillRadius belum diaktifkan pada konfigurasi server (RADIUS_ENABLED=false).',
            ];
        }

        $stats = $this->syncAll($companyId);
        $scopeLabel = ($companyId && $companyId > 0)
            ? (\App\Models\Company::findSafe($companyId)?->brand_name ?: \App\Models\Company::findSafe($companyId)?->name ?: "Perusahaan #{$companyId}")
            : 'Seluruh Perusahaan';

        try {
            \App\Models\AuditLog::createLog(
                'Bulk Sync RADIUS',
                new Customer(),
                null,
                'synced',
                "Sync Massal RADIUS ({$scopeLabel}): {$stats['packages']} paket, {$stats['voucher_profiles']} profil voucher, {$stats['customers']} pelanggan, {$stats['vouchers']} voucher."
            );
        } catch (\Throwable $e) {
            Log::warning('[RADIUS Bulk Sync] Gagal catat AuditLog: ' . $e->getMessage());
        }

        return [
            'success' => true,
            'stats' => $stats,
            'message' => "Sync RADIUS ({$scopeLabel}) selesai: {$stats['customers']} pelanggan, {$stats['packages']} paket, {$stats['voucher_profiles']} profil voucher, dan {$stats['vouchers']} voucher berhasil disinkronkan.",
        ];
    }

    // â”€â”€ Helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    /**
     * Ubah durasi format MikroTik ("30m", "1h", "1d12h", "1w") atau teks Indonesia ("1 jam", "30 menit", "1 hari") ke detik.
     */
    public static function parseDuration(?string $duration): ?int
    {
        if (!$duration || VoucherProfile::isUnlimitedDuration($duration)) {
            return null;
        }

        $duration = strtolower(trim($duration));
        if (ctype_digit($duration)) {
            return (int) $duration; // angka polos dianggap detik
        }

        // Dukung padanan kata Indonesia
        $duration = str_replace(
            ['minggu', 'hari', 'jam', 'menit', 'detik', 'bulan'],
            ['w', 'd', 'h', 'm', 's', '30d'],
            $duration
        );

        preg_match_all('/(\d+)\s*([wdhms])/', $duration, $matches, PREG_SET_ORDER);
        if (!$matches) {
            return null;
        }

        $units = ['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];
        $seconds = 0;
        foreach ($matches as [, $value, $unit]) {
            $seconds += (int) $value * $units[$unit];
        }

        return $seconds ?: null;
    }

    /**
     * Audit seluruh sesi online di RadAcct.
     * Jika sesi aktif untuk suatu username melebihi Port-Limit / Simultaneous-Use yang diizinkan (misal diset 5 tapi ada 6 sesi),
     * putuskan sesi yang melebihi batas via paket CoA Disconnect.
     */
    public function auditSimultaneousSessions(): int
    {
        try {
            $onlineSessions = RadAcct::online()->get()->groupBy('username');
            if ($onlineSessions->isEmpty()) {
                return 0;
            }

            $kicked = 0;
            foreach ($onlineSessions as $username => $sessions) {
                // Cari group user dari RadUserGroup
                $userGroup = RadUserGroup::where('username', $username)->first();
                if (!$userGroup) {
                    continue;
                }

                // Cari batas limit simultan dari RadGroupReply (Port-Limit) atau RadGroupCheck (Simultaneous-Use)
                $limitAttr = RadGroupReply::where('groupname', $userGroup->groupname)
                    ->where('attribute', 'Port-Limit')
                    ->first();

                if (!$limitAttr) {
                    $limitAttr = RadGroupCheck::where('groupname', $userGroup->groupname)
                        ->where('attribute', 'Simultaneous-Use')
                        ->first();
                }

                $maxLimit = $limitAttr ? (int) $limitAttr->value : 1;
                if ($maxLimit <= 0) {
                    $maxLimit = 1;
                }

                if ($sessions->count() > $maxLimit) {
                    // Ada sesi melebihi kuota! Urutkan sesi dari yang terbaru ke terlama
                    $sorted = $sessions->sortByDesc('acctstarttime');
                    $excess = $sorted->slice($maxLimit);

                    foreach ($excess as $session) {
                        $this->disconnectSession($session);
                        $session->acctstoptime = now();
                        $session->acctterminatecause = 'Simultaneous-Limit-Exceeded';
                        $session->save();
                        $kicked++;
                    }
                }
            }

            return $kicked;
        } catch (\Throwable $e) {
            Log::warning("[RADIUS] Audit simultaneous sessions error: " . $e->getMessage());
            return 0;
        }
    }
}
