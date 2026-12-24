<?php

namespace App\Services;

use App\Models\Radius\Nas;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Shared read-only API sessions. SNMP is never used to infer customer sessions. */
class RouterSessionSnapshotService
{
    public const FRESH_SECONDS = 30;

    public function cacheKey(Nas $nas, int $port): string
    {
        return 'router:sessions:v1:'.hash('sha256', json_encode([
            $nas->company_id, $nas->id, $nas->apiHost(), $port, $nas->api_user, $nas->api_password,
        ]));
    }

    public function cached(Nas $nas, int $port): ?array
    {
        $sample = Cache::get($this->cacheKey($nas, $port));
        return is_array($sample) && now()->timestamp - ($sample['cached_at'] ?? 0) < self::FRESH_SECONDS
            ? $sample : null;
    }

    public function read(Nas $nas, int $port = 8728): array
    {
        return $this->readBatch([$nas], [$nas->id => $port])[$nas->id];
    }

    public function readBatch(iterable $nases, array $ports = []): array
    {
        $results = []; $pending = []; $locks = [];
        try {
            foreach ($nases as $nas) {
                $port = (int) ($ports[$nas->id] ?? 8728);
                if (isset($results[$nas->id]) || isset($pending[$nas->id])) continue;
                if ($sample = $this->cached($nas, $port)) { $results[$nas->id] = $sample; continue; }
                $lock = Cache::lock($this->cacheKey($nas, $port).':lock', 30);
                // Never issue an unlocked duplicate probe when a collector is busy.
                if (!$lock->get()) { $results[$nas->id] = $this->cached($nas, $port) ?? $this->unknown('busy'); continue; }
                $locks[] = $lock;
                if ($sample = $this->cached($nas, $port)) { $results[$nas->id] = $sample; continue; }
                $pending[$nas->id] = $nas;
            }
            if (count($pending) > 1 && get_class(app(RouterOsApiClient::class)) === RouterOsApiClient::class) {
                $raw = app(MikroTikProbeService::class)->probeBatch($pending, $ports, 'sessions', min(2.0, (float) config('radius.api_timeout', 3)));
                foreach ($pending as $id => $nas) $results[$id] = $this->publish($nas, (int) ($ports[$id] ?? 8728), $raw[$id] ?? []);
            } else {
                foreach ($pending as $id => $nas) $results[$id] = $this->publish($nas, (int) ($ports[$id] ?? 8728), $this->readOne($nas, (int) ($ports[$id] ?? 8728)));
            }
        } catch (Throwable) {
            foreach ($pending as $id => $nas) $results[$id] ??= $this->publish($nas, (int) ($ports[$id] ?? 8728), []);
        } finally {
            foreach ($locks as $lock) $lock->release();
        }
        return $results;
    }

    /** Also seed from a traffic probe already reading sessions on the same TCP connection. */
    public function publish(Nas $nas, int $port, array $raw): array
    {
        $sample = $this->unknown('unavailable');
        $sample['status'] = ($raw['status'] ?? '') === 'online' ? 'online' : 'unknown';
        if ($sample['status'] === 'online') unset($sample['reason']);
        foreach (['ppp', 'hotspot'] as $type) {
            $sample[$type.'_readable'] = $sample['status'] === 'online' && ($raw[$type.'_readable'] ?? false) === true;
            $sample[$type.'_rows'] = $sample[$type.'_readable'] ? array_values($raw[$type.'_rows'] ?? []) : [];
        }
        Cache::put($this->cacheKey($nas, $port), $sample, self::FRESH_SECONDS);
        return $sample;
    }

    private function unknown(string $reason): array
    {
        return ['status' => 'unknown', 'source' => 'routeros', 'reason' => $reason,
            'cached_at' => now()->timestamp, 'checked_at' => now()->toIso8601String(),
            'ppp_readable' => false, 'hotspot_readable' => false, 'ppp_rows' => [], 'hotspot_rows' => []];
    }

    protected function readOne(Nas $nas, int $port): array
    {
        $raw = $this->unknown('unavailable');
        if (!$nas->apiHost() || !$nas->api_user || !$nas->api_password) return $raw;
        $client = app(RouterOsApiClient::class);
        try {
            $client->connect($nas->apiHost(), $port, $nas->api_user, (string) $nas->api_password, min(2.0, (float) config('radius.api_timeout', 3)));
            $raw['status'] = 'online';
            foreach (['ppp' => ['/ppp/active/print', 'name,address,caller-id,uptime,service'],
                'hotspot' => ['/ip/hotspot/active/print', 'user,address,mac-address,uptime']] as $type => [$command, $fields]) {
                try {
                    $raw[$type.'_rows'] = $client->command($command, ['.proplist' => $fields])['rows'];
                    $raw[$type.'_readable'] = true;
                } catch (Throwable) { /* Denied is not an empty/offline sample. */ }
            }
        } catch (Throwable) { /* No credentials or raw router errors in the shared payload. */ }
        finally { $client->close(); }
        return $raw;
    }
}
