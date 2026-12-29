<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Setting;
use App\Models\User;
use App\Services\AutoInvoiceWhatsAppService;
use App\Services\RadiusService;
use App\Services\WhatsAppGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActivationPortalAccountTest extends TestCase
{
    private User $admin;
    private Company $company;
    private InternetPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');
        Setting::clearCache();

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
            $t->string('subdomain')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->json('features')->nullable();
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
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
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
            $t->string('role')->default('customer');
            $t->boolean('is_active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('portal_initial_password')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('installing');
            $t->boolean('is_audited')->default(true);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('portal_affiliate_enabled')->default(true);
            $t->string('service_status')->default('berbayar');
            $t->decimal('base_amount', 12, 2)->default(150000);
            $t->decimal('installation_fee', 12, 2)->default(0);
            $t->string('psb_payment_status')->nullable();
            $t->string('psb_payment_method')->nullable();
            $t->timestamp('psb_paid_at')->nullable();
            $t->unsignedBigInteger('psb_received_by')->nullable();
            $t->unsignedBigInteger('psb_income_id')->nullable();
            $t->text('psb_notes')->nullable();
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->unsignedTinyInteger('billing_day')->nullable();
            $t->string('prorata_formula')->nullable();
            $t->string('isolate_mode')->nullable();
            $t->unsignedTinyInteger('isolate_days')->nullable();
            $t->unsignedTinyInteger('isolate_day')->nullable();
            $t->string('isolate_time')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->decimal('tax_ppn', 5, 2)->default(0);
            $t->decimal('tax_bhp', 5, 2)->default(0);
            $t->decimal('tax_uso', 5, 2)->default(0);
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('vlan_mode')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('access_mode')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('ip_login')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->unsignedTinyInteger('period_month')->nullable();
            $t->unsignedSmallInteger('period_year')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->dateTime('due_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->date('issued_date')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('type')->nullable();
            $t->string('status')->default('scheduled');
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
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action')->nullable();
            $t->string('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('affiliates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('code')->nullable();
            $t->string('name')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });
        Schema::create('installations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });
        Schema::create('financial_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('type')->nullable();
            $t->string('category')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->text('description')->nullable();
            $t->date('transaction_date')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('master_fees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name')->nullable();
            $t->string('type')->nullable();
            $t->decimal('nominal', 12, 2)->default(0);
            $t->string('mode')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('pgk_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->timestamps();
        });
        Schema::create('pgs_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->timestamps();
        });
        Schema::create('target_market_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name')->nullable();
            $t->boolean('is_active')->default(false);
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
        \App\Models\CompanySetting::create([
            'company_id' => $this->company->id,
            'key' => 'feature_ftth_required',
            'value' => '0',
        ]);

        $this->package = InternetPackage::create([
            'company_id' => $this->company->id,
            'name' => 'INTERNET HEBAT 20 MBPS',
            'price' => 165000,
        ]);

        $this->admin = User::create([
            'company_id' => $this->company->id,
            'name' => 'Super Admin',
            'email' => 'admin@viruzs.net',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Allow Gate checks for the authenticated admin in testing without Spatie tables
        Gate::before(fn ($user) => $user->id === $this->admin->id ? true : null);

        // Stub RadiusService so activation tests stay offline & deterministic
        $radiusStub = $this->createMock(RadiusService::class);
        $this->app->instance(RadiusService::class, $radiusStub);
    }

    public function test_activation_creates_portal_account_syncs_auto_invoice_and_sends_wa(): void
    {
        $sentWa = [];
        $waMock = $this->createMock(WhatsAppGatewayService::class);
        $waMock->method('sendMessage')->willReturnCallback(function (string $phone, string $msg) use (&$sentWa) {
            $sentWa[] = ['phone' => $phone, 'message' => $msg];
            return ['success' => true];
        });
        $this->app->instance(WhatsAppGatewayService::class, $waMock);

        $customer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-009001',
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'status' => 'installing',
            'is_audited' => true,
            'base_amount' => 165000,
            'installation_fee' => 0,
        ]);

        $response = $this->actingAs($this->admin)
            ->withoutExceptionHandling()
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$customer->id}/activate", [
                'activation_date' => '2026-12-29',
                'billing_type' => 'pascabayar',
                'service_status' => 'berbayar',
                'enable_tax' => false,
                'psb_payment_status' => 'free',
                'create_portal_account' => true,
                'portal_email' => 'Budi.Aktif@Pelanggan.Viruzs.Net ',
                'portal_password' => 'vzTest88',
                'portal_send_wa' => true,
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertNotNull($customer->user_id);
        $this->assertSame('budi.aktif@pelanggan.viruzs.net', $customer->email);

        $portalUser = User::find($customer->user_id);
        $this->assertNotNull($portalUser);
        $this->assertSame('budi.aktif@pelanggan.viruzs.net', $portalUser->email);
        $this->assertSame('customer', $portalUser->role);
        $this->assertTrue((bool) $portalUser->is_active);
        $this->assertTrue(Hash::check('vzTest88', $portalUser->password));

        // Verify encrypted portal_initial_password is stored & synced with AutoInvoiceWhatsAppService
        $this->assertNotEmpty($customer->portal_initial_password);
        $this->assertSame('vzTest88', Crypt::decryptString($customer->portal_initial_password));

        $resolved = app(AutoInvoiceWhatsAppService::class)->resolveCustomerPortalCredentials($customer, (int) $this->company->id);
        $this->assertSame('budi.aktif@pelanggan.viruzs.net', $resolved['username']);
        $this->assertSame('vzTest88', $resolved['password']);

        // Verify WA notification sent containing credentials
        $this->assertCount(1, $sentWa);
        $this->assertSame('6281234567890', $sentWa[0]['phone']);
        $this->assertStringContainsString('budi.aktif@pelanggan.viruzs.net', $sentWa[0]['message']);
        $this->assertStringContainsString('vzTest88', $sentWa[0]['message']);
    }

    public function test_activation_rejects_protected_staff_email_without_activating_customer(): void
    {
        $customer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-009002',
            'name' => 'Pelanggan Uji Staf',
            'phone' => '081234567891',
            'status' => 'installing',
            'is_audited' => true,
            'base_amount' => 165000,
        ]);

        $response = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$customer->id}/activate", [
                'activation_date' => '2026-12-29',
                'create_portal_account' => true,
                'portal_email' => 'admin@viruzs.net',
                'portal_password' => 'hackPass99',
            ]);

        $response->assertSessionHasErrors('portal_email');

        $customer->refresh();
        $this->assertSame('installing', $customer->status);
        $this->assertNull($customer->user_id);

        $this->admin->refresh();
        $this->assertTrue(Hash::check('secret123', $this->admin->password));
        $this->assertSame('admin', $this->admin->role);
    }

    public function test_activation_rejects_email_already_used_by_another_customer(): void
    {
        $otherUser = User::create([
            'company_id' => $this->company->id,
            'name' => 'Pelanggan Lama',
            'email' => 'existing@pelanggan.viruzs.net',
            'password' => bcrypt('lama1234'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        Customer::create([
            'company_id' => $this->company->id,
            'user_id' => $otherUser->id,
            'customer_code' => 'CUS-008888',
            'name' => 'Pelanggan Lama',
            'email' => 'existing@pelanggan.viruzs.net',
            'status' => 'active',
            'is_audited' => true,
        ]);

        $newCustomer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-009003',
            'name' => 'Pelanggan Baru Konflik',
            'phone' => '081234567892',
            'status' => 'installing',
            'is_audited' => true,
        ]);

        $response = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$newCustomer->id}/activate", [
                'activation_date' => '2026-12-29',
                'create_portal_account' => true,
                'portal_email' => 'existing@pelanggan.viruzs.net',
                'portal_password' => 'baru1234',
            ]);

        $response->assertSessionHasErrors('portal_email');

        $newCustomer->refresh();
        $this->assertSame('installing', $newCustomer->status);
        $this->assertNull($newCustomer->user_id);
    }

    public function test_activation_updates_existing_linked_user_email_without_duplicating_or_blanking_password(): void
    {
        $existingUser = User::create([
            'company_id' => $this->company->id,
            'name' => 'Siti Aminah',
            'email' => 'siti.lama@pelanggan.viruzs.net',
            'password' => bcrypt('PassLama99'),
            'role' => 'customer',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'company_id' => $this->company->id,
            'user_id' => $existingUser->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-009004',
            'name' => 'Siti Aminah',
            'email' => 'siti.lama@pelanggan.viruzs.net',
            'phone' => '081234567893',
            'status' => 'installing',
            'is_audited' => true,
            'base_amount' => 165000,
            'installation_fee' => 0,
        ]);

        $userCountBefore = User::count();

        $response = $this->actingAs($this->admin)
            ->withoutExceptionHandling()
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$customer->id}/activate", [
                'activation_date' => '2026-12-29',
                'enable_tax' => false,
                'psb_payment_status' => 'free',
                'create_portal_account' => true,
                'portal_email' => 'siti.baru@pelanggan.viruzs.net',
                'portal_password' => '',
                'portal_send_wa' => false,
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame($userCountBefore, User::count());
        $existingUser->refresh();
        $this->assertSame('siti.baru@pelanggan.viruzs.net', $existingUser->email);
        $this->assertTrue(Hash::check('PassLama99', $existingUser->password));

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertSame($existingUser->id, $customer->user_id);
        $this->assertSame('siti.baru@pelanggan.viruzs.net', $customer->email);
    }

    public function test_activation_without_portal_account_toggle_skips_user_creation(): void
    {
        $customer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-009005',
            'name' => 'Pelanggan Tanpa Portal',
            'phone' => '081234567894',
            'status' => 'installing',
            'is_audited' => true,
            'base_amount' => 165000,
            'installation_fee' => 0,
        ]);

        $userCountBefore = User::count();

        $response = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$customer->id}/activate", [
                'activation_date' => '2026-12-29',
                'enable_tax' => false,
                'psb_payment_status' => 'free',
                'create_portal_account' => false,
            ]);

        $response->assertSessionHasNoErrors();
        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertNull($customer->user_id);
        $this->assertSame($userCountBefore, User::count());
    }

    public function test_edit_activation_creates_portal_account_and_sends_wa_for_already_active_customer(): void
    {
        $sentWa = [];
        $waMock = $this->createMock(WhatsAppGatewayService::class);
        $waMock->method('sendMessage')->willReturnCallback(function (string $phone, string $msg) use (&$sentWa) {
            $sentWa[] = ['phone' => $phone, 'message' => $msg];
            return ['success' => true];
        });
        $this->app->instance(WhatsAppGatewayService::class, $waMock);

        $customer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-002646',
            'name' => 'Ari lesmana',
            'phone' => '081234560999',
            'status' => 'active',
            'is_audited' => true,
            'activation_date' => '2026-10-01',
            'base_amount' => 165000,
        ]);

        $response = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$customer->id}/update-activation", [
                'activation_date' => '2026-10-01',
                'service_status' => 'berbayar',
                'billing_type' => 'pascabayar',
                'package_id' => $this->package->id,
                'sync_fees' => false,
                'create_portal_account' => true,
                'portal_email' => 'ari.lesmana@pelanggan.viruzs.net',
                'portal_password' => 'vzAri999',
                'portal_send_wa' => true,
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $customer->refresh();
        $this->assertNotNull($customer->user_id);
        $this->assertSame('ari.lesmana@pelanggan.viruzs.net', $customer->email);
        $this->assertSame('vzAri999', Crypt::decryptString($customer->portal_initial_password));

        $user = User::find($customer->user_id);
        $this->assertNotNull($user);
        $this->assertSame('customer', $user->role);
        $this->assertTrue(Hash::check('vzAri999', $user->password));

        $this->assertCount(1, $sentWa);
        $this->assertSame('6281234560999', $sentWa[0]['phone']);
        $this->assertStringContainsString('ari.lesmana@pelanggan.viruzs.net', $sentWa[0]['message']);
        $this->assertStringContainsString('vzAri999', $sentWa[0]['message']);
    }

    public function test_edit_activation_rejects_staff_email_without_modifying_staff_account(): void
    {
        $customer = Customer::create([
            'company_id' => $this->company->id,
            'package_id' => $this->package->id,
            'customer_code' => 'CUS-002647',
            'name' => 'Pelanggan Edit Konflik Staf',
            'phone' => '081234560998',
            'status' => 'active',
            'is_audited' => true,
            'activation_date' => '2026-10-01',
        ]);

        $response = $this->actingAs($this->admin)
            ->withoutMiddleware([
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            ])
            ->post("/customers/{$customer->id}/update-activation", [
                'activation_date' => '2026-10-01',
                'service_status' => 'berbayar',
                'billing_type' => 'pascabayar',
                'sync_fees' => false,
                'create_portal_account' => true,
                'portal_email' => 'admin@viruzs.net',
                'portal_password' => 'hackPass99',
            ]);

        $response->assertSessionHasErrors('portal_email');
        $customer->refresh();
        $this->assertNull($customer->user_id);

        $this->admin->refresh();
        $this->assertTrue(Hash::check('secret123', $this->admin->password));
    }
}
