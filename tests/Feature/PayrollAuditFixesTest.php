<?php

namespace Tests\Feature;

use App\Http\Controllers\PayrollController;
use App\Models\Deduction;
use App\Models\Expense;
use App\Models\Incentive;
use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PayrollAuditFixesTest extends TestCase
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
        ]);
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));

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
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('cs');
            $t->string('job_position')->nullable();
            $t->boolean('is_active')->default(true);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('incentive_rate', 15, 2)->default(0);
            $t->boolean('bpjs_kesehatan')->default(false);
            $t->string('bpjs_kesehatan_no')->nullable();
            $t->boolean('bpjs_ketenagakerjaan')->default(false);
            $t->string('bpjs_tk_no')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->date('join_date')->nullable();
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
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
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->default('Cust');
            $t->string('customer_code')->nullable();
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->default('Res');
            $t->timestamps();
        });
        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->integer('month');
            $t->integer('year');
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('total_incentive', 15, 2)->default(0);
            $t->decimal('total_deduction', 15, 2)->default(0);
            $t->decimal('bpjs_kesehatan_employee', 15, 2)->default(0);
            $t->decimal('bpjs_kesehatan_company', 15, 2)->default(0);
            $t->decimal('bpjs_tk_jht_employee', 15, 2)->default(0);
            $t->decimal('bpjs_tk_jht_company', 15, 2)->default(0);
            $t->decimal('bpjs_tk_jp_employee', 15, 2)->default(0);
            $t->decimal('bpjs_tk_jp_company', 15, 2)->default(0);
            $t->decimal('bpjs_tk_jkk_company', 15, 2)->default(0);
            $t->decimal('bpjs_tk_jkm_company', 15, 2)->default(0);
            $t->decimal('total_bpjs_employee', 15, 2)->default(0);
            $t->decimal('total_bpjs_company', 15, 2)->default(0);
            $t->decimal('net_salary', 15, 2)->default(0);
            $t->string('status')->default('paid');
            $t->date('payment_date')->nullable();
            $t->unsignedBigInteger('expense_id')->nullable();
            $t->text('notes')->nullable();
            $t->string('disbursement_channel')->nullable();
            $t->string('disbursement_id')->nullable();
            $t->string('disbursement_reference')->nullable();
            $t->string('disbursement_status')->nullable();
            $t->text('disbursement_error')->nullable();
            $t->text('disbursement_payload')->nullable();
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
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('auto');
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
            $t->string('type')->default('manual');
            $t->text('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->date('deduction_date')->nullable();
            $t->string('status')->default('pending');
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

        DB::table('companies')->insert(['id' => 1, 'name' => 'PT Pusat']);
        DB::table('companies')->insert(['id' => 2, 'name' => 'PT Cabang']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_disburse_all_skips_placeholder_zero_users_and_isolates_paid_slip_from_midmonth_exp_incentives(): void
    {
        $admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'superadmin@test.local',
            'role' => 'admin',
            'is_active' => true,
        ]));

        // Akun role placeholder tanpa gaji & tanpa item insentif/potongan
        $placeholderId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Customer Service',
            'email' => 'cs@test.local',
            'role' => 'cs',
            'is_active' => true,
            'base_salary' => 0,
        ]);

        // Staf aktif dengan mid-month cash incentive (exp_*) dan pending auto incentive
        $staffId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Imalulhakim',
            'email' => 'imal@test.local',
            'role' => 'manager',
            'is_active' => true,
            'base_salary' => 3000000,
        ]);
        DB::table('incentives')->insert([
            [
                'company_id' => 1,
                'user_id' => $staffId,
                'payroll_id' => null,
                'amount' => 80000,
                'type' => 'auto',
                'reference_id' => 'booking_cust_1',
                'description' => 'Fee Booking',
                'incentive_date' => '2026-12-10',
                'status' => 'pending',
            ],
            [
                'company_id' => 1,
                'user_id' => $staffId,
                'payroll_id' => null,
                'amount' => 100000,
                'type' => 'manual',
                'reference_id' => 'exp_489',
                'description' => 'UANG TRANSPORT',
                'incentive_date' => '2026-12-05',
                'status' => 'paid',
            ],
        ]);

        $this->actingAs($admin);

        // Batch disburse tidak boleh membuat Expense/Payroll Rp 0 untuk akun placeholder
        $req = Request::create('/payroll/disburse-all', 'POST', ['month' => 12, 'year' => 2026]);
        app(PayrollController::class)->disburseAll($req);

        $this->assertNull(Payroll::where('user_id', $placeholderId)->first());
        $this->assertSame(1, Payroll::where('user_id', $staffId)->where('status', 'paid')->count());
        $this->assertSame(1, Expense::count());

        $payroll = Payroll::where('user_id', $staffId)->firstOrFail();
        $this->assertSame(80000, (int) $payroll->total_incentive);
        $this->assertSame(3080000, (int) $payroll->net_salary);

        // Verifikasi tampilan index() setelah cair: exp_489 tidak boleh ikut muncul di incentives_list!
        \Illuminate\Support\Facades\Cache::put('payroll_autosync_lock_c1_2026-12', 1, 180);
        $indexReq = Request::create('/payroll', 'GET', ['month' => 12, 'year' => 2026]);
        $indexReq->headers->set('X-Inertia', 'true');
        $payload = json_decode(app(PayrollController::class)->index($indexReq)->toResponse($indexReq)->getContent(), true);
        $users = collect($payload['props']['users']);
        $this->assertCount(2, $users);
        $placeholder = $users->firstWhere('id', $placeholderId);
        $staff = $users->firstWhere('id', $staffId);
        $this->assertFalse($placeholder['is_disbursable']);
        $this->assertTrue($staff['is_disbursable']);
        $this->assertSame(80000, (int) $staff['total_incentive']);
        $this->assertCount(1, $staff['incentives_list']);
        $this->assertSame('booking_cust_1', $staff['incentives_list'][0]['reference_id']);
    }

    public function test_disburse_rejects_cross_company_target_user(): void
    {
        $company1Admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Admin C1',
            'email' => 'adminc1@test.local',
            'role' => 'admin',
            'is_active' => true,
        ]));
        $company2User = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 2,
            'name' => 'Staff C2',
            'email' => 'staffc2@test.local',
            'role' => 'cs',
            'is_active' => true,
            'base_salary' => 2000000,
        ]));

        $this->actingAs($company1Admin)->withSession(['active_company_id' => 1]);
        $req = Request::create('/payroll/'.$company2User->id.'/disburse', 'POST', ['month' => 12, 'year' => 2026]);

        $this->expectException(HttpException::class);
        app(PayrollController::class)->disburse($req, $company2User);
    }

    public function test_employee_who_is_also_customer_or_reseller_remains_in_payroll_while_pure_portal_accounts_stay_excluded(): void
    {
        $admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'superadmin@test.local',
            'role' => 'admin',
            'is_active' => true,
        ]));

        // Karyawan yang juga pelanggan & punya secondary role 'customer'
        $staffCustId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Sandi Maintenance',
            'email' => 'sandi@test.local',
            'role' => 'maintenance',
            'is_active' => true,
            'base_salary' => 1850000,
        ]);
        DB::table('employees')->insert([
            'company_id' => 1,
            'name' => 'Sandi Maintenance',
            'email' => 'sandi@test.local',
            'status' => 'active',
            'base_salary' => 1850000,
        ]);
        DB::table('customers')->insert([
            'company_id' => 1,
            'user_id' => $staffCustId,
            'name' => 'SANDI MAINTENANCE',
        ]);
        $custRoleId = DB::table('roles')->insertGetId(['company_id' => 1, 'name' => 'customer', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert([
            'role_id' => $custRoleId,
            'model_type' => User::class,
            'model_id' => $staffCustId,
        ]);

        // Karyawan yang juga reseller
        $staffResId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Riski Reseller Staff',
            'email' => 'riski@test.local',
            'role' => 'teknisi',
            'is_active' => true,
            'base_salary' => 1650000,
        ]);
        DB::table('resellers')->insert([
            'company_id' => 1,
            'user_id' => $staffResId,
            'name' => 'Riski Reseller',
        ]);

        // Pelanggan murni (bukan karyawan) -> harus tetap tidak masuk payroll
        $pureCustId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Pelanggan Biasa',
            'email' => 'cust@test.local',
            'role' => 'customer',
            'is_active' => true,
            'base_salary' => 0,
        ]);
        DB::table('customers')->insert([
            'company_id' => 1,
            'user_id' => $pureCustId,
            'name' => 'Pelanggan Biasa',
        ]);

        $this->actingAs($admin);
        \Illuminate\Support\Facades\Cache::put('payroll_autosync_lock_c1_2026-12', 1, 180);
        $indexReq = Request::create('/payroll', 'GET', ['month' => 12, 'year' => 2026]);
        $indexReq->headers->set('X-Inertia', 'true');
        $payload = json_decode(app(PayrollController::class)->index($indexReq)->toResponse($indexReq)->getContent(), true);
        $users = collect($payload['props']['users']);

        $this->assertNotNull($users->firstWhere('id', $staffCustId));
        $this->assertSame(1850000, (int) $users->firstWhere('id', $staffCustId)['base_salary']);
        $this->assertNotNull($users->firstWhere('id', $staffResId));
        $this->assertSame(1650000, (int) $users->firstWhere('id', $staffResId)['base_salary']);
        $this->assertNull($users->firstWhere('id', $pureCustId));
    }
}
