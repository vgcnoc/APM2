<?php

namespace Tests\Feature;

use App\Http\Controllers\ResellerSettingController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Models\Setting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResellerSettingsCompanyIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing', 'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array', 'cache.default' => 'array']);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('code');
            $t->boolean('is_holding')->default(false); $t->string('status')->default('active'); $t->softDeletes();
        });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->string('key'); $t->text('value')->nullable();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable(); $t->string('name'); $t->string('email');
            $t->string('role'); $t->string('phone')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name')->default('web');
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->integer('role_id'); $t->integer('model_id'); $t->string('model_type');
        });
        Schema::create('areas', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->string('name'); });
        Schema::create('internet_packages', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->string('name'); });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('user_id')->nullable();
            $t->integer('area_id')->nullable(); $t->integer('package_id')->nullable();
            $t->string('status')->default('active'); $t->string('name'); $t->string('customer_code')->nullable();
            $t->string('email')->nullable(); $t->string('phone')->nullable();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('user_id')->nullable(); $t->integer('customer_id')->nullable();
            $t->integer('parent_id')->nullable(); $t->string('outlet_name')->nullable();
            $t->boolean('is_active')->default(true); $t->string('status')->default('active');
            $t->string('tier')->default('regular'); $t->json('allowed_voucher_profile_ids')->nullable(); $t->timestamps();
        });
        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->string('name'); $t->string('duration')->default('1h');
            $t->integer('price')->default(2000); $t->boolean('is_customer_free')->default(false);
        });
        Schema::create('reseller_voucher_profiles', function (Blueprint $t) {
            $t->integer('user_id'); $t->integer('voucher_profile_id');
        });
        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Holding', 'code' => 'PST', 'is_holding' => true],
            ['id' => 5, 'name' => 'Dania', 'code' => 'KHD', 'is_holding' => false],
            ['id' => 6, 'name' => 'Other', 'code' => 'OTH', 'is_holding' => false],
        ]);
        foreach ([1, 5, 6] as $company) {
            foreach (['admin', 'reseller', 'reseller', 'customer', 'finance'] as $offset => $role) {
                $id = $company * 10 + $offset;
                DB::table('users')->insert(['id' => $id, 'company_id' => $company,
                    'name' => "Company $company user $offset", 'email' => "user$id@example.test", 'role' => $role]);
            }
            DB::table('resellers')->insert(['id' => $company, 'company_id' => $company,
                'user_id' => $company * 10 + 2, 'outlet_name' => "Outlet $company"]);
            DB::table('voucher_profiles')->insert(['id' => $company, 'company_id' => $company, 'name' => "Profile $company"]);
            DB::table('reseller_voucher_profiles')->insert(['user_id' => $company * 10 + 3, 'voucher_profile_id' => $company]);
        }
        DB::table('users')->insert(['id' => 99, 'company_id' => null,
            'name' => 'Legacy holding reseller', 'email' => 'legacy@example.test', 'role' => 'reseller']);
        Setting::clearCache();
    }

    protected function tearDown(): void
    {
        Setting::clearCache();
        app()->forgetInstance('forced_company_id');
        parent::tearDown();
    }

    private function page(int $actorId, string $role = 'reseller', ?int $forced = null, int|string|null $selected = null): array
    {
        $this->actingAs(User::findOrFail($actorId));
        app()->forgetInstance('forced_company_id');
        if ($forced !== null) app()->instance('forced_company_id', $forced);
        session()->forget('active_company_id');
        if ($selected !== null) session(['active_company_id' => $selected]);
        $request = Request::create('https://dania.viruzs.net/settings/resellers', 'GET', ['tab' => 'vouchers', 'role' => $role]);
        $request->headers->set('X-Inertia', 'true');
        $request->setLaravelSession(session()->driver());
        $request->setUserResolver(fn () => auth()->user());
        app()->instance('request', $request);
        return app(ResellerSettingController::class)->index($request)->toResponse($request)->getData(true)['props'];
    }

    public function test_dania_domain_filters_linked_unlinked_and_profile_only_reseller_users(): void
    {
        $props = $this->page(50, forced: 5, selected: 1);
        $this->assertSame([51, 52, 53], array_column($props['users']['data'], 'id'));
        $this->assertSame(3, $props['stats']['total_resellers']);
        $this->assertSame(3, $props['users']['total']);
        $this->assertSame([5], array_column($props['voucherProfiles'], 'id'));
    }

    public function test_every_user_role_tab_is_limited_to_dania(): void
    {
        foreach (['all', 'staff', 'customer'] as $role) {
            $props = $this->page(50, $role, forced: 5, selected: 1);
            $this->assertNotEmpty($props['users']['data']);
            foreach ($props['users']['data'] as $user) $this->assertSame(5, $user['company_id']);
            $this->assertSame(3, $props['stats']['total_resellers']);
        }
    }

    public function test_partner_on_primary_domain_uses_own_company_even_with_foreign_selection(): void
    {
        $props = $this->page(50, selected: 1);
        $this->assertSame([51, 52, 53], array_column($props['users']['data'], 'id'));
    }

    public function test_holding_keeps_legacy_null_company_resellers_without_partner_users(): void
    {
        $props = $this->page(10, selected: 'all');
        $this->assertEqualsCanonicalizing([11, 12, 13, 99], array_column($props['users']['data'], 'id'));
        $this->assertSame(4, $props['stats']['total_resellers']);
        $switched = $this->page(10, selected: 5);
        $this->assertSame([51, 52, 53], array_column($switched['users']['data'], 'id'));
    }

    public function test_bad_foreign_user_link_does_not_serialize_holding_identity(): void
    {
        DB::table('resellers')->insert(['id' => 55, 'company_id' => 5, 'user_id' => 11, 'outlet_name' => 'Dania unlinked outlet']);
        $props = $this->page(50, forced: 5);
        $row = collect($props['users']['data'])->firstWhere('reseller_record_id', 55);
        $this->assertSame('reseller-55', $row['id']);
        $this->assertTrue($row['is_unlinked_reseller']);
        $this->assertSame('', $row['email']);
        $this->assertNull($row['reseller']['user']);
    }

    public function test_company_without_resellers_stays_empty_instead_of_showing_holding(): void
    {
        DB::table('resellers')->where('company_id', 5)->delete();
        DB::table('users')->whereIn('id', [51, 52, 53])->delete();
        $props = $this->page(50, forced: 5);
        $this->assertSame([], $props['users']['data']);
        $this->assertSame(0, $props['stats']['total_resellers']);
        $this->assertSame(0, $props['users']['total']);
    }

    public function test_pending_reseller_does_not_expose_a_foreign_linked_account(): void
    {
        DB::table('resellers')->insert(['id' => 57, 'company_id' => 5, 'user_id' => 11,
            'status' => 'pending', 'outlet_name' => 'Dania pending outlet']);
        $props = $this->page(50, forced: 5);
        $this->assertCount(1, $props['pendingResellers']);
        $this->assertSame('-', $props['pendingResellers'][0]['email']);
        $this->assertSame('Mitra #57', $props['pendingResellers'][0]['name']);
    }

    public function test_customer_fallback_does_not_serialize_a_foreign_user(): void
    {
        DB::table('customers')->insert(['id' => 55, 'company_id' => 5, 'user_id' => 11, 'name' => 'Dania customer']);
        DB::table('resellers')->insert(['id' => 56, 'company_id' => 5, 'customer_id' => 55]);
        $props = $this->page(50, forced: 5);
        $row = collect($props['users']['data'])->firstWhere('reseller_record_id', 56);
        $this->assertSame('reseller-56', $row['id']);
        $this->assertSame('Dania customer', $row['name']);
        $this->assertNull($row['customer']['user']);
    }

    public function test_real_domain_middleware_forces_dania_and_restores_context(): void
    {
        config(['company_domains.hosts' => ['dania.viruzs.net' => 'KHD'], 'session.domain' => null]);
        $this->withoutMiddleware(HandleInertiaRequests::class);
        Route::middleware('web')->get('/_reseller-settings-isolation', [ResellerSettingController::class, 'index']);
        $this->actingAs(User::findOrFail(50))->withSession(['active_company_id' => 1])
            ->getJson('https://dania.viruzs.net/_reseller-settings-isolation?tab=vouchers', ['X-Inertia' => 'true'])
            ->assertOk()->assertJsonPath('props.stats.total_resellers', 3)
            ->assertJsonPath('props.users.total', 3)->assertJsonPath('props.users.data.0.id', 51)
            ->assertJsonPath('props.users.data.1.id', 52)->assertJsonPath('props.users.data.2.id', 53)
            ->assertSessionHas('active_company_id', 5);
        $this->assertFalse(app()->bound('forced_company_id'));
    }
}
