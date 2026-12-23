<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardRealtimeVoucherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::purge('radius');
        // Share the single SQLite in-memory PDO between default and radius connections
        DB::connection('radius')->setPdo(DB::connection('sqlite')->getPdo());
        DB::connection('radius')->setReadPdo(DB::connection('sqlite')->getPdo());

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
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
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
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
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('nasname')->nullable();
            $t->string('shortname')->nullable();
            $t->string('type')->nullable();
            $t->timestamps();
        });
        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('nas_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('active');
            $t->date('activation_date')->nullable();
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->string('status')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('access_mode')->nullable();
            $t->timestamps();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('access_mode')->default('pppoe');
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number');
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('status')->default('paid');
            $t->integer('period_year')->default(2026);
            $t->integer('period_month')->default(12);
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->default('pascabayar');
            $t->decimal('amount', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 12, 2);
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->string('duration')->default('24h');
            $t->integer('shared_users')->default(1);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_public_hotspot')->default(true);
            $t->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->decimal('sell_price', 12, 2)->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('code');
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_free')->default(false);
            $t->boolean('is_renewal_archive')->default(false);
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username');
            $t->string('nasipaddress')->nullable();
            $t->string('framedipaddress')->nullable();
            $t->string('callingstationid')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
            $t->string('acctterminatecause')->nullable();
        });

        Cache::flush();
    }

    public function test_realtime_data_accurately_aggregates_vouchers_sales_and_reseller_topups(): void
    {
        $companyId = DB::table('companies')->insertGetId(['name' => 'VIRUZS', 'created_at' => now(), 'updated_at' => now()]);

        $admin = User::create([
            'company_id' => $companyId,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $resellerUser = User::create([
            'company_id' => $companyId,
            'name' => 'Saprudin',
            'email' => 'saprudin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $reseller = Reseller::create([
            'company_id' => $companyId,
            'user_id' => $resellerUser->id,
            'outlet_name' => 'Konter Saprudin',
            'balance' => 100000,
            'is_active' => true,
            'status' => 'active',
        ]);

        ResellerTransaction::create([
            'company_id' => $companyId,
            'reseller_id' => $reseller->id,
            'type' => 'credit',
            'amount' => 50000,
            'description' => 'Top Up Saldo QRIS',
        ]);

        $profile = VoucherProfile::create([
            'company_id' => $companyId,
            'name' => 'Paket 24 Jam',
            'price' => 5000,
            'duration' => '24h',
        ]);

        // 1. Available stock voucher
        Voucher::create([
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'code' => 'STK001',
            'username' => 'STK001',
            'status' => 'available',
        ]);

        // 2. Paid used voucher currently online in radacct
        Voucher::create([
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'sell_price' => 5000,
            'reseller_id' => $reseller->id,
            'code' => 'ONL001',
            'username' => 'ONL001',
            'status' => 'used',
            'is_free' => false,
            'used_at' => now()->subMinutes(10),
        ]);
        DB::table('radacct')->insert([
            'username' => 'ONL001',
            'nasipaddress' => '10.0.0.1',
            'framedipaddress' => '10.10.0.5',
            'callingstationid' => 'AA:BB:CC:DD:EE:FF',
            'acctstarttime' => now()->subMinutes(10),
            'acctstoptime' => null,
        ]);

        // 3. Paid used voucher currently offline
        Voucher::create([
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'sell_price' => 5000,
            'reseller_id' => $reseller->id,
            'code' => 'OFF001',
            'username' => 'OFF001',
            'status' => 'used',
            'is_free' => false,
            'used_at' => now()->subMinutes(30),
        ]);

        // 4. Free used voucher (must NOT add to paid sales revenue!)
        Voucher::create([
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'code' => 'FRE001',
            'username' => 'FRE001',
            'status' => 'used',
            'is_free' => true,
            'used_at' => now()->subMinutes(5),
        ]);

        // 5. Expired voucher (from today) + 1 archived renewal (must be excluded)
        Voucher::create([
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'sell_price' => 5000,
            'reseller_id' => $reseller->id,
            'code' => 'EXP001',
            'username' => 'EXP001',
            'status' => 'expired',
            'is_free' => false,
            'is_renewal_archive' => false,
            'used_at' => now()->subHours(2),
        ]);
        Voucher::create([
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'code' => 'ARCH01',
            'username' => 'ARCH01',
            'status' => 'expired',
            'is_free' => false,
            'is_renewal_archive' => true,
            'used_at' => now()->subDays(3),
        ]);

        $this->actingAs($admin);
        $data = app(DashboardController::class)->getRealtimeData($admin, 'all', 'all', 'today', 'all', 'all', '', true);

        $this->assertSame(1, $data['online_voucher']);
        $this->assertSame(2, $data['offline_voucher']); // OFF001 + FRE001
        $this->assertSame(1, $data['available_voucher']); // STK001
        $this->assertSame(1, $data['expired_voucher_count']); // EXP001 (ARCH01 excluded)
        $this->assertCount(1, $data['expired_vouchers']);
        $this->assertSame('Konter Saprudin', $data['expired_vouchers'][0]['reseller_name']);

        // Paid sales today: ONL001 (5000) + OFF001 (5000) + EXP001 (5000) = 15000 (3 paid vouchers)
        $this->assertSame(3, $data['voucher_sales']['today_count']);
        $this->assertSame(15000.0, (float) $data['voucher_sales']['today_amount']);
        $this->assertCount(3, $data['voucher_sales']['recent_vouchers']);
        $this->assertSame('Konter Saprudin', $data['topup']['recent_topups'][0]['reseller_name']);
    }

    public function test_external_mikrotik_hotspot_sessions_are_counted_and_delete_preserves_traffic_history(): void
    {
        $pusatId = DB::table('companies')->insertGetId(['name' => 'VIRUZS Pusat', 'created_at' => now(), 'updated_at' => now()]);
        $daniaId = DB::table('companies')->insertGetId(['name' => 'Dania net', 'created_at' => now(), 'updated_at' => now()]);

        $daniaAdmin = User::create([
            'company_id' => $daniaId,
            'name' => 'Admin Dania',
            'email' => 'dania@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $pkgId = DB::table('internet_packages')->insertGetId([
            'company_id' => $daniaId,
            'name' => 'Home 10M',
            'access_mode' => 'pppoe',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $custId = DB::table('customers')->insertGetId([
            'company_id' => $daniaId,
            'package_id' => $pkgId,
            'customer_code' => 'susan',
            'name' => 'susan',
            'status' => 'active',
            'service_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('onts')->insert([
            'company_id' => $daniaId,
            'customer_id' => $custId,
            'pppoe_user' => 'susan',
            'access_mode' => 'pppoe',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $profile = VoucherProfile::create([
            'company_id' => $daniaId,
            'name' => 'Paket Dania',
            'price' => 3000,
            'duration' => '6h',
        ]);

        Voucher::create([
            'company_id' => $daniaId,
            'voucher_profile_id' => $profile->id,
            'code' => 'STK99',
            'username' => 'STK99',
            'status' => 'available',
        ]);

        $expiredVoucher = Voucher::create([
            'company_id' => $daniaId,
            'voucher_profile_id' => $profile->id,
            'code' => 'EXP99',
            'username' => 'EXP99',
            'status' => 'expired',
            'used_at' => now()->subDay(),
        ]);

        // Mock MikroTik active hotspot response containing customer 'susan', expired 'EXP99', and 2 non-DB RouterOS hotspot users
        $this->mock(\App\Services\RouterTrafficService::class, function ($mock) {
            $mock->shouldReceive('getRealTraffic')->andReturn([
                'download_mbps' => 265.0,
                'upload_mbps' => 18.0,
                'total_mbps' => 283.0,
                'peak_mbps_today' => 283.0,
                'download_gb_today' => 22.0,
                'upload_gb_today' => 2.1,
                'total_gb_today' => 24.1,
                'daily_usage_status' => 'recorded',
                'history' => [
                    ['time' => '09:50:00', 'timestamp' => time() - 60, 'rx' => 250.0, 'tx' => 15.0],
                    ['time' => '09:51:00', 'timestamp' => time(), 'rx' => 265.0, 'tx' => 18.0],
                ],
                'source_type' => 'routeros',
                'source_label' => 'Terukur melalui API MikroTik',
                'data_available' => true,
                'coverage' => 'complete',
                'measured_nas_ids' => [20],
                'online_nas_ids' => [20],
                'selected_nas_count' => 1,
                'router_online' => true,
                'active_ppp_users' => [],
                'active_hotspot_users' => ['susan', 'EXP99', 'csy45', 'cpr98'],
            ]);
        });

        app()->instance('forced_company_id', $daniaId);
        $this->actingAs($daniaAdmin);

        $data = app(DashboardController::class)->getRealtimeData($daniaAdmin, 'all', 'all', 'today', 'all', 'all', '', true);

        // 'susan' counted as customer (1), 'EXP99' ignored as expired, 'csy45' & 'cpr98' counted as live MikroTik hotspot (2)
        $this->assertSame(1, $data['online_pppoe']);
        $this->assertSame(2, $data['online_voucher']);
        $this->assertSame(1, $data['available_voucher']);
        $this->assertSame(3, $data['real_online']);

        // Traffic history cache must survive deleting an expired voucher
        $historyKey = 'traffic:v3:history:' . now()->timezone('Asia/Jakarta')->toDateString() . ':dania_scope';
        Cache::put($historyKey, [['time' => '09:51:00', 'rx' => 265.0, 'tx' => 18.0]], 3600);

        $resp = app(DashboardController::class)->deleteSingleVoucher($expiredVoucher);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertIsArray(Cache::get($historyKey));
        $this->assertGreaterThan(1, (int) Cache::get("realtime_dash_ver_{$daniaId}"));

        app()->forgetInstance('forced_company_id');
    }
}
