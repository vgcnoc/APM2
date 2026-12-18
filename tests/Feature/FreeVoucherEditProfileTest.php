<?php

namespace Tests\Feature;

use App\Http\Controllers\VoucherController;
use App\Models\Ont;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class FreeVoucherEditProfileTest extends TestCase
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('role')->nullable()->default('admin');
            $t->boolean('is_active')->default(true);
            $t->string('password')->nullable();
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
        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->string('duration')->nullable();
            $t->string('limit_rate')->nullable();
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('voucher_profile_id');
            $t->decimal('sell_price', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('code')->unique();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_free')->default(true);
            $t->string('payment_method')->nullable()->default('free');
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->timestamps();
        });

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Admin',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'password' => bcrypt('secret'),
        ]);
        $this->be($admin);
    }

    public function test_update_free_voucher_can_preserve_and_sync_30_days_profile(): void
    {
        $freeCrew = VoucherProfile::create([
            'name' => 'Gratis Crew',
            'price' => 0,
            'duration' => 'Unlimited',
            'is_customer_free' => false,
        ]);
        $thirtyDays = VoucherProfile::create([
            'name' => '30 DAYS',
            'price' => 30000,
            'duration' => '30d',
            'is_customer_free' => false,
        ]);

        $voucher = Voucher::withoutEvents(fn () => Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $freeCrew->id,
            'sell_price' => 0,
            'code' => 'HELI30D',
            'username' => 'HELI30D',
            'password' => 'HELI30D',
            'status' => 'used',
            'is_active' => true,
            'is_free' => true,
            'payment_method' => 'free',
        ]));

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $radiusMock->shouldReceive('guard')->andReturnNull();
        $radiusMock->shouldReceive('ensureVoucherProfileGroupSynced')->once();
        $radiusMock->shouldReceive('syncVouchers')->once();
        $this->app->instance(RadiusService::class, $radiusMock);

        $request = Request::create("/vouchers/free/{$voucher->id}/update", 'POST', [
            'username' => 'HELI30D',
            'password' => 'HELI521',
            'buyer_name' => 'RESELLER HELI',
            'buyer_phone' => '08123456789',
            'voucher_profile_id' => $thirtyDays->id,
        ]);

        $response = (new VoucherController())->updateFree($request, $voucher);

        $this->assertSame($thirtyDays->id, $voucher->fresh()->voucher_profile_id);
        $this->assertSame('HELI521', $voucher->fresh()->password);
        $this->assertSame('RESELLER HELI', $voucher->fresh()->buyer_name);
        $this->assertNotNull($response->getSession()->get('success'));
        $this->assertNull($response->getSession()->get('warning'));
    }

    public function test_update_free_voucher_rejects_duplicate_or_customer_colliding_username(): void
    {
        $thirtyDays = VoucherProfile::create([
            'name' => '30 DAYS',
            'price' => 30000,
            'duration' => '30d',
            'is_customer_free' => false,
        ]);

        DB::table('customers')->insert([
            'id' => 261,
            'company_id' => 1,
            'name' => 'HELI',
            'customer_code' => 'CUS-001261',
        ]);
        DB::table('onts')->insert([
            'company_id' => 1,
            'ont_id' => 'V2167',
            'customer_id' => 261,
            'pppoe_user' => 'SAKKIA',
            'hotspot_user' => 'SAKKIA',
        ]);

        Voucher::withoutEvents(fn () => Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $thirtyDays->id,
            'sell_price' => 0,
            'code' => 'EXISTING1',
            'username' => 'EXISTING1',
            'password' => 'EXISTING1',
            'status' => 'available',
            'is_active' => true,
            'is_free' => true,
            'payment_method' => 'free',
        ]));

        $voucher = Voucher::withoutEvents(fn () => Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $thirtyDays->id,
            'sell_price' => 0,
            'code' => 'SAKKIA',
            'username' => 'SAKKIA',
            'password' => 'SAKKIA',
            'status' => 'used',
            'is_active' => true,
            'is_free' => true,
            'payment_method' => 'free',
        ]));

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $radiusMock->shouldNotReceive('syncVouchers');
        $this->app->instance(RadiusService::class, $radiusMock);

        // 1. Keeping conflicting customer username must be rejected
        $resCustomerCollision = (new VoucherController())->updateFree(Request::create("/vouchers/free/{$voucher->id}/update", 'POST', [
            'username' => 'SAKKIA',
            'password' => 'SAKKI521',
            'buyer_name' => 'RESELLER HELI',
            'voucher_profile_id' => $thirtyDays->id,
        ]), $voucher);

        $this->assertTrue($resCustomerCollision->getSession()->has('errors'));
        $this->assertSame('SAKKIA', $voucher->fresh()->username);

        // 2. Changing to another voucher's username must also be rejected (case-insensitive)
        $resVoucherCollision = (new VoucherController())->updateFree(Request::create("/vouchers/free/{$voucher->id}/update", 'POST', [
            'username' => ' existing1 ',
            'password' => 'SAKKI521',
            'voucher_profile_id' => $thirtyDays->id,
        ]), $voucher);

        $this->assertTrue($resVoucherCollision->getSession()->has('errors'));
        $this->assertSame('SAKKIA', $voucher->fresh()->username);
    }

    public function test_update_free_voucher_can_rename_username_safely_without_removing_protected_customer_radius(): void
    {
        $thirtyDays = VoucherProfile::create([
            'name' => '30 DAYS',
            'price' => 30000,
            'duration' => '30d',
            'is_customer_free' => false,
        ]);

        DB::table('onts')->insert([
            'company_id' => 1,
            'ont_id' => 'V2167',
            'customer_id' => 261,
            'pppoe_user' => 'SAKKIA',
            'hotspot_user' => 'SAKKIA',
        ]);

        $voucher = Voucher::withoutEvents(fn () => Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $thirtyDays->id,
            'sell_price' => 0,
            'code' => 'SAKKIA',
            'username' => 'SAKKIA',
            'password' => 'SAKKI521',
            'status' => 'used',
            'is_active' => true,
            'is_free' => true,
            'payment_method' => 'free',
        ]));

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $radiusMock->shouldReceive('guard')->andReturnNull();
        $radiusMock->shouldReceive('ensureVoucherProfileGroupSynced')->once();
        $radiusMock->shouldReceive('syncVouchers')->once();
        $radiusMock->shouldNotReceive('removeUser');
        $radiusMock->shouldNotReceive('disconnect');
        $this->app->instance(RadiusService::class, $radiusMock);

        $response = (new VoucherController())->updateFree(Request::create("/vouchers/free/{$voucher->id}/update", 'POST', [
            'username' => ' heli30 ',
            'password' => 'HELI521',
            'buyer_name' => 'RESELLER HELI',
            'voucher_profile_id' => $thirtyDays->id,
        ]), $voucher);

        $fresh = $voucher->fresh();
        $this->assertSame('HELI30', $fresh->code);
        $this->assertSame('HELI30', $fresh->username);
        $this->assertSame('HELI521', $fresh->password);
        $this->assertNotNull($response->getSession()->get('success'));
    }

    public function test_store_blocks_voucher_username_already_used_by_ont_pppoe(): void
    {
        $thirtyDays = VoucherProfile::create([
            'name' => '30 DAYS',
            'price' => 30000,
            'duration' => '30d',
            'is_customer_free' => false,
        ]);

        DB::table('onts')->insert([
            'company_id' => 1,
            'ont_id' => 'V1785',
            'customer_id' => 261,
            'pppoe_user' => 'SAKKIA',
            'hotspot_user' => 'SAKKIA',
        ]);

        $request = Request::create('/vouchers', 'POST', [
            'mode' => 'single',
            'is_free' => true,
            'cost_type' => 'free',
            'voucher_profile_id' => $thirtyDays->id,
            'username' => 'SAKKIA',
            'password' => 'SAKKIA',
            'login_type' => 'username_only',
        ]);

        $response = (new VoucherController())->store($request);

        $this->assertSame(0, Voucher::where('code', 'SAKKIA')->count());
        $this->assertTrue($response->getSession()->has('errors'));
    }

    public function test_deleting_conflicting_voucher_does_not_disconnect_or_remove_customer_hotspot_from_radius(): void
    {
        $thirtyDays = VoucherProfile::create([
            'name' => '30 DAYS',
            'price' => 30000,
            'duration' => '30d',
            'is_customer_free' => false,
        ]);

        DB::table('onts')->insert([
            'company_id' => 1,
            'ont_id' => 'V2167',
            'customer_id' => 261,
            'pppoe_user' => null,
            'hotspot_user' => 'SAKKIA',
        ]);

        $voucher = Voucher::withoutEvents(fn () => Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $thirtyDays->id,
            'sell_price' => 0,
            'code' => 'SAKKIA',
            'username' => 'SAKKIA',
            'password' => 'SAKKI521',
            'status' => 'used',
            'is_active' => true,
            'is_free' => true,
            'payment_method' => 'free',
        ]));

        $radiusMock = Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('enabled')->andReturn(true);
        $radiusMock->shouldNotReceive('disconnect');
        $radiusMock->shouldNotReceive('removeUser');

        $svc = new \App\Services\VoucherDeletionService($radiusMock);
        $result = $svc->deleteVouchers(collect([$voucher]), auth()->user(), 'admin');

        $this->assertTrue($result['success']);
        $this->assertSame(0, Voucher::where('id', $voucher->id)->count());
    }
}
