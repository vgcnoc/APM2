<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Radius\RadCheck;
use App\Models\Radius\RadGroupCheck;
use App\Models\Radius\RadGroupReply;
use App\Models\Radius\RadUserGroup;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FreeHotspotCustomerTest extends TestCase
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

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('access_mode')->default('pppoe');
            $t->integer('speed_mbps')->default(20);
            $t->string('rate_limit')->nullable();
            $t->integer('shared_device')->default(1);
            $t->boolean('is_mikrotik_group_custom')->default(false);
            $t->string('mikrotik_group')->nullable();
            $t->boolean('is_mikrotik_address_list_custom')->default(false);
            $t->string('mikrotik_address_list')->nullable();
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('ont_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('connection_disabled')->default(false);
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

        Schema::create('radcheck', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->char('op', 2)->default(':=');
            $t->string('value');
        });
        Schema::create('radreply', function (Blueprint $t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->char('op', 2)->default('=');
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
            $t->char('op', 2)->default(':=');
            $t->string('value');
        });
        Schema::create('radgroupreply', function (Blueprint $t) {
            $t->increments('id');
            $t->string('groupname');
            $t->string('attribute');
            $t->char('op', 2)->default('=');
            $t->string('value');
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->increments('radacctid');
            $t->string('username')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->string('framedprotocol')->nullable();
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
        });
        Schema::create('nas', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nasname')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->string('secret')->nullable();
            $t->unsignedInteger('coa_port')->default(3799);
        });
    }

    private function makePppoeCustomer(array $ontOverrides = [], array $custOverrides = []): Customer
    {
        $pkg = InternetPackage::first() ?? InternetPackage::create([
            'name' => 'INTERNET HEBAT 20 MBPS',
            'access_mode' => 'pppoe',
            'speed_mbps' => 20,
            'rate_limit' => '20M/20M',
            'shared_device' => 1,
        ]);

        $customer = Customer::withoutEvents(fn () => Customer::create(array_merge([
            'customer_code' => 'CUS-002537',
            'name' => 'Sulvi Ramdani',
            'package_id' => $pkg->id,
            'status' => 'active',
            'service_status' => 'berbayar',
        ], $custOverrides)));

        $ont = Ont::withoutEvents(fn () => Ont::create(array_merge([
            'customer_id' => $customer->id,
            'serial_number' => 'SN-' . $customer->id,
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'V2039@vnet.id',
            'pppoe_password' => '12345678',
            'free_hotspot' => true,
            'hotspot_user' => 'V2039@vnet.id',
            'hotspot_password' => '12345678',
        ], $ontOverrides)));

        $customer->setRelation('ont', $ont);
        $customer->setRelation('package', $pkg);

        return $customer;
    }

    public function test_conflicting_free_hotspot_never_overwrites_pppoe_package_group(): void
    {
        $customer = $this->makePppoeCustomer();
        $radius = app(RadiusService::class);
        $radius->syncCustomer($customer);

        $group = RadUserGroup::where('username', 'V2039@vnet.id')->value('groupname');
        $this->assertSame('pkg_' . $customer->package_id, $group);
    }

    public function test_repair_separates_conflict_restores_pppoe_and_activates_unique_hotspot(): void
    {
        $customer = $this->makePppoeCustomer();
        $radius = app(RadiusService::class);

        // Simulasikan kondisi bug lama: PPPoE sempat tertimpa vcp_2
        $freeProfile = $radius->ensureCustomerFreeProfile();
        $radius->upsertUser('V2039@vnet.id', '12345678', 'vcp_' . $freeProfile->id);

        $summary = $radius->repairAndSyncFreeHotspots(true, false);

        $this->assertSame(1, $summary['repaired_conflicts']);
        $this->assertSame(1, $summary['synced_active']);
        $this->assertSame(0, $summary['errors']);

        $ont = $customer->ont->fresh();
        $this->assertMatchesRegularExpression('/^HS-[A-Z0-9]{6}$/', $ont->hotspot_user);
        $this->assertNotSame($ont->hotspot_user, $ont->hotspot_password);
        $this->assertNotSame('V2039@vnet.id', $ont->hotspot_user);

        // PPPoE dikembalikan ke paket aslinya (20 Mbps), bukan vcp_!
        $this->assertSame('pkg_' . $customer->package_id, RadUserGroup::where('username', 'V2039@vnet.id')->value('groupname'));

        // Hotspot gratis aktif di VizBillRadius pada grup vcp_{freeProfile->id} (5M/5M, 1 device)
        $this->assertSame($ont->hotspot_password, RadCheck::where('username', $ont->hotspot_user)->where('attribute', 'Cleartext-Password')->value('value'));
        $this->assertSame('vcp_' . $freeProfile->id, RadUserGroup::where('username', $ont->hotspot_user)->value('groupname'));
        $this->assertSame('1', RadGroupCheck::where('groupname', 'vcp_' . $freeProfile->id)->where('attribute', 'Simultaneous-Use')->value('value'));
        $this->assertSame('1', RadGroupReply::where('groupname', 'vcp_' . $freeProfile->id)->where('attribute', 'Port-Limit')->value('value'));
        $this->assertSame('5M/5M', RadGroupReply::where('groupname', 'vcp_' . $freeProfile->id)->where('attribute', 'Mikrotik-Rate-Limit')->value('value'));
    }

    public function test_repair_generates_unique_account_when_free_hotspot_username_is_empty(): void
    {
        $customer = $this->makePppoeCustomer(
            ['pppoe_user' => 'pelanggan1@vnet.id', 'hotspot_user' => null, 'hotspot_password' => null],
            ['customer_code' => 'CUS-001055', 'name' => 'Pelanggan Kosong']
        );

        $radius = app(RadiusService::class);
        $summary = $radius->repairAndSyncFreeHotspots(true, false);

        $this->assertSame(1, $summary['generated_missing']);
        $ont = $customer->ont->fresh();
        $this->assertMatchesRegularExpression('/^HS-[A-Z0-9]{6}$/', $ont->hotspot_user);
        $this->assertNotSame($ont->hotspot_user, $ont->hotspot_password);
        $this->assertTrue(RadCheck::where('username', $ont->hotspot_user)->exists());
    }

    public function test_isolated_customer_has_free_hotspot_disabled_and_restored_when_paid(): void
    {
        $customer = $this->makePppoeCustomer([
            'pppoe_user' => 'budi@vnet.id',
            'hotspot_user' => 'HS9001',
            'hotspot_password' => 'HS9001',
        ]);
        $radius = app(RadiusService::class);

        // Aktif -> hotspot gratis ada
        $radius->syncCustomer($customer);
        $this->assertTrue(RadCheck::where('username', 'HS9001')->exists());

        // Isolir (status masih active, service_status = isolir) -> hotspot gratis HARUS dicabut!
        $customer->service_status = 'isolir';
        $radius->syncCustomer($customer);
        $this->assertFalse(RadCheck::where('username', 'HS9001')->exists());
        $this->assertSame('isolir', RadUserGroup::where('username', 'budi@vnet.id')->value('groupname'));

        // Lunas kembali -> hotspot gratis aktif lagi otomatis
        $customer->service_status = 'berbayar';
        $radius->syncCustomer($customer);
        $this->assertTrue(RadCheck::where('username', 'HS9001')->exists());
        $this->assertSame('pkg_' . $customer->package_id, RadUserGroup::where('username', 'budi@vnet.id')->value('groupname'));
    }

    public function test_deleting_conflicted_voucher_never_deletes_customer_pppoe_in_radius(): void
    {
        $customer = $this->makePppoeCustomer();
        $radius = app(RadiusService::class);
        $radius->syncCustomer($customer);

        $profile = $radius->ensureCustomerFreeProfile();
        $staleVoucher = Voucher::withoutEvents(fn () => Voucher::create([
            'voucher_profile_id' => $profile->id,
            'customer_id' => $customer->id,
            'code' => 'V2039@vnet.id',
            'username' => 'V2039@vnet.id',
            'password' => '12345678',
            'status' => 'used',
            'is_active' => true,
            'is_free' => true,
        ]));

        // Hapus voucher melalui observer -> PPPoE di radcheck HARUS tetap utuh!
        $staleVoucher->delete();
        $this->assertTrue(RadCheck::where('username', 'V2039@vnet.id')->exists());
        $this->assertSame('pkg_' . $customer->package_id, RadUserGroup::where('username', 'V2039@vnet.id')->value('groupname'));
    }

    public function test_unchecking_free_hotspot_never_deletes_pppoe_even_if_same_username(): void
    {
        $customer = $this->makePppoeCustomer(['free_hotspot' => false]);
        $radius = app(RadiusService::class);
        $radius->syncCustomer($customer);

        $this->assertTrue(RadCheck::where('username', 'V2039@vnet.id')->exists());
        $this->assertSame('pkg_' . $customer->package_id, RadUserGroup::where('username', 'V2039@vnet.id')->value('groupname'));
    }

    public function test_invalid_activation_date_year_falls_back_safely_for_voucher_used_at(): void
    {
        $customer = $this->makePppoeCustomer(
            ['pppoe_user' => 'cust839@vnet.id', 'hotspot_user' => 'HS1796', 'hotspot_password' => 'HS1796'],
            ['customer_code' => 'CUS-001796', 'activation_date' => '0025-12-07']
        );
        $radius = app(RadiusService::class);
        $radius->syncCustomer($customer);

        $voucher = Voucher::where('customer_id', $customer->id)->where('is_free', true)->first();
        $this->assertNotNull($voucher);
        $this->assertGreaterThanOrEqual(2020, $voucher->used_at->year);
    }

    public function test_manual_hotspot_user_rejects_duplicate_from_other_customer_and_own_pppoe(): void
    {
        $custA = $this->makePppoeCustomer(
            ['pppoe_user' => 'alice@vnet.id', 'hotspot_user' => 'ALICEWIFI', 'hotspot_password' => 'PASS123'],
            ['customer_code' => 'CUS-000101', 'name' => 'Alice']
        );
        $custB = $this->makePppoeCustomer(
            ['pppoe_user' => 'bob@vnet.id', 'hotspot_user' => 'BOBWIFI', 'hotspot_password' => 'PASS456'],
            ['customer_code' => 'CUS-000102', 'name' => 'Bob']
        );

        // 1. Tolak jika sama dengan PPPoE sendiri (case-insensitive)
        $this->assertNotNull(\App\Http\Controllers\OntController::findHotspotUserConflict('BOB@vnet.id', $custB->ont->id, $custB->id, 'bob@vnet.id'));

        // 2. Tolak jika sama dengan hotspot_user pelanggan lain (case-insensitive)
        $this->assertNotNull(\App\Http\Controllers\OntController::findHotspotUserConflict('alicewifi', $custB->ont->id, $custB->id, 'bob@vnet.id'));

        // 3. Tolak jika sama dengan pppoe_user pelanggan lain
        $this->assertNotNull(\App\Http\Controllers\OntController::findHotspotUserConflict('alice@vnet.id', $custB->ont->id, $custB->id, 'bob@vnet.id'));

        // 4. Lolos jika ketik manual nama baru yang unik atau tetap milik sendiri
        $this->assertNull(\App\Http\Controllers\OntController::findHotspotUserConflict('BOBWIFI', $custB->ont->id, $custB->id, 'bob@vnet.id'));
        $this->assertNull(\App\Http\Controllers\OntController::findHotspotUserConflict('BOB_RUMAH_99', $custB->ont->id, $custB->id, 'bob@vnet.id'));
    }

    public function test_randomize_sequential_upgrades_hs_numbers_and_preserves_manual_accounts(): void
    {
        $seqCust = $this->makePppoeCustomer(
            ['pppoe_user' => 'sandi@vnet.id', 'hotspot_user' => 'HS1844', 'hotspot_password' => 'HS1844'],
            ['customer_code' => 'CUS-001844', 'name' => 'Sandi']
        );
        $manualCust = $this->makePppoeCustomer(
            ['pppoe_user' => 'silva@vnet.id', 'hotspot_user' => 'SILVA02', 'hotspot_password' => 'RAHASIA99'],
            ['customer_code' => 'CUS-001594', 'name' => 'Silva']
        );

        $radius = app(RadiusService::class);
        $radius->syncCustomer($seqCust);
        $radius->syncCustomer($manualCust);

        $res = $radius->repairAndSyncFreeHotspots(true, false, null, true);

        $this->assertSame(1, $res['randomized_sequential']);
        $freshSeq = $seqCust->ont->fresh();
        $freshManual = $manualCust->ont->fresh();

        $this->assertMatchesRegularExpression('/^HS-[A-Z0-9]{6}$/', $freshSeq->hotspot_user);
        $this->assertNotSame($freshSeq->hotspot_user, $freshSeq->hotspot_password);
        $this->assertFalse(RadCheck::where('username', 'HS1844')->exists());
        $this->assertTrue(RadCheck::where('username', $freshSeq->hotspot_user)->exists());

        // Akun manual lama TIDAK disentuh!
        $this->assertSame('SILVA02', $freshManual->hotspot_user);
        $this->assertSame('RAHASIA99', $freshManual->hotspot_password);
    }
}
