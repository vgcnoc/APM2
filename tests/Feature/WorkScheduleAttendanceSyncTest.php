<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Attendance;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class WorkScheduleAttendanceSyncTest extends TestCase
{
    private User $admin;
    private Employee $employee;
    private Shift $shift1;
    private Shift $shift2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->json('accessible_areas')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('start_time');
            $t->string('end_time');
            $t->boolean('is_night_shift')->default(false);
            $t->string('color')->nullable();
            $t->string('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->boolean('attendance_required')->default(true);
            $t->timestamps();
        });

        Schema::create('work_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->date('date');
            $t->string('status')->default('work');
            $t->string('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('work_schedule_id')->nullable();
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('attendance_type')->default('wfo');
            $t->date('date');
            $t->string('clock_in')->nullable();
            $t->string('clock_out')->nullable();
            $t->string('status')->default('present');
            $t->integer('late_minutes')->default(0);
            $t->text('notes')->nullable();
            $t->boolean('is_verified')->default(true);
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('auto');
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->date('deduction_date')->nullable();
            $t->unsignedBigInteger('payroll_id')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'VIRUZS', 'is_holding' => true, 'is_active' => true]);
        DB::table('settings')->insert([
            ['key' => 'attendance_late_tolerance', 'value' => '15'],
            ['key' => 'attendance_checkout_deadline_mode', 'value' => 'shift_relative'],
            ['key' => 'attendance_checkout_deadline_hours', 'value' => '4'],
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $empUser = User::create([
            'company_id' => 1,
            'name' => 'Doni',
            'email' => 'doni@test.local',
            'password' => bcrypt('secret'),
            'role' => 'cs',
            'is_active' => true,
        ]);

        $this->shift1 = Shift::create([
            'company_id' => 1,
            'name' => 'Shift 1-CS',
            'start_time' => '07:00',
            'end_time' => '15:00',
            'is_active' => true,
        ]);

        $this->shift2 = Shift::create([
            'company_id' => 1,
            'name' => 'Shift 2-CS',
            'start_time' => '15:00',
            'end_time' => '23:00',
            'is_active' => true,
        ]);

        $this->employee = Employee::create([
            'company_id' => 1,
            'shift_id' => $this->shift1->id,
            'name' => 'Doni',
            'email' => $empUser->email,
            'position' => 'CS',
            'status' => 'active',
        ]);
    }

    public function test_quick_assign_shift_resyncs_existing_attendance_and_clears_false_late_and_auto_closed(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        Carbon::setTestNow(Carbon::create(2026, 12, 26, 1, 0, 0, 'Asia/Jakarta'));
        $date = '2026-12-25';

        $ws = WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $this->employee->id,
            'shift_id' => $this->shift1->id,
            'date' => $date,
            'status' => 'work',
        ]);

        // Employee actually worked Shift 2 (15:00-23:00) and clocked in at 14:25:31,
        // so under stale Shift 1 it was falsely flagged late=446 and auto-closed at 19:00
        $att = Attendance::create([
            'company_id' => 1,
            'employee_id' => $this->employee->id,
            'work_schedule_id' => $ws->id,
            'shift_id' => $this->shift1->id,
            'attendance_type' => 'wfo',
            'date' => $date,
            'clock_in' => '14:25:31',
            'clock_out' => null,
            'status' => 'late',
            'late_minutes' => 446,
            'notes' => 'Auto-Closed oleh Sistem (Melewati batas checkout 19:00 WIB)',
            'is_verified' => true,
        ]);

        Deduction::create([
            'company_id' => 1,
            'user_id' => 2,
            'amount' => 10000,
            'type' => 'auto',
            'reference_id' => "ATT_LATE_{$this->employee->id}_{$date}",
            'deduction_date' => $date,
            'status' => 'pending',
        ]);
        Deduction::create([
            'company_id' => 1,
            'user_id' => 2,
            'amount' => 10000,
            'type' => 'auto',
            'reference_id' => "ATT_NO_OUT_{$this->employee->id}_{$date}",
            'deduction_date' => $date,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->post('/attendances/quick-assign-shift', [
                'employee_id' => $this->employee->id,
                'shift_id' => $this->shift2->id,
                'date' => $date,
            ])
            ->assertRedirect();

        $att->refresh();
        $this->assertSame($this->shift2->id, (int) $att->shift_id);
        $this->assertSame('present', $att->status);
        $this->assertSame(0, (int) $att->late_minutes);
        $this->assertNull($att->notes);
        $this->assertSame(0, Deduction::where('status', 'pending')->count());

        Carbon::setTestNow();
    }

    public function test_save_batch_schedule_resyncs_existing_attendance_punctuality(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        $date = '2026-12-26';
        Carbon::setTestNow(Carbon::create(2026, 12, 26, 9, 30, 0, 'Asia/Jakarta'));

        $koordinatorShift = Shift::create([
            'company_id' => 1,
            'name' => 'Koordinator',
            'start_time' => '09:00',
            'end_time' => '18:00',
            'is_active' => true,
        ]);

        $ws = WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $this->employee->id,
            'shift_id' => $this->shift1->id,
            'date' => $date,
            'status' => 'work',
        ]);

        // Employee clocked in at 09:11:00 under Shift 1 (07:00) -> late 131m
        $att = Attendance::create([
            'company_id' => 1,
            'employee_id' => $this->employee->id,
            'work_schedule_id' => $ws->id,
            'shift_id' => $this->shift1->id,
            'attendance_type' => 'wfo',
            'date' => $date,
            'clock_in' => '09:11:00',
            'status' => 'late',
            'late_minutes' => 131,
            'is_verified' => true,
        ]);

        Deduction::create([
            'company_id' => 1,
            'user_id' => 2,
            'amount' => 10000,
            'type' => 'auto',
            'reference_id' => "ATT_LATE_{$this->employee->id}_{$date}",
            'deduction_date' => $date,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->post('/work-schedules/save-batch', [
                'month' => '2026-12',
                'changes' => [
                    [
                        'employee_id' => $this->employee->id,
                        'date' => $date,
                        'shift_id' => $koordinatorShift->id,
                        'status' => 'work',
                    ],
                ],
            ])
            ->assertRedirect();

        $att->refresh();
        $this->assertSame($koordinatorShift->id, (int) $att->shift_id);
        $this->assertSame('present', $att->status);
        $this->assertSame(0, (int) $att->late_minutes);
        $this->assertSame(0, Deduction::where('status', 'pending')->count());

        Carbon::setTestNow();
    }
}
