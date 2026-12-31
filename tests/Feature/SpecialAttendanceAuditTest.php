<?php

namespace Tests\Feature;

use App\Http\Controllers\SpecialAttendanceController;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\SpecialAttendance;
use App\Models\SpecialTeam;
use App\Models\SpecialTeamMember;
use App\Models\User;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SpecialAttendanceAuditTest extends TestCase
{
    private User $admin;
    private SpecialTeam $teamKhusus;
    private SpecialTeam $teamSerbu;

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
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('status')->default('active');
            $t->boolean('is_holding')->default(false);
            $t->boolean('is_active')->default(true);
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->default('x');
            $t->string('role')->default('staff');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('special_teams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('start_time')->default('08:30:00');
            $t->string('end_time')->default('18:00:00');
            $t->integer('tolerance_minutes')->default(15);
            $t->boolean('without_radius')->default(true);
            $t->decimal('late_deduction_amount', 15, 2)->default(25000);
            $t->decimal('no_out_deduction_amount', 15, 2)->default(25000);
            $t->decimal('alpha_deduction_amount', 15, 2)->default(35000);
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('special_team_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('special_team_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('role')->default('Anggota');
            $t->boolean('is_leader')->default(false);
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
            $t->string('status')->default('present');
            $t->integer('late_minutes')->default(0);
            $t->text('notes')->nullable();
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->string('reference_id')->nullable();
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('deduction_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'VIRUZS', 'status' => 'active', 'is_holding' => true, 'is_active' => true],
            ['id' => 5, 'name' => 'Mitra Lima', 'status' => 'active', 'is_holding' => false, 'is_active' => true],
        ]);

        DB::table('settings')->insert([
            ['key' => 'attendance_clock_in_early_limit_enabled', 'value' => '1'],
            ['key' => 'attendance_clock_in_early_limit_minutes', 'value' => '60'],
            ['key' => 'attendance_checkout_deadline_mode', 'value' => 'shift_relative'],
            ['key' => 'attendance_checkout_deadline_hours', 'value' => '4'],
        ]);

        app()->instance('forced_company_id', 1);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@special.test',
            'role' => 'admin',
        ]);

        $this->teamKhusus = SpecialTeam::create([
            'company_id' => 1,
            'name' => 'GRUP TIM KHUSUS',
            'code' => 'TK-01',
            'start_time' => '08:30:00',
            'end_time' => '18:00:00',
        ]);

        $this->teamSerbu = SpecialTeam::create([
            'company_id' => 1,
            'name' => 'TIM SERBU',
            'code' => 'TS-01',
            'start_time' => '08:30:00',
            'end_time' => '18:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app()->forgetInstance('forced_company_id');
        parent::tearDown();
    }

    public function test_special_leaderboard_excludes_resigned_dedups_dates_ignores_non_present_and_clamps_monotonically(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 12, 0, 0, 'Asia/Jakarta'));

        $empEarly = Employee::create(['company_id' => 1, 'name' => 'Early Bird', 'position' => 'NOC', 'status' => 'active']);
        $empLater = Employee::create(['company_id' => 1, 'name' => 'On Time', 'position' => 'NOC', 'status' => 'active']);
        $empResigned = Employee::create(['company_id' => 1, 'name' => 'Ex Member', 'position' => 'NOC', 'status' => 'resigned']);

        SpecialTeamMember::create(['special_team_id' => $this->teamKhusus->id, 'employee_id' => $empEarly->id]);
        SpecialTeamMember::create(['special_team_id' => $this->teamKhusus->id, 'employee_id' => $empLater->id]);
        SpecialTeamMember::create(['special_team_id' => $this->teamKhusus->id, 'employee_id' => $empResigned->id]);

        // Early Bird clocks in at 07:25 (before 07:30 official open) — must clamp to 07:30, NOT jump to 08:00!
        SpecialAttendance::create([
            'company_id' => 1, 'special_team_id' => $this->teamKhusus->id, 'employee_id' => $empEarly->id,
            'date' => '2026-12-10', 'clock_in' => '07:25:00', 'clock_out' => '18:05:00', 'status' => 'present',
        ]);
        // Duplicate same-day row on another team must NOT double-count presents
        SpecialAttendance::create([
            'company_id' => 1, 'special_team_id' => $this->teamSerbu->id, 'employee_id' => $empEarly->id,
            'date' => '2026-12-10', 'clock_in' => '07:26:00', 'clock_out' => '18:05:00', 'status' => 'present',
        ]);
        // Non-present row (absent with leftover clock_in) must NOT count as present or no_clock_out
        SpecialAttendance::create([
            'company_id' => 1, 'special_team_id' => $this->teamKhusus->id, 'employee_id' => $empEarly->id,
            'date' => '2026-12-11', 'clock_in' => '08:30:00', 'clock_out' => null, 'status' => 'absent',
        ]);

        // On Time clocks in at 07:40 (later than 07:30 official open)
        SpecialAttendance::create([
            'company_id' => 1, 'special_team_id' => $this->teamKhusus->id, 'employee_id' => $empLater->id,
            'date' => '2026-12-10', 'clock_in' => '07:40:00', 'clock_out' => '18:05:00', 'status' => 'present',
        ]);

        // Resigned member has attendance, but must be excluded
        SpecialAttendance::create([
            'company_id' => 1, 'special_team_id' => $this->teamKhusus->id, 'employee_id' => $empResigned->id,
            'date' => '2026-12-10', 'clock_in' => '07:30:00', 'clock_out' => '18:05:00', 'status' => 'present',
        ]);

        $lb = AttendanceCalculatorService::calculateSpecialTeamLeaderboard('2026-12');

        $this->assertCount(2, $lb, 'Resigned employee must be excluded from Special Team leaderboard');
        $this->assertSame('Early Bird', $lb[0]['name'], '07:25 clamped to 07:30 must beat 07:40 (never penalized to 08:00)');
        $this->assertSame(1, $lb[0]['presents'], 'Same-day duplicate and absent row must NOT inflate presents');
        $this->assertSame(0, $lb[0]['no_clock_out'], 'Absent row must NOT trigger no_clock_out');
        $this->assertSame('07:30 WIB', $lb[0]['avg_clock_in_formatted']);
    }

    public function test_admin_store_clears_clocks_on_non_present_and_cleans_resolved_deductions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 12, 0, 0, 'Asia/Jakarta'));

        $empUser = User::create(['company_id' => 1, 'name' => 'Staff Khusus', 'email' => 'staff@special.test', 'role' => 'staff']);
        $emp = Employee::create(['company_id' => 1, 'name' => 'Staff Khusus', 'email' => 'staff@special.test', 'position' => 'NOC']);

        Deduction::create([
            'company_id' => 1, 'user_id' => $empUser->id,
            'reference_id' => "SPECIAL_DED_LATE_{$this->teamKhusus->id}_{$emp->id}_2026-12-15",
            'amount' => 25000, 'deduction_date' => '2026-12-15', 'status' => 'pending',
        ]);
        Deduction::create([
            'company_id' => 1, 'user_id' => $empUser->id,
            'reference_id' => "SPECIAL_DED_NO_OUT_{$this->teamKhusus->id}_{$emp->id}_2026-12-15",
            'amount' => 25000, 'deduction_date' => '2026-12-15', 'status' => 'pending',
        ]);

        Auth::login($this->admin);
        $ctrl = new SpecialAttendanceController();

        // 1. Admin fixes Dec 15 to present 08:25 - 18:05 -> both pending deductions MUST be cleaned up
        $reqFix = Request::create('/absen-khusus/admin-store', 'POST', [
            'special_team_id' => $this->teamKhusus->id,
            'employee_id' => $emp->id,
            'date' => '2026-12-15',
            'clock_in' => '08:25',
            'clock_out' => '18:05',
            'status' => 'present',
            'notes' => 'Koreksi admin',
        ]);
        $reqFix->setUserResolver(fn() => $this->admin);
        $ctrl->adminStoreAttendance($reqFix);

        $att15 = SpecialAttendance::where('employee_id', $emp->id)->where('date', '2026-12-15')->first();
        $this->assertSame('08:25:00', $att15->clock_in);
        $this->assertSame('18:05:00', $att15->clock_out);
        $this->assertSame(0, Deduction::where('status', 'pending')->count());

        // 2. Admin saves Dec 16 as 'absent' while UI still sent clock_in='08:30' -> server MUST clear clock_in/clock_out to null
        $reqAbsent = Request::create('/absen-khusus/admin-store', 'POST', [
            'special_team_id' => $this->teamKhusus->id,
            'employee_id' => $emp->id,
            'date' => '2026-12-16',
            'clock_in' => '08:30',
            'clock_out' => '18:00',
            'status' => 'absent',
        ]);
        $reqAbsent->setUserResolver(fn() => $this->admin);
        $ctrl->adminStoreAttendance($reqAbsent);

        $att16 = SpecialAttendance::where('employee_id', $emp->id)->where('date', '2026-12-16')->first();
        $this->assertNull($att16->clock_in);
        $this->assertNull($att16->clock_out);
        $this->assertSame(0, (int) $att16->late_minutes);
    }

    public function test_admin_store_blocks_cross_company_team_or_employee(): void
    {
        app()->instance('forced_company_id', 5);
        $mitraTeam = SpecialTeam::create(['company_id' => 5, 'name' => 'TIM MITRA', 'code' => 'TM-5']);
        $mitraEmp = Employee::create(['company_id' => 5, 'name' => 'Karyawan Mitra', 'position' => 'Teknisi']);

        // Switch back to Company #1
        app()->instance('forced_company_id', 1);
        Auth::login($this->admin);
        $ctrl = new SpecialAttendanceController();

        $req = Request::create('/absen-khusus/admin-store', 'POST', [
            'special_team_id' => $mitraTeam->id,
            'employee_id' => $mitraEmp->id,
            'date' => '2026-12-16',
            'clock_in' => '08:30',
            'status' => 'present',
        ]);
        $req->setUserResolver(fn() => $this->admin);

        $this->expectException(ModelNotFoundException::class);
        $ctrl->adminStoreAttendance($req);
    }
}
