<?php

namespace Tests\Unit;

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\Radius\OnlineUserController;
use ReflectionMethod;
use Tests\TestCase;

class MultiDeviceHotspotConnectionsTest extends TestCase
{
    private function invokePrivate(object $instance, string $method, array $args = []): mixed
    {
        $ref = new ReflectionMethod($instance, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($instance, $args);
    }

    public function test_hotspot_multi_device_expands_each_unique_device_and_deduplicates_dual_source(): void
    {
        $controller = new CustomerController();

        $sess1Rad = [
            'radacctid' => 101,
            'acctsessionid' => 's1',
            'username' => 'Raka',
            'framedprotocol' => '',
            'framedipaddress' => '172.19.8.10',
            'callingstationid' => 'AA:BB:CC:DD:EE:01',
            'nasipaddress' => '10.10.0.1',
            'start_time' => '2026-12-12 10:00:00',
            'session_time' => 3600,
            'upload' => 1000,
            'download' => 5000,
            'source' => 'radius',
        ];
        // Same device reported by MikroTik API (same MAC + IP) -> must NOT duplicate
        $sess1MikrotikDup = [
            'radacctid' => null,
            'acctsessionid' => null,
            'username' => 'Raka',
            'framedprotocol' => '',
            'framedipaddress' => '172.19.8.10',
            'callingstationid' => 'aa-bb-cc-dd-ee-01',
            'nasipaddress' => '10.10.0.1',
            'start_time' => null,
            'session_time' => 3600,
            'upload' => 0,
            'download' => 0,
            'source' => 'mikrotik_hotspot',
        ];
        $sess2Rad = [
            'radacctid' => 102,
            'acctsessionid' => 's2',
            'username' => 'Raka',
            'framedprotocol' => '',
            'framedipaddress' => '172.19.8.11',
            'callingstationid' => 'AA:BB:CC:DD:EE:02',
            'nasipaddress' => '10.10.0.1',
            'start_time' => '2026-12-12 09:00:00',
            'session_time' => 7200,
            'upload' => 2000,
            'download' => 8000,
            'source' => 'radius',
        ];
        $sess3MikrotikOnly = [
            'radacctid' => null,
            'acctsessionid' => null,
            'username' => 'Raka',
            'framedprotocol' => '',
            'framedipaddress' => '172.19.8.12',
            'callingstationid' => 'AA:BB:CC:DD:EE:03',
            'nasipaddress' => '10.10.0.1',
            'start_time' => null,
            'session_time' => 120,
            'upload' => 0,
            'download' => 0,
            'source' => 'mikrotik_hotspot',
        ];

        $lookup = ['raka' => $sess1Rad];
        $sessionsByKey = [
            'raka' => [$sess1Rad, $sess1MikrotikDup, $sess2Rad, $sess3MikrotikOnly],
        ];

        $resolved = $this->invokePrivate($controller, 'resolveCustomerOnlineSessions', [
            true,
            ['Raka', 'raka', 'CUS-001'],
            null,
            $lookup,
            $sessionsByKey,
        ]);

        // Must expand into 3 unique devices, sorted stably by login time (09:00 -> 10:00 -> null)
        $this->assertCount(3, $resolved);
        $this->assertSame('172.19.8.11', $resolved[0]['framedipaddress']);
        $this->assertSame('172.19.8.10', $resolved[1]['framedipaddress']);
        $this->assertSame('172.19.8.12', $resolved[2]['framedipaddress']);

        // Unique row IDs per device session
        $id0 = $this->invokePrivate($controller, 'buildSessionRowId', [719, $resolved[0], 0]);
        $id1 = $this->invokePrivate($controller, 'buildSessionRowId', [719, $resolved[1], 1]);
        $id2 = $this->invokePrivate($controller, 'buildSessionRowId', [719, $resolved[2], 2]);
        $this->assertCount(3, array_unique([$id0, $id1, $id2]));
        $this->assertSame('719__rad_102', $id0);
        $this->assertSame('719__rad_101', $id1);
        $this->assertStringStartsWith('719__dev_', $id2);
    }

    public function test_pppoe_stays_single_session_per_customer(): void
    {
        $controller = new CustomerController();
        $sess1 = ['radacctid' => 201, 'username' => 'ppp01', 'framedipaddress' => '10.1.1.1', 'callingstationid' => '11:22:33:44:55:66'];
        $sess2 = ['radacctid' => 202, 'username' => 'ppp01', 'framedipaddress' => '10.1.1.2', 'callingstationid' => '11:22:33:44:55:77'];

        $resolved = $this->invokePrivate($controller, 'resolveCustomerOnlineSessions', [
            false,
            ['ppp01'],
            null,
            ['ppp01' => $sess1],
            ['ppp01' => [$sess1, $sess2]],
        ]);

        $this->assertCount(1, $resolved);
        $this->assertSame(201, $resolved[0]['radacctid']);
    }

    public function test_resolve_package_max_devices_prefers_shared_device_then_name(): void
    {
        $controller = new CustomerController();

        $this->assertSame(5, $this->invokePrivate($controller, 'resolvePackageMaxDevices', [
            (object) ['name' => 'NEW 5 DEVICE', 'shared_device' => 5],
        ]));
        $this->assertSame(5, $this->invokePrivate($controller, 'resolvePackageMaxDevices', [
            (object) ['name' => 'NEW 5 DEVICE', 'shared_device' => 0],
        ]));
        $this->assertNull($this->invokePrivate($controller, 'resolvePackageMaxDevices', [
            (object) ['name' => 'PAKET REGULER 10M', 'shared_device' => null],
        ]));
    }

    public function test_router_row_matches_device_strictly_by_ip_or_mac(): void
    {
        $controller = new OnlineUserController();

        $this->assertTrue($this->invokePrivate($controller, 'routerRowMatchesDevice', [
            '172.19.8.10', 'AA:BB:CC:DD:EE:01', '172.19.8.10', null,
        ]));
        $this->assertTrue($this->invokePrivate($controller, 'routerRowMatchesDevice', [
            '172.19.8.99', 'aa-bb-cc-dd-ee-01', '172.19.8.10', 'aabbccddee01',
        ]));
        $this->assertFalse($this->invokePrivate($controller, 'routerRowMatchesDevice', [
            '172.19.8.11', 'AA:BB:CC:DD:EE:02', '172.19.8.10', 'aabbccddee01',
        ]));
    }
}
