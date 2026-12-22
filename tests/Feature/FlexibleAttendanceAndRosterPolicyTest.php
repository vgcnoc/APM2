<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceCalculatorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class FlexibleAttendanceAndRosterPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->json('allowed_modules')->nullable();
            $t->json('enabled_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();
            $t->string('key')->index();
            $t->longText('value')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'key']);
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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->boolean('is_night_shift')->default(false);
            $t->string('color')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->decimal('base_salary', 15, 2)->default(0);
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
            $t->string('branch')->nullable();
            $t->string('status')->default('active');
            $t->date('join_date')->nullable();
            $t->date('resign_date')->nullable();
            $t->json('allowed_attendance_areas')->nullable();
            $t->boolean('attendance_required')->default(true);
            $t->timestamps();
        });

        Schema::create('work_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->date('date');
            $t->string('status', 20)->default('work');
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->date('date');
            $t->string('clock_in')->nullable();
            $t->string('clock_out')->nullable();
            $t->string('status')->default('present');
            $t->string('attendance_type')->nullable();
            $t->integer('late_minutes')->default(0);
            $t->integer('early_leave_minutes')->default(0);
            $t->text('notes')->nullable();
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('special_teams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->decimal('late_deduction_amount', 15, 2)->default(10000);
            $t->decimal('no_out_deduction_amount', 15, 2)->default(10000);
            $t->timestamps();
        });

        Schema::create('special_attendances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('special_team_id');
            $t->unsignedBigInteger('employee_id');
            $t->date('date');
            $t->string('clock_in')->nullable();
            $t->string('clock_out')->nullable();
            $t->string('status')->nullable();
            $t->integer('late_minutes')->default(0);
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('attendance_leaves', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->date('date');
            $t->string('type')->nullable();
            $t->decimal('penalty_amount', 15, 2)->nullable();
            $t->string('reason')->nullable();
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->integer('month');
            $t->integer('year');
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->string('type')->default('auto');
            $t->string('description')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('deduction_date');
            $t->string('reference_id')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('employee_mutations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->date('effective_date')->nullable();
            $t->string('status')->default('cancelled');
            $t->timestamps();
        });

        DB::table('companies')->insert([
            [
                'id' => 1,
                'name' => 'VIRUZS Pusat',
                'is_holding' => true,
                'is_active' => true,
                'status' => 'active',
                'allowed_modules' => null,
            ],
            [
                'id' => 5,
                'name' => 'Dania net',
                'is_holding' => false,
                'is_active' => true,
                'status' => 'active',
                'allowed_modules' => json_encode(['customers', 'billing', 'tickets', 'vouchers']),
            ],
        ]);

        Setting::clearCache();
    }

    public function test_company_without_attendance_module_skips_and_cleans_pending_alpha_deductions(): void
    {
        $user = User::create([
            'company_id' => 5,
            'name' => 'Daen',
            'email' => 'daen@dania.local',
            'password' => bcrypt('secret'),
            'role' => 'teknisi',
        ]);

        Employee::create([
            'company_id' => 5,
            'name' => 'Daen',
            'email' => 'daen@dania.local',
            'status' => 'active',
            'attendance_required' => true,
        ]);

        Deduction::create([
            'company_id' => 5,
            'user_id' => $user->id,
            'type' => 'auto',
            'description' => 'Potongan Alpha / Mangkir Kerja (Tgl 01/12/2026)',
            'amount' => 35000,
            'deduction_date' => '2026-12-01',
            'reference_id' => 'ATT_ALPHA_1_2026-12-01',
            'status' => 'pending',
        ]);

        app()->instance('forced_company_id', 5);
        try {
            $policy = AttendanceCalculatorService::resolveCompanyAttendancePolicy(5);
            $this->assertFalse($policy['has_attendance_module']);
            $this->assertFalse($policy['auto_deduction_enabled']);
            $this->assertSame('flexible', $policy['work_schedule_mode']);

            $res = AttendanceCalculatorService::syncMonthlyToPayroll('2026-12');
            $this->assertSame('skipped', $res['status']);
            $this->assertSame(0, Deduction::withoutGlobalScopes()->where('company_id', 5)->count());
        } finally {
            app()->forgetInstance('forced_company_id');
        }
    }

    public function test_employee_exempt_and_flexible_schedule_prevent_alpha_even_with_strict_company_policy(): void
    {
        $exemptUser = User::create([
            'company_id' => 1,
            'name' => 'Freelance Ops',
            'email' => 'free@pusat.local',
            'password' => bcrypt('secret'),
            'role' => 'teknisi',
        ]);

        $exemptEmp = Employee::create([
            'company_id' => 1,
            'name' => 'Freelance Ops',
            'email' => 'free@pusat.local',
            'status' => 'active',
            'attendance_required' => false,
            'join_date' => '2026-11-01',
        ]);

        $strictUser = User::create([
            'company_id' => 1,
            'name' => 'Staf Reguler',
            'email' => 'reg@pusat.local',
            'password' => bcrypt('secret'),
            'role' => 'cs',
        ]);

        $strictEmp = Employee::create([
            'company_id' => 1,
            'name' => 'Staf Reguler',
            'email' => 'reg@pusat.local',
            'status' => 'active',
            'attendance_required' => true,
            'join_date' => '2026-12-10',
        ]);

        // Set Monday 2026-12-21 as flexible for strictEmp so only non-flexible workdays count
        WorkSchedule::create([
            'employee_id' => $strictEmp->id,
            'shift_id' => null,
            'date' => '2026-12-21',
            'status' => 'flexible',
            'notes' => '[Jadwal Fleksibel]',
        ]);

        Setting::set('attendance_alpha_enabled', '1');
        Setting::set('attendance_alpha_amount', '35000');
        Setting::set('attendance_auto_deduction_enabled', '1');
        Setting::set('work_schedule_mode', 'strict_shift');

        app()->instance('forced_company_id', 1);
        try {
            $recap = AttendanceCalculatorService::calculateMonthlyRecap(
                collect([$exemptEmp, $strictEmp]),
                collect(),
                AttendanceCalculatorService::getMonthPeriodDetails('2026-12'),
                AttendanceCalculatorService::getAttendanceSettings(),
                WorkSchedule::all(),
                collect()
            )->keyBy('employee_id');

            $this->assertSame(0, $recap[$exemptEmp->id]['total_alpha']);
            $this->assertSame(0, (int) $recap[$exemptEmp->id]['estimated_penalty']);

            $res = AttendanceCalculatorService::syncMonthlyToPayroll('2026-12');
            $this->assertTrue($res['success']);
            $this->assertSame(0, Deduction::where('user_id', $exemptUser->id)->count());
            $this->assertSame(0, Deduction::where('user_id', $strictUser->id)->where('deduction_date', '2026-12-21')->count());
        } finally {
            app()->forgetInstance('forced_company_id');
        }
    }

    public function test_flexible_roster_generates_without_master_shifts_and_payroll_settings_toggle_works(): void
    {
        $emp = Employee::create([
            'company_id' => 5,
            'name' => 'Daen',
            'email' => 'daen@dania.local',
            'status' => 'active',
            'attendance_required' => true,
        ]);

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'superadmin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Generate flexible 6:1 roster for company 5 with zero shifts configured
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 5])
            ->withoutMiddleware([
                CheckPermission::class,
                EnsureCompanyModule::class,
                PermissionMiddleware::class,
                ValidateCsrfToken::class,
            ])
            ->withoutExceptionHandling()
            ->post('/work-schedules/generate', [
                'month' => '2026-12',
                'start_date' => '2026-12-19',
                'end_date' => '2026-12-21',
                'employee_ids' => [$emp->id],
                'pattern_type' => 'flexible_6_1',
            ])
            ->assertRedirect();

        $sat = WorkSchedule::where('employee_id', $emp->id)->whereDate('date', '2026-12-19')->first();
        $sun = WorkSchedule::where('employee_id', $emp->id)->whereDate('date', '2026-12-20')->first();
        $mon = WorkSchedule::where('employee_id', $emp->id)->whereDate('date', '2026-12-21')->first();

        $this->assertSame('flexible', $sat->status);
        $this->assertNull($sat->shift_id);
        $this->assertSame('off', $sun->status);
        $this->assertSame('flexible', $mon->status);

        // Toggle work_schedule_mode + attendance_auto_deduction_enabled on Holding
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->withoutMiddleware([
                CheckPermission::class,
                EnsureCompanyModule::class,
                PermissionMiddleware::class,
                ValidateCsrfToken::class,
            ])
            ->withoutExceptionHandling()
            ->post('/settings/payroll', [
                'payroll_cutoff_date' => 1,
                'payroll_payment_date' => 13,
                'payroll_incentive_mode' => 'Bulanan (sekali sebulan)',
                'attendance_auto_deduction_enabled' => false,
                'work_schedule_mode' => 'flexible',
            ])
            ->assertRedirect();

        $policy = AttendanceCalculatorService::resolveCompanyAttendancePolicy(1);
        $this->assertFalse($policy['auto_deduction_enabled']);
        $this->assertSame('flexible', $policy['work_schedule_mode']);
    }
}
