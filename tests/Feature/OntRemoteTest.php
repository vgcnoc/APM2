<?php

namespace Tests\Feature;

use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use App\Models\User;
use App\Services\OntRemoteService;
use App\Services\RouterOsApiClient;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OntRemoteTest extends TestCase
{
    private array $calls = [];

    private array $rules;

    private array $ppp;

    private array $hotspot = [];

    private array $tasks = [];

    private array $connections = [];

    private array $services = [];

    private array $otherNatRules = [];

    private array $deviceMode = ['scheduler' => 'true', 'flagged' => 'false'];

    private array $routerAddresses = [['address' => '10.9.0.10/24'], ['address' => '203.0.113.10/32']];

    private string $expectedApiHost = '10.9.0.10';

    private ?string $failPath = null;

    private ?\Closure $afterCleanup = null;

    private Nas $nas;

    private RadAcct $session;

    private OntRemoteService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite', 'cache.default' => 'array', 'session.driver' => 'array',
            'radius.ont_remote_enabled' => true, 'radius.interim_interval' => 60]);
        DB::purge('sqlite');
        $this->app->instance('forced_company_id', 1);
        $this->withoutMiddleware();
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00'));
        Schema::create('nas', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('company_id')->nullable();
            foreach (['nasname', 'vpn_ip', 'api_user', 'api_password'] as $column) {
                $t->string($column)->nullable();
            }
        });
        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->nullable();
            $t->integer('nas_id');
            $t->integer('api_port')->nullable();
            $t->timestamps();
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->increments('radacctid');
            foreach (['username', 'nasipaddress', 'framedipaddress', 'callingstationid'] as $column) {
                $t->string($column)->nullable();
            }
            foreach (['acctstarttime', 'acctupdatetime', 'acctstoptime'] as $column) {
                $t->dateTime($column)->nullable();
            }
        });
        $this->nas = Nas::create(['company_id' => 1, 'nasname' => '203.0.113.10', 'vpn_ip' => '10.9.0.10', 'api_user' => 'test', 'api_password' => 'own-test-password']);
        Router::create(['company_id' => 1, 'nas_id' => $this->nas->id, 'api_port' => 8728]);
        $this->session = RadAcct::create(['username' => 'TEST @realm', 'nasipaddress' => '10.9.0.10', 'framedipaddress' => '10.12.0.20',
            'callingstationid' => 'AA:BB:CC:DD:EE:FF', 'acctstarttime' => now()->subHour(), 'acctupdatetime' => now()]);
        $this->rules = [['.id' => '*A', 'chain' => 'dstnat', 'action' => 'dst-nat', 'protocol' => 'tcp', 'dst-port' => '8088',
            'to-ports' => '80', 'dst-address-type' => 'local', 'src-address-list' => '',
            'disabled' => 'true', 'to-addresses' => '192.0.2.1']];
        $this->ppp = [['.id' => '*B', 'name' => 'TEST @realm', 'address' => '10.12.0.20']];
        $api = \Mockery::mock(RouterOsApiClient::class);
        $api->shouldReceive('connect')->andReturnUsing(function ($host, $port) {
            $this->assertSame($this->expectedApiHost, $host);
            $this->assertSame(8728, $port);
        });
        $api->shouldReceive('close')->andReturnNull();
        $api->shouldReceive('setReadTimeout')->andReturnNull();
        $api->shouldReceive('localAddress')->andReturn('10.9.0.1');
        $api->shouldReceive('command')->andReturnUsing(function ($path, $params = []) {
            $this->calls[] = [$path, $params];
            if ($this->failPath === $path) {
                throw new \RuntimeException('synthetic API timeout');
            }
            $rows = match ($path) {
                '/ip/firewall/nat/print' => isset($params['?comment']) ? $this->rules : array_merge($this->rules, $this->otherNatRules),
                '/ip/service/print' => $this->services,
                '/ppp/active/print' => $this->ppp,
                '/ip/hotspot/active/print' => $this->hotspot,
                '/ip/address/print' => $this->routerAddresses,
                '/ip/firewall/connection/print' => $this->connections,
                '/system/scheduler/print' => $this->tasks,
                '/system/clock/print' => [['date' => 'dec/18/2026']],
                '/system/resource/print' => [['version' => '7.19.6']],
                '/system/device-mode/print' => [$this->deviceMode],
                default => [],
            };
            if ($path === '/ip/firewall/nat/set') {
                $this->rules[0] = array_merge($this->rules[0], $params);
            }
            if ($path === '/system/scheduler/add') {
                $this->tasks[] = array_merge(['.id' => '*C'], $params);
            }
            if ($path === '/system/scheduler/remove') {
                $this->tasks = [];
            }
            if ($path === '/system/script/run' && $this->afterCleanup) ($this->afterCleanup)();

            return ['rows' => $rows, 'done' => $path === '/system/script/add' ? ['ret' => '*D0'] : []];
        });
        $this->app->instance(RouterOsApiClient::class, $api);
        $this->service = app(OntRemoteService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function open(int $user = 7): array
    {
        return $this->service->open($this->session->radacctid, $user);
    }

    private function rejected(callable $work, string $message): void
    {
        try {
            $work();
            $this->fail('Expected rejection');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->errors()['remote'][0] ?? $e->errors()['takeover_confirmation'][0] ?? '');
        }
    }

    private function writes(string $path): array
    {
        return array_values(array_filter($this->calls, fn ($call) => $call[0] === $path));
    }

    public function test_open_uses_verified_session_ip_vpn_url_and_scoped_scheduler(): void
    {
        $result = $this->open();
        $this->assertSame('http://10.9.0.10:8088', $result['url']);
        $this->assertSame('vpn', $result['mode']);
        $this->assertSame('10.12.0.20', $this->rules[0]['to-addresses']);
        $this->assertSame('10.9.0.10', $this->rules[0]['dst-address']);
        $this->assertSame('no', $this->rules[0]['disabled']);
        $this->assertArrayNotHasKey('user_id', $result);
        $this->assertArrayNotHasKey('admins', $result);
        $task = $this->writes('/system/scheduler/add')[0][1];
        $this->assertSame('00:00:10', $task['interval']);
        $this->assertStringContainsString('run-count] >= 30', $task['on-event']);
        $this->assertStringContainsString('/ppp active get *B address', $task['on-event']);
        $this->assertStringNotContainsString('$src', $task['on-event']);
        $this->assertStringContainsString('name] = "TEST @realm"', $task['on-event']);
        $this->assertCount(1, $this->service->owned([$this->nas->id], 7));
        $this->assertCount(0, $this->service->owned([$this->nas->id], 8));
    }

    public function test_other_operator_cannot_retarget_or_close(): void
    {
        $this->open();
        $this->calls = [];
        $this->rejected(fn () => $this->open(8), 'sedang digunakan');
        $this->rejected(fn () => $this->service->close($this->nas->id, 8), 'bukan milik');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    private function nextSession(): RadAcct
    {
        $session = RadAcct::create(['username' => 'NEXT', 'nasipaddress' => $this->session->nasipaddress, 'framedipaddress' => '10.12.0.21',
            'callingstationid' => 'AA:BB:CC:DD:EE:01', 'acctstarttime' => now()->subHour(), 'acctupdatetime' => now()]);
        $this->ppp[] = ['.id' => '*D', 'name' => 'NEXT', 'address' => '10.12.0.21'];
        return $session;
    }

    private function operator(int $id = 8, int $companyId = 1, bool $permitted = true): void
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => $id, 'company_id' => $companyId, 'is_active' => true]);
        $user->shouldReceive('isSuperAdmin')->andReturnFalse();
        $user->shouldReceive('can')->andReturn($permitted);
        $this->actingAs($user);
    }

    public function test_controller_requires_separate_confirmation_before_transferring_remote_to_another_operator(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->operator();
        $this->calls = [];
        $this->postJson('/radius/online-users/ont-remote/open', ['session_id' => $next->radacctid])
            ->assertUnprocessable()->assertJsonValidationErrors('takeover_confirmation');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->postJson('/radius/online-users/ont-remote/open', ['session_id' => $next->radacctid, 'take_over' => true])
            ->assertOk()->assertJsonPath('ip', '10.12.0.21');
        $this->assertSame([], $this->service->owned([$this->nas->id], 7));
        $this->assertCount(1, $this->service->owned([$this->nas->id], 8));
        $this->rejected(fn () => $this->service->close($this->nas->id, 7), 'bukan milik');
        $this->assertCount(2, $this->writes('/ip/firewall/nat/set'));
        $this->assertSame([], $this->writes('/ppp/active/remove'));
        $this->assertSame([], $this->writes('/ip/hotspot/active/remove'));
    }

    public function test_takeover_of_the_same_target_restarts_mapping_and_revokes_old_proxy_owner(): void
    {
        $this->enableProxy();
        $this->open();
        $old = $this->service->proxyLease($this->nas->id, 7);
        $this->operator();
        $this->calls = [];
        $this->service->open($this->session->radacctid, 8, true);
        $this->assertCount(2, $this->writes('/ip/firewall/nat/set'));
        $this->assertSame(8, $this->service->proxyLease($this->nas->id, 8)['user_id']);
        $this->expectException(HttpException::class);
        $this->service->withProxyLease($this->nas->id, 7, OntRemoteService::proxyFingerprint($old), fn () => $this->fail('Former account cannot reach new owner remote'));
    }

    public function test_takeover_flag_cannot_bypass_read_only_permission(): void
    {
        $this->open();
        $this->operator(permitted: false);
        $this->calls = [];
        $this->postJson('/radius/online-users/ont-remote/open', ['session_id' => $this->session->radacctid, 'take_over' => true])->assertForbidden();
        $this->assertSame([], $this->calls);
    }

    public function test_takeover_checks_actor_company_even_with_a_forced_workspace(): void
    {
        $this->open();
        $this->operator(companyId: 2);
        $this->calls = [];
        $this->postJson('/radius/online-users/ont-remote/open', ['session_id' => $this->session->radacctid, 'take_over' => true])->assertForbidden();
        $this->assertSame([], $this->calls);
        $this->assertCount(1, $this->service->owned([$this->nas->id], 7));
    }

    public function test_takeover_still_refuses_an_unowned_manually_enabled_nat(): void
    {
        $this->operator();
        $this->rules[0]['disabled'] = 'no';
        $this->rejected(fn () => $this->service->open($this->session->radacctid, 8, true), 'aktif di luar aplikasi');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_takeover_refuses_a_lease_from_a_different_company(): void
    {
        $this->open();
        $lease = $this->service->owned([$this->nas->id], 7)[0];
        $lease['company_id'] = 2;
        Cache::forever('vizbill:ont-remote:nas:'.$this->nas->id, $lease);
        $this->operator();
        $this->calls = [];
        $this->rejected(fn () => $this->service->open($this->session->radacctid, 8, true), 'tidak cocok dengan router/mitra');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_takeover_cleanup_failure_does_not_transfer_ownership_or_enable_new_remote(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->operator();
        $this->failPath = '/system/script/run';
        $this->calls = [];
        try { $this->service->open($next->radacctid, 8, true); $this->fail('Expected cleanup failure'); }
        catch (\RuntimeException $e) { $this->assertSame('synthetic API timeout', $e->getMessage()); }
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertCount(1, $this->service->owned([$this->nas->id], 7));
        $this->assertSame([], $this->service->owned([$this->nas->id], 8));
        $this->assertCount(1, $this->writes('/ip/firewall/nat/set'));
    }

    public function test_takeover_flag_requires_a_boolean_not_a_free_form_value(): void
    {
        $this->operator();
        $this->postJson('/radius/online-users/ont-remote/open', ['session_id' => $this->session->radacctid, 'take_over' => 'force-anything'])->assertUnprocessable()->assertJsonValidationErrors('take_over');
        $this->assertSame([], $this->calls);
    }

    public function test_takeover_cannot_run_on_a_standby_node(): void
    {
        $this->operator();
        config(['radius.ont_remote_enabled' => false]);
        $this->postJson('/radius/online-users/ont-remote/open', ['session_id' => $this->session->radacctid, 'take_over' => true])->assertForbidden();
        $this->assertSame([], $this->calls);
    }

    public function test_takeover_rejects_a_spoofed_actor_id_before_contacting_router(): void
    {
        $this->operator();
        try { $this->service->open($this->session->radacctid, 9, true); $this->fail('Expected actor mismatch rejection'); }
        catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
        $this->assertSame([], $this->calls);
    }

    public function test_same_owner_switch_disables_and_cleans_old_remote_before_enabling_the_new_target(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->calls = [];
        $result = $this->service->open($next->radacctid, 7);
        $this->assertSame('10.12.0.21', $result['ip']);
        $writes = $this->writes('/ip/firewall/nat/set');
        $this->assertCount(2, $writes);
        $this->assertSame(['.id' => '*A', 'disabled' => 'yes'], $writes[0][1]);
        $this->assertSame('10.12.0.21', $writes[1][1]['to-addresses']);
        $this->assertSame('no', $writes[1][1]['disabled']);
        $paths = array_column($this->calls, 0);
        $this->assertLessThan(array_search('/system/script/run', $paths), array_search('/ip/firewall/nat/set', $paths));
        $this->assertLessThan(array_search('/system/scheduler/add', $paths), array_search('/system/script/run', $paths));
        $this->assertCount(1, $this->writes('/system/script/run')); // No duplicate conntrack scan.
        $this->assertStringContainsString('$reply = "10.12.0.20:80"', $this->writes('/system/script/add')[0][1]['source']);
        $this->assertCount(1, $this->tasks);
        $this->assertStringContainsString('/ppp active get *D address', $this->tasks[0]['on-event']);
        $this->assertSame((int) $next->radacctid, $this->service->owned([$this->nas->id], 7)[0]['session_id']);
        $this->assertSame([], $this->writes('/ppp/active/remove'));
        $this->assertSame([], $this->writes('/ip/hotspot/active/remove'));
    }

    public function test_invalid_new_target_does_not_close_the_old_remote(): void
    {
        $this->open();
        $this->session->update(['framedipaddress' => '10.12.0.21']);
        $this->calls = [];
        $this->rejected(fn () => $this->open(), 'tidak cocok');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->assertSame('no', $this->rules[0]['disabled']);
        $this->assertSame('10.12.0.20', $this->rules[0]['to-addresses']);
    }

    public function test_switch_does_not_take_over_an_expired_reservation_from_another_account(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->rules[0]['disabled'] = 'yes';
        $this->tasks = [];
        $this->calls = [];
        $this->rejected(fn () => $this->service->open($next->radacctid, 8), 'milik akun lain');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->assertSame(7, $this->service->owned([$this->nas->id], 7)[0]['user_id']);
    }

    public function test_switch_refuses_an_externally_changed_mapping_before_any_writes(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->rules[0]['to-addresses'] = '10.12.0.99';
        $this->calls = [];
        $this->rejected(fn () => $this->service->open($next->radacctid, 7), 'NAT berubah');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_switch_cleanup_failure_leaves_remote_disabled_and_old_reservation_available_for_recovery(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->failPath = '/system/script/run';
        $this->calls = [];
        try { $this->service->open($next->radacctid, 7); $this->fail('Expected cleanup failure'); }
        catch (\RuntimeException $e) { $this->assertSame('synthetic API timeout', $e->getMessage()); }
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertSame('10.12.0.20', $this->rules[0]['to-addresses']);
        $this->assertCount(1, $this->writes('/ip/firewall/nat/set'));
        $this->assertSame((int) $this->session->radacctid, $this->service->owned([$this->nas->id], 7)[0]['session_id']);
    }

    public function test_switch_never_replaces_an_externally_changed_watchdog(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->tasks[0]['on-event'] = 'unrelated-admin-script';
        $this->calls = [];
        $this->rejected(fn () => $this->service->open($next->radacctid, 7), 'Pengaman remote berubah');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->assertSame([], $this->writes('/system/scheduler/remove'));
        $this->assertSame('no', $this->rules[0]['disabled']);
    }

    public function test_switch_scheduler_failure_does_not_enable_new_target(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->failPath = '/system/scheduler/add';
        $this->calls = [];
        try { $this->service->open($next->radacctid, 7); $this->fail('Expected scheduler failure'); }
        catch (\RuntimeException $e) { $this->assertSame('synthetic API timeout', $e->getMessage()); }
        $this->assertSame('yes', $this->rules[0]['disabled']);
        foreach ($this->writes('/ip/firewall/nat/set') as $write) $this->assertSame('yes', $write[1]['disabled']);
        $this->assertSame((int) $next->radacctid, $this->service->owned([$this->nas->id], 7)[0]['session_id']);
    }

    public function test_switch_holds_the_nas_lock_and_checks_accounting_again_after_slow_cleanup(): void
    {
        $this->open();
        $next = $this->nextSession();
        $this->afterCleanup = function () use ($next) {
            $this->assertFalse(Cache::lock('vizbill:ont-remote:nas:'.$this->nas->id.':lock', 120)->get());
            $next->update(['acctstoptime' => now()]);
        };
        $this->calls = [];
        $this->rejected(fn () => $this->service->open($next->radacctid, 7), 'Sesi pelanggan sudah berubah');
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertCount(1, $this->writes('/ip/firewall/nat/set'));
        $this->assertSame([], $this->service->owned([$this->nas->id], 7));
    }

    public function test_opening_another_router_does_not_close_the_first_router_remote(): void
    {
        $this->open();
        $old = $this->service->owned([$this->nas->id], 7)[0];
        $nas = Nas::create(['company_id' => 1, 'nasname' => '203.0.113.12', 'vpn_ip' => '10.9.0.12', 'api_user' => 'test', 'api_password' => 'own-test-password']);
        Router::create(['company_id' => 1, 'nas_id' => $nas->id, 'api_port' => 8728]);
        $next = $this->nextSession();
        $next->update(['nasipaddress' => '10.9.0.12']);
        // Simulate the fresh dormant template on the OTHER router's API socket.
        $this->rules = [array_merge($this->rules[0], ['disabled' => 'yes', 'dst-address' => '', 'to-addresses' => '192.0.2.1'])];
        $this->tasks = [];
        $this->routerAddresses[] = ['address' => '10.9.0.12/24'];
        $this->expectedApiHost = '10.9.0.12';
        $this->calls = [];
        $result = $this->service->open($next->radacctid, 7);
        $this->assertSame((int) $nas->id, $result['nas_id']);
        $this->assertSame($old, $this->service->owned([$this->nas->id], 7)[0]);
        $this->assertCount(1, $this->writes('/ip/firewall/nat/set'));
        $this->assertSame('no', $this->writes('/ip/firewall/nat/set')[0][1]['disabled']);
        $this->assertSame([], $this->writes('/system/script/run'));
    }

    public function test_public_direct_remote_can_switch_without_enabling_proxy(): void
    {
        $this->enableProxy();
        $this->nas->update(['vpn_ip' => null]);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->expectedApiHost = '203.0.113.10';
        $this->open();
        $next = $this->nextSession();
        $result = $this->service->open($next->radacctid, 7);
        $this->assertSame('http://203.0.113.10:8088', $result['url']);
        $this->assertSame('10.12.0.21', $result['ip']);
        $this->assertArrayNotHasKey('access', $result);
    }

    public function test_proxy_switch_revokes_old_fingerprint_before_a_new_device_can_be_accessed(): void
    {
        $this->enableProxy();
        $this->open();
        $old = $this->service->proxyLease($this->nas->id, 7);
        $next = $this->nextSession();
        $result = $this->service->open($next->radacctid, 7);
        $this->assertSame('proxy', $result['access']);
        $this->assertSame('10.9.0.1/32', $this->rules[0]['src-address']);
        $this->assertNotSame(OntRemoteService::proxyFingerprint($old), OntRemoteService::proxyFingerprint($this->service->proxyLease($this->nas->id, 7)));
        $this->expectException(HttpException::class);
        $this->service->withProxyLease($this->nas->id, 7, OntRemoteService::proxyFingerprint($old), fn () => $this->fail('Old grant cannot reach new ONT'));
    }

    public function test_same_owner_can_restart_its_expired_and_disabled_remote(): void
    {
        $this->open();
        Carbon::setTestNow(now()->addMinutes(6));
        $this->session->update(['acctupdatetime' => now()]);
        $this->rules[0]['disabled'] = 'yes';
        $this->tasks = [];
        $this->open();
        $this->assertSame('no', $this->rules[0]['disabled']);
        $this->assertCount(1, $this->tasks);
        $this->assertCount(1, $this->service->owned([$this->nas->id], 7));
    }

    public function test_same_owner_can_reopen_without_resetting_watchdog(): void
    {
        $this->open();
        $this->open();
        $this->assertCount(1, $this->writes('/system/scheduler/add'));
    }

    public function test_source_allowlist_is_not_required_or_queried(): void
    {
        $this->open();
        $this->assertSame('', $this->rules[0]['src-address-list']);
        $this->assertSame([], $this->writes('/ip/firewall/address-list/print'));
    }

    public function test_wrong_missing_or_duplicate_rule_is_never_replaced(): void
    {
        $valid = $this->rules;
        foreach ([[], [$valid[0], $valid[0]], [array_merge($valid[0], ['chain' => 'srcnat'])], [array_merge($valid[0], ['dst-port' => '80'])]] as $rules) {
            $this->rules = $rules;
            $this->rejected(fn () => $this->open(), count($rules) !== 1 ? 'tepat satu' : 'konfigurasi standar');
        }
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_enabled_unowned_rule_is_not_taken_over(): void
    {
        $this->rules[0]['disabled'] = 'false';
        $this->rejected(fn () => $this->open(), 'sedang digunakan');
    }

    public function test_ip_must_match_live_session_and_not_router_interface(): void
    {
        $this->ppp[0]['address'] = '10.12.0.21';
        $this->rejected(fn () => $this->open(), 'tidak cocok');
        $this->ppp[0]['address'] = '10.12.0.20';
        $this->routerAddresses = [['address' => '10.12.0.20/24']];
        $this->rejected(fn () => $this->open(), 'alamat router');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_hotspot_requires_exact_ip_and_mac(): void
    {
        $this->ppp = [];
        $this->hotspot = [['.id' => '*D', 'user' => 'TEST @realm', 'address' => '10.12.0.20', 'mac-address' => '00:00:00:00:00:00']];
        $this->rejected(fn () => $this->open(), 'tidak cocok');
        $this->hotspot[0]['mac-address'] = 'aa:bb:cc:dd:ee:ff';
        $this->open();
        $this->assertStringContainsString('/ip hotspot active get *D address', $this->tasks[0]['on-event']);
    }

    public function test_scheduler_name_collision_prevents_enabling_nat(): void
    {
        $this->tasks = [['.id' => '*E', 'name' => 'VIZBILL-ONT-WATCH', 'on-event' => 'other-config']];
        $this->rejected(fn () => $this->open(), 'Scheduler');
        $this->assertSame('yes', $this->rules[0]['disabled']);
    }

    public function test_close_removes_only_exact_remote_connections_and_keeps_customer_online(): void
    {
        $this->open();
        $connection = ['.id' => '*F', 'protocol' => 'tcp', 'dst-address' => '10.9.0.10:8088', 'reply-src-address' => '10.12.0.20:80', 'src-address' => '10.9.1.2:50000', 'dstnat' => 'true'];
        $this->connections = [$connection, array_merge($connection, ['.id' => '*10', 'dst-address' => '10.9.0.10:8728']),
            array_merge($connection, ['.id' => '*11', 'src-address' => '10.9.1.3:50000']),
            array_merge($connection, ['.id' => '*12', 'reply-src-address' => '10.12.0.21:80'])];
        $this->service->close($this->nas->id, 7);
        $this->assertSame([], $this->writes('/ip/firewall/connection/print'));
        $this->assertSame([], $this->writes('/ip/firewall/connection/remove'));
        $cleanup = $this->writes('/system/script/add')[0][1]['source'];
        $this->assertStringContainsString('protocol=tcp dst-address~"^10[.]9[.]0[.]10(:8088)?\\$"', $cleanup);
        $this->assertStringContainsString('$reply = "10.12.0.20:80"', $cleanup);
        $this->assertStringContainsString('$row->"dstnat"', $cleanup);
        $this->assertStringContainsString(':if ($matched) do={ /ip firewall connection remove $c }', $cleanup);
        $this->assertCount(1, $this->writes('/system/script/remove'));
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertCount(0, $this->service->owned([$this->nas->id], 7));
        $this->assertSame([], $this->writes('/ppp/active/remove'));
        $this->assertSame([], $this->writes('/ip/hotspot/active/remove'));
        $this->assertNotNull($this->session->fresh());
    }

    public function test_timeout_preserves_reservation_and_attempts_safe_disable(): void
    {
        $this->failPath = '/ip/firewall/nat/set';
        try {
            $this->open();
            $this->fail('Expected timeout');
        } catch (\RuntimeException $e) {
            $this->assertSame('synthetic API timeout', $e->getMessage());
        }
        $this->assertCount(1, $this->service->owned([$this->nas->id], 7));
        $this->assertSame('yes', $this->writes('/ip/firewall/nat/set')[1][1]['disabled']);
        $this->assertCount(1, $this->tasks);
    }

    public function test_close_api_failure_keeps_owner_for_retry(): void
    {
        $this->open();
        $this->failPath = '/system/script/run';
        try {
            $this->service->close($this->nas->id, 7);
            $this->fail('Expected timeout');
        } catch (\RuntimeException) {
        }
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertCount(1, $this->service->owned([$this->nas->id], 7));
    }

    public function test_busy_lock_refuses_second_mutation(): void
    {
        $lock = Cache::lock('vizbill:ont-remote:nas:'.$this->nas->id.':lock', 120);
        $this->assertTrue($lock->get());
        try {
            $this->rejected(fn () => $this->open(), 'sedang memproses');
        } finally {
            $lock->release();
        }
        $this->assertSame([], $this->calls);
    }

    public function test_expired_session_is_not_remoteable(): void
    {
        $this->session->update(['acctupdatetime' => now()->subHour()]);
        $this->expectException(ModelNotFoundException::class);
        $this->open();
    }

    public function test_cross_company_nas_is_not_remoteable(): void
    {
        $this->nas->update(['company_id' => 2]);
        Router::withoutGlobalScopes()->where('nas_id', $this->nas->id)->update(['company_id' => 2]);
        $this->expectException(HttpException::class);
        $this->open();
    }

    public function test_bad_legacy_cross_company_link_is_rejected(): void
    {
        $this->nas->update(['company_id' => 2]);
        $this->expectException(HttpException::class);
        $this->open();
    }

    public function test_feature_requires_active_node_opt_in(): void
    {
        config(['radius.ont_remote_enabled' => false]);
        $this->expectException(HttpException::class);
        $this->open();
    }

    public function test_controller_rejects_read_only_operator(): void
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => 7, 'company_id' => 1]);
        $user->shouldReceive('isSuperAdmin')->andReturnFalse();
        $user->shouldReceive('can')->andReturnFalse();
        $this->actingAs($user)->postJson('/radius/online-users/ont-remote/open', ['session_id' => $this->session->radacctid])->assertForbidden();
        $this->assertSame([], $this->calls);
    }

    public function test_routes_only_allow_post_and_retain_network_management_permission(): void
    {
        foreach (['open', 'close'] as $action) {
            $route = app('router')->getRoutes()->getByName('radius.online-users.ont-remote.'.$action);
            $this->assertSame(['POST'], $route->methods());
            $this->assertContains('permission:menu_routers|menu_radius_nas', $route->gatherMiddleware());
            $this->assertContains('company_module:network|customers|vouchers|network_data|dashboard_realtime', $route->gatherMiddleware());
        }
    }

    public function test_watchdog_escapes_subscriber_name_as_data_not_router_commands(): void
    {
        $username = "test\"; :error \$bad\\\n";
        $this->session->update(['username' => $username]);
        $this->ppp[0]['name'] = $username;
        $this->open();
        $source = $this->tasks[0]['on-event'];
        $this->assertStringContainsString('test\\"; :error \\$bad\\\\\\0A', $source);
        $this->assertStringNotContainsString("\n", $source);
    }

    public function test_controller_returns_not_found_not_api_error_for_stale_session(): void
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => 7, 'company_id' => 1]);
        $user->shouldReceive('isSuperAdmin')->andReturnTrue();
        $this->actingAs($user)->postJson('/radius/online-users/ont-remote/open', ['session_id' => 999])->assertNotFound();
    }

    public function test_direct_nas_uses_public_ip_for_api_nat_url_and_watchdog(): void
    {
        $this->nas->update(['vpn_ip' => null]);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->expectedApiHost = '203.0.113.10';
        $result = $this->open();
        $this->assertSame('public', $result['mode']);
        $this->assertSame('http://203.0.113.10:8088', $result['url']);
        $this->assertSame('203.0.113.10', $this->rules[0]['dst-address']);
        $this->assertSame('', $this->rules[0]['src-address-list']);
        $this->assertStringContainsString('$dst = "203.0.113.10:8088"', $this->tasks[0]['on-event']);
        $this->service->close($this->nas->id, 7);
        $this->assertSame('yes', $this->rules[0]['disabled']);
    }

    private function enableProxy(): void
    {
        config(['ont_remote.proxy_enabled' => true, 'ont_remote.proxy_origin' => 'https://remote.vizbill.test',
            'session.driver' => 'file', 'session.domain' => null, 'app.url' => 'https://vizbill.test']);
    }

    public function test_proxy_open_restricts_nat_to_vps_and_returns_only_authenticated_broker_url(): void
    {
        $this->enableProxy();
        $result = $this->open();
        $this->assertSame('/radius/online-users/ont-remote/connect/'.$this->nas->id, $result['url']);
        $this->assertSame('proxy', $result['access']);
        $this->assertSame('10.9.0.1/32', $this->rules[0]['src-address']);
        $lease = $this->service->proxyLease($this->nas->id, 7);
        $this->assertSame('10.9.0.1', $lease['source_address']);
        $this->assertArrayNotHasKey('watchdog', $result);
        $response = $this->service->withProxyLease($this->nas->id, 7, OntRemoteService::proxyFingerprint($lease), fn ($current) => $current['ip']);
        $this->assertSame('10.12.0.20', $response);
        $this->assertCount(1, $this->writes('/ip/firewall/nat/set'));
    }

    public function test_proxy_never_silently_removes_an_existing_custom_source_acl(): void
    {
        $this->enableProxy();
        $this->rules[0]['src-address'] = '192.0.2.25/32';
        $this->rejected(fn () => $this->open(), 'pembatasan sumber berbeda');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_parallel_proxy_assets_wait_for_the_existing_mutex_without_repeating_writes(): void
    {
        $this->enableProxy();
        $this->open();
        $lease = $this->service->proxyLease($this->nas->id, 7);
        $lock = \Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
        $lock->shouldReceive('block')->once()->with(6)->andReturnTrue();
        $lock->shouldReceive('release')->once()->andReturnTrue();
        Cache::partialMock()->shouldReceive('lock')->once()->with('vizbill:ont-remote:nas:'.$this->nas->id.':lock', 120)->andReturn($lock);
        Cache::shouldReceive('get')->once()->with('vizbill:ont-remote:nas:'.$this->nas->id)->andReturn($lease);
        $this->assertSame('asset', $this->service->withProxyLease($this->nas->id, 7, OntRemoteService::proxyFingerprint($lease), fn () => 'asset'));
        $this->assertCount(1, $this->writes('/ip/firewall/nat/set'));
    }

    public function test_proxy_lock_timeout_never_runs_the_http_request(): void
    {
        $this->enableProxy();
        $this->open();
        $lease = $this->service->proxyLease($this->nas->id, 7);
        $lock = \Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
        $lock->shouldReceive('block')->once()->with(6)->andThrow(new \Illuminate\Contracts\Cache\LockTimeoutException);
        $lock->shouldNotReceive('release');
        Cache::partialMock()->shouldReceive('lock')->once()->with('vizbill:ont-remote:nas:'.$this->nas->id.':lock', 120)->andReturn($lock);
        $this->rejected(fn () => $this->service->withProxyLease($this->nas->id, 7, OntRemoteService::proxyFingerprint($lease), fn () => $this->fail('Must not forward without mutex')), 'sedang memproses');
    }

    public function test_public_nas_stays_direct_even_when_vpn_proxy_is_enabled(): void
    {
        $this->enableProxy();
        config(['ont_remote.public_source_ip' => null]);
        $this->nas->update(['vpn_ip' => null]);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->expectedApiHost = '203.0.113.10';
        $result = $this->open();
        $this->assertSame('public', $result['mode']);
        $this->assertSame('http://203.0.113.10:8088', $result['url']);
        $this->assertArrayNotHasKey('access', $result);
        $this->assertArrayNotHasKey('src-address', $this->rules[0]);
        $this->assertSame('10.12.0.20', $this->rules[0]['to-addresses']);
        $this->assertCount(1, $this->tasks);
        $this->expectException(HttpException::class);
        $this->service->proxyLease($this->nas->id, 7);
    }

    private function oldPublicProxy(): array
    {
        $this->enableProxy();
        config(['ont_remote.public_source_ip' => '203.0.113.5']);
        $this->nas->update(['vpn_ip' => null]);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->expectedApiHost = '203.0.113.10';
        $this->open();
        $lease = $this->service->owned([$this->nas->id], 7)[0];
        $lease['proxy'] = true;
        $lease['source_address'] = '203.0.113.5';
        Cache::forever('vizbill:ont-remote:nas:'.$this->nas->id, $lease);
        $this->rules[0]['src-address'] = '203.0.113.5/32';
        return $lease;
    }

    public function test_old_public_proxy_must_be_closed_by_its_owner_before_direct_access(): void
    {
        $this->oldPublicProxy();
        $this->calls = [];
        $this->rejected(fn () => $this->open(), 'Tutup remote proxy');
        $this->rejected(fn () => $this->service->close($this->nas->id, 8), 'bukan milik');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->assertSame('no', $this->rules[0]['disabled']);
        $this->service->close($this->nas->id, 7);
        $writes = $this->writes('/ip/firewall/nat/set');
        $this->assertSame('yes', $writes[0][1]['disabled']);
        $this->assertArrayNotHasKey('src-address', $writes[0][1]);
        $this->assertSame(['.id' => '*A', 'disabled' => 'yes', 'src-address' => ''], $writes[1][1]);
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertSame('', $this->rules[0]['src-address']);
        $this->assertSame('http://203.0.113.10:8088', $this->open()['url']);
    }

    public function test_old_public_proxy_close_never_clears_a_changed_custom_source_acl(): void
    {
        $this->oldPublicProxy();
        $this->rules[0]['src-address'] = '192.0.2.25/32';
        $this->service->close($this->nas->id, 7);
        $this->assertSame('192.0.2.25/32', $this->rules[0]['src-address']);
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $result = $this->open();
        $this->assertSame('http://203.0.113.10:8088', $result['url']);
        $this->assertSame('192.0.2.25/32', $this->rules[0]['src-address']);
    }

    public function test_orphaned_public_proxy_acl_requires_manual_review_and_is_not_removed(): void
    {
        $this->oldPublicProxy();
        Cache::forget('vizbill:ont-remote:nas:'.$this->nas->id);
        $this->rules[0]['disabled'] = 'yes';
        $this->tasks = [];
        $this->calls = [];
        $this->rejected(fn () => $this->open(), 'Rule masih dibatasi ke VPS');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->assertSame('203.0.113.5/32', $this->rules[0]['src-address']);
    }

    public function test_vpn_proxy_close_keeps_its_vps_only_acl(): void
    {
        $this->enableProxy();
        $this->open();
        $this->service->close($this->nas->id, 7);
        $this->assertSame('yes', $this->rules[0]['disabled']);
        $this->assertSame('10.9.0.1/32', $this->rules[0]['src-address']);
    }

    public function test_proxy_refuses_changed_nat_even_if_the_cached_lease_is_still_valid(): void
    {
        $this->enableProxy();
        $this->open();
        $lease = $this->service->proxyLease($this->nas->id, 7);
        $this->rules[0]['to-addresses'] = '10.12.0.99';
        $this->expectException(HttpException::class);
        $this->service->withProxyLease($this->nas->id, 7, OntRemoteService::proxyFingerprint($lease), fn () => $this->fail('Do not contact a changed target'));
    }

    public function test_proxy_expires_after_five_minutes_even_if_router_watchdog_did_not_run(): void
    {
        $this->enableProxy();
        $this->open();
        Carbon::setTestNow(now()->addMinutes(5));
        $this->session->update(['acctupdatetime' => now()]);
        $this->expectException(HttpException::class);
        $this->service->proxyLease($this->nas->id, 7);
    }

    public function test_invalid_vpn_configuration_never_silently_falls_back_to_public(): void
    {
        $this->nas->update(['vpn_ip' => 'invalid-vpn']);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->rejected(fn () => $this->open(), 'tidak dialihkan otomatis');
        $this->assertSame([], $this->calls);
    }

    public function test_direct_ipv6_or_loopback_nas_is_rejected_before_api_connect(): void
    {
        foreach (['::1', '127.0.0.1'] as $address) {
            $this->nas->update(['vpn_ip' => null, 'nasname' => $address]);
            $this->session->update(['nasipaddress' => $address]);
            $this->rejected(fn () => $this->open(), 'tidak valid');
        }
        $this->assertSame([], $this->calls);
    }

    public function test_legacy_template_allowlist_is_removed_only_on_validated_open(): void
    {
        $this->rules[0]['src-address-list'] = OntRemoteService::LEGACY_ADMINS;
        $this->open();
        $this->assertSame('', $this->rules[0]['src-address-list']);
    }

    public function test_custom_allowlist_is_never_silently_erased(): void
    {
        $this->rules[0]['src-address-list'] = 'CUSTOM-ADMIN-NET';
        $this->rejected(fn () => $this->open(), 'konfigurasi khusus tidak dihapus');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_previous_disabled_entry_can_follow_changed_direct_nas_ip(): void
    {
        $this->rules[0]['dst-address'] = '203.0.113.9';
        $this->rules[0]['to-addresses'] = '10.12.0.19';
        $this->nas->update(['vpn_ip' => null]);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->expectedApiHost = '203.0.113.10';
        $this->open();
        $this->assertSame('203.0.113.10', $this->rules[0]['dst-address']);
        $this->assertStringContainsString('$dst = "203.0.113.9:8088"', $this->writes('/system/script/add')[0][1]['source']);
    }

    public function test_upstream_nat_is_reported_instead_of_opening_an_unmatched_entry(): void
    {
        $this->nas->update(['vpn_ip' => null]);
        $this->session->update(['nasipaddress' => '203.0.113.10']);
        $this->expectedApiHost = '203.0.113.10';
        $this->routerAddresses = [['address' => '192.168.1.2/24']];
        $this->rejected(fn () => $this->open(), 'NAT/CGNAT ISP');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }

    public function test_existing_service_or_overlapping_nat_port_is_not_taken_over(): void
    {
        $this->services = [['port' => '8088', 'disabled' => 'false']];
        $this->rejected(fn () => $this->open(), 'digunakan layanan router');
        $this->services = [];
        foreach (['8088', '8080-8090', '80,443,8088'] as $ports) {
            $this->otherNatRules = [['.id' => '*123', 'chain' => 'dstnat', 'protocol' => 'tcp', 'dst-port' => $ports]];
            $this->rejected(fn () => $this->open(), 'bertabrakan');
        }
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->otherNatRules[0]['disabled'] = 'true';
        $this->open();
        $this->assertSame('no', $this->rules[0]['disabled']);
    }

    public function test_first_remote_never_scans_conntrack_for_unused_placeholder(): void
    {
        $this->open();
        $this->assertSame([], $this->writes('/system/script/add'));
        $this->assertSame([], $this->writes('/ip/firewall/connection/print'));
    }

    public function test_watchdog_stops_itself_before_slow_cleanup_to_prevent_overlapping_jobs(): void
    {
        $this->open();
        $source = $this->tasks[0]['on-event'];
        $this->assertLessThan(strpos($source, '/ip firewall connection print as-value'), strpos($source, '/system scheduler disable $task'));
    }

    public function test_failed_initial_open_can_be_closed_without_an_existing_watchdog(): void
    {
        $this->failPath = '/system/scheduler/add';
        try {
            $this->open();
        } catch (\RuntimeException) {
        }
        $this->failPath = null;
        $this->service->close($this->nas->id, 7);
        $this->assertSame([], $this->writes('/system/scheduler/disable'));
        $this->assertCount(0, $this->service->owned([$this->nas->id], 7));
    }

    public function test_device_mode_scheduler_restriction_fails_clearly_before_any_router_write(): void
    {
        $this->deviceMode['scheduler'] = 'false';
        $this->rejected(fn () => $this->open(), 'Scheduler diblokir Device Mode');
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
        $this->assertSame([], $this->writes('/system/scheduler/add'));
        $this->assertCount(0, $this->service->owned([$this->nas->id], 7));
    }

    public function test_flagged_router_is_not_bypassed_or_silently_unflagged(): void
    {
        $this->deviceMode['flagged'] = 'true';
        $this->rejected(fn () => $this->open(), 'berstatus flagged');
        $this->assertSame([], $this->writes('/system/device-mode/update'));
        $this->assertSame([], $this->writes('/ip/firewall/nat/set'));
    }
}
