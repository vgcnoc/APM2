<?php

namespace Tests\Feature;

use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Reseller;
use App\Models\User;
use App\Services\AffiliateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ResellerAffiliateBookingTest extends TestCase
{
    private Area $area;
    private InternetPackage $salesPackage;
    private InternetPackage $voucherPackage;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('tagline')->nullable();
            $t->string('logo_url')->nullable();
            $t->string('favicon_url')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('website')->nullable();
            $t->string('status')->default('active');
            $t->text('allowed_modules')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS',
            'code' => 'VRS',
            'is_holding' => true,
            'status' => 'active',
        ]);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('reseller');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('booking_fee', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('employment_status')->default('aktif');
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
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
            $t->string('description')->nullable();
            $t->string('address')->nullable();
            $t->text('coverage_villages')->nullable();
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(150000);
            $t->decimal('installation_fee', 15, 2)->default(100000);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_visible_to_sales')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('customer_code')->nullable()->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->decimal('base_amount', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('status')->default('booking');
            $t->string('service_status')->default('berbayar');
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->unsignedTinyInteger('billing_day')->nullable();
            $t->boolean('enable_tax')->default(false);
            $t->decimal('tax_ppn', 5, 2)->default(0);
            $t->decimal('tax_bhp', 5, 2)->default(0);
            $t->decimal('tax_uso', 5, 2)->default(0);
            $t->text('notes')->nullable();
            $t->string('identity_photo')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('master_id')->nullable();
            $t->string('tier')->default('regular');
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->unsignedBigInteger('company_id')->nullable();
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

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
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

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        $this->area = Area::create(['name' => 'BC 1', 'company_id' => 1]);
        $this->salesPackage = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Home 20 Mbps',
            'price' => 150000,
            'installation_fee' => 100000,
            'is_active' => true,
            'is_visible_to_sales' => true,
        ]);
        $this->voucherPackage = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Paket Voucher 3 Jam',
            'price' => 2000,
            'installation_fee' => 0,
            'is_active' => true,
            'is_visible_to_sales' => true,
        ]);
    }

    public function test_active_reseller_and_biller_are_allowed_into_affiliate_portal_as_external_partners(): void
    {
        $resellerUser = User::create([
            'name' => 'Reseller Konter Maju',
            'email' => 'reseller@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'user_id' => $resellerUser->id,
            'is_active' => true,
            'status' => 'active',
        ]);

        $billerUser = User::create([
            'name' => 'Loket Biller Jaya',
            'email' => 'biller@test.local',
            'password' => bcrypt('secret'),
            'role' => 'biller',
            'is_active' => true,
        ]);

        $customerResellerUser = User::create([
            'name' => 'Pelanggan Reseller',
            'email' => 'cust-reseller@test.local',
            'password' => bcrypt('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $cust = Customer::create([
            'user_id' => $customerResellerUser->id,
            'name' => 'Pelanggan Reseller',
            'is_reseller' => true,
            'status' => 'active',
        ]);
        Reseller::create([
            'customer_id' => $cust->id,
            'is_active' => true,
            'status' => 'active',
        ]);

        $pureCustomerUser = User::create([
            'name' => 'Pelanggan Biasa',
            'email' => 'customer@test.local',
            'password' => bcrypt('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);

        $inactiveResellerUser = User::create([
            'name' => 'Reseller Nonaktif',
            'email' => 'inactive-reseller@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'user_id' => $inactiveResellerUser->id,
            'is_active' => false,
            'status' => 'pending',
        ]);

        $this->assertTrue(AffiliateService::canAccessPortal($resellerUser));
        $this->assertTrue(AffiliateService::isResellerPartner($resellerUser));
        $this->assertFalse(AffiliateService::isInternalEmployee($resellerUser));

        $this->assertTrue(AffiliateService::canAccessPortal($billerUser));
        $this->assertTrue(AffiliateService::isResellerPartner($billerUser));
        $this->assertFalse(AffiliateService::isInternalEmployee($billerUser));

        $this->assertTrue(AffiliateService::canAccessPortal($customerResellerUser));
        $this->assertTrue(AffiliateService::isResellerPartner($customerResellerUser));

        $this->assertFalse(AffiliateService::canAccessPortal($pureCustomerUser));
        $this->assertFalse(AffiliateService::canAccessPortal($inactiveResellerUser));
    }

    public function test_active_reseller_can_open_affiliate_booking_form_and_create_booking_earning_wallet_commission(): void
    {
        $resellerUser = User::create([
            'name' => 'Budi Reseller',
            'email' => 'budi.reseller@test.local',
            'phone' => '081234567890',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'user_id' => $resellerUser->id,
            'is_active' => true,
            'status' => 'active',
        ]);

        $createResponse = $this->actingAs($resellerUser)->get(route('affiliate.booking.create'));
        $createResponse->assertOk();
        $createResponse->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Customers/Create')
            ->where('affiliatePortal', true)
            ->where('isAffiliate', true)
            ->has('sales', 1)
            ->where('sales.0.id', $resellerUser->id)
            ->has('packages', 1)
            ->where('packages.0.id', $this->salesPackage->id)
        );

        $storeResponse = $this->actingAs($resellerUser)->post(route('affiliate.booking.store'), [
            'name' => 'Calon Pelanggan Baru',
            'phone' => '081299998888',
            'address' => 'Jl. Merdeka No. 10, Desa Sirnajaya, Kec. Sukamakmur',
            'area' => 'BC 1',
            'package_id' => $this->salesPackage->id,
            'registration_date' => '2026-12-18',
            'service_status' => 'gratis', // must be overridden to berbayar
            'is_reseller' => true,         // must be overridden to false
            'sales_id' => 999999,          // must be overridden to auth user
        ]);

        $storeResponse->assertRedirect(route('affiliate.dashboard'));

        $customer = Customer::where('name', 'Calon Pelanggan Baru')->first();
        $this->assertNotNull($customer);
        $this->assertSame($resellerUser->id, $customer->sales_id);
        $this->assertSame('berbayar', $customer->service_status);
        $this->assertFalse((bool) $customer->is_reseller);
        $this->assertSame('booking', $customer->status);

        // Activate customer and record booking commission
        $customer->update([
            'status' => 'active',
            'activation_date' => '2026-12-18',
        ]);

        $commission = AffiliateService::recordBookingCommission($customer);
        $this->assertNotNull($commission);
        $this->assertSame('approved', $commission->status);
        $this->assertEquals(35000.0, (float) $commission->amount);

        $profile = AffiliateProfile::where('user_id', $resellerUser->id)->first();
        $this->assertNotNull($profile);
        $this->assertEquals(35000.0, (float) $profile->balance);
        $this->assertEquals(35000.0, (float) $profile->total_earned);
        $this->assertSame(1, AffiliateCommission::where('affiliate_id', $resellerUser->id)->count());
    }

    public function test_pure_customer_and_inactive_reseller_are_blocked_from_affiliate_booking(): void
    {
        $pureCustomer = User::create([
            'name' => 'Pelanggan Biasa',
            'email' => 'plain@test.local',
            'password' => bcrypt('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->actingAs($pureCustomer)
            ->get(route('affiliate.booking.create'))
            ->assertForbidden();

        $this->actingAs($pureCustomer)
            ->post(route('affiliate.booking.store'), [
                'name' => 'Forbidden Booking',
                'phone' => '081200001111',
                'address' => 'Alamat',
                'area' => 'BC 1',
                'package_id' => $this->salesPackage->id,
                'registration_date' => '2026-12-18',
            ])
            ->assertForbidden();

        $inactiveReseller = User::create([
            'name' => 'Reseller Pending',
            'email' => 'pending-reseller@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'user_id' => $inactiveReseller->id,
            'is_active' => false,
            'status' => 'pending',
        ]);

        $this->actingAs($inactiveReseller)
            ->get(route('affiliate.booking.create'))
            ->assertForbidden();

        $this->actingAs($inactiveReseller)
            ->post(route('affiliate.booking.store'), [
                'name' => 'Inactive Reseller Booking',
                'phone' => '081200002222',
                'address' => 'Alamat',
                'area' => 'BC 1',
                'package_id' => $this->salesPackage->id,
                'registration_date' => '2026-12-18',
            ])
            ->assertForbidden();
    }
}
