<?php

namespace App\Services;

use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RouterTrafficService
{
    /** @var array<int, int> */
    protected array $preloadedPorts = [];

    /** Null allowed IDs means unrestricted within active company; an empty list deliberately means no NAS. */
    public function getRealTraffic($nasId = null, ?array $allowedNasIds = null, bool $forceRefresh = false): array
    {
        $query = Nas::forCurrentCompany()->orderBy('id');
        if ($allowedNasIds !== null) $query->whereIn('id', $allowedNasIds ?: [0]);
        if (is_numeric($nasId)) $query->where('id', (int) $nasId);
        elseif (!in_array($nasId, [null, '', 'all'], true)) $query->whereRaw('1 = 0');
        $nases = $query->get();

        if ($nases->isEmpty()) {
            return [
                'download_mbps' => null,
                'upload_mbps' => null,
                'total_mbps' => null,
                'peak_mbps_today' => null,
                'download_gb_today' => null,
                'upload_gb_today' => null,
                'total_gb_today' => null,
                'daily_usage_status' => 'unavailable',
                'history' => [],
                'source_type' => 'unavailable',
                'source_label' => 'Belum ada router NAS terdaftar pada perusahaan/area ini.',
                'data_available' => false,
                'coverage' => 'unavailable',
                'measured_nas_ids' => [],
                'online_nas_ids' => [],
                'selected_nas_count' => 0,
                'router_online' => false,
                'active_ppp_users' => [],
                'active_hotspot_users' => [],
            ];
        }
        $this->preloadedPorts = $nases->isNotEmpty()
            ? Router::whereIn('nas_id', $nases->pluck('id'))->pluck('api_port', 'nas_id')->all()
            : [];
        $apisByNas = $this->probeAllNases($nases, $this->preloadedPorts, $forceRefresh);

        $now = now()->timezone('Asia/Jakarta');
        $scope = hash('sha256', json_encode([$nasId, $allowedNasIds, $nases->pluck('id')->all()]));
        $rx = 0.0; $tx = 0.0; $sources = []; $measured = []; $online = []; $ppp = []; $hotspot = [];
        $download = 0.0; $upload = 0.0; $observed = false; $partialUsage = false;
        foreach ($nases as $nas) {
            $api = $apisByNas[$nas->id] ?? ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
            if (($api['status'] ?? '') === 'online') $online[] = $nas->id;
            $ppp = array_merge($ppp, $api['ppp_active'] ?? []);
            $hotspot = array_merge($hotspot, $api['hotspot_active'] ?? []);
            $rate = !empty($api['traffic_available']) ? $api : $this->accountingRate($nas);
            if ($rate && isset($rate['rx_mbps'], $rate['tx_mbps'])) {
                $rx += $rate['rx_mbps']; $tx += $rate['tx_mbps'];
                $sources[] = !empty($api['traffic_available']) ? 'routeros' : 'radius';
                $measured[] = $nas->id;
            }
            $usage = $this->observedDailyUsage($nas);
            $download += $usage['download_bytes']; $upload += $usage['upload_bytes'];
            $observed = $observed || $usage['observed'];
            $partialUsage = $partialUsage || $usage['partial'];
        }
        $available = count($measured) > 0;
        $complete = $available && count($measured) === $nases->count();
        $types = array_unique($sources);
        $type = !$available ? 'unavailable' : (count($types) > 1 ? 'mixed' : reset($types));
        $label = ['routeros' => 'Terukur melalui API MikroTik', 'radius' => 'Terukur dari interval accounting RADIUS', 'mixed' => 'Terukur melalui API + RADIUS', 'unavailable' => 'Data tidak tersedia; periksa VPN/API dan accounting'][$type];
        if ($available && !$complete) $label .= ' (sebagian router)';
        $total = $available ? round($rx + $tx, 2) : null;
        $peakKey = 'traffic:v3:peak:'.$now->toDateString().':'.$scope;
        $historyKey = 'traffic:v3:history:'.$now->toDateString().':'.$scope;
        $peak = Cache::get($peakKey);
        if ($available) {
            $peak = max((float) ($peak ?? 0), $total);
            Cache::put($peakKey, $peak, $now->copy()->endOfDay());
        }
        $history = Cache::get($historyKey, []);
        $last = end($history);
        // No synthetic zero points: only append a sample that was actually measured.
        if ($available && (!$last || $now->timestamp - $last['timestamp'] >= 10)) {
            $history[] = ['time' => $now->format('H:i:s'), 'timestamp' => $now->timestamp, 'rx' => round($rx, 2), 'tx' => round($tx, 2), 'partial' => !$complete];
            $history = array_slice($history, -20);
            Cache::put($historyKey, $history, $now->copy()->endOfDay());
        }
        return [
            'download_mbps' => $available ? round($rx, 2) : null, 'upload_mbps' => $available ? round($tx, 2) : null, 'total_mbps' => $total,
            'peak_mbps_today' => $peak, 'download_gb_today' => $observed ? round($download / 1073741824, 3) : null,
            'upload_gb_today' => $observed ? round($upload / 1073741824, 3) : null, 'total_gb_today' => $observed ? round(($download + $upload) / 1073741824, 3) : null,
            'daily_usage_status' => !$observed ? 'unavailable' : ($partialUsage ? 'partial' : 'recorded'),
            'history' => $history, 'source_type' => $type, 'source_label' => $label,
            'data_available' => $available, 'coverage' => $complete ? 'complete' : ($available ? 'partial' : 'unavailable'),
            'measured_nas_ids' => $measured, 'online_nas_ids' => $online, 'selected_nas_count' => $nases->count(),
            'router_online' => count($online) > 0, 'active_ppp_users' => array_values(array_unique($ppp)), 'active_hotspot_users' => array_values(array_unique($hotspot)),
        ];
    }

    /**
     * Probe a batch of NAS routers, serving fresh/stale cache with parallel background refresh.
     * Falls back seamlessly to per-router probeRouter() when subclassed, mocked, or single NAS.
     *
     * @param iterable<int, Nas> $nases
     * @param array<int, int> $portsByNas
     * @return array<int, array<string, mixed>>
     */
    protected function probeAllNases(iterable $nases, array $portsByNas, bool $forceRefresh = false): array
    {
        $results = [];
        $syncRefresh = [];
        $swrRefresh = [];
        $metaById = [];
        $isConsole = app()->runningInConsole();
        $isRealClass = static::class === self::class;
        $isRealClient = $isRealClass && get_class(app(RouterOsApiClient::class)) === RouterOsApiClient::class;

        if (!$isRealClient) {
            foreach ($nases as $nas) {
                $results[$nas->id] = $this->probeRouter($nas);
            }
            return $results;
        }

        foreach ($nases as $nas) {
            $port = (int) ($portsByNas[$nas->id] ?? 8728);
            $key = hash('sha256', implode('|', [$nas->id, $nas->apiHost(), $port, $nas->api_user, $nas->api_password]));
            $cacheKey = 'traffic:v3:api:' . $key;
            $backoffKey = 'traffic:v3:offline:' . $nas->id;
            $metaById[$nas->id] = ['nas' => $nas, 'port' => $port, 'cacheKey' => $cacheKey, 'backoffKey' => $backoffKey];

            if ($forceRefresh) {
                Cache::forget($backoffKey);
                Cache::forget($cacheKey);
                $syncRefresh[] = $nas;
                continue;
            }

            if (Cache::has($backoffKey)) {
                $results[$nas->id] = ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
                continue;
            }

            $fresh = Cache::get($cacheKey);
            if (is_array($fresh)) {
                $results[$nas->id] = $fresh;
                continue;
            }

            $stale = Cache::get($cacheKey . ':stale');
            if (is_array($stale) && !$isConsole) {
                $results[$nas->id] = $stale;
                $swrRefresh[] = $nas;
                continue;
            }

            $syncRefresh[] = $nas;
        }

        if (!empty($syncRefresh)) {
            if (count($syncRefresh) > 1) {
                $batchResults = $this->runParallelBatch($syncRefresh, $metaById);
                foreach ($batchResults as $nasId => $res) {
                    $results[$nasId] = $res;
                }
            } else {
                foreach ($syncRefresh as $nas) {
                    $results[$nas->id] = $this->probeRouter($nas);
                }
            }
        }

        if (!empty($swrRefresh)) {
            $batchHash = md5(implode(',', array_map(fn ($n) => $n->id, $swrRefresh)));
            $pendingKey = 'traffic:v3:swr_batch:' . $batchHash;
            if (Cache::add($pendingKey, 1, 20)) {
                app()->terminating(function () use ($swrRefresh, $metaById, $pendingKey) {
                    try {
                        $this->runParallelBatch($swrRefresh, $metaById);
                    } catch (Throwable $e) {
                    } finally {
                        Cache::forget($pendingKey);
                    }
                });
            }
        }

        return $results;
    }

    /**
     * Execute parallel MikroTik traffic probes and persist per-NAS caches.
     *
     * @param array<int, Nas> $nases
     * @param array<int, array<string, mixed>> $metaById
     * @return array<int, array<string, mixed>>
     */
    protected function runParallelBatch(array $nases, array $metaById): array
    {
        $portsByNas = [];
        $wanIfByNas = [];
        foreach ($nases as $nas) {
            $portsByNas[$nas->id] = $metaById[$nas->id]['port'];
            $wanIfByNas[$nas->id] = Cache::get('traffic:v3:wan_if:' . $nas->id);
        }

        $timeout = (float) config('radius.api_timeout', 3.0);
        $rawResults = app(MikroTikProbeService::class)->probeBatch($nases, $portsByNas, 'traffic', $timeout, $wanIfByNas);
        $capacityService = app(RouterCapacityService::class);
        $mapped = [];

        foreach ($nases as $nas) {
            $raw = $rawResults[$nas->id] ?? ['status' => 'offline'];
            $meta = $metaById[$nas->id];
            $result = ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];

            if (($raw['status'] ?? '') === 'online') {
                $result['status'] = 'online';
                if (!empty($raw['sys_res']) && is_array($raw['sys_res'])) {
                    try {
                        $capacityService->seedFromResource($nas, $raw['sys_res']);
                    } catch (Throwable $e) {
                    }
                }
                if (!empty($raw['wan_if_invalid'])) {
                    Cache::forget('traffic:v3:wan_if:' . $nas->id);
                } elseif (!empty($raw['wan_if_discovered']) && !empty($raw['wan_if'])) {
                    Cache::put('traffic:v3:wan_if:' . $nas->id, $raw['wan_if'], 900);
                }
                if (!empty($raw['traffic_available']) && isset($raw['rx_mbps'], $raw['tx_mbps'])) {
                    $result['rx_mbps'] = (float) $raw['rx_mbps'];
                    $result['tx_mbps'] = (float) $raw['tx_mbps'];
                    $result['interface'] = $raw['interface'] ?? null;
                    $result['traffic_available'] = true;
                }
                $result['ppp_active'] = array_values(array_filter(array_column($raw['ppp_rows'] ?? [], 'name')));
                $result['hotspot_active'] = array_values(array_filter(array_column($raw['hotspot_rows'] ?? [], 'user')));
            } else {
                Cache::put($meta['backoffKey'], 1, 180);
                $capacityService->markOffline($nas, (string) ($raw['error'] ?? 'Offline'));
            }

            Cache::put($meta['cacheKey'], $result, 45);
            Cache::put($meta['cacheKey'] . ':stale', $result, 300);
            $mapped[$nas->id] = $result;
        }

        return $mapped;
    }

    protected function probeRouter(Nas $nas): array
    {
        $port = (int) ($this->preloadedPorts[$nas->id] ?? (Router::where('nas_id', $nas->id)->value('api_port') ?: 8728));
        $key = hash('sha256', implode('|', [$nas->id, $nas->apiHost(), $port, $nas->api_user, $nas->api_password]));
        $cacheKey = 'traffic:v3:api:' . $key;
        $backoffKey = 'traffic:v3:offline:' . $nas->id;

        if (Cache::has($backoffKey)) {
            return ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
        }

        return app(RouterProbeCache::class)->remember($cacheKey, 45, function () use ($nas, $port, $backoffKey) {
            $result = ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
            if (!$nas->apiHost() || !$nas->api_user || !$nas->api_password) return $result;
            $client = app(RouterOsApiClient::class);
            $wanIfKey = 'traffic:v3:wan_if:' . $nas->id;
            $cachedTarget = Cache::get($wanIfKey);
            try {
                $client->connect($nas->apiHost(), $port, $nas->api_user, (string) $nas->api_password, (float) config('radius.api_timeout', 3.0));
                $result['status'] = 'online';
                // Sekalian baca /system/resource pada koneksi TCP yang sama agar RouterCapacityService tidak login 2x
                try {
                    $sysRes = $client->command('/system/resource/print')['rows'][0] ?? [];
                    if (!empty($sysRes)) {
                        app(RouterCapacityService::class)->seedFromResource($nas, $sysRes);
                    }
                } catch (Throwable $e) {}
                $target = is_string($cachedTarget) && $cachedTarget !== '' ? $cachedTarget : null;
                if (!$target) {
                    $interfaces = $client->command('/interface/print', ['.proplist' => 'name,running,type'])['rows'];
                    $running = array_values(array_filter($interfaces, fn ($i) => ($i['running'] ?? 'false') === 'true'));
                    try {
                        $members = $client->command('/interface/list/member/print', ['?list' => 'WAN', '.proplist' => 'interface'])['rows'];
                        $wan = array_column($members, 'interface');
                        $candidates = array_values(array_filter($running, fn ($i) => in_array($i['name'], $wan, true)));
                        if (count($candidates) === 1) $target = $candidates[0]['name'];
                    } catch (Throwable $e) {}
                    if (!$target) {
                        try {
                            $routes = $client->command('/ip/route/print', ['?dst-address' => '0.0.0.0/0', '?active' => 'true', '.proplist' => 'gateway,immediate-gw'])['rows'];
                            $names = [];
                            foreach ($routes as $route) {
                                $gateway = $route['immediate-gw'] ?? $route['gateway'] ?? '';
                                $names[] = str_contains($gateway, '%') ? substr($gateway, strrpos($gateway, '%') + 1) : $gateway;
                            }
                            $candidates = array_values(array_filter($running, fn ($i) => in_array($i['name'], $names, true)));
                            if (count($candidates) === 1) $target = $candidates[0]['name'];
                        } catch (Throwable $e) {}
                    }
                    if (!$target) {
                        $candidates = array_values(array_filter($running, fn ($i) => preg_match('/wan|internet|pppoe-out/i', $i['name'])));
                        if (count($candidates) === 1) $target = $candidates[0]['name'];
                    }
                    if ($target) {
                        Cache::put($wanIfKey, $target, 900);
                    }
                }
                if ($target) {
                    try {
                        $row = $client->command('/interface/monitor-traffic', ['interface' => $target, 'once' => ''])['rows'][0] ?? [];
                        if (isset($row['rx-bits-per-second'], $row['tx-bits-per-second'])) {
                            $result += ['rx_mbps' => (float) $row['rx-bits-per-second'] / 1000000, 'tx_mbps' => (float) $row['tx-bits-per-second'] / 1000000, 'interface' => $target];
                            $result['traffic_available'] = true;
                        }
                    } catch (Throwable $e) {
                        if ($cachedTarget) {
                            Cache::forget($wanIfKey);
                        }
                    }
                }
                try { $result['ppp_active'] = array_values(array_filter(array_column($client->command('/ppp/active/print', ['.proplist' => 'name'])['rows'], 'name'))); } catch (Throwable $e) {}
                try { $result['hotspot_active'] = array_values(array_filter(array_column($client->command('/ip/hotspot/active/print', ['.proplist' => 'user'])['rows'], 'user'))); } catch (Throwable $e) {}
            } catch (Throwable $e) {
                // Backoff 3 menit jika router tidak terjangkau agar tidak memperlambat setiap refresh dashboard realtime
                Cache::put($backoffKey, 1, 180);
                app(RouterCapacityService::class)->markOffline($nas, $e->getMessage());
            }
            finally { $client->close(); }
            return $result;
        });
    }

    protected function accountingRate(Nas $nas): ?array
    {
        try {
            $rows = RadAcct::online()->fresh()->whereIn('nasipaddress', $nas->accountingAddresses())->get(['radacctid','acctupdatetime','acctinputoctets','acctoutputoctets']);
            $key = 'traffic:v3:accounting:'.$nas->id;
            $previous = Cache::get($key, []); $next = []; $rx = 0.0; $tx = 0.0; $measured = false;
            foreach ($rows as $row) {
                $sample = ['time' => $row->acctupdatetime->timestamp, 'in' => (float) $row->acctinputoctets, 'out' => (float) $row->acctoutputoctets, 'rx' => null, 'tx' => null];
                $old = $previous[$row->radacctid] ?? null;
                if ($old && $sample['time'] > $old['time'] && $sample['in'] >= $old['in'] && $sample['out'] >= $old['out']) {
                    $elapsed = $sample['time'] - $old['time'];
                    $sample['rx'] = ($sample['out'] - $old['out']) * 8 / $elapsed / 1000000;
                    $sample['tx'] = ($sample['in'] - $old['in']) * 8 / $elapsed / 1000000;
                } elseif ($old && $sample['time'] === $old['time'] && $sample['in'] === $old['in'] && $sample['out'] === $old['out']) {
                    $sample['rx'] = $old['rx']; $sample['tx'] = $old['tx'];
                }
                if ($sample['rx'] !== null) { $rx += $sample['rx']; $tx += $sample['tx']; $measured = true; }
                $next[$row->radacctid] = $sample;
            }
            Cache::put($key, $next, max(900, RadAcct::freshnessSeconds() * 2));
            return $measured ? ['rx_mbps' => $rx, 'tx_mbps' => $tx] : null;
        } catch (Throwable $e) { return null; }
    }

    /** Cumulative session counters cannot reconstruct midnight history. Explicitly mark that gap. */
    protected function observedDailyUsage(Nas $nas): array
    {
        $empty = ['download_bytes' => 0, 'upload_bytes' => 0, 'observed' => false, 'partial' => false];
        try {
            $today = now()->timezone('Asia/Jakarta');
            $start = $today->copy()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            $startTs = $start->timestamp;
            $rows = RadAcct::whereIn('nasipaddress', $nas->accountingAddresses())
                ->where(fn ($q) => $q->where('acctstarttime', '>=', $start)->orWhere('acctstoptime', '>=', $start)->orWhere('acctupdatetime', '>=', $start))
                ->select(['radacctid', 'acctstarttime', 'acctinputoctets', 'acctoutputoctets'])
                ->toBase()
                ->get();
            $key = 'traffic:v3:daily:'.$today->toDateString().':'.$nas->id;
            $state = Cache::get($key, []);
            foreach ($rows as $row) {
                $currentIn = (float) $row->acctinputoctets; $currentOut = (float) $row->acctoutputoctets;
                $startedToday = !empty($row->acctstarttime) && (strtotime((string) $row->acctstarttime) >= $startTs);
                $entry = $state[$row->radacctid] ?? ['baseline_in' => $startedToday ? 0 : $currentIn, 'baseline_out' => $startedToday ? 0 : $currentOut, 'partial' => !$startedToday];
                $entry['in'] = max(0, $currentIn - $entry['baseline_in']);
                $entry['out'] = max(0, $currentOut - $entry['baseline_out']);
                $state[$row->radacctid] = $entry;
            }
            Cache::put($key, $state, $today->copy()->addDays(2)->endOfDay());
            $in = array_sum(array_column($state, 'in')); $out = array_sum(array_column($state, 'out'));
            $partial = count(array_filter($state, fn ($entry) => $entry['partial'])) > 0;
            return ['download_bytes' => $out, 'upload_bytes' => $in, 'observed' => count($state) > 0 && (!$partial || $in + $out > 0), 'partial' => $partial];
        } catch (Throwable $e) { return $empty; }
    }
}
