<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Router;
use App\Support\NasAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Layanan Mirror PPPoE Secret Lokal & Auto-Failover RADIUS pada MikroTik.
 *
 * Prinsip anti-konflik:
 * - Mode normal ('standby'): seluruh secret [VIZBILL-BACKUP] disimpan dengan disabled=yes
 *   sehingga autentikasi PPPoE tetap 100% masuk FreeRADIUS (monitoring & isolir RADIUS utuh).
 * - Mode darurat ('failover_active') atau saat Watchdog Netwatch router mendeteksi RADIUS down:
 *   hanya secret pelanggan AKTIF ([VIZBILL-BACKUP] CID:...) yang di-enable sementara.
 *   Pelanggan terisolir ditandai [VIZBILL-BACKUP:ISOLIR] dan selalu tetap disabled=yes.
 */
class PppSecretBackupService
{
    public const COMMENT_ACTIVE_PREFIX = 'VIZBILL-BACKUP:AKTIF';
    public const COMMENT_ISOLIR_PREFIX = 'VIZBILL-BACKUP:ISOLIR';
    public const WATCHDOG_SCHEDULER_NAME = 'vizbillradiusbackup';

    public function __construct(protected RouterOsApiClient $routerOs) {}

    /**
     * Tentukan daftar router tujuan milik customer (berdasarkan company_id + area_id).
     */
    public function routersForCustomer(Customer $customer): Collection
    {
        $companyId = (int) ($customer->company_id ?: 1);
        $routers = Router::withoutGlobalScopes()
            ->with('nas')
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
                if ($companyId === 1) {
                    $q->orWhereNull('company_id');
                }
            })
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
            $hasOtherRouterForCompany = Router::withoutGlobalScopes()
                ->where(function ($q) use ($companyId) {
                    $q->where('company_id', $companyId);
                    if ($companyId === 1) {
                        $q->orWhereNull('company_id');
                    }
                })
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
     * Ambil seluruh pelanggan PPPoE milik perusahaan/area yang dicakup oleh router ini.
     */
    public function resolveCustomersForRouter(Router $router): Collection
    {
        $companyId = (int) ($router->company_id ?: 1);
        $companyRouterCount = Router::withoutGlobalScopes()
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
                if ($companyId === 1) {
                    $q->orWhereNull('company_id');
                }
            })
            ->count();

        $query = Customer::withoutGlobalScopes()
            ->with(['onts', 'ont', 'package'])
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
                if ($companyId === 1) {
                    $q->orWhereNull('company_id');
                }
            })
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
     * Cek apakah pelanggan boleh login via backup lokal saat RADIUS darurat down.
     */
    public function isCustomerEligibleActive(Customer $customer): bool
    {
        if ($customer->package && strtolower((string) ($customer->package->access_mode ?? '')) === 'hotspot') {
            return false;
        }
        if ($customer->connection_disabled) {
            return false;
        }
        if ($customer->service_status === 'isolir') {
            return false;
        }
        return $customer->status === 'active';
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
     * Format rate-limit PPPoE yang valid untuk MikroTik (mis. "15M/15M").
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
     * Sinkronisasi penuh seluruh pelanggan router ke PPPoE Secret lokal (dengan aman & idempotent).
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

            // 1. Baca semua profile & existing PPP secret sekaligus (efisien: 2 query API saja)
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

            // 2. Nonaktifkan/hapus orphan yang sebelumnya dibuat oleh VIZBILL-BACKUP jika pelanggan sudah hapus/ganti user
            foreach ($secretRows as $s) {
                $name = trim((string) ($s['name'] ?? ''));
                $comment = (string) ($s['comment'] ?? '');
                if ($name === '' || isset($activeBackupUsernames[$name]) || empty($s['.id'])) {
                    continue;
                }
                if (str_starts_with($comment, self::COMMENT_ACTIVE_PREFIX) || str_starts_with($comment, self::COMMENT_ISOLIR_PREFIX) || str_starts_with($comment, '[VIZBILL-BACKUP]')) {
                    $this->routerOs->command('/ppp/secret/remove', ['.id' => $s['.id']]);
                    $cleaned++;
                }
            }

            $totalSynced = count($activeBackupUsernames);
            $routerUpdates = [
                'local_backup_mode' => $isFailoverActive ? 'failover_active' : 'standby',
                'local_backup_last_synced_at' => now(),
                'local_backup_last_count' => $totalSynced,
                'local_backup_last_error' => null,
            ];
            if ($autoEnableRouter) {
                $routerUpdates['local_backup_enabled'] = true;
            }
            $router->forceFill($routerUpdates)->saveQuietly();

            return [
                'success' => true,
                'total' => $totalSynced,
                'created' => $created,
                'updated' => $updated,
                'isolated' => $isolated,
                'cleaned' => $cleaned,
                'skipped' => $skipped,
                'mode' => $isFailoverActive ? 'failover_active' : 'standby',
                'message' => "Sinkronisasi backup selesai ({$totalSynced} akun: {$created} baru, {$updated} diperbarui, {$isolated} dikunci isolir, {$cleaned} orphan dibersihkan). Mode: " . ($isFailoverActive ? 'Darurat Lokal Aktif' : 'Standby RADIUS') . '.',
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
     * Sinkronkan 1 pelanggan secara cepat ke semua router tujuannya (dipanggil otomatis saat aktivasi/isolir/edit).
     */
    public function syncCustomer(Customer $customer, array $staleUsernames = []): void
    {
        $customer->loadMissing('onts', 'ont', 'package');
        if ($customer->package && strtolower((string) ($customer->package->access_mode ?? '')) === 'hotspot') {
            return;
        }
        $routers = $this->routersForCustomer($customer);
        if ($routers->isEmpty()) {
            return;
        }

        $eligibleActive = $this->isCustomerEligibleActive($customer);
        $rateLimit = self::resolvePackageRateLimit($customer);
        $targetComment = self::buildSecretComment($customer, $eligibleActive);

        foreach ($routers as $router) {
            $isFailoverActive = ($router->local_backup_mode === 'failover_active');
            $targetDisabled = ($isFailoverActive && $eligibleActive) ? 'no' : 'yes';

            try {
                $this->connectRouter($router, (float) config('radius.api_timeout', 4.0));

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

                // Hapus stale usernames yang hanya milik VIZBILL-BACKUP
                $currentNames = $customer->onts->pluck('pppoe_user')->filter()->map(fn ($u) => trim((string) $u))->all();
                foreach (array_unique(array_filter($staleUsernames)) as $stale) {
                    if (in_array($stale, $currentNames, true)) {
                        continue;
                    }
                    $oldRows = $this->routerOs->command('/ppp/secret/print', [
                        '?name' => $stale,
                        '.proplist' => '.id,name,comment',
                    ])['rows'] ?? [];
                    foreach ($oldRows as $row) {
                        $c = (string) ($row['comment'] ?? '');
                        if (!empty($row['.id']) && (str_starts_with($c, self::COMMENT_ACTIVE_PREFIX) || str_starts_with($c, self::COMMENT_ISOLIR_PREFIX) || str_starts_with($c, '[VIZBILL-BACKUP]'))) {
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
                            'disabled' => $targetDisabled,
                            'comment' => $targetComment,
                        ]);
                    } else {
                        $this->routerOs->command('/ppp/secret/add', [
                            'name' => $username,
                            'password' => $password,
                            'service' => 'pppoe',
                            'profile' => $targetProfile,
                            'disabled' => $targetDisabled,
                            'comment' => $targetComment,
                        ]);
                    }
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
     * Switch Darurat Manual antara Standby (RADIUS) dan Failover Aktif (Local Secret).
     */
    public function setFailoverMode(Router $router, bool $active): array
    {
        $syncResult = $this->syncRouter($router, $active, true);

        if (!$active) {
            // Saat kembali ke mode RADIUS normal, kick sesi yang memakai backup lokal agar dial ulang ke FreeRADIUS
            $disconnected = 0;
            try {
                $this->connectRouter($router, max(5.0, (float) config('radius.api_timeout', 4.0)));
                $secrets = $this->routerOs->command('/ppp/secret/print', ['.proplist' => 'name,comment'])['rows'] ?? [];
                $backupUsers = [];
                foreach ($secrets as $s) {
                    $c = (string) ($s['comment'] ?? '');
                    if (str_starts_with($c, self::COMMENT_ACTIVE_PREFIX) || str_starts_with($c, self::COMMENT_ISOLIR_PREFIX) || str_starts_with($c, '[VIZBILL-BACKUP]')) {
                        $backupUsers[$s['name']] = true;
                    }
                }
                $actives = $this->routerOs->command('/ppp/active/print', ['.proplist' => '.id,name,radius'])['rows'] ?? [];
                foreach ($actives as $act) {
                    $isRadius = in_array(strtolower((string) ($act['radius'] ?? 'false')), ['true', 'yes', '1'], true);
                    if (!$isRadius && isset($backupUsers[$act['name'] ?? '']) && !empty($act['.id'])) {
                        $this->routerOs->command('/ppp/active/remove', ['.id' => $act['.id']]);
                        $disconnected++;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('[PppSecretBackup] restore reconnect cleanup failed', ['error' => $e->getMessage()]);
            } finally {
                $this->routerOs->close();
            }
            $syncResult['reconnected'] = $disconnected;
            $syncResult['message'] .= " ({$disconnected} sesi lokal di-reconnect ke FreeRADIUS.)";
        }

        return $syncResult;
    }

    /**
     * Pasang script Auto-Failover Watchdog ke RouterOS (/system scheduler) secara otomatis via API.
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
                    'comment' => 'Auto Failover RADIUS ke PPPoE Secret Lokal [VIZBILL]',
                ]);
            } else {
                $this->routerOs->command('/system/scheduler/add', [
                    'name' => self::WATCHDOG_SCHEDULER_NAME,
                    'interval' => '30s',
                    'start-time' => 'startup',
                    'policy' => 'read,write,test',
                    'disabled' => 'no',
                    'on-event' => $script,
                    'comment' => 'Auto Failover RADIUS ke PPPoE Secret Lokal [VIZBILL]',
                ]);
            }

            $router->forceFill(['local_backup_auto_failover' => true, 'local_backup_last_error' => null])->saveQuietly();
            return [
                'success' => true,
                'scheduler_name' => self::WATCHDOG_SCHEDULER_NAME,
                'radius_ip' => $radiusIp,
                'message' => "Auto-Failover Watchdog ({$radiusIp}) berhasil dipasang ke RouterOS ({$router->name}).",
            ];
        } finally {
            $this->routerOs->close();
        }
    }

    /**
     * Hasilkan script RouterOS Watchdog RADIUS (anti-flapping: 3x gagal -> switch lokal; 3x pulih -> kembali RADIUS).
     * Selalu mempertahankan secret [VIZBILL-BACKUP:ISOLIR] dalam status disabled=yes!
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
            '      /ppp secret disable [find where comment~"VIZBILL-BACKUP:"];',
            '      :foreach actId in=[/ppp active find] do={',
            '        :if ([/ppp active get $actId radius] != true) do={',
            '          :local actName [/ppp active get $actId name];',
            '          :if ([:len [/ppp secret find where name=$actName and comment~"VIZBILL-BACKUP:"]] > 0) do={',
            '            /ppp active remove $actId;',
            '          }',
            '        }',
            '      }',
            '      :set vizbillRadBackupActive false;',
            '      :set vizbillRadRecoverCount 0;',
            '      :log warning "VIZBILL: RADIUS pulih -> Backup Secret Lokal dinonaktifkan, kembali ke RADIUS.";',
            '    }',
            '  }',
            '} else={',
            '  :set vizbillRadRecoverCount 0;',
            '  :set vizbillRadFailCount ($vizbillRadFailCount + 1);',
            '  :if (($vizbillRadBackupActive = false) && ($vizbillRadFailCount >= 3)) do={',
            '    /ppp secret enable [find where comment~"VIZBILL-BACKUP:AKTIF"];',
            '    /ppp secret disable [find where comment~"VIZBILL-BACKUP:ISOLIR"];',
            '    :set vizbillRadBackupActive true;',
            '    :log warning "VIZBILL: RADIUS gangguan (3x cek gagal) -> Backup Secret Lokal DIAKTIFKAN.";',
            '  }',
            '}',
            '}',
        ]);
    }
}
