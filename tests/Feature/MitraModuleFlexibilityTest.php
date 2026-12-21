<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AffiliateManagementController;
use App\Http\Controllers\BestAttendanceController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataMigrationController;
use App\Http\Controllers\NetworkDataController;
use App\Http\Controllers\NetworkRadarController;
use App\Http\Controllers\ResellerClientController;
use App\Http\Controllers\ResellerSettingController;
use App\Http\Controllers\SpecialAttendanceController;
use App\Http\Controllers\TargetMarketController;
use App\Http\Middleware\EnsureAffiliatePortalAccess;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Company;
use App\Models\Employee;
use App\Models\InternetPackage;
use App\Models\Radius\Nas;
use App\Models\Reseller;
use App\Models\Router;
use App\Models\Setting;
use App\Models\TargetMarketLog;
use App\Models\TargetMarketProgram;
use App\Models\User;
use App\Services\AffiliateService;
use App\Services\AttendanceCalculatorService;
use App\Services\InstantExternalMigrationService;
use App\Services\RouterTrafficService;
use App\Services\TargetMarketService;
use App\Support\ResellerDepositPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MitraModuleFlexibilityTest extends TestCase
{
    private Company $holding;
    private Company $mitraA;
    private Company $mitraB;
    private User $superAdmin;
    private User $mitraAAdmin;
    private User $mitraBAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');
        DB::purge('radius');

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('tagline')->nullable();
            $t->string('logo_url')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('status')->default('active');
            $t->integer('max_customers')->nullable();
            $t->json('allowed_modules')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'key']);
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->string('phone')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('address')->nullable();
            $t->integer('radius_meters')->default(0);
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 12, 2)->default(150000);
            $t->string('rate_limit')->nullable();
            $t->integer('speed_mbps')->default(20);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('customer_code')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('psb_received_by')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->date('activation_date')->nullable();
            $t->date('registration_date')->nullable();
            $t->boolean('is_migrated')->default(false);
            $t->boolean('is_reseller')->default(false);
            $t->timestamp('billing_isolated_at')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->string('name');
            $t->string('pon_port')->nullable();
            $t->string('splitter_ratio')->nullable();
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->timestamps();
        });

        Schema::connection('radius')->create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
            $t->timestamps();
        });

        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('nas_id')->nullable();
            $t->string('name');
            $t->integer('api_port')->default(8728);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('start_time')->default('08:00:00');
            $t->string('end_time')->default('17:00:00');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('details')->nullable();
            $t->timestamps();
        });

        Schema::create('target_market_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('title');
            $t->string('concept')->default('milestone_volume');
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->integer('period_month')->default(12);
            $t->integer('period_year')->default(2026);
            $t->integer('target_quota')->default(10);
            $t->string('target_role')->nullable();
            $t->unsignedBigInteger('target_area_id')->nullable();
            $t->decimal('reward_flat', 12, 2)->default(50000);
            $t->decimal('reward_bonus_target', 12, 2)->default(100000);
            $t->json('rules')->nullable();
            $t->text('description')->nullable();
            $t->boolean('auto_disburse')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('target_market_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('program_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('incentive_id')->nullable();
            $t->integer('period_month')->default(12);
            $t->integer('period_year')->default(2026);
            $t->decimal('base_reward', 12, 2)->default(0);
            $t->decimal('tier_reward', 12, 2)->default(0);
            $t->decimal('area_reward', 12, 2)->default(0);
            $t->decimal('package_reward', 12, 2)->default(0);
            $t->decimal('target_achieved_reward', 12, 2)->default(0);
            $t->decimal('total_reward', 12, 2)->default(0);
            $t->string('status')->default('approved');
            $t->json('breakdown')->nullable();
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->string('reference_id')->nullable();
            $t->string('description')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('type')->default('auto');
            $t->date('incentive_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Cache::flush();

        $this->holding = Company::create([
            'id' => 1,
            'name' => 'PT Holding Pusat',
            'code' => 'HOLD',
            'status' => 'active',
            'is_holding' => true,
        ]);

        $this->mitraA = Company::create([
            'id' => 2,
            'name' => 'BOINET Mandiri',
            'code' => 'BOI',
            'status' => 'active',
            'max_customers' => 250,
            'allowed_modules' => ['customers', 'billing', 'data_migration', 'target_market', 'best_attendance', 'dashboard_realtime'],
            'is_holding' => false,
        ]);

        $this->mitraB = Company::create([
            'id' => 3,
            'name' => 'Mitra Basic Terbatas',
            'code' => 'BAS',
            'status' => 'active',
            'allowed_modules' => ['customers', 'billing', 'attendance', 'payroll'],
            'is_holding' => false,
        ]);

        $this->superAdmin = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Admin Holding',
            'email' => 'holding@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->mitraAAdmin = User::create([
            'company_id' => $this->mitraA->id,
            'name' => 'Admin Mitra A',
            'email' => 'admin.a@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->mitraBAdmin = User::create([
            'company_id' => $this->mitraB->id,
            'name' => 'Admin Mitra B',
            'email' => 'admin.b@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_manajemen_mitra_self_service_isolation_and_privilege_escalation_protection(): void
    {
        $ctrl = new CompanyController();

        // Admin Mitra diblokir 403 dari menu Manajemen Mitra (khusus Super Admin Holding Pusat)
        Auth::login($this->mitraAAdmin);
        $indexReq = Request::create('/settings/companies', 'GET');
        $indexReq->setUserResolver(fn () => $this->mitraAAdmin);
        $blockedIndex = false;
        try {
            $ctrl->index($indexReq);
        } catch (HttpException $e) {
            $blockedIndex = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedIndex, 'Admin Mitra harus diblokir 403 dari GET /settings/companies');

        $updateReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => 'BOINET Enterprise',
        ]);
        $updateReq->setUserResolver(fn () => $this->mitraAAdmin);
        $blockedSelfUpdate = false;
        try {
            $ctrl->update($updateReq, $this->mitraA);
        } catch (HttpException $e) {
            $blockedSelfUpdate = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedSelfUpdate, 'Admin Mitra harus diblokir 403 dari update Manajemen Mitra');

        // Super Admin Holding tetap dapat mengelola perusahaan Mitra
        Auth::login($this->superAdmin);
        $holdingIndexReq = Request::create('/settings/companies', 'GET');
        $holdingIndexReq->setUserResolver(fn () => $this->superAdmin);
        $holdingResp = $ctrl->index($holdingIndexReq);
        $ref = new \ReflectionProperty($holdingResp, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($holdingResp);
        $this->assertTrue($props['is_holding_super_admin']);
        $this->assertGreaterThanOrEqual(2, count($props['companies']));

        // Cross-tenant update oleh Admin Mitra juga wajib abort 403
        Auth::login($this->mitraAAdmin);
        $crossUpdateReq = Request::create("/settings/companies/{$this->mitraB->id}/update", 'POST', [
            'name' => 'Hijacked Mitra B',
        ]);
        $crossUpdateReq->setUserResolver(fn () => $this->mitraAAdmin);
        $this->expectException(HttpException::class);
        $ctrl->update($crossUpdateReq, $this->mitraB);
    }

    public function test_manajemen_mitra_blocks_feature_changes_when_holding_locks_governance_switch(): void
    {
        $ctrl = new CompanyController();
        $this->mitraA->setSetting('feature_mitra_self_manage_features', '0');
        $this->mitraA->setSetting('feature_psb_survey_required', '1');

        // Admin Mitra diblokir 403 saat mencoba ubah profil/fitur via /settings/companies
        Auth::login($this->mitraAAdmin);
        $updateReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => 'BOINET Mandiri',
            'phone' => '081234567890',
            'features' => [
                'psb_survey_required' => false,
                'dashboard_finance_enabled' => false,
            ],
        ]);
        $updateReq->setUserResolver(fn () => $this->mitraAAdmin);
        $blocked = false;
        try {
            $ctrl->update($updateReq, $this->mitraA);
        } catch (HttpException $e) {
            $blocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blocked);

        $fresh = $this->mitraA->fresh();
        $this->assertTrue($fresh->hasFeature('psb_survey_required'));
        $this->assertFalse($fresh->hasFeature('mitra_self_manage_features'));

        // Mitra Admin MUST NOT be able to switch company or create new company
        $switchReq = Request::create('/settings/companies/switch/1', 'POST');
        $switchReq->setUserResolver(fn () => $this->mitraAAdmin);
        $this->expectException(HttpException::class);
        $ctrl->switchCompany($switchReq, 1);
    }

    public function test_data_migration_allows_authorized_mitra_with_strict_tenant_lock_and_blocks_disabled_mitra(): void
    {
        $ctrl = app(DataMigrationController::class);
        $middleware = new EnsureCompanyModule();

        // Mitra B does NOT have data_migration module -> middleware aborts 403
        Auth::login($this->mitraBAdmin);
        $reqB = Request::create('/settings/data-migration', 'GET');
        $reqB->setUserResolver(fn () => $this->mitraBAdmin);

        $blockedByMiddleware = false;
        try {
            $middleware->handle($reqB, fn ($r) => response('OK'), 'data_migration');
        } catch (HttpException $e) {
            $blockedByMiddleware = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedByMiddleware);

        // Even directly calling controller for Mitra B MUST abort 403
        $blockedByCtrl = false;
        try {
            $ctrl->index($reqB);
        } catch (HttpException $e) {
            $blockedByCtrl = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedByCtrl);

        // Admin Mitra A (meski data_migration aktif di perusahaan) tetap diblokir 403 — Data Migration khusus Super Admin Pusat
        Auth::login($this->mitraAAdmin);
        $reqA = Request::create('/settings/data-migration', 'GET', ['company_id' => $this->mitraA->id]);
        $reqA->setUserResolver(fn () => $this->mitraAAdmin);
        $blockedMitraA = false;
        try {
            $ctrl->index($reqA);
        } catch (HttpException $e) {
            $blockedMitraA = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedMitraA, 'Admin Mitra harus diblokir 403 dari Data Migration Center');

        // Super Admin Holding tetap dapat membuka Data Migration Center untuk perusahaan Mitra target mana pun
        Auth::login($this->superAdmin);
        $reqHolding = Request::create('/settings/data-migration', 'GET', ['company_id' => $this->mitraA->id]);
        $reqHolding->setUserResolver(fn () => $this->superAdmin);
        $respHolding = $ctrl->index($reqHolding);

        $ref = new \ReflectionProperty($respHolding, 'props');
        $ref->setAccessible(true);
        $propsH = $ref->getValue($respHolding);

        $this->assertTrue($propsH['is_holding_super_admin']);
        $this->assertSame($this->mitraA->id, $propsH['target_company_id']);

        // Cross-tenant router connection lookup in InstantExternalMigrationService MUST throw
        $nasB = Nas::create([
            'company_id' => $this->mitraB->id,
            'nasname' => '10.99.99.1',
            'shortname' => 'NAS-B',
            'api_user' => 'api',
            'api_password' => 'pass',
        ]);
        $routerB = Router::create([
            'company_id' => $this->mitraB->id,
            'nas_id' => $nasB->id,
            'name' => 'MikroTik Mitra B',
            'api_port' => 8728,
        ]);

        $instant = app(InstantExternalMigrationService::class);
        $this->expectException(\RuntimeException::class);
        $instant->resolveRouterConnection(['router_id' => $routerB->id], $this->mitraA->id);
    }

    public function test_target_market_is_independent_from_payroll_and_enforces_tenant_isolation(): void
    {
        $middleware = new EnsureCompanyModule();
        $ctrl = new TargetMarketController();

        // Mitra A HAS target_market WITHOUT payroll -> allowed
        Auth::login($this->mitraAAdmin);
        $reqA = Request::create('/bonus-target-market', 'GET');
        $reqA->setUserResolver(fn () => $this->mitraAAdmin);
        $resA = $middleware->handle($reqA, fn () => response('OK'), 'target_market');
        $this->assertSame('OK', $resA->getContent());

        // Mitra B HAS payroll WITHOUT target_market -> 403
        Auth::login($this->mitraBAdmin);
        $reqB = Request::create('/bonus-target-market', 'GET');
        $reqB->setUserResolver(fn () => $this->mitraBAdmin);
        $blocked = false;
        try {
            $middleware->handle($reqB, fn () => response('OK'), 'target_market');
        } catch (HttpException $e) {
            $blocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blocked);

        // Customer activation in Mitra B (no target_market) MUST NOT generate any TargetMarketLog
        $pkgB = InternetPackage::create(['company_id' => $this->mitraB->id, 'name' => 'Paket B', 'price' => 150000]);
        $salesB = User::create([
            'company_id' => $this->mitraB->id,
            'name' => 'Sales B',
            'email' => 'sales.b@test.local',
            'role' => 'sales',
            'is_active' => true,
        ]);
        TargetMarketProgram::create([
            'company_id' => $this->mitraB->id,
            'title' => 'Prog B Legacy',
            'concept' => 'milestone_volume',
            'period_month' => 12,
            'period_year' => 2026,
            'target_quota' => 5,
            'reward_flat' => 50000,
            'is_active' => true,
        ]);
        $custB = \App\Models\Customer::create([
            'company_id' => $this->mitraB->id,
            'package_id' => $pkgB->id,
            'sales_id' => $salesB->id,
            'name' => 'Pelanggan B',
            'status' => 'active',
            'activation_date' => '2026-12-15',
        ]);
        TargetMarketService::processCustomerActivation($custB);
        $this->assertSame(0, TargetMarketLog::where('company_id', $this->mitraB->id)->count());

        // Cross-tenant program toggle from Mitra A on Mitra B program MUST abort 403
        $progB = TargetMarketProgram::first();
        Auth::login($this->mitraAAdmin);
        $this->app['request'] = Request::create("/bonus-target-market/programs/{$progB->id}/toggle", 'POST');
        $this->app['request']->setUserResolver(fn () => $this->mitraAAdmin);

        $crossDenied = false;
        try {
            $ctrl->toggleProgram($progB);
        } catch (HttpException $e) {
            $crossDenied = $e->getStatusCode() === 403;
        }
        $this->assertTrue($crossDenied);
    }

    public function test_best_attendance_is_independent_from_attendance_and_scoped_per_company(): void
    {
        $middleware = new EnsureCompanyModule();
        $ctrl = new BestAttendanceController();

        // Mitra A HAS best_attendance WITHOUT attendance -> middleware allows best_attendance, blocks attendance
        Auth::login($this->mitraAAdmin);
        $reqA = Request::create('/absen-terbaik', 'GET');
        $reqA->setUserResolver(fn () => $this->mitraAAdmin);
        $this->assertSame('OK', $middleware->handle($reqA, fn () => response('OK'), 'best_attendance')->getContent());

        // Mitra B HAS attendance WITHOUT best_attendance -> middleware blocks best_attendance (403)
        Auth::login($this->mitraBAdmin);
        $reqB = Request::create('/absen-terbaik', 'GET');
        $reqB->setUserResolver(fn () => $this->mitraBAdmin);
        $blocked = false;
        try {
            $middleware->handle($reqB, fn () => response('OK'), 'best_attendance');
        } catch (HttpException $e) {
            $blocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blocked);

        // Sync rewards MUST fail cleanly when active company lacks best_attendance
        $syncRes = AttendanceCalculatorService::syncBestAttendanceRewardsToPayroll('2026-11');
        $this->assertFalse($syncRes['success']);

        // BestAttendanceController::employeeDetail MUST reject employee belonging to another company
        $empB = Employee::create([
            'company_id' => $this->mitraB->id,
            'name' => 'Teknisi B',
            'email' => 'teknisi.b@test.local',
            'status' => 'active',
        ]);
        Auth::login($this->mitraAAdmin);
        $detailReq = Request::create("/absen-terbaik/employee-detail/{$empB->id}", 'GET');
        $detailReq->setUserResolver(fn () => $this->mitraAAdmin);

        $notFound = false;
        try {
            $ctrl->employeeDetail($detailReq, $empB->id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $notFound = true;
        }
        $this->assertTrue($notFound);
    }

    public function test_dashboard_realtime_and_feature_toggles_behave_flexibly_per_mitra(): void
    {
        $middleware = new EnsureCompanyModule();

        // Mitra A HAS dashboard_realtime -> passes middleware
        Auth::login($this->mitraAAdmin);
        $reqA = Request::create('/dashboard/realtime', 'GET');
        $reqA->setUserResolver(fn () => $this->mitraAAdmin);
        $this->assertSame('OK', $middleware->handle($reqA, fn () => response('OK'), 'dashboard_realtime')->getContent());

        // Mitra B lacks dashboard_realtime -> 403
        Auth::login($this->mitraBAdmin);
        $reqB = Request::create('/dashboard/realtime', 'GET');
        $reqB->setUserResolver(fn () => $this->mitraBAdmin);
        $blockedRt = false;
        try {
            $middleware->handle($reqB, fn () => response('OK'), 'dashboard_realtime');
        } catch (HttpException $e) {
            $blockedRt = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedRt);

        // Parent module coupling for Dashboard features:
        // Mitra A lacks 'network', 'vouchers', 'tickets', 'attendance' -> those dashboard features evaluate to false automatically
        $this->assertTrue($this->mitraA->hasFeature('dashboard_finance_enabled')); // billing IS enabled
        $this->assertFalse($this->mitraA->hasFeature('dashboard_vouchers_enabled')); // no vouchers module
        $this->assertFalse($this->mitraA->hasFeature('dashboard_ftth_enabled'));     // no network module
        $this->assertFalse($this->mitraA->hasFeature('dashboard_tickets_enabled'));  // no tickets module
        $this->assertFalse($this->mitraA->hasFeature('dashboard_attendance_enabled')); // no attendance module

        // Quick lookup mode=voucher when vouchers module is disabled MUST return 403
        Auth::login($this->mitraAAdmin);
        $dashCtrl = new DashboardController();
        $lookupReq = Request::create('/dashboard/quick-lookup', 'GET', ['mode' => 'voucher', 'q' => 'VCR01']);
        $lookupReq->setLaravelSession(app('session.store'));
        $lookupReq->setUserResolver(fn () => $this->mitraAAdmin);
        $lookupRes = $dashCtrl->quickLookup($lookupReq);
        $this->assertSame(403, $lookupRes->getStatusCode());
    }

    public function test_edit_mitra_bank_mode_pg_cleanup_status_enforcement_and_max_customers_quota(): void
    {
        $ctrl = new CompanyController();
        Setting::set('payment_banks', json_encode([
            ['bank_name' => 'BCA Holding', 'account_number' => '111222333', 'account_name' => 'PT Holding'],
        ]));

        // 1. custom bank_mode MUST reject empty banks
        Auth::login($this->superAdmin);
        $emptyBankReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => 'BOINET Mandiri',
            'code' => 'BOI',
            'status' => 'active',
            'bank_mode' => 'custom',
            'payment_banks' => [['bank_name' => '', 'account_number' => '', 'account_name' => '']],
        ]);
        $emptyBankReq->setUserResolver(fn () => $this->superAdmin);
        $validationFailed = false;
        try {
            $ctrl->update($emptyBankReq, $this->mitraA);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $validationFailed = true;
        }
        $this->assertTrue($validationFailed);

        // 2. custom PG -> save -> then switch to disabled MUST wipe all secret keys
        $pgCustomReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => 'BOINET Mandiri',
            'code' => 'BOI',
            'status' => 'active',
            'bank_mode' => 'disabled',
            'pg_mode' => 'custom',
            'pg_provider' => 'midtrans',
            'pg_environment' => 'production',
            'pg_merchant_id' => 'M-123',
            'pg_api_key' => 'SB-Mid-secret-key',
        ]);
        $pgCustomReq->setUserResolver(fn () => $this->superAdmin);
        $ctrl->update($pgCustomReq, $this->mitraA);

        $freshA = $this->mitraA->fresh();
        $this->assertSame([], $freshA->getEffectivePaymentBanks()); // disabled NEVER falls back to Holding banks!
        $this->assertSame('SB-Mid-secret-key', $freshA->getOwnSetting('midtrans_server_key'));

        $pgDisableReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => 'BOINET Mandiri',
            'code' => 'BOI',
            'status' => 'active',
            'bank_mode' => 'disabled',
            'pg_mode' => 'disabled',
        ]);
        $pgDisableReq->setUserResolver(fn () => $this->superAdmin);
        $ctrl->update($pgDisableReq, $this->mitraA);

        $freshA2 = $this->mitraA->fresh();
        $this->assertSame('', (string) $freshA2->getOwnSetting('pg_api_key', ''));
        $this->assertSame('', (string) $freshA2->getOwnSetting('midtrans_server_key', ''));

        // 3. Suspended company MUST block EnsureCompanyModule (403)
        $this->mitraA->update(['status' => 'suspended']);
        Cache::forget("company_safe_{$this->mitraA->id}");
        $this->mitraAAdmin->unsetRelation('company');

        Auth::login($this->mitraAAdmin);
        $middleware = new EnsureCompanyModule();
        $reqSusp = Request::create('/customers', 'GET');
        $reqSusp->setUserResolver(fn () => $this->mitraAAdmin);
        $suspendedBlocked = false;
        try {
            $middleware->handle($reqSusp, fn () => response('OK'), 'customers');
        } catch (HttpException $e) {
            $suspendedBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($suspendedBlocked);

        // 4. max_customers quota enforcement helper
        Auth::login($this->mitraBAdmin);
        $this->mitraB->update(['max_customers' => 1]);
        $this->assertFalse($this->mitraB->hasReachedCustomerLimit());
        \App\Models\Customer::create([
            'company_id' => $this->mitraB->id,
            'name' => 'Quota Cust 1',
            'status' => 'active',
        ]);
        $this->assertTrue($this->mitraB->fresh()->hasReachedCustomerLimit());
    }

    public function test_network_data_and_radar_tikor_are_independently_configurable_per_mitra(): void
    {
        $ctrl = new CompanyController();
        Auth::login($this->superAdmin);
        $indexReq = Request::create('/settings/companies', 'GET');
        $indexReq->setUserResolver(fn () => $this->superAdmin);
        $resp = $ctrl->index($indexReq);
        $ref = new \ReflectionProperty($resp, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($resp);

        $presetIds = collect($props['company_presets'])->pluck('id')->all();
        $this->assertContains('network_radar_isp', $presetIds);

        // Beri Mitra B modul network_data & radar_tikor TANPA modul FTTH berat ('network')
        $this->mitraB->update([
            'allowed_modules' => ['customers', 'billing', 'network_data', 'radar_tikor'],
        ]);
        Cache::forget("company_safe_{$this->mitraB->id}");
        $this->mitraBAdmin->unsetRelation('company');

        Auth::login($this->mitraBAdmin);
        $middleware = new EnsureCompanyModule();

        // Lulus network_data & radar_tikor
        $reqNd = Request::create('/network-data', 'GET');
        $reqNd->setUserResolver(fn () => $this->mitraBAdmin);
        $this->assertSame('OK', $middleware->handle($reqNd, fn () => response('OK'), 'network_data')->getContent());

        $reqRt = Request::create('/network-radar', 'GET');
        $reqRt->setUserResolver(fn () => $this->mitraBAdmin);
        $this->assertSame('OK', $middleware->handle($reqRt, fn () => response('OK'), 'radar_tikor')->getContent());

        // Ditolak modul FTTH OSP ('network')
        $reqFtth = Request::create('/olts', 'GET');
        $reqFtth->setUserResolver(fn () => $this->mitraBAdmin);
        $ftthBlocked = false;
        try {
            $middleware->handle($reqFtth, fn () => response('OK'), 'network');
        } catch (HttpException $e) {
            $ftthBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($ftthBlocked);

        // Self-service toggle off radar_tikor_enabled -> blokir Radar Tikor, Data Jaringan tetap aktif
        $this->mitraB->setSetting('feature_radar_tikor_enabled', '0');
        $freshB = $this->mitraB->fresh();
        $this->assertTrue($freshB->hasFeature('network_data_enabled'));
        $this->assertFalse($freshB->hasFeature('radar_tikor_enabled'));

        $radarCtrl = new NetworkRadarController();
        $radarBlocked = false;
        try {
            $radarCtrl->index();
        } catch (HttpException $e) {
            $radarBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($radarBlocked);

        // Self-service toggle off network_data_enabled -> blokir Data Jaringan
        $this->mitraB->setSetting('feature_network_data_enabled', '0');
        $ndCtrl = new NetworkDataController();
        $ndBlocked = false;
        try {
            $ndCtrl->index($reqNd);
        } catch (HttpException $e) {
            $ndBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($ndBlocked);
    }

    public function test_partner_portals_enforce_modules_and_operational_status(): void
    {
        if (!Schema::hasTable('resellers')) {
            Schema::create('resellers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->default(1);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->unsignedBigInteger('parent_id')->nullable();
                $t->decimal('balance', 12, 2)->default(0);
                $t->decimal('override_fee', 12, 2)->nullable();
                $t->boolean('is_active')->default(true);
                $t->string('tier')->default('regular');
                $t->boolean('can_sell_vouchers')->default(true);
                $t->boolean('can_pay_bills')->default(true);
                $t->string('status')->default('active');
                $t->string('referral_code')->nullable();
                $t->string('outlet_name')->nullable();
                $t->json('allowed_voucher_profile_ids')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (!Schema::hasTable('affiliate_profiles')) {
            Schema::create('affiliate_profiles', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->default(1);
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('upline_id')->nullable();
                $t->string('referral_code')->nullable();
                $t->decimal('balance', 12, 2)->default(0);
                $t->string('status')->default('active');
                $t->timestamps();
            });
        }

        // Aktifkan resellers & customer_portal TANPA vouchers dan TANPA affiliates di Mitra B
        $this->mitraB->update([
            'allowed_modules' => ['customers', 'billing', 'resellers', 'customer_portal'],
        ]);
        Cache::forget("company_safe_{$this->mitraB->id}");
        $this->mitraBAdmin->unsetRelation('company');

        $resellerUser = User::create([
            'company_id' => $this->mitraB->id,
            'name' => 'Reseller Mitra B',
            'email' => 'reseller-b@mitrab.test',
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $resellerRecord = Reseller::create([
            'company_id' => $this->mitraB->id,
            'user_id' => $resellerUser->id,
            'balance' => 500000,
            'is_active' => true,
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
            'status' => 'active',
        ]);
        AffiliateProfile::create([
            'company_id' => $this->mitraB->id,
            'user_id' => $resellerUser->id,
            'referral_code' => 'AFF-B',
            'status' => 'active',
        ]);

        Auth::login($resellerUser);
        $moduleMiddleware = new EnsureCompanyModule();
        $affMiddleware = new EnsureAffiliatePortalAccess();

        // /client-area & /my diizinkan karena resellers & customer_portal aktif
        $reqClient = Request::create('/client-area/dashboard', 'GET');
        $reqClient->setUserResolver(fn () => $resellerUser);
        $this->assertSame('OK', $moduleMiddleware->handle($reqClient, fn () => response('OK'), 'resellers')->getContent());

        $reqMy = Request::create('/my/dashboard', 'GET');
        $reqMy->setUserResolver(fn () => $resellerUser);
        $this->assertSame('OK', $moduleMiddleware->handle($reqMy, fn () => response('OK'), 'customer_portal')->getContent());

        // /affiliate ditolak karena modul affiliates nonaktif di Mitra B
        $affBlocked = false;
        try {
            $affMiddleware->handle(Request::create('/affiliate/dashboard', 'GET')->setUserResolver(fn () => $resellerUser), fn () => response('OK'));
        } catch (HttpException $e) {
            $affBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($affBlocked);

        // Generate voucher di client-area ditolak jika modul vouchers nonaktif di Mitra B
        $rcCtrl = new ResellerClientController();
        $genResp = $rcCtrl->generateVouchers(Request::create('/client-area/generate-vouchers', 'POST', [
            'profile_id' => 1,
            'qty' => 1,
        ]));
        $this->assertTrue(session()->has('error'));
        $this->assertStringContainsString('Modul Sistem Hotspot & Voucher', (string) session('error'));

        // Fitur affiliate_customer_booking_enabled terkunci jika modul affiliates belum aktif
        $this->assertFalse($this->mitraB->fresh()->hasFeature('affiliate_customer_booking_enabled'));

        // Aktifkan affiliates -> affiliate_customer_booking_enabled ikut aktif, lalu bisa dimatikan mandiri
        $this->mitraB->update([
            'allowed_modules' => ['customers', 'billing', 'resellers', 'affiliates', 'customer_portal'],
        ]);
        Cache::forget("company_safe_{$this->mitraB->id}");
        $resellerUser->unsetRelation('company');
        $this->assertTrue($this->mitraB->fresh()->hasFeature('affiliate_customer_booking_enabled'));

        $this->mitraB->setSetting('feature_affiliate_customer_booking_enabled', '0');
        $this->assertFalse($this->mitraB->fresh()->hasFeature('affiliate_customer_booking_enabled'));

        // Jika perusahaan Mitra B disuspend -> semua portal (resellers, affiliates, customer_portal) wajib 403
        $this->mitraB->update(['status' => 'suspended']);
        Cache::forget("company_safe_{$this->mitraB->id}");
        $resellerUser->unsetRelation('company');

        foreach (['resellers', 'customer_portal'] as $mod) {
            $blocked = false;
            try {
                $moduleMiddleware->handle(Request::create('/test', 'GET')->setUserResolver(fn () => $resellerUser), fn () => response('OK'), $mod);
            } catch (HttpException $e) {
                $blocked = $e->getStatusCode() === 403;
            }
            $this->assertTrue($blocked, "Expected module {$mod} to return 403 on suspended company");
        }

        $affSuspendedBlocked = false;
        try {
            $affMiddleware->handle(Request::create('/affiliate/dashboard', 'GET')->setUserResolver(fn () => $resellerUser), fn () => response('OK'));
        } catch (HttpException $e) {
            $affSuspendedBlocked = $e->getStatusCode() === 403;
        }
        $this->assertTrue($affSuspendedBlocked);

        // Uji migrasi backfill untuk perusahaan existing agar zero-regression
        $legacyCompany = Company::create([
            'name' => 'Legacy ISP',
            'code' => 'LEG',
            'status' => 'active',
            'is_holding' => false,
            'allowed_modules' => ['customers', 'billing'],
        ]);
        $migration = require database_path('migrations/2026_12_21_002500_backfill_affiliates_and_customer_portal_on_companies.php');
        $migration->up();
        $freshLegacy = $legacyCompany->fresh();
        $this->assertTrue($freshLegacy->hasModule('customer_portal'));
        $this->assertTrue($freshLegacy->hasModule('affiliates'));
    }

    public function test_reseller_and_affiliate_settings_are_isolated_per_company(): void
    {
        if (!Schema::hasTable('resellers')) {
            Schema::create('resellers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->default(1);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->unsignedBigInteger('parent_id')->nullable();
                $t->decimal('balance', 12, 2)->default(0);
                $t->decimal('override_fee', 12, 2)->nullable();
                $t->boolean('is_active')->default(true);
                $t->string('tier')->default('regular');
                $t->boolean('can_sell_vouchers')->default(true);
                $t->boolean('can_pay_bills')->default(true);
                $t->string('status')->default('active');
                $t->string('referral_code')->nullable();
                $t->string('outlet_name')->nullable();
                $t->json('allowed_voucher_profile_ids')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (!Schema::hasTable('voucher_profiles')) {
            Schema::create('voucher_profiles', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->default(1);
                $t->string('name');
                $t->decimal('price', 12, 2)->default(5000);
                $t->decimal('fee_reseller', 12, 2)->default(1000);
                $t->boolean('is_reseller_enabled')->default(true);
                $t->boolean('is_customer_free')->default(false);
                $t->timestamps();
            });
        }

        // Beri izin modul resellers & affiliates pada Mitra A & Mitra B
        $this->mitraA->update(['allowed_modules' => ['customers', 'billing', 'resellers', 'affiliates', 'customer_portal']]);
        $this->mitraB->update(['allowed_modules' => ['customers', 'billing', 'resellers', 'affiliates', 'customer_portal']]);
        Cache::forget("company_safe_{$this->mitraA->id}");
        Cache::forget("company_safe_{$this->mitraB->id}");

        Setting::set('affiliate_commission_booking', '35000');
        Setting::set('reseller_min_deposit', '20000');
        Setting::set('partner_label_reseller', 'Reseller Voucher');

        // Mitra A mengubah pengaturan komisi afiliasi sendiri
        $this->mitraAAdmin->unsetRelation('company');
        Auth::login($this->mitraAAdmin);
        $affAdminCtrl = new AffiliateManagementController();
        $affReq = Request::create('/marketing/affiliates/settings', 'POST', [
            'affiliate_commission_booking' => 75000,
            'affiliate_commission_monthly' => 12000,
            'affiliate_commission_upline_1' => 4000,
            'affiliate_commission_upline_2' => 2000,
            'affiliate_min_withdraw' => 100000,
            'affiliate_contract_min_months' => 6,
            'affiliate_payout_day' => 20,
        ]);
        $affReq->setUserResolver(fn () => $this->mitraAAdmin);
        $affAdminCtrl->saveSettings($affReq);

        // Pastikan Holding & Mitra B tidak ikut berubah, sementara Mitra A membaca nilai barunya
        $this->assertEquals(35000.0, AffiliateService::getSettings($this->holding->id)['affiliate_commission_booking']);
        $this->assertEquals(35000.0, AffiliateService::getSettings($this->mitraB->id)['affiliate_commission_booking']);
        $this->assertEquals(75000.0, AffiliateService::getSettings($this->mitraA->id)['affiliate_commission_booking']);
        $this->assertEquals(12000.0, AffiliateService::getSettings($this->mitraA->id)['affiliate_commission_monthly']);

        // Mitra B mengubah pengaturan Reseller & Biller sendiri tanpa menyentuh Holding / Mitra A
        $this->mitraBAdmin->unsetRelation('company');
        Auth::login($this->mitraBAdmin);
        $resellerSettingCtrl = new ResellerSettingController();
        $rsReq = Request::create('/settings/resellers/save-registration-settings', 'POST', [
            'reseller_registration_enabled' => true,
            'biller_registration_enabled' => true,
            'reseller_feature_vouchers_enabled' => true,
            'reseller_feature_billing_enabled' => true,
            'reseller_min_deposit' => 55000,
            'biller_regular_min_deposit' => 250000,
            'biller_reseller_min_deposit' => 350000,
            'biller_min_deposit' => 1500000,
            'partner_label_reseller' => 'Agen Voucher B',
            'partner_label_biller' => 'Loket B',
            'partner_label_biller_reseller' => 'Biller + Agen B',
            'partner_label_master_biller' => 'Master B',
            'biller_fee_mode' => 'tambah_admin',
            'biller_default_package_fee' => 3000,
            'biller_admin_fee' => 3500,
            'master_transfer_fee_enabled' => true,
            'master_transfer_fee_mode' => 'fixed',
            'master_transfer_fee_fixed' => 2500,
            'partner_benefit_banner_enabled' => true,
            'partner_benefit_banner_promo' => 'Promo Khusus Mitra B',
            'partner_voucher_policy_enabled' => true,
            'partner_voucher_policy_title' => 'Kebijakan Khusus Mitra B',
            'reseller_registration_require_approval' => true,
        ]);
        $rsReq->setUserResolver(fn () => $this->mitraBAdmin);
        $resellerSettingCtrl->saveRegistrationSettings($rsReq);

        // Verifikasi isolasi total ResellerDepositPolicy antar company
        $this->assertEquals(20000, ResellerDepositPolicy::getResellerMinDeposit($this->holding->id));
        $this->assertEquals(20000, ResellerDepositPolicy::getResellerMinDeposit($this->mitraA->id));
        $this->assertEquals(55000, ResellerDepositPolicy::getResellerMinDeposit($this->mitraB->id));
        $this->assertEquals('Reseller Voucher', ResellerDepositPolicy::getLabel(ResellerDepositPolicy::TYPE_RESELLER, $this->holding->id));
        $this->assertEquals('Agen Voucher B', ResellerDepositPolicy::getLabel(ResellerDepositPolicy::TYPE_RESELLER, $this->mitraB->id));
        $this->assertEquals('Kebijakan Khusus Mitra B', ResellerDepositPolicy::getVoucherPolicyNotice($this->mitraB->id)['title']);

        $resellerA = Reseller::create([
            'company_id' => $this->mitraA->id,
            'user_id' => $this->mitraAAdmin->id,
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => false,
            'is_active' => true,
            'status' => 'active',
        ]);
        $bannerA = ResellerDepositPolicy::getBenefitBannerConfig($resellerA);
        $bannerB = ResellerDepositPolicy::getBenefitBannerConfig(null, $this->mitraB->id);
        $this->assertStringContainsString('75.000', json_encode($bannerA));
        $this->assertSame('Promo Khusus Mitra B', $bannerB['promo_text']);
        $this->assertStringContainsString('35.000', json_encode($bannerB));
    }

    public function test_mitra_type_supports_mitra_reseller_and_pop_classification(): void
    {
        $migration = require database_path('migrations/2026_12_21_024000_add_mitra_type_to_companies_table.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('companies', 'mitra_type'));

        $ctrl = new CompanyController();

        // Super Admin Holding menambahkan mitra kategori POP
        Auth::login($this->superAdmin);
        $storeReq = Request::create('/settings/companies', 'POST', [
            'name' => 'POP Jasinga Fiber',
            'code' => 'POPJ',
            'brand_name' => 'POP Jasinga',
            'mitra_type' => 'pop',
            'admin_name' => 'Admin POP',
            'admin_email' => 'admin-pop@example.test',
            'admin_password' => 'secret123',
        ]);
        $storeReq->setUserResolver(fn () => $this->superAdmin);
        $ctrl->store($storeReq);

        $popCompany = Company::where('code', 'POPJ')->firstOrFail();
        $this->assertSame('pop', $popCompany->resolveMitraType());
        $this->assertSame('POP', $popCompany->getMitraTypeLabel());

        // Super Admin mengubah Mitra A menjadi Mitra Reseller
        $updReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => $this->mitraA->name,
            'code' => $this->mitraA->code,
            'status' => 'active',
            'mitra_type' => 'mitra_reseller',
            'allowed_modules' => $this->mitraA->allowed_modules,
        ]);
        $updReq->setUserResolver(fn () => $this->superAdmin);
        $ctrl->update($updReq, $this->mitraA->fresh());
        $this->assertSame('mitra_reseller', $this->mitraA->fresh()->resolveMitraType());
        $this->assertSame('Mitra Reseller', $this->mitraA->fresh()->getMitraTypeLabel());

        // Admin Mitra A sendiri tidak bisa mengakses/mengubah via /settings/companies (diblokir 403 oleh Holding)
        Auth::login($this->mitraAAdmin);
        $selfUpdReq = Request::create("/settings/companies/{$this->mitraA->id}/update", 'POST', [
            'name' => $this->mitraA->name,
            'mitra_type' => 'pop',
        ]);
        $selfUpdReq->setUserResolver(fn () => $this->mitraAAdmin);
        $blockedMitraType = false;
        try {
            $ctrl->update($selfUpdReq, $this->mitraA->fresh());
        } catch (HttpException $e) {
            $blockedMitraType = $e->getStatusCode() === 403;
        }
        $this->assertTrue($blockedMitraType);
        $this->assertSame('mitra_reseller', $this->mitraA->fresh()->resolveMitraType());

        // Index props mengembalikan available_mitra_types & mitra_type
        Auth::login($this->superAdmin);
        $indexResp = $ctrl->index(Request::create('/settings/companies', 'GET')->setUserResolver(fn () => $this->superAdmin));
        $ref = new \ReflectionProperty($indexResp, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($indexResp);
        $this->assertEquals([
            ['id' => 'mitra_reseller', 'name' => 'Mitra Reseller'],
            ['id' => 'pop', 'name' => 'POP'],
        ], $props['available_mitra_types']);
        $mitraAItem = collect($props['companies'])->firstWhere('id', $this->mitraA->id);
        $this->assertSame('mitra_reseller', $mitraAItem['mitra_type']);
        $this->assertSame('Mitra Reseller', $mitraAItem['mitra_type_label']);
    }

    public function test_live_traffic_and_nas_are_isolated_per_company(): void
    {
        if (!Schema::connection('radius')->hasTable('radacct')) {
            Schema::connection('radius')->create('radacct', function (Blueprint $t) {
                $t->bigIncrements('radacctid');
                $t->string('username')->nullable();
                $t->string('nasipaddress')->nullable();
                $t->timestamp('acctstarttime')->nullable();
                $t->timestamp('acctstoptime')->nullable();
                $t->timestamp('acctupdatetime')->nullable();
                $t->unsignedBigInteger('acctinputoctets')->default(0);
                $t->unsignedBigInteger('acctoutputoctets')->default(0);
                $t->string('callingstationid')->nullable();
                $t->string('framedipaddress')->nullable();
                $t->string('acctterminatecause')->nullable();
            });
        }

        $holdingNas = Nas::create([
            'company_id' => $this->holding->id,
            'nasname' => '10.9.0.10',
            'shortname' => 'CORE-HOLDING',
            'vpn_ip' => '10.9.0.10',
            'api_user' => 'api',
            'api_password' => 'secret',
        ]);

        // Seed accounting history & rate delta for Holding NAS
        $now = now();
        DB::connection('radius')->table('radacct')->insert([
            'username' => 'cust-holding',
            'nasipaddress' => '10.9.0.10',
            'acctstarttime' => $now->copy()->subMinutes(10),
            'acctstoptime' => null,
            'acctupdatetime' => $now->copy()->subSeconds(5),
            'acctinputoctets' => 100000000,
            'acctoutputoctets' => 500000000,
        ]);

        // Saat aktif di Mitra B (0 NAS, 0 Router, 0 Pelanggan), NAS & Traffic wajib kosong (bukan bocor dari Holding)
        Auth::login($this->mitraBAdmin);
        session()->forget('active_company_id');

        $this->assertSame(0, Nas::forCurrentCompany()->count());

        $traffic = app(RouterTrafficService::class)->getRealTraffic();
        $this->assertFalse($traffic['data_available']);
        $this->assertSame('unavailable', $traffic['source_type']);
        $this->assertSame(0, $traffic['selected_nas_count']);
        $this->assertNull($traffic['download_mbps']);
        $this->assertNull($traffic['upload_mbps']);
        $this->assertNull($traffic['total_mbps']);
        $this->assertSame([], $traffic['history']);

        // Saat Holding melihat NAS miliknya, Holding NAS terbaca dengan benar
        Auth::login($this->superAdmin);
        session(['active_company_id' => $this->holding->id]);
        $this->assertSame(1, Nas::forCurrentCompany()->count());
        $this->assertSame($holdingNas->id, Nas::forCurrentCompany()->first()->id);
    }

    public function test_special_attendance_routes_and_company_isolation_work(): void
    {
        if (!Schema::hasTable('special_teams')) {
            (require database_path('migrations/2026_10_13_160000_create_special_teams_and_attendances_tables.php'))->up();
            (require database_path('migrations/2026_11_25_000005_add_company_id_to_special_teams_and_attendances.php'))->up();
        }

        // Pastikan seluruh 9 route Absen Tim Khusus terdaftar & terlindungi modul attendance
        $route = app('router')->getRoutes()->getByName('special-attendances.index');
        $this->assertNotNull($route);
        $this->assertSame('absen-khusus', $route->uri());
        $this->assertContains('company_module:attendance', $route->gatherMiddleware());
        foreach ([
            'special-attendances.clock-in',
            'special-attendances.clock-out',
            'special-attendances.teams.store',
            'special-attendances.teams.update',
            'special-attendances.teams.destroy',
            'special-attendances.admin.store',
            'special-attendances.admin.destroy',
            'special-attendances.sync-payroll',
        ] as $name) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($name), "Missing route {$name}");
        }

        // Pastikan default teams Holding tidak menghalangi pembuatan default teams terisolasi di Mitra A
        $this->mitraA->update(['allowed_modules' => ['customers', 'billing', 'attendance', 'best_attendance']]);
        Cache::forget("company_safe_{$this->mitraA->id}");
        $ctrl = new SpecialAttendanceController();

        Auth::login($this->superAdmin);
        session(['active_company_id' => $this->holding->id]);
        $ctrl->index(Request::create('/absen-khusus', 'GET')->setUserResolver(fn () => $this->superAdmin));
        $holdingTeamCount = \App\Models\SpecialTeam::count();
        $this->assertGreaterThanOrEqual(3, $holdingTeamCount);

        Auth::login($this->mitraAAdmin);
        session()->forget('active_company_id');
        $ctrl->index(Request::create('/absen-khusus', 'GET')->setUserResolver(fn () => $this->mitraAAdmin));
        $mitraATeams = \App\Models\SpecialTeam::all();
        $this->assertCount(3, $mitraATeams);
        $this->assertTrue($mitraATeams->every(fn ($t) => (int) $t->company_id === (int) $this->mitraA->id));
    }
}
