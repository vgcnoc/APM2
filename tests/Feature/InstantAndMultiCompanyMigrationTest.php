<?php

namespace Tests\Feature;

use App\Http\Controllers\DataMigrationController;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\DataMigrationService;
use App\Services\InstantExternalMigrationService;
use App\Services\RadiusService;
use App\Services\RouterOsApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class InstantAndMultiCompanyMigrationTest extends TestCase
{
    private Company $holding;
    private Company $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_holding')->default(false);
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->integer('speed_mbps')->default(10);
            $t->integer('price')->default(150000);
            $t->string('access_mode')->default('pppoe');
            $t->string('rate_limit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->decimal('base_amount', 12, 2)->default(0);
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->date('activation_date')->nullable();
            $t->boolean('is_audited')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->boolean('connection_disabled')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->text('notes')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('access_mode')->default('PPPOE');
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('tier')->default('regular');
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 12, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->integer('price')->default(5000);
            $t->string('duration')->default('1 Hari');
            $t->string('limit_rate')->default('5M/5M');
            $t->integer('shared_users')->default(1);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('voucher_profile_id');
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('code');
            $t->string('username');
            $t->string('password');
            $t->decimal('sell_price', 12, 2)->default(0);
            $t->string('status')->default('unused');
            $t->boolean('is_active')->default(true);
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('iak_number')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number');
            $t->timestamps();
        });

        Schema::create('affiliates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable();
            $t->string('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        $this->holding = Company::create([
            'name' => 'VIRUZS PUSAT',
            'code' => 'PST',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->partner = Company::create([
            'name' => 'Mitra Fiber Nusantara',
            'code' => 'MFN',
            'is_holding' => false,
            'status' => 'active',
        ]);
    }

    public function test_holding_superadmin_can_access_data_migration_even_when_switched_to_partner(): void
    {
        $holdingSuper = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Holding',
            'email' => 'holding@example.com',
            'password' => bcrypt('secret'),
            'role' => 'super admin',
        ]);
        Auth::login($holdingSuper);
        session(['active_company_id' => $this->partner->id]);

        $controller = app(DataMigrationController::class);
        $method = new ReflectionMethod($controller, 'ensureHoldingAccess');
        $method->setAccessible(true);
        $method->invoke($controller); // Tidak boleh 403
        $this->assertTrue(true);

        // Partner admin harus tetap diblokir 403
        $partnerAdmin = User::create([
            'company_id' => $this->partner->id,
            'name' => 'Admin Mitra',
            'email' => 'mitra@example.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);
        Auth::login($partnerAdmin);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $method->invoke($controller);
    }

    public function test_reseller_and_voucher_csv_migration_scoped_to_target_company(): void
    {
        $this->partner->update([
            'allowed_modules' => ['customers', 'billing', 'resellers', 'vouchers', 'data_migration'],
        ]);

        $service = app(DataMigrationService::class);

        Company::scoped($this->partner->id, function () use ($service) {
            $resReseller = $service->execute('resellers', [[
                'nama_outlet' => 'Konter Abadi Cell',
                'nama_pemilik' => 'Agus',
                'nomor_wa' => '081234567899',
                'tier' => 'master',
                'saldo_awal' => '350000',
                'status' => 'active',
            ]], ['duplicate_mode' => 'skip', 'auto_create_areas' => true]);

            $this->assertTrue($resReseller['success'], json_encode($resReseller));
            $this->assertSame(1, $resReseller['created_count']);

            $resVoucher = $service->execute('vouchers', [[
                'kode_voucher' => 'VCR1001',
                'password' => 'PASS1001',
                'nama_profil' => 'Paket 1 Hari',
                'harga_jual' => '5000',
                'status' => 'unused',
                'nama_reseller' => 'Konter Abadi Cell',
            ]], ['duplicate_mode' => 'skip', 'bypass_radius' => true]);

            $this->assertTrue($resVoucher['success'], json_encode($resVoucher));
            $this->assertSame(1, $resVoucher['created_count']);
        });

        $r = Reseller::withoutGlobalScopes()->where('outlet_name', 'Konter Abadi Cell')->first();
        $this->assertNotNull($r);
        $this->assertSame($this->partner->id, (int) $r->company_id);
        $this->assertSame('master', $r->tier);
        $this->assertEquals(350000, (float) $r->balance);
        $this->assertSame(1, ResellerTransaction::withoutGlobalScopes()->where('reseller_id', $r->id)->count());

        $v = Voucher::withoutGlobalScopes()->where('username', 'VCR1001')->first();
        $this->assertNotNull($v);
        $this->assertSame($this->partner->id, (int) $v->company_id);
        $this->assertSame($r->id, (int) $v->reseller_id);
        $this->assertNotNull(VoucherProfile::where('name', 'Paket 1 Hari')->first());
    }

    public function test_mikrotik_scan_and_import_pppoe_to_target_company(): void
    {
        $fakeClient = new class extends RouterOsApiClient {
            public function connect(string $host, int $port, string $user, string $password, ?float $timeout = null): void {}
            public function close(): void {}
            public function command(string $command, array $params = []): array
            {
                return match ($command) {
                    '/ppp/profile/print' => ['rows' => [
                        ['name' => 'Paket-10M', 'rate-limit' => '10M/10M'],
                    ]],
                    '/ppp/secret/print' => ['rows' => [
                        ['name' => 'budi@net', 'password' => 'pass123', 'service' => 'pppoe', 'profile' => 'Paket-10M', 'comment' => 'Budi Santoso - 081299001122', 'disabled' => 'false'],
                        ['name' => 'ani@net', 'password' => 'ani999', 'service' => 'pppoe', 'profile' => 'Paket-10M', 'comment' => 'Ani Lestari', 'disabled' => 'true'],
                    ]],
                    '/ppp/active/print' => ['rows' => [
                        ['name' => 'budi@net', 'address' => '10.10.10.2', 'caller-id' => 'AA:BB:CC:DD:EE:01'],
                    ]],
                    default => ['rows' => []],
                };
            }
        };

        $instant = new InstantExternalMigrationService($fakeClient, app(RadiusService::class));
        $scan = $instant->scanMikrotik($this->partner->id, [
            'host' => '10.8.0.10',
            'port' => 8728,
            'username' => 'admin',
            'password' => 'secret',
        ], 'pppoe');

        $this->assertSame(2, $scan['stats']['total']);
        $this->assertSame(1, $scan['stats']['online']);
        $this->assertSame(1, $scan['stats']['disabled']);
        $this->assertSame('Budi Santoso', $scan['rows'][0]['name']);
        $this->assertSame('081299001122', $scan['rows'][0]['phone']);

        $res = $instant->importMikrotik($this->partner->id, 'pppoe', $scan['profiles'], $scan['rows'], [
            'bypass_radius' => true,
            'default_area' => 'Cabang Barat',
        ]);

        $this->assertTrue($res['success']);
        $this->assertSame(2, $res['summary']['inserted']);
        $this->assertSame(2, Customer::withoutGlobalScopes()->where('company_id', $this->partner->id)->count());
        $this->assertSame(1, InternetPackage::withoutGlobalScopes()->where('company_id', $this->partner->id)->where('speed_mbps', 10)->count());
        $this->assertSame('isolated', Customer::withoutGlobalScopes()->whereHas('ont', fn ($q) => $q->where('pppoe_user', 'ani@net'))->value('status'));
    }

    public function test_freeradius_sql_dump_parse_and_import_to_target_company(): void
    {
        $sql = <<<'SQL'
INSERT INTO `radcheck` (`id`, `username`, `attribute`, `op`, `value`) VALUES
(1, 'rina@fiber', 'Cleartext-Password', ':=', 'rahasia1'),
(2, 'tono@fiber', 'User-Password', ':=', 'rahasia2');
INSERT INTO `radusergroup` (`username`, `groupname`, `priority`) VALUES
('rina@fiber', '20Mbps', 1),
('tono@fiber', 'isolir', 1);
INSERT INTO `radgroupreply` (`groupname`, `attribute`, `op`, `value`) VALUES
('20Mbps', 'Mikrotik-Rate-Limit', '=', '20M/20M');
SQL;

        $instant = app(InstantExternalMigrationService::class);
        $preview = $instant->parseFreeRadiusSql($this->partner->id, $sql);

        $this->assertSame(2, $preview['stats']['total']);
        $this->assertSame(2, $preview['stats']['with_password']);
        $this->assertSame(2, count($preview['groups']));

        $res = $instant->importFreeRadius($this->partner->id, $preview['groups'], $preview['rows'], [
            'bypass_radius' => true,
            'default_area' => 'Site Timur',
        ]);

        $this->assertTrue($res['success']);
        $this->assertSame(2, $res['summary']['inserted']);

        $rinaOnt = Ont::withoutGlobalScopes()->where('pppoe_user', 'rina@fiber')->first();
        $this->assertNotNull($rinaOnt);
        $this->assertSame('rahasia1', $rinaOnt->pppoe_password);
        $this->assertSame($this->partner->id, (int) $rinaOnt->company_id);

        $tonoCust = Customer::withoutGlobalScopes()->whereHas('ont', fn ($q) => $q->where('pppoe_user', 'tono@fiber'))->first();
        $this->assertSame('isolated', $tonoCust->status);
    }

    public function test_mikrotik_masked_passwords_are_detected_on_scan_and_blocked_on_import(): void
    {
        $fakeMaskedClient = new class extends RouterOsApiClient {
            public function connect(string $host, int $port, string $user, string $password, ?float $timeout = null): void {}
            public function close(): void {}
            public function command(string $command, array $params = []): array
            {
                return match ($command) {
                    '/ppp/profile/print' => ['rows' => [
                        ['name' => '15M', 'rate-limit' => '15M/15M'],
                    ]],
                    '/ppp/secret/print' => ['rows' => [
                        ['name' => 'dania01', 'password' => '*****', 'service' => 'pppoe', 'profile' => '15M', 'disabled' => 'false'],
                        ['name' => 'dania02', 'password' => '*****', 'service' => 'pppoe', 'profile' => '15M', 'disabled' => 'false'],
                    ]],
                    '/user/print' => ['rows' => [
                        ['name' => 'APM2Y27WAENJ', 'group' => 'VIZBILL-API'],
                    ]],
                    default => ['rows' => []],
                };
            }
        };

        $instant = new InstantExternalMigrationService($fakeMaskedClient, app(RadiusService::class));
        $scan = $instant->scanMikrotik($this->partner->id, [
            'host' => '10.8.0.11',
            'port' => 8728,
            'username' => 'APM2Y27WAENJ',
            'password' => 'secret',
        ], 'pppoe');

        $this->assertSame(2, $scan['masked_passwords_count']);
        $this->assertSame('VIZBILL-API', $scan['api_user_group']);
        $this->assertStringContainsString('policy=read,write,api,test,sensitive', $scan['fix_command']);
        $this->assertTrue($scan['rows'][0]['password_masked']);

        // Eksekusi impor harus ditolak dan tidak boleh menulis pelanggan/ONT dengan password *****
        $blocked = $instant->importMikrotik($this->partner->id, 'pppoe', $scan['profiles'], $scan['rows'], [
            'bypass_radius' => true,
        ]);
        $this->assertFalse($blocked['success']);
        $this->assertSame(2, $blocked['masked_passwords_count']);
        $this->assertSame(0, Ont::withoutGlobalScopes()->where('company_id', $this->partner->id)->count());

        // Setelah policy sensitive diaktifkan dan password asli terbaca, mode update menimpa password lama yang tersensor
        $existingCust = Customer::create([
            'company_id' => $this->partner->id,
            'customer_code' => 'CUS-900001',
            'name' => 'dania01',
            'phone' => '081200000001',
            'status' => 'active',
        ]);
        Ont::create([
            'company_id' => $this->partner->id,
            'customer_id' => $existingCust->id,
            'serial_number' => 'MIG-OLD001',
            'pppoe_user' => 'dania01',
            'pppoe_password' => '*****',
            'access_mode' => 'PPPOE',
            'status' => 'active',
        ]);

        $realRows = [
            ['username' => 'dania01', 'password' => 'asli2026!', 'profile' => '15M', 'name' => 'Dania 01', 'phone' => '081211112222', 'status' => 'active'],
        ];
        $updated = $instant->importMikrotik($this->partner->id, 'pppoe', $scan['profiles'], $realRows, [
            'duplicate_mode' => 'update',
            'bypass_radius' => true,
        ]);

        $this->assertTrue($updated['success']);
        $this->assertSame(1, $updated['summary']['updated']);
        $this->assertSame('asli2026!', Ont::withoutGlobalScopes()->where('pppoe_user', 'dania01')->value('pppoe_password'));
    }
}
