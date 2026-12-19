<?php

namespace Tests\Feature;

use App\Http\Controllers\PositionController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TargetMarketController;
use App\Http\Controllers\WhatsAppBlastController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Incentive;
use App\Models\Position;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AffiliateService;
use App\Services\AttendanceCalculatorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FullAppAuditFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_holding')->default(false);
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('positions', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('department')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 20)->nullable();
            $t->string('password')->default('x');
            $t->string('role')->default('staff');
            $t->integer('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->integer('area_id')->nullable();
            $t->integer('shift_id')->nullable();
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('user_id');
            $t->string('reference_id')->nullable();
            $t->string('type')->default('auto');
            $t->string('description')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->date('incentive_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->nullable()->default(1);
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

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \App\Services\DataScopeService::clearCache();

        Company::create(['id' => 1, 'name' => 'Holding', 'status' => 'active', 'is_holding' => true]);
        Company::create(['id' => 2, 'name' => 'Mitra 2', 'status' => 'active', 'is_holding' => false]);
    }

    public function test_protected_system_incentives_include_reward_prefixes(): void
    {
        $this->assertTrue(Incentive::isProtectedSystemIncentive('REWARD_GLOBAL_2026_12_1_5'));
        $this->assertTrue(Incentive::isProtectedSystemIncentive('REWARD_BRANCH_2026_12_2_1'));
        $this->assertTrue(Incentive::isProtectedSystemIncentive('REWARD_MAINT_2026_12_1_3'));
        $this->assertTrue(Incentive::isProtectedSystemIncentive('REWARD_SPECIAL_GLOBAL_2026_12_1_9'));
        $this->assertTrue(Incentive::isProtectedSystemIncentive('FIELD_DUTY_10'));
        $this->assertTrue(Incentive::isProtectedSystemIncentive('target_market_1'));
        $this->assertFalse(Incentive::isProtectedSystemIncentive('booking_cust_999', 'Fee Booking Pelanggan: John'));
    }

    public function test_belongs_to_company_derives_mitra_company_in_cli_without_auth(): void
    {
        Auth::logout();
        session()->forget('active_company_id');

        $mitraUser = User::create([
            'company_id' => 2,
            'name' => 'Staf Mitra',
            'email' => 'mitra@test.local',
            'role' => 'staff',
        ]);

        $inc = Incentive::create([
            'user_id' => $mitraUser->id,
            'amount' => 150000,
            'type' => 'auto',
            'reference_id' => 'REWARD_GLOBAL_2026_12_1_' . $mitraUser->id,
            'description' => 'Reward Absensi Terbaik',
            'status' => 'pending',
        ]);

        $this->assertSame(2, (int) $inc->company_id);
    }

    public function test_sales_employee_in_staff_portal_is_not_forced_into_affiliate_portal(): void
    {
        $salesUser = User::create([
            'company_id' => 1,
            'name' => 'Sales Internal',
            'email' => 'sales@test.local',
            'role' => 'sales',
        ]);

        $staffReq = Request::create('/customers/booking', 'GET');
        $staffReq->setLaravelSession(app('session.store'));
        $staffReq->session()->put('login_portal', 'staff');
        $staffReq->setUserResolver(fn () => $salesUser);
        $this->assertFalse(AffiliateService::usesAffiliatePortal($staffReq));

        $affReq = Request::create('/affiliate/dashboard', 'GET');
        $affReq->setLaravelSession(app('session.store'));
        $affReq->session()->put('login_portal', 'affiliate');
        $affReq->setUserResolver(fn () => $salesUser);
        $this->assertTrue(AffiliateService::usesAffiliatePortal($affReq));
    }

    public function test_position_controller_blocks_view_only_user_from_creating_position(): void
    {
        Permission::firstOrCreate(['name' => 'menu_hr_positions', 'guard_name' => 'web']);
        $viewer = User::create([
            'company_id' => 1,
            'name' => 'HR Viewer',
            'email' => 'viewer@test.local',
            'role' => 'staff',
        ]);
        $viewer->givePermissionTo('menu_hr_positions');
        Auth::login($viewer);
        session(['active_company_id' => 1]);

        $req = Request::create('/positions', 'POST', ['name' => 'Direktur Baru']);
        $req->setUserResolver(fn () => $viewer);

        $this->expectException(HttpException::class);
        (new PositionController())->store($req);
    }

    public function test_holding_hr_with_menu_settings_payroll_can_access_payroll_settings_while_mitra_is_blocked(): void
    {
        Permission::firstOrCreate(['name' => 'menu_settings_payroll', 'guard_name' => 'web']);
        $holdingHr = User::create([
            'company_id' => 1,
            'name' => 'HRD Holding',
            'email' => 'hrd@test.local',
            'role' => 'hrd',
        ]);
        $holdingHr->givePermissionTo('menu_settings_payroll');
        Auth::login($holdingHr);
        session(['active_company_id' => 1]);

        $res = (new SettingController())->payroll();
        $this->assertInstanceOf(\Inertia\Response::class, $res);

        // Mitra user with same permission must NOT read Holding disbursement API secrets
        $mitraHr = User::create([
            'company_id' => 2,
            'name' => 'HRD Mitra',
            'email' => 'hrd-mitra@test.local',
            'role' => 'hrd',
        ]);
        $mitraHr->givePermissionTo('menu_settings_payroll');
        Auth::login($mitraHr);
        session(['active_company_id' => 2]);

        $this->expectException(HttpException::class);
        (new SettingController())->payroll();
    }

    public function test_whatsapp_logout_blocks_non_superadmin(): void
    {
        $staff = User::create([
            'company_id' => 1,
            'name' => 'CS Biasa',
            'email' => 'cs@test.local',
            'role' => 'cs',
        ]);
        Auth::login($staff);

        $this->expectException(HttpException::class);
        app(WhatsAppBlastController::class)->logout();
    }

    public function test_permission_registry_contains_all_sidebar_settings_permissions(): void
    {
        $all = \App\Support\PermissionRegistry::allNames();
        $this->assertContains('menu_settings_resellers', $all);
        $this->assertContains('menu_data_masking', $all);
        $this->assertContains('menu_income_categories', $all);
        $this->assertContains('menu_expense_categories', $all);
    }
}
