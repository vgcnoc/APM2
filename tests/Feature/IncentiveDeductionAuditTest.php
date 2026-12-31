<?php

namespace Tests\Feature;

use App\Http\Controllers\IncentiveDeductionController;
use App\Models\Deduction;
use App\Models\Expense;
use App\Models\Incentive;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class IncentiveDeductionAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 13, 0, 0, 'Asia/Jakarta'));

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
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
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->json('accessible_areas')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('cs');
            $t->boolean('is_active')->default(true);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->integer('month')->default(12);
            $t->integer('year')->default(2026);
            $t->string('status')->default('paid');
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->default('Cust');
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->default('Res');
            $t->timestamps();
        });
        Schema::create('payroll_categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('type');
            $t->string('mode')->default('manual');
            $t->decimal('default_amount', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('code')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->decimal('amount', 15, 2)->default(0);
            $t->unsignedBigInteger('expense_category_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->text('description')->nullable();
            $t->date('expense_date')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('payroll_id')->nullable();
            $t->unsignedBigInteger('expense_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('auto');
            $t->string('payout_mode')->default('payroll');
            $t->text('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->date('incentive_date')->nullable();
            $t->date('disbursed_at')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });
        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('payroll_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->date('deduction_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'PT Pusat'],
            ['id' => 2, 'name' => 'PT Mitra'],
        ]);
        DB::table('expense_categories')->insert([
            ['company_id' => 1, 'code' => 'MNG-1', 'name' => 'Uang Mingguan 1', 'is_active' => true],
            ['company_id' => 1, 'code' => 'INS', 'name' => 'Insentif Karyawan', 'is_active' => true],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fetchIndex(array $query = []): array
    {
        $req = Request::create('/insentif-potongan', 'GET', array_merge(['month' => 12, 'year' => 2026], $query));
        $req->headers->set('X-Inertia', 'true');
        return json_decode(app(IncentiveDeductionController::class)->index($req)->toResponse($req)->getContent(), true)['props'];
    }

    public function test_tab_switching_preserves_counts_and_separates_deduction_auto_manual_kpi(): void
    {
        $admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1, 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'admin', 'is_active' => true,
        ]));
        $staffId = DB::table('users')->insertGetId([
            'company_id' => 1, 'name' => 'Staff A', 'email' => 'a@test.local', 'role' => 'teknisi', 'is_active' => true,
        ]);

        DB::table('incentives')->insert([
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 35000, 'type' => 'auto', 'status' => 'pending', 'reference_id' => null, 'description' => 'Fee Pasang Pelanggan: Budi', 'incentive_date' => '2026-12-10', 'disbursed_at' => null],
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 50000, 'type' => 'manual', 'status' => 'paid', 'reference_id' => 'exp_553', 'description' => 'UANG MINGGUAN 2', 'incentive_date' => '2026-12-11', 'disbursed_at' => '2026-12-11'],
        ]);
        DB::table('deductions')->insert([
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 10000, 'type' => 'auto', 'status' => 'pending', 'description' => 'Potongan Terlambat Absensi', 'deduction_date' => '2026-12-12'],
        ]);

        $this->actingAs($admin)->withSession(['active_company_id' => 1]);

        // Switching to tab "auto" with mode="auto" MUST NOT zero out Manual or Disbursed tab counts!
        $props = $this->fetchIndex(['tab' => 'auto', 'mode' => 'auto']);
        $this->assertSame(3, $props['counts']['semua']);
        $this->assertSame(2, $props['counts']['insentif']);
        $this->assertSame(1, $props['counts']['potongan']);
        $this->assertSame(2, $props['counts']['auto']);
        $this->assertSame(1, $props['counts']['manual']);
        $this->assertSame(1, $props['counts']['disbursed']);
        $this->assertCount(2, $props['records']['data']);

        // KPI deduction auto/manual counts must reflect ONLY deductions (1 auto, 0 manual), NOT combined (2 auto, 1 manual)!
        $this->assertSame(1, $props['kpi']['deductionCountAuto']);
        $this->assertSame(0, $props['kpi']['deductionCountManual']);
        $this->assertSame(1, $props['kpi']['incentiveCountAuto']);
        $this->assertSame(1, $props['kpi']['incentiveCountManual']);

        // Legacy exp_* paid incentive must still be flagged as is_cash_disbursed = true!
        $allProps = $this->fetchIndex(['tab' => 'disbursed', 'status' => 'disbursed']);
        $this->assertCount(1, $allProps['records']['data']);
        $this->assertTrue($allProps['records']['data'][0]['is_cash_disbursed']);
        $this->assertSame('2026-12-11', $allProps['records']['data'][0]['date']);
    }

    public function test_special_category_matches_tim_serbu_and_grup_tim_khusus_and_new_categories_work(): void
    {
        $admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1, 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'admin', 'is_active' => true,
        ]));
        $staffId = DB::table('users')->insertGetId([
            'company_id' => 1, 'name' => 'Imal', 'email' => 'imal@test.local', 'role' => 'manager', 'is_active' => true,
        ]);

        DB::table('deductions')->insert([
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 25000, 'type' => 'auto', 'status' => 'pending', 'reference_id' => 'SPECIAL_DED_1_2026-12-01', 'description' => 'Potongan Absen TIM SERBU (Tgl 01/12/2026)', 'deduction_date' => '2026-12-01'],
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 25000, 'type' => 'auto', 'status' => 'pending', 'reference_id' => 'SPECIAL_DED_1_2026-12-02', 'description' => 'Potongan Absen GRUP TIM KHUSUS (Tgl 02/12/2026)', 'deduction_date' => '2026-12-02'],
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 15000, 'type' => 'auto', 'status' => 'pending', 'reference_id' => 'ATT_NO_OUT_1_2026-12-06', 'description' => 'Potongan Lupa Absen Pulang (Tgl 06/12/2026)', 'deduction_date' => '2026-12-06'],
        ]);
        DB::table('incentives')->insert([
            ['company_id' => 1, 'user_id' => $staffId, 'amount' => 5000, 'type' => 'auto', 'status' => 'pending', 'reference_id' => 'aff_comm_10', 'description' => 'Komisi Pasif Bulanan Invoice #INV-1', 'incentive_date' => '2026-12-05'],
        ]);

        $this->actingAs($admin)->withSession(['active_company_id' => 1]);

        $specialProps = $this->fetchIndex(['category' => 'special']);
        $this->assertCount(2, $specialProps['records']['data']);

        $missingOutProps = $this->fetchIndex(['category' => 'missing_out']);
        $this->assertCount(1, $missingOutProps['records']['data']);

        $komisiProps = $this->fetchIndex(['category' => 'komisi']);
        $this->assertCount(1, $komisiProps['records']['data']);
    }

    public function test_destroy_and_disburse_enforce_multi_company_and_multi_area_isolation_and_stamp_payout_mode(): void
    {
        $area1 = DB::table('areas')->insertGetId(['company_id' => 1, 'name' => 'BC 1']);
        $area2 = DB::table('areas')->insertGetId(['company_id' => 1, 'name' => 'BC 2']);
        $area3 = DB::table('areas')->insertGetId(['company_id' => 1, 'name' => 'BC 3']);

        $pViewArea = DB::table('permissions')->insertGetId(['name' => 'payroll_view_area', 'guard_name' => 'web']);
        $pDisburse = DB::table('permissions')->insertGetId(['name' => 'payroll_incentives_disburse', 'guard_name' => 'web']);
        $pDelete = DB::table('permissions')->insertGetId(['name' => 'payroll_incentives_delete', 'guard_name' => 'web']);

        $areaMgr = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1, 'area_id' => $area1, 'accessible_areas' => json_encode([$area1, $area2]),
            'name' => 'Area Mgr 1-2', 'email' => 'mgr@test.local', 'role' => 'manager', 'is_active' => true,
        ]));
        DB::table('model_has_permissions')->insert([
            ['permission_id' => $pViewArea, 'model_type' => User::class, 'model_id' => $areaMgr->id],
            ['permission_id' => $pDisburse, 'model_type' => User::class, 'model_id' => $areaMgr->id],
            ['permission_id' => $pDelete, 'model_type' => User::class, 'model_id' => $areaMgr->id],
        ]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $areaMgr->refresh();

        $staffArea2 = DB::table('users')->insertGetId(['company_id' => 1, 'area_id' => $area2, 'name' => 'Staff Area 2', 'email' => 's2@test.local', 'role' => 'teknisi', 'is_active' => true]);
        $staffArea3 = DB::table('users')->insertGetId(['company_id' => 1, 'area_id' => $area3, 'name' => 'Staff Area 3', 'email' => 's3@test.local', 'role' => 'teknisi', 'is_active' => true]);
        $staffCo2 = DB::table('users')->insertGetId(['company_id' => 2, 'area_id' => $area1, 'name' => 'Staff Co2', 'email' => 'c2@test.local', 'role' => 'teknisi', 'is_active' => true]);

        $incArea2Id = DB::table('incentives')->insertGetId(['company_id' => 1, 'user_id' => $staffArea2, 'amount' => 50000, 'type' => 'manual', 'status' => 'pending', 'description' => 'UANG MINGGUAN 1', 'incentive_date' => '2026-12-10']);
        $incArea3Id = DB::table('incentives')->insertGetId(['company_id' => 1, 'user_id' => $staffArea3, 'amount' => 50000, 'type' => 'manual', 'status' => 'pending', 'description' => 'UANG MINGGUAN 1', 'incentive_date' => '2026-12-10']);
        $incCo2Id = DB::table('incentives')->insertGetId(['company_id' => 2, 'user_id' => $staffCo2, 'amount' => 50000, 'type' => 'manual', 'status' => 'pending', 'description' => 'UANG MINGGUAN 1', 'incentive_date' => '2026-12-10']);

        $this->actingAs($areaMgr)->withSession(['active_company_id' => 1]);

        // Index only shows Area 2 (accessible), NOT Area 3 or Co2
        $props = $this->fetchIndex();
        $this->assertCount(1, $props['records']['data']);
        $this->assertSame('inc_' . $incArea2Id, $props['records']['data'][0]['id']);
        $this->assertCount(2, $props['areas']); // Only BC 1 and BC 2

        // Cannot delete Area 3 incentive -> 403
        try {
            app(IncentiveDeductionController::class)->destroyRecord(Request::create('/insentif-potongan/destroy', 'DELETE', ['id' => 'inc_' . $incArea3Id]));
            $this->fail('Expected 403 for cross-area destroy');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Cannot disburse Area 3 incentive -> 403
        try {
            app(IncentiveDeductionController::class)->disburseIncentive(Request::create('/insentif-potongan/disburse', 'POST', ['id' => 'inc_' . $incArea3Id, 'disburse_date' => '2026-12-15']));
            $this->fail('Expected 403 for cross-area disburse');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Cannot delete Company 2 incentive -> 403
        try {
            app(IncentiveDeductionController::class)->destroyRecord(Request::create('/insentif-potongan/destroy', 'DELETE', ['id' => 'inc_' . $incCo2Id]));
            $this->fail('Expected 403 for cross-company destroy');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // CAN disburse Area 2 incentive -> stamps payout_mode='immediate', expense_id, status='paid'
        app(IncentiveDeductionController::class)->disburseIncentive(Request::create('/insentif-potongan/disburse', 'POST', [
            'id' => 'inc_' . $incArea2Id,
            'disburse_date' => '2026-12-15',
        ]));
        $paidInc = Incentive::findOrFail($incArea2Id);
        $this->assertSame('paid', $paidInc->status);
        $this->assertSame('immediate', $paidInc->payout_mode);
        $this->assertNotNull($paidInc->expense_id);
        $this->assertSame(1, Expense::count());

        // Cannot delete after disbursement
        $res = app(IncentiveDeductionController::class)->destroyRecord(Request::create('/insentif-potongan/destroy', 'DELETE', ['id' => 'inc_' . $incArea2Id]));
        $this->assertNotEmpty($res->getSession()->get('error'));
        $this->assertNotNull(Incentive::find($incArea2Id));
    }

    public function test_resigned_user_with_records_appears_in_users_filter_and_date_tiebreak_sorts_by_created_at_desc(): void
    {
        $admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1, 'name' => 'Admin', 'email' => 'admin@test.local', 'role' => 'admin', 'is_active' => true,
        ]));
        $resignedId = DB::table('users')->insertGetId([
            'company_id' => 1, 'name' => 'Dasep Juliandi', 'email' => 'dasep@test.local', 'role' => 'collector', 'is_active' => false,
        ]);

        $olderId = DB::table('incentives')->insertGetId([
            'company_id' => 1, 'user_id' => $resignedId, 'amount' => 5000, 'type' => 'auto', 'status' => 'pending',
            'description' => 'Komisi 1', 'incentive_date' => '2026-12-20', 'created_at' => '2026-12-20 08:00:00',
        ]);
        $newerId = DB::table('incentives')->insertGetId([
            'company_id' => 1, 'user_id' => $resignedId, 'amount' => 5000, 'type' => 'auto', 'status' => 'pending',
            'description' => 'Komisi 2', 'incentive_date' => '2026-12-20', 'created_at' => '2026-12-20 15:00:00',
        ]);

        $this->actingAs($admin)->withSession(['active_company_id' => 1]);
        $props = $this->fetchIndex();

        // Resigned user Dasep MUST appear in users dropdown with is_active=false
        $dasep = collect($props['users'])->firstWhere('id', $resignedId);
        $this->assertNotNull($dasep);
        $this->assertFalse((bool) $dasep['is_active']);

        // Same date ('2026-12-20') MUST break tie by created_at DESC (newerId first!)
        $this->assertSame('inc_' . $newerId, $props['records']['data'][0]['id']);
        $this->assertSame('inc_' . $olderId, $props['records']['data'][1]['id']);
    }
}
