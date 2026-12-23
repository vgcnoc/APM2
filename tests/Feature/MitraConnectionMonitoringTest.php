<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Services\RouterOsApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MitraConnectionMonitoringTest extends TestCase
{
    protected Company $holding;
    protected Company $mitraHealthy;
    protected Company $mitraRadiusOnly;
    protected Company $mitraOffline;
    protected User $holdingAdmin;
    protected User $mitraAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        Cache::flush();

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('status')->default('active');
            $t->string('mitra_type')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->text('noc_preferences')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->string('secret')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
        });

        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('name');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('nas_id')->nullable();
            $t->integer('api_port')->default(8728);
            $t->integer('winbox_port')->nullable();
            $t->boolean('local_backup_enabled')->default(false);
            $t->string('local_backup_mode')->default('radius');
            $t->text('local_backup_last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctupdatetime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
            $t->integer('acctsessiontime')->default(0);
            $t->bigInteger('acctinputoctets')->default(0);
            $t->bigInteger('acctoutputoctets')->default(0);
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('code');
            $t->string('status')->default('available');
            $t->boolean('is_renewal_archive')->default(false);
            $t->timestamps();
        });

        Schema::create('nas_downtime_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('nas_id');
            $t->string('router_name')->nullable();
            $t->string('downtime_type', 32)->default('offline');
            $t->timestamp('started_at');
            $t->timestamp('ended_at')->nullable();
            $t->unsignedInteger('duration_seconds')->default(0);
            $t->string('period_month', 7);
            $t->string('last_error', 255)->nullable();
            $t->boolean('is_resolved')->default(false);
            $t->timestamps();
        });

        $this->holding = Company::create([
            'id' => 1,
            'name' => 'VIRUZS Holding',
            'code' => 'VRZ',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->mitraHealthy = Company::create([
            'id' => 2,
            'name' => 'Dania Net',
            'code' => 'DN-01',
            'brand_name' => 'DANIA NET',
            'mitra_type' => 'mitra_reseller',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $this->mitraRadiusOnly = Company::create([
            'id' => 3,
            'name' => 'Kencana Fiber',
            'code' => 'KF-02',
            'mitra_type' => 'pop',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $this->mitraOffline = Company::create([
            'id' => 4,
            'name' => 'Surya Link',
            'code' => 'SL-03',
            'mitra_type' => 'mitra_reseller',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $this->holdingAdmin = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Admin Holding',
            'email' => 'holding@vizbill.test',
            'role' => 'super admin',
        ]);

        $this->mitraAdmin = User::create([
            'company_id' => $this->mitraHealthy->id,
            'name' => 'Owner Dania',
            'email' => 'owner@dania.test',
            'role' => 'owner mitra',
        ]);

        // NAS & Router for Healthy Mitra (connected via mocked RouterOS API)
        $nasHealthy = Nas::create([
            'company_id' => $this->mitraHealthy->id,
            'nasname' => '10.10.2.1',
            'shortname' => 'RB-Dania-Core',
            'vpn_ip' => '10.200.2.1',
            'api_user' => 'api',
            'api_password' => 'secret',
        ]);
        Router::create([
            'company_id' => $this->mitraHealthy->id,
            'nas_id' => $nasHealthy->id,
            'name' => 'RB-Dania-Core',
            'api_port' => 8728,
        ]);

        // NAS & Router for Radius-Only Mitra (API offline, fresh RadAcct active)
        $nasRadius = Nas::create([
            'company_id' => $this->mitraRadiusOnly->id,
            'nasname' => '10.10.3.1',
            'shortname' => 'CCR-Kencana',
            'vpn_ip' => '10.200.3.1',
            'api_user' => 'api',
            'api_password' => 'secret',
        ]);
        Router::create([
            'company_id' => $this->mitraRadiusOnly->id,
            'nas_id' => $nasRadius->id,
            'name' => 'CCR-Kencana',
            'api_port' => 8728,
        ]);
        RadAcct::create([
            'username' => 'kencana-pppoe-1',
            'nasipaddress' => '10.200.3.1',
            'acctstarttime' => now()->subMinutes(15),
            'acctupdatetime' => now()->subSeconds(20),
            'acctinputoctets' => 10000000,
            'acctoutputoctets' => 50000000,
        ]);

        // NAS & Router for Critical Offline Mitra
        $nasOffline = Nas::create([
            'company_id' => $this->mitraOffline->id,
            'nasname' => '10.10.4.1',
            'shortname' => 'RB-Surya-Edge',
            'vpn_ip' => '10.200.4.1',
            'api_user' => 'api',
            'api_password' => 'secret',
        ]);
        Router::create([
            'company_id' => $this->mitraOffline->id,
            'nas_id' => $nasOffline->id,
            'name' => 'RB-Surya-Edge',
            'api_port' => 8728,
            'local_backup_mode' => 'local',
        ]);

        Customer::create(['company_id' => $this->mitraHealthy->id, 'customer_code' => 'CUS-0001', 'name' => 'Pelanggan 1', 'status' => 'active']);
        Customer::create(['company_id' => $this->mitraHealthy->id, 'customer_code' => 'CUS-0002', 'name' => 'Pelanggan 2', 'status' => 'isolir']);
        Voucher::create(['company_id' => $this->mitraHealthy->id, 'code' => 'V-001', 'status' => 'available']);

        // Fake RouterOsApiClient so MikroTik calls succeed deterministically for Dania Net & timeout for others
        $this->app->bind(RouterOsApiClient::class, function () {
            return new class extends RouterOsApiClient {
                private string $connectedHost = '';

                public function connect(string $host, int $port, string $user, string $password, ?float $timeout = null): void
                {
                    if ($host !== '10.200.2.1') {
                        throw new \RuntimeException('Connection timed out');
                    }
                    $this->connectedHost = $host;
                }

                public function command(string $path, array $params = []): array
                {
                    if ($path === '/system/resource/print') {
                        return ['rows' => [[
                            'board-name' => 'RB4011iGS+',
                            'cpu' => 'ARMv7',
                            'cpu-count' => '4',
                            'cpu-frequency' => '1400',
                            'architecture-name' => 'arm',
                            'cpu-load' => '18',
                            'version' => '7.14',
                        ]]];
                    }
                    if ($path === '/interface/print') {
                        return ['rows' => [[
                            'name' => 'ether1-WAN',
                            'running' => 'true',
                            'disabled' => 'false',
                            'type' => 'ether',
                            'rx-byte' => '2147483648',
                            'tx-byte' => '1073741824',
                            'mtu' => '1500',
                            'link-downs' => '0',
                        ]]];
                    }
                    if ($path === '/interface/list/member/print') {
                        return ['rows' => [['interface' => 'ether1-WAN']]];
                    }
                    if ($path === '/interface/monitor-traffic') {
                        return ['rows' => [['rx-bits-per-second' => '45200000', 'tx-bits-per-second' => '8500000']]];
                    }
                    if ($path === '/ppp/active/print') {
                        return ['rows' => [['name' => 'ppp-u1'], ['name' => 'ppp-u2']]];
                    }
                    if ($path === '/ip/hotspot/active/print') {
                        return ['rows' => [['user' => 'hs-v1']]];
                    }
                    return ['rows' => []];
                }

                public function close(): void
                {
                }
            };
        });
    }

    public function test_mitra_user_is_blocked_from_monitor_koneksi_mitra(): void
    {
        $this->actingAs($this->mitraAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->get('/mitra-monitoring')
            ->assertStatus(403);

        $this->actingAs($this->mitraAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api')
            ->assertStatus(403);

        // Even Holding Super Admin switched inside a Mitra workspace must not access it
        $this->actingAs($this->holdingAdmin)
            ->withSession(['active_company_id' => $this->mitraHealthy->id])
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->get('/mitra-monitoring')
            ->assertStatus(403);

        $this->actingAs($this->holdingAdmin)
            ->withSession(['active_company_id' => $this->mitraHealthy->id])
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api')
            ->assertStatus(403);
    }

    public function test_holding_super_admin_receives_multi_mitra_telemetry_and_history(): void
    {
        $pageRes = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware([
                \App\Http\Middleware\CheckPermission::class,
                \App\Http\Middleware\HandleInertiaRequests::class,
            ])
            ->get('/mitra-monitoring');
        $pageRes->assertStatus(200);
        $this->assertStringContainsString('MitraMonitoring\\/Index', $pageRes->getContent());

        // Default request (include_holding=1) includes Holding Pusat + 3 Mitra = 4 entries
        $defaultRes = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api?_refresh=1');
        $defaultRes->assertStatus(200);
        $defaultPayload = $defaultRes->json();
        $defaultNames = collect($defaultPayload['mitra'])->pluck('name')->all();
        $this->assertContains('VIRUZS Holding', $defaultNames);
        $this->assertCount(4, $defaultPayload['mitra']);
        $holdingRow = collect($defaultPayload['mitra'])->firstWhere('name', 'VIRUZS Holding');
        $this->assertTrue((bool) ($holdingRow['is_holding'] ?? false));
        $this->assertSame('Holding Pusat', $holdingRow['mitra_type_label']);

        // Passing include_holding=0 filters out Holding company strictly to Mitra rows
        $apiRes = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api?_refresh=1&include_holding=0');
        $apiRes->assertStatus(200);

        $payload = $apiRes->json();

        // When include_holding=0, Holding company is excluded from Mitra rows
        $mitraNames = collect($payload['mitra'])->pluck('name')->all();
        $this->assertNotContains('VIRUZS Holding', $mitraNames);
        $this->assertCount(3, $payload['mitra']);

        // Global summary counts
        $this->assertSame(3, $payload['summary']['total_mitra']);
        $this->assertSame(1, $payload['summary']['healthy_count']);
        $this->assertSame(1, $payload['summary']['warning_count']);
        $this->assertSame(1, $payload['summary']['critical_count']);
        $this->assertSame(1, $payload['summary']['online_nas']);
        $this->assertSame(1, $payload['summary']['radius_only_nas']);
        $this->assertSame(1, $payload['summary']['offline_nas']);
        $this->assertEquals(45.2, $payload['summary']['rx_mbps']);
        $this->assertEquals(8.5, $payload['summary']['tx_mbps']);
        $this->assertEquals(53.7, $payload['summary']['total_mbps']);
        $this->assertCount(1, $payload['summary']['history']);

        // Verify per-Mitra statuses & details
        $byId = collect($payload['mitra'])->keyBy('id');

        $dania = $byId[$this->mitraHealthy->id];
        $this->assertSame('healthy', $dania['health']['status']);
        $this->assertSame(2, $dania['ppp_online']);
        $this->assertSame(1, $dania['hotspot_online']);
        $this->assertSame(3, $dania['sessions_online']);
        $this->assertSame(18, $dania['avg_cpu_load']);
        $this->assertCount(1, $dania['history']);
        $this->assertSame('ether1-WAN', $dania['routers'][0]['interface']);

        $kencana = $byId[$this->mitraRadiusOnly->id];
        $this->assertSame('warning', $kencana['health']['status']);
        $this->assertSame('radius_only', $kencana['routers'][0]['status']);
        $this->assertSame(1, $kencana['ppp_online']);

        $surya = $byId[$this->mitraOffline->id];
        $this->assertSame('critical', $surya['health']['status']);
        $this->assertSame('offline', $surya['routers'][0]['status']);
        $this->assertTrue($surya['local_backup_active']);

        // Incidents list includes Critical first then Warning
        $this->assertGreaterThanOrEqual(2, count($payload['incidents']));
        $this->assertSame('critical', $payload['incidents'][0]['severity']);
        $this->assertSame($this->mitraOffline->id, $payload['incidents'][0]['company_id']);

        // Verify MRTG RRD multi-timeframe buckets & 95th percentile stats
        $this->assertArrayHasKey('mrtg', $payload['summary']);
        $this->assertArrayHasKey('24h', $payload['summary']['mrtg']);
        $this->assertArrayHasKey('7d', $payload['summary']['mrtg']);
        $this->assertArrayHasKey('30d', $payload['summary']['mrtg']);
        $this->assertEquals(45.2, $payload['summary']['mrtg']['24h']['stats']['rx']['p95']);
        $this->assertEquals(45.2, $dania['routers'][0]['mrtg']['24h']['stats']['rx']['max']);

        // Verify on-demand MRTG Port/Interface scanner endpoint
        $nasId = $dania['routers'][0]['nas_id'];
        $this->actingAs($this->mitraAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson("/mitra-monitoring/nas/{$nasId}/interfaces")
            ->assertStatus(403);

        $ifRes = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson("/mitra-monitoring/nas/{$nasId}/interfaces");
        $ifRes->assertStatus(200);
        $this->assertTrue($ifRes->json('online'));
        $this->assertSame('ether1-WAN', $ifRes->json('interfaces.0.name'));
        $this->assertEquals(45.2, $ifRes->json('interfaces.0.rx_mbps'));
    }

    public function test_role_akses_registers_permissions_without_auto_granting_employees_or_mitra(): void
    {
        // Presets for non-admin employee roles must NOT auto-check menu_mitra_monitoring or mitra_monitoring_port_scan
        $presets = \App\Support\PermissionRegistry::getDefaultRolePresets();
        foreach (['noc', 'cs', 'admin cs', 'collector', 'teknisi', 'finance'] as $empRole) {
            $this->assertNotContains('menu_mitra_monitoring', $presets[$empRole] ?? []);
            $this->assertNotContains('mitra_monitoring_port_scan', $presets[$empRole] ?? []);
        }

        // Mitra Role & Akses registry & company permission filter must completely exclude Holding monitoring permissions
        $this->assertFalse(\App\Services\MitraRoleDefaultsService::isPermissionAllowedForCompany($this->mitraHealthy, 'menu_mitra_monitoring', 'owner mitra'));
        $this->assertFalse(\App\Services\MitraRoleDefaultsService::isPermissionAllowedForCompany($this->mitraHealthy, 'mitra_monitoring_port_scan', 'owner mitra'));
        $mitraGroups = \App\Http\Controllers\RoleController::getPermissionRegistry(true, $this->mitraHealthy);
        $mitraPermNames = collect($mitraGroups)->flatMap(fn ($g) => collect($g['permissions'] ?? [])->pluck('name'))->all();
        $this->assertNotContains('menu_mitra_monitoring', $mitraPermNames);
        $this->assertNotContains('mitra_monitoring_port_scan', $mitraPermNames);

        // Holding registry includes them
        $holdingGroups = \App\Http\Controllers\RoleController::getPermissionRegistry(false, $this->holding);
        $holdingPermNames = collect($holdingGroups)->flatMap(fn ($g) => collect($g['permissions'] ?? [])->pluck('name'))->all();
        $this->assertContains('menu_mitra_monitoring', $holdingPermNames);
        $this->assertContains('mitra_monitoring_port_scan', $holdingPermNames);

        // Create permissions & Holding NOC employee without Monitor Koneksi Mitra checked
        Permission::firstOrCreate(['name' => 'menu_mitra_monitoring', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'mitra_monitoring_port_scan', 'guard_name' => 'web']);
        $nocRole = Role::create(['company_id' => 1, 'name' => 'noc', 'guard_name' => 'web']);

        $holdingNocUser = User::create([
            'company_id' => $this->holding->id,
            'name' => 'NOC Staf Holding',
            'email' => 'noc@vizbill.test',
            'role' => 'noc',
        ]);
        $holdingNocUser->assignRole($nocRole);

        // Denied by default until checked
        $this->actingAs($holdingNocUser)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api')
            ->assertStatus(403);

        // Admin manually checks menu_mitra_monitoring when needed -> allowed to view, but port scan still 403
        $nocRole->givePermissionTo('menu_mitra_monitoring');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($holdingNocUser->fresh())
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api')
            ->assertStatus(200);

        $nasId = Nas::where('company_id', $this->mitraHealthy->id)->value('id');
        $this->actingAs($holdingNocUser->fresh())
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson("/mitra-monitoring/nas/{$nasId}/interfaces")
            ->assertStatus(403);

        // Check mitra_monitoring_port_scan -> port scan succeeds
        $nocRole->givePermissionTo('mitra_monitoring_port_scan');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($holdingNocUser->fresh())
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson("/mitra-monitoring/nas/{$nasId}/interfaces")
            ->assertStatus(200);
    }

    public function test_downtime_recorder_tracks_1d_3d_7d_30d_and_monthly_history(): void
    {
        $recorder = app(\App\Services\DowntimeRecorderService::class);
        $now = now('Asia/Jakarta');

        // 1. Router drops twice across time -> second sync keeps open log (no duplicate) -> recovery closes log cleanly
        $recorder->syncRouterStates([[
            'company_id' => $this->mitraHealthy->id,
            'nas_id' => 201,
            'router_name' => 'RB-Dania-Core',
            'status' => 'radius_only',
            'error' => 'API timeout',
        ]], $now->copy()->subMinutes(10));

        $recorder->syncRouterStates([[
            'company_id' => $this->mitraHealthy->id,
            'nas_id' => 201,
            'router_name' => 'RB-Dania-Core',
            'status' => 'offline',
            'error' => 'Total offline',
        ]], $now->copy()->subMinutes(5));

        $this->assertSame(1, \App\Models\NasDowntimeLog::where('nas_id', 201)->count());

        $recorder->syncRouterStates([[
            'company_id' => $this->mitraHealthy->id,
            'nas_id' => 201,
            'router_name' => 'RB-Dania-Core',
            'status' => 'online',
            'error' => null,
        ]], $now->copy()->subMinutes(2));

        $closed = \App\Models\NasDowntimeLog::where('nas_id', 201)->firstOrFail();
        $this->assertTrue($closed->is_resolved);
        $this->assertSame('offline', $closed->downtime_type);
        $this->assertSame(480, (int) $closed->duration_seconds); // 8 minutes = 480s

        // 2. Seed historical events at 2 days ago, 5 days ago, and previous month
        $prevMonthStart = $now->copy()->subDays(25);
        if ($prevMonthStart->month === $now->month) {
            $prevMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth()->addDays(2);
        }

        \App\Models\NasDowntimeLog::create([
            'company_id' => $this->mitraHealthy->id,
            'nas_id' => 201,
            'router_name' => 'RB-Dania-Core',
            'downtime_type' => 'offline',
            'started_at' => $now->copy()->subDays(2),
            'ended_at' => $now->copy()->subDays(2)->addMinutes(5),
            'duration_seconds' => 300,
            'period_month' => $now->copy()->subDays(2)->format('Y-m'),
            'is_resolved' => true,
        ]);
        \App\Models\NasDowntimeLog::create([
            'company_id' => $this->mitraHealthy->id,
            'nas_id' => 201,
            'router_name' => 'RB-Dania-Core',
            'downtime_type' => 'radius_only',
            'started_at' => $now->copy()->subDays(5),
            'ended_at' => $now->copy()->subDays(5)->addMinutes(3),
            'duration_seconds' => 180,
            'period_month' => $now->copy()->subDays(5)->format('Y-m'),
            'is_resolved' => true,
        ]);
        \App\Models\NasDowntimeLog::create([
            'company_id' => $this->mitraOffline->id,
            'nas_id' => 301,
            'router_name' => 'RB-Surya-Edge',
            'downtime_type' => 'offline',
            'started_at' => $prevMonthStart,
            'ended_at' => $prevMonthStart->copy()->addMinutes(12),
            'duration_seconds' => 720,
            'period_month' => $prevMonthStart->format('Y-m'),
            'is_resolved' => true,
        ]);

        // Verify window counts for Dania Net (1d=1, 3d=2, 7d=3, 30d=3)
        $summary = $recorder->buildSummaryForCompanies([$this->mitraHealthy->id, $this->mitraOffline->id], $now);
        $daniaDw = $summary['companies'][$this->mitraHealthy->id];
        $this->assertSame(1, $daniaDw['windows']['1d']['count']);
        $this->assertSame(2, $daniaDw['windows']['3d']['count']);
        $this->assertSame(3, $daniaDw['windows']['7d']['count']);
        $this->assertSame(3, $daniaDw['windows']['30d']['count']);

        // Verify monthly breakdown includes previous month for API filtering ("bulan apa")
        $prevYm = $prevMonthStart->format('Y-m');
        $res = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson("/mitra-monitoring/downtime?month={$prevYm}");
        $res->assertStatus(200);
        $this->assertSame(1, $res->json('filtered_count'));
        $this->assertSame($prevYm, $res->json('recent_events.0.period_month'));
    }

    public function test_noc_poll_preferences_sync_across_sessions_for_same_account(): void
    {
        // Device 1 sets Monitor Koneksi Mitra poll interval to 60s
        $saveRes = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->postJson('/profile/noc-preferences', [
                'key' => 'mitra_poll_sec',
                'value' => 60,
            ]);
        $saveRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'key' => 'mitra_poll_sec',
                'sync_poll' => [
                    'poll_sec' => 60,
                    'ver' => 1,
                ],
            ]);

        // Device 2 logged into the SAME user account observes 60s + ver=1 via API and Inertia props
        $sameUserFresh = $this->holdingAdmin->fresh();
        $prefRes = $this->actingAs($sameUserFresh)->getJson('/profile/noc-preferences');
        $prefRes->assertStatus(200)
            ->assertJson([
                'mitra_poll' => ['poll_sec' => 60, 'ver' => 1],
                'realtime_poll' => ['poll_sec' => 30, 'ver' => 0],
            ]);

        $apiRes = $this->actingAs($sameUserFresh)
            ->withoutMiddleware(\App\Http\Middleware\CheckPermission::class)
            ->getJson('/mitra-monitoring/api');
        $apiRes->assertStatus(200)
            ->assertJsonPath('sync_poll.poll_sec', 60)
            ->assertJsonPath('sync_poll.ver', 1);

        \Inertia\Inertia::flushShared();
        $req = \Illuminate\Http\Request::create('/mitra-monitoring', 'GET');
        $req->headers->set('X-Inertia', 'true');
        $req->setUserResolver(fn () => $sameUserFresh);
        $inertiaJson = json_decode(
            app(\App\Http\Controllers\MitraMonitoringController::class)->index($req)->toResponse($req)->getContent(),
            true
        );
        $this->assertSame('MitraMonitoring/Index', $inertiaJson['component'] ?? null);
        $this->assertSame(60, $inertiaJson['props']['initialPollInterval'] ?? null);
        $this->assertSame(1, $inertiaJson['props']['initialPollVersion'] ?? null);

        // Also test realtime_poll_sec syncs independently per user account
        $rtRes = $this->actingAs($sameUserFresh)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->postJson('/profile/noc-preferences', [
                'key' => 'realtime_poll_sec',
                'value' => 5,
            ]);
        $rtRes->assertStatus(200)
            ->assertJsonPath('sync_poll.poll_sec', 5)
            ->assertJsonPath('sync_poll.ver', 1);

        // Device 1 switches to Pause (0) -> monotonic ver increments to 2
        $pauseRes = $this->actingAs($sameUserFresh)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->postJson('/profile/noc-preferences', [
                'key' => 'mitra_poll_sec',
                'value' => 0,
            ]);
        $pauseRes->assertStatus(200)
            ->assertJsonPath('sync_poll.poll_sec', 0)
            ->assertJsonPath('sync_poll.ver', 2);

        // Different account remains isolated at defaults
        $otherRes = $this->actingAs($this->mitraAdmin)->getJson('/profile/noc-preferences');
        $otherRes->assertStatus(200)
            ->assertJson([
                'mitra_poll' => ['poll_sec' => 15, 'ver' => 0],
                'realtime_poll' => ['poll_sec' => 30, 'ver' => 0],
            ]);
    }
}
