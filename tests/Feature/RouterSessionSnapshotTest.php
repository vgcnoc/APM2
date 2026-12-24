<?php

namespace Tests\Feature;

use App\Models\Radius\Nas;
use App\Services\RouterOsApiClient;
use App\Services\RouterSessionSnapshotService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RouterSessionSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Cache::flush();
    }

    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }

    private function nas(array $attributes = []): Nas
    {
        return (new Nas())->forceFill(array_merge(['id' => 21, 'company_id' => 6, 'nasname' => '192.0.2.21',
            'api_user' => 'test-api', 'api_password' => 'test-only-secret'], $attributes));
    }

    private function client(bool $denyHotspot = false): RouterOsApiClient
    {
        $client = new class($denyHotspot) extends RouterOsApiClient {
            public int $logins = 0;
            public array $commands = [];
            public function __construct(private bool $denyHotspot) {}
            public function connect(string $host, int $port, string $user, string $password, ?float $timeout = null): void { $this->logins++; }
            public function command(string $command, array $params = []): array {
                $this->commands[] = [$command, $params];
                if ($this->denyHotspot && $command === '/ip/hotspot/active/print') throw new \RuntimeException('Denied');
                return ['rows' => $command === '/ppp/active/print'
                    ? [['name' => 'local user', 'address' => '10.12.0.7', 'caller-id' => 'AA:BB:CC:DD:EE:FF', 'uptime' => '1h']]
                    : [['user' => 'member', 'address' => '10.12.0.8'], ['user' => 'member', 'address' => '10.12.0.9']]];
            }
            public function close(): void {}
        };
        $this->app->instance(RouterOsApiClient::class, $client);
        return $client;
    }

    public function test_holding_partner_and_multiple_readers_share_one_api_login_with_full_sessions(): void
    {
        $client = $this->client(); $nas = $this->nas();
        $service = app(RouterSessionSnapshotService::class);
        $a = $service->read($nas, 18728);
        $b = (new RouterSessionSnapshotService())->readBatch([$nas, $nas], [21 => 18728])[21];
        $this->assertSame(1, $client->logins);
        $this->assertSame($a, $b);
        $this->assertSame('routeros', $a['source']);
        $this->assertTrue($a['ppp_readable']);
        $this->assertSame('10.12.0.7', $a['ppp_rows'][0]['address']);
        $this->assertCount(2, $a['hotspot_rows']);
        $this->assertCount(2, $client->commands);
        $this->assertStringNotContainsString('test-only-secret', json_encode($a));
    }

    public function test_expiration_causes_one_new_login_not_one_login_per_consumer(): void
    {
        $client = $this->client(); $service = app(RouterSessionSnapshotService::class); $nas = $this->nas();
        $service->read($nas);
        $this->travel(31)->seconds();
        $service->read($nas); $service->read($nas);
        $this->assertSame(2, $client->logins);
    }

    public function test_tenant_target_port_and_credential_changes_cannot_reuse_another_snapshot(): void
    {
        $client = $this->client(); $service = app(RouterSessionSnapshotService::class);
        $base = $this->nas();
        foreach ([$base, $this->nas(['company_id' => 7]), $this->nas(['nasname' => '192.0.2.22']),
            $this->nas(['api_password' => 'rotated-test-secret']), $this->nas(['id' => 22])] as $nas) $service->read($nas);
        $service->read($base, 18728);
        $this->assertSame(6, $client->logins);
    }

    public function test_busy_collector_does_not_trigger_a_second_unlocked_login_or_return_stale_online(): void
    {
        $client = $this->client(); $service = app(RouterSessionSnapshotService::class); $nas = $this->nas();
        $lock = Cache::lock($service->cacheKey($nas, 8728).':lock', 30);
        $this->assertTrue($lock->get());
        try {
            $raw = $service->read($nas);
            $this->assertSame('unknown', $raw['status']);
            $this->assertFalse($raw['ppp_readable']);
            $this->assertSame(0, $client->logins);
        } finally { $lock->release(); }
        $this->assertSame('online', $service->read($nas)['status']);
        $this->assertSame(1, $client->logins);
    }

    public function test_denied_hotspot_read_is_not_reported_as_an_empty_successful_read(): void
    {
        $this->client(true);
        $sample = app(RouterSessionSnapshotService::class)->read($this->nas());
        $this->assertTrue($sample['ppp_readable']);
        $this->assertFalse($sample['hotspot_readable']);
        $this->assertSame([], $sample['hotspot_rows']);
    }

    public function test_existing_traffic_connection_can_seed_customer_sessions_without_another_login(): void
    {
        $client = $this->client(); $service = app(RouterSessionSnapshotService::class); $nas = $this->nas();
        $service->publish($nas, 8728, ['status' => 'online', 'ppp_readable' => true, 'hotspot_readable' => true,
            'ppp_rows' => [['name' => 'from-traffic', 'address' => '10.12.0.4']], 'hotspot_rows' => []]);
        $this->assertSame('from-traffic', $service->read($nas)['ppp_rows'][0]['name']);
        $this->assertSame(0, $client->logins);
    }

    public function test_failed_authentication_is_cached_without_exposing_the_router_error(): void
    {
        $client = $this->createMock(RouterOsApiClient::class);
        $client->expects($this->once())->method('connect')->willThrowException(new \RuntimeException('password=test-only-secret'));
        $client->expects($this->never())->method('command');
        $this->app->instance(RouterOsApiClient::class, $client);
        $service = app(RouterSessionSnapshotService::class); $nas = $this->nas();
        $a = $service->read($nas); $service->read($nas);
        $this->assertSame('unknown', $a['status']);
        $this->assertFalse($a['ppp_readable']);
        $this->assertStringNotContainsString('test-only-secret', json_encode($a));
    }
}
