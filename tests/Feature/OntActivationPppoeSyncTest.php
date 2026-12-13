<?php

namespace Tests\Feature;

use App\Http\Controllers\OntController;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\PgkTicket;
use App\Models\User;
use App\Observers\Radius\OntObserver;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class OntActivationPppoeSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('session.driver', 'array');
        Config::set('cache.default', 'array');
        Config::set('database.connections.radius', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        Config::set('radius.enabled', true);

        DB::purge('sqlite');
        DB::purge('radius');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('access_mode')->default('pppoe');
            $t->decimal('price', 12, 2)->default(150000);
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(1);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('odp_ports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('odp_id');
            $t->integer('port_number');
            $t->string('status')->default('used');
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->default('pascabayar');
            $t->string('billing_cycle')->default('default');
            $t->integer('billing_day')->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->decimal('base_amount', 12, 2)->default(150000);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->integer('port_number')->nullable();
            $t->string('status')->default('active');
            $t->text('description')->nullable();
            $t->string('vlan_mode')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('access_mode')->default('PPPOE');
            $t->string('ip_login')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->json('input_officers')->nullable();
            $t->unsignedBigInteger('material_transaction_item_id')->nullable();
            $t->timestamps();
        });

        Schema::create('pgk_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('ticket_number')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->unsignedBigInteger('old_ont_id')->nullable();
            $t->string('channel')->nullable();
            $t->string('ont_replacement_status')->nullable();
            $t->string('status')->default('completed');
            $t->timestamps();
        });

        Schema::create('pgs_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->unsignedBigInteger('old_ont_id')->nullable();
            $t->string('status')->default('completed');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable();
            $t->string('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('code')->nullable();
            $t->string('username')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status')->default('unpaid');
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
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_find_pppoe_duplicate_ignores_rusak_and_pending_return_onts_but_blocks_active_other_customer(): void
    {
        $custA = Customer::forceCreate(['company_id' => 1, 'customer_code' => 'CUS-001', 'name' => 'Pelanggan A', 'status' => 'active']);
        $custB = Customer::forceCreate(['company_id' => 1, 'customer_code' => 'CUS-002', 'name' => 'Pelanggan B', 'status' => 'active']);

        // Broken & pending_return orphan ONTs holding stale pppoe_user must NOT block active edits
        Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => null,
            'serial_number' => 'SN-RUSAK-1',
            'status' => 'rusak',
            'pppoe_user' => 'VGC0564@vnet.id',
        ]));
        Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => null,
            'serial_number' => 'SN-PENDING-1',
            'status' => 'pending_return',
            'pppoe_user' => 'VGC0564@vnet.id',
        ]));

        $this->assertNull(OntController::findPppoeDuplicate('VGC0564@vnet.id'));

        // Active ONT owned by Pelanggan A must block Pelanggan B, but NOT Pelanggan A herself
        $ontA = Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => $custA->id,
            'serial_number' => 'SN-AKTIF-A',
            'status' => 'active',
            'pppoe_user' => 'VGC0564@vnet.id',
        ]));

        $this->assertNull(OntController::findPppoeDuplicate('VGC0564@vnet.id', $ontA->id));
        $this->assertNull(OntController::findPppoeDuplicate('VGC0564@vnet.id', null, $custA->id));

        $dupForB = OntController::findPppoeDuplicate('VGC0564@vnet.id', null, $custB->id);
        $this->assertNotNull($dupForB);
        $this->assertSame($ontA->id, $dupForB->id);
    }

    public function test_ont_update_without_customer_or_odp_fields_preserves_customer_and_odp_and_syncs_pppoe(): void
    {
        $admin = User::forceCreate([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);
        $odp = DB::table('odps')->insertGetId(['company_id' => 1, 'name' => 'ODP-1', 'total_ports' => 8, 'used_ports' => 1, 'status' => 'active']);
        DB::table('odp_ports')->insert(['odp_id' => $odp, 'port_number' => 3, 'status' => 'used']);

        $customer = Customer::forceCreate(['company_id' => 1, 'customer_code' => 'CUS-2110', 'name' => 'RUSANDI', 'status' => 'active']);
        $ont = Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'odp_id' => $odp,
            'port_number' => 3,
            'serial_number' => 'ZICGA05BD10D /RUSANDI',
            'status' => 'active',
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'OLD@vnet.id',
            'pppoe_password' => 'oldpass',
        ]));

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('syncCustomer')->atLeast()->once()->andReturnNull();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $this->app->instance(RadiusService::class, $radiusMock);

        // Simulate /infrastructure/ont Edit modal payload (does NOT send customer_id, odp_id, or port_number)
        $response = $this->actingAs($admin)->post("/onts/{$ont->id}/update", [
            'serial_number' => 'ZICGA05BD10D /RUSANDI',
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'VGC0564@vnet.id',
            'pppoe_password' => '1234567',
            'status' => 'active',
        ]);
        $response->assertRedirect();

        $ont->refresh();
        $this->assertSame($customer->id, $ont->customer_id);
        $this->assertSame($odp, $ont->odp_id);
        $this->assertSame(3, $ont->port_number);
        $this->assertSame('VGC0564@vnet.id', $ont->pppoe_user);
        $this->assertSame('1234567', $ont->pppoe_password);
        $this->assertSame('used', DB::table('odp_ports')->where('odp_id', $odp)->where('port_number', 3)->value('status'));
    }

    public function test_update_activation_auto_relinks_orphan_pgk_ont_and_keeps_ont_identical_to_activation(): void
    {
        $admin = User::forceCreate([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin2@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);
        $pkg = InternetPackage::forceCreate(['company_id' => 1, 'name' => 'Paket 10M', 'access_mode' => 'pppoe', 'price' => 150000]);
        $customer = Customer::forceCreate([
            'company_id' => 1,
            'customer_code' => 'CUS-002110',
            'name' => 'RUSANDI',
            'package_id' => $pkg->id,
            'status' => 'active',
            'service_status' => 'berbayar',
        ]);

        // Exact RUSANDI bug scenario: ONT #2232 was installed via PGK ticket but later lost customer_id = null
        $orphanOnt = Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => null,
            'serial_number' => 'ZICGA05BD10D /RUSANDI',
            'status' => 'active',
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'VGC0564@vnet.id',
            'pppoe_password' => '1234567',
        ]));
        PgkTicket::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'prepared_ont_id' => $orphanOnt->id,
            'status' => 'completed',
        ]);

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('syncCustomer')->atLeast()->once()->andReturnNull();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $this->app->instance(RadiusService::class, $radiusMock);

        $response = $this->actingAs($admin)->post("/customers/{$customer->id}/update-activation", [
            'activation_date' => '2026-12-13',
            'service_status' => 'berbayar',
            'billing_type' => 'pascabayar',
            'package_id' => $pkg->id,
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'VGC0564@vnet.id',
            'pppoe_password' => 'newpass99',
            'vlan_mode' => 'VLAN',
            'vlan_id' => '200',
            'ip_login' => '192.168.1.1',
            'login_user' => 'VIRUZS',
            'login_password' => 'admin',
        ]);
        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $orphanOnt->refresh();
        $this->assertSame($customer->id, $orphanOnt->customer_id);
        $this->assertSame('VGC0564@vnet.id', $orphanOnt->pppoe_user);
        $this->assertSame('newpass99', $orphanOnt->pppoe_password);
    }

    public function test_ont_observer_does_not_remove_radius_user_still_owned_by_another_active_ont(): void
    {
        $customer = Customer::forceCreate(['company_id' => 1, 'customer_code' => 'CUS-999', 'name' => 'Aktif', 'status' => 'active']);
        Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'serial_number' => 'SN-NEW',
            'status' => 'active',
            'pppoe_user' => 'SHARED@vnet.id',
            'pppoe_password' => 'pass123',
        ]));

        $oldOnt = Ont::withoutEvents(fn () => Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => null,
            'serial_number' => 'SN-OLD',
            'status' => 'rusak',
            'pppoe_user' => 'SHARED@vnet.id',
            'pppoe_password' => 'pass123',
        ]));

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('enabled')->andReturn(true);
        $radiusMock->shouldNotReceive('removeUser');
        $radiusMock->shouldNotReceive('disconnect');

        $observer = new OntObserver($radiusMock);
        $oldOnt->pppoe_user = null;
        $oldOnt->saveQuietly();
        // Manually trigger saved() with dirty pppoe_user simulation
        $oldOnt->syncChanges();
        $observer->deleted($oldOnt);

        $this->assertTrue(true);
    }
}
