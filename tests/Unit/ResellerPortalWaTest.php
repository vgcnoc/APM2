<?php

namespace Tests\Unit;

use App\Http\Controllers\ResellerController;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Reseller;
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

class ResellerPortalWaTest extends TestCase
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

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('customer_code')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->default('active');
            $table->boolean('is_reseller')->default(false);
            $table->date('registration_date')->nullable();
            $table->timestamps();
        });

        Schema::create('resellers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('outlet_name')->nullable();
            $table->decimal('balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('tier')->default('regular');
            $table->boolean('can_sell_vouchers')->nullable()->default(true);
            $table->boolean('can_pay_bills')->nullable()->default(true);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('referral_code')->nullable();
            $table->decimal('override_fee', 15, 2)->nullable();
            $table->string('status')->default('active');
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

    public function test_route_is_registered_under_menu_resellers_permission(): void
    {
        $route = Route::getRoutes()->getByName('resellers.send-portal-wa');

        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertSame('resellers/{reseller}/send-portal-wa', $route->uri());
        $this->assertSame(ResellerController::class . '@sendPortalCredentialsWa', $route->getActionName());
        $this->assertContains('permission:menu_resellers', $route->gatherMiddleware());
    }

    public function test_normalize_wa_phone_handles_indonesian_and_formatted_numbers(): void
    {
        $this->assertSame('6285703065008', ResellerController::normalizeWaPhone('085703065008'));
        $this->assertSame('6285624159388', ResellerController::normalizeWaPhone('85624159388'));
        $this->assertSame('6288294556338', ResellerController::normalizeWaPhone('+62 882-9455-6338'));
        $this->assertSame('6282312438370', ResellerController::normalizeWaPhone('006282312438370'));
        $this->assertSame('6282312438370', ResellerController::normalizeWaPhone('6282312438370'));
        $this->assertSame('', ResellerController::normalizeWaPhone('   '));
        $this->assertSame('', ResellerController::normalizeWaPhone(null));
    }

    public function test_create_and_send_creates_account_activates_reseller_sends_wa_and_never_logs_plaintext_password(): void
    {
        $customer = Customer::create([
            'customer_code' => 'CUS-00010',
            'name' => 'Sarah Zaenabi',
            'phone' => '85624159388',
            'status' => 'active',
            'is_reseller' => true,
        ]);

        $reseller = Reseller::create([
            'customer_id' => $customer->id,
            'outlet_name' => 'Loket Sarah Cell',
            'is_active' => false,
            'status' => 'pending',
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
        ]);

        $capturedPhone = null;
        $capturedMessage = null;

        $mockWa = Mockery::mock(WhatsAppGatewayService::class);
        $mockWa->shouldReceive('sendMessage')
            ->once()
            ->andReturnUsing(function (string $phone, string $message) use (&$capturedPhone, &$capturedMessage) {
                $capturedPhone = $phone;
                $capturedMessage = $message;
                return ['success' => true, 'messageId' => 'MSG-123'];
            });
        $this->app->instance(WhatsAppGatewayService::class, $mockWa);

        $request = Request::create("/resellers/{$reseller->id}/send-portal-wa", 'POST', [
            'phone' => '85624159388',
            'mode' => 'create_and_send',
            'delivery' => 'gateway',
            'email' => 'Sarah.Reseller@viruzs.net',
            'password' => 'SecretPass99',
            'activate_reseller' => true,
        ]);

        $controller = new ResellerController();
        $response = $controller->sendPortalCredentialsWa($request, $reseller);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame('gateway', $payload['delivered_via']);
        $this->assertSame('created', $payload['account_action']);
        $this->assertTrue($payload['activated']);
        $this->assertSame('6285624159388', $capturedPhone);
        $this->assertStringContainsString('/login?portal=reseller', (string) $capturedMessage);
        $this->assertStringContainsString('sarah.reseller@viruzs.net', (string) $capturedMessage);
        $this->assertStringContainsString('SecretPass99', (string) $capturedMessage);
        $this->assertStringContainsString('Loket Sarah Cell', (string) $capturedMessage);

        $reseller->refresh();
        $this->assertTrue((bool) $reseller->is_active);
        $this->assertSame('active', $reseller->status);
        $this->assertNotNull($reseller->user_id);

        $user = User::find($reseller->user_id);
        $this->assertNotNull($user);
        $this->assertSame('sarah.reseller@viruzs.net', $user->email);
        $this->assertTrue(Hash::check('SecretPass99', $user->password));
        $this->assertTrue($user->hasRole('reseller'));

        $audit = AuditLog::latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('SecretPass99', (string) $audit->notes);
        $this->assertStringContainsString('sarah.reseller@viruzs.net', (string) $audit->notes);
    }

    public function test_reset_and_send_updates_password_and_returns_fallback_wa_url_when_gateway_offline(): void
    {
        $user = User::create([
            'name' => 'Akmal Reseller',
            'email' => 'akmal@reseller.apm',
            'password' => Hash::make('OldPass123'),
            'phone' => '+62 882-9455-6338',
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $reseller = Reseller::create([
            'user_id' => $user->id,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'master',
            'referral_code' => 'MSTR-AKMAL',
        ]);

        $mockWa = Mockery::mock(WhatsAppGatewayService::class);
        $mockWa->shouldReceive('sendMessage')
            ->once()
            ->andReturn([
                'success' => false,
                'message' => 'WA Gateway offline',
            ]);
        $this->app->instance(WhatsAppGatewayService::class, $mockWa);

        $request = Request::create("/resellers/{$reseller->id}/send-portal-wa", 'POST', [
            'phone' => '+62 882-9455-6338',
            'mode' => 'reset_and_send',
            'delivery' => 'gateway',
            'email' => 'akmal@reseller.apm',
            'password' => 'NewPass7788',
        ]);

        $controller = new ResellerController();
        $response = $controller->sendPortalCredentialsWa($request, $reseller);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertTrue($payload['gateway_offline']);
        $this->assertSame('reset', $payload['account_action']);
        $this->assertStringStartsWith('https://api.whatsapp.com/send?phone=6288294556338&text=', $payload['wa_url']);
        $this->assertStringContainsString('NewPass7788', $payload['composed_message']);
        $this->assertStringContainsString('MSTR-AKMAL', $payload['composed_message']);

        $user->refresh();
        $this->assertTrue(Hash::check('NewPass7788', $user->password));
        $this->assertFalse(Hash::check('OldPass123', $user->password));
    }

    public function test_send_only_via_wa_link_keeps_password_unchanged_and_skips_gateway(): void
    {
        $originalHash = Hash::make('UnchangedPass1');
        $user = User::create([
            'name' => 'Eva Rosyani',
            'email' => 'eva@reseller.apm',
            'password' => $originalHash,
            'phone' => '085703065008',
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $reseller = Reseller::create([
            'user_id' => $user->id,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'regular',
        ]);

        $mockWa = Mockery::mock(WhatsAppGatewayService::class);
        $mockWa->shouldNotReceive('sendMessage');
        $this->app->instance(WhatsAppGatewayService::class, $mockWa);

        $request = Request::create("/resellers/{$reseller->id}/send-portal-wa", 'POST', [
            'phone' => '085703065008',
            'mode' => 'send_only',
            'delivery' => 'wa_link',
        ]);

        $controller = new ResellerController();
        $response = $controller->sendPortalCredentialsWa($request, $reseller);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame('wa_link', $payload['delivered_via']);
        $this->assertSame('none', $payload['account_action']);
        $this->assertStringStartsWith('https://api.whatsapp.com/send?phone=6285703065008&text=', $payload['wa_url']);
        $this->assertStringContainsString('eva@reseller.apm', $payload['composed_message']);

        $user->refresh();
        $this->assertSame($originalHash, $user->password);
    }

    public function test_invalid_phone_is_rejected_with_422(): void
    {
        $reseller = Reseller::create([
            'is_active' => true,
            'status' => 'active',
            'tier' => 'regular',
        ]);

        $request = Request::create("/resellers/{$reseller->id}/send-portal-wa", 'POST', [
            'phone' => '1234',
            'mode' => 'send_only',
            'delivery' => 'wa_link',
        ]);

        $controller = new ResellerController();
        $response = $controller->sendPortalCredentialsWa($request, $reseller);
        $payload = $response->getData(true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse($payload['success']);
    }
}
