<?php

namespace Tests\Feature;

use App\Http\Controllers\WorkScheduleController;
use App\Models\Area;
use App\Models\Employee;
use App\Models\Position;
use App\Models\RosterPattern;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WorkScheduleAuditTest extends TestCase
{
    private Shift $shiftPagi;
    private Shift $shiftMalam;
    private Area $areaBc1;
    private Area $areaBc2;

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
            $t->timestamps();
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('start_time');
            $t->string('end_time');
            $t->boolean('is_night_shift')->default(false);
            $t->string('color')->nullable();
            $t->string('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('roster_patterns', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->json('pattern_data');
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('branch')->nullable();
            $t->string('status')->default('active');
            $t->integer('area_id')->nullable();
            $t->integer('shift_id')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->default('x');
            $t->string('role')->default('staff');
            $t->integer('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->timestamps();
        });

        Schema::create('work_schedules', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('employee_id');
            $t->date('date');
            $t->integer('shift_id')->nullable();
            $t->string('status')->default('work');
            $t->string('notes')->nullable();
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

        $this->areaBc1 = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $this->areaBc2 = Area::create(['company_id' => 1, 'name' => 'BC 2']);

        // Intentionally start shift IDs > 1 to verify fallback never hardcodes ID 1
        DB::table('shifts')->insert([
            [
                'id' => 10,
                'company_id' => 1,
                'name' => 'Shift 1-Teknisi',
                'start_time' => '08:35',
                'end_time' => '17:10',
                'is_night_shift' => false,
                'color' => 'blue',
                'is_active' => true,
            ],
            [
                'id' => 15,
                'company_id' => 1,
                'name' => 'Shift Malam',
                'start_time' => '23:00',
                'end_time' => '08:00',
                'is_night_shift' => true,
                'color' => 'purple',
                'is_active' => true,
            ],
        ]);

        $this->shiftPagi = Shift::find(10);
        $this->shiftMalam = Shift::find(15);
    }

    private function makeAdmin(): User
    {
        session(['active_company_id' => 1]);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web', 'company_id' => 1]);
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'role' => 'admin',
        ]);
        $admin->assignRole($role);
        return $admin;
    }

    private function makeAreaManager(): User
    {
        foreach (['menu_work_schedules', 'work_schedules_manage', 'work_schedules_view_area'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $user = User::create([
            'company_id' => 1,
            'name' => 'Kepala BC 1',
            'email' => 'head-bc1@test.local',
            'role' => 'staff',
            'area_id' => $this->areaBc1->id,
            'accessible_areas' => [$this->areaBc1->id],
        ]);
        $user->givePermissionTo(['menu_work_schedules', 'work_schedules_manage', 'work_schedules_view_area']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        \App\Services\DataScopeService::clearCache();
        session(['active_company_id' => 1]);
        return $user;
    }

    private function makeControllerRequest(User $user, string $method, string $uri, array $data = []): Request
    {
        Auth::login($user);
        $req = Request::create($uri, $method, $data);
        $req->setUserResolver(fn () => $user);
        return $req;
    }

    public function test_index_stats_separate_leave_rows_with_shift_id_from_active_work_shifts(): void
    {
        $admin = $this->makeAdmin();
        $emp = Employee::create([
            'company_id' => 1,
            'name' => 'Agung Rusmawan',
            'position' => 'Teknisi',
            'area_id' => $this->areaBc1->id,
            'shift_id' => $this->shiftPagi->id,
        ]);

        // 2 work rows, 1 off row, 1 permit (with shift_id kept), 1 sick_no_cert (with shift_id kept)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-01', 'shift_id' => $this->shiftPagi->id, 'status' => 'work']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-02', 'shift_id' => $this->shiftPagi->id, 'status' => 'work']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-06', 'shift_id' => null, 'status' => 'off']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-08', 'shift_id' => $this->shiftPagi->id, 'status' => 'sick_no_cert', 'notes' => '[Sakit Tanpa Surat]']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-17', 'shift_id' => $this->shiftPagi->id, 'status' => 'permit', 'notes' => '[Izin Tidak Masuk]']);

        $req = $this->makeControllerRequest($admin, 'GET', '/work-schedules', ['month' => '2026-12']);
        $response = (new WorkScheduleController())->index($req);
        $props = (fn () => $this->props)->call($response);

        $this->assertSame(2, $props['stats']['totalSchedules']);
        $this->assertSame(1, $props['stats']['totalOff']);
        $this->assertSame(2, $props['stats']['totalLeave']);
        $this->assertSame(['Shift 1-Teknisi' => 2], $props['stats']['shiftCounts']);
    }

    public function test_technician_availability_flags_all_leave_and_sick_statuses(): void
    {
        $admin = $this->makeAdmin();
        $u1 = User::create(['company_id' => 1, 'name' => 'Tech 1', 'email' => 't1@test.local', 'role' => 'staff']);
        $u2 = User::create(['company_id' => 1, 'name' => 'Tech 2', 'email' => 't2@test.local', 'role' => 'staff']);
        $u3 = User::create(['company_id' => 1, 'name' => 'Tech 3', 'email' => 't3@test.local', 'role' => 'staff']);

        $e1 = Employee::create(['company_id' => 1, 'name' => 'Tech 1', 'email' => 't1@test.local']);
        $e2 = Employee::create(['company_id' => 1, 'name' => 'Tech 2', 'email' => 't2@test.local']);
        $e3 = Employee::create(['company_id' => 1, 'name' => 'Tech 3', 'email' => 't3@test.local']);

        WorkSchedule::create(['company_id' => 1, 'employee_id' => $e1->id, 'date' => '2026-12-10', 'shift_id' => $this->shiftPagi->id, 'status' => 'sick_no_cert']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $e2->id, 'date' => '2026-12-10', 'shift_id' => $this->shiftPagi->id, 'status' => 'permit']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $e3->id, 'date' => '2026-12-10', 'shift_id' => $this->shiftPagi->id, 'status' => 'work']);

        $req = $this->makeControllerRequest($admin, 'GET', '/work-schedules/technician-availability', [
            'date' => '2026-12-10',
            'technician_ids' => [$u1->id, $u2->id, $u3->id],
        ]);
        $json = (new WorkScheduleController())->technicianAvailability($req)->getData(true);

        $this->assertTrue($json['technicians'][(string) $u1->id]['is_unavailable']);
        $this->assertSame('Sakit', $json['technicians'][(string) $u1->id]['status_label']);
        $this->assertTrue($json['technicians'][(string) $u2->id]['is_unavailable']);
        $this->assertSame('Izin', $json['technicians'][(string) $u2->id]['status_label']);
        $this->assertFalse($json['technicians'][(string) $u3->id]['is_unavailable']);
    }

    public function test_area_manager_can_mutate_branch_mapped_employee_and_is_blocked_outside_area(): void
    {
        $manager = $this->makeAreaManager();

        $empByBranch = Employee::create([
            'company_id' => 1,
            'name' => 'Teknisi Branch Only',
            'area_id' => null,
            'branch' => 'BC 1',
        ]);
        $empOtherArea = Employee::create([
            'company_id' => 1,
            'name' => 'Teknisi BC 2',
            'area_id' => $this->areaBc2->id,
            'branch' => 'BC 2',
        ]);

        // Allowed for branch='BC 1'
        $saveReq = $this->makeControllerRequest($manager, 'POST', '/work-schedules/save-batch', [
            'month' => '2026-12',
            'changes' => [
                ['employee_id' => $empByBranch->id, 'date' => '2026-12-10', 'shift_id' => $this->shiftPagi->id, 'status' => 'work'],
            ],
        ]);
        (new WorkScheduleController())->saveBatch($saveReq);
        $this->assertDatabaseHas('work_schedules', [
            'employee_id' => $empByBranch->id,
            'date' => '2026-12-10',
            'shift_id' => $this->shiftPagi->id,
        ]);

        // Blocked for BC 2
        $blockedReq = $this->makeControllerRequest($manager, 'POST', '/work-schedules/save-batch', [
            'month' => '2026-12',
            'changes' => [
                ['employee_id' => $empOtherArea->id, 'date' => '2026-12-10', 'shift_id' => $this->shiftPagi->id, 'status' => 'work'],
            ],
        ]);
        $this->expectException(HttpException::class);
        (new WorkScheduleController())->saveBatch($blockedReq);
    }

    public function test_generate_protects_sk_mutasi_clears_old_notes_and_uses_valid_fallback_shift(): void
    {
        $admin = $this->makeAdmin();
        $emp = Employee::create([
            'company_id' => 1,
            'name' => 'Aep Saepulrohman',
            'area_id' => $this->areaBc1->id,
            'shift_id' => null,
        ]);

        // Locked SK Mutasi date and stale sick note on another date
        WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'date' => '2026-12-03',
            'shift_id' => $this->shiftMalam->id,
            'status' => 'work',
            'notes' => 'SK Mutasi #99',
        ]);
        WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'date' => '2026-12-04',
            'shift_id' => null,
            'status' => 'sick',
            'notes' => '[Sakit Surat Dokter]',
        ]);

        $req = $this->makeControllerRequest($admin, 'POST', '/work-schedules/generate', [
            'month' => '2026-12',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-07',
            'employee_ids' => [$emp->id],
            'pattern_type' => 'weekly_6_1',
            'default_shift_id' => $this->shiftPagi->id,
            'overwrite_mode' => 'all',
        ]);
        (new WorkScheduleController())->generate($req);

        // Dec 3 must stay untouched with Shift Malam + SK Mutasi note
        $locked = WorkSchedule::where('employee_id', $emp->id)->where('date', '2026-12-03')->first();
        $this->assertSame($this->shiftMalam->id, $locked->shift_id);
        $this->assertSame('SK Mutasi #99', $locked->notes);

        // Dec 4 overwritten cleanly with null notes and work shift
        $overwritten = WorkSchedule::where('employee_id', $emp->id)->where('date', '2026-12-04')->first();
        $this->assertSame('work', $overwritten->status);
        $this->assertSame($this->shiftPagi->id, $overwritten->shift_id);
        $this->assertNull($overwritten->notes);

        // Dec 6 is Sunday -> off
        $sunday = WorkSchedule::where('employee_id', $emp->id)->where('date', '2026-12-06')->first();
        $this->assertSame('off', $sunday->status);
        $this->assertNull($sunday->shift_id);
    }

    public function test_continue_previous_month_keeps_weekly_6_1_even_with_sick_leave_days(): void
    {
        $admin = $this->makeAdmin();
        $emp = Employee::create([
            'company_id' => 1,
            'name' => 'Teknisi 6-1',
            'area_id' => $this->areaBc1->id,
            'shift_id' => $this->shiftPagi->id,
        ]);

        // Nov 2026: Mon-Sat Shift 10, Sundays off (Nov 1, 8, 15, 22, 29), PLUS 4 days of sick_no_cert without shift_id
        for ($d = 1; $d <= 30; $d++) {
            $dateObj = \Carbon\Carbon::create(2026, 11, $d);
            $dateStr = $dateObj->format('Y-m-d');
            if ($dateObj->dayOfWeek === 0) {
                WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => $dateStr, 'shift_id' => null, 'status' => 'off']);
            } elseif (in_array($d, [4, 5, 6, 7], true)) {
                WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => $dateStr, 'shift_id' => null, 'status' => 'sick_no_cert', 'notes' => '[Sakit Tanpa Surat]']);
            } else {
                WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => $dateStr, 'shift_id' => $this->shiftPagi->id, 'status' => 'work']);
            }
        }

        $req = $this->makeControllerRequest($admin, 'POST', '/work-schedules/continue-previous-month', ['month' => '2026-12']);
        (new WorkScheduleController())->continuePreviousMonth($req);

        // Dec 6 (Sunday) is OFF, Dec 7 (Monday) is work shift 10, with null notes
        $dec6 = WorkSchedule::where('employee_id', $emp->id)->where('date', '2026-12-06')->first();
        $dec7 = WorkSchedule::where('employee_id', $emp->id)->where('date', '2026-12-07')->first();
        $this->assertSame('off', $dec6->status);
        $this->assertSame('work', $dec7->status);
        $this->assertSame($this->shiftPagi->id, $dec7->shift_id);
        $this->assertNull($dec7->notes);
    }

    public function test_reset_month_supports_integer_branch_and_prevents_empty_employee_wipe_and_preserves_leaves_on_off_delete(): void
    {
        $admin = $this->makeAdmin();
        $empBc1 = Employee::create(['company_id' => 1, 'name' => 'Staff BC1', 'area_id' => $this->areaBc1->id]);
        $empBc2 = Employee::create(['company_id' => 1, 'name' => 'Staff BC2', 'area_id' => $this->areaBc2->id]);

        WorkSchedule::create(['company_id' => 1, 'employee_id' => $empBc1->id, 'date' => '2026-12-05', 'shift_id' => $this->shiftPagi->id, 'status' => 'work']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $empBc1->id, 'date' => '2026-12-06', 'shift_id' => null, 'status' => 'off']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $empBc1->id, 'date' => '2026-12-08', 'shift_id' => null, 'status' => 'sick_no_cert']);
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $empBc2->id, 'date' => '2026-12-05', 'shift_id' => $this->shiftPagi->id, 'status' => 'work']);

        // Guard: empty employee_ids with scope='employee' MUST NOT wipe all schedules
        $guardReq = $this->makeControllerRequest($admin, 'POST', '/work-schedules/reset-month', [
            'month' => '2026-12',
            'scope' => 'employee',
            'employee_ids' => [],
        ]);
        (new WorkScheduleController())->resetMonth($guardReq);
        $this->assertSame(4, WorkSchedule::count());

        // Clear shift='OFF' must delete only routine 'off' row, NOT sick_no_cert!
        $offReq = $this->makeControllerRequest($admin, 'POST', '/work-schedules/reset-month', [
            'month' => '2026-12',
            'scope' => 'shift',
            'shift_id' => 'OFF',
        ]);
        (new WorkScheduleController())->resetMonth($offReq);
        $this->assertDatabaseMissing('work_schedules', ['employee_id' => $empBc1->id, 'date' => '2026-12-06']);
        $this->assertDatabaseHas('work_schedules', ['employee_id' => $empBc1->id, 'date' => '2026-12-08', 'status' => 'sick_no_cert']);

        // Clear branch with integer Area ID works (previously blocked by string validation)
        $branchReq = $this->makeControllerRequest($admin, 'POST', '/work-schedules/reset-month', [
            'month' => '2026-12',
            'scope' => 'branch',
            'branch' => $this->areaBc1->id,
        ]);
        (new WorkScheduleController())->resetMonth($branchReq);
        $this->assertDatabaseMissing('work_schedules', ['employee_id' => $empBc1->id, 'date' => '2026-12-05']);
        $this->assertDatabaseHas('work_schedules', ['employee_id' => $empBc2->id, 'date' => '2026-12-05']);
    }

    public function test_quick_store_shift_detects_night_shift_and_sets_company(): void
    {
        $admin = $this->makeAdmin();

        $req = $this->makeControllerRequest($admin, 'POST', '/work-schedules/quick-shift', [
            'name' => '  Shift Dini Hari  ',
            'start_time' => '23:00',
            'end_time' => '06:00',
            'color' => 'cyan',
        ]);
        (new WorkScheduleController())->quickStoreShift($req);

        $shift = Shift::where('name', 'Shift Dini Hari')->first();
        $this->assertNotNull($shift);
        $this->assertSame(1, (int) $shift->company_id);
        $this->assertTrue((bool) $shift->is_night_shift);
        $this->assertTrue((bool) $shift->is_active);
    }
}
