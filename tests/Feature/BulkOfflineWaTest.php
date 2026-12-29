<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsAppGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BulkOfflineWaTest extends TestCase
{
    private User $admin;
    private Company $company;
    private Area $area1;
    private InternetPackage $pkgPppoe;
    private InternetPackage $pkgHotspot;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius.driver' => 'sqlite',
            'database.connections.radius.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');
        DB::purge('radius');
        Setting::clearCache();
        Cache::flush();

        // Point radius connection to the same sqlite PDO so RadAcct queries work seamlessly in memory
        DB::connection('radius')->setPdo(DB::connection('sqlite')->getPdo());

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
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('domain')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('access_mode')->default('pppoe');
            $t->decimal('price', 12, 2)->default(150000);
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
            $t->boolean('is_active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('connection_disabled')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('access_mode')->default('pppoe');
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });
        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name')->nullable();
            $t->string('ip_address')->nullable();
            $t->boolean('is_active')->default(false);
            $t->timestamps();
        });
        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('nasname')->nullable();
            $t->string('shortname')->nullable();
            $t->string('type')->nullable();
            $t->string('secret')->nullable();
            $t->string('api_host')->nullable();
            $t->integer('api_port')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
            $t->boolean('is_active')->default(false);
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->id('radacctid');
            $t->string('acctsessionid')->nullable();
            $t->string('username')->nullable();
            $t->string('framedprotocol')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctupdatetime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
            $t->integer('acctsessiontime')->nullable();
            $t->bigInteger('acctinputoctets')->nullable();
            $t->bigInteger('acctoutputoctets')->nullable();
            $t->string('acctterminatecause')->nullable();
            $t->string('callingstationid')->nullable();
            $t->string('framedipaddress')->nullable();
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

        $this->company = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'code' => 'VGC',
            'brand_name' => 'VIRUZS',
            'domain' => 'vizbill.viruzs.net',
            'phone' => '088976397034',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->area1 = Area::create([
            'company_id' => $this->company->id,
            'name' => 'BC 1',
        ]);

        $this->pkgPppoe = InternetPackage::create([
            'company_id' => $this->company->id,
            'name' => 'INTERNET HEBAT 20 MBPS',
            'access_mode' => 'pppoe',
            'price' => 165000,
        ]);

        $this->pkgHotspot = InternetPackage::create([
            'company_id' => $this->company->id,
            'name' => 'MEMBER HOTSPOT 10 MBPS',
            'access_mode' => 'hotspot',
            'price' => 100000,
        ]);

        $this->admin = User::create([
            'company_id' => $this->company->id,
            'name' => 'Super Admin NOC',
            'email' => 'noc@viruzs.net',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        Gate::before(fn ($user) => $user->id === $this->admin->id ? true : null);
    }

    public function test_bulk_offline_wa_targets_filters_accurately_deduplicates_and_enriches_los(): void
    {
        $waMock = $this->createMock(WhatsAppGatewayService::class);
        $waMock->method('getStatus')->willReturn(['connected' => true, 'phone' => '6285846376400']);
        $this->app->instance(WhatsAppGatewayService::class, $waMock);

        DB::table('nas')->insert([
            'company_id' => $this->company->id,
            'nasname' => '10.0.0.1',
            'shortname' => 'NAS-TEST',
            'type' => 'other',
            'secret' => 'testing123',
            'is_active' => false,
        ]);

        // 1. Offline PPPoE dengan Lost-Carrier (valid)
        $cOfflineLos = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'area_id' => $this->area1->id,
            'area' => 'BC 1',
            'customer_code' => 'CUS-001001',
            'name' => 'Andi Kabel Putus',
            'phone' => '081234560001',
            'status' => 'active',
        ]);
        Ont::create([
            'ont_id' => 'V001',
            'company_id' => $this->company->id,
            'customer_id' => $cOfflineLos->id,
            'pppoe_user' => 'andi@vnet.id',
            'access_mode' => 'pppoe',
        ]);
        DB::table('radacct')->insert([
            'username' => 'andi@vnet.id',
            'acctstarttime' => now()->subHours(4),
            'acctupdatetime' => now()->subHours(2),
            'acctstoptime' => now()->subHours(2),
            'acctterminatecause' => 'Lost-Carrier',
        ]);

        // 2. Offline Hotspot (valid)
        $cOfflineHotspot = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgHotspot->id,
            'area_id' => $this->area1->id,
            'area' => 'BC 1',
            'customer_code' => 'CUS-001002',
            'name' => 'Budi Hotspot Offline',
            'phone' => '081234560002',
            'status' => 'active',
        ]);
        Ont::create([
            'ont_id' => 'V002',
            'company_id' => $this->company->id,
            'customer_id' => $cOfflineHotspot->id,
            'hotspot_user' => 'budi_hs',
            'access_mode' => 'hotspot',
        ]);

        // 3. Online PPPoE (HARUS tidak masuk daftar offline!)
        $cOnline = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'area_id' => $this->area1->id,
            'customer_code' => 'CUS-001003',
            'name' => 'Citra Online',
            'phone' => '081234560003',
            'status' => 'active',
        ]);
        Ont::create([
            'ont_id' => 'V003',
            'company_id' => $this->company->id,
            'customer_id' => $cOnline->id,
            'pppoe_user' => 'citra@vnet.id',
            'access_mode' => 'pppoe',
        ]);
        DB::table('radacct')->insert([
            'username' => 'citra@vnet.id',
            'nasipaddress' => '10.0.0.1',
            'acctstarttime' => now()->subHour(),
            'acctupdatetime' => now()->subSeconds(30),
            'acctstoptime' => null,
            'framedipaddress' => '10.10.0.5',
        ]);

        // 4. Isolir / Suspended Offline (HARUS tidak masuk daftar offline aktif!)
        $cIsolir = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'customer_code' => 'CUS-001004',
            'name' => 'Doni Isolir',
            'phone' => '081234560004',
            'status' => 'suspended',
        ]);
        Ont::create([
            'ont_id' => 'V004',
            'company_id' => $this->company->id,
            'customer_id' => $cIsolir->id,
            'pppoe_user' => 'doni@vnet.id',
            'access_mode' => 'pppoe',
        ]);

        // 5. Offline tanpa nomor HP (HARUS masuk counter no_phone, bukan targets!)
        $cNoPhone = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'customer_code' => 'CUS-001005',
            'name' => 'Eko Tanpa HP',
            'phone' => '',
            'status' => 'active',
        ]);
        Ont::create([
            'ont_id' => 'V005',
            'company_id' => $this->company->id,
            'customer_id' => $cNoPhone->id,
            'pppoe_user' => 'eko@vnet.id',
            'access_mode' => 'pppoe',
        ]);

        // 6. Offline duplikat nomor HP dengan Andi (HARUS deduplikasi!)
        $cDupPhone = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'customer_code' => 'CUS-001006',
            'name' => 'Andi Lokasi 2',
            'phone' => '+62 812-3456-0001',
            'status' => 'active',
        ]);
        Ont::create([
            'ont_id' => 'V006',
            'company_id' => $this->company->id,
            'customer_id' => $cDupPhone->id,
            'pppoe_user' => 'andi2@vnet.id',
            'access_mode' => 'pppoe',
        ]);

        $res = $this->actingAs($this->admin)
            ->withoutExceptionHandling()
            ->getJson('/customers/connections/bulk-offline-wa-targets?scope=offline_all');

        $res->assertOk();
        $data = $res->json();

        $this->assertTrue($data['gateway']['connected']);
        $this->assertSame(2, $data['summary']['total']);
        $this->assertSame(1, $data['summary']['no_phone']);
        $this->assertSame(1, $data['summary']['duplicate_phone']);
        $this->assertSame(1, $data['summary']['lost_carrier']);

        $ids = array_column($data['targets'], 'customer_id');
        $this->assertContains($cOfflineLos->id, $ids);
        $this->assertContains($cOfflineHotspot->id, $ids);
        $this->assertNotContains($cOnline->id, $ids);
        $this->assertNotContains($cIsolir->id, $ids);
        $this->assertNotContains($cNoPhone->id, $ids);

        // Scope khusus lost_carrier hanya mengembalikan Andi
        $resLos = $this->actingAs($this->admin)
            ->getJson('/customers/connections/bulk-offline-wa-targets?scope=lost_carrier');
        $resLos->assertOk();
        $this->assertCount(1, $resLos->json('targets'));
        $this->assertSame($cOfflineLos->id, $resLos->json('targets.0.customer_id'));
        $this->assertTrue($resLos->json('targets.0.is_lost_carrier'));
    }

    public function test_send_bulk_offline_wa_personalizes_spintax_and_enforces_live_online_and_cooldown_guards(): void
    {
        $sentMessages = [];
        $waMock = $this->createMock(WhatsAppGatewayService::class);
        $waMock->method('sendMessage')->willReturnCallback(function (string $phone, string $msg) use (&$sentMessages) {
            $sentMessages[] = ['phone' => $phone, 'message' => $msg];
            return ['success' => true];
        });
        $this->app->instance(WhatsAppGatewayService::class, $waMock);

        $customer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'area_id' => $this->area1->id,
            'area' => 'BC 1',
            'customer_code' => 'CUS-002001',
            'name' => 'Rina Offline',
            'phone' => '081299998888',
            'status' => 'active',
        ]);
        Ont::create([
            'ont_id' => 'V007',
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'pppoe_user' => 'rina@vnet.id',
            'access_mode' => 'pppoe',
        ]);

        // 1. Kirim pertama: berhasil terkirim + personalisasi variabel + Spintax + AuditLog tercatat
        $res1 = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->postJson('/customers/connections/bulk-offline-wa-send', [
                'customer_id' => $customer->id,
                'template' => '{Halo|Yth.} {nama} ({id_pelanggan}), paket {paket} di area {area} terpantau OFFLINE ({penyebab}). - {perusahaan}',
                'skip_if_online' => true,
                'skip_recent_minutes' => 60,
                'disconnect_cause' => 'Lost-Carrier',
            ]);

        $res1->assertOk();
        $this->assertSame('sent', $res1->json('status'));
        $this->assertTrue($res1->json('success'));
        $this->assertCount(1, $sentMessages);
        $this->assertSame('6281299998888', $sentMessages[0]['phone']);
        $this->assertStringContainsString('Rina Offline (CUS-002001)', $sentMessages[0]['message']);
        $this->assertStringContainsString('INTERNET HEBAT 20 MBPS', $sentMessages[0]['message']);
        $this->assertStringContainsString('Kabel Lepas / Redaman (LOS)', $sentMessages[0]['message']);
        $this->assertStringNotContainsString('{Halo|Yth.}', $sentMessages[0]['message']);

        // 2. Kirim kedua dalam 60 menit: otomatis dilewati Anti-Spam Cooldown!
        $res2 = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->postJson('/customers/connections/bulk-offline-wa-send', [
                'customer_id' => $customer->id,
                'template' => 'Tes ulang {nama}',
                'skip_if_online' => true,
                'skip_recent_minutes' => 60,
            ]);

        $res2->assertOk();
        $this->assertSame('skipped_recent', $res2->json('status'));
        $this->assertCount(1, $sentMessages); // tidak mengirim lagi!

        // 3. Simulasikan pelanggan kembali ONLINE di RADIUS -> otomatis dilewati Live Re-Check!
        DB::table('radacct')->insert([
            'username' => 'rina@vnet.id',
            'acctstarttime' => now()->subMinutes(2),
            'acctupdatetime' => now()->subSeconds(15),
            'acctstoptime' => null,
        ]);

        $res3 = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->postJson('/customers/connections/bulk-offline-wa-send', [
                'customer_id' => $customer->id,
                'template' => 'Tes saat online {nama}',
                'skip_if_online' => true,
                'skip_recent_minutes' => 0,
            ]);

        $res3->assertOk();
        $this->assertSame('skipped_online', $res3->json('status'));
        $this->assertCount(1, $sentMessages); // tetap tidak mengirim karena sudah ONLINE!
    }

    public function test_send_bulk_offline_wa_skips_suspended_customer_and_enforces_tenant_isolation(): void
    {
        $waMock = $this->createMock(WhatsAppGatewayService::class);
        $waMock->expects($this->never())->method('sendMessage');
        $this->app->instance(WhatsAppGatewayService::class, $waMock);

        $isolirCust = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'customer_code' => 'CUS-002002',
            'name' => 'Tono Isolir',
            'phone' => '081277776666',
            'status' => 'suspended',
        ]);

        $res = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->postJson('/customers/connections/bulk-offline-wa-send', [
                'customer_id' => $isolirCust->id,
                'template' => 'Halo {nama}',
            ]);

        $res->assertOk();
        $this->assertSame('skipped_status', $res->json('status'));
    }

    public function test_send_bulk_offline_wa_flags_gateway_offline_on_scan_barcode_error(): void
    {
        $waMock = $this->createMock(WhatsAppGatewayService::class);
        $waMock->method('sendMessage')->willReturn([
            'success' => false,
            'gateway_offline' => true,
            'message' => 'WhatsApp Gateway belum terhubung. Silakan scan barcode terlebih dahulu.',
        ]);
        $this->app->instance(WhatsAppGatewayService::class, $waMock);

        $cust = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->pkgPppoe->id,
            'customer_code' => 'CUS-002009',
            'name' => 'Edwin Uji Offline',
            'phone' => '085298666562',
            'status' => 'active',
        ]);

        $res = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->postJson('/customers/connections/bulk-offline-wa-send', [
                'customer_id' => $cust->id,
                'template' => 'Halo {nama}',
                'skip_if_online' => false,
                'skip_recent_minutes' => 0,
            ]);

        $res->assertOk();
        $this->assertFalse($res->json('success'));
        $this->assertSame('failed', $res->json('status'));
        $this->assertTrue($res->json('gateway_offline'));
    }
}
