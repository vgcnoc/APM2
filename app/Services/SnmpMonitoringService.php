<?php

namespace App\Services;

use App\Models\Router;
use App\Support\SnmpCounterRate;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

class SnmpMonitoringService
{
    public function cacheKey(Router $router): string
    {
        return 'noc:snmp:v1:'.hash('sha256', json_encode([
            $router->id, $router->company_id, $router->nas_id, $router->nas?->apiHost(),
            $router->snmp_port, $router->snmp_interface, $router->snmp_username, $router->snmp_auth_protocol,
            $router->getRawOriginal('snmp_auth_password'), $router->getRawOriginal('snmp_priv_password'),
        ]));
    }

    /** HTTP requests only read this cache, including force-refresh / port-scan requests. */
    public function cached(Router $router): array
    {
        $data = Cache::get($this->cacheKey($router));
        if (!is_array($data) || now()->timestamp - ($data['cached_at'] ?? 0) > (int) config('noc_snmp.fresh_seconds', 40)) {
            return ['status' => 'unknown', 'traffic_available' => false, 'interfaces' => [], 'error' => 'Data SNMP belum tersedia/kedaluwarsa. Periksa collector background.'];
        }
        return $data;
    }

    public function collect(iterable $routers): int
    {
        $items = [];
        foreach ($routers as $router) if ($router->noc_protocol === 'snmp' && $router->nas) $items[] = $router;
        $completed = 0;
        foreach (array_chunk($items, max(1, (int) config('noc_snmp.concurrency', 8))) as $chunk) {
            $locks = []; $jobs = [];
            try {
                foreach ($chunk as $router) {
                    $key = $this->cacheKey($router);
                    $lock = Cache::lock($key.':lock', 20);
                    if (!$lock->get()) continue;
                    $locks[] = $lock;
                    // Do not re-poll from duplicate scheduler invocations within the same 10s interval.
                    $last = Cache::get($key);
                    if (is_array($last) && now()->timestamp - ($last['cached_at'] ?? 0) < 8) continue;
                    try {
                        $jobs[(string) $router->id] = ['router' => $router, 'input' => json_encode([
                            'host' => $router->nas->apiHost(), 'port' => $router->snmp_port ?: 161,
                            'username' => $router->snmp_username, 'auth_protocol' => $router->snmp_auth_protocol ?: 'SHA256',
                            'auth_password' => $router->snmp_auth_password, 'priv_password' => $router->snmp_priv_password,
                            'interface' => $router->snmp_interface, 'timeout_us' => config('noc_snmp.timeout_us', 500000),
                            'max_interfaces' => config('noc_snmp.max_interfaces', 64),
                        ], JSON_THROW_ON_ERROR)];
                    } catch (\Throwable) {
                        $this->store($router, ['status' => 'unknown', 'error_code' => 'credentials_invalid']);
                    }
                }
                if (!$jobs) continue;
                $results = Process::pool(function (Pool $pool) use ($jobs) {
                    foreach ($jobs as $id => $job) $pool->as($id)->path(base_path())->timeout((int) config('noc_snmp.worker_timeout', 10))
                        ->input($job['input'])->command([MikroTikProbeService::phpCliBinary(), base_path('app/Support/snmp_probe_worker.php')]);
                })->start()->wait();
                foreach ($jobs as $id => $job) {
                    $process = $results[$id] ?? null;
                    $data = $process && $process->successful() ? json_decode($process->output(), true) : null;
                    $this->store($job['router'], is_array($data) ? $data : ['status' => 'unknown', 'error_code' => 'unreachable']);
                    $completed++;
                }
            } catch (\Throwable) {
                foreach ($jobs as $job) $this->store($job['router'], ['status' => 'unknown', 'error_code' => 'unreachable']);
            } finally {
                foreach ($locks as $lock) $lock->release();
            }
        }
        return $completed;
    }

    public function store(Router $router, array $raw): array
    {
        $key = $this->cacheKey($router);
        $now = now()->timestamp;
        $data = ['status' => 'unknown', 'cached_at' => $now, 'traffic_available' => false, 'interfaces' => [], 'source' => 'snmp'];
        if (($raw['status'] ?? '') !== 'online') {
            Cache::forget($key.':baseline');
            $data['error'] = match ($raw['error_code'] ?? '') {
                'extension_missing' => 'Ekstensi PHP SNMP belum tersedia pada collector.',
                'security_unavailable' => 'Collector tidak mendukung algoritma SNMPv3 yang dipilih.',
                'credentials_invalid' => 'Kredensial SNMP tersimpan tidak dapat dibaca; simpan ulang pengaturannya.',
                default => 'SNMP tidak merespons. Periksa SNMPv3, VPN/IP, firewall UDP, dan kredensial; status internet belum terverifikasi.',
            };
        } else {
            $previous = Cache::get($key.':baseline', []);
            $baseline = [];
            $data['status'] = 'online';
            foreach (['cpu_load', 'memory_total_bytes', 'memory_used_bytes', 'uptime_ticks', 'description'] as $field) $data[$field] = $raw[$field] ?? null;
            foreach (array_slice($raw['interfaces'] ?? [], 0, 129) as $interface) {
                $name = (string) ($interface['name'] ?? '');
                $current = $interface + ['at' => $now, 'uptime' => $raw['uptime_ticks'] ?? 0];
                $baseline[$name] = $current;
                $rate = SnmpCounterRate::rates($current, $previous[$name] ?? null, (float) config('noc_snmp.fresh_seconds', 40));
                $row = [
                    'name' => $name, 'type' => (string) ($interface['type'] ?? ''),
                    'running' => (bool) ($interface['running'] ?? false), 'disabled' => (bool) ($interface['disabled'] ?? false),
                    'mtu' => $interface['mtu'] ?? null, 'link_downs' => null, 'comment' => null,
                    'rx_mbps' => $rate['rx_mbps'] ?? null, 'tx_mbps' => $rate['tx_mbps'] ?? null,
                    'total_mbps' => $rate ? round($rate['rx_mbps'] + $rate['tx_mbps'], 4) : null,
                    'rx_gb_counter' => is_numeric($interface['rx'] ?? null) ? round((float) $interface['rx'] / 1073741824, 2) : null,
                    'tx_gb_counter' => is_numeric($interface['tx'] ?? null) ? round((float) $interface['tx'] / 1073741824, 2) : null,
                ];
                $data['interfaces'][] = $row;
                if ($name === $router->snmp_interface) {
                    $data['interface'] = $name;
                    $data['interface_running'] = $row['running'] && !$row['disabled'];
                    if ($rate) $data = array_merge($data, $rate, ['traffic_available' => true]);
                }
            }
            Cache::put($key.':baseline', $baseline, 120);
            if (!isset($data['interface'])) $data['error'] = 'Interface SNMP yang dipilih tidak ditemukan; periksa nama interface di pengaturan router.';
            elseif (!$data['interface_running']) $data['error'] = 'Interface monitoring tidak running / dinonaktifkan.';
            elseif (!$data['traffic_available']) $data['error'] = 'Menunggu dua sampel Counter64 valid; trafik belum dapat dihitung.';
            if ($data['traffic_available']) app(RouterTrafficService::class)->recordMrtgBuckets('nas:'.$router->nas_id, true, $data['rx_mbps'], $data['tx_mbps'], false, now('Asia/Jakarta'), 4);
        }
        Cache::put($key, $data, 120);
        return $data;
    }
}
