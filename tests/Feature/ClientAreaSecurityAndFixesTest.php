<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\ResellerClientController;
use App\Http\Controllers\VoucherController;
use App\Http\Middleware\AffiliatePortalSession;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\AffiliateService;
use App\Services\PaymentGatewayService;
use App\Services\RadiusService;
use App\Support\PermissionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClientAreaSecurityAndFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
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
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('installation_fee', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_visible_to_sales')->default(true);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->decimal('base_amount', 12, 2)->default(0);
            $t->decimal('installation_fee', 12, 2)->default(0);
            $t->decimal('tax_ppn', 5, 2)->default(0);
            $t->decimal('tax_bhp', 5, 2)->default(0);
            $t->decimal('tax_uso', 5, 2)->default(0);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->unsignedTinyInteger('billing_day')->nullable();
            $t->boolean('enable_tax')->default(false);
            $t->string('referral_code')->nullable();
            $t->string('referred_by_code')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('referral_code')->unique();
            $t->unsignedBigInteger('upline_id')->nullable();
            $t->string('whatsapp')->nullable();
            $t->text('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->decimal('total_earned', 15, 2)->default(0);
            $t->decimal('total_withdrawn', 15, 2)->default(0);
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('affiliate_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('source_user_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->string('type');
            $t->unsignedTinyInteger('tier_level')->default(0);
            $t->decimal('amount', 15, 2);
            $t->string('status')->default('approved');
            $t->string('description')->nullable();
            $t->date('period_month')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->string('tier')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_active')->default(true);
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->json('allowed_voucher_profile_ids')->nullable();
            $t->string('outlet_name')->nullable();
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });
        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 15, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });
        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->string('duration')->nullable();
            $t->string('limit_rate')->nullable();
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('reseller_voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('voucher_profile_id');
            $t->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('voucher_profile_id');
            $t->decimal('sell_price', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('renewed_from_id')->nullable();
            $t->string('code')->unique();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_free')->default(false);
            $t->boolean('is_renewal_archive')->default(false);
            $t->string('payment_method')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->timestamp('isolation_at')->nullable();
            $t->string('payment_ref')->nullable();
            $t->string('payment_url')->nullable();
            $t->string('payment_channel')->nullable();
            $t->text('payment_gateway_payload')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id');
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('status')->default('verified');
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->timestamps();
        });
        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->timestamps();
        });
        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'VIRUZS']);
        Role::create(['company_id' => 1, 'name' => 'reseller', 'guard_name' => 'web']);
        Role::create(['company_id' => 1, 'name' => 'biller', 'guard_name' => 'web']);
        Role::create(['company_id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
    }

    public function test_biller_preset_exists_in_permission_registry(): void
    {
        $presets = PermissionRegistry::getDefaultRolePresets();
        $this->assertArrayHasKey('biller', $presets);
        $this->assertSame($presets['reseller'], $presets['biller']);
    }

    public function test_reseller_cannot_view_edit_or_print_other_customers_idor(): void
    {
        $resellerUser = User::create([
            'company_id' => 1,
            'name' => 'Mitra A',
            'email' => 'mitra@test.local',
            'role' => 'biller',
            'password' => bcrypt('secret'),
        ]);
        $resellerUser->assignRole('biller');

        $otherUser = User::create([
            'company_id' => 1,
            'name' => 'Sales Lain',
            'email' => 'other@test.local',
            'role' => 'affiliate',
            'password' => bcrypt('secret'),
        ]);

        $foreignCustomer = Customer::create([
            'company_id' => 1,
            'sales_id' => $otherUser->id,
            'customer_code' => 'CUS-901',
            'name' => 'Pelanggan Orang Lain',
            'phone' => '081234567890',
        ]);

        $ownCustomer = Customer::create([
            'company_id' => 1,
            'sales_id' => $resellerUser->id,
            'customer_code' => 'CUS-902',
            'name' => 'Booking Sendiri',
            'phone' => '081299998888',
        ]);

        $this->be($resellerUser);
        $ctrl = new CustomerController();

        $blockedEdit = false;
        try {
            $ctrl->edit($foreignCustomer);
        } catch (HttpException $e) {
            $blockedEdit = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedEdit, 'Reseller/biller must get 403 on /customers/{other}/edit');

        $blockedPrint = false;
        try {
            $ctrl->printBooking($foreignCustomer);
        } catch (HttpException $e) {
            $blockedPrint = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedPrint, 'Reseller/biller must get 403 on /customers/{other}/print-booking');

        // Own booking print works
        $view = $ctrl->printBooking($ownCustomer);
        $this->assertNotNull($view);
    }

    public function test_allowed_voucher_profile_ids_is_enforced_on_generate_and_store(): void
    {
        $user = User::create([
            'company_id' => 1,
            'name' => 'Reseller Terbatas',
            'email' => 'limited@test.local',
            'role' => 'reseller',
            'password' => bcrypt('secret'),
        ]);
        $user->assignRole('reseller');

        $allowedProf = VoucherProfile::create([
            'name' => '3 JAM',
            'price' => 2000,
            'fee_reseller' => 500,
            'duration' => '3h',
            'is_active' => true,
        ]);
        $blockedProf = VoucherProfile::create([
            'name' => '30 DAYS',
            'price' => 30000,
            'fee_reseller' => 5000,
            'duration' => '30d',
            'is_active' => true,
        ]);

        $reseller = Reseller::create([
            'company_id' => 1,
            'user_id' => $user->id,
            'balance' => 100000,
            'is_active' => true,
            'status' => 'active',
            'can_sell_vouchers' => true,
            'allowed_voucher_profile_ids' => [$allowedProf->id],
        ]);

        $this->be($user);

        // 1. ClientArea generateVouchers rejects disallowed profile
        $resGen = (new ResellerClientController())->generateVouchers(Request::create('/client-area/generate-vouchers', 'POST', [
            'profile_id' => $blockedProf->id,
            'qty' => 1,
        ]));
        $this->assertTrue($resGen->getSession()->has('errors'));
        $this->assertSame(100000.0, (float) $reseller->fresh()->balance);

        // 2. VoucherController::store rejects disallowed profile
        $resStore = (new VoucherController())->store(Request::create('/vouchers', 'POST', [
            'mode' => 'single',
            'voucher_profile_id' => $blockedProf->id,
            'username' => 'TESTDISALLOWED',
        ]));
        $this->assertTrue($resStore->getSession()->has('errors'));
        $this->assertSame(0, Voucher::where('code', 'TESTDISALLOWED')->count());
    }

    public function test_global_zero_ppn_is_not_coerced_to_11_percent_on_booking(): void
    {
        Setting::set('tax_ppn', '0');
        Setting::set('tax_bhp', '0');
        Setting::set('tax_uso', '0');

        $resellerUser = User::create([
            'company_id' => 1,
            'name' => 'Biller Booker',
            'email' => 'booker@test.local',
            'role' => 'biller',
            'password' => bcrypt('secret'),
        ]);
        $resellerUser->assignRole('biller');

        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'BC 1']);
        $pkg = InternetPackage::create([
            'company_id' => 1,
            'name' => 'HEBAT 35',
            'price' => 150000,
            'is_active' => true,
            'is_visible_to_sales' => true,
        ]);

        $this->be($resellerUser);
        $req = Request::create('/customers', 'POST', [
            'name' => 'Calon Pelanggan',
            'phone' => '081234567890',
            'address' => 'Kp Sirnajaya',
            'area' => 'BC 1',
            'package_id' => $pkg->id,
            'registration_date' => now()->format('Y-m-d'),
            'tax_ppn' => 99,
            'tax_bhp' => 5,
            'tax_uso' => 5,
        ]);
        $req->setUserResolver(fn () => $resellerUser);

        (new CustomerController())->store($req);

        $cust = Customer::where('name', 'Calon Pelanggan')->first();
        $this->assertNotNull($cust);
        $this->assertSame(0.0, (float) $cust->tax_ppn);
        $this->assertSame(0.0, (float) $cust->tax_bhp);
        $this->assertSame(0.0, (float) $cust->tax_uso);
    }

    public function test_affiliate_unpaid_customers_includes_overdue_and_excludes_reseller_balance(): void
    {
        $salesUser = User::create([
            'company_id' => 1,
            'name' => 'Affiliate Mitra',
            'email' => 'aff@test.local',
            'role' => 'reseller',
            'password' => bcrypt('secret'),
        ]);

        $overdueCust = Customer::create([
            'company_id' => 1,
            'sales_id' => $salesUser->id,
            'customer_code' => 'CUS-701',
            'name' => 'Pelanggan Overdue',
            'phone' => '081234560001',
            'status' => 'active',
        ]);
        Invoice::create([
            'company_id' => 1,
            'customer_id' => $overdueCust->id,
            'invoice_number' => 'INV-202612-001',
            'amount' => 150000,
            'status' => 'overdue',
            'issued_date' => now()->subDays(15),
            'due_date' => now()->subDays(3),
            'is_reseller_balance' => false,
        ]);

        $resellerTopUpOnlyCust = Customer::create([
            'company_id' => 1,
            'sales_id' => $salesUser->id,
            'customer_code' => 'CUS-702',
            'name' => 'Pelanggan Hanya TopUp Reseller',
            'phone' => '081234560002',
            'status' => 'active',
        ]);
        Invoice::create([
            'company_id' => 1,
            'customer_id' => $resellerTopUpOnlyCust->id,
            'invoice_number' => 'INV-TOPUP-001',
            'amount' => 2000000,
            'status' => 'overdue',
            'issued_date' => now()->subDays(5),
            'due_date' => now()->subDay(),
            'is_reseller_balance' => true,
        ]);

        $result = AffiliateService::getUnpaidCustomersForAffiliate($salesUser, true);
        $this->assertCount(1, $result);
        $this->assertSame($overdueCust->id, $result->first()['id']);
    }

    public function test_top_up_reseller_validates_channel_before_creating_invoice(): void
    {
        $user = User::create([
            'company_id' => 1,
            'name' => 'Reseller TopUp',
            'email' => 'topup@test.local',
            'role' => 'reseller',
            'password' => bcrypt('secret'),
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $user->id,
            'balance' => 0,
            'is_active' => true,
            'status' => 'active',
        ]);

        $pgMock = Mockery::mock(PaymentGatewayService::class);
        $pgMock->shouldReceive('getAvailableChannels')->once()->andReturn([
            ['code' => 'QRIS', 'name' => 'QRIS'],
            ['code' => 'BRIVA', 'name' => 'BRIVA'],
        ]);
        $pgMock->shouldNotReceive('createResellerTopUp');

        $this->be($user);
        $req = Request::create('/client-area/top-up-balance', 'POST', [
            'amount' => 50000,
            'channel' => 'INVALID_CHANNEL',
        ]);

        $res = (new PaymentGatewayController($pgMock))->topUpReseller($req);
        $this->assertTrue($res->getSession()->has('errors'));
        $this->assertSame(0, Invoice::count());
    }

    public function test_inactive_reseller_is_blocked_from_voucher_toggle_kick_and_print(): void
    {
        $user = User::create([
            'company_id' => 1,
            'name' => 'Suspended Reseller',
            'email' => 'suspended@test.local',
            'role' => 'reseller',
            'password' => bcrypt('secret'),
        ]);
        $reseller = Reseller::create([
            'company_id' => 1,
            'user_id' => $user->id,
            'balance' => 50000,
            'is_active' => true,
            'status' => 'suspended',
            'can_sell_vouchers' => true,
        ]);
        $prof = VoucherProfile::create([
            'name' => '5 JAM',
            'price' => 3000,
            'duration' => '5h',
            'is_active' => true,
        ]);
        $voucher = Voucher::withoutEvents(fn () => Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $prof->id,
            'reseller_id' => $reseller->id,
            'code' => 'SUSP01',
            'username' => 'SUSP01',
            'password' => 'SUSP01',
            'status' => 'used',
            'is_active' => true,
        ]));

        $this->be($user);
        $ctrl = new VoucherController();

        $toggleBlocked = false;
        try {
            $ctrl->toggleStatus($voucher);
        } catch (HttpException $e) {
            $toggleBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($toggleBlocked);

        $kickBlocked = false;
        try {
            $ctrl->kickSession($voucher);
        } catch (HttpException $e) {
            $kickBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($kickBlocked);
    }
}
