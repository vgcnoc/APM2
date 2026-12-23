<?php

namespace App\Services;

use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use App\Models\User;
use App\Support\NasAddress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** One explicitly owned remote target per NAS. Never disconnects customer sessions. */
class OntRemoteService
{
    public const COMMENT = 'Vizbill ONT';

    // Accepted only to migrate our earlier dormant template, never custom ACLs.
    public const LEGACY_ADMINS = 'VIZBILL-ONT-ADMINS';

    public const PORT = 8088;

    public static function permitted(?User $user): bool
    {
        return $user && ($user->isSuperAdmin() || $user->can('menu_routers') || $user->can('menu_radius_nas'));
    }

    public function owned(array $nasIds, int $userId): array
    {
        return collect($nasIds)->map(fn ($id) => Cache::get($this->key((int) $id)))
            ->filter(fn ($lease) => is_array($lease) && (int) $lease['user_id'] === $userId)
            ->values()->all();
    }

    public function open(int $sessionId, int $userId, bool $takeOver = false): array
    {
        $session = RadAcct::online()->fresh()->findOrFail($sessionId);
        $matches = Nas::forCurrentCompany()->get()->filter(fn ($nas) => in_array($session->nasipaddress, $nas->accountingAddresses(), true));
        abort_unless($matches->count() === 1, 404);
        $nas = $matches->first();
        if ($takeOver) {
            $actor = Auth::user();
            abort_unless($actor && (int) $actor->id === $userId && self::permitted($actor)
                && ($actor->is_active === null || (bool) $actor->is_active), 403);
            abort_unless($actor->isSuperAdmin() || (int) ($actor->company_id ?: 1) === (int) ($nas->company_id ?: 1), 403);
        }

        return $this->locked($nas, function (RouterOsApiClient $api) use ($nas, $session, $userId, $takeOver) {
            $this->checkSchedulerSupport($api);
            ['host' => $host, 'mode' => $mode] = $this->endpoint($nas);
            $ip = (string) $session->framedipaddress;
            $this->require($this->usableIp($ip) && $ip !== $host, 'IP pelanggan tidak valid untuk remote.');
            $rule = $this->rule($api);
            $this->checkPort($api, $rule['.id']);
            $owner = Cache::get($this->key($nas->id));
            $enabled = ! $this->isTrue($rule['disabled'] ?? 'false');
            if (is_array($owner)) $this->require((int) $owner['nas_id'] === (int) $nas->id
                && (int) ($owner['company_id'] ?? ($nas->company_id ?: 1)) === (int) ($nas->company_id ?: 1), 'Reservasi remote tidak cocok dengan router/mitra ini. Periksa melalui administrator.');
            $foreignOwner = is_array($owner) && (int) $owner['user_id'] !== $userId;
            if ($foreignOwner && !$takeOver) throw ValidationException::withMessages([
                'takeover_confirmation' => 'Remote router sedang digunakan atau reservasi masih milik akun lain. Konfirmasi Ambil Alih Remote untuk menutup remote sebelumnya.',
            ]);
            $this->require(! $enabled || (is_array($owner) && (!$foreignOwner || $takeOver)), 'Remote router sedang digunakan atau aktif di luar aplikasi. Tutup sesi remote sebelumnya terlebih dahulu.');
            $this->require(! $owner || (is_array($owner) && (!$foreignOwner || $takeOver) && $owner['host'] === $host), 'Reservasi remote milik akun lain atau alamat router berubah. Tutup remote sebelumnya dengan akun pemiliknya terlebih dahulu.');
            $switch = is_array($owner) && ($foreignOwner || (int) $owner['session_id'] !== (int) $session->radacctid || $owner['ip'] !== $ip
                || !$enabled || now()->diffInSeconds(\Carbon\Carbon::parse($owner['opened_at']), true) >= 300);
            $this->require(! $enabled || ($rule['to-addresses'] ?? '') === ($switch ? $owner['ip'] : $ip), 'Tujuan NAT berubah di luar aplikasi. Tutup dan periksa rule terlebih dahulu.');
            $previousHost = NasAddress::ip($rule['dst-address'] ?? null);
            // Public NAS keeps its original direct entry; only VPN needs a VPS bridge.
            // Never choose a public fallback for an invalid/unreachable configured VPN.
            $proxy = (bool) config('ont_remote.proxy_enabled') && $mode === 'vpn';
            $source = $proxy ? $api->localAddress() : null;
            if ($proxy) {
                OntRemoteProxyAccess::origin();
                $this->require(is_string($source) && $this->usableIp($source), 'IP sumber VPN VPS untuk proxy belum tersedia. Periksa koneksi VPN router.');
                $this->require(empty($rule['src-address']) || $rule['src-address'] === $source.'/32' || $rule['src-address'] === $source, 'Rule remote mempunyai pembatasan sumber berbeda. Periksa melalui Winbox; tidak ditimpa otomatis.');
                $this->require(!$enabled || !empty($owner['proxy']), 'Tutup remote langsung yang lama sebelum beralih ke proxy VPS.');
            }
            if (!$proxy && $mode === 'public') {
                $this->require(empty($owner['proxy']), 'Tutup remote proxy yang lama terlebih dahulu, lalu siapkan ulang untuk akses IP publik langsung.');
                $legacySource = config('ont_remote.public_source_ip');
                $this->require(!$legacySource || !in_array($rule['src-address'] ?? '', [$legacySource, $legacySource.'/32'], true),
                    'Rule masih dibatasi ke VPS dari proxy sebelumnya. Tutup remote proxy dengan akun pemiliknya. Jika reservasi sudah tidak ada, periksa Src. Address rule Vizbill ONT melalui Winbox dalam keadaan disabled; pembatasan tidak dihapus otomatis.');
            }
            $this->require(empty($rule['dst-address']) || $previousHost !== null, 'Alamat masuk NAT menggunakan subnet atau alamat khusus. Periksa rule melalui Winbox.');
            $this->require(! $enabled || $previousHost === $host, 'Alamat masuk NAT berubah saat remote aktif. Tutup remote terlebih dahulu.');
            $live = $this->verifyLive($api, $session, $ip);
            // Never forward to a router interface, even if accounting was corrupted.
            $addresses = $api->command('/ip/address/print', ['.proplist' => 'address'])['rows'];
            foreach ($addresses as $address) {
                $this->require(explode('/', $address['address'] ?? '')[0] !== $ip, 'IP tujuan adalah alamat router, bukan perangkat pelanggan.');
            }
            $this->require(collect($addresses)->contains(fn ($address) => explode('/', $address['address'] ?? '')[0] === $host),
                'IP koneksi NAS tidak terpasang pada interface router. Jika melalui NAT/CGNAT ISP, gunakan VPN atau siapkan pemetaan port khusus; tidak dibuka otomatis.');
            $this->require(RadAcct::online()->fresh()->whereKey($session->radacctid)->where('framedipaddress', $ip)->exists(), 'Sesi pelanggan sudah berubah. Muat ulang daftar.');

            if ($switch) {
                // Validate the NEW target before touching the old remote. Only an
                // exact lease may be replaced, under this one NAS lock. A foreign
                // owner also requires the explicit, authorized takeover above.
                $this->require(($rule['to-addresses'] ?? '') === $owner['ip'] && $previousHost === $owner['host'], 'Tujuan NAT berubah di luar aplikasi. Tutup dan periksa rule terlebih dahulu.');
                if (!empty($owner['proxy'])) {
                    $this->require(in_array($rule['src-address'] ?? '', [$owner['source_address'], $owner['source_address'].'/32'], true)
                        && empty($rule['src-address-list']), 'Pembatasan sumber remote berubah di luar aplikasi. Periksa rule terlebih dahulu.');
                }
                $tasks = $api->command('/system/scheduler/print', ['?name' => 'VIZBILL-ONT-WATCH'])['rows'];
                $this->require(count($tasks) <= 1 && (!$enabled || (count($tasks) === 1 && !$this->isTrue($tasks[0]['disabled'] ?? 'false'))), 'Pengaman remote tidak cocok. Tutup remote lama terlebih dahulu.');
                foreach ($tasks as $task) $this->require(($task['on-event'] ?? '') === $owner['watchdog'] && ($task['comment'] ?? '') === self::COMMENT, 'Pengaman remote berubah di luar aplikasi. Periksa melalui Winbox.');
                $audit = ['nas_id' => (int) $nas->id, 'company_id' => (int) ($nas->company_id ?: 1), 'previous_user_id' => (int) $owner['user_id'], 'user_id' => $userId];
                if ($foreignOwner) Log::notice('ONT remote takeover', $audit + ['stage' => 'requested']);
                $this->closeOwned($api, $nas, $owner, $rule);
                if ($foreignOwner) Log::notice('ONT remote takeover', $audit + ['stage' => 'old_remote_closed']);
                // Cleanup on a busy router may take seconds. Check the new session
                // again before enabling its mapping. A failure stays safely closed.
                $live = $this->verifyLive($api, $session, $ip);
                $this->require(RadAcct::online()->fresh()->whereKey($session->radacctid)->where('framedipaddress', $ip)->exists(), 'Sesi pelanggan sudah berubah. Muat ulang daftar.');
                $enabled = false;
            }
            $lease = ['nas_id' => (int) $nas->id, 'session_id' => (int) $session->radacctid,
                'company_id' => (int) ($nas->company_id ?: 1),
                'user_id' => $userId, 'ip' => $ip, 'host' => $host, 'mode' => $mode,
                'url' => 'http://'.$host.':'.self::PORT, 'opened_at' => now()->toIso8601String(),
                'watchdog' => $this->watchdog($live, $host, $ip)];
            if ($proxy) $lease += ['proxy' => true, 'source_address' => $source];
            // Reserve before enabling; retain a failed reservation for safe recovery.
            $this->require(Cache::forever($this->key($nas->id), $lease), 'Penyimpanan kepemilikan remote gagal.');
            try {
                if (! $enabled) {
                    if (!$switch) $this->clearConnections($api, $previousHost ?: $host, (string) ($rule['to-addresses'] ?? ''));
                    $this->installWatchdog($api, $lease['watchdog']);
                } else {
                    $tasks = $api->command('/system/scheduler/print', ['?name' => 'VIZBILL-ONT-WATCH'])['rows'];
                    $this->require(count($tasks) === 1 && ($tasks[0]['on-event'] ?? '') === $lease['watchdog']
                        && ! $this->isTrue($tasks[0]['disabled'] ?? 'false'), 'Pengaman waktu remote tidak aktif. Tutup remote lalu buka kembali.');
                }
                $api->command('/ip/firewall/nat/set', ['.id' => $rule['.id'], 'dst-address' => $host,
                    'src-address-list' => '', 'to-addresses' => $ip, 'disabled' => 'no'] + ($proxy ? ['src-address' => $source.'/32'] : []));
            } catch (\Throwable $e) {
                // A timeout can happen after the router applied a write. Keep the
                // reservation so another admin cannot silently take over.
                try {
                    $api->command('/ip/firewall/nat/set', ['.id' => $rule['.id'], 'disabled' => 'yes']);
                } catch (\Throwable) {
                }
                throw $e;
            }

            if ($foreignOwner) Log::notice('ONT remote takeover', $audit + ['stage' => 'completed']);
            return $this->publicLease($lease);
        });
    }

    public function close(int $nasId, int $userId): void
    {
        $nas = Nas::forCurrentCompany()->findOrFail($nasId);
        $this->locked($nas, function (RouterOsApiClient $api) use ($nas, $userId) {
            $lease = Cache::get($this->key($nas->id));
            $this->require(is_array($lease) && (int) $lease['user_id'] === $userId, 'Sesi remote ini bukan milik Anda atau harus ditutup manual melalui Winbox.');
            $rule = $this->rule($api);
            $this->closeOwned($api, $nas, $lease, $rule);
        });
    }

    /** Caller holds the NAS mutex and has checked ownership; never reacquire it. */
    private function closeOwned(RouterOsApiClient $api, Nas $nas, array $lease, array $rule): void
    {
        $unusedPlaceholder = ($rule['to-addresses'] ?? '') === '192.0.2.1'
            && $this->isTrue($rule['disabled'] ?? 'false') && empty($rule['dst-address']);
        // Disable before clearing only this remote flow, not all conntrack.
        $api->command('/ip/firewall/nat/set', ['.id' => $rule['.id'], 'disabled' => 'yes']);
        $watchdogs = $api->command('/system/scheduler/print', ['?name' => 'VIZBILL-ONT-WATCH'])['rows'];
        foreach ($watchdogs as $task) {
            $this->require(($task['on-event'] ?? '') === ($lease['watchdog'] ?? null) && ($task['comment'] ?? '') === self::COMMENT,
                'Pengaman remote berubah di luar aplikasi. NAT sudah dinonaktifkan; periksa scheduler melalui Winbox.');
            $api->command('/system/scheduler/disable', ['.id' => $task['.id']]);
        }
        $this->clearConnections($api, $lease['host'], $unusedPlaceholder ? '192.0.2.1' : $lease['ip']);
        $tasks = $api->command('/system/scheduler/print', ['?name' => 'VIZBILL-ONT-WATCH'])['rows'];
        foreach ($tasks as $task) {
            $this->require(($task['on-event'] ?? '') === ($lease['watchdog'] ?? null) && ($task['comment'] ?? '') === self::COMMENT,
                'Pengaman remote berubah di luar aplikasi. NAT sudah dinonaktifkan; periksa scheduler melalui Winbox.');
            $api->command('/system/scheduler/remove', ['.id' => $task['.id']]);
        }
        // Only release the exact source ACL recorded by OUR old public-proxy
        // lease, after disabling and cleaning its flow. Never widen a custom ACL.
        $proxySource = $lease['source_address'] ?? null;
        if (!empty($lease['proxy']) && ($lease['mode'] ?? '') === 'public' && $proxySource
            && in_array($rule['src-address'] ?? '', [$proxySource, $proxySource.'/32'], true)
            && empty($rule['src-address-list'])) {
            $api->command('/ip/firewall/nat/set', ['.id' => $rule['.id'], 'disabled' => 'yes', 'src-address' => '']);
        }
        $this->require(Cache::forget($this->key($nas->id)), 'Remote dinonaktifkan tetapi reservasi belum terhapus. Ulangi Tutup Remote.');
    }

    public function publicLease(array $lease): array
    {
        $public = array_intersect_key($lease, array_flip(['nas_id', 'session_id', 'ip', 'url', 'mode', 'opened_at']));
        if (!empty($lease['proxy'])) {
            $public['url'] = '/radius/online-users/ont-remote/connect/'.(int) $lease['nas_id'];
            $public['access'] = 'proxy';
        }
        return $public;
    }

    public function proxyLease(int $nasId, int $userId): array
    {
        abort_unless(config('radius.ont_remote_enabled') && config('ont_remote.proxy_enabled'), 403);
        $nas = Nas::forCurrentCompany()->findOrFail($nasId);
        $lease = Cache::get($this->key($nasId));
        abort_unless(is_array($lease) && !empty($lease['proxy']) && (int) $lease['user_id'] === $userId, 403);
        abort_unless(now()->diffInSeconds(\Carbon\Carbon::parse($lease['opened_at']), true) < 300, 410, 'Sesi remote berakhir. Buka kembali dari VIZBILL.');
        ['host' => $host] = $this->endpoint($nas);
        abort_unless($host === $lease['host'], 409);
        abort_unless(RadAcct::online()->fresh()->whereKey($lease['session_id'])->where('framedipaddress', $lease['ip'])->whereIn('nasipaddress', $nas->accountingAddresses())->exists(), 410);
        return $lease;
    }

    public static function proxyFingerprint(array $lease): string
    {
        $fields = [];
        foreach (['nas_id', 'session_id', 'user_id', 'ip', 'host', 'opened_at', 'watchdog', 'proxy', 'source_address'] as $key) $fields[$key] = $lease[$key] ?? null;
        return hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    /** Keep the existing NAS mutex throughout verification and the bounded HTTP request. */
    public function withProxyLease(int $nasId, int $userId, string $fingerprint, callable $work): mixed
    {
        $nas = Nas::forCurrentCompany()->findOrFail($nasId);
        return $this->locked($nas, function (RouterOsApiClient $api) use ($nasId, $userId, $fingerprint, $work) {
            $lease = $this->proxyLease($nasId, $userId);
            abort_unless(hash_equals($fingerprint, self::proxyFingerprint($lease)), 410);
            $rule = $this->rule($api);
            $source = $rule['src-address'] ?? '';
            abort_unless(!$this->isTrue($rule['disabled'] ?? 'false') && ($rule['dst-address'] ?? '') === $lease['host']
                && ($rule['to-addresses'] ?? '') === $lease['ip'] && in_array($source, [$lease['source_address'], $lease['source_address'].'/32'], true)
                && empty($rule['src-address-list']), 409, 'Rule remote berubah. Tutup remote dan periksa melalui Winbox.');
            $tasks = $api->command('/system/scheduler/print', ['?name' => 'VIZBILL-ONT-WATCH'])['rows'];
            abort_unless(count($tasks) === 1 && !$this->isTrue($tasks[0]['disabled'] ?? 'false') && ($tasks[0]['on-event'] ?? '') === $lease['watchdog'], 409);
            return $work($lease);
        }, 6);
    }

    private function locked(Nas $nas, callable $callback, int $waitSeconds = 0): mixed
    {
        // Dedicated opt-in prevents independent primary/standby caches from both
        // controlling the same router. Enable on ONE active application node only.
        abort_unless(config('radius.ont_remote_enabled'), 403, 'Remote ONT belum diaktifkan pada server aplikasi ini.');
        $router = Router::where('nas_id', $nas->id)->first();
        abort_unless($router && (int) ($router->company_id ?: 1) === (int) ($nas->company_id ?: 1), 404);
        ['host' => $host] = $this->endpoint($nas);
        $this->require((bool) ($nas->api_user && $nas->api_password), 'Kredensial API router belum lengkap.');
        $lock = Cache::lock($this->key($nas->id).':lock', 120);
        // Browsers fetch CSS/images/scripts concurrently. Queue those reads briefly
        // under the same mutex instead of rejecting every parallel asset request.
        // Opening/closing still fails immediately; no HTTP POST is retried.
        try { $acquired = $waitSeconds > 0 ? $lock->block($waitSeconds) : $lock->get(); }
        catch (\Illuminate\Contracts\Cache\LockTimeoutException) { $acquired = false; }
        $this->require($acquired, 'Router sedang memproses remote. Coba beberapa saat lagi.');
        $api = app(RouterOsApiClient::class);
        try {
            $api->connect($host, (int) ($router->api_port ?: 8728), $nas->api_user, $nas->api_password);

            return $callback($api);
        } finally {
            $api->close();
            $lock->release();
        }
    }

    private function rule(RouterOsApiClient $api): array
    {
        $rules = $api->command('/ip/firewall/nat/print', ['?comment' => self::COMMENT])['rows'];
        $this->require(count($rules) === 1, 'Pasang tepat satu rule Vizbill ONT dari script terbaru terlebih dahulu.');
        $rule = $rules[0];
        foreach (['chain' => 'dstnat', 'action' => 'dst-nat', 'protocol' => 'tcp', 'dst-port' => (string) self::PORT,
            'to-ports' => '80', 'dst-address-type' => 'local'] as $key => $value) {
            $this->require(($rule[$key] ?? null) === $value, 'Rule Vizbill ONT berbeda dari konfigurasi standar (TCP 8088 ke 80). Periksa melalui Winbox.');
        }
        $this->require(in_array($rule['src-address-list'] ?? '', ['', self::LEGACY_ADMINS], true), 'Rule Vizbill ONT menggunakan pembatasan IP khusus. Periksa melalui Winbox; konfigurasi khusus tidak dihapus otomatis.');
        $this->require(! empty($rule['.id']) && ! $this->isTrue($rule['dynamic'] ?? 'false') && ! $this->isTrue($rule['invalid'] ?? 'false'), 'Rule Vizbill ONT tidak valid.');

        return $rule;
    }

    private function endpoint(Nas $nas): array
    {
        $vpn = trim((string) $nas->vpn_ip) !== '';
        // Match existing NAS/API transport. An invalid configured VPN must NOT
        // silently fall back to public management access.
        $host = NasAddress::ip($vpn ? $nas->vpn_ip : $nas->nasname);
        $this->require((bool) ($host && $this->usableIp($host)), $vpn
            ? 'IP VPN NAS tidak valid. Perbaiki koneksi VPN; tidak dialihkan otomatis ke IP publik.'
            : 'IP NAS langsung tidak valid untuk remote ONT IPv4.');

        return ['host' => $host, 'mode' => $vpn ? 'vpn' : 'public'];
    }

    private function checkPort(RouterOsApiClient $api, string $ruleId): void
    {
        $services = $api->command('/ip/service/print', ['?port' => (string) self::PORT, '.proplist' => 'port,disabled'])['rows'];
        foreach ($services as $service) {
            $this->require($this->isTrue($service['disabled'] ?? 'false') || (string) ($service['port'] ?? '') !== (string) self::PORT,
                'Port 8088 sedang digunakan layanan router. Periksa melalui Winbox; layanan tersebut tidak diubah otomatis.');
        }
        $rules = $api->command('/ip/firewall/nat/print', ['?chain' => 'dstnat', '.proplist' => '.id,chain,protocol,dst-port,disabled'])['rows'];
        foreach ($rules as $rule) {
            if (($rule['.id'] ?? '') === $ruleId || $this->isTrue($rule['disabled'] ?? 'false') || ($rule['chain'] ?? '') !== 'dstnat'
                || ! in_array($rule['protocol'] ?? '', ['', 'tcp', '6'], true)) {
                continue;
            }
            // Explicit overlapping ports/ranges only; catch-all Hotspot jump rules
            // use separate interface predicates and must not be modified here.
            foreach (explode(',', $rule['dst-port'] ?? '') as $range) {
                $bounds = explode('-', trim($range));
                if (ctype_digit($bounds[0]) && (! isset($bounds[1]) || ctype_digit($bounds[1]))) {
                    $this->require((int) $bounds[0] > self::PORT || (int) ($bounds[1] ?? $bounds[0]) < self::PORT,
                        'Port 8088 bertabrakan dengan rule NAT lain. Periksa melalui Winbox; rule tersebut tidak diubah otomatis.');
                }
            }
        }
    }

    private function verifyLive(RouterOsApiClient $api, RadAcct $session, string $ip): array
    {
        $ppp = $api->command('/ppp/active/print', ['?name' => $session->username, '.proplist' => '.id,name,address,caller-id'])['rows'];
        $found = collect($ppp)->first(fn ($row) => ($row['name'] ?? '') === $session->username && ($row['address'] ?? '') === $ip);
        $menu = '/ppp active';
        if (! $found) {
            $menu = '/ip hotspot active';
            $hotspot = $api->command('/ip/hotspot/active/print', ['?user' => $session->username, '.proplist' => '.id,user,address,mac-address'])['rows'];
            $found = collect($hotspot)->first(fn ($row) => ($row['user'] ?? '') === $session->username && ($row['address'] ?? '') === $ip
                && $session->callingstationid && strcasecmp($row['mac-address'] ?? '', $session->callingstationid) === 0);
        }
        $this->require((bool) $found, 'IP/username tidak cocok dengan sesi aktif di MikroTik. Muat ulang daftar sebelum remote.');
        $this->require((bool) preg_match('/^\*[A-Fa-f0-9]+$/D', $found['.id'] ?? ''), 'Identitas sesi MikroTik tidak valid.');

        return ['menu' => $menu, 'id' => $found['.id'], 'username' => (string) $session->username,
            'user_field' => $menu === '/ppp active' ? 'name' : 'user'];
    }

    /** Router-local timeout works even if the web server/browser disappears. */
    private function watchdog(array $live, string $host, string $target): string
    {
        return ':local task [/system scheduler find where name="VIZBILL-ONT-WATCH"]; '
            .':local live false; :do { :if ((['.$live['menu'].' get '.$live['id'].' address] = "'.$target.'") && (['.$live['menu'].' get '.$live['id'].' '.$live['user_field'].'] = '.$this->quote($live['username']).')) do={ :set live true } } on-error={}; '
            .':if (([/system scheduler get $task run-count] >= 30) || (!$live)) do={ '
            .'/ip firewall nat disable [find where comment="Vizbill ONT"]; '
            .'/system scheduler disable $task; '
            .$this->cleanupSource($host, $target)
            .'/system scheduler remove $task };';
    }

    private function installWatchdog(RouterOsApiClient $api, string $source): void
    {
        $tasks = $api->command('/system/scheduler/print', ['?name' => 'VIZBILL-ONT-WATCH'])['rows'];
        $this->require(count($tasks) === 0, 'Scheduler VIZBILL-ONT-WATCH sudah ada. Tutup sesi sebelumnya atau periksa melalui Winbox.');
        $clock = $api->command('/system/clock/print')['rows'][0] ?? [];
        $this->require(! empty($clock['date']), 'Tanggal router tidak terbaca.');
        try {
            $api->command('/system/scheduler/add', ['name' => 'VIZBILL-ONT-WATCH', 'comment' => self::COMMENT,
                'start-date' => $clock['date'], 'start-time' => '00:00:00', 'interval' => '00:00:10',
                'policy' => 'read,write,test', 'on-event' => $source, 'disabled' => 'no']);
        } catch (\RuntimeException $e) {
            $this->require(! str_contains(strtolower($e->getMessage()), 'device-mode'), $this->schedulerMessage());
            throw $e;
        }
    }

    private function checkSchedulerSupport(RouterOsApiClient $api): void
    {
        $version = $api->command('/system/resource/print', ['.proplist' => 'version'])['rows'][0]['version'] ?? '';
        if (! str_starts_with($version, '7.')) {
            return;
        }
        try {
            $mode = $api->command('/system/device-mode/print')['rows'][0] ?? [];
        } catch (\RuntimeException $e) {
            // Older ROS 7 builds have no device-mode menu; keep their scheduler
            // behavior. Never ignore a timeout or a permission/device restriction.
            if (preg_match('/no such command|bad command name/i', $e->getMessage())) {
                return;
            }
            throw $e;
        }
        $this->require(! $this->isTrue($mode['flagged'] ?? 'false'), 'RouterOS berstatus flagged. Audit keamanan konfigurasi router sebelum mengaktifkan remote; pembatasan tidak dilewati otomatis.');
        $this->require(! array_key_exists('scheduler', $mode) || $this->isTrue($mode['scheduler']), $this->schedulerMessage());
    }

    private function schedulerMessage(): string
    {
        return 'Scheduler diblokir Device Mode RouterOS. Aktifkan izin Scheduler pada router dengan konfirmasi fisik saat jadwal pemeliharaan; proses dapat me-reboot router. VPN/password API tidak perlu diganti. Remote tidak dibuka tanpa pengaman ini.';
    }

    private function clearConnections(RouterOsApiClient $api, string $host, string $target): void
    {
        // A freshly installed placeholder has never forwarded to an ONT. Avoid
        // walking a busy router's entire connection table just to find nothing.
        if ($target === '192.0.2.1') {
            return;
        }
        $this->require($this->usableIp($host) && $this->usableIp($target), 'Alamat pembersihan remote tidak valid.');
        $id = null;
        try {
            $reply = $api->command('/system/script/add', ['name' => 'VIZBILL-ONT-CLEAN-'.bin2hex(random_bytes(5)),
                'comment' => self::COMMENT.' temporary exact-flow cleanup', 'policy' => 'read,write,test',
                'source' => $this->cleanupSource($host, $target)]);
            $id = $reply['done']['ret'] ?? null;
            $this->require((bool) $id, 'ID pembersihan remote tidak terbaca.');
            // Measured 17s on a router with 39k entries. Only this cleanup may
            // wait longer; ordinary API reads keep their original short timeout.
            $api->setReadTimeout(30);
            $api->command('/system/script/run', ['number' => $id]);
        } finally {
            try {
                $api->setReadTimeout((float) config('radius.api_timeout', 3) + 1);
            } catch (\Throwable) {
            }
            if ($id) {
                try {
                    $api->command('/system/script/remove', ['.id' => $id]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }

    private function cleanupSource(string $host, string $target): string
    {
        // Native matching avoids returning tens of thousands of rows over API.
        // Support both legacy address:port and newer separate address/port fields.
        $pattern = '^'.str_replace('.', '[.]', $host).'(:'.self::PORT.')?$';

        return ':foreach row in=[/ip firewall connection print as-value where protocol=tcp dst-address~'.$this->quote($pattern).'] do={ '
            .':local c ($row->".id"); '
            .':local matched false; :do { '
            .':local dst [:tostr ($row->"dst-address")]; '
            .':local reply [:tostr ($row->"reply-src-address")]; '
            .':if (($dst = "'.$host.':'.self::PORT.'") && ($reply = "'.$target.':80")) do={ :set matched true }; '
            .':if (($dst = "'.$host.'") && ($reply = "'.$target.'")) do={ '
            .':if ((($row->"dst-port") = '.self::PORT.') && (($row->"reply-src-port") = 80)) do={ :set matched true } }; '
            .':if (!($row->"dstnat")) do={ :set matched false } '
            .'} on-error={ :set matched false }; '
            .':if ($matched) do={ /ip firewall connection remove $c } }; ';
    }

    private function usableIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $parts = array_map('intval', explode('.', $ip));

        return $parts[0] > 0 && $parts[0] < 224 && $parts[0] !== 127 && ! ($parts[0] === 169 && $parts[1] === 254)
            && $ip !== '255.255.255.255';
    }

    private function isTrue(mixed $value): bool
    {
        return in_array($value, [true, 'true', 'yes', '1', 1], true);
    }

    private function quote(string $value): string
    {
        // RouterOS strings also interpolate $, unlike JSON strings. Encode all
        // controls rather than allowing subscriber data to become script code.
        $escaped = '';
        foreach (str_split($value) as $byte) {
            $escaped .= match (true) {
                ord($byte) < 32 || ord($byte) === 127 => '\\'.strtoupper(bin2hex($byte)),
                in_array($byte, ['\\', '"', '$'], true) => '\\'.$byte,
                default => $byte,
            };
        }

        return '"'.$escaped.'"';
    }

    private function key(int $nasId): string
    {
        return 'vizbill:ont-remote:nas:'.$nasId;
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['remote' => $message]);
        }
    }
}
