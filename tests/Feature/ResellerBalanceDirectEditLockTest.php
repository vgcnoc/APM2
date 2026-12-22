<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResellerBalanceDirectEditLockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('domain')->nullable();
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->json('enabled_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->string('referral_code')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->decimal('override_fee', 15, 2)->nullable();
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->boolean('is_active')->default(true);
            $t->string('tier')->default('regular');
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('type');
            $t->decimal('amount', 15, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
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
            $t->text('status_before')->nullable();
            $t->text('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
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

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'Pusat',
            'is_holding' => true,
            'is_active' => true,
        ]);

        DB::table('users')->insert([
            [
                'id' => 1,
                'company_id' => 1,
                'name' => 'Admin',
                'email' => 'admin@test.local',
                'password' => bcrypt('secret'),
                'role' => 'admin',
                'is_active' => true,
            ],
            [
                'id' => 103,
                'company_id' => 1,
                'name' => 'Eva Rosyani',
                'email' => 'eva@test.local',
                'password' => bcrypt('secret'),
                'role' => 'reseller',
                'is_active' => true,
            ],
        ]);

        DB::table('resellers')->insert([
            'id' => 55,
            'company_id' => 1,
            'user_id' => 103,
            'outlet_name' => 'Konter Eva',
            'balance' => 21000,
            'is_active' => true,
            'tier' => 'regular',
            'status' => 'active',
        ]);

        $this->withoutMiddleware([
            CheckPermission::class,
            EnsureCompanyModule::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
    }

    public function test_direct_balance_edit_is_rejected_in_reseller_controller_and_settings_endpoints(): void
    {
        $admin = User::findOrFail(1);

        // 1. ResellerController::update rejects balance change
        $resp1 = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->put('/resellers/55', [
                'outlet_name' => 'Konter Eva Baru',
                'balance' => 51000,
                'is_active' => true,
                'tier' => 'regular',
            ]);
        $resp1->assertSessionHasErrors('balance');
        $this->assertSame(21000.0, (float) Reseller::find(55)->balance);
        $this->assertSame(0, DB::table('reseller_transactions')->count());

        // 2. ResellerController::update succeeds when balance is omitted (non-balance edit)
        $resp1Ok = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->put('/resellers/55', [
                'outlet_name' => 'Konter Eva Baru',
                'is_active' => true,
                'tier' => 'regular',
            ]);
        $resp1Ok->assertSessionHasNoErrors();
        $this->assertSame('Konter Eva Baru', Reseller::find(55)->outlet_name);
        $this->assertSame(21000.0, (float) Reseller::find(55)->balance);

        // 3. ResellerSettingController::updateUser rejects balance change
        $resp2 = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/settings/resellers/users/103/update', [
                'name' => 'Eva Rosyani',
                'email' => 'eva@test.local',
                'role' => 'reseller',
                'is_active' => true,
                'tier' => 'regular',
                'balance' => 99000,
            ]);
        $resp2->assertSessionHasErrors('balance');
        $this->assertSame(21000.0, (float) Reseller::find(55)->balance);
        $this->assertSame(0, DB::table('reseller_transactions')->count());

        // 4. ResellerSettingController::updateResellerRecord rejects balance change
        $resp3 = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/settings/resellers/record/55/update', [
                'name' => 'Konter Eva Baru',
                'is_active' => true,
                'tier' => 'regular',
                'balance' => 75000,
            ]);
        $resp3->assertSessionHasErrors('balance');
        $this->assertSame(21000.0, (float) Reseller::find(55)->balance);
        $this->assertSame(0, DB::table('reseller_transactions')->count());
    }
}
