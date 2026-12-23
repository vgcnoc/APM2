<?php

namespace App\Services;

use RuntimeException;
use SNMP;

/** Read-only SNMPv3 authPriv. Runs only inside a timeout-limited CLI worker. */
class SnmpTelemetryReader
{
    private const SYS = '1.3.6.1.2.1.1';
    private const IF_ENTRY = '1.3.6.1.2.1.2.2.1';
    private const IF_X = '1.3.6.1.2.1.31.1.1.1';
    private const STORAGE = '1.3.6.1.2.1.25.2.3.1';

    public function read(array $config): array
    {
        $session = $this->session($config);
        try {
            $sys = $this->get($session, [self::SYS.'.3.0', self::SYS.'.1.0']);
            $uptime = $sys[self::SYS.'.3.0'] ?? null;
            if (!is_numeric($uptime)) throw new RuntimeException('unreachable');

            // Discover names, never sum bridge/VLAN/member interfaces together as "total" traffic.
            $names = $this->walk($session, self::IF_X.'.1');
            if (!$names) $names = $this->walk($session, self::IF_ENTRY.'.2');
            $selected = (string) ($config['interface'] ?? '');
            $selectedIndex = array_search($selected, $names, true);
            // Bounded interface list for the NOC port index, with the configured uplink always included.
            $names = array_slice($names, 0, max(1, min(128, (int) ($config['max_interfaces'] ?? 64))), true);
            if ($selectedIndex !== false) $names[$selectedIndex] = $selected;
            $oids = [];
            foreach ($names as $index => $name) {
                foreach ([self::IF_ENTRY.'.3', self::IF_ENTRY.'.7', self::IF_ENTRY.'.8', self::IF_ENTRY.'.4', self::IF_X.'.6', self::IF_X.'.10', self::IF_X.'.19'] as $base) $oids[] = $base.'.'.$index;
            }
            $values = $this->get($session, $oids);
            $interfaces = [];
            foreach ($names as $index => $name) {
                $interfaces[] = [
                    'index' => (int) $index, 'name' => (string) $name,
                    'type' => (string) ($values[self::IF_ENTRY.'.3.'.$index] ?? ''),
                    'running' => (string) ($values[self::IF_ENTRY.'.8.'.$index] ?? '') === '1',
                    'disabled' => (string) ($values[self::IF_ENTRY.'.7.'.$index] ?? '') === '2',
                    'mtu' => isset($values[self::IF_ENTRY.'.4.'.$index]) ? (int) $values[self::IF_ENTRY.'.4.'.$index] : null,
                    'rx' => $values[self::IF_X.'.6.'.$index] ?? null,
                    'tx' => $values[self::IF_X.'.10.'.$index] ?? null,
                    'discontinuity' => $values[self::IF_X.'.19.'.$index] ?? null,
                ];
            }
            $loads = array_values(array_filter($this->walk($session, '1.3.6.1.2.1.25.3.3.1.2'), fn ($v) => is_numeric($v) && $v >= 0 && $v <= 100));
            $memoryTotal = null; $memoryUsed = null;
            foreach ($this->walk($session, self::STORAGE.'.2') as $index => $type) {
                if (ltrim((string) $type, '.') !== '1.3.6.1.2.1.25.2.1.2') continue;
                $memory = $this->get($session, [self::STORAGE.'.4.'.$index, self::STORAGE.'.5.'.$index, self::STORAGE.'.6.'.$index]);
                $unit = $memory[self::STORAGE.'.4.'.$index] ?? null;
                if (is_numeric($unit) && isset($memory[self::STORAGE.'.5.'.$index], $memory[self::STORAGE.'.6.'.$index])) {
                    $memoryTotal = (float) $unit * (float) $memory[self::STORAGE.'.5.'.$index];
                    $memoryUsed = (float) $unit * (float) $memory[self::STORAGE.'.6.'.$index];
                }
                break;
            }
            return [
                'status' => 'online', 'uptime_ticks' => (float) $uptime,
                'description' => mb_substr((string) ($sys[self::SYS.'.1.0'] ?? ''), 0, 255),
                'cpu_load' => $loads ? (int) round(array_sum($loads) / count($loads)) : null,
                'memory_total_bytes' => $memoryTotal, 'memory_used_bytes' => $memoryUsed,
                'interfaces' => $interfaces,
                'interface_found' => $selectedIndex !== false,
            ];
        } finally {
            $session->close();
        }
    }

    protected function session(array $config): object
    {
        if (!class_exists(SNMP::class)) throw new RuntimeException('extension_missing');
        $host = (string) ($config['host'] ?? '');
        if (!filter_var($host, FILTER_VALIDATE_IP)) throw new RuntimeException('invalid_host');
        $port = max(1, min(65535, (int) ($config['port'] ?? 161)));
        $target = str_contains($host, ':') ? 'udp6:['.$host.']:'.$port : $host.':'.$port;
        $session = new SNMP(SNMP::VERSION_3, $target, $config['username'], (int) ($config['timeout_us'] ?? 500000), 0);
        try {
            $session->valueretrieval = SNMP_VALUE_PLAIN;
            $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
            $session->quick_print = true;
            $session->enum_print = true;
            $session->max_oids = 24;
            if (property_exists($session, 'numeric_timeticks')) $session->numeric_timeticks = true;
            if (!$session->setSecurity('authPriv', $config['auth_protocol'], $config['auth_password'], 'AES', $config['priv_password'])) throw new RuntimeException('security_unavailable');
            return $session;
        } catch (\Throwable $error) {
            $session->close();
            throw $error;
        }
    }

    protected function get(object $session, array $oids): array
    {
        $result = [];
        foreach (array_chunk($oids, 24) as $batch) {
            $values = @$session->get($batch, true);
            if (!is_array($values)) continue;
            foreach ($values as $oid => $value) $result[ltrim((string) $oid, '.')] = $value;
        }
        return $result;
    }

    protected function walk(object $session, string $oid): array
    {
        $values = @$session->walk($oid, true, 16);
        if (!is_array($values)) return [];
        $result = [];
        foreach ($values as $index => $value) {
            if (ctype_digit((string) $index) && (int) $index > 0) $result[(int) $index] = trim((string) $value, '"');
        }
        return $result;
    }
}
