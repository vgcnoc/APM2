<?php

declare(strict_types=1);

require dirname(__DIR__) . '/Services/RouterOsApiClient.php';

use App\Services\RouterOsApiClient;

$raw = stream_get_contents(STDIN);
$job = json_decode($raw ?: '', true);

if (!is_array($job)) {
    echo json_encode(['status' => 'offline', 'error' => 'Invalid worker payload']);
    exit(0);
}

$host = (string) ($job['host'] ?? '');
$port = (int) ($job['port'] ?? 8728);
$user = (string) ($job['user'] ?? '');
$pass = (string) ($job['password'] ?? '');
$timeout = (float) ($job['timeout'] ?? 2.5);
$mode = (string) ($job['mode'] ?? 'traffic');
$cachedWanIf = isset($job['wan_if']) && is_string($job['wan_if']) && $job['wan_if'] !== '' ? $job['wan_if'] : null;

$result = [
    'status' => 'offline',
    'error' => null,
    'wan_if' => $cachedWanIf,
    'wan_if_discovered' => false,
    'wan_if_invalid' => false,
    'sys_res' => [],
    'rx_mbps' => null,
    'tx_mbps' => null,
    'interface' => null,
    'traffic_available' => false,
    'ppp_rows' => [],
    'hotspot_rows' => [],
    'ppp_readable' => false,
    'hotspot_readable' => false,
];

if ($host === '' || $user === '' || $pass === '') {
    echo json_encode($result);
    exit(0);
}

$client = new RouterOsApiClient();

try {
    $client->connect($host, $port, $user, $pass, $timeout);
    $result['status'] = 'online';

    if ($mode === 'traffic') {
        try {
            $result['sys_res'] = $client->command('/system/resource/print')['rows'][0] ?? [];
        } catch (Throwable $e) {
        }

        $target = $cachedWanIf;
        if (!$target) {
            $interfaces = $client->command('/interface/print', ['.proplist' => 'name,running,type'])['rows'] ?? [];
            $running = array_values(array_filter($interfaces, fn ($i) => ($i['running'] ?? 'false') === 'true'));

            try {
                $members = $client->command('/interface/list/member/print', ['?list' => 'WAN', '.proplist' => 'interface'])['rows'] ?? [];
                $wan = array_column($members, 'interface');
                $candidates = array_values(array_filter($running, fn ($i) => in_array($i['name'], $wan, true)));
                if (count($candidates) === 1) {
                    $target = $candidates[0]['name'];
                }
            } catch (Throwable $e) {
            }

            if (!$target) {
                try {
                    $routes = $client->command('/ip/route/print', ['?dst-address' => '0.0.0.0/0', '?active' => 'true', '.proplist' => 'gateway,immediate-gw'])['rows'] ?? [];
                    $names = [];
                    foreach ($routes as $route) {
                        $gateway = $route['immediate-gw'] ?? $route['gateway'] ?? '';
                        $names[] = str_contains($gateway, '%') ? substr($gateway, strrpos($gateway, '%') + 1) : $gateway;
                    }
                    $candidates = array_values(array_filter($running, fn ($i) => in_array($i['name'], $names, true)));
                    if (count($candidates) === 1) {
                        $target = $candidates[0]['name'];
                    }
                } catch (Throwable $e) {
                }
            }

            if (!$target) {
                $candidates = array_values(array_filter($running, fn ($i) => (bool) preg_match('/wan|internet|pppoe-out/i', $i['name'] ?? '')));
                if (count($candidates) === 1) {
                    $target = $candidates[0]['name'];
                }
            }

            if ($target) {
                $result['wan_if'] = $target;
                $result['wan_if_discovered'] = true;
            }
        }

        if ($target) {
            try {
                $row = $client->command('/interface/monitor-traffic', ['interface' => $target, 'once' => ''])['rows'][0] ?? [];
                if (isset($row['rx-bits-per-second'], $row['tx-bits-per-second'])) {
                    $result['rx_mbps'] = (float) $row['rx-bits-per-second'] / 1000000;
                    $result['tx_mbps'] = (float) $row['tx-bits-per-second'] / 1000000;
                    $result['interface'] = $target;
                    $result['traffic_available'] = true;
                }
            } catch (Throwable $e) {
                if ($cachedWanIf) {
                    $result['wan_if_invalid'] = true;
                }
            }
        }

        try {
            $result['ppp_rows'] = $client->command('/ppp/active/print', ['.proplist' => 'name,address,caller-id,uptime,service'])['rows'] ?? [];
            $result['ppp_readable'] = true;
        } catch (Throwable $e) {
        }

        try {
            $result['hotspot_rows'] = $client->command('/ip/hotspot/active/print', ['.proplist' => 'user,address,mac-address,uptime'])['rows'] ?? [];
            $result['hotspot_readable'] = true;
        } catch (Throwable $e) {
        }
    } else {
        try {
            $result['ppp_rows'] = $client->command('/ppp/active/print', ['.proplist' => 'name,address,caller-id,uptime,service'])['rows'] ?? [];
            $result['ppp_readable'] = true;
        } catch (Throwable $e) {
        }

        try {
            $result['hotspot_rows'] = $client->command('/ip/hotspot/active/print', ['.proplist' => 'user,address,mac-address,uptime'])['rows'] ?? [];
            $result['hotspot_readable'] = true;
        } catch (Throwable $e) {
        }
    }
} catch (Throwable $e) {
    $result['status'] = 'offline';
    $result['error'] = $e->getMessage();
} finally {
    $client->close();
}

echo json_encode($result, JSON_UNESCAPED_SLASHES);
