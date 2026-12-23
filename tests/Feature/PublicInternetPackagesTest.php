<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\InternetPackage;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class PublicInternetPackagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array', 'session.domain' => null, 'cache.default' => 'array',
            'permission.cache.store' => 'array',
            'app.url' => 'https://vizbill.viruzs.net',
            'company_domains.hosts' => ['dania.viruzs.net' => 'KHD'],
        ]);
        DB::purge('sqlite');
        $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
        $registrar->initializeCache();
        $registrar->forgetCachedPermissions();
        Setting::clearCache();
        $this->withoutMiddleware(HandleInertiaRequests::class);
        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('code'); $t->string('brand_name')->nullable();
            $t->string('phone')->nullable(); $t->string('status')->default('active');
            $t->boolean('is_holding')->default(false); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('permission_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('name');
            $t->text('description')->nullable(); $t->integer('speed_mbps')->default(25);
            $t->integer('price')->default(150000); $t->boolean('is_promo')->default(false);
            $t->integer('promo_price')->nullable(); $t->integer('active_period')->default(1);
            $t->string('active_period_unit')->default('Bulan'); $t->integer('shared_device')->default(3);
            $t->boolean('is_active')->default(true); $t->boolean('is_visible_to_sales')->default(false);
            $t->string('mikrotik_group')->nullable(); $t->integer('fee_reseller')->default(10000);
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_23_020000_add_is_public_to_internet_packages_table.php'))->up();
        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Holding', 'code' => 'PST', 'brand_name' => 'VIRUZS', 'phone' => '0811111111', 'is_holding' => true],
            ['id' => 5, 'name' => 'PT Karya Husen Dania', 'code' => 'KHD', 'brand_name' => 'Dania', 'phone' => '0822222222', 'is_holding' => false],
        ]);
        DB::table('settings')->insert([
            ['key' => 'company_name', 'value' => 'VIRUZS'],
            ['key' => 'company_phone', 'value' => '085880419642'],
        ]);
        foreach ([
            [1, 1, 'Paket Publik', true, true], [2, 1, 'Paket Rahasia', true, false],
            [3, 1, 'Nonaktif', false, true], [4, 5, 'Paket Dania', true, true],
            [5, null, 'Paket Legacy Pusat', true, true],
        ] as [$id, $company, $name, $active, $public]) {
            DB::table('internet_packages')->insert([
                'id' => $id, 'company_id' => $company, 'name' => $name,
                'is_active' => $active, 'is_public' => $public, 'mikrotik_group' => 'INTERNAL-ONLY',
            ]);
        }
    }

    private function catalog(string $host = 'vizbill.viruzs.net', string $query = '')
    {
        return $this->get('https://'.$host.'/paket-internet'.$query, ['X-Inertia' => 'true']);
    }

    private function admin(int $companyId = 1): User
    {
        $user = new User(['company_id' => $companyId, 'name' => 'Admin', 'email' => 'admin@example.test', 'role' => 'admin', 'is_active' => true]);
        $user->id = 99;
        $user->setRelation('roles', new Collection);
        return $user;
    }

    public function test_guest_only_sees_active_published_packages_for_main_domain(): void
    {
        $response = $this->catalog()->assertOk()->assertJsonPath('component', 'Public/InternetPackages')
            ->assertJsonPath('props.provider.whatsapp', 'https://wa.me/6285880419642');
        $this->assertEqualsCanonicalizing([1, 5], array_column($response->json('props.packages'), 'id'));
        $package = $response->json('props.packages.0');
        $this->assertArrayNotHasKey('mikrotik_group', $package);
        $this->assertArrayNotHasKey('fee_reseller', $package);
        $this->assertArrayNotHasKey('company_id', $package);
    }

    public function test_partner_domain_cannot_expose_holding_via_query_or_session(): void
    {
        $this->withSession(['active_company_id' => 1])->catalog('dania.viruzs.net', '?company_id=1')
            ->assertOk()->assertJsonCount(1, 'props.packages')
            ->assertJsonPath('props.packages.0.id', 4)->assertJsonPath('props.provider.name', 'Dania')
            ->assertJsonPath('props.provider.whatsapp', 'https://wa.me/62822222222');
    }

    public function test_main_catalog_ignores_workspace_switch_and_company_parameter(): void
    {
        $this->actingAs($this->admin())->withSession(['active_company_id' => 5]);
        $response = $this->catalog('vizbill.viruzs.net', '?company_id=5')->assertOk();
        $this->assertEqualsCanonicalizing([1, 5], array_column($response->json('props.packages'), 'id'));
    }

    public function test_promotion_price_and_empty_catalog(): void
    {
        DB::table('internet_packages')->where('id', 1)->update(['is_promo' => true, 'promo_price' => 100000]);
        $this->catalog()->assertOk()->assertJsonPath('props.packages.0.current_price', 100000);
        DB::table('internet_packages')->update(['is_public' => false]);
        $this->catalog()->assertOk()->assertJsonCount(0, 'props.packages');
    }

    public function test_public_prices_include_eleven_percent_ppn_without_changing_master_prices(): void
    {
        $this->catalog()->assertOk()->assertJsonPath('props.ppnPercent', 11)
            ->assertJsonPath('props.packages.0.price', 150000)
            ->assertJsonPath('props.packages.0.current_price', 150000)
            ->assertJsonPath('props.packages.0.price_including_ppn', 166500)
            ->assertJsonPath('props.packages.0.current_price_including_ppn', 166500);
        $this->assertEquals(150000, DB::table('internet_packages')->where('id', 5)->value('price'));
    }

    public function test_promo_and_crossed_out_prices_both_include_ppn_once(): void
    {
        DB::table('internet_packages')->where('id', 1)->update(['is_promo' => true, 'promo_price' => 100000]);
        $this->catalog()->assertOk()->assertJsonPath('props.packages.0.current_price_including_ppn', 111000)
            ->assertJsonPath('props.packages.0.price_including_ppn', 166500);
        $this->assertEquals(100000, DB::table('internet_packages')->where('id', 1)->value('promo_price'));
    }

    public function test_ppn_rounds_to_whole_rupiah_and_keeps_zero_price_free(): void
    {
        foreach ([117118 => 130001, 162613 => 180500, 189190 => 210001, 0 => 0] as $base => $total) {
            DB::table('internet_packages')->where('id', 1)->update(['price' => $base]);
            $response = $this->catalog()->assertOk();
            $package = collect($response->json('props.packages'))->firstWhere('id', 1);
            $this->assertSame($total, $package['current_price_including_ppn']);
            $this->assertEquals($base, DB::table('internet_packages')->where('id', 1)->value('price'));
        }
    }

    public function test_partner_catalog_uses_the_same_public_ppn_display(): void
    {
        $this->catalog('dania.viruzs.net')->assertOk()
            ->assertJsonPath('props.ppnPercent', 11)
            ->assertJsonPath('props.packages.0.current_price_including_ppn', 166500);
    }

    public function test_packages_are_private_by_default_and_sales_visibility_is_independent(): void
    {
        DB::table('internet_packages')->insert(['name' => 'Sales Only', 'company_id' => 1, 'is_visible_to_sales' => true]);
        $this->assertEquals(0, DB::table('internet_packages')->where('name', 'Sales Only')->value('is_public'));
        $this->catalog()->assertOk()->assertJsonCount(2, 'props.packages');
    }

    public function test_guest_cannot_change_visibility(): void
    {
        $this->patchJson('/internet-packages/1/visibility', ['is_public' => false])->assertUnauthorized();
        $this->assertEquals(1, DB::table('internet_packages')->where('id', 1)->value('is_public'));
    }

    public function test_admin_can_toggle_only_visibility_without_touching_radius_or_package_data(): void
    {
        $this->actingAs($this->admin())->from('/internet-packages')
            ->patch('/internet-packages/1/visibility', ['is_public' => false, 'price' => 1, 'company_id' => 5])
            ->assertRedirect('/internet-packages')->assertSessionHas('success');
        $this->assertEquals(0, DB::table('internet_packages')->where('id', 1)->value('is_public'));
        $this->assertEquals(150000, DB::table('internet_packages')->where('id', 1)->value('price'));
        $this->assertEquals(1, DB::table('internet_packages')->where('id', 1)->value('company_id'));
        $this->catalog()->assertOk()->assertJsonCount(1, 'props.packages');
    }

    public function test_partner_admin_cannot_publish_another_company_package(): void
    {
        $this->withoutMiddleware(PermissionMiddleware::class);
        $this->actingAs($this->admin(5))->patchJson('/internet-packages/1/visibility', ['is_public' => false])->assertNotFound();
        $this->assertEquals(1, DB::table('internet_packages')->where('id', 1)->value('is_public'));
    }

    public function test_menu_access_without_edit_permission_cannot_publish(): void
    {
        $user = $this->admin();
        $user->role = 'staff';
        $permission = \Spatie\Permission\Models\Permission::create(['name' => 'menu_internet_packages', 'guard_name' => 'web']);
        DB::table('model_has_permissions')->insert(['permission_id' => $permission->id, 'model_type' => User::class, 'model_id' => $user->id]);
        $this->actingAs($user)->patchJson('/internet-packages/1/visibility', ['is_public' => false])->assertForbidden();
        $this->assertEquals(1, DB::table('internet_packages')->where('id', 1)->value('is_public'));
    }

    public function test_partner_admin_can_publish_own_package(): void
    {
        $this->actingAs($this->admin(5))->from('https://dania.viruzs.net/internet-packages')
            ->patch('https://dania.viruzs.net/internet-packages/4/visibility', ['is_public' => false])
            ->assertRedirect('https://dania.viruzs.net/internet-packages');
        $this->assertEquals(0, DB::table('internet_packages')->where('id', 4)->value('is_public'));
    }

    public function test_visibility_requires_boolean(): void
    {
        $this->withoutMiddleware(PermissionMiddleware::class);
        $this->actingAs($this->admin())->patchJson('/internet-packages/1/visibility', ['is_public' => 'anything'])->assertUnprocessable();
    }

    public function test_suspended_partner_cannot_publish_catalog(): void
    {
        DB::table('companies')->where('id', 5)->update(['status' => 'suspended']);
        $this->catalog('dania.viruzs.net')->assertForbidden();
    }
}
