<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ResellerController;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Reseller;
use App\Models\User;
use App\Services\WhatsAppGatewayService;
use App\Support\CompanyDomain;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppSubdomainLinkTest extends TestCase
{
    protected Company $holding;
    protected Company $mitraDania;
    protected Company $mitraUnmapped;
    protected User $holdingAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        CompanyDomain::clearCache();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'app.url' => 'https://vizbill.viruzs.net',
            'company_domains.hosts' => [
                'dania.viruzs.net' => 'KHD',
            ],
        ]);
        DB::purge('sqlite');
        Cache::flush();

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('website')->nullable();
            $t->string('status')->default('active');
            $t->string('mitra_type')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('phone')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->text('noc_preferences')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->integer('speed_mbps')->default(10);
            $t->decimal('price', 12, 2)->default(150000);
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('code')->nullable();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->boolean('is_free')->default(false);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('ont_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->default('prabayar');
            $t->boolean('is_reseller')->default(false);
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->string('tier')->default('regular');
            $t->string('partner_type')->default('reseller');
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number');
            $t->decimal('amount', 12, 2)->default(150000);
            $t->decimal('total_amount', 12, 2)->default(150000);
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('due_date')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action');
            $t->string('auditable_type')->nullable();
            $t->unsignedBigInteger('auditable_id')->nullable();
            $t->text('old_values')->nullable();
            $t->text('new_values')->nullable();
            $t->text('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        $this->holding = Company::create([
            'id' => 1,
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'code' => 'PST',
            'brand_name' => 'VIRUZS',
            'phone' => '088976397034',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->mitraDania = Company::create([
            'id' => 5,
            'name' => 'Dania net',
            'code' => 'KHD',
            'brand_name' => 'Dania Net',
            'phone' => '081299990005',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $this->mitraUnmapped = Company::create([
            'id' => 3,
            'name' => 'PT CONTOH',
            'code' => 'CNTH',
            'brand_name' => 'CNTH Net',
            'phone' => '081299990003',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $this->holdingAdmin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin Holding',
            'email' => 'superadmin@vizbill.test',
            'role' => 'super admin',
            'is_active' => true,
        ]);

        Role::create(['name' => 'super admin', 'company_id' => 1, 'guard_name' => 'web']);
        $this->holdingAdmin->assignRole('super admin');
    }

    public function test_company_domain_resolves_per_company_subdomain_and_origin_map(): void
    {
        $this->assertSame('https://vizbill.viruzs.net', CompanyDomain::originForCompany($this->holding->id));
        $this->assertSame('https://dania.viruzs.net', CompanyDomain::originForCompany($this->mitraDania->id));
        $this->assertSame('https://vizbill.viruzs.net', CompanyDomain::originForCompany($this->mitraUnmapped->id));

        $this->assertSame(
            'https://dania.viruzs.net/login?portal=customer',
            CompanyDomain::urlForCompany($this->mitraDania->id, '/login?portal=customer')
        );

        $map = CompanyDomain::portalOriginMap();
        $this->assertSame('https://vizbill.viruzs.net', $map['default']);
        $this->assertSame('https://dania.viruzs.net', $map['by_company'][(string) $this->mitraDania->id] ?? null);
        $this->assertArrayNotHasKey((string) $this->mitraUnmapped->id, $map['by_company']);
    }

    public function test_customer_and_reseller_wa_messages_use_target_company_subdomain(): void
    {
        $daniaCust = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->mitraDania->id,
            'customer_code' => 'CUS-50001',
            'name' => 'Pelanggan Dania',
            'phone' => '081234567890',
            'status' => 'active',
        ]);

        $holdingCust = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->holding->id,
            'customer_code' => 'CUS-10001',
            'name' => 'Pelanggan Pusat',
            'phone' => '081234567891',
            'status' => 'active',
        ]);

        $controller = app(CustomerController::class);

        $daniaMsg = $controller->formatCustomerPortalInfoWaMessage($daniaCust, [
            'include_portal' => true,
            'include_billing' => true,
            'include_service' => false,
            'include_wifi' => false,
            'include_hotspot' => false,
        ]);
        $this->assertStringContainsString('https://dania.viruzs.net/login?portal=customer', $daniaMsg);
        $this->assertStringContainsString('https://dania.viruzs.net/login', $daniaMsg);
        $this->assertStringContainsString('Dania Net', $daniaMsg);
        $this->assertStringNotContainsString('vizbill.viruzs.net', $daniaMsg);

        $daniaAccountMsg = $controller->formatClientAreaAccountWaMessage($daniaCust, 'dania@cust.test', 'Pass1234');
        $this->assertStringContainsString('https://dania.viruzs.net/login?portal=customer', $daniaAccountMsg);
        $this->assertStringContainsString('Dania Net', $daniaAccountMsg);

        $holdingMsg = $controller->formatCustomerPortalInfoWaMessage($holdingCust, [
            'include_portal' => true,
            'include_billing' => false,
        ]);
        $this->assertStringContainsString('https://vizbill.viruzs.net/login?portal=customer', $holdingMsg);

        // Reseller message uses Dania subdomain
        $daniaReseller = Reseller::withoutGlobalScopes()->create([
            'company_id' => $this->mitraDania->id,
            'outlet_name' => 'Konter Dania',
            'tier' => 'regular',
            'is_active' => true,
            'status' => 'active',
        ]);
        $resellerCtrl = app(ResellerController::class);
        $rslMsg = $resellerCtrl->formatResellerPortalWaMessage($daniaReseller, 'rsl@dania.test', 'Rahasia123');
        $this->assertStringContainsString('https://dania.viruzs.net/login?portal=reseller', $rslMsg);
        $this->assertStringContainsString('Dania Net', $rslMsg);
    }

    public function test_send_portal_info_wa_creates_user_in_customer_company_and_renders_subdomain_links(): void
    {
        $daniaCust = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->mitraDania->id,
            'customer_code' => 'CUS-50009',
            'name' => 'Budi Dania',
            'phone' => '081234560009',
            'status' => 'active',
        ]);

        $res = $this->actingAs($this->holdingAdmin)
            ->withSession(['active_company_id' => $this->mitraDania->id])
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->postJson("/customers/{$daniaCust->id}/send-portal-wa", [
                'phone' => '081234560009',
                'mode' => 'create_and_send',
                'delivery' => 'wa_link',
                'email' => 'budidania@customer.apm',
                'password' => 'SandiAman123',
                'include_portal' => true,
                'include_billing' => true,
            ]);

        $res->assertStatus(200)
            ->assertJson(['success' => true]);

        $createdUser = User::where('email', 'budidania@customer.apm')->firstOrFail();
        $this->assertSame($this->mitraDania->id, (int) $createdUser->company_id);

        $waMessage = (string) $res->json('composed_message');
        $this->assertStringContainsString('https://dania.viruzs.net/login?portal=customer', $waMessage);
        $this->assertStringNotContainsString('vizbill.viruzs.net', $waMessage);
        $this->assertStringContainsString('https://dania.viruzs.net/login?portal=customer', urldecode((string) $res->json('wa_url')));
    }

    public function test_whatsapp_blast_render_message_adapts_portal_payment_and_isolir_links_per_company(): void
    {
        $tpl = 'Halo {nama} dari {perusahaan}! Portal: {link_portal} | Bayar: {link_bayar} | Isolir: {link_isolir}';

        $renderedDania = WhatsAppGatewayService::renderMessage($tpl, [
            'company_id' => $this->mitraDania->id,
            'name' => 'Siti Dania',
            'customer_id' => 'CUS-50077',
            'invoice_id' => 987,
        ]);

        $this->assertStringContainsString('Dania Net', $renderedDania);
        $this->assertStringContainsString('https://dania.viruzs.net/login?portal=customer', $renderedDania);
        $this->assertStringContainsString('https://dania.viruzs.net/payment-gateway/pay/987', $renderedDania);
        $this->assertStringContainsString('https://dania.viruzs.net/isolir?q=CUS-50077', $renderedDania);

        $renderedHolding = WhatsAppGatewayService::renderMessage($tpl, [
            'company_id' => $this->holding->id,
            'name' => 'Andi Pusat',
            'customer_id' => 'CUS-10077',
            'invoice_id' => 123,
        ]);

        $this->assertStringContainsString('https://vizbill.viruzs.net/login?portal=customer', $renderedHolding);
        $this->assertStringContainsString('https://vizbill.viruzs.net/payment-gateway/pay/123', $renderedHolding);
        $this->assertStringContainsString('https://vizbill.viruzs.net/isolir?q=CUS-10077', $renderedHolding);
    }
}
