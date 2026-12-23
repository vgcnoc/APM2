<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ont;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Support\NasAddress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Layanan Mirror PPPoE Secret & Hotspot User Lokal + Auto-Failover RADIUS pada MikroTik.
 *
 * Prinsip anti-konflik:
 * - Mode normal ('standby'): seluruh akun [VIZBILL-BACKUP:*] (/ppp/secret & /ip/hotspot/user)
 *   disimpan dengan disabled=yes sehingga autentikasi tetap 100% masuk FreeRADIUS
 *   (monitoring sesi, kuota voucher, & isolir RADIUS tetap utuh).
 * - Mode darurat ('failover_active') atau saat Watchdog RouterOS mendeteksi RADIUS down:
 *   hanya akun [VIZBILL-BACKUP:AKTIF] yang di-enable sementara.
 *   Pelanggan terisolir ditandai [VIZBILL-BACKUP:ISOLIR] dan selalu tetap disabled=yes.
 */
class PppSecretBackupService
{
    public const COMMENT_ACTIVE_PREFIX = 'VIZBILL-BACKUP:AKTIF';
    public const COMMENT_ISOLIR_PREFIX = 'VIZBILL-BACKUP:ISOLIR';
    public const WATCHDOG_SCHEDULER_NAME = 'vizbillradiusbackup';

    public function __construct(protected RouterOsApiClient $routerOs) {}

    /**
     * Helper scope perusahaan (company_id=1 juga mencakup record lama dengan company_id NULL).
     */
    protected function scopeCompany($query, int $companyId)
    {
        return $query->where(function ($q) use ($companyId) {
            $q->where('company_id', $companyId);
            if ($companyId === 1) {
                $q->orWhereNull('company_id');
            }
        });
    }

    /**
     * Tentukan daftar router tujuan milik customer (berdasarkan company_id + area_id).
     */
    public function routersForCustomer(Customer $customer): Collection
    {
        $companyId = (int) ($customer->company_id ?: 1);
        $routers = $this->scopeCompany(Router::withoutGlobalScopes()->with('nas'), $companyId)
            ->where('local_backup_enabled', true)
            ->get();

        if ($routers->isEmpty()) {
            return collect();
        }

        if ($routers->count() === 1) {
            $single = $routers->first();
            if (!$single->area_id || !$customer->area_id || (int) $single->area_id === (int) $customer->area_id) {
                return collect([$single]);
            }
            // Jika perusahaan cuma punya 1 router dan area pelanggan belum punya router khusus, cakupan ikut router tunggal tsb
            $hasOtherRouterForCompany = $this->scopeCompany(Router::withoutGlobalScopes(), $companyId)
                ->where('id', '!=', $single->id)
                ->exists();
            if (!$hasOtherRouterForCompany) {
                return collect([$single]);
            }
            return collect();
        }

        $areaRouters = $routers->filter(fn ($r) => $customer->area_id && (int) $r->area_id === (int) $customer->area_id);
        if ($areaRouters->isNotEmpty()) {
            return $areaRouters->values();
        }

        return $routers->filter(fn ($r) => empty($r->area_id))->values();
    }

    /**
     * Ambil seluruh router perusahaan yang mengaktifkan backup lokal Hotspot.
     */
    public function routersForCompanyHotspot(int $companyId): Collection
    {
        $query = $this->scopeCompany(Router::withoutGlobalScopes()->with('nas'), $companyId)
            ->where('local_backup_enabled', true);

        if (Schema::hasColumn('routers', 'local_backup_hotspot_enabled')) {
            $query->where(function ($q) {
                $q->where('local_backup_hotspot_enabled', true)
                  ->orWhereNull('local_backup_hotspot_enabled');
            });
        }

        return $query->get();
    }

    /**
     * Ambil seluruh pelanggan PPPoE milik perusahaan/area yang dicakup oleh router ini.
     */
    public function resolveCustomersForRouter(Router $router): Collection
    {
        $companyId = (int) ($router->company_id ?: 1);
        $companyRouterCount = $this->scopeCompany(Router::withoutGlobalScopes(), $companyId)->count();

        $query = $this->scopeCompany(Customer::withoutGlobalScopes()->with(['onts', 'ont', 'package']), $companyId)
            ->whereNotIn('status', ['terminated', 'canceled', 'rejected'])
            ->whereHas('onts', function ($oq) {
                $oq->whereNotNull('pppoe_user')->where('pppoe_user', '!=', '')
                   ->whereNotNull('pppoe_password')->where('pppoe_password', '!=', '');
            });

        if ($router->area_id && $companyRouterCount > 1) {
            $query->where('area_id', $router->area_id);
        }

        return $query->get();
    }

    /**
     * Ambil seluruh pelanggan berakun Hotspot (Paket Hotspot atau Add-on Free Hotspot) untuk router ini.
     */
    public function resolveHotspotCustomersForRouter(Router $router): Collection
    {
        $companyId = (int) ($router->company_id ?: 1);
        $companyRouterCount = $this->scopeCompany(Router::withoutGlobalScopes(), $companyId)->count();

        $query = $this->scopeCompany(Customer::withoutGlobalScopes()->with(['onts', 'ont', 'package']), $companyId)
            ->whereNotIn('status', ['terminated', 'canceled', 'rejected'])
            ->whereHas('onts', function ($oq) {
                $oq->whereNotNull('hotspot_user')->where('hotspot_user', '!=', '')
                   ->whereNotNull('hotspot_password')->where('hotspot_password', '!=', '');
            });

        if ($router->area_id && $companyRouterCount > 1) {
            $query->where('area_id', $router->area_id);
        }

        return $query->get();
    }

    /**
     * Cek status layanan pelanggan aktif secara billing (belum isolir/suspend/disabled).
     */
    public function isCustomerServiceActive(Customer $customer): bool
    {
        if ($customer->connection_disabled) {
            return false;
        }
        if ($customer->service_status === 'isolir') {
            return false;
        }
        return $customer->status === 'active';
    }

    /**
     * Cek apakah pelanggan boleh login via backup PPPoE lokal saat RADIUS darurat down.
     */
    public function isCustomerEligibleActive(Customer $customer): bool
    {
        if ($customer->package && strtolower((string) ($customer->package->access_mode ?? '')) === 'hotspot') {
            return false;
        }
        return $this->isCustomerServiceActive($customer);
    }

    /**
     * Cek apakah pelanggan/ONT adalah paket Hotspot Berlangganan (bukan PPPoE).
     */
    public function isHotspotPackageCustomer(Customer $customer, ?Ont $ont = null): bool
    {
        $ont = $ont ?? $customer->ont;
        return strtolower((string) ($customer->package?->access_mode ?? '')) === 'hotspot'
            || str_contains(strtoupper((string) ($ont?->access_mode ?? '')), 'HOTSPOT')
            || strtoupper((string) ($ont?->access_mode ?? '')) === 'MEMBER';
    }

    /**
     * Format comment terstandar agar Watchdog RouterOS dapat membedakan pelanggan aktif vs terisolir.
     */
    public static function buildSecretComment(Customer $customer, bool $eligibleActive): string
    {
        $prefix = $eligibleActive ? self::COMMENT_ACTIVE_PREFIX : self::COMMENT_ISOLIR_PREFIX;
        $safeName = preg_replace('/[\r\n"]+/', ' ', trim((string) ($customer->name ?: $customer->customer_code)));
        return mb_substr("{$prefix} CID:{$customer->id} | {$safeName}", 0, 180);
    }

    /**
     * Format comment terstandar untuk /ip/hotspot/user.
     */
    public static function buildHotspotComment(string $tag, string $label, bool $eligibleActive): string
    {
        $prefix = $eligibleActive ? self::COMMENT_ACTIVE_PREFIX : self::COMMENT_ISOLIR_PREFIX;
        $safeLabel = preg_replace('/[\r\n"]+/', ' ', trim($label));
        return mb_substr("{$prefix} {$tag} | {$safeLabel}", 0, 180);
    }

    /**
     * Cek apakah comment MikroTik menandakan entri backup milik VizBill.
     */
    public static function isBackupComment(?string $comment): bool
    {
        $c = (string) ($comment ?? '');
        return str_starts_with($c, self::COMMENT_ACTIVE_PREFIX)
            || str_starts_with($c, self::COMMENT_ISOLIR_PREFIX)
            || str_starts_with($c, '[VIZBILL-BACKUP]');
    }

    /**
     * Format rate-limit yang valid untuk MikroTik (mis. "15M/15M").
     */
    public static function resolvePackageRateLimit(Customer $customer): ?string
    {
        $pkg = $customer->package;
        if (!$pkg) {
            return null;
        }
        $raw = trim((string) ($pkg->rate_limit ?? ''));
        if ($raw !== '') {
            return $raw;
        }
        $speed = (int) ($pkg->speed_mbps ?? 0);
        return $speed > 0 ? "{$speed}M/{$speed}M" : null;
    }

    /**
     * Ubah detik ke format durasi MikroTik yang ringkas & kanonik (mis. 30d, 1h30m, 45m20s).
     */
    public static function formatMikrotikDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0s';
        }
        $rem = $seconds;
        $days = intdiv($rem, 86400);
        $rem %= 86400;
        $hours = intdiv($rem, 3600);
        $rem %= 3600;
        $mins = intdiv($rem, 60);
        $secs = $rem % 60;

        $out = '';
        if ($days > 0) {
            $out .= "{$days}d";
        }
        if ($hours > 0) {
            $out .= "{$hours}h";
        }
        if ($mins > 0) {
            $out .= "{$mins}m";
        }
        if ($secs > 0) {
            $out .= "{$secs}s";
        }

        return $out !== '' ? $out : '1s';
    }

    /**
     * Parse durasi dari RouterOS (mendukung "1h30m", "4w2d", "1d 02:30:00", "00:45:00", "none", "0s").
     */
    public static function parseMikrotikDurationSeconds(?string $value): ?int
    {
        $raw = strtolower(trim((string) $value));
        if ($raw === '' || $raw === 'none' || $raw === '0s' || $raw === '00:00:00' || $raw === '0') {
            return null;
        }

        $total = 0;
        if (preg_match('/(\d+)\s*w/', $raw, $m)) {
            $total += ((int) $m[1]) * 604800;
        }
        if (preg_match('/(\d+)\s*d/', $raw, $m)) {
            $total += ((int) $m[1]) * 86400;
        }
        if (preg_match('/(\d+)\s*:\s*(\d{1,2})\s*:\s*(\d{1,2})/', $raw, $m)) {
            $total += (((int) $m[1]) * 3600) + (((int) $m[2]) * 60) + ((int) $m[3]);
            return $total > 0 ? $total : null;
        }

        $parsed = RadiusService::parseDuration($raw);
        return $parsed && $parsed > 0 ? $parsed : ($total > 0 ? $total : null);
    }

    /**
     * Hitung sisa detik voucher aktif sebelum kadaluarsa (null = unlimited; 0 = habis/expired).
     */
    public static function resolveVoucherRemainingSeconds(Voucher $voucher, int $radacctUsedSeconds = 0): ?int
    {
        $profile = $voucher->profile;
        if (!$profile || $profile->isUnlimited() || $profile->is_customer_free || $profile->duration === 'Mengikuti Pelanggan') {
            return null;
        }

        $durationLimit = RadiusService::parseDuration($profile->duration);
        if (!$durationLimit || $durationLimit <= 0) {
            return null;
        }

        $remainingByAcct = $durationLimit - max(0, $radacctUsedSeconds);
        if ($remainingByAcct <= 0) {
            return 0;
        }

        if ($voucher->status === 'used' && $voucher->used_at) {
            $expiresAt = Carbon::parse($voucher->used_at)->addSeconds($durationLimit);
            $remainingWall = now()->diffInSeconds($expiresAt, false);
            if ($remainingWall <= 0) {
                return 0;
            }
            return min($remainingByAcct, $remainingWall);
        }

        return $remainingByAcct;
    }

    /**
     * Buka koneksi RouterOS API ke router dari relasi NAS-nya.
     */
    protected function connectRouter(Router $router, float $timeout = 6.0): void
    {
        $router->loadMissing('nas');
        $nas = $router->nas;
        if (!$nas || !$nas->apiHost() || !$nas->api_user || !$nas->api_password) {
            throw new RuntimeException('Kredensial API atau host NAS router belum lengkap.');
        }

        $port = (int) ($router->api_port ?: 8728);
        $this->routerOs->connect($nas->apiHost(), $port, $nas->api_user, (string) $nas->api_password, $timeout);
    }

    /**
     * Pastikan PPP Profile backup per rate-limit paket tersedia agar bandwidth lokal sesuai paket pelanggan.
     */
    protected function ensureBackupProfile(array &$existingProfiles, ?string $baseProfileName, ?string $rateLimit): string
    {
        $fallback = $baseProfileName ?: 'default';
        if (!$rateLimit) {
            return $fallback;
        }

        $slug = preg_replace('/[^A-Za-z0-9._-]+/', '-', $rateLimit);
        $profileName = trim("VIZBILL-BK-{$slug}", '-');
        if (strlen($profileName) > 48) {
            $profileName = substr($profileName, 0, 48);
        }

        $baseProps = $existingProfiles[$fallback] ?? [];
        $attrs = ['name' => $profileName, 'rate-limit' => $rateLimit, 'only-one' => 'default'];
        if (!empty($baseProps['local-address'])) {
            $attrs['local-address'] = $baseProps['local-address'];
        }
        if (!empty($baseProps['remote-address'])) {
            $attrs['remote-address'] = $baseProps['remote-address'];
        }

        if (isset($existingProfiles[$profileName])) {
            $cur = $existingProfiles[$profileName];
            $needsUpdate = (($cur['rate-limit'] ?? '') !== $rateLimit)
                || (!empty($attrs['local-address']) && ($cur['local-address'] ?? '') !== $attrs['local-address'])
                || (!empty($attrs['remote-address']) && ($cur['remote-address'] ?? '') !== $attrs['remote-address']);
            if ($needsUpdate && !empty($cur['.id'])) {
                $setAttrs = ['.id' => $cur['.id'], 'rate-limit' => $rateLimit];
                if (!empty($attrs['local-address'])) {
                    $setAttrs['local-address'] = $attrs['local-address'];
                }
                if (!empty($attrs['remote-address'])) {
                    $setAttrs['remote-address'] = $attrs['remote-address'];
                }
                $this->routerOs->command('/ppp/profile/set', $setAttrs);
                $existingProfiles[$profileName] = array_merge($cur, $setAttrs);
            }
            return $profileName;
        }

        try {
            $this->routerOs->command('/ppp/profile/add', $attrs);
            $existingProfiles[$profileName] = $attrs;
            return $profileName;
        } catch (Throwable $e) {
            Log::warning('[PppSecretBackup] Gagal buat PPP profile backup, gunakan fallback', [
                'profile' => $profileName,
                'error' => $e->getMessage(),
            ]);
            return $fallback;
        }
    }

    /**
     * Pastikan Hotspot User Profile backup tersedia dengan rate-limit & shared-users yang sesuai.
     */
    protected function ensureHotspotBackupProfile(array &$existingProfiles, ?string $baseProfileName, ?string $rateLimit, int $sharedUsers): string
    {
        $fallback = $baseProfileName ?: 'default';
        $shared = max(1, $sharedUsers);
        $rateTrim = trim((string) ($rateLimit ?? ''));

        $profileName = "VIZBILL-HSBK-{$shared}u";
        if ($rateTrim !== '') {
            $slug = preg_replace('/[^A-Za-z0-9._-]+/', '-', $rateTrim);
            $profileName = trim("VIZBILL-HSBK-{$shared}u-{$slug}", '-');
        }
        if (strlen($profileName) > 48) {
            $profileName = substr($profileName, 0, 48);
        }

        $baseProps = $existingProfiles[$fallback] ?? [];
        $attrs = [
            'name' => $profileName,
            'shared-users' => (string) $shared,
            'keepalive-timeout' => $baseProps['keepalive-timeout'] ?? '2m',
            'mac-cookie-timeout' => $baseProps['mac-cookie-timeout'] ?? '1w',
        ];
        if ($rateTrim !== '') {
            $attrs['rate-limit'] = $rateTrim;
        }

        if (isset($existingProfiles[$profileName])) {
            $cur = $existingProfiles[$profileName];
            $curRate = trim((string) ($cur['rate-limit'] ?? ''));
            $curShared = (string) ($cur['shared-users'] ?? '');
            if (($curRate !== $rateTrim || $curShared !== (string) $shared) && !empty($cur['.id'])) {
                $setAttrs = [
                    '.id' => $cur['.id'],
                    'shared-users' => (string) $shared,
                    'rate-limit' => $rateTrim,
                ];
                $this->routerOs->command('/ip/hotspot/user/profile/set', $setAttrs);
                $existingProfiles[$profileName] = array_merge($cur, $setAttrs);
            }
            return $profileName;
        }

        try {
            $this->routerOs->command('/ip/hotspot/user/profile/add', $attrs);
            $existingProfiles[$profileName] = $attrs;
            return $profileName;
        } catch (Throwable $e) {
            Log::warning('[PppSecretBackup] Gagal buat Hotspot profile backup, gunakan fallback', [
                'profile' => $profileName,
                'error' => $e->getMessage(),
            ]);
            return $fallback;
        }
    }

    /**
     * Ambil daftar seluruh akun Hotspot yang harus di-mirror ke router (Pelanggan Hotspot, Free Hotspot, & Voucher Aktif).
     *
     * @return array{targets: array<string, array>, stats: array<string, int>}
     */
    public function resolveHotspotTargetsForRouter(Router $router): array
    {
        $companyId = (int) ($router->company_id ?: 1);
        $targets = [];
        $protectedPppoe = [];
        $stats = ['customer_hotspot' => 0, 'free_hotspot' => 0, 'vouchers' => 0, 'skipped' => 0];

        // Kumpulkan username PPPoE perusahaan agar voucher tidak pernah menimpa akun PPPoE pelanggan
        $pppoeUsers = Ont::withoutGlobalScopes()
            ->whereNotNull('pppoe_user')->where('pppoe_user', '!=', '')
            ->whereHas('customer', function ($cq) use ($companyId) {
                $this->scopeCompany($cq, $companyId);
            })
            ->pluck('pppoe_user');
        foreach ($pppoeUsers as $pu) {
            $norm = strtolower(trim((string) $pu));
            if ($norm !== '') {
                $protectedPppoe[$norm] = true;
            }
        }

        $freeProfile = VoucherProfile::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_customer_free', true)
            ->first()
            ?: VoucherProfile::withoutGlobalScopes()->where('is_customer_free', true)->first();
        $customers = $this->resolveHotspotCustomersForRouter($router);

        // Pass 1: Pelanggan Paket Hotspot Berlangganan
        foreach ($customers as $customer) {
            foreach ($customer->onts as $ont) {
                if (!$this->isHotspotPackageCustomer($customer, $ont)) {
                    continue;
                }
                $username = trim((string) ($ont->hotspot_user ?? ''));
                $password = (string) ($ont->hotspot_password ?? '');
                if ($username === '' || $password === '' || strtolower($username) === 'default-trial' || InstantExternalMigrationService::isMaskedRouterOsPassword($password)) {
                    $stats['skipped']++;
                    continue;
                }
                $key = strtolower($username);
                $eligibleActive = $this->isCustomerServiceActive($customer);
                $targets[$key] = [
                    'username' => $username,
                    'password' => $password,
                    'rate_limit' => self::resolvePackageRateLimit($customer),
                    'shared_users' => max(1, (int) ($customer->package?->shared_device ?? 1)),
                    'limit_uptime' => null,
                    'eligible_active' => $eligibleActive,
                    'comment' => self::buildHotspotComment("HS-CID:{$customer->id}", (string) ($customer->name ?: $customer->customer_code), $eligibleActive),
                    'source' => 'customer_hotspot',
                ];
                $stats['customer_hotspot']++;
            }
        }

        // Pass 2: Pelanggan PPPoE dengan Add-on Free Hotspot
        foreach ($customers as $customer) {
            foreach ($customer->onts as $ont) {
                if ($this->isHotspotPackageCustomer($customer, $ont) || !$ont->free_hotspot) {
                    continue;
                }
                $username = trim((string) ($ont->hotspot_user ?? ''));
                $password = (string) ($ont->hotspot_password ?? '');
                if ($username === '' || $password === '' || strtolower($username) === 'default-trial' || InstantExternalMigrationService::isMaskedRouterOsPassword($password)) {
                    $stats['skipped']++;
                    continue;
                }
                $pppoe = trim((string) ($ont->pppoe_user ?? ''));
                if ($pppoe !== '' && strcasecmp($pppoe, $username) === 0) {
                    $stats['skipped']++;
                    continue;
                }
                $key = strtolower($username);
                if (isset($targets[$key])) {
                    continue;
                }
                $eligibleActive = $this->isCustomerServiceActive($customer);
                $rate = trim((string) ($freeProfile?->limit_rate ?? '')) ?: self::resolvePackageRateLimit($customer);
                $targets[$key] = [
                    'username' => $username,
                    'password' => $password,
                    'rate_limit' => $rate,
                    'shared_users' => $freeProfile ? $freeProfile->sessionLimit() : 1,
                    'limit_uptime' => null,
                    'eligible_active' => $eligibleActive,
                    'comment' => self::buildHotspotComment("HS-FREE:{$customer->id}", (string) ($customer->name ?: $customer->customer_code), $eligibleActive),
                    'source' => 'free_hotspot',
                ];
                $stats['free_hotspot']++;
            }
        }

        // Pass 3: Voucher Hotspot Aktif (belum expired & sisa durasi > 0)
        $includeVouchers = (bool) ($router->local_backup_hotspot_vouchers ?? true);
        if ($includeVouchers && Schema::hasTable('vouchers') && Schema::hasTable('voucher_profiles')) {
            $maxVouchers = max(100, (int) config('radius.local_backup_max_vouchers', 2000));
            $voucherQuery = $this->scopeCompany(
                Voucher::withoutGlobalScopes()->with(['profile', 'customer']),
                $companyId
            )
                ->where('is_active', true)
                ->where('status', '!=', 'expired')
                ->whereNotNull('username')
                ->where('username', '!=', '');

            if (Schema::hasColumn('vouchers', 'is_renewal_archive')) {
                $voucherQuery->where(function ($q) {
                    $q->where('is_renewal_archive', false)->orWhereNull('is_renewal_archive');
                });
            }

            $vouchers = $voucherQuery
                ->orderByDesc('used_at')
                ->orderByDesc('id')
                ->limit($maxVouchers)
                ->get();

            $usedByUsername = $this->fetchRadacctUsedSeconds($vouchers->pluck('username')->all());

            foreach ($vouchers as $voucher) {
                $username = trim((string) $voucher->username);
                $password = (string) ($voucher->password ?: $username);
                $key = strtolower($username);

                if ($username === '' || $key === 'default-trial' || InstantExternalMigrationService::isMaskedRouterOsPassword($password)) {
                    $stats['skipped']++;
                    continue;
                }
                if (isset($targets[$key]) || isset($protectedPppoe[$key])) {
                    continue;
                }

                // Voucher gratis terikat pelanggan mengikuti status aktif/isolir pelanggan
                $eligibleActive = true;
                if ($voucher->customer_id && $voucher->customer) {
                    if ($voucher->customer->connection_disabled) {
                        $eligibleActive = false;
                    } elseif ($voucher->is_free && $voucher->profile?->is_customer_free && !$this->isCustomerServiceActive($voucher->customer)) {
                        $eligibleActive = false;
                    }
                }

                $remaining = self::resolveVoucherRemainingSeconds($voucher, (int) ($usedByUsername[$key] ?? 0));
                if ($remaining !== null && $remaining <= 0) {
                    $stats['skipped']++;
                    continue;
                }

                $profileName = (string) ($voucher->profile?->name ?: 'Voucher');
                $targets[$key] = [
                    'username' => $username,
                    'password' => $password,
                    'rate_limit' => trim((string) ($voucher->profile?->limit_rate ?? '')) ?: null,
                    'shared_users' => $voucher->profile ? $voucher->profile->sessionLimit() : 1,
                    'limit_uptime' => $remaining,
                    'eligible_active' => $eligibleActive,
                    'comment' => self::buildHotspotComment("VCR:{$voucher->id}", $profileName, $eligibleActive),
                    'source' => 'voucher',
                ];
                $stats['vouchers']++;
            }
        }

        return ['targets' => $targets, 'stats' => $stats];
    }

    /**
     * Ambil total detik pemakaian dari radacct untuk daftar username (aman bila tabel belum ada).
     *
     * @return array<string, int>
     */
    protected function fetchRadacctUsedSeconds(array $usernames): array
    {
        $clean = array_values(array_unique(array_filter(array_map(fn ($u) => strtolower(trim((string) $u)), $usernames))));
        if (empty($clean)) {
            return [];
        }

        $used = [];
        try {
            $conn = config('radius.connection', 'radius');
            if (!Schema::connection($conn)->hasTable('radacct')) {
                return [];
            }
            foreach (array_chunk($clean, 250) as $chunk) {
                $rows = RadAcct::whereRaw('LOWER(username) IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk)
                    ->get(['username', 'acctsessiontime', 'acctstarttime', 'acctupdatetime', 'acctstoptime']);
                foreach ($rows as $row) {
                    $k = strtolower(trim((string) $row->username));
                    $used[$k] = ($used[$k] ?? 0) + $row->liveSessionTime();
                }
            }
        } catch (Throwable $ignored) {
            return [];
        }

        return $used;
    }

    /**
     * Sinkronkan seluruh akun Hotspot (/ip/hotspot/user) pada koneksi RouterOS yang sudah terbuka.
     */
    protected function syncHotspotOnOpenConnection(Router $router, bool $isFailoverActive): array
    {
        $hotspotEnabled = (bool) ($router->local_backup_hotspot_enabled ?? true);
        $resolved = $hotspotEnabled
            ? $this->resolveHotspotTargetsForRouter($router)
            : ['targets' => [], 'stats' => ['customer_hotspot' => 0, 'free_hotspot' => 0, 'vouchers' => 0, 'skipped' => 0]];
        $targets = $resolved['targets'];
        $stats = $resolved['stats'];

        $created = 0;
        $updated = 0;
        $isolated = 0;
        $cleaned = 0;

        try {
            $profRows = $this->routerOs->command('/ip/hotspot/user/profile/print', [
                '.proplist' => '.id,name,rate-limit,shared-users,keepalive-timeout,mac-cookie-timeout',
            ])['rows'] ?? [];
            $existingProfiles = [];
            foreach ($profRows as $p) {
                if (!empty($p['name'])) {
                    $existingProfiles[$p['name']] = $p;
                }
            }
            $baseProfile = isset($existingProfiles['VIZBILLRADIUS'])
                ? 'VIZBILLRADIUS'
                : (isset($existingProfiles['default']) ? 'default' : (array_key_first($existingProfiles) ?: 'default'));

            $userRows = $this->routerOs->command('/ip/hotspot/user/print', [
                '.proplist' => '.id,name,password,profile,limit-uptime,uptime,disabled,comment',
            ])['rows'] ?? [];
            $existingUsers = [];
            foreach ($userRows as $u) {
                if (!empty($u['name'])) {
                    $existingUsers[strtolower(trim((string) $u['name']))] = $u;
                }
            }

            foreach ($targets as $key => $item) {
                if (!$item['eligible_active']) {
                    $isolated++;
                }

                $targetProfile = $this->ensureHotspotBackupProfile(
                    $existingProfiles,
                    $baseProfile,
                    $item['rate_limit'],
                    (int) $item['shared_users']
                );
                $targetDisabled = ($isFailoverActive && $item['eligible_active']) ? 'no' : 'yes';
                $targetLimitSec = $item['limit_uptime'];
                $targetLimitStr = $targetLimitSec !== null ? self::formatMikrotikDuration((int) $targetLimitSec) : '0s';
                $existing = $existingUsers[$key] ?? null;

                if ($existing && !empty($existing['.id'])) {
                    $curDisabled = in_array(strtolower((string) ($existing['disabled'] ?? 'false')), ['true', 'yes', '1'], true) ? 'yes' : 'no';
                    $curLimitSec = self::parseMikrotikDurationSeconds($existing['limit-uptime'] ?? null);
                    $localUptimeSec = self::parseMikrotikDurationSeconds($existing['uptime'] ?? null) ?? 0;

                    $limitChanged = false;
                    $effectiveLimit = $targetLimitStr;
                    if ($targetLimitSec === null) {
                        $limitChanged = ($curLimitSec !== null);
                    } else {
                        // Saat failover aktif dan voucher sudah punya local uptime di router, pertahankan limit lama agar sisa lokal tidak ikut terpotong
                        if ($isFailoverActive && $localUptimeSec > 0 && $curLimitSec !== null && $curLimitSec >= $localUptimeSec) {
                            $effectiveLimit = (string) ($existing['limit-uptime'] ?? $targetLimitStr);
                        } else {
                            $limitChanged = ($curLimitSec === null) || (abs($curLimitSec - $targetLimitSec) > 60);
                        }
                    }

                    $needsSet = (($existing['password'] ?? '') !== $item['password'])
                        || (($existing['profile'] ?? '') !== $targetProfile)
                        || ($curDisabled !== $targetDisabled)
                        || (($existing['comment'] ?? '') !== $item['comment'])
                        || $limitChanged;

                    if ($needsSet) {
                        $setPayload = [
                            '.id' => $existing['.id'],
                            'password' => $item['password'],
                            'profile' => $targetProfile,
                            'disabled' => $targetDisabled,
                            'comment' => $item['comment'],
                        ];
                        if ($limitChanged) {
                            $setPayload['limit-uptime'] = $effectiveLimit;
                        }
                        $this->routerOs->command('/ip/hotspot/user/set', $setPayload);
                        $updated++;
                    }
                } else {
                    $addPayload = [
                        'name' => $item['username'],
                        'password' => $item['password'],
                        'profile' => $targetProfile,
                        'disabled' => $targetDisabled,
                        'comment' => $item['comment'],
                    ];
                    if ($targetLimitSec !== null) {
                        $addPayload['limit-uptime'] = $targetLimitStr;
                    }
                    $this->routerOs->command('/ip/hotspot/user/add', $addPayload);
                    $existingUsers[$key] = ['.id' => 'added', 'name' => $item['username']];
                    $created++;
                }
            }

            // Bersihkan orphan VIZBILL-BACKUP di /ip/hotspot/user
            foreach ($userRows as $u) {
                $name = trim((string) ($u['name'] ?? ''));
                $key = strtolower($name);
                if ($name === '' || $key === 'default-trial' || isset($targets[$key]) || empty($u['.id'])) {
                    continue;
                }
                if (self::isBackupComment($u['comment'] ?? '')) {
                    $this->routerOs->command('/ip/hotspot/user/remove', ['.id' => $u['.id']]);
                    $cleaned++;
                }
            }

            return [
                'total' => count($targets),
                'created' => $created,
                'updated' => $updated,
                'isolated' => $isolated,
                'cleaned' => $cleaned,
                'skipped' => $stats['skipped'],
                'customer_hotspot' => $stats['customer_hotspot'],
                'free_hotspot' => $stats['free_hotspot'],
                'vouchers' => $stats['vouchers'],
                'error' => null,
            ];
        } catch (Throwable $e) {
            Log::warning('[PppSecretBackup] syncHotspot failed (non-fatal if hotspot unused)', [
                'router_id' => $router->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'total' => 0,
                'created' => $created,
                'updated' => $updated,
                'isolated' => $isolated,
                'cleaned' => $cleaned,
                'skipped' => $stats['skipped'],
                'customer_hotspot' => $stats['customer_hotspot'],
                'free_hotspot' => $stats['free_hotspot'],
                'vouchers' => $stats['vouchers'],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Sinkronisasi penuh seluruh pelanggan PPPoE & Hotspot router ke lokal MikroTik (aman & idempotent).
     */
    public function syncRouter(Router $router, ?bool $forceFailoverActive = null, bool $autoEnableRouter = true): array
    {
        $isFailoverActive = $forceFailoverActive ?? ($router->local_backup_mode === 'failover_active');
        $customers = $this->resolveCustomersForRouter($router);

        $created = 0;
        $updated = 0;
        $isolated = 0;
        $skipped = 0;
        $cleaned = 0;

        try {
            $this->connectRouter($router, max(6.0, (float) config('radius.api_timeout', 5.0)));

            // 1. Sinkron PPPoE (/ppp/profile & /ppp/secret)
            $profRows = $this->routerOs->command('/ppp/profile/print', [
                '.proplist' => '.id,name,rate-limit,local-address,remote-address',
            ])['rows'] ?? [];
            $existingProfiles = [];
            foreach ($profRows as $p) {
                if (!empty($p['name'])) {
                    $existingProfiles[$p['name']] = $p;
                }
            }
            $baseProfile = isset($existingProfiles['VIZBILLRADIUS'])
                ? 'VIZBILLRADIUS'
                : (isset($existingProfiles['default']) ? 'default' : (array_key_first($existingProfiles) ?: 'default'));

            $secretRows = $this->routerOs->command('/ppp/secret/print', [
                '.proplist' => '.id,name,password,service,profile,disabled,comment',
            ])['rows'] ?? [];
            $existingSecrets = [];
            foreach ($secretRows as $s) {
                if (!empty($s['name'])) {
                    $existingSecrets[$s['name']] = $s;
                }
            }

            $activeBackupUsernames = [];
            foreach ($customers as $customer) {
                if ($customer->package && strtolower((string) ($customer->package->access_mode ?? '')) === 'hotspot') {
                    continue;
                }
                $eligibleActive = $this->isCustomerEligibleActive($customer);
                $rateLimit = self::resolvePackageRateLimit($customer);
                $targetProfile = $this->ensureBackupProfile($existingProfiles, $baseProfile, $rateLimit);
                $targetDisabled = ($isFailoverActive && $eligibleActive) ? 'no' : 'yes';
                $targetComment = self::buildSecretComment($customer, $eligibleActive);

                foreach ($customer->onts as $ont) {
                    $username = trim((string) ($ont->pppoe_user ?? ''));
                    $password = (string) ($ont->pppoe_password ?? '');
                    if ($username === '' || $password === '' || InstantExternalMigrationService::isMaskedRouterOsPassword($password)) {
                        $skipped++;
                        continue;
                    }

                    $activeBackupUsernames[$username] = true;
                    if (!$eligibleActive) {
                        $isolated++;
                    }

                    $existing = $existingSecrets[$username] ?? null;
                    if ($existing && !empty($existing['.id'])) {
                        $curDisabled = in_array(strtolower((string) ($existing['disabled'] ?? 'false')), ['true', 'yes', '1'], true) ? 'yes' : 'no';
                        $needsSet = (($existing['password'] ?? '') !== $password)
                            || (($existing['profile'] ?? '') !== $targetProfile)
                            || ($curDisabled !== $targetDisabled)
                            || (($existing['comment'] ?? '') !== $targetComment)
                            || (($existing['service'] ?? 'pppoe') !== 'pppoe');

                        if ($needsSet) {
                            $this->routerOs->command('/ppp/secret/set', [
                                '.id' => $existing['.id'],
                                'password' => $password,
                                'service' => 'pppoe',
                                'profile' => $targetProfile,
                                'disabled' => $targetDisabled,
                                'comment' => $targetComment,
                            ]);
                            $updated++;
                        }
                    } else {
                        $this->routerOs->command('/ppp/secret/add', [
                            'name' => $username,
                            'password' => $password,
                            'service' => 'pppoe',
                            'profile' => $targetProfile,
                            'disabled' => $targetDisabled,
                            'comment' => $targetComment,
                        ]);
                        $existingSecrets[$username] = ['.id' => 'added', 'name' => $username];
                        $created++;
                    }
                }
            }

            // Hapus orphan PPPoE backup secrets
            foreach ($secretRows as $s) {
                $name = trim((string) ($s['name'] ?? ''));
                if ($name === '' || isset($activeBackupUsernames[$name]) || empty($s['.id'])) {
                    continue;
                }
                if (self::isBackupComment($s['comment'] ?? '')) {
                    $this->routerOs->command('/ppp/secret/remove', ['.id' => $s['.id']]);
                    $cleaned++;
                }
            }

            // 2. Sinkron Hotspot (/ip/hotspot/user/profile & /ip/hotspot/user) jika diaktifkan pada router
            $hotspotRes = ['total' => 0, 'created' => 0, 'updated' => 0, 'isolated' => 0, 'cleaned' => 0, 'skipped' => 0, 'vouchers' => 0, 'error' => null];
            if ((bool) ($router->local_backup_hotspot_enabled ?? true)) {
                $hotspotRes = $this->syncHotspotOnOpenConnection($router, $isFailoverActive);
            }

            $totalSynced = count($activeBackupUsernames);
            $routerUpdates = [
                'local_backup_mode' => $isFailoverActive ? 'failover_active' : 'standby',
                'local_backup_last_synced_at' => now(),
                'local_backup_last_count' => $totalSynced,
                'local_backup_last_error' => null,
            ];
            if (Schema::hasColumn('routers', 'local_backup_hotspot_count')) {
                $routerUpdates['local_backup_hotspot_count'] = $hotspotRes['total'];
            }
            if ($autoEnableRouter) {
                $routerUpdates['local_backup_enabled'] = true;
            }
            $router->forceFill($routerUpdates)->saveQuietly();

            $modeLabel = $isFailoverActive ? 'Darurat Lokal Aktif' : 'Standby RADIUS';
            $hsMsg = ($router->local_backup_hotspot_enabled ?? true)
                ? " | Hotspot: {$hotspotRes['total']} akun ({$hotspotRes['created']} baru, {$hotspotRes['updated']} diperbarui, {$hotspotRes['vouchers']} voucher, {$hotspotRes['cleaned']} orphan)"
                : '';

            return [
                'success' => true,
                'total' => $totalSynced,
                'created' => $created,
                'updated' => $updated,
                'isolated' => $isolated,
                'cleaned' => $cleaned,
                'skipped' => $skipped,
                'hotspot_total' => $hotspotRes['total'],
                'hotspot_created' => $hotspotRes['created'],
                'hotspot_updated' => $hotspotRes['updated'],
                'hotspot_isolated' => $hotspotRes['isolated'],
                'hotspot_cleaned' => $hotspotRes['cleaned'],
                'hotspot_vouchers' => $hotspotRes['vouchers'],
                'hotspot_error' => $hotspotRes['error'],
                'mode' => $isFailoverActive ? 'failover_active' : 'standby',
                'message' => "Sinkronisasi selesai — PPPoE: {$totalSynced} ({$created} baru, {$updated} diperbarui, {$isolated} isolir, {$cleaned} orphan){$hsMsg}. Mode: {$modeLabel}.",
            ];
        } catch (Throwable $e) {
            $router->forceFill(['local_backup_last_error' => mb_substr($e->getMessage(), 0, 500)])->saveQuietly();
            Log::warning('[PppSecretBackup] syncRouter failed', [
                'router_id' => $router->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            $this->routerOs->close();
        }
    }

    /**
     * Sinkronkan 1 pelanggan secara cepat ke semua router tujuannya (PPPoE Secret &/atau Hotspot User).
     */
    public function syncCustomer(Customer $customer, array $staleUsernames = []): void
    {
        $customer->loadMissing('onts', 'ont', 'package');
        $routers = $this->routersForCustomer($customer);
        if ($routers->isEmpty()) {
            return;
        }

        $eligiblePppActive = $this->isCustomerEligibleActive($customer);
        $eligibleHsActive = $this->isCustomerServiceActive($customer);
        $rateLimit = self::resolvePackageRateLimit($customer);
        $targetPppComment = self::buildSecretComment($customer, $eligiblePppActive);
        $isHotspotPkg = $this->isHotspotPackageCustomer($customer);
        $customerCompanyId = (int) ($customer->company_id ?: 1);
        $freeProfile = VoucherProfile::withoutGlobalScopes()
            ->where('company_id', $customerCompanyId)
            ->where('is_customer_free', true)
            ->first()
            ?: VoucherProfile::withoutGlobalScopes()->where('is_customer_free', true)->first();

        foreach ($routers as $router) {
            $isFailoverActive = ($router->local_backup_mode === 'failover_active');
            $targetPppDisabled = ($isFailoverActive && $eligiblePppActive) ? 'no' : 'yes';

            try {
                $this->connectRouter($router, (float) config('radius.api_timeout', 4.0));

                // A. PPPoE Secret sync (bila bukan pelanggan hotspot-only)
                if (!$isHotspotPkg) {
                    $profRows = $this->routerOs->command('/ppp/profile/print', [
                        '.proplist' => '.id,name,rate-limit,local-address,remote-address',
                    ])['rows'] ?? [];
                    $existingProfiles = [];
                    foreach ($profRows as $p) {
                        if (!empty($p['name'])) {
                            $existingProfiles[$p['name']] = $p;
                        }
                    }
                    $baseProfile = isset($existingProfiles['VIZBILLRADIUS'])
                        ? 'VIZBILLRADIUS'
                        : (isset($existingProfiles['default']) ? 'default' : (array_key_first($existingProfiles) ?: 'default'));
                    $targetProfile = $this->ensureBackupProfile($existingProfiles, $baseProfile, $rateLimit);

                    $currentPppNames = $customer->onts->pluck('pppoe_user')->filter()->map(fn ($u) => trim((string) $u))->all();
                    foreach (array_unique(array_filter($staleUsernames)) as $stale) {
                        if (in_array($stale, $currentPppNames, true)) {
                            continue;
                        }
                        $oldRows = $this->routerOs->command('/ppp/secret/print', [
                            '?name' => $stale,
                            '.proplist' => '.id,name,comment',
                        ])['rows'] ?? [];
                        foreach ($oldRows as $row) {
                            if (!empty($row['.id']) && self::isBackupComment($row['comment'] ?? '')) {
                                $this->routerOs->command('/ppp/secret/remove', ['.id' => $row['.id']]);
                            }
                        }
                    }

                    foreach ($customer->onts as $ont) {
                        $username = trim((string) ($ont->pppoe_user ?? ''));
                        $password = (string) ($ont->pppoe_password ?? '');
                        if ($username === '' || $password === '' || InstantExternalMigrationService::isMaskedRouterOsPassword($password)) {
                            continue;
                        }

                        $existing = $this->routerOs->command('/ppp/secret/print', [
                            '?name' => $username,
                            '.proplist' => '.id,name',
                        ])['rows'][0] ?? null;

                        if ($existing && !empty($existing['.id'])) {
                            $this->routerOs->command('/ppp/secret/set', [
                                '.id' => $existing['.id'],
                                'password' => $password,
                                'service' => 'pppoe',
                                'profile' => $targetProfile,
                                'disabled' => $targetPppDisabled,
                                'comment' => $targetPppComment,
                            ]);
                        } else {
                            $this->routerOs->command('/ppp/secret/add', [
                                'name' => $username,
                                'password' => $password,
                                'service' => 'pppoe',
                                'profile' => $targetProfile,
                                'disabled' => $targetPppDisabled,
                                'comment' => $targetPppComment,
                            ]);
                        }
                    }
                }

                // B. Hotspot User sync (Paket Hotspot & Add-on Free Hotspot)
                if ((bool) ($router->local_backup_hotspot_enabled ?? true)) {
                    $this->syncCustomerHotspotOnOpenConnection(
                        $customer,
                        $staleUsernames,
                        $isFailoverActive,
                        $eligibleHsActive,
                        $rateLimit,
                        $freeProfile
                    );
                }

                $router->forceFill(['local_backup_last_error' => null])->saveQuietly();
            } catch (Throwable $e) {
                $router->forceFill(['local_backup_last_error' => mb_substr($e->getMessage(), 0, 500)])->saveQuietly();
                Log::warning('[PppSecretBackup] syncCustomer error', [
                    'customer_id' => $customer->id,
                    'router_id' => $router->id,
                    'error' => $e->getMessage(),
                ]);
            } finally {
                $this->routerOs->close();
            }
        }
    }

    /**
     * Sinkronisasi akun Hotspot milik 1 pelanggan pada koneksi RouterOS terbuka.
     */
    protected function syncCustomerHotspotOnOpenConnection(
        Customer $customer,
        array $staleUsernames,
        bool $isFailoverActive,
        bool $eligibleHsActive,
        ?string $packageRateLimit,
        ?VoucherProfile $freeProfile
    ): void {
        $desiredHotspots = [];
        foreach ($customer->onts as $ont) {
            $isHsPkgOnt = $this->isHotspotPackageCustomer($customer, $ont);
            if (!$isHsPkgOnt && !$ont->free_hotspot) {
                continue;
            }
            $hsUser = trim((string) ($ont->hotspot_user ?? ''));
            $hsPass = (string) ($ont->hotspot_password ?? '');
            if ($hsUser === '' || $hsPass === '' || strtolower($hsUser) === 'default-trial' || InstantExternalMigrationService::isMaskedRouterOsPassword($hsPass)) {
                continue;
            }
            $pppoe = trim((string) ($ont->pppoe_user ?? ''));
            if (!$isHsPkgOnt && $pppoe !== '' && strcasecmp($pppoe, $hsUser) === 0) {
                continue;
            }

            $tag = $isHsPkgOnt ? "HS-CID:{$customer->id}" : "HS-FREE:{$customer->id}";
            $rate = $isHsPkgOnt
                ? $packageRateLimit
                : (trim((string) ($freeProfile?->limit_rate ?? '')) ?: $packageRateLimit);
            $shared = $isHsPkgOnt
                ? max(1, (int) ($customer->package?->shared_device ?? 1))
                : ($freeProfile ? $freeProfile->sessionLimit() : 1);

            $desiredHotspots[strtolower($hsUser)] = [
                'username' => $hsUser,
                'password' => $hsPass,
                'rate_limit' => $rate,
                'shared_users' => $shared,
                'comment' => self::buildHotspotComment($tag, (string) ($customer->name ?: $customer->customer_code), $eligibleHsActive),
            ];
        }

        // Hapus username hotspot stale / non-aktif jika sebelumnya pernah dibuat sebagai VIZBILL-BACKUP
        $toCheckStale = array_unique(array_filter($staleUsernames));
        if (empty($desiredHotspots) && empty($toCheckStale)) {
            return;
        }

        try {
            $hsProfRows = $this->routerOs->command('/ip/hotspot/user/profile/print', [
                '.proplist' => '.id,name,rate-limit,shared-users,keepalive-timeout,mac-cookie-timeout',
            ])['rows'] ?? [];
            $existingHsProfiles = [];
            foreach ($hsProfRows as $p) {
                if (!empty($p['name'])) {
                    $existingHsProfiles[$p['name']] = $p;
                }
            }
            $baseHsProfile = isset($existingHsProfiles['VIZBILLRADIUS'])
                ? 'VIZBILLRADIUS'
                : (isset($existingHsProfiles['default']) ? 'default' : (array_key_first($existingHsProfiles) ?: 'default'));

            foreach ($toCheckStale as $stale) {
                if (isset($desiredHotspots[strtolower($stale)])) {
                    continue;
                }
                $oldRows = $this->routerOs->command('/ip/hotspot/user/print', [
                    '?name' => $stale,
                    '.proplist' => '.id,name,comment',
                ])['rows'] ?? [];
                foreach ($oldRows as $row) {
                    if (!empty($row['.id']) && self::isBackupComment($row['comment'] ?? '')) {
                        $this->routerOs->command('/ip/hotspot/user/remove', ['.id' => $row['.id']]);
                    }
                }
            }

            $targetDisabled = ($isFailoverActive && $eligibleHsActive) ? 'no' : 'yes';
            foreach ($desiredHotspots as $item) {
                $targetProfile = $this->ensureHotspotBackupProfile(
                    $existingHsProfiles,
                    $baseHsProfile,
                    $item['rate_limit'],
                    (int) $item['shared_users']
                );
                $existing = $this->routerOs->command('/ip/hotspot/user/print', [
                    '?name' => $item['username'],
                    '.proplist' => '.id,name',
                ])['rows'][0] ?? null;

                if ($existing && !empty($existing['.id'])) {
                    $this->routerOs->command('/ip/hotspot/user/set', [
                        '.id' => $existing['.id'],
                        'password' => $item['password'],
                        'profile' => $targetProfile,
                        'limit-uptime' => '0s',
                        'disabled' => $targetDisabled,
                        'comment' => $item['comment'],
                    ]);
                } else {
                    $this->routerOs->command('/ip/hotspot/user/add', [
                        'name' => $item['username'],
                        'password' => $item['password'],
                        'profile' => $targetProfile,
                        'disabled' => $targetDisabled,
                        'comment' => $item['comment'],
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('[PppSecretBackup] syncCustomerHotspot skipped', [
                'customer_id' => $customer->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Sinkronisasi cepat batch voucher ke router backup perusahaan (1 koneksi API per router).
     *
     * @param iterable<Voucher> $vouchers
     */
    public function syncVouchersBatch(int $companyId, iterable $vouchers, array $removedUsernames = []): void
    {
        $routers = $this->routersForCompanyHotspot($companyId)->filter(function ($r) {
            return (bool) ($r->local_backup_hotspot_vouchers ?? true);
        });
        if ($routers->isEmpty()) {
            return;
        }

        $voucherList = collect($vouchers);
        if ($voucherList->isEmpty() && empty($removedUsernames)) {
            return;
        }

        if ($voucherList->isNotEmpty()) {
            \Illuminate\Database\Eloquent\Collection::make($voucherList->all())->loadMissing('profile', 'customer');
        }
        $usedByUsername = $this->fetchRadacctUsedSeconds($voucherList->pluck('username')->all());

        // Lindungi credential customer ONT agar voucher tidak pernah menimpa akun customer
        $protectedUsers = [];
        $ontCreds = Ont::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $this->scopeCompany($q, $companyId))
            ->get(['pppoe_user', 'hotspot_user']);
        foreach ($ontCreds as $oc) {
            foreach ([$oc->pppoe_user, $oc->hotspot_user] as $u) {
                $k = strtolower(trim((string) $u));
                if ($k !== '') {
                    $protectedUsers[$k] = true;
                }
            }
        }

        foreach ($routers as $router) {
            $isFailoverActive = ($router->local_backup_mode === 'failover_active');
            try {
                $this->connectRouter($router, max(5.0, (float) config('radius.api_timeout', 4.0)));
                $profRows = $this->routerOs->command('/ip/hotspot/user/profile/print', [
                    '.proplist' => '.id,name,rate-limit,shared-users,keepalive-timeout,mac-cookie-timeout',
                ])['rows'] ?? [];
                $existingProfiles = [];
                foreach ($profRows as $p) {
                    if (!empty($p['name'])) {
                        $existingProfiles[$p['name']] = $p;
                    }
                }
                $baseProfile = isset($existingProfiles['VIZBILLRADIUS'])
                    ? 'VIZBILLRADIUS'
                    : (isset($existingProfiles['default']) ? 'default' : (array_key_first($existingProfiles) ?: 'default'));

                $userRows = $this->routerOs->command('/ip/hotspot/user/print', [
                    '.proplist' => '.id,name,comment',
                ])['rows'] ?? [];
                $existingByName = [];
                foreach ($userRows as $u) {
                    if (!empty($u['name'])) {
                        $existingByName[strtolower(trim((string) $u['name']))] = $u;
                    }
                }

                foreach ($voucherList as $voucher) {
                    $username = trim((string) ($voucher->username ?? ''));
                    $key = strtolower($username);
                    if ($username === '' || $key === 'default-trial' || isset($protectedUsers[$key])) {
                        continue;
                    }

                    $existing = $existingByName[$key] ?? null;
                    $isInactiveOrExpired = !$voucher->is_active || $voucher->status === 'expired' || !empty($voucher->is_renewal_archive);
                    $remaining = $isInactiveOrExpired ? 0 : self::resolveVoucherRemainingSeconds($voucher, (int) ($usedByUsername[$key] ?? 0));

                    if ($isInactiveOrExpired || ($remaining !== null && $remaining <= 0)) {
                        if ($existing && !empty($existing['.id']) && self::isBackupComment($existing['comment'] ?? '')) {
                            $this->routerOs->command('/ip/hotspot/user/remove', ['.id' => $existing['.id']]);
                        }
                        continue;
                    }

                    $password = (string) ($voucher->password ?: $username);
                    if (InstantExternalMigrationService::isMaskedRouterOsPassword($password)) {
                        continue;
                    }

                    $eligibleActive = !($voucher->customer_id && $voucher->customer?->connection_disabled);
                    $profileName = (string) ($voucher->profile?->name ?: 'Voucher');
                    $comment = self::buildHotspotComment("VCR:{$voucher->id}", $profileName, $eligibleActive);
                    $targetProfile = $this->ensureHotspotBackupProfile(
                        $existingProfiles,
                        $baseProfile,
                        trim((string) ($voucher->profile?->limit_rate ?? '')) ?: null,
                        $voucher->profile ? $voucher->profile->sessionLimit() : 1
                    );
                    $targetDisabled = ($isFailoverActive && $eligibleActive) ? 'no' : 'yes';

                    if ($existing && !empty($existing['.id'])) {
                        $payload = [
                            '.id' => $existing['.id'],
                            'password' => $password,
                            'profile' => $targetProfile,
                            'disabled' => $targetDisabled,
                            'comment' => $comment,
                            'limit-uptime' => $remaining !== null ? self::formatMikrotikDuration($remaining) : '0s',
                        ];
                        $this->routerOs->command('/ip/hotspot/user/set', $payload);
                    } else {
                        $payload = [
                            'name' => $username,
                            'password' => $password,
                            'profile' => $targetProfile,
                            'disabled' => $targetDisabled,
                            'comment' => $comment,
                        ];
                        if ($remaining !== null) {
                            $payload['limit-uptime'] = self::formatMikrotikDuration($remaining);
                        }
                        $this->routerOs->command('/ip/hotspot/user/add', $payload);
                    }
                }

                foreach (array_unique(array_filter($removedUsernames)) as $remUser) {
                    $key = strtolower(trim((string) $remUser));
                    if ($key === '' || isset($protectedUsers[$key])) {
                        continue;
                    }
                    $existing = $existingByName[$key] ?? null;
                    if ($existing && !empty($existing['.id']) && self::isBackupComment($existing['comment'] ?? '')) {
                        $this->routerOs->command('/ip/hotspot/user/remove', ['.id' => $existing['.id']]);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('[PppSecretBackup] syncVouchersBatch skipped', [
                    'router_id' => $router->id,
                    'error' => $e->getMessage(),
                ]);
            } finally {
                $this->routerOs->close();
            }
        }
    }

    /**
     * Switch Darurat Manual antara Standby (RADIUS) dan Failover Aktif (Local PPPoE Secret & Hotspot User).
     */
    public function setFailoverMode(Router $router, bool $active): array
    {
        $syncResult = $this->syncRouter($router, $active, true);

        if (!$active) {
            // Saat kembali ke mode RADIUS normal, kick sesi yang memakai backup lokal (PPPoE & Hotspot) agar re-auth ke FreeRADIUS
            $disconnectedPpp = 0;
            $disconnectedHotspot = 0;
            try {
                $this->connectRouter($router, max(5.0, (float) config('radius.api_timeout', 4.0)));
                $secrets = $this->routerOs->command('/ppp/secret/print', ['.proplist' => 'name,comment'])['rows'] ?? [];
                $backupPppUsers = [];
                foreach ($secrets as $s) {
                    if (!empty($s['name']) && self::isBackupComment($s['comment'] ?? '')) {
                        $backupPppUsers[$s['name']] = true;
                    }
                }
                $actives = $this->routerOs->command('/ppp/active/print', ['.proplist' => '.id,name,radius'])['rows'] ?? [];
                foreach ($actives as $act) {
                    $isRadius = in_array(strtolower((string) ($act['radius'] ?? 'false')), ['true', 'yes', '1'], true);
                    if (!$isRadius && isset($backupPppUsers[$act['name'] ?? '']) && !empty($act['.id'])) {
                        $this->routerOs->command('/ppp/active/remove', ['.id' => $act['.id']]);
                        $disconnectedPpp++;
                    }
                }

                if ((bool) ($router->local_backup_hotspot_enabled ?? true)) {
                    try {
                        $hsUsers = $this->routerOs->command('/ip/hotspot/user/print', ['.proplist' => 'name,comment'])['rows'] ?? [];
                        $backupHsUsers = [];
                        foreach ($hsUsers as $u) {
                            if (!empty($u['name']) && self::isBackupComment($u['comment'] ?? '')) {
                                $backupHsUsers[strtolower(trim((string) $u['name']))] = true;
                            }
                        }
                        $hsActives = $this->routerOs->command('/ip/hotspot/active/print', ['.proplist' => '.id,user,radius'])['rows'] ?? [];
                        foreach ($hsActives as $act) {
                            $isRadius = in_array(strtolower((string) ($act['radius'] ?? 'false')), ['true', 'yes', '1'], true);
                            $uKey = strtolower(trim((string) ($act['user'] ?? '')));
                            if (!$isRadius && $uKey !== '' && isset($backupHsUsers[$uKey]) && !empty($act['.id'])) {
                                $this->routerOs->command('/ip/hotspot/active/remove', ['.id' => $act['.id']]);
                                $disconnectedHotspot++;
                            }
                        }
                    } catch (Throwable $hsIgnored) {}
                }
            } catch (Throwable $e) {
                Log::warning('[PppSecretBackup] restore reconnect cleanup failed', ['error' => $e->getMessage()]);
            } finally {
                $this->routerOs->close();
            }

            $totalDisconnected = $disconnectedPpp + $disconnectedHotspot;
            $syncResult['reconnected'] = $totalDisconnected;
            $syncResult['reconnected_ppp'] = $disconnectedPpp;
            $syncResult['reconnected_hotspot'] = $disconnectedHotspot;
            $syncResult['message'] .= " ({$disconnectedPpp} sesi PPPoE & {$disconnectedHotspot} sesi Hotspot lokal di-reconnect ke FreeRADIUS.)";
        }

        return $syncResult;
    }

    /**
     * Pasang script Auto-Failover Watchdog (PPPoE + Hotspot) ke RouterOS (/system scheduler) via API.
     */
    public function installRadiusFailoverWatchdog(Router $router, ?string $hostOverride = null): array
    {
        $router->loadMissing('nas');
        $radiusIp = NasAddress::resolveServerIp((string) config('radius.server_ip'), $hostOverride ?: '127.0.0.1');
        $vpnSrcIp = $router->nas?->vpn_ip ? NasAddress::ip($router->nas->vpn_ip) : null;
        $script = self::buildRadiusWatchdogScript($radiusIp, $vpnSrcIp);

        $this->connectRouter($router, max(6.0, (float) config('radius.api_timeout', 5.0)));
        try {
            $existing = $this->routerOs->command('/system/scheduler/print', [
                '?name' => self::WATCHDOG_SCHEDULER_NAME,
                '.proplist' => '.id,name',
            ])['rows'][0] ?? null;

            if ($existing && !empty($existing['.id'])) {
                $this->routerOs->command('/system/scheduler/set', [
                    '.id' => $existing['.id'],
                    'interval' => '30s',
                    'start-time' => 'startup',
                    'policy' => 'read,write,test',
                    'disabled' => 'no',
                    'on-event' => $script,
                    'comment' => 'Auto Failover RADIUS ke PPPoE & Hotspot Lokal [VIZBILL]',
                ]);
            } else {
                $this->routerOs->command('/system/scheduler/add', [
                    'name' => self::WATCHDOG_SCHEDULER_NAME,
                    'interval' => '30s',
                    'start-time' => 'startup',
                    'policy' => 'read,write,test',
                    'disabled' => 'no',
                    'on-event' => $script,
                    'comment' => 'Auto Failover RADIUS ke PPPoE & Hotspot Lokal [VIZBILL]',
                ]);
            }

            $router->forceFill(['local_backup_auto_failover' => true, 'local_backup_last_error' => null])->saveQuietly();
            return [
                'success' => true,
                'scheduler_name' => self::WATCHDOG_SCHEDULER_NAME,
                'radius_ip' => $radiusIp,
                'message' => "Auto-Failover Watchdog ({$radiusIp}) untuk PPPoE & Hotspot berhasil dipasang ke RouterOS ({$router->name}).",
            ];
        } finally {
            $this->routerOs->close();
        }
    }

    /**
     * Hasilkan script RouterOS Watchdog RADIUS (PPPoE Secret + Hotspot User).
     * Anti-flapping: 3x gagal -> switch lokal; 3x pulih -> kembali RADIUS.
     * Selalu mempertahankan entri [VIZBILL-BACKUP:ISOLIR] dalam status disabled=yes.
     */
    public static function buildRadiusWatchdogScript(string $radiusIp, ?string $vpnSrcIp = null): string
    {
        $pingCmd = $vpnSrcIp
            ? ":set pingOk [/ping address={$radiusIp} src-address={$vpnSrcIp} count=2 interval=500ms]"
            : ":set pingOk [/ping address={$radiusIp} count=2 interval=500ms]";

        return implode("\n", [
            '{',
            ':global vizbillRadFailCount;',
            ':global vizbillRadRecoverCount;',
            ':global vizbillRadBackupActive;',
            ':if ([:typeof $vizbillRadFailCount] != "num") do={ :set vizbillRadFailCount 0; }',
            ':if ([:typeof $vizbillRadRecoverCount] != "num") do={ :set vizbillRadRecoverCount 0; }',
            ':if ([:typeof $vizbillRadBackupActive] != "bool") do={ :set vizbillRadBackupActive false; }',
            ':local pingOk 0;',
            ':do { ' . $pingCmd . '; } on-error={ :set pingOk 0; }',
            ':if ($pingOk > 0) do={',
            '  :set vizbillRadFailCount 0;',
            '  :if ($vizbillRadBackupActive = true) do={',
            '    :set vizbillRadRecoverCount ($vizbillRadRecoverCount + 1);',
            '    :if ($vizbillRadRecoverCount >= 3) do={',
            '      :do {',
            '        /ppp secret disable [find where comment~"VIZBILL-BACKUP:"];',
            '        :foreach actId in=[/ppp active find] do={',
            '          :if ([/ppp active get $actId radius] != true) do={',
            '            :local actName [/ppp active get $actId name];',
            '            :if ([:len [/ppp secret find where name=$actName and comment~"VIZBILL-BACKUP:"]] > 0) do={',
            '              /ppp active remove $actId;',
            '            }',
            '          }',
            '        }',
            '      } on-error={};',
            '      :do {',
            '        /ip hotspot user disable [find where comment~"VIZBILL-BACKUP:"];',
            '        :foreach hsActId in=[/ip hotspot active find] do={',
            '          :if ([/ip hotspot active get $hsActId radius] != true) do={',
            '            :local hsUser [/ip hotspot active get $hsActId user];',
            '            :if ([:len [/ip hotspot user find where name=$hsUser and comment~"VIZBILL-BACKUP:"]] > 0) do={',
            '              /ip hotspot active remove $hsActId;',
            '            }',
            '          }',
            '        }',
            '      } on-error={};',
            '      :set vizbillRadBackupActive false;',
            '      :set vizbillRadRecoverCount 0;',
            '      :log warning "VIZBILL: RADIUS pulih -> Backup PPPoE & Hotspot Lokal dinonaktifkan, kembali ke RADIUS.";',
            '    }',
            '  }',
            '} else={',
            '  :set vizbillRadRecoverCount 0;',
            '  :set vizbillRadFailCount ($vizbillRadFailCount + 1);',
            '  :if (($vizbillRadBackupActive = false) && ($vizbillRadFailCount >= 3)) do={',
            '    :do {',
            '      /ppp secret enable [find where comment~"VIZBILL-BACKUP:AKTIF"];',
            '      /ppp secret disable [find where comment~"VIZBILL-BACKUP:ISOLIR"];',
            '    } on-error={};',
            '    :do {',
            '      /ip hotspot user enable [find where comment~"VIZBILL-BACKUP:AKTIF"];',
            '      /ip hotspot user disable [find where comment~"VIZBILL-BACKUP:ISOLIR"];',
            '    } on-error={};',
            '    :set vizbillRadBackupActive true;',
            '    :log warning "VIZBILL: RADIUS gangguan (3x cek gagal) -> Backup PPPoE & Hotspot Lokal DIAKTIFKAN.";',
            '  }',
            '}',
            '}',
        ]);
    }
}
