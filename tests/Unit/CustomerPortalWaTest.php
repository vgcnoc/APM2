<?php

namespace Tests\Unit;

use App\Http\Controllers\CustomerController;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\User;
use App\Services\WhatsAppGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CustomerPortalWaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createMinimalSchema(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('phone')->nullable();
            $table->string('role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('internet_packages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->decimal('price', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('package_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->unsignedBigInteger('ont_id')->nullable();
            $table->string('customer_code')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('area')->nullable();
            $table->string('status')->default('active');
            $table->string('service_status')->default('berbayar');
            $table->string('billing_type')->default('pascabayar');
            $table->boolean('is_reseller')->default(false);
            $table->date('registration_date')->nullable();
            $table->timestamp('activation_date')->nullable();
            $table->string('wifi_ssid')->nullable();
            $table->string('wifi_password')->nullable();
            $table->string('pppoe_username')->nullable();
            $table->string('pppoe_password')->nullable();
            $table->timestamps();
        });

        Schema::create('onts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('ont_id')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('status')->default('active');
            $table->string('wifi_ssid')->nullable();
            $table->string('wifi_password')->nullable();
            $table->string('access_mode')->nullable();
            $table->string('pppoe_user')->nullable();
            $table->string('pppoe_password')->nullable();
            $table->string('vlan_id')->nullable();
            $table->string('ip_login')->nullable();
            $table->string('login_user')->nullable();
            $table->string('login_password')->nullable();
            $table->boolean('free_hotspot')->default(false);
            $table->string('hotspot_user')->nullable();
            $table->string('hotspot_password')->nullable();
            $table->string('hotspot_vlan_id')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->string('invoice_number');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('unpaid');
            $table->boolean('is_reseller_balance')->default(false);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role')->nullable();
            $table->string('action');
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('status_before')->nullable();
            $table->string('status_after')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        DB::table('settings')->insert([
            ['key' => 'company_name', 'value' => 'PT VIRUZS GLOBAL CONNECTION'],
            ['key' => 'company_phone', 'value' => '088976397034'],
        ]);
    }

    public function test_route_is_registered_for_customer_portal_wa(): void
    {
        $route = Route::getRoutes()->getByName('customers.send-portal-wa');

        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertSame('customers/{customer}/send-portal-wa', $route->uri());
        $this->assertSame(CustomerController::class . '@sendPortalInfoWa', $route->getActionName());
    }

    public function test_create_and_send_creates_client_area_account_includes_wifi_and_hotspot_and_never_logs_password(): void
    {
        $pkg = InternetPackage::create(['name' => 'INTERNET HEBAT 20 MBPS', 'price' => 150000]);
        $customer = Customer::create([
            'customer_code' => 'CUS-001900',
            'name' => 'RISKI',
            'phone' => '082121304028',
            'email' => 'riski@gmail.com',
            'package_id' => $pkg->id,
            'area' => 'BC 2',
            'status' => 'active',
            'service_status' => 'berbayar',
            'billing_type' => 'pascabayar',
        ]);

        Ont::create([
            'customer_id' => $customer->id,
            'wifi_ssid' => 'RISKI',
            'wifi_password' => '12345678',
            'access_mode' => 'PPPOE',
            'pppoe_user' => '@VIR578',
            'pppoe_password' => 'PASSVR578',
            'vlan_id' => '18',
            'ip_login' => '192.168.1.1',
            'login_user' => 'admin',
            'login_password' => 'viruzsnet',
            'free_hotspot' => true,
            'hotspot_user' => 'R1SK1',
            'hotspot_password' => 'R1SK1',
            'hotspot_vlan_id' => '13',
        ]);

        $capturedPhone = null;
        $capturedMessage = null;

        $mockWa = Mockery::mock(WhatsAppGatewayService::class);
        $mockWa->shouldReceive('sendMessage')
            ->once()
            ->andReturnUsing(function (string $phone, string $message) use (&$capturedPhone, &$capturedMessage) {
                $capturedPhone = $phone;
                $capturedMessage = $message;
                return ['success' => true, 'messageId' => 'CUST-MSG-1'];
            });
        $this->app->instance(WhatsAppGatewayService::class, $mockWa);

        $request = Request::create("/customers/{$customer->id}/send-portal-wa", 'POST', [
            'phone' => '082121304028',
            'mode' => 'create_and_send',
            'delivery' => 'gateway',
            'email' => 'Riski@gmail.com',
            'password' => 'ClientPass88',
            'include_portal' => true,
            'include_service' => true,
            'include_wifi' => true,
            'include_hotspot' => true,
            'include_billing' => false,
            'include_technical' => false,
        ]);

        $controller = new CustomerController();
        $response = $controller->sendPortalInfoWa($request, $customer);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame('gateway', $payload['delivered_via']);
        $this->assertSame('created', $payload['account_action']);
        $this->assertSame('6282121304028', $capturedPhone);
        $this->assertStringContainsString('/login?portal=customer', (string) $capturedMessage);
        $this->assertStringContainsString('riski@gmail.com', (string) $capturedMessage);
        $this->assertStringContainsString('ClientPass88', (string) $capturedMessage);
        $this->assertStringContainsString('INTERNET HEBAT 20 MBPS', (string) $capturedMessage);
        $this->assertStringContainsString('12345678', (string) $capturedMessage);
        $this->assertStringContainsString('R1SK1', (string) $capturedMessage);
        $this->assertStringNotContainsString('PASSVR578', (string) $capturedMessage);

        $customer->refresh();
        $this->assertNotNull($customer->user_id);
        $user = User::find($customer->user_id);
        $this->assertSame('riski@gmail.com', $user->email);
        $this->assertTrue(Hash::check('ClientPass88', $user->password));
        $this->assertTrue($user->hasRole('customer'));

        $audit = AuditLog::latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('ClientPass88', (string) $audit->notes);
    }

    public function test_info_only_wa_link_includes_billing_and_technical_when_selected_without_creating_user(): void
    {
        $customer = Customer::create([
            'customer_code' => 'CUS-001901',
            'name' => 'Budi Santoso',
            'phone' => '81234567890',
            'status' => 'active',
        ]);

        Ont::create([
            'customer_id' => $customer->id,
            'wifi_ssid' => 'BUDI_HOME',
            'wifi_password' => 'budi2026',
            'access_mode' => 'PPPOE',
            'pppoe_user' => '@VIR901',
            'pppoe_password' => 'PASS901',
            'vlan_id' => '18',
            'ip_login' => '192.168.1.1',
            'login_user' => 'admin',
            'login_password' => 'viruzsnet',
        ]);

        DB::table('invoices')->insert([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-2026-001',
            'total_amount' => 150000,
            'status' => 'unpaid',
            'is_reseller_balance' => false,
        ]);

        $mockWa = Mockery::mock(WhatsAppGatewayService::class);
        $mockWa->shouldNotReceive('sendMessage');
        $this->app->instance(WhatsAppGatewayService::class, $mockWa);

        $request = Request::create("/customers/{$customer->id}/send-portal-wa", 'POST', [
            'phone' => '81234567890',
            'mode' => 'info_only',
            'delivery' => 'wa_link',
            'include_portal' => true,
            'include_service' => true,
            'include_wifi' => true,
            'include_hotspot' => false,
            'include_billing' => true,
            'include_technical' => true,
        ]);

        $controller = new CustomerController();
        $response = $controller->sendPortalInfoWa($request, $customer);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame('wa_link', $payload['delivered_via']);
        $this->assertSame('none', $payload['account_action']);
        $this->assertStringStartsWith('https://api.whatsapp.com/send?phone=6281234567890&text=', $payload['wa_url']);
        $this->assertStringContainsString('BUDI_HOME', $payload['composed_message']);
        $this->assertStringContainsString('Rp 150.000', $payload['composed_message']);
        $this->assertStringContainsString('@VIR901', $payload['composed_message']);
        $this->assertNull($customer->fresh()->user_id);
    }

    public function test_reset_and_send_returns_fallback_wa_url_when_gateway_offline(): void
    {
        $user = User::create([
            'name' => 'Ani',
            'email' => 'ani@customer.apm',
            'password' => Hash::make('OldCustomerPass'),
            'phone' => '085712345678',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'user_id' => $user->id,
            'customer_code' => 'CUS-002000',
            'name' => 'Ani',
            'email' => 'ani@customer.apm',
            'phone' => '085712345678',
            'status' => 'active',
        ]);

        $mockWa = Mockery::mock(WhatsAppGatewayService::class);
        $mockWa->shouldReceive('sendMessage')
            ->once()
            ->andReturn(['success' => false, 'message' => 'Gateway offline']);
        $this->app->instance(WhatsAppGatewayService::class, $mockWa);

        $request = Request::create("/customers/{$customer->id}/send-portal-wa", 'POST', [
            'phone' => '085712345678',
            'mode' => 'reset_and_send',
            'delivery' => 'gateway',
            'email' => 'ani@customer.apm',
            'password' => 'ResetPass2026',
            'include_portal' => true,
            'include_service' => true,
        ]);

        $controller = new CustomerController();
        $response = $controller->sendPortalInfoWa($request, $customer);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertTrue($payload['gateway_offline']);
        $this->assertSame('reset', $payload['account_action']);
        $this->assertStringContainsString('ResetPass2026', $payload['composed_message']);
        $this->assertTrue(Hash::check('ResetPass2026', $user->fresh()->password));
    }

    public function test_non_staff_customer_user_is_forbidden(): void
    {
        $customerUser = User::create([
            'name' => 'Customer Only',
            'email' => 'custonly@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->be($customerUser);

        $customer = Customer::create([
            'customer_code' => 'CUS-002001',
            'name' => 'Target Customer',
            'phone' => '081234567890',
            'status' => 'active',
        ]);

        $request = Request::create("/customers/{$customer->id}/send-portal-wa", 'POST', [
            'phone' => '081234567890',
            'mode' => 'info_only',
            'delivery' => 'wa_link',
        ]);

        $controller = new CustomerController();
        $response = $controller->sendPortalInfoWa($request, $customer);

        $this->assertSame(403, $response->getStatusCode());
    }
}
