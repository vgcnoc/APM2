<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Radius\Nas;
use App\Models\Router;
use App\Models\User;
use App\Services\PppSecretBackupService;
use App\Services\RouterOsApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class PppSecretBackupServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'session.driver' => 'array',
            'radius.server_ip' => '139.190.109.74',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('type')->default('mikrotik');
            $t->integer('ports')->nullable();
            $t->string('secret')->default('radiussecret');
            $t->string('vpn_ip')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
            $t->integer('coa_port')->default(3799);
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedInteger('nas_id')->nullable();
            $t->integer('api_port')->default(8728);
            $t->integer('winbox_port')->default(8291);
            $t->unsignedBigInteger('pic_id')->nullable();
            $t->boolean('local_backup_enabled')->default(false);
            $t->string('local_backup_mode', 24)->default('standby');
            $t->boolean('local_backup_auto_failover')->default(true);
            $t->timestamp('local_backup_last_synced_at')->nullable();
            $t->unsignedInteger('local_backup_last_count')->default(0);
            $t->text('local_backup_last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->integer('speed_mbps')->default(15);
            $t->string('rate_limit')->nullable();
            $t->string('access_mode')->default('pppoe');
            $t->decimal('price', 15, 2)->default(150000);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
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

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('connection_disabled')->default(false);
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS Pusat',
            'is_holding' => true,
            'is_active' => true,
        ]);
    }

    public function test_sync_router_mirrors_active_isolir_existing_and_removes_orphan_backups(): void
    {
        $nas = Nas::create([
            'company_id' => 1,
            'nasname' => '10.9.0.10',
            'vpn_ip' => '10.9.0.10',
            'api_user' => 'VIZBILLAPI',
            'api_password' => 'secret123',
        ]);

        $router = Router::create([
            'company_id' => 1,
            'name' => 'MikroTik Pusat',
            'nas_id' => $nas->id,
            'api_port' => 8728,
            'local_backup_enabled' => false,
            'local_backup_mode' => 'standby',
        ]);

        $pkg = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Home 15M',
            'speed_mbps' => 15,
            'rate_limit' => '15M/15M',
            'access_mode' => 'pppoe',
            'price' => 150000,
        ]);

        $activeCust = Customer::create([
            'company_id' => 1,
            'package_id' => $pkg->id,
            'name' => 'Budi Aktif',
            'customer_code' => 'CUS-001',
            'status' => 'active',
            'service_status' => 'berbayar',
        ]);
        Ont::withoutEvents(fn () => Ont::create([
            'company_id' => 1,
            'customer_id' => $activeCust->id,
            'pppoe_user' => 'budi01',
            'pppoe_password' => 'passbudi',
        ]));

        $isolirCust = Customer::create([
            'company_id' => 1,
            'package_id' => $pkg->id,
            'name' => 'Sari Isolir',
            'customer_code' => 'CUS-002',
            'status' => 'suspended',
            'service_status' => 'berbayar',
        ]);
        Ont::withoutEvents(fn () => Ont::create([
            'company_id' => 1,
            'customer_id' => $isolirCust->id,
            'pppoe_user' => 'sari02',
            'pppoe_password' => 'passsari',
        ]));

        $clientMock = Mockery::mock(RouterOsApiClient::class);
        $clientMock->shouldReceive('connect')->once()->with('10.9.0.10', 8728, 'VIZBILLAPI', 'secret123', Mockery::any());
        $clientMock->shouldReceive('command')->with('/ppp/profile/print', Mockery::any())->andReturn([
            'rows' => [[
                '.id' => '*1',
                'name' => 'VIZBILLRADIUS',
                'local-address' => '10.10.0.1',
                'remote-address' => 'VIZBILLPOOL',
            ]],
        ]);
        $clientMock->shouldReceive('command')->once()->with('/ppp/profile/add', Mockery::on(function ($args) {
            return $args['name'] === 'VIZBILL-BK-15M-15M' && $args['rate-limit'] === '15M/15M';
        }))->andReturn(['rows' => [], 'done' => []]);

        // Existing router has: budi01 (non-backup legacy secret -> must update, NOT duplicate add),
        // orphan99 (old VIZBILL-BACKUP -> must remove), manual_office (unrelated -> leave untouched)
        $clientMock->shouldReceive('command')->with('/ppp/secret/print', Mockery::any())->andReturn([
            'rows' => [
                [
                    '.id' => '*10',
                    'name' => 'budi01',
                    'password' => 'oldpass',
                    'service' => 'pppoe',
                    'profile' => 'default',
                    'disabled' => 'false',
                    'comment' => 'legacy',
                ],
                [
                    '.id' => '*11',
                    'name' => 'orphan99',
                    'password' => 'xx',
                    'service' => 'pppoe',
                    'profile' => 'default',
                    'disabled' => 'yes',
                    'comment' => 'VIZBILL-BACKUP:AKTIF CID:999 | Orphan',
                ],
                [
                    '.id' => '*12',
                    'name' => 'manual_office',
                    'password' => 'office',
                    'service' => 'pppoe',
                    'profile' => 'default',
                    'disabled' => 'no',
                    'comment' => 'Kantor Pribadi',
                ],
            ],
        ]);

        // budi01 updated in standby (disabled=yes, VIZBILL-BACKUP:AKTIF)
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/set', Mockery::on(function ($args) {
            return $args['.id'] === '*10'
                && $args['password'] === 'passbudi'
                && $args['profile'] === 'VIZBILL-BK-15M-15M'
                && $args['disabled'] === 'yes'
                && str_starts_with($args['comment'], 'VIZBILL-BACKUP:AKTIF');
        }))->andReturn(['rows' => [], 'done' => []]);

        // sari02 added as disabled=yes with VIZBILL-BACKUP:ISOLIR
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/add', Mockery::on(function ($args) {
            return $args['name'] === 'sari02'
                && $args['disabled'] === 'yes'
                && str_starts_with($args['comment'], 'VIZBILL-BACKUP:ISOLIR');
        }))->andReturn(['rows' => [], 'done' => []]);

        // orphan99 removed, manual_office untouched
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/remove', ['.id' => '*11'])->andReturn(['rows' => [], 'done' => []]);
        $clientMock->shouldReceive('close')->once();

        $service = new PppSecretBackupService($clientMock);
        $result = $service->syncRouter($router);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['total']);
        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $result['isolated']);
        $this->assertSame(1, $result['cleaned']);

        $router->refresh();
        $this->assertTrue($router->local_backup_enabled);
        $this->assertSame('standby', $router->local_backup_mode);
        $this->assertSame(2, $router->local_backup_last_count);
    }

    public function test_emergency_failover_enables_only_active_and_restore_reconnects_local_sessions(): void
    {
        $nas = Nas::create([
            'company_id' => 1,
            'nasname' => '10.9.0.10',
            'vpn_ip' => '10.9.0.10',
            'api_user' => 'VIZBILLAPI',
            'api_password' => 'secret123',
        ]);

        $router = Router::create([
            'company_id' => 1,
            'name' => 'MikroTik Pusat',
            'nas_id' => $nas->id,
            'api_port' => 8728,
            'local_backup_enabled' => true,
            'local_backup_mode' => 'standby',
        ]);

        $activeCust = Customer::create(['company_id' => 1, 'name' => 'Budi', 'status' => 'active', 'service_status' => 'berbayar']);
        Ont::withoutEvents(fn () => Ont::create(['company_id' => 1, 'customer_id' => $activeCust->id, 'pppoe_user' => 'budi01', 'pppoe_password' => 'pass']));

        $isolirCust = Customer::create(['company_id' => 1, 'name' => 'Sari', 'status' => 'suspended', 'service_status' => 'berbayar']);
        Ont::withoutEvents(fn () => Ont::create(['company_id' => 1, 'customer_id' => $isolirCust->id, 'pppoe_user' => 'sari02', 'pppoe_password' => 'pass']));

        $clientMock = Mockery::mock(RouterOsApiClient::class);
        $clientMock->shouldReceive('connect')->times(3);
        $clientMock->shouldReceive('command')->with('/ppp/profile/print', Mockery::any())->andReturn(['rows' => [['name' => 'default']]]);

        // Call 1: emergency failover ON -> budi01 disabled=no, sari02 MUST stay disabled=yes
        $clientMock->shouldReceive('command')->with('/ppp/secret/print', ['.proplist' => '.id,name,password,service,profile,disabled,comment'])->andReturn(['rows' => []]);
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/add', Mockery::on(fn ($a) => $a['name'] === 'budi01' && $a['disabled'] === 'no'))->andReturn(['rows' => []]);
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/add', Mockery::on(fn ($a) => $a['name'] === 'sari02' && $a['disabled'] === 'yes'))->andReturn(['rows' => []]);

        // Call 2 (inside setFailoverMode(false)): syncRouter(false) sets both disabled=yes then disconnects non-RADIUS active sessions
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/add', Mockery::on(fn ($a) => $a['name'] === 'budi01' && $a['disabled'] === 'yes'))->andReturn(['rows' => []]);
        $clientMock->shouldReceive('command')->once()->with('/ppp/secret/add', Mockery::on(fn ($a) => $a['name'] === 'sari02' && $a['disabled'] === 'yes'))->andReturn(['rows' => []]);
        $clientMock->shouldReceive('command')->with('/ppp/secret/print', ['.proplist' => 'name,comment'])->andReturn([
            'rows' => [
                ['name' => 'budi01', 'comment' => 'VIZBILL-BACKUP:AKTIF CID:1 | Budi'],
            ],
        ]);
        $clientMock->shouldReceive('command')->with('/ppp/active/print', ['.proplist' => '.id,name,radius'])->andReturn([
            'rows' => [
                ['.id' => '*A1', 'name' => 'budi01', 'radius' => 'false'],
                ['.id' => '*A2', 'name' => 'other_rad', 'radius' => 'true'],
            ],
        ]);
        $clientMock->shouldReceive('command')->once()->with('/ppp/active/remove', ['.id' => '*A1'])->andReturn(['rows' => []]);
        $clientMock->shouldReceive('close')->times(3);

        $service = new PppSecretBackupService($clientMock);

        $failoverRes = $service->setFailoverMode($router, true);
        $this->assertSame('failover_active', $failoverRes['mode']);

        // Now restore back to RADIUS (note: mock already expects secret/print empty on syncRouter so just test restore active cleanup on second call)
        $restoreRes = $service->setFailoverMode($router, false);
        $this->assertSame('standby', $restoreRes['mode']);
        $this->assertSame(1, $restoreRes['reconnected']);
    }

    public function test_watchdog_script_and_router_endpoints_work_without_errors(): void
    {
        $script = PppSecretBackupService::buildRadiusWatchdogScript('139.190.109.74', '10.9.0.10');
        $this->assertStringContainsString('VIZBILL-BACKUP:AKTIF', $script);
        $this->assertStringContainsString('VIZBILL-BACKUP:ISOLIR', $script);
        $this->assertStringContainsString('src-address=10.9.0.10', $script);

        $nas = Nas::create([
            'company_id' => 1,
            'nasname' => '10.9.0.10',
            'vpn_ip' => '10.9.0.10',
            'api_user' => 'VIZBILLAPI',
            'api_password' => 'secret123',
        ]);
        $router = Router::create([
            'company_id' => 1,
            'name' => 'MikroTik Test',
            'nas_id' => $nas->id,
        ]);
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $clientMock = Mockery::mock(RouterOsApiClient::class);
        $clientMock->shouldReceive('connect')->once();
        $clientMock->shouldReceive('command')->with('/system/scheduler/print', Mockery::any())->andReturn(['rows' => []]);
        $clientMock->shouldReceive('command')->once()->with('/system/scheduler/add', Mockery::on(function ($a) {
            return $a['name'] === PppSecretBackupService::WATCHDOG_SCHEDULER_NAME && $a['interval'] === '30s';
        }))->andReturn(['rows' => []]);
        $clientMock->shouldReceive('close')->once();

        $this->app->instance(RouterOsApiClient::class, $clientMock);

        $this->actingAs($admin)
            ->withoutMiddleware([
                CheckPermission::class,
                EnsureCompanyModule::class,
                PermissionMiddleware::class,
                ValidateCsrfToken::class,
            ])
            ->withoutExceptionHandling()
            ->postJson("/routers/{$router->id}/install-watchdog")
            ->assertOk()
            ->assertJson(['success' => true]);
    }
}
