<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerAreaController;
use App\Http\Controllers\CustomerController;
use App\Http\Middleware\EnsureAffiliatePortalAccess;
use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AffiliateService;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomerPortalAffiliateBookingTest extends TestCase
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
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('logo_path')->nullable();
            $t->text('official_banks')->nullable();
            $t->string('status')->default('active');
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('customer');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('affiliate_code')->nullable();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->integer('speed_mbps')->default(10);
            $t->integer('price')->default(150000);
            $t->integer('installation_fee')->default(150000);
            $t->text('area_installation_fees')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_visible_to_sales')->default(true);
            $t->boolean('is_promo')->default(false);
            $t->integer('promo_price')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('customer_code')->unique()->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->decimal('base_amount', 15, 2)->default(150000);
            $t->decimal('installation_fee', 15, 2)->default(150000);
            $t->decimal('tax_ppn', 8, 2)->default(0);
            $t->decimal('tax_bhp', 8, 2)->default(0);
            $t->decimal('tax_uso', 8, 2)->default(0);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->boolean('is_prorata')->default(false);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('verified');
            $t->timestamps();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('referral_code')->unique();
            $t->unsignedBigInteger('upline_id')->nullable();
            $t->string('whatsapp')->nullable();
            $t->text('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->integer('balance')->default(0);
            $t->integer('total_earned')->default(0);
            $t->integer('total_withdrawn')->default(0);
            $t->string('status')->default('active');
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('affiliate_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('source_user_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->string('type')->default('booking');
            $t->integer('tier_level')->default(0);
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('approved');
            $t->string('description')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('status_before')->nullable();
            $t->text('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Company::create(['id' => 1, 'name' => 'VIRUZS Global']);
        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'BC 1']);
    }

    public function test_active_customer_can_access_affiliate_booking_and_receive_wallet_commission(): void
    {
        $pkg = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Home 10M',
            'speed_mbps' => 10,
            'price' => 150000,
            'installation_fee' => 100000,
            'is_active' => true,
            'is_visible_to_sales' => true,
        ]);

        $custUser = User::create([
            'company_id' => 1,
            'name' => 'Sandi Pelanggan',
            'email' => 'sandi@customer.local',
            'phone' => '08123456789',
            'password' => Hash::make('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        Role::create(['company_id' => 1, 'name' => 'customer', 'guard_name' => 'web']);
        $custUser->assignRole('customer');

        Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-001844',
            'name' => 'Sandi Pelanggan',
            'email' => 'sandi@customer.local',
            'phone' => '08123456789',
            'area_id' => 1,
            'area' => 'BC 1',
            'package_id' => $pkg->id,
            'user_id' => $custUser->id,
            'status' => 'active',
        ]);

        $this->assertTrue(AffiliateService::isCustomerPartner($custUser));
        $this->assertTrue(AffiliateService::canAccessPortal($custUser));
        $this->assertTrue(AffiliateService::isAffiliateAccount($custUser));
        $this->assertFalse(AffiliateService::isInternalEmployee($custUser));

        // Dashboard renders affiliateSummary and provisions AffiliateProfile automatically
        $this->actingAs($custUser);
        $radiusMock = Mockery::mock(RadiusService::class);
        $radiusMock->shouldReceive('isHotspotPackageCustomer')->andReturn(false);

        $dashResponse = app(CustomerAreaController::class)->dashboard($radiusMock);
        $reflection = new \ReflectionProperty($dashResponse, 'props');
        $reflection->setAccessible(true);
        $props = $reflection->getValue($dashResponse);

        $this->assertNotNull($props['affiliateSummary']);
        $this->assertSame(0, $props['affiliateSummary']['booked_count']);
        $this->assertNotEmpty($props['affiliateSummary']['referral_code']);

        // Store a new customer booking as the logged-in customer via affiliate booking flow
        $req = Request::create('/affiliate/booking', 'POST', [
            'name' => 'Tetangga Baru',
            'phone' => '081299900011',
            'email' => 'tetangga@customer.local',
            'address' => 'Kp. Baru RT 01/02',
            'area' => 'BC 1',
            'package_id' => $pkg->id,
            'registration_date' => '2026-12-19',
            // Attempt to spoof free service & another sales_id: must be overridden!
            'service_status' => 'gratis',
            'sales_id' => 9999,
            'is_reseller' => true,
        ]);
        $req->setUserResolver(fn () => $custUser);
        $route = (new \Illuminate\Routing\Route('POST', '/affiliate/booking', []))->name('affiliate.booking.store');
        $route->bind($req);
        $req->setRouteResolver(fn () => $route);

        $storeRes = app(CustomerController::class)->store($req);
        $this->assertTrue($storeRes->isRedirect());

        $newBooked = Customer::withoutGlobalScopes()->where('email', 'tetangga@customer.local')->firstOrFail();
        $this->assertSame('booking', $newBooked->status);
        $this->assertSame($custUser->id, (int) $newBooked->sales_id);
        $this->assertSame('berbayar', $newBooked->service_status);
        $this->assertFalse((bool) $newBooked->is_reseller);
        $this->assertSame($props['affiliateSummary']['referral_code'], $newBooked->referral_code);

        // Simulate activation and verify commission goes to Customer's AffiliateProfile wallet
        $newBooked->update([
            'status' => 'active',
            'activation_date' => '2026-12-19',
        ]);
        $comm = AffiliateService::recordBookingCommission($newBooked->fresh());
        $this->assertNotNull($comm);
        $this->assertSame('approved', $comm->status);
        $this->assertSame(35000.0, (float) AffiliateProfile::where('user_id', $custUser->id)->value('balance'));
    }

    public function test_terminated_customer_is_blocked_from_affiliate_portal_and_booking(): void
    {
        $terminatedUser = User::create([
            'company_id' => 1,
            'name' => 'Ex Pelanggan',
            'email' => 'ex@customer.local',
            'password' => Hash::make('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-999999',
            'name' => 'Ex Pelanggan',
            'email' => 'ex@customer.local',
            'user_id' => $terminatedUser->id,
            'status' => 'terminated',
        ]);

        $this->assertFalse(AffiliateService::isCustomerPartner($terminatedUser));
        $this->assertFalse(AffiliateService::canAccessPortal($terminatedUser));

        $req = Request::create('/affiliate/booking/create', 'GET');
        $req->setUserResolver(fn () => $terminatedUser);

        $middleware = new EnsureAffiliatePortalAccess();
        try {
            $middleware->handle($req, fn () => response('ok'));
            $this->fail('Terminated customer must receive 403 from EnsureAffiliatePortalAccess.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
