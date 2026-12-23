<?php

namespace Tests\Unit;

use App\Services\SnmpTelemetryReader;
use PHPUnit\Framework\TestCase;

class SnmpTelemetryReaderTest extends TestCase
{
    public function test_numeric_oids_cpu_ram_and_selected_interface_are_read_without_snmp_writes(): void
    {
        $session = new class {
            public bool $closed = false;
            public array $batches = [];
            public function get(array $oids, bool $preserve): array {
                $this->batches[] = $oids;
                $map = [
                    '1.3.6.1.2.1.1.3.0' => '1234567', '1.3.6.1.2.1.1.1.0' => 'RouterOS fixture',
                    '1.3.6.1.2.1.25.2.3.1.4.1' => '1024', '1.3.6.1.2.1.25.2.3.1.5.1' => '524288', '1.3.6.1.2.1.25.2.3.1.6.1' => '262144',
                ];
                $result = [];
                foreach ($oids as $oid) {
                    $value = $map[$oid] ?? null;
                    if (str_contains($oid, '.31.1.1.1.6.')) $value = '18446744073709551605';
                    if (str_contains($oid, '.31.1.1.1.10.')) $value = '1000000';
                    if (str_contains($oid, '.31.1.1.1.19.')) $value = '0';
                    if (str_contains($oid, '.2.2.1.7.') || str_contains($oid, '.2.2.1.8.')) $value = '1';
                    if ($value !== null) $result['.'.$oid] = $value;
                }
                return $result;
            }
            public function walk(string $oid, bool $suffix, int $max): array {
                return match ($oid) {
                    '1.3.6.1.2.1.31.1.1.1.1' => [1 => 'ether1-WAN', 2 => 'bridge-LAN'],
                    '1.3.6.1.2.1.25.3.3.1.2' => [1 => '20', 2 => '40'],
                    '1.3.6.1.2.1.25.2.3.1.2' => [1 => '.1.3.6.1.2.1.25.2.1.2'],
                    default => [],
                };
            }
            public function close(): void { $this->closed = true; }
        };
        $reader = new class($session) extends SnmpTelemetryReader {
            public function __construct(private object $fake) {}
            protected function session(array $config): object { return $this->fake; }
        };
        $result = $reader->read(['interface' => 'ether1-WAN']);
        $this->assertTrue($session->closed);
        $this->assertSame('online', $result['status']);
        $this->assertTrue($result['interface_found']);
        $this->assertSame(30, $result['cpu_load']);
        $this->assertSame(536870912.0, $result['memory_total_bytes']);
        $this->assertSame(268435456.0, $result['memory_used_bytes']);
        $this->assertSame('18446744073709551605', $result['interfaces'][0]['rx']);
        $this->assertTrue($result['interfaces'][0]['running']);
        foreach ($session->batches as $batch) $this->assertLessThanOrEqual(24, count($batch));
        $missing = $reader->read(['interface' => 'not-a-real-interface']);
        $this->assertFalse($missing['interface_found']);
    }
}
