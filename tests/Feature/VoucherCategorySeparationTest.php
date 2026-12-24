<?php

namespace Tests\Feature;

use App\Http\Controllers\VoucherController;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\User;
use App\Models\Voucher;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherCategorySeparationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('domain')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->boolean('is_active')->default(true);
            $t->json('enabled_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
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

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('area')->nullable();
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('approved');
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('duration')->default('1d');
            $t->decimal('price', 12, 2)->default(5000);
            $t->decimal('fee_reseller', 12, 2)->default(1000);
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('code');
            $t->string('username');
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_free')->default(false);
            $t->decimal('sell_price', 12, 2)->nullable();
            $t->decimal('fee_reseller', 12, 2)->nullable();
            $t->string('payment_method')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->decimal('consignment_paid_amount', 12, 2)->default(0);
            $t->timestamp('consignment_settled_at')->nullable();
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'VIRUZS', 'is_active' => true]);
        DB::table('areas')->insert(['id' => 1, 'company_id' => 1, 'name' => 'BC1']);

        $this->seedAdminAndFixtures();
        session()->start();
    }

    private function seedAdminAndFixtures(): void
    {
        DB::table('users')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        DB::table('customers')->insert([
            'id' => 10,
            'company_id' => 1,
            'area_id' => 1,
            'name' => 'dedi',
            'area' => 'BC1',
        ]);

        DB::table('resellers')->insert([
            'id' => 5,
            'company_id' => 1,
            'customer_id' => 10,
            'is_active' => true,
            'status' => 'approved',
        ]);

        DB::table('voucher_profiles')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => '5 JAM',
            'duration' => '5h',
            'price' => 5000,
            'fee_reseller' => 1000,
            'is_customer_free' => false,
        ]);

        // 1. Konsinyasi belum disetor (terpakai, modal net ISP = 5000 - 1000 = 4000)
        DB::table('vouchers')->insert([
            'id' => 101, 'company_id' => 1, 'reseller_id' => 5, 'voucher_profile_id' => 1,
            'code' => 'KNS01', 'username' => 'KNS01', 'status' => 'used', 'is_free' => false,
            'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'consignment',
            'used_at' => now(), 'consignment_settled_at' => null,
        ]);

        // 2. Konsinyasi sudah disetor
        DB::table('vouchers')->insert([
            'id' => 102, 'company_id' => 1, 'reseller_id' => 5, 'voucher_profile_id' => 1,
            'code' => 'KNS02', 'username' => 'KNS02', 'status' => 'used', 'is_free' => false,
            'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'consignment',
            'used_at' => now(), 'consignment_settled_at' => now(),
        ]);

        // 3. Paket Reseller (Kasbon belum lunas -> modal ISP = 5000 - 1000 = 4000)
        DB::table('vouchers')->insert([
            'id' => 201, 'company_id' => 1, 'reseller_id' => 5, 'voucher_profile_id' => 1,
            'code' => 'BN7KDG', 'username' => 'BN7KDG', 'status' => 'available', 'is_free' => false,
            'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'kasbon',
            'kasbon_paid_at' => null,
        ]);

        // 4. Paket Reseller (Potong Saldo / Lunas)
        DB::table('vouchers')->insert([
            'id' => 202, 'company_id' => 1, 'reseller_id' => 5, 'voucher_profile_id' => 1,
            'code' => 'RSL02', 'username' => 'RSL02', 'status' => 'used', 'is_free' => false,
            'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'balance',
            'used_at' => now(),
        ]);

        // 5. Dijual oleh Kantor (Kasbon belum lunas -> harga jual penuh = 5000)
        DB::table('vouchers')->insert([
            'id' => 301, 'company_id' => 1, 'reseller_id' => null, 'voucher_profile_id' => 1,
            'code' => 'VCMES58', 'username' => 'VCMES58', 'status' => 'used', 'is_free' => false,
            'sell_price' => 5000, 'fee_reseller' => 0, 'payment_method' => 'kasbon',
            'kasbon_paid_at' => null, 'used_at' => now(),
        ]);

        // 6. Dijual oleh Kantor (Tunai / Cash)
        DB::table('vouchers')->insert([
            'id' => 302, 'company_id' => 1, 'reseller_id' => null, 'voucher_profile_id' => 1,
            'code' => 'KTR02', 'username' => 'KTR02', 'status' => 'available', 'is_free' => false,
            'sell_price' => 5000, 'fee_reseller' => 0, 'payment_method' => 'cash',
        ]);
    }

    private function actAsAdmin(): void
    {
        $admin = User::find(1);
        Auth::setUser($admin);
        $this->actingAs($admin);

        $radiusMock = \Mockery::mock(RadiusService::class);
        $radiusMock->shouldReceive('getOnlineVouchers')->andReturn([]);
        $this->app->instance(RadiusService::class, $radiusMock);
    }

    public function test_sale_category_filter_partitions_vouchers_mutually_exclusively(): void
    {
        $controller = new VoucherController();
        $method = new \ReflectionMethod(VoucherController::class, 'applySaleCategoryFilter');

        $qCons = Voucher::query();
        $method->invoke($controller, $qCons, 'consignment');
        $this->assertSame([101, 102], $qCons->orderBy('id')->pluck('id')->all());

        $qRes = Voucher::query();
        $method->invoke($controller, $qRes, 'reseller');
        $this->assertSame([201, 202], $qRes->orderBy('id')->pluck('id')->all());

        $qOff = Voucher::query();
        $method->invoke($controller, $qOff, 'office');
        $this->assertSame([301, 302], $qOff->orderBy('id')->pluck('id')->all());
    }

    private function fetchIndexProps(array $query = []): array
    {
        $request = \Illuminate\Http\Request::create('/vouchers', 'GET', $query);
        $request->headers->set('X-Inertia', 'true');
        $route = new \Illuminate\Routing\Route(['GET'], '/vouchers', fn () => null);
        $route->name('vouchers.index');
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        /** @var \Inertia\Response $inertiaResponse */
        $inertiaResponse = (new VoucherController())->index($request);
        $httpResponse = $inertiaResponse->toResponse($request);
        $this->assertSame(200, $httpResponse->getStatusCode());

        $payload = json_decode($httpResponse->getContent(), true);
        return $payload['props'] ?? [];
    }

    public function test_vouchers_index_separates_consignment_reseller_and_office_tabs_and_kasbon_totals(): void
    {
        $this->actAsAdmin();

        // Tab Semua: menampilkan semua 6 voucher, beserta rincian kasbon & konsinyasi terpisah
        $propsAll = $this->fetchIndexProps();

        $this->assertSame(6, $propsAll['stats']['total']);
        $this->assertSame(2, $propsAll['stats']['kasbon_count']);
        $this->assertEquals(9000.0, $propsAll['stats']['kasbon_nominal']);
        $this->assertSame(1, $propsAll['stats']['kasbon_reseller_count']);
        $this->assertEquals(4000.0, $propsAll['stats']['kasbon_reseller_nominal']);
        $this->assertSame(1, $propsAll['stats']['kasbon_office_count']);
        $this->assertEquals(5000.0, $propsAll['stats']['kasbon_office_nominal']);
        $this->assertSame(1, $propsAll['stats']['consignment_unsettled_count']);
        $this->assertEquals(4000.0, $propsAll['stats']['consignment_unsettled_nominal']);
        $this->assertSame([
            'all' => 6,
            'consignment' => 2,
            'reseller' => 2,
            'office' => 2,
        ], $propsAll['stats']['category_counts']);

        // Tab Konsinyasi: hanya KNS01 & KNS02
        $propsCons = $this->fetchIndexProps(['category' => 'consignment']);
        $this->assertSame([102, 101], array_column($propsCons['vouchers']['data'], 'id'));
        $this->assertSame(2, $propsCons['stats']['total']);
        $this->assertSame(0, $propsCons['stats']['kasbon_count']);

        // Partial consignment settlement (Rp 1.500 out of Rp 4.000) MUST reduce consignment_unsettled_nominal to Rp 2.500
        DB::table('vouchers')->where('id', 101)->update(['consignment_paid_amount' => 1500]);
        $propsPartialCons = $this->fetchIndexProps(['category' => 'consignment']);
        $this->assertSame(1, $propsPartialCons['stats']['consignment_unsettled_count']);
        $this->assertEquals(2500.0, $propsPartialCons['stats']['consignment_unsettled_nominal']);
        DB::table('vouchers')->where('id', 101)->update(['consignment_paid_amount' => 0]);

        // Tab Paket Reseller + reseller_id=system lama tidak bentrok -> tetap menampilkan 201 & 202
        $propsPkg = $this->fetchIndexProps(['category' => 'reseller', 'reseller_id' => 'system']);
        $this->assertSame([202, 201], array_column($propsPkg['vouchers']['data'], 'id'));
        $this->assertSame(2, $propsPkg['stats']['total']);
        $this->assertSame(1, $propsPkg['stats']['kasbon_count']);
        $this->assertEquals(4000.0, $propsPkg['stats']['kasbon_nominal']);
        $this->assertSame('', $propsPkg['filters']['reseller_id']);

        // Tab Dijual oleh Kantor: hanya 301 & 302, mengabaikan reseller_id reseller yang tersisa
        $propsOff = $this->fetchIndexProps(['category' => 'office', 'reseller_id' => 5]);
        $this->assertSame([302, 301], array_column($propsOff['vouchers']['data'], 'id'));
        $this->assertSame(2, $propsOff['stats']['total']);
        $this->assertSame(1, $propsOff['stats']['kasbon_count']);
        $this->assertEquals(5000.0, $propsOff['stats']['kasbon_nominal']);
        $this->assertSame('', $propsOff['filters']['reseller_id']);

        // Status consignment_settled di dalam tab Konsinyasi hanya mengembalikan KNS02
        $propsSettled = $this->fetchIndexProps(['category' => 'consignment', 'status' => 'consignment_settled']);
        $this->assertSame([102], array_column($propsSettled['vouchers']['data'], 'id'));
    }

    public function test_online_monitoring_separates_consignment_reseller_and_office_tabs(): void
    {
        $this->actAsAdmin();

        $controller = new VoucherController();
        $runOnline = function (array $query) use ($controller): array {
            $request = \Illuminate\Http\Request::create('/vouchers/online', 'GET', $query);
            $request->headers->set('X-Inertia', 'true');
            $route = new \Illuminate\Routing\Route(['GET'], '/vouchers/online', fn () => null);
            $route->name('vouchers.online');
            $request->setRouteResolver(fn () => $route);
            $this->app->instance('request', $request);

            /** @var \Inertia\Response $inertiaResponse */
            $inertiaResponse = $controller->online($request);
            $httpResponse = $inertiaResponse->toResponse($request);
            $this->assertSame(200, $httpResponse->getStatusCode());

            return json_decode($httpResponse->getContent(), true)['props'] ?? [];
        };

        // Offline tab (KNS01, KNS02 = consignment, RSL02 = reseller, VCMES58 = office -> all status 'used')
        $propsAllOffline = $runOnline(['tab' => 'offline']);
        $this->assertSame([
            'all' => 4,
            'consignment' => 2,
            'reseller' => 1,
            'office' => 1,
        ], $propsAllOffline['stats']['offline_category_counts']);

        $propsConsOffline = $runOnline(['tab' => 'offline', 'category' => 'consignment']);
        $this->assertCount(2, $propsConsOffline['offlineUsers']);
        $this->assertSame(['consignment', 'consignment'], array_column($propsConsOffline['offlineUsers'], 'sale_category'));

        $propsResOffline = $runOnline(['tab' => 'offline', 'category' => 'reseller']);
        $this->assertCount(1, $propsResOffline['offlineUsers']);
        $this->assertSame('RSL02', $propsResOffline['offlineUsers'][0]['code']);
        $this->assertSame('reseller', $propsResOffline['offlineUsers'][0]['sale_category']);

        $propsOffOffline = $runOnline(['tab' => 'offline', 'category' => 'office']);
        $this->assertCount(1, $propsOffOffline['offlineUsers']);
        $this->assertSame('VCMES58', $propsOffOffline['offlineUsers'][0]['code']);
        $this->assertSame('office', $propsOffOffline['offlineUsers'][0]['sale_category']);
    }
}
