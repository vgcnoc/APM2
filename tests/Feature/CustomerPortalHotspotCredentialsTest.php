<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Radius\RadCheck;
use App\Models\Radius\RadGroupCheck;
use App\Models\Radius\RadGroupReply;
use App\Models\Radius\RadReply;
use App\Models\Radius\RadUserGroup;
use App\Models\Router;
use App\Models\User;
use App\Models\Voucher;
use App\Services\RadiusService;
use App\Services\RouterOsApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CustomerPortalHotspotCredentialsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'radius.enabled' => true,
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('remember_token', 100)->nullable();
            $t->string('role')->default('customer');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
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

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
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

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Test Company');
            $t->json('settings')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->default(12);
            $t->integer('period_year')->default(2026);
            $t->integer('amount')->default(100000);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
            $t->string('payment_ref')->nullable();
            $t->text('payment_url')->nullable();
            $t->string('payment_channel')->nullable();
            $t->text('payment_gateway_payload')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('status')->default('verified');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('access_mode')->default('pppoe');
            $t->integer('speed_mbps')->default(10);
            $t->string('rate_limit')->nullable();
            $t->integer('shared_device')->default(2);
            $t->boolean('is_mikrotik_group_custom')->default(false);
            $t->string('mikrotik_group')->nullable();
            $t->boolean('is_mikrotik_address_list_custom')->default(false);
            $t->string('mikrotik_address_list')->nullable();
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        DB::table('areas')->insert(['id' => 10, 'company_id' => 1, 'name' => 'Area Test']);

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('ont_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('connection_disabled')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('status')->default('active');
            $t->string('access_mode')->default('PPPOE');
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('fee_admin', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->decimal('fee_partner', 12, 2)->default(0);
            $t->string('duration')->default('Mengikuti Pelanggan');
            $t->string('limit_rate')->default('5M/5M');
            $t->integer('shared_users')->default(1);
            $t->text('description')->nullable();
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('code')->nullable();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_free')->default(false);
            $t->string('payment_method')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action')->nullable();
            $t->string('model')->nullable();
            $t->unsignedBigInteger('model_id')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->text('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();
        });

        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('nas_id')->nullable();
            $t->string('name')->nullable();
            $t->integer('api_port')->default(8728);
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('secret')->default('testing123');
            $t->integer('coa_port')->default(3799);
            $t->string('vpn_ip')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
        });

        Schema::create('radcheck', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->string('op', 2)->default(':=');
            $t->string('value');
        });

        Schema::create('radreply', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->string('op', 2)->default(':=');
            $t->string('value');
        });

        Schema::create('radusergroup', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username');
            $t->string('groupname');
            $t->integer('priority')->default(1);
        });

        Schema::create('radgroupcheck', function (Blueprint $t) {
            $t->increments('id');
            $t->string('groupname');
            $t->string('attribute');
            $t->string('op', 2)->default(':=');
            $t->string('value');
        });

        Schema::create('radgroupreply', function (Blueprint $t) {
            $t->increments('id');
            $t->string('groupname');
            $t->string('attribute');
            $t->string('op', 2)->default(':=');
            $t->string('value');
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->increments('radacctid');
            $t->string('acctsessionid')->nullable();
            $t->string('acctuniqueid')->nullable();
            $t->string('username');
            $t->string('nasipaddress')->nullable();
            $t->string('framedipaddress')->nullable();
            $t->string('framedprotocol')->nullable();
            $t->string('callingstationid')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctupdatetime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
            $t->string('acctterminatecause')->nullable();
        });
    }

    private function makeCustomer(string $pkgMode, string $ontMode, string $userVal, string $passVal, array $custOverrides = [], array $ontOverrides = []): array
    {
        $user = User::forceCreate([
            'company_id' => 1,
            'name' => $custOverrides['name'] ?? 'Budi Member',
            'email' => $custOverrides['email'] ?? ('u' . uniqid() . '@test.local'),
            'password' => bcrypt('secret123'),
            'role' => 'customer',
        ]);

        $pkg = InternetPackage::forceCreate([
            'company_id' => 1,
            'name' => $pkgMode === 'hotspot' ? 'Paket Member 10M' : 'Paket PPPoE 20M',
            'access_mode' => $pkgMode,
            'speed_mbps' => 10,
            'shared_device' => 2,
        ]);

        $customer = Customer::forceCreate(array_merge([
            'company_id' => 1,
            'user_id' => $user->id,
            'customer_code' => 'CUS-' . random_int(10000, 99999),
            'name' => $user->name,
            'email' => $user->email,
            'package_id' => $pkg->id,
            'area_id' => 10,
            'status' => 'active',
            'service_status' => 'berbayar',
            'connection_disabled' => false,
        ], $custOverrides));

        $ont = Ont::withoutEvents(function () use ($customer, $ontMode, $userVal, $passVal, $ontOverrides) {
            return Ont::forceCreate(array_merge([
                'company_id' => 1,
                'customer_id' => $customer->id,
                'area_id' => 10,
                'serial_number' => 'SN-' . uniqid(),
                'status' => 'active',
                'access_mode' => $ontMode,
                'pppoe_user' => $userVal,
                'pppoe_password' => $passVal,
                'hotspot_user' => $userVal,
                'hotspot_password' => $passVal,
            ], $ontOverrides));
        });

        return [$user, $pkg, $customer, $ont];
    }

    public function test_hotspot_member_can_update_username_and_password_with_radius_sync_and_auto_kick(): void
    {
        [$user, $pkg, $customer, $ont] = $this->makeCustomer('hotspot', 'HOTSPOT/MEMBER', 'member_lama', 'passlama1');

        RadCheck::create(['username' => 'member_lama', 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'passlama1']);
        RadUserGroup::create(['username' => 'member_lama', 'groupname' => 'pkg_' . $pkg->id, 'priority' => 1]);

        $kickedArgs = null;
        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('forceDisconnectUsernames')
            ->once()
            ->andReturnUsing(function ($cust, $usernames, $removeCookies) use (&$kickedArgs) {
                $kickedArgs = [$cust->id, $usernames, $removeCookies];
                return ['kicked' => 1, 'coa_kicked' => 1, 'api_kicked' => 0, 'cookies_removed' => 1, 'radacct_closed' => 1];
            });
        $this->app->instance(RadiusService::class, $radiusMock);

        $response = $this->actingAs($user)->postJson('/my/hotspot-credentials', [
            'hotspot_user' => 'member_baru',
            'hotspot_password' => 'PassBaru#2026',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'username' => 'member_baru',
                'password' => 'PassBaru#2026',
            ]);

        $ont->refresh();
        $this->assertSame('member_baru', $ont->hotspot_user);
        $this->assertSame('member_baru', $ont->pppoe_user);
        $this->assertSame('PassBaru#2026', $ont->hotspot_password);
        $this->assertSame('PassBaru#2026', $ont->pppoe_password);

        // Old username removed, new username & password synced to package group
        $this->assertDatabaseMissing('radcheck', ['username' => 'member_lama']);
        $this->assertDatabaseHas('radcheck', [
            'username' => 'member_baru',
            'attribute' => 'Cleartext-Password',
            'value' => 'PassBaru#2026',
        ]);
        $this->assertDatabaseHas('radusergroup', [
            'username' => 'member_baru',
            'groupname' => 'pkg_' . $pkg->id,
        ]);

        // Auto-kick fired during request termination with both old and new usernames + cookie removal
        $this->assertNotNull($kickedArgs);
        $this->assertSame($customer->id, $kickedArgs[0]);
        $this->assertContains('member_lama', $kickedArgs[1]);
        $this->assertContains('member_baru', $kickedArgs[1]);
        $this->assertTrue($kickedArgs[2]);
    }

    public function test_changing_password_only_still_auto_kicks_active_session(): void
    {
        [$user, $pkg, $customer, $ont] = $this->makeCustomer('hotspot', 'HOTSPOT/MEMBER', 'member_tetap', 'oldpass99');

        $kickedUsernames = [];
        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('forceDisconnectUsernames')
            ->once()
            ->andReturnUsing(function ($cust, $usernames) use (&$kickedUsernames) {
                $kickedUsernames = $usernames;
                return ['kicked' => 1, 'coa_kicked' => 0, 'api_kicked' => 1, 'cookies_removed' => 1, 'radacct_closed' => 1];
            });
        $this->app->instance(RadiusService::class, $radiusMock);

        $response = $this->actingAs($user)->postJson('/my/hotspot-credentials', [
            'hotspot_user' => 'member_tetap',
            'hotspot_password' => 'newpass88',
        ]);

        $response->assertOk()->assertJson(['success' => true, 'password' => 'newpass88']);
        $this->assertDatabaseHas('radcheck', [
            'username' => 'member_tetap',
            'value' => 'newpass88',
        ]);
        $this->assertSame(['member_tetap'], $kickedUsernames);
    }

    public function test_pppoe_only_customer_without_free_hotspot_is_blocked(): void
    {
        [$user, , , $ont] = $this->makeCustomer(
            'pppoe',
            'PPPOE',
            'pppoe_user1',
            'pppoe_pass1',
            [],
            ['free_hotspot' => false, 'hotspot_user' => null, 'hotspot_password' => null]
        );

        $this->actingAs($user)
            ->getJson('/my/hotspot-credentials/check?username=baru1234')
            ->assertStatus(403);

        $this->actingAs($user)
            ->postJson('/my/hotspot-credentials', [
                'hotspot_user' => 'baru1234',
                'hotspot_password' => 'pass1234',
            ])
            ->assertStatus(403);

        $ont->refresh();
        $this->assertSame('pppoe_user1', $ont->pppoe_user);
        $this->assertSame('pppoe_pass1', $ont->pppoe_password);
    }

    public function test_pppoe_customer_with_free_hotspot_updates_only_hotspot_credentials_and_never_touches_or_kicks_pppoe(): void
    {
        [$user, $pkg, $customer, $ont] = $this->makeCustomer(
            'pppoe',
            'PPPOE',
            'pppoe_rumah01',
            'rahasia_pppoe',
            [],
            ['free_hotspot' => true, 'hotspot_user' => 'HS-LAMA01', 'hotspot_password' => 'OLDHS1']
        );

        RadCheck::create(['username' => 'pppoe_rumah01', 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'rahasia_pppoe']);
        RadUserGroup::create(['username' => 'pppoe_rumah01', 'groupname' => 'pkg_' . $pkg->id, 'priority' => 1]);
        RadCheck::create(['username' => 'HS-LAMA01', 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'OLDHS1']);

        $kickCapture = null;
        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('forceDisconnectUsernames')
            ->once()
            ->andReturnUsing(function ($cust, $usernames, $removeCookies, $includePpp) use (&$kickCapture) {
                $kickCapture = [$usernames, $removeCookies, $includePpp];
                return ['kicked' => 1, 'coa_kicked' => 1, 'api_kicked' => 0, 'cookies_removed' => 1, 'radacct_closed' => 1];
            });
        $this->app->instance(RadiusService::class, $radiusMock);

        // Tidak boleh memakai username yang sama dengan pppoe_user sendiri
        $this->actingAs($user)
            ->postJson('/my/hotspot-credentials', [
                'hotspot_user' => 'pppoe_rumah01',
                'hotspot_password' => 'NEWPASS99',
            ])
            ->assertStatus(422);

        // Ganti hotspot_user & hotspot_password -> sukses tanpa menyentuh PPPoE
        $this->actingAs($user)
            ->postJson('/my/hotspot-credentials', [
                'hotspot_user' => 'hs_budi_baru',
                'hotspot_password' => 'NewHs#2026',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'username' => 'hs_budi_baru',
                'password' => 'NewHs#2026',
            ]);

        $ont->refresh();
        // PPPoE user & password 100% TIDAK tersentuh!
        $this->assertSame('pppoe_rumah01', $ont->pppoe_user);
        $this->assertSame('rahasia_pppoe', $ont->pppoe_password);
        // Hotspot user & password terupdate!
        $this->assertSame('hs_budi_baru', $ont->hotspot_user);
        $this->assertSame('NewHs#2026', $ont->hotspot_password);

        // RADIUS PPPoE tetap utuh di grup paket, RADIUS hotspot lama dihapus & hotspot baru masuk grup vcp_
        $this->assertDatabaseHas('radcheck', ['username' => 'pppoe_rumah01', 'value' => 'rahasia_pppoe']);
        $this->assertDatabaseHas('radusergroup', ['username' => 'pppoe_rumah01', 'groupname' => 'pkg_' . $pkg->id]);
        $this->assertDatabaseMissing('radcheck', ['username' => 'HS-LAMA01']);
        $this->assertDatabaseHas('radcheck', ['username' => 'hs_budi_baru', 'value' => 'NewHs#2026']);
        $this->assertDatabaseHas('vouchers', [
            'customer_id' => $customer->id,
            'is_free' => true,
            'username' => 'hs_budi_baru',
            'password' => 'NewHs#2026',
            'is_active' => true,
        ]);

        // Auto-kick HANYA menargetkan username hotspot dan includePpp = false!
        $this->assertNotNull($kickCapture);
        $this->assertContains('HS-LAMA01', $kickCapture[0]);
        $this->assertContains('hs_budi_baru', $kickCapture[0]);
        $this->assertNotContains('pppoe_rumah01', $kickCapture[0]);
        $this->assertTrue($kickCapture[1]);
        $this->assertFalse($kickCapture[2]);
    }

    public function test_suspended_free_hotspot_customer_cannot_bypass_isolir_when_changing_hotspot_credentials(): void
    {
        [$user, , $customer, $ont] = $this->makeCustomer(
            'pppoe',
            'PPPOE',
            'pppoe_isolir01',
            'pass_pppoe',
            ['status' => 'suspended', 'service_status' => 'isolir'],
            ['free_hotspot' => true, 'hotspot_user' => 'HS-ISO01', 'hotspot_password' => 'OLD123']
        );

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('forceDisconnectUsernames')->once()->andReturn(['kicked' => 0, 'coa_kicked' => 0, 'api_kicked' => 0, 'cookies_removed' => 0, 'radacct_closed' => 0]);
        $this->app->instance(RadiusService::class, $radiusMock);

        $this->actingAs($user)
            ->postJson('/my/hotspot-credentials', [
                'hotspot_user' => 'HS-ISO02',
                'hotspot_password' => 'NEW456',
            ])
            ->assertOk();

        $ont->refresh();
        $this->assertSame('pppoe_isolir01', $ont->pppoe_user);
        $this->assertSame('pass_pppoe', $ont->pppoe_password);
        $this->assertSame('HS-ISO02', $ont->hotspot_user);
        $this->assertSame('NEW456', $ont->hotspot_password);

        // Hotspot gratis tetap tidak aktif di radcheck saat isolir!
        $this->assertDatabaseMissing('radcheck', ['username' => 'HS-ISO02']);
        $this->assertDatabaseHas('radusergroup', [
            'username' => 'pppoe_isolir01',
            'groupname' => config('radius.isolir.group', 'isolir'),
        ]);
    }

    public function test_duplicate_username_rejected_without_leaking_other_customer_identity(): void
    {
        [$user, , , ] = $this->makeCustomer('hotspot', 'HOTSPOT/MEMBER', 'member_satu', 'pass1111');
        $this->makeCustomer('hotspot', 'HOTSPOT/MEMBER', 'taken_user', 'pass2222', [
            'name' => 'Rahasia Pelanggan Lain',
            'customer_code' => 'CUS-SECRET99',
        ]);

        Voucher::forceCreate([
            'company_id' => 1,
            'code' => 'VOUCHER999',
            'username' => 'VOUCHER999',
            'password' => 'VOUCHER999',
            'status' => 'available',
            'is_active' => true,
        ]);

        // Check endpoint rejects duplicate ONT user without leaking name/code
        $checkRes = $this->actingAs($user)->getJson('/my/hotspot-credentials/check?username=TAKEN_USER');
        $checkRes->assertOk()->assertJson(['available' => false]);
        $this->assertStringNotContainsString('Rahasia Pelanggan Lain', $checkRes->json('message'));
        $this->assertStringNotContainsString('CUS-SECRET99', $checkRes->json('message'));

        // Update endpoint rejects duplicate ONT user
        $updateRes = $this->actingAs($user)->postJson('/my/hotspot-credentials', [
            'hotspot_user' => 'TAKEN_USER',
            'hotspot_password' => 'passbaru1',
        ]);
        $updateRes->assertStatus(422);
        $this->assertStringNotContainsString('Rahasia Pelanggan Lain', $updateRes->json('message'));

        // Rejects collision with voucher
        $this->actingAs($user)->postJson('/my/hotspot-credentials', [
            'hotspot_user' => 'voucher999',
            'hotspot_password' => 'passbaru1',
        ])->assertStatus(422);
    }

    public function test_suspended_customer_stays_in_isolir_group_after_changing_credentials(): void
    {
        [$user, $pkg, $customer, ] = $this->makeCustomer(
            'hotspot',
            'HOTSPOT/MEMBER',
            'isolir_old',
            'pass1111',
            ['status' => 'suspended', 'service_status' => 'isolir']
        );

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('forceDisconnectUsernames')->once()->andReturn(['kicked' => 0, 'coa_kicked' => 0, 'api_kicked' => 0, 'cookies_removed' => 0, 'radacct_closed' => 0]);
        $this->app->instance(RadiusService::class, $radiusMock);

        $this->actingAs($user)->postJson('/my/hotspot-credentials', [
            'hotspot_user' => 'isolir_new',
            'hotspot_password' => 'pass2222',
        ])->assertOk();

        $this->assertDatabaseHas('radusergroup', [
            'username' => 'isolir_new',
            'groupname' => config('radius.isolir.group', 'isolir'),
        ]);
    }

    public function test_connection_disabled_customer_cannot_update_credentials(): void
    {
        [$user, , , ] = $this->makeCustomer(
            'hotspot',
            'HOTSPOT/MEMBER',
            'disabled_user',
            'pass1111',
            ['connection_disabled' => true]
        );

        $this->actingAs($user)->postJson('/my/hotspot-credentials', [
            'hotspot_user' => 'disabled_new',
            'hotspot_password' => 'pass2222',
        ])->assertStatus(403);
    }

    public function test_force_disconnect_usernames_removes_hotspot_cookies_active_sessions_and_closes_radacct(): void
    {
        [, , $customer, ] = $this->makeCustomer('hotspot', 'HOTSPOT/MEMBER', 'kick_me', 'pass1111');

        $nas = Nas::forceCreate([
            'company_id' => 1,
            'nasname' => '10.10.10.1',
            'shortname' => 'MikroTik-Test',
            'secret' => 'sec123',
            'coa_port' => 3799,
            'vpn_ip' => '10.10.10.1',
            'api_user' => 'admin',
            'api_password' => 'apipass',
        ]);

        Router::forceCreate([
            'company_id' => 1,
            'area_id' => 10,
            'nas_id' => $nas->id,
            'name' => 'Router Area 10',
            'api_port' => 8728,
        ]);

        RadAcct::forceCreate([
            'acctsessionid' => 'sess-1',
            'acctuniqueid' => 'uniq-1',
            'username' => 'kick_me',
            'nasipaddress' => '10.10.10.1',
            'framedipaddress' => '172.16.0.10',
            'callingstationid' => 'AA:BB:CC:DD:EE:FF',
            'acctstarttime' => now()->subMinutes(10),
            'acctupdatetime' => now(),
            'acctstoptime' => null,
        ]);

        $commandsRun = [];
        $fakeApi = Mockery::mock(RouterOsApiClient::class);
        $fakeApi->shouldReceive('connect')->once()->with('10.10.10.1', 8728, 'admin', 'apipass', Mockery::any());
        $fakeApi->shouldReceive('command')->andReturnUsing(function (string $cmd, array $params = []) use (&$commandsRun) {
            $commandsRun[] = [$cmd, $params];
            if ($cmd === '/ip/hotspot/cookie/print') {
                return ['rows' => [
                    ['.id' => '*C1', 'user' => 'kick_me'],
                    ['.id' => '*C2', 'user' => 'other_user'],
                ]];
            }
            if ($cmd === '/ip/hotspot/active/print') {
                return ['rows' => [
                    ['.id' => '*H1', 'user' => 'KICK_ME'],
                    ['.id' => '*H2', 'user' => 'kick_me'],
                    ['.id' => '*H3', 'user' => 'other_user'],
                ]];
            }
            if ($cmd === '/ppp/active/print') {
                return ['rows' => []];
            }
            return ['rows' => []];
        });
        $fakeApi->shouldReceive('close')->once();
        $this->app->instance(RouterOsApiClient::class, $fakeApi);

        $radius = Mockery::mock(RadiusService::class)->makePartial();
        $radius->shouldReceive('disconnectSession')->andReturn(false);
        $radius->shouldReceive('sendDisconnectToNas')->andReturn(false);

        $summary = $radius->forceDisconnectUsernames($customer, ['kick_me'], true, false);

        $this->assertSame(1, $summary['cookies_removed']);
        $this->assertSame(2, $summary['api_kicked']);
        $this->assertSame(1, $summary['radacct_closed']);
        $this->assertSame(2, $summary['kicked']);

        // Ensure /ppp/active/print was NEVER called when includePpp = false
        $pppCalled = array_filter($commandsRun, fn ($c) => str_starts_with($c[0], '/ppp/'));
        $this->assertEmpty($pppCalled);

        // Ensure cookie was removed BEFORE active sessions
        $cookieIdx = array_search(['/ip/hotspot/cookie/remove', ['.id' => '*C1']], $commandsRun, true);
        $activeIdx1 = array_search(['/ip/hotspot/active/remove', ['.id' => '*H1']], $commandsRun, true);
        $activeIdx2 = array_search(['/ip/hotspot/active/remove', ['.id' => '*H2']], $commandsRun, true);
        $this->assertNotFalse($cookieIdx);
        $this->assertNotFalse($activeIdx1);
        $this->assertNotFalse($activeIdx2);
        $this->assertLessThan($activeIdx1, $cookieIdx);

        // RadAcct online session is now closed
        $this->assertSame(0, RadAcct::online()->where('username', 'kick_me')->count());
    }

    public function test_force_disconnect_purges_cookies_by_mac_and_user_before_active_removes_host_skips_bypassed_and_sweeps_post_kick(): void
    {
        [, , $customer] = $this->makeCustomer(
            'pppoe',
            'PPPOE',
            '0318@vnet.id',
            'pass123',
            ['name' => 'TETI SURYATI'],
            ['free_hotspot' => true, 'hotspot_user' => 'TETI04', 'hotspot_password' => 'TETI04']
        );

        $nas = Nas::forceCreate([
            'company_id' => 1,
            'nasname' => '10.9.0.10',
            'shortname' => 'BC1 VIRUZS',
            'secret' => 'testing123',
            'coa_port' => 3799,
            'vpn_ip' => '10.9.0.10',
            'api_user' => 'admin',
            'api_password' => 'apipass',
        ]);

        Router::forceCreate([
            'company_id' => 1,
            'area_id' => 10,
            'nas_id' => $nas->id,
            'name' => 'BC1 VIRUZS',
            'api_port' => 8777,
        ]);

        RadAcct::forceCreate([
            'acctsessionid' => 'sess-teti',
            'acctuniqueid' => 'uniq-teti',
            'username' => 'TETI04',
            'nasipaddress' => '10.9.0.10',
            'framedipaddress' => '10.10.0.140',
            'callingstationid' => '28:D2:5A:4E:E8:7D',
            'acctstarttime' => now()->subMinutes(5),
            'acctupdatetime' => now(),
            'acctstoptime' => null,
        ]);

        $events = [];
        $activeRemoved = false;
        $fakeApi = Mockery::mock(RouterOsApiClient::class);
        $fakeApi->shouldReceive('connect')->once()->with('10.9.0.10', 8777, 'admin', 'apipass', Mockery::any());
        $fakeApi->shouldReceive('command')->andReturnUsing(function (string $cmd, array $params = []) use (&$events, &$activeRemoved) {
            $events[] = [$cmd, $params];

            if ($cmd === '/ip/hotspot/active/print') {
                // Initial scan returns active session; post-kick recheck returns empty
                if (!isset($params['?user'])) {
                    return ['rows' => [
                        ['.id' => '*A1', 'user' => 'TETI04', 'address' => '10.10.0.140', 'mac-address' => '28:D2:5A:4E:E8:7D'],
                    ]];
                }
                return ['rows' => []];
            }

            if ($cmd === '/ip/hotspot/cookie/print') {
                // Must NEVER run unfiltered full cookie print (5,000+ rows timeout!)
                $this->assertTrue(isset($params['?user']) || isset($params['?mac-address']), 'Cookie query must be filtered by ?user or ?mac-address');

                if (($params['?user'] ?? null) === 'TETI04') {
                    // Simulate a brand new cookie recreated after active removal to verify post-kick sweep catches it
                    if ($activeRemoved) {
                        return ['rows' => [
                            ['.id' => '*C_RACE', 'user' => 'TETI04', 'mac-address' => '28:D2:5A:4E:E8:7D'],
                        ]];
                    }
                    return ['rows' => [
                        ['.id' => '*C_HTTP', 'user' => 'TETI04', 'mac-address' => '28:D2:5A:4E:E8:7D'],
                        ['.id' => '*C_MAC', 'user' => 'TETI04', 'mac-address' => '28:D2:5A:4E:E8:7D'],
                    ]];
                }
                if (($params['?mac-address'] ?? null) === '28:D2:5A:4E:E8:7D') {
                    // Stale cookie from old username (TETI15) on the SAME phone MAC must also be removed!
                    return ['rows' => [
                        ['.id' => '*C_OLD_USER', 'user' => 'TETI15', 'mac-address' => '28:D2:5A:4E:E8:7D'],
                    ]];
                }
                return ['rows' => []];
            }

            if ($cmd === '/ip/hotspot/active/remove' && ($params['.id'] ?? null) === '*A1') {
                $activeRemoved = true;
            }

            if ($cmd === '/ip/hotspot/host/print') {
                return ['rows' => [
                    ['.id' => '*HOST1', 'mac-address' => '28:D2:5A:4E:E8:7D', 'address' => '192.168.1.111', 'to-address' => '10.10.0.140', 'bypassed' => 'false'],
                    ['.id' => '*HOST_BYPASS', 'mac-address' => '28:D2:5A:4E:E8:7D', 'address' => '10.10.0.1', 'to-address' => '10.10.0.1', 'bypassed' => 'true'],
                ]];
            }

            return ['rows' => []];
        });
        $fakeApi->shouldReceive('close')->once();
        $this->app->instance(RouterOsApiClient::class, $fakeApi);

        // CoA must NOT be called redundantly when RouterOS API already kicked the session cleanly!
        $radius = Mockery::mock(RadiusService::class)->makePartial();
        $radius->shouldNotReceive('disconnectSession');
        $radius->shouldNotReceive('sendDisconnectToNas');

        $summary = $radius->forceDisconnectUsernames($customer, ['TETI04'], true, false, 'Admin-Reset');

        $this->assertSame(4, $summary['cookies_removed']); // *C_HTTP + *C_MAC + *C_OLD_USER + *C_RACE
        $this->assertSame(1, $summary['api_kicked']);
        $this->assertSame(1, $summary['hosts_removed']); // *HOST1 removed, *HOST_BYPASS untouched!
        $this->assertSame(0, $summary['coa_kicked']);
        $this->assertSame(1, $summary['radacct_closed']);

        $httpCookieIdx = array_search(['/ip/hotspot/cookie/remove', ['.id' => '*C_HTTP']], $events, true);
        $oldUserCookieIdx = array_search(['/ip/hotspot/cookie/remove', ['.id' => '*C_OLD_USER']], $events, true);
        $activeIdx = array_search(['/ip/hotspot/active/remove', ['.id' => '*A1']], $events, true);
        $hostIdx = array_search(['/ip/hotspot/host/remove', ['.id' => '*HOST1']], $events, true);
        $raceCookieIdx = array_search(['/ip/hotspot/cookie/remove', ['.id' => '*C_RACE']], $events, true);

        $this->assertNotFalse($httpCookieIdx);
        $this->assertNotFalse($oldUserCookieIdx);
        $this->assertNotFalse($activeIdx);
        $this->assertNotFalse($hostIdx);
        $this->assertNotFalse($raceCookieIdx);

        // Strict anti-race ordering: cookies -> active -> host -> post-kick cookie sweep
        $this->assertLessThan($activeIdx, $httpCookieIdx);
        $this->assertLessThan($activeIdx, $oldUserCookieIdx);
        $this->assertLessThan($hostIdx, $activeIdx);
        $this->assertLessThan($raceCookieIdx, $hostIdx);

        // Bypassed host must NEVER be removed
        $this->assertFalse(array_search(['/ip/hotspot/host/remove', ['.id' => '*HOST_BYPASS']], $events, true));
    }

    public function test_purge_hotspot_state_single_device_only_removes_target_mac_cookie_active_and_host(): void
    {
        $removed = [];
        $fakeApi = Mockery::mock(RouterOsApiClient::class);
        $fakeApi->shouldReceive('command')->andReturnUsing(function (string $cmd, array $params = []) use (&$removed) {
            if ($cmd === '/ip/hotspot/active/print') {
                return ['rows' => [
                    ['.id' => '*DEV1', 'user' => 'MULTI', 'address' => '10.20.0.10', 'mac-address' => 'AA:AA:AA:AA:AA:01'],
                    ['.id' => '*DEV2', 'user' => 'MULTI', 'address' => '10.20.0.20', 'mac-address' => 'BB:BB:BB:BB:BB:02'],
                ]];
            }
            if ($cmd === '/ip/hotspot/cookie/print') {
                // Single-device mode must NOT query cookies by ?user= (which could delete DEV2's cookies!)
                $this->assertArrayNotHasKey('?user', $params);
                return ['rows' => [
                    ['.id' => '*CK1', 'user' => 'MULTI', 'mac-address' => 'AA:AA:AA:AA:AA:01'],
                    ['.id' => '*CK2', 'user' => 'MULTI', 'mac-address' => 'BB:BB:BB:BB:BB:02'],
                ]];
            }
            if ($cmd === '/ip/hotspot/host/print') {
                return ['rows' => [
                    ['.id' => '*HS1', 'mac-address' => 'AA:AA:AA:AA:AA:01', 'to-address' => '10.20.0.10', 'bypassed' => 'false'],
                    ['.id' => '*HS2', 'mac-address' => 'BB:BB:BB:BB:BB:02', 'to-address' => '10.20.0.20', 'bypassed' => 'false'],
                ]];
            }
            if (str_ends_with($cmd, '/remove')) {
                $removed[] = $cmd . ':' . ($params['.id'] ?? '');
            }
            return ['rows' => []];
        });

        $radius = new RadiusService();
        $res = $radius->purgeHotspotStateOnClient(
            $fakeApi,
            ['MULTI'],
            ['aa-aa-aa-aa-aa-01'],
            ['10.20.0.10'],
            true,
            true
        );

        $this->assertSame(1, $res['cookies_removed']);
        $this->assertSame(1, $res['api_kicked']);
        $this->assertSame(1, $res['hosts_removed']);
        $this->assertSame([
            '/ip/hotspot/cookie/remove:*CK1',
            '/ip/hotspot/active/remove:*DEV1',
            '/ip/hotspot/host/remove:*HS1',
        ], $removed);
    }

    public function test_portal_user_can_change_own_login_password_safely(): void
    {
        [$user] = $this->makeCustomer('hotspot', 'HOTSPOT/MEMBER', 'u_pass_test', 'hs1234');

        // Guest ditolak
        $this->postJson('/profile/password', [
            'current_password' => 'secret123',
            'password' => 'BaruAman2026!',
            'password_confirmation' => 'BaruAman2026!',
        ])->assertStatus(401);

        // Password lama salah ditolak
        $this->actingAs($user)->postJson('/profile/password', [
            'current_password' => 'salah999',
            'password' => 'BaruAman2026!',
            'password_confirmation' => 'BaruAman2026!',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        // Password baru sama dengan lama ditolak
        $this->actingAs($user)->postJson('/profile/password', [
            'current_password' => 'secret123',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Konfirmasi tidak cocok ditolak
        $this->actingAs($user)->postJson('/profile/password', [
            'current_password' => 'secret123',
            'password' => 'BaruAman2026!',
            'password_confirmation' => 'Beda123456',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Sukses ganti password & verifikasi tidak double-hash
        $this->actingAs($user)->postJson('/profile/password', [
            'current_password' => 'secret123',
            'password' => 'BaruAman2026!',
            'password_confirmation' => 'BaruAman2026!',
        ])->assertOk()->assertJson(['success' => true]);

        $user->refresh();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('BaruAman2026!', $user->password));
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('secret123', $user->password));
    }

    public function test_payment_gateway_blocks_other_customer_invoice_idor_and_allows_own_invoice(): void
    {
        [$userA, , $custA] = $this->makeCustomer('pppoe', 'PPPOE', 'pp_a', 'pass_a');
        [, , $custB] = $this->makeCustomer('pppoe', 'PPPOE', 'pp_b', 'pass_b');

        $invA = \App\Models\Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $custA->id,
            'invoice_number' => 'INV-202612-0001',
            'amount' => 99900,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12',
            'status' => 'unpaid',
        ]);

        $invB = \App\Models\Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $custB->id,
            'invoice_number' => 'INV-202612-0002',
            'amount' => 150000,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12',
            'status' => 'unpaid',
        ]);

        // Customer A tidak boleh mengakses invoice Customer B (IDOR blocked 403)
        $this->actingAs($userA)->get('/payment-gateway/pay/' . $invB->id)->assertStatus(403);
        $this->actingAs($userA)->postJson('/payment-gateway/checkout', [
            'invoice_id' => $invB->id,
            'channel' => 'BNIVA',
        ])->assertStatus(403);
        $this->actingAs($userA)->postJson('/payment-gateway/check-status/' . $invB->id)->assertStatus(403);

        // Customer A boleh mengakses invoice miliknya sendiri
        $this->actingAs($userA)->postJson('/payment-gateway/check-status/' . $invA->id)->assertOk();
    }
}
