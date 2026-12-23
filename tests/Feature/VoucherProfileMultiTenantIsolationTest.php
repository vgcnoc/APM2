<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Models\Company;
use App\Models\Reseller;
use App\Models\User;
use App\Models\VoucherProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherProfileMultiTenantIsolationTest extends TestCase
{
    protected Company $holding;
    protected Company $daniaMitra;
    protected User $holdingAdmin;
    protected User $daniaAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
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

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('price', 10, 2);
            $t->decimal('fee_admin', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->decimal('fee_partner', 15, 2)->default(0);
            $t->string('duration');
            $t->string('limit_rate')->nullable();
            $t->integer('shared_users')->default(1);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('require_kasbon')->default(false);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('voucher_profile_id');
            $t->decimal('sell_price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('code');
            $t->string('username');
            $t->string('password');
            $t->string('status')->default('available');
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->json('allowed_voucher_profile_ids')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('reseller_voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('voucher_profile_id');
        });

        Schema::create('radgroupreply', function (Blueprint $t) {
            $t->id();
            $t->string('groupname');
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('radgroupcheck', function (Blueprint $t) {
            $t->id();
            $t->string('groupname');
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('radusergroup', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('groupname');
            $t->integer('priority')->default(1);
        });

        $this->holding = Company::create(['id' => 1, 'name' => 'VIRUZS', 'is_holding' => true]);
        $this->daniaMitra = Company::create(['id' => 5, 'name' => 'Dania net', 'is_holding' => false]);

        $this->holdingAdmin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'super@vizbill.test',
            'role' => 'super admin',
        ]);

        $this->daniaAdmin = User::create([
            'company_id' => 5,
            'name' => 'Admin Dania',
            'email' => 'admin@dania.test',
            'role' => 'admin',
        ]);
    }

    public function test_migration_splits_shared_profiles_remaps_radius_and_restores_vcp9_name(): void
    {
        // Seed pre-migration state mimicking live DB
        DB::table('voucher_profiles')->insert([
            [
                'id' => 9,
                'name' => '13 jam 3000',
                'price' => 22000,
                'fee_reseller' => 2000,
                'duration' => '7d',
                'limit_rate' => '3M/3M',
                'shared_users' => 1,
                'is_customer_free' => false,
                'is_public_hotspot' => true,
            ],
            [
                'id' => 11,
                'name' => '6 JAM 2000',
                'price' => 2000,
                'fee_reseller' => 500,
                'duration' => '6h',
                'limit_rate' => '3M/3M',
                'shared_users' => 1,
                'is_customer_free' => false,
                'is_public_hotspot' => true,
            ],
        ]);

        DB::table('vouchers')->insert([
            ['company_id' => 1, 'voucher_profile_id' => 9, 'code' => 'P9A', 'username' => 'P9A', 'password' => 'P9A', 'sell_price' => 22000],
            ['company_id' => 1, 'voucher_profile_id' => 11, 'code' => 'P11H', 'username' => 'P11H', 'password' => 'P11H', 'sell_price' => 2000],
            ['company_id' => 5, 'voucher_profile_id' => 11, 'code' => 'P11D1', 'username' => 'P11D1', 'password' => 'P11D1', 'sell_price' => 2000],
            ['company_id' => 5, 'voucher_profile_id' => 11, 'code' => 'P11D2', 'username' => 'P11D2', 'password' => 'P11D2', 'sell_price' => 2000],
        ]);

        DB::table('radusergroup')->insert([
            ['username' => 'P11H', 'groupname' => 'vcp_11', 'priority' => 1],
            ['username' => 'P11D1', 'groupname' => 'vcp_11', 'priority' => 1],
            ['username' => 'P11D2', 'groupname' => 'vcp_11', 'priority' => 1],
        ]);

        $migration = require database_path('migrations/2026_12_23_094500_add_company_id_to_voucher_profiles_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('voucher_profiles', 'company_id'));

        // vcp_9 restored to 7 HARI and stays on Holding (1)
        $vp9 = DB::table('voucher_profiles')->where('id', 9)->first();
        $this->assertSame(1, (int) $vp9->company_id);
        $this->assertSame('7 HARI', $vp9->name);

        // vcp_11 remains on Holding (1); Dania (5) received its own cloned profile
        $vp11 = DB::table('voucher_profiles')->where('id', 11)->first();
        $this->assertSame(1, (int) $vp11->company_id);

        $daniaProfile = DB::table('voucher_profiles')->where('company_id', 5)->first();
        $this->assertNotNull($daniaProfile);
        $this->assertSame('6 JAM 2000', $daniaProfile->name);
        $this->assertNotEquals(11, $daniaProfile->id);

        // Dania's vouchers & radusergroup moved cleanly to new vcp_id while Holding stayed on vcp_11
        $this->assertSame(11, (int) DB::table('vouchers')->where('code', 'P11H')->value('voucher_profile_id'));
        $this->assertSame((int) $daniaProfile->id, (int) DB::table('vouchers')->where('code', 'P11D1')->value('voucher_profile_id'));
        $this->assertSame((int) $daniaProfile->id, (int) DB::table('vouchers')->where('code', 'P11D2')->value('voucher_profile_id'));

        $this->assertSame('vcp_11', DB::table('radusergroup')->where('username', 'P11H')->value('groupname'));
        $this->assertSame('vcp_' . $daniaProfile->id, DB::table('radusergroup')->where('username', 'P11D1')->value('groupname'));
    }

    public function test_mitra_cannot_edit_or_delete_holding_voucher_profiles_and_tenants_have_separate_lists(): void
    {
        $migration = require database_path('migrations/2026_12_23_094500_add_company_id_to_voucher_profiles_table.php');
        $migration->up();

        $holdingProfile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '7 DAYS PUSAT',
            'price' => 22000,
            'fee_reseller' => 2000,
            'duration' => '7d',
            'limit_rate' => '3M/3M',
            'shared_users' => 1,
        ]);

        $mw = [
            CheckPermission::class,
            \App\Http\Middleware\EnsureCompanyModule::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ];

        // Dania Mitra creates its own profile "13 jam 3000" -> scoped strictly to company_id 5
        $this->actingAs($this->daniaAdmin)
            ->withoutMiddleware($mw)
            ->post('/vouchers/profiles', [
                'name' => '13 jam 3000',
                'price' => 3000,
                'fee_reseller' => 500,
                'duration' => '13h',
                'limit_rate' => '2M/2M',
                'shared_users' => 1,
            ])
            ->assertRedirect();

        $daniaProfile = VoucherProfile::withoutGlobalScopes()->where('company_id', 5)->first();
        $this->assertNotNull($daniaProfile);
        $this->assertSame('13 jam 3000', $daniaProfile->name);

        // Dania Mitra attempts to overwrite or delete Holding's profile -> blocked (404 via CompanyScope) & Holding stays intact
        $this->actingAs($this->daniaAdmin)
            ->withoutMiddleware($mw)
            ->post("/vouchers/profiles/{$holdingProfile->id}/update", [
                'name' => 'HACKED BY MITRA',
                'price' => 1000,
                'fee_reseller' => 100,
                'duration' => '1h',
                'shared_users' => 1,
            ])
            ->assertStatus(404);

        $this->actingAs($this->daniaAdmin)
            ->withoutMiddleware($mw)
            ->post("/vouchers/profiles/{$holdingProfile->id}/delete")
            ->assertStatus(404);

        $this->assertSame('7 DAYS PUSAT', $holdingProfile->fresh()->name);

        // Allowed profiles for Mitra reseller only returns company_id 5 profiles
        $mitraResellerUser = User::create([
            'company_id' => 5,
            'name' => 'Reseller Dania',
            'email' => 'reseller@dania.test',
            'role' => 'reseller',
        ]);
        Reseller::create(['company_id' => 5, 'user_id' => $mitraResellerUser->id, 'is_active' => true]);

        $allowedIds = VoucherProfile::allowedForResellerUser($mitraResellerUser)->pluck('id')->all();
        $this->assertContains($daniaProfile->id, $allowedIds);
        $this->assertNotContains($holdingProfile->id, $allowedIds);
    }
}
