<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Support\CompanyDomain;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompanyDomainTest extends TestCase
{
    private const HOST = 'https://dania.viruzs.net';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'company_domains.hosts' => ['dania.viruzs.net' => 'KHD'],
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array', 'session.domain' => null, 'session.secure' => true,
            'cache.default' => 'array', 'app.url' => 'https://vizbill.viruzs.net',
        ]);
        DB::purge('sqlite');
        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('code'); $t->string('brand_name')->nullable();
            foreach (['phone', 'email', 'address', 'logo_url', 'favicon_url', 'website'] as $field) $t->string($field)->nullable();
            $t->string('status')->default('active'); $t->boolean('is_holding')->default(false);
            $t->json('allowed_modules')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id'); $t->string('key'); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id'); $t->string('name'); $t->string('email');
            $t->string('password'); $t->string('role')->default('admin'); $t->boolean('is_active')->default(true);
            $t->rememberToken(); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('name'); $t->string('guard_name'); $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->string('email')->nullable(); $t->string('status')->default('active'); $t->timestamps(); $t->softDeletes();
            $t->string('customer_code')->nullable(); $t->string('phone')->nullable();
            $t->boolean('is_reseller')->default(false); $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id'); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('hotspot_voucher_orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id'); $t->string('order_number');
            $t->unsignedBigInteger('voucher_profile_id')->nullable(); $t->string('status');
        });
        DB::table('hotspot_voucher_orders')->insert(['company_id' => 6, 'order_number' => 'OTHER-ORDER', 'status' => 'paid']);
        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Holding', 'code' => 'PST', 'brand_name' => 'VIRUZS', 'is_holding' => true],
            ['id' => 5, 'name' => 'PT KARYA HUSEN DANIA', 'code' => 'KHD', 'brand_name' => 'Barengkok net', 'is_holding' => false],
            ['id' => 6, 'name' => 'Other company', 'code' => 'OTH', 'brand_name' => 'Other', 'is_holding' => false],
        ]);
        DB::table('settings')->insert(['key' => 'app_logo', 'value' => 'holding-only.png']);
        DB::table('customers')->insert([
            ['id' => 1, 'company_id' => 1, 'customer_code' => 'CUS-000001'],
            ['id' => 5, 'company_id' => 5, 'customer_code' => 'CUS-000005'],
            ['id' => 6, 'company_id' => 6, 'customer_code' => 'CUS-000006'],
        ]);
        DB::table('invoices')->insert([['id' => 5, 'company_id' => 5], ['id' => 6, 'company_id' => 6]]);
        foreach ([1, 5, 6] as $id) {
            User::create(['company_id' => $id, 'name' => 'Test '.$id, 'email' => 'test'.$id.'@example.test', 'password' => 'test-password', 'role' => 'admin', 'is_active' => true]);
        }
        Route::middleware('web')->get('/_domain-test', function () {
            return response()->json([
                'company' => CompanyDomain::id(), 'forced' => app()->bound('forced_company_id') ? app('forced_company_id') : null,
                'active' => session('active_company_id'), 'intended' => session('url.intended'),
                'customers' => Customer::pluck('id')->all(),
            ]);
        });
        Route::bind('domainInvoice', fn ($id) => Invoice::withoutGlobalScopes()->findOrFail($id));
        Route::middleware('web')->get('/_domain-invoice/{domainInvoice}', fn (Invoice $domainInvoice) => response()->json(['id' => $domainInvoice->id]));
    }

    public function test_guest_context_is_forced_and_restored_without_touching_primary(): void
    {
        $this->getJson(self::HOST.'/_domain-test')->assertOk()
            ->assertJsonPath('company', 5)->assertJsonPath('forced', 5)->assertJsonPath('active', 5)
            ->assertJsonPath('customers', [5]);
        $this->assertFalse(app()->bound('forced_company_id'));
        $this->assertNull(CompanyDomain::id());
        $this->getJson('https://vizbill.viruzs.net/_domain-test')->assertOk()->assertJsonPath('company', null);
    }

    public function test_guest_login_has_dania_branding_without_holding_logo_and_host_only_secure_cookie(): void
    {
        $response = $this->get(self::HOST.'/login', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(\Illuminate\Http\Request::create(self::HOST.'/login')),
        ]);
        $response->assertOk()->assertJsonPath('props.app_name', 'Barengkok net')
            ->assertJsonPath('props.company_name', 'PT KARYA HUSEN DANIA')
            ->assertJsonPath('props.app_logo', null)->assertJsonPath('props.company_logo', null)
            ->assertJsonPath('props.current_company.code', 'KHD')->assertJsonPath('props.all_companies', []);
        $cookies = $response->headers->getCookies();
        $this->assertNotEmpty($cookies);
        foreach ($cookies as $cookie) {
            $this->assertNull($cookie->getDomain());
            $this->assertTrue($cookie->isSecure());
        }
    }

    public function test_foreign_company_credentials_are_rejected(): void
    {
        $this->from(self::HOST.'/login')->post(self::HOST.'/login', [
            'email' => 'test1@example.test', 'password' => 'test-password', 'portal' => 'staff',
        ])->assertRedirect(self::HOST.'/login')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_dania_credentials_work_and_foreign_intended_redirect_is_removed(): void
    {
        $response = $this->withSession(['active_company_id' => 6, 'url.intended' => 'https://vizbill.viruzs.net/settings'])
            ->post(self::HOST.'/login', ['email' => ' TEST5@EXAMPLE.TEST ', 'password' => 'test-password', 'portal' => 'staff', 'remember' => true])
            ->assertRedirect('/')->assertSessionHas('active_company_id', 5);
        $this->assertAuthenticatedAs(User::where('company_id', 5)->first());
        $rememberCookies = array_filter($response->headers->getCookies(), fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
        $this->assertCount(1, $rememberCookies);
        foreach ($rememberCookies as $cookie) {
            $this->assertNull($cookie->getDomain());
            $this->assertTrue($cookie->isSecure());
        }
    }

    public function test_existing_foreign_session_is_denied_and_company_switch_is_denied(): void
    {
        $this->actingAs(User::where('company_id', 6)->first())
            ->getJson(self::HOST.'/_domain-test')->assertForbidden();
        $this->actingAs(User::where('company_id', 5)->first())
            ->post(self::HOST.'/settings/companies/switch/6')->assertForbidden();
    }

    public function test_explicit_unscoped_route_binding_still_rejects_other_company(): void
    {
        $this->getJson(self::HOST.'/_domain-invoice/6')->assertNotFound();
        $this->getJson(self::HOST.'/_domain-invoice/5')->assertOk()->assertJsonPath('id', 5);
    }

    public function test_suspended_or_deleted_or_invalid_mapping_fails_closed(): void
    {
        DB::table('companies')->where('id', 5)->update(['status' => 'suspended']);
        $this->getJson(self::HOST.'/_domain-test')->assertForbidden();
        DB::table('companies')->where('id', 5)->update(['deleted_at' => now()]);
        $this->getJson(self::HOST.'/_domain-test')->assertNotFound();
        config(['company_domains.hosts' => ['dania.viruzs.net' => []]]);
        $this->getJson(self::HOST.'/_domain-test')->assertStatus(503);
    }

    public function test_parent_domain_cookies_are_refused(): void
    {
        config(['session.domain' => '.viruzs.net']);
        $this->getJson(self::HOST.'/_domain-test')->assertStatus(503);
    }

    public function test_mapping_is_exact_not_a_suffix_match(): void
    {
        $this->getJson('https://dania.viruzs.net.example.test/_domain-test')->assertOk()->assertJsonPath('company', null);
    }

    public function test_public_hotspot_cannot_override_domain_company_or_read_foreign_order(): void
    {
        $this->getJson(self::HOST.'/hotspot/beli?company_id=1')->assertNotFound();
        $this->getJson(self::HOST.'/hotspot/beli/status/OTHER-ORDER')->assertNotFound();
        $this->postJson(self::HOST.'/hotspot/beli/simulate/OTHER-ORDER')->assertNotFound();
    }

    public function test_public_invoice_check_rejects_foreign_company_before_gateway_access(): void
    {
        // Exercise the real controller with a valid signed URL; no gateway call is made.
        $request = \Illuminate\Http\Request::create(self::HOST.'/payment-gateway/public-check-status/6');
        app('url')->setRequest($request);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('payment-gateway.public-check-status', now()->addMinutes(5), ['invoice' => 6]);
        $this->postJson($url)->assertNotFound();
    }

    public function test_inactive_dania_account_is_denied(): void
    {
        $user = User::where('company_id', 5)->first();
        $user->update(['is_active' => false]);
        $this->actingAs($user)->getJson(self::HOST.'/_domain-test')->assertForbidden();
        $this->assertFalse(app()->bound('forced_company_id'));
    }

    public function test_public_bill_lookup_does_not_find_foreign_customer(): void
    {
        $this->getJson(self::HOST.'/public/check-bill?q=CUS-000006')->assertOk()->assertJsonPath('success', false);
    }

    public function test_primary_login_keeps_existing_branding_and_no_domain_context(): void
    {
        $url = 'https://vizbill.viruzs.net/login';
        $this->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(\Illuminate\Http\Request::create($url)),
        ])->assertOk()->assertJsonPath('props.current_company', null)
            ->assertJsonPath('props.app_logo', 'https://vizbill.viruzs.net/storage/holding-only.png');
    }
}
