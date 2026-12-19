<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerAreaController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerIsolationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SubscriptionTermsController;
use App\Http\Controllers\TicketController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAgreement;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Ont;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SubscriptionTermsTemplate;
use App\Models\Ticket;
use App\Models\User;
use App\Services\PaymentGatewayService;
use App\Support\PermissionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomerPortalSecurityAndFixesTest extends TestCase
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
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('logo_url')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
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
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->nullable();
            $t->boolean('is_active')->default(true);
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
            $t->integer('speed_mbps')->nullable();
            $t->integer('shared_device')->nullable();
            $t->decimal('price', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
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
            $t->decimal('base_amount', 12, 2)->default(0);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('connection_disabled')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->boolean('billing_isolation_pending')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('status')->default('installed');
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->string('outlet_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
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
            $t->date('promise_date')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('payment_ref')->nullable();
            $t->string('payment_url')->nullable();
            $t->string('payment_channel')->nullable();
            $t->text('payment_gateway_payload')->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('payment_method')->nullable();
            $t->string('payment_channel')->nullable();
            $t->date('payment_date')->nullable();
            $t->string('reference_number')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_image')->nullable();
            $t->string('status')->default('verified');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->timestamps();
        });
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->string('ticket_number')->nullable();
            $t->string('category')->nullable();
            $t->string('priority')->default('medium');
            $t->string('status')->default('open');
            $t->string('subject');
            $t->text('description');
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->timestamps();
        });
        Schema::create('subscription_terms_templates', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('type')->default('all');
            $t->text('content');
            $t->boolean('requires_employee_signature')->default(true);
            $t->boolean('requires_customer_signature')->default(true);
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('customer_agreements', function (Blueprint $t) {
            $t->id();
            $t->string('agreement_number')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('terms_template_id')->nullable();
            $t->string('stage')->default('booking');
            $t->string('title')->nullable();
            $t->text('content_snapshot')->nullable();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone')->nullable();
            $t->text('customer_signature')->nullable();
            $t->timestamp('customer_signed_at')->nullable();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('employee_name')->nullable();
            $t->text('employee_signature')->nullable();
            $t->timestamp('employee_signed_at')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->string('status')->default('signed');
            $t->text('notes')->nullable();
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

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'VIRUZS Pusat', 'is_holding' => true, 'status' => 'active'],
            ['id' => 2, 'name' => 'VIRUZS Cabang 2', 'is_holding' => false, 'status' => 'active'],
        ]);

        Role::create(['company_id' => 1, 'name' => 'customer', 'guard_name' => 'web']);
        Role::create(['company_id' => 1, 'name' => 'pelanggan', 'guard_name' => 'web']);
        Role::create(['company_id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        Role::create(['company_id' => 2, 'name' => 'admin', 'guard_name' => 'web']);
    }

    public function test_customer_and_pelanggan_presets_are_empty_and_do_not_escalate(): void
    {
        $presets = PermissionRegistry::getDefaultRolePresets();
        $this->assertArrayHasKey('customer', $presets);
        $this->assertArrayHasKey('pelanggan', $presets);
        $this->assertSame([], $presets['customer']);
        $this->assertSame([], $presets['pelanggan']);

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Admin',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'password' => bcrypt('secret'),
        ]);
        $this->be($admin);

        $customerRole = Role::where('name', 'customer')->firstOrFail();
        $req = Request::create('/roles/' . $customerRole->id . '/apply-preset', 'POST', ['preset' => 'customer']);
        $req->setUserResolver(fn () => $admin);

        (new RoleController())->applyPreset($req, $customerRole);

        $this->assertCount(0, $customerRole->fresh()->permissions);
    }

    public function test_customer_billing_page_and_ont_serial_render_without_undefined_variable(): void
    {
        $pkg = InternetPackage::create(['company_id' => 2, 'name' => 'HEBAT 35', 'speed_mbps' => 35, 'price' => 150000]);
        $area = Area::create(['company_id' => 2, 'name' => 'BC 2']);

        $user = User::create([
            'company_id' => 2,
            'name' => 'Pelanggan Cabang',
            'email' => 'pelanggan@test.local',
            'role' => 'customer',
            'password' => bcrypt('secret'),
        ]);
        $cust = Customer::create([
            'company_id' => 2,
            'user_id' => $user->id,
            'area_id' => $area->id,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-201',
            'name' => 'Pelanggan Cabang',
            'phone' => '081234567890',
            'status' => 'active',
            'base_amount' => 150000,
        ]);
        Ont::create([
            'company_id' => 2,
            'customer_id' => $cust->id,
            'serial_number' => 'ZTEGC001122',
            'brand' => 'ZTE',
            'model' => 'F670L',
            'wifi_ssid' => 'WIFI-TES',
            'wifi_password' => 'rahasia123',
        ]);
        Invoice::create([
            'company_id' => 2,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202612-201',
            'amount' => 150000,
            'status' => 'unpaid',
            'issued_date' => now()->subDays(5),
            'due_date' => now()->addDays(5),
            'is_reseller_balance' => false,
        ]);

        $this->be($user);
        $ctrl = new CustomerAreaController();
        $res = $ctrl->billing();
        $this->assertInstanceOf(\Inertia\Response::class, $res);

        $dash = $ctrl->dashboard(app(\App\Services\RadiusService::class));
        $ref = new \ReflectionClass($dash);
        $propsProp = $ref->getProperty('props');
        $propsProp->setAccessible(true);
        $props = $propsProp->getValue($dash);

        $this->assertSame('ZTEGC001122', $props['customer']['ont']['sn']);
        $this->assertSame('ZTEGC001122', $props['customer']['ont']['serial_number']);
        $this->assertSame('ZTE F670L', $props['customer']['ont']['merk_type']);
    }

    public function test_ticket_and_agreement_idor_blocked_for_customers(): void
    {
        $custUser = User::create([
            'company_id' => 1,
            'name' => 'Cust Satu',
            'email' => 'cust1@test.local',
            'role' => 'pelanggan',
            'password' => bcrypt('secret'),
        ]);
        $otherCust = Customer::create([
            'company_id' => 2,
            'customer_code' => 'CUS-OTHER',
            'name' => 'Pelanggan Cabang 2',
            'status' => 'active',
        ]);
        $ownCust = Customer::create([
            'company_id' => 1,
            'user_id' => $custUser->id,
            'customer_code' => 'CUS-OWN',
            'name' => 'Cust Satu',
            'status' => 'active',
        ]);

        $foreignAgreement = CustomerAgreement::create([
            'agreement_number' => 'SK-999',
            'customer_id' => $otherCust->id,
            'stage' => 'booking',
            'title' => 'S&K Rahasia',
            'content_snapshot' => 'Rahasia',
            'customer_name' => 'Pelanggan Cabang 2',
            'employee_name' => 'Admin',
        ]);

        $this->be($custUser);

        $reqTicket = Request::create('/tickets', 'GET');
        $reqTicket->setUserResolver(fn () => $custUser);
        $ticketBlocked = false;
        try {
            (new TicketController())->index($reqTicket);
        } catch (HttpException $e) {
            $ticketBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($ticketBlocked);

        $termsCtrl = new SubscriptionTermsController();
        $agreementBlocked = false;
        try {
            $termsCtrl->getCustomerAgreementData($otherCust, Request::create('/customers/' . $otherCust->id . '/agreements/current'));
        } catch (HttpException $e) {
            $agreementBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($agreementBlocked);

        $printBlocked = false;
        $reqPrint = Request::create('/agreements/' . $foreignAgreement->id . '/print');
        $reqPrint->setUserResolver(fn () => $custUser);
        $this->app->instance('request', $reqPrint);
        try {
            $termsCtrl->printAgreement($foreignAgreement->id);
        } catch (HttpException $e) {
            $printBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($printBlocked);

        // Own customer agreement read allowed
        $ownRes = $termsCtrl->getCustomerAgreementData($ownCust, tap(Request::create('/customers/' . $ownCust->id . '/agreements/current'), fn ($r) => $r->setUserResolver(fn () => $custUser)));
        $this->assertSame(200, $ownRes->getStatusCode());
    }

    public function test_payment_gateway_idor_double_charge_and_tripay_net_settlement(): void
    {
        $branchAdmin = User::create([
            'company_id' => 2,
            'name' => 'Admin Cabang 2',
            'email' => 'admin2@test.local',
            'role' => 'admin',
            'password' => bcrypt('secret'),
        ]);
        $holdingCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-H1',
            'name' => 'Cust Holding',
            'status' => 'suspended',
            'billing_isolated_at' => now()->subDay(),
        ]);
        $holdingInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $holdingCust->id,
            'invoice_number' => 'INV-202612-888',
            'amount' => 150000,
            'status' => 'unpaid',
            'issued_date' => now()->subDays(10),
            'due_date' => now()->subDays(2),
            'is_reseller_balance' => false,
        ]);

        // Branch 2 admin CANNOT checkout Holding (Company 1) invoice
        $this->be($branchAdmin);
        $pgCtrl = new PaymentGatewayController(app(PaymentGatewayService::class));
        $reqCheckout = Request::create('/payment-gateway/checkout', 'POST', [
            'invoice_id' => $holdingInvoice->id,
            'channel' => 'QRIS',
        ]);
        $reqCheckout->setUserResolver(fn () => $branchAdmin);

        $crossTenantBlocked = false;
        try {
            $pgCtrl->checkout($reqCheckout);
        } catch (HttpException $e) {
            $crossTenantBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($crossTenantBlocked);

        // Tripay webhook: total_amount=150000, amount_received=147000 (merchant fee) settles Holding invoice & releases isolation!
        Setting::set('pg_provider', 'tripay');
        Setting::set('pg_private_key', 'priv_key_123');
        Setting::set('pg_api_key', 'api_key_123');

        $payloadArr = [
            'reference' => 'DEV-TRIPAY-001',
            'merchant_ref' => 'INV-202612-888-1790000000',
            'payment_method' => 'QRIS',
            'status' => 'PAID',
            'total_amount' => 150000,
            'amount_received' => 147000,
        ];
        $rawBody = json_encode($payloadArr);
        $sig = hash_hmac('sha256', $rawBody, 'priv_key_123');
        $cbReq = Request::create('/api/payment-gateway/callback', 'POST', $payloadArr, [], [], [
            'HTTP_X_CALLBACK_SIGNATURE' => $sig,
        ], $rawBody);

        $cbRes = $pgCtrl->callback($cbReq);
        $this->assertSame(200, $cbRes->getStatusCode());
        $this->assertSame('paid', $holdingInvoice->fresh()->status);
        $this->assertSame('active', $holdingCust->fresh()->status);
        $this->assertNull($holdingCust->fresh()->billing_isolated_at);

        // Paid / zero-remaining invoice cannot create duplicate gateway transaction
        $pgService = app(PaymentGatewayService::class);
        $txFail = $pgService->createPaymentTransaction($holdingInvoice->fresh(), 'QRIS');
        $this->assertFalse($txFail['success']);
    }

    public function test_public_isolation_lookup_excludes_terminated_and_resellers(): void
    {
        $pkg = InternetPackage::create(['company_id' => 2, 'name' => 'VIP 50', 'speed_mbps' => 50, 'price' => 200000]);

        Customer::create([
            'company_id' => 2,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-OLD',
            'name' => 'Pelanggan Putus',
            'phone' => '081234569999',
            'status' => 'terminated',
        ]);
        $activeCust = Customer::create([
            'company_id' => 2,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-ACT',
            'name' => 'Pelanggan Aktif',
            'phone' => '081234569999',
            'status' => 'suspended',
        ]);

        $found = CustomerIsolationController::findCustomerByPublicQuery('081234569999');
        $this->assertNotNull($found);
        $this->assertSame($activeCust->id, $found->id);

        $data = CustomerIsolationController::getCustomerIsolationData($found);
        $this->assertSame('VIP 50', $data['customer']['package_name']);
        $this->assertSame('50 Mbps', $data['customer']['package_speed']);
    }

    public function test_realtime_api_blocks_customer_and_pelanggan_roles(): void
    {
        $pelanggan = User::create([
            'company_id' => 1,
            'name' => 'Pelanggan Biasa',
            'email' => 'p@test.local',
            'role' => 'pelanggan',
            'password' => bcrypt('secret'),
        ]);
        $this->be($pelanggan);

        $req = Request::create('/dashboard/realtime-api', 'GET');
        $req->setUserResolver(fn () => $pelanggan);

        $blocked = false;
        try {
            (new DashboardController())->realtimeApi($req);
        } catch (HttpException $e) {
            $blocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blocked);
    }

    public function test_user_sanitize_phone_and_create_account_handle_multi_number_customer_phone(): void
    {
        $this->assertSame('085794782898', User::sanitizePhone('085794782898, 08588136696334'));
        $this->assertSame('+6285794782898', User::sanitizePhone(' +62 857-9478-2898 / 08123456789 '));
        $this->assertSame('12345678901234567890', User::sanitizePhone('1234567890123456789012345'));
        $this->assertNull(User::sanitizePhone('   '));
        $this->assertSame('6285794782898', CustomerController::normalizeWaPhone('085794782898, 08588136696334'));

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin-phone-test@test.local',
            'role' => 'admin',
            'password' => bcrypt('secret'),
        ]);
        $this->be($admin);

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->boolean('is_free')->default(false);
            $t->timestamps();
        });

        $pkg = InternetPackage::create(['company_id' => 1, 'name' => 'Home 10M', 'speed_mbps' => 10, 'price' => 150000]);
        $customer = Customer::create([
            'company_id' => 1,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-001261',
            'name' => 'HELI',
            'email' => 'heli@gmail.com',
            'phone' => '085794782898, 08588136696334',
            'status' => 'active',
        ]);

        $controller = new CustomerController();
        $req = Request::create("/customers/{$customer->id}/create-account", 'POST', [
            'email' => 'heli@gmail.com',
            'password' => 'secret123',
            'send_wa' => '0',
        ]);
        $req->setLaravelSession(app('session.store'));
        $req->setUserResolver(fn () => $admin);

        $res = $controller->createAccount($req, $customer);
        $this->assertSame(302, $res->getStatusCode());

        $customer->refresh();
        $this->assertNotNull($customer->user_id);
        $user = User::findOrFail($customer->user_id);
        $this->assertSame('085794782898', $user->phone);
        $this->assertLessThanOrEqual(20, strlen((string) $user->phone));

        $flash = session('client_account_created');
        $this->assertIsArray($flash);
        $this->assertSame('6285794782898', $flash['phone']);

        // quickUpdate with two numbers must keep users.phone <= 20 chars
        $quReq = Request::create("/customers/{$customer->id}/quick-update", 'PATCH', [
            'phone' => '085881366963, 085794782898',
        ]);
        $quReq->setUserResolver(fn () => $admin);
        $quRes = $controller->quickUpdate($quReq, $customer);
        $this->assertSame(200, $quRes->getStatusCode());
        $this->assertSame('085881366963', $user->fresh()->phone);
        $this->assertSame('085881366963, 085794782898', $customer->fresh()->phone);
    }

    public function test_customer_portal_tutorial_video_download_serves_mp4(): void
    {
        $controller = new CustomerAreaController();
        $res = $controller->downloadTutorial();
        $this->assertSame(200, $res->getStatusCode());
        $this->assertStringContainsString('video/mp4', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('Tutorial-Lengkap-Portal-Pelanggan-VizBill.mp4', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_customer_portal_booking_tutorial_video_download_serves_mp4(): void
    {
        $controller = new CustomerAreaController();
        $res = $controller->downloadBookingTutorial();
        $this->assertSame(200, $res->getStatusCode());
        $this->assertStringContainsString('video/mp4', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('Tutorial-Cara-Booking-Portal-Pelanggan-VizBill.mp4', (string) $res->headers->get('Content-Disposition'));
    }
}
