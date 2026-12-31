<?php

namespace Tests\Feature;

use App\Http\Controllers\BestAttendanceController;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\FieldDuty;
use App\Models\Incentive;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BestAttendanceAuditTest extends TestCase
{
    private User $admin;
    private Area $areaBc1;
    private Area $areaBc2;
    private Shift $shiftPagi;
    private Shift $shiftMalam8;
    private Shift $shiftMalam7;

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
            $t->string('code')->nullable();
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
            $t->string('start_time');
            $t->string('end_time');
            $t->boolean('is_night_shift')->default(false);
            $t->boolean('is_active')->default(true);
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
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('photo')->nullable();
            $t->string('position')->nullable();
            $t->string('department')->nullable();
            $t->string('branch')->nullable();
            $t->string('status')->default('active');
            $t->date('join_date')->nullable();
            $t->date('resign_date')->nullable();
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

        Schema::create('special_teams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('special_team_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('special_team_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('role')->nullable();
            $t->boolean('is_leader')->default(false);
            $t->timestamps();
        });

        Schema::create('special_attendances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('special_team_id')->nullable();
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

        Schema::create('field_duties', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->date('date');
            $t->string('destination_location')->nullable();
            $t->string('purpose')->nullable();
            $t->string('check_in_time')->nullable();
            $t->string('check_out_time')->nullable();
            $t->string('status')->default('completed');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->integer('month');
            $t->integer('year');
            $t->string('status')->default('draft');
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->string('reference_id')->nullable();
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('incentive_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('payroll_id')->nullable();
            $t->string('reference_id')->nullable();
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('deduction_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'VIRUZS', 'code' => 'PST', 'status' => 'active', 'is_holding' => true, 'is_active' => true],
            ['id' => 5, 'name' => 'Mitra Lima', 'code' => 'M5', 'status' => 'active', 'is_holding' => false, 'is_active' => true],
        ]);

        DB::table('settings')->insert([
            ['key' => 'attendance_reward_enabled', 'value' => '1'],
            ['key' => 'attendance_reward_global_enabled', 'value' => '1'],
            ['key' => 'attendance_reward_branch_enabled', 'value' => '1'],
            ['key' => 'attendance_reward_maintenance_enabled', 'value' => '1'],
            ['key' => 'attendance_reward_branch_1', 'value' => '200000'],
            ['key' => 'attendance_reward_branch_2', 'value' => '150000'],
            ['key' => 'attendance_reward_branch_3', 'value' => '100000'],
            ['key' => 'attendance_late_tolerance', 'value' => '15'],
            ['key' => 'attendance_early_leave_tolerance', 'value' => '10'],
            ['key' => 'attendance_clock_in_early_limit_minutes', 'value' => '60'],
            ['key' => 'attendance_checkout_deadline_mode', 'value' => 'shift_relative'],
            ['key' => 'attendance_checkout_deadline_hours', 'value' => '4'],
        ]);

        app()->instance('forced_company_id', 1);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@vizbill.test',
            'role' => 'admin',
        ]);

        $this->areaBc1 = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $this->areaBc2 = Area::create(['company_id' => 1, 'name' => 'BC 2']);

        $this->shiftPagi = Shift::create([
            'company_id' => 1,
            'name' => 'Shift 1-Teknisi',
            'start_time' => '08:35',
            'end_time' => '17:10',
        ]);
        $this->shiftMalam8 = Shift::create([
            'company_id' => 1,
            'name' => 'Shift Malam',
            'start_time' => '23:00',
            'end_time' => '08:00',
            'is_night_shift' => true,
        ]);
        $this->shiftMalam7 = Shift::create([
            'company_id' => 1,
            'name' => 'Shift 3 CS',
            'start_time' => '23:00',
            'end_time' => '07:00',
            'is_night_shift' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app()->forgetInstance('forced_company_id');
        parent::tearDown();
    }

    public function test_branch_scope_without_area_groups_true_winners_per_branch_and_matches_payroll_sync(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0, 'Asia/Jakarta'));

        $empBc1Top = Employee::create(['company_id' => 1, 'area_id' => $this->areaBc1->id, 'shift_id' => $this->shiftPagi->id, 'name' => 'Andi BC1', 'email' => 'andi@test.id', 'position' => 'Teknisi']);
        $empBc1Second = Employee::create(['company_id' => 1, 'area_id' => $this->areaBc1->id, 'shift_id' => $this->shiftPagi->id, 'name' => 'Budi BC1', 'email' => 'budi@test.id', 'position' => 'Teknisi']);
        $empBc2Top = Employee::create(['company_id' => 1, 'area_id' => $this->areaBc2->id, 'shift_id' => $this->shiftPagi->id, 'name' => 'Citra BC2', 'email' => 'citra@test.id', 'position' => 'CS']);

        User::create(['company_id' => 1, 'name' => 'Andi BC1', 'email' => 'andi@test.id', 'role' => 'staff']);
        User::create(['company_id' => 1, 'name' => 'Budi BC1', 'email' => 'budi@test.id', 'role' => 'staff']);
        User::create(['company_id' => 1, 'name' => 'Citra BC2', 'email' => 'citra@test.id', 'role' => 'staff']);

        // Completed November 2026 (10 workdays each)
        for ($d = 2; $d <= 12; $d++) {
            $ds = sprintf('2026-11-%02d', $d);
            foreach ([
                [$empBc1Top, '07:45:00'],    // +50m early (highest overall)
                [$empBc1Second, '08:05:00'], // +30m early (#2 in BC 1, higher than Citra!)
                [$empBc2Top, '08:15:00'],    // +20m early (#1 in BC 2!)
            ] as [$emp, $in]) {
                WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => $ds, 'status' => 'work']);
                Attendance::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => $ds, 'clock_in' => $in, 'clock_out' => '17:15:00', 'status' => 'present']);
            }
        }

        $res = AttendanceCalculatorService::calculateBestAttendanceRankings(2026, 11, 'branch', null, 'all');

        $this->assertCount(2, $res['branch_podiums']);
        $bc1Group = collect($res['branch_podiums'])->firstWhere('branch_name', 'BC 1');
        $bc2Group = collect($res['branch_podiums'])->firstWhere('branch_name', 'BC 2');

        $this->assertNotNull($bc1Group);
        $this->assertNotNull($bc2Group);

        // BC 1: Andi is #1 (200k), Budi is #2 (150k)
        $this->assertSame('Andi BC1', $bc1Group['podium'][0]['name']);
        $this->assertSame(1, $bc1Group['podium'][0]['rank']);
        $this->assertSame(200000.0, (float) $bc1Group['podium'][0]['reward_amount']);
        $this->assertSame('Budi BC1', $bc1Group['podium'][1]['name']);
        $this->assertSame(2, $bc1Group['podium'][1]['rank']);
        $this->assertSame(150000.0, (float) $bc1Group['podium'][1]['reward_amount']);

        // BC 2: Citra MUST be #1 Cabang BC 2 (200k), NEVER mislabeled #3!
        $this->assertSame('Citra BC2', $bc2Group['podium'][0]['name']);
        $this->assertSame(1, $bc2Group['podium'][0]['rank']);
        $this->assertSame('Juara #1 Cabang BC 2', $bc2Group['podium'][0]['reward_title']);
        $this->assertSame(200000.0, (float) $bc2Group['podium'][0]['reward_amount']);

        // Flat podium count (3 total: 2 in BC 1 + 1 in BC 2) matches syncBestAttendanceRewardsToPayroll('branch', null)
        $sync = AttendanceCalculatorService::syncBestAttendanceRewardsToPayroll('2026-11', 'branch', null);
        $this->assertTrue($sync['success']);
        $this->assertSame(count($res['podium']), (int) $sync['synced_count']);

        $citraInc = Incentive::where('reference_id', "REWARD_BRANCH_{$this->areaBc2->id}_1_2026-11")->first();
        $this->assertNotNull($citraInc);
        $this->assertSame(200000.0, (float) $citraInc->amount);
        $this->assertSame(1, (int) $citraInc->company_id);
    }

    public function test_work_schedule_shift_override_clears_false_early_leave_and_missing_out(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 12, 0, 0, 'Asia/Jakarta'));

        $emp = Employee::create([
            'company_id' => 1,
            'area_id' => $this->areaBc1->id,
            'shift_id' => $this->shiftMalam8->id,
            'name' => 'Rohendi Test',
            'position' => 'Maintenance-1',
            'join_date' => '2026-12-18',
        ]);

        // Admin updated WorkSchedule to Shift 3 CS (23:00-07:00), while attendance kept stale shift_id (Shift Malam 23:00-08:00)
        WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'shift_id' => $this->shiftMalam7->id,
            'date' => '2026-12-18',
            'status' => 'work',
        ]);
        Attendance::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'shift_id' => $this->shiftMalam8->id,
            'date' => '2026-12-18',
            'clock_in' => '22:46:42',
            'clock_out' => '07:05:49',
            'status' => 'present',
            'notes' => 'Pulang lebih awal 54 menit (Jadwal shift berakhir: 08:00)',
        ]);

        $res = AttendanceCalculatorService::calculateBestAttendanceRankings(2026, 12, 'global');
        $row = collect($res['leaderboard'])->firstWhere('id', $emp->id);

        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row['early_leaves']);
        $this->assertSame(0, (int) $row['missing_outs']);
        $this->assertTrue((bool) $row['is_zero_violation']);
    }

    public function test_field_duty_off_day_bonus_dedup_and_non_skewed_clock_average(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 12, 0, 0, 'Asia/Jakarta'));

        $emp = Employee::create([
            'company_id' => 1,
            'area_id' => $this->areaBc2->id,
            'shift_id' => $this->shiftPagi->id,
            'name' => 'Doni Test',
            'position' => 'CS',
        ]);

        // Workday 2026-12-25: regular attendance at 08:15 + evening field duty at 20:30 (must NOT skew avg clock-in!)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-25', 'status' => 'work']);
        Attendance::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-25', 'clock_in' => '08:15:00', 'clock_out' => '17:15:00', 'status' => 'present']);
        FieldDuty::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-25', 'check_in_time' => '20:30:00', 'check_out_time' => '22:00:00', 'status' => 'completed']);

        // Scheduled OFF day 2026-12-26: completed FieldDuty only (must credit +1 extra_off_day_presents!)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => null, 'date' => '2026-12-26', 'status' => 'off']);
        FieldDuty::create(['company_id' => 1, 'employee_id' => $emp->id, 'date' => '2026-12-26', 'check_in_time' => '09:12:00', 'check_out_time' => '10:00:00', 'status' => 'completed']);

        // Scheduled OFF day 2026-12-27: TWO attendance rows on same date (must only count ONCE for extra_off_day_presents!)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => null, 'date' => '2026-12-27', 'status' => 'off']);
        Attendance::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-27', 'clock_in' => '08:20:00', 'clock_out' => '12:00:00', 'status' => 'present']);
        Attendance::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-27', 'clock_in' => '13:00:00', 'clock_out' => '17:00:00', 'status' => 'present', 'attendance_type' => 'lembur']);

        $res = AttendanceCalculatorService::calculateBestAttendanceRankings(2026, 12, 'global');
        $row = collect($res['leaderboard'])->firstWhere('id', $emp->id);

        $this->assertNotNull($row);
        $this->assertSame(3, (int) $row['presents']);
        $this->assertSame(2, (int) $row['extra_off_day_presents'], 'OFF-day FieldDuty should count +1 and duplicate same-day OFF rows must dedup to +1');
        $this->assertSame(1.0, (float) $row['bonus_score']);
    }

    public function test_present_on_sick_schedule_counts_in_target_days_and_pemutihan_is_not_penalized(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 12, 0, 0, 'Asia/Jakarta'));

        $emp = Employee::create([
            'company_id' => 1,
            'area_id' => $this->areaBc1->id,
            'shift_id' => $this->shiftPagi->id,
            'name' => 'Sandi Damar Test',
            'position' => 'Teknisi',
            'join_date' => '2026-12-14',
        ]);

        // Day 1: Schedule marked sick_no_cert, but employee actually worked (must result in 1/1, NOT 1/0 or 2/1!)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-14', 'status' => 'sick_no_cert']);
        Attendance::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'shift_id' => $this->shiftPagi->id,
            'date' => '2026-12-14',
            'clock_in' => '08:50:00',
            'clock_out' => '17:10:00',
            'status' => 'present',
            'late_minutes' => 0,
            'notes' => 'Pemutihan Keterlambatan (VPS Down Tgl 14-17 Des)',
        ]);

        // Day 2: Normal workday present on time
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-15', 'status' => 'work']);
        Attendance::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'shift_id' => $this->shiftPagi->id,
            'date' => '2026-12-15',
            'clock_in' => '08:25:00',
            'clock_out' => '17:10:00',
            'status' => 'present',
        ]);

        $res = AttendanceCalculatorService::calculateBestAttendanceRankings(2026, 12, 'global');
        $row = collect($res['leaderboard'])->firstWhere('id', $emp->id);

        $this->assertNotNull($row);
        $this->assertSame(2, (int) $row['presents']);
        $this->assertSame(2, (int) $row['target_days'], 'Present on a non-OFF schedule must be included in target_days (2/2, not 2/1)');
        $this->assertSame(0, (int) $row['sick_no_cert']);
        $this->assertGreaterThan(0, (float) $row['avg_early_minutes'], 'Pemutihan VPS Down must NOT produce negative relative_early_minutes');
    }

    public function test_employee_detail_includes_field_duty_and_hides_excused_empty_clock_in_duplicates(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 12, 0, 0, 'Asia/Jakarta'));

        $emp = Employee::create([
            'company_id' => 1,
            'area_id' => $this->areaBc1->id,
            'shift_id' => $this->shiftPagi->id,
            'name' => 'Detail Parity Test',
            'position' => 'Teknisi',
            'join_date' => '2026-12-25',
        ]);

        // Date 1: Workday covered ONLY by completed FieldDuty (must appear as field_duty, NOT Alpha!)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-25', 'status' => 'work']);
        FieldDuty::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'date' => '2026-12-25',
            'destination_location' => 'Desa Sirnajaya',
            'purpose' => 'Perbaikan Backbone',
            'check_in_time' => '09:00:00',
            'check_out_time' => '16:00:00',
            'status' => 'completed',
        ]);

        // Date 2: Approved Permit with BOTH WorkSchedule=permit AND an attendance row (status='excused', clock_in=null)
        WorkSchedule::create(['company_id' => 1, 'employee_id' => $emp->id, 'shift_id' => $this->shiftPagi->id, 'date' => '2026-12-26', 'status' => 'permit', 'notes' => '[Izin Tidak Masuk] Urusan keluarga']);
        Attendance::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'date' => '2026-12-26',
            'clock_in' => null,
            'clock_out' => null,
            'status' => 'excused',
            'notes' => '[Izin Tidak Masuk] Urusan keluarga',
        ]);

        Auth::login($this->admin);
        $ctrl = new BestAttendanceController();
        $req = Request::create("/absen-terbaik/employee-detail/{$emp->id}", 'GET', ['month' => 12, 'year' => 2026]);
        $req->setUserResolver(fn() => $this->admin);

        $json = $ctrl->employeeDetail($req, $emp->id)->getData(true);
        $items = collect($json['attendances']);

        // Dec 25 must be a field_duty row, ZERO Alpha rows!
        $dec25Rows = $items->where('date', '2026-12-25')->values();
        $this->assertCount(1, $dec25Rows);
        $this->assertSame('field_duty', $dec25Rows[0]['record_type']);
        $this->assertTrue((bool) $dec25Rows[0]['is_dinas_luar']);
        $this->assertSame(0, $items->where('status', 'alpha')->count());

        // Dec 26 must appear ONCE as absence/permit, ZERO duplicate empty-clock_in attendance rows!
        $dec26Rows = $items->where('date', '2026-12-26')->values();
        $this->assertCount(1, $dec26Rows);
        $this->assertSame('absence', $dec26Rows[0]['record_type']);
        $this->assertSame('permit', $dec26Rows[0]['status']);
    }

    public function test_payroll_sync_clears_stale_early_leave_deduction_when_work_schedule_shift_makes_clock_out_on_time(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 13, 0, 0, 'Asia/Jakarta'));

        $empUser = User::create([
            'company_id' => 1,
            'name' => 'Rohendi CS',
            'email' => 'rohendi@vizbill.test',
            'role' => 'cs',
        ]);
        $emp = Employee::create([
            'company_id' => 1,
            'area_id' => $this->areaBc1->id,
            'shift_id' => $this->shiftMalam8->id,
            'name' => 'Rohendi CS',
            'email' => 'rohendi@vizbill.test',
            'position' => 'CS',
            'join_date' => '2026-12-18',
        ]);

        // Authoritative WorkSchedule updated to Shift 3 CS (23:00-07:00), while Attendance row still carries
        // old shift_id (23:00-08:00) and stale early_leave notes!
        WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'shift_id' => $this->shiftMalam7->id,
            'date' => '2026-12-18',
            'status' => 'work',
        ]);
        Attendance::create([
            'company_id' => 1,
            'employee_id' => $emp->id,
            'shift_id' => $this->shiftMalam8->id,
            'date' => '2026-12-18',
            'clock_in' => '22:55:00',
            'clock_out' => '07:05:49',
            'status' => 'present',
            'notes' => 'Pulang lebih awal (54 menit sebelum jam pulang)',
            'is_verified' => true,
        ]);

        // Existing stale ATT_EARLY deduction in payroll
        DB::table('deductions')->insert([
            'company_id' => 1,
            'user_id' => $empUser->id,
            'amount' => 10000,
            'type' => 'auto',
            'reference_id' => "ATT_EARLY_{$emp->id}_2026-12-18",
            'description' => 'Denda Pulang Awal (2026-12-18)',
            'deduction_date' => '2026-12-18',
            'status' => 'pending',
        ]);

        $period = AttendanceCalculatorService::getMonthPeriodDetails('2026-12');
        $recap = AttendanceCalculatorService::calculateMonthlyRecap(
            Employee::with('shift')->where('id', $emp->id)->get(),
            Attendance::with('shift')->where('employee_id', $emp->id)->get(),
            $period,
            null,
            WorkSchedule::where('employee_id', $emp->id)->get(),
            collect()
        )->first();

        $this->assertSame(0, (int) $recap['total_early_leave']);
        $this->assertSame(0, (int) $recap['total_missing_out']);
        $this->assertSame(0, (int) ($recap['penalties']['early_leave'] ?? 0));

        // Running syncMonthlyToPayroll must delete the stale ATT_EARLY deduction cleanly!
        AttendanceCalculatorService::syncMonthlyToPayroll('2026-12');
        $this->assertSame(0, DB::table('deductions')->where('reference_id', "ATT_EARLY_{$emp->id}_2026-12-18")->count());
    }
}
