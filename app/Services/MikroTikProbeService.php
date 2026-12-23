<?php

namespace App\Services;

use App\Models\Radius\Nas;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Throwable;

class MikroTikProbeService
{
    /**
     * Resolve CLI PHP binary safely even when running inside php-fpm.
     */
    public static function phpCliBinary(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return PHP_BINARY;
        }
        foreach (['/usr/bin/php', '/usr/local/bin/php'] as $candidate) {
            if (@is_executable($candidate)) {
                return $candidate;
            }
        }
        return 'php';
    }

    /**
     * Probe multiple NAS MikroTik routers concurrently via lightweight CLI worker processes.
     *
     * @param iterable<int, Nas> $nases
     * @param array<int, int> $portsByNas
     * @param array<int, string|null> $wanIfByNas
     * @return array<int, array<string, mixed>> Keyed by Nas ID
     */
    public function probeBatch(
        iterable $nases,
        array $portsByNas,
        string $mode = 'traffic',
        float $timeout = 2.5,
        array $wanIfByNas = []
    ): array {
        $jobs = [];
        foreach ($nases as $nas) {
            $host = $nas->apiHost();
            $user = $nas->api_user;
            $pass = (string) $nas->api_password;
            $port = (int) ($portsByNas[$nas->id] ?? 8728);
            if (!$host || !$user || $pass === '') {
                $jobs[(string) $nas->id] = null;
                continue;
            }
            $jobs[(string) $nas->id] = [
                'host' => $host,
                'port' => $port,
                'user' => $user,
                'password' => $pass,
                'timeout' => $timeout,
                'mode' => $mode,
                'wan_if' => $wanIfByNas[$nas->id] ?? null,
            ];
        }

        $results = [];
        $activeJobs = array_filter($jobs, fn ($j) => is_array($j));
        foreach ($jobs as $id => $job) {
            if ($job === null) {
                $results[(int) $id] = [
                    'status' => 'offline',
                    'error' => null,
                    'traffic_available' => false,
                    'ppp_rows' => [],
                    'hotspot_rows' => [],
                ];
            }
        }

        if (empty($activeJobs)) {
            return $results;
        }

        $phpBin = self::phpCliBinary();
        $workerScript = base_path('app/Support/mikrotik_probe_worker.php');
        $poolTimeout = max(5, (int) ceil($timeout) + 5);

        try {
            $poolResults = Process::pool(function (Pool $pool) use ($activeJobs, $phpBin, $workerScript, $poolTimeout) {
                foreach ($activeJobs as $id => $payload) {
                    $pool->as((string) $id)
                        ->path(base_path())
                        ->timeout($poolTimeout)
                        ->input(json_encode($payload, JSON_UNESCAPED_SLASHES))
                        ->command([$phpBin, $workerScript]);
                }
            })->start()->wait();

            foreach ($activeJobs as $id => $payload) {
                $procRes = $poolResults[(string) $id] ?? null;
                $decoded = null;
                if ($procRes && $procRes->successful()) {
                    $decoded = json_decode(trim($procRes->output()), true);
                }
                if (is_array($decoded)) {
                    $results[(int) $id] = $decoded;
                } else {
                    $results[(int) $id] = [
                        'status' => 'offline',
                        'error' => $procRes ? trim($procRes->errorOutput() ?: 'Timeout probe router') : 'Timeout probe router',
                        'traffic_available' => false,
                        'ppp_rows' => [],
                        'hotspot_rows' => [],
                    ];
                }
            }
        } catch (Throwable $e) {
            foreach ($activeJobs as $id => $payload) {
                $results[(int) $id] = [
                    'status' => 'offline',
                    'error' => $e->getMessage(),
                    'traffic_available' => false,
                    'ppp_rows' => [],
                    'hotspot_rows' => [],
                ];
            }
        }

        return $results;
    }
}
