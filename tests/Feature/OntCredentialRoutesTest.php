<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Ont;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OntCredentialRoutesTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('session.driver', 'array');
        Config::set('cache.default', 'array');
        Config::set('radius.enabled', false);
        DB::purge('sqlite');

        $this->createSchema();
        $this->seedFixtures();
    }

    private function createSchema(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('status')->default('active');
            $t->text('allowed_modules')->nullable();
            $t->text('enabled_features')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        (require base_path('database/migrations/2026_09_29_182032_create_permission_tables.php'))->up();

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('customer_code')->unique();
            $t->string('name');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('portal_affiliate_enabled')->default(true);
            $t->boolean('is_reseller')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('status')->default('active');
            $t->string('access_mode')->default('PPPOE');
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('vlan_id')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('username')->nullable();
            $t->string('code')->nullable();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS',
            'code' => 'VRS',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        DB::table('roles')->insert(['id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert([
            'role_id' => 1,
            'model_type' => User::class,
            'model_id' => $this->admin->id,
        ]);

        Area::create(['company_id' => 1, 'name' => 'Sirnajaya']);
    }

    public function test_ont_credential_helper_routes_are_not_shadowed_by_resource_show_route(): void
    {
        $cust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-ONT-01',
            'name' => 'Pahrudin',
            'status' => 'active',
        ]);

        $ont = Ont::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'serial_number' => 'ZTE-001',
            'pppoe_user' => 'pahrudin@vgc',
            'free_hotspot' => true,
            'hotspot_user' => 'pahrudin-hs',
            'hotspot_password' => 'HS-MPV2HM',
        ]);

        // 1. Endpoint check-hotspot-user tidak boleh ter-bind menjadi Ont("check-hotspot-user")
        $this->actingAs($this->admin)
            ->getJson("/onts/check-hotspot-user?user=pahrudin&ignore_ont_id={$ont->id}&ignore_customer_id={$cust->id}&pppoe_user=pahrudin@vgc")
            ->assertStatus(200)
            ->assertJson([
                'available' => true,
                'message' => 'Username hotspot tersedia dan unik.',
            ]);

        // 2. Endpoint check-pppoe-user mengembalikan JSON valid (bukan 404 model binding)
        $this->actingAs($this->admin)
            ->getJson("/onts/check-pppoe-user?user=pahrudin-baru&ignore_ont_id={$ont->id}&ignore_customer_id={$cust->id}")
            ->assertStatus(200)
            ->assertJson([
                'available' => true,
            ]);

        // 3. Endpoint generate-pppoe berjalan lancar (bukan 404 model binding)
        $this->actingAs($this->admin)
            ->getJson('/onts/generate-pppoe')
            ->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'pppoe_user',
                'pppoe_password',
            ]);
    }
}
