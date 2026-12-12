<?php

namespace Tests\Feature;

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SpecialAttendanceController;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\AttendanceLeave;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\SpecialAttendance;
use App\Models\SpecialTeam;
use App\Models\SpecialTeamMember;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AttendanceShiftCheckoutTest extends TestCase
{
    private string $dummyPhoto = '';

    private function makeValidBase64Photo(): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(80, 80);
            $bg = imagecolorallocate($im, 30, 64, 175);
            imagefill($im, 0, 0, $bg);
            ob_start();
            imagejpeg($im, null, 90);
            $raw = ob_get_clean();
            imagedestroy($im);
            return 'data:image/jpeg;base64,' . base64_encode($raw);
        }

        // Fallback valid PNG > 500 bytes
        return 'data:image/jpeg;base64,' . base64_encode(str_repeat("\xFF\xD8\xFF\xE0", 200));
    }

    private function makeRequestAs(User $user, string $uri, string $method = 'POST', array $params = []): Request
    {
        Auth::login($user);
        $req = Request::create($uri, $method, $params);
        $req->setUserResolver(fn() => $user);
        return $req;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->dummyPhoto = $this->makeValidBase64Photo();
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
        Storage::fake('public');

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
            $t->string('address')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->integer('radius_meters')->default(200);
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

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('branch')->nullable();
            $t->string('iak_number')->nullable();
            $t->string('status')->default('active');
            $t->integer('area_id')->nullable();
            $t->integer('shift_id')->nullable();
            $t->text('allowed_attendance_areas')->nullable();
            $t->date('join_date')->nullable();
            $t->date('resign_date')->nullable();
            $t->integer('base_salary')->default(0);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->default('x');
            $t->string('role')->default('staff');
            $t->integer('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_on_duty')->default(false);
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

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('employee_id');
            $t->integer('work_schedule_id')->nullable();
            $t->integer('shift_id')->nullable();
            $t->integer('area_id')->nullable();
            $t->string('attendance_type')->default('wfo');
            $t->date('date');
            $t->string('clock_in')->nullable();
            $t->string('clock_out')->nullable();
            $t->string('photo_in')->nullable();
            $t->string('photo_out')->nullable();
            $t->decimal('lat_in', 10, 7)->nullable();
            $t->decimal('lng_in', 10, 7)->nullable();
            $t->decimal('lat_out', 10, 7)->nullable();
            $t->decimal('lng_out', 10, 7)->nullable();
            $t->integer('distance_in')->nullable();
            $t->integer('distance_out')->nullable();
            $t->string('status')->default('present');
            $t->integer('late_minutes')->default(0);
            $t->text('notes')->nullable();
            $t->string('duty_location')->nullable();
            $t->boolean('is_verified')->default(true);
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('special_teams', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('start_time')->default('08:30:00');
            $t->string('end_time')->default('18:00:00');
            $t->integer('tolerance_minutes')->default(15);
            $t->boolean('without_radius')->default(true);
            $t->decimal('late_deduction_amount', 12, 2)->default(25000);
            $t->decimal('no_out_deduction_amount', 12, 2)->default(25000);
            $t->decimal('alpha_deduction_amount', 12, 2)->default(35000);
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('special_team_members', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('special_team_id');
            $t->integer('employee_id');
            $t->string('role')->default('Anggota');
            $t->boolean('is_leader')->default(false);
            $t->timestamps();
        });

        Schema::create('special_attendances', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('special_team_id');
            $t->integer('employee_id');
            $t->date('date');
            $t->string('clock_in')->nullable();
            $t->string('clock_out')->nullable();
            $t->string('photo_in')->nullable();
            $t->string('photo_out')->nullable();
            $t->decimal('lat_in', 10, 7)->nullable();
            $t->decimal('lng_in', 10, 7)->nullable();
            $t->decimal('lat_out', 10, 7)->nullable();
            $t->decimal('lng_out', 10, 7)->nullable();
            $t->string('location_in')->nullable();
            $t->string('location_out')->nullable();
            $t->string('status')->default('present');
            $t->integer('late_minutes')->default(0);
            $t->integer('early_leave_minutes')->default(0);
            $t->text('notes')->nullable();
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('attendance_leaves', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('employee_id');
            $t->date('date');
            $t->string('type');
            $t->text('reason')->nullable();
            $t->string('attachment')->nullable();
            $t->decimal('penalty_amount', 12, 2)->nullable();
            $t->integer('recorded_by')->nullable();
            $t->integer('work_schedule_id')->nullable();
            $t->timestamps();
        });

        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('user_id');
            $t->string('reference_id')->nullable();
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->date('deduction_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->integer('user_id');
            $t->integer('month');
            $t->integer('year');
            $t->string('status')->default('draft');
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

        Setting::set('attendance_regular_require_photo', '0');
        Setting::set('attendance_regular_require_gps', '0');
        Setting::set('attendance_regular_strict_radius', '0');
        Setting::set('attendance_checkout_auto_lock', '1');
        Setting::set('attendance_checkout_deadline_mode', 'shift_relative');
        Setting::set('attendance_checkout_deadline_hours', '4');
        Setting::set('attendance_checkout_deadline_time', '18:30');
        Setting::set('attendance_checkout_min_work_hours', '4');
        Setting::set('attendance_checkout_early_tolerance', '15');
        Setting::set('attendance_special_deadline_time', '19:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::set('attendance_special_deadline_time', '23:30');
        Setting::set('attendance_checkout_deadline_time', '23:30');
        Setting::set('attendance_checkout_deadline_hours', '4');
        Setting::set('attendance_regular_require_photo', '1');
        Setting::set('attendance_regular_require_gps', '1');
        Setting::set('attendance_regular_strict_radius', '1');
        parent::tearDown();
    }

    public function test_morning_shift_checkout_follows_shift_end_plus_4_hours(): void
    {
        $shift = Shift::create(['name' => 'Shift 1-Teknisi', 'start_time' => '08:35', 'end_time' => '17:10', 'is_night_shift' => false]);
        $user = User::create(['name' => 'Andi Teknisi', 'email' => 'andi@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Andi Teknisi', 'email' => 'andi@test.local', 'shift_id' => $shift->id]);
        $controller = new AttendanceController();

        Carbon::setTestNow('2026-11-01 08:30:00');
        $controller->clockIn($this->makeRequestAs($user, '/attendances/clock-in', 'POST', ['employee_id' => $emp->id]));

        // Pukul 21:05 WIB (masih sebelum 17:10 + 4 jam = 21:10 WIB) -> Berhasil absen pulang!
        Carbon::setTestNow('2026-11-01 21:05:00');
        $controller->clockOut($this->makeRequestAs($user, '/attendances/clock-out', 'POST', ['employee_id' => $emp->id]));

        $att = Attendance::where('employee_id', $emp->id)->first();
        $this->assertEquals('21:05:00', $att->clock_out);
        $this->assertStringNotContainsString('Pulang lebih awal', (string) $att->notes);
    }

    public function test_shift_2_evening_until_2300_can_checkout_even_after_midnight_and_under_before_cron_mode(): void
    {
        // Bahkan jika mode 'before_cron' dengan cut-off 18:30, Shift 2-CS (15:00 - 23:00) otomatis diberi +4 jam (s/d 03:00 H+1)!
        Setting::set('attendance_checkout_deadline_mode', 'before_cron');
        Setting::set('attendance_checkout_deadline_time', '18:30');

        $shift2 = Shift::create(['name' => 'Shift 2-CS', 'start_time' => '15:00', 'end_time' => '23:00', 'is_night_shift' => false]);
        $user = User::create(['name' => 'Rina CS', 'email' => 'rina@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Rina CS', 'email' => 'rina@test.local', 'shift_id' => $shift2->id]);
        $controller = new AttendanceController();

        Carbon::setTestNow('2026-11-01 14:55:00');
        $controller->clockIn($this->makeRequestAs($user, '/attendances/clock-in', 'POST', ['employee_id' => $emp->id]));

        // Pukul 00:20 WIB dini hari esoknya (masih sebelum 03:00 WIB) -> Berhasil absen pulang tanpa denda pulang awal!
        Carbon::setTestNow('2026-11-02 00:20:00');
        $controller->clockOut($this->makeRequestAs($user, '/attendances/clock-out', 'POST', ['employee_id' => $emp->id]));

        $att = Attendance::where('employee_id', $emp->id)->where('date', '2026-11-01')->first();
        $this->assertNotNull($att);
        $this->assertEquals('00:20:00', $att->clock_out);
        $this->assertStringNotContainsString('Pulang lebih awal', (string) $att->notes);
    }

    public function test_cross_midnight_night_shift_not_auto_closed_at_2330_and_checks_out_next_morning(): void
    {
        $nightShift = Shift::create(['name' => 'Shift Malam', 'start_time' => '23:00', 'end_time' => '08:00', 'is_night_shift' => true]);
        $user = User::create(['name' => 'Budi NOC', 'email' => 'budi@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Budi NOC', 'email' => 'budi@test.local', 'shift_id' => $nightShift->id]);
        $controller = new AttendanceController();

        // Masuk jam 22:55 tanggal 01 Nov
        Carbon::setTestNow('2026-11-01 22:55:00');
        $controller->clockIn($this->makeRequestAs($user, '/attendances/clock-in', 'POST', ['employee_id' => $emp->id]));

        // Cron AutoEvaluate jalan pukul 23:30 WIB -> Shift Malam TIDAK boleh di-auto-close!
        Carbon::setTestNow('2026-11-01 23:30:00');
        Artisan::call('attendance:auto-evaluate');

        $attAfterCron = Attendance::where('employee_id', $emp->id)->first();
        $this->assertStringNotContainsString('Auto-Closed', (string) $attAfterCron->notes);
        $this->assertFalse(AttendanceCalculatorService::isMissingClockOut($attAfterCron, Carbon::now()));

        // Keesokan paginya tanggal 02 Nov pukul 08:05 WIB -> Berhasil absen pulang!
        Carbon::setTestNow('2026-11-02 08:05:00');
        $controller->clockOut($this->makeRequestAs($user, '/attendances/clock-out', 'POST', ['employee_id' => $emp->id]));

        $attAfterOut = Attendance::where('employee_id', $emp->id)->first();
        $this->assertEquals('2026-11-01', $attAfterOut->date->format('Y-m-d'));
        $this->assertEquals('08:05:00', $attAfterOut->clock_out);
        $this->assertStringNotContainsString('Pulang lebih awal', (string) $attAfterOut->notes);

        // Malamnya pukul 22:58 pada tanggal 02 Nov -> Bisa absen masuk lagi untuk Shift Malam tanggal 02 Nov!
        Carbon::setTestNow('2026-11-02 22:58:00');
        $controller->clockIn($this->makeRequestAs($user, '/attendances/clock-in', 'POST', ['employee_id' => $emp->id]));
        $this->assertEquals(2, Attendance::where('employee_id', $emp->id)->count());
    }

    public function test_cross_midnight_shift_late_arrival_after_midnight_and_locked_after_deadline(): void
    {
        $nightShift = Shift::create(['name' => 'Shift Malam', 'start_time' => '23:00', 'end_time' => '08:00', 'is_night_shift' => true]);
        $user = User::create(['name' => 'Dedi NOC', 'email' => 'dedi@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Dedi NOC', 'email' => 'dedi@test.local', 'shift_id' => $nightShift->id]);
        WorkSchedule::create(['employee_id' => $emp->id, 'date' => '2026-11-01', 'shift_id' => $nightShift->id, 'status' => 'work']);
        WorkSchedule::create(['employee_id' => $emp->id, 'date' => '2026-11-02', 'shift_id' => $nightShift->id, 'status' => 'work']);

        $controller = new AttendanceController();

        // Terlambat masuk pukul 00:20 WIB (02 Nov) untuk shift malam 01 Nov (23:00) -> tercatat pada 01 Nov, telat 80 menit!
        Carbon::setTestNow('2026-11-02 00:20:00');
        $controller->clockIn($this->makeRequestAs($user, '/attendances/clock-in', 'POST', ['employee_id' => $emp->id]));

        $att = Attendance::where('employee_id', $emp->id)->first();
        $this->assertEquals('2026-11-01', $att->date->format('Y-m-d'));
        $this->assertEquals('late', $att->status);
        $this->assertEquals(80, $att->late_minutes);

        // Coba pulang pukul 02:00 WIB (baru kerja 1 jam 40 menit < 4 jam) -> Ditolak!
        Carbon::setTestNow('2026-11-02 02:00:00');
        $controller->clockOut($this->makeRequestAs($user, '/attendances/clock-out', 'POST', ['employee_id' => $emp->id]));
        $this->assertNull($att->fresh()->clock_out);

        // Coba pulang pukul 12:15 WIB siang (melewati batas 08:00 + 4 jam = 12:00 WIB) -> Ditolak otomatis (Lupa Absen Pulang)!
        Carbon::setTestNow('2026-11-02 12:15:00');
        $controller->clockOut($this->makeRequestAs($user, '/attendances/clock-out', 'POST', ['employee_id' => $emp->id]));
        $this->assertNull($att->fresh()->clock_out);
        $this->assertTrue(AttendanceCalculatorService::isMissingClockOut($att->fresh(), Carbon::now()));
    }

    public function test_special_team_checkout_deadline_1900_and_not_penalized_while_working(): void
    {
        $team = SpecialTeam::create([
            'name' => 'GRUP TIM KHUSUS',
            'code' => 'TK-01',
            'start_time' => '08:30:00',
            'end_time' => '18:00:00',
            'tolerance_minutes' => 15,
        ]);
        $user = User::create(['name' => 'Eko Lapangan', 'email' => 'eko@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Eko Lapangan', 'email' => 'eko@test.local']);
        SpecialTeamMember::create(['special_team_id' => $team->id, 'employee_id' => $emp->id]);

        $specialCtrl = new SpecialAttendanceController();

        Carbon::setTestNow('2026-11-01 08:35:00');
        $specialCtrl->clockIn($this->makeRequestAs($user, '/absen-khusus/clock-in', 'POST', [
            'special_team_id' => $team->id,
            'employee_id' => $emp->id,
            'photo' => $this->dummyPhoto,
        ]));

        $sAtt = SpecialAttendance::first();
        $this->assertNotNull($sAtt);

        // Pukul 11:00 siang saat masih bekerja -> BUKAN Tanpa Absen Pulang!
        Carbon::setTestNow('2026-11-01 11:00:00');
        $this->assertFalse(AttendanceCalculatorService::isSpecialMissingClockOut($sAtt, $team, Carbon::now()));

        // Pukul 19:05 WIB (lewat batas 19:00 WIB) -> Ditolak & dihitung Tanpa Absen Pulang!
        Carbon::setTestNow('2026-11-01 19:05:00');
        $specialCtrl->clockOut($this->makeRequestAs($user, '/absen-khusus/clock-out', 'POST', [
            'special_team_id' => $team->id,
            'employee_id' => $emp->id,
            'photo' => $this->dummyPhoto,
        ]));

        $this->assertNull($sAtt->fresh()->clock_out);
        $this->assertTrue(AttendanceCalculatorService::isSpecialMissingClockOut($sAtt->fresh(), $team, Carbon::now()));
    }

    public function test_idor_blocks_regular_employee_from_clocking_in_or_out_for_another_employee(): void
    {
        $shift = Shift::create(['name' => 'Shift Pagi', 'start_time' => '08:00', 'end_time' => '17:00', 'is_night_shift' => false]);
        $userA = User::create(['name' => 'Staff A', 'email' => 'a@test.local', 'role' => 'staff']);
        $empA = Employee::create(['name' => 'Staff A', 'email' => 'a@test.local', 'shift_id' => $shift->id]);
        $empB = Employee::create(['name' => 'Staff B', 'email' => 'b@test.local', 'shift_id' => $shift->id]);

        $controller = new AttendanceController();
        Carbon::setTestNow('2026-11-03 08:00:00');

        $this->expectException(HttpException::class);
        try {
            $controller->clockIn($this->makeRequestAs($userA, '/attendances/clock-in', 'POST', ['employee_id' => $empB->id]));
        } finally {
            $this->assertEquals(0, Attendance::where('employee_id', $empB->id)->count());
        }
    }

    public function test_special_team_clock_in_rejects_duplicate_instead_of_overwriting(): void
    {
        $team = SpecialTeam::create([
            'name' => 'TIM SERBU',
            'code' => 'TS-01',
            'start_time' => '08:30:00',
            'end_time' => '18:00:00',
            'tolerance_minutes' => 15,
        ]);
        $user = User::create(['name' => 'Fajar Serbu', 'email' => 'fajar@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Fajar Serbu', 'email' => 'fajar@test.local']);
        SpecialTeamMember::create(['special_team_id' => $team->id, 'employee_id' => $emp->id]);

        $specialCtrl = new SpecialAttendanceController();

        Carbon::setTestNow('2026-11-03 08:25:00');
        $specialCtrl->clockIn($this->makeRequestAs($user, '/absen-khusus/clock-in', 'POST', [
            'special_team_id' => $team->id,
            'employee_id' => $emp->id,
            'photo' => $this->dummyPhoto,
        ]));

        // Percobaan absen masuk kedua pukul 09:30 -> harus ditolak dan TIDAK menimpa jam masuk 08:25!
        Carbon::setTestNow('2026-11-03 09:30:00');
        $specialCtrl->clockIn($this->makeRequestAs($user, '/absen-khusus/clock-in', 'POST', [
            'special_team_id' => $team->id,
            'employee_id' => $emp->id,
            'photo' => $this->dummyPhoto,
        ]));

        $att = SpecialAttendance::where('employee_id', $emp->id)->first();
        $this->assertEquals('08:25:00', $att->clock_in);
        $this->assertEquals('present', $att->status);
        $this->assertEquals(0, $att->late_minutes);
    }

    public function test_dinas_luar_is_not_double_counted_and_does_not_mask_alpha(): void
    {
        $shift = Shift::create(['name' => 'Shift Pagi', 'start_time' => '08:00', 'end_time' => '17:00']);
        $emp = Employee::create(['name' => 'Gina Teknisi', 'email' => 'gina@test.local', 'shift_id' => $shift->id]);

        // 4 hari kerja terjadwal (2, 3, 4, 5 Nov 2026 - Senin s/d Kamis)
        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'] as $d) {
            WorkSchedule::create(['employee_id' => $emp->id, 'date' => $d, 'shift_id' => $shift->id, 'status' => 'work']);
        }

        // Hadir 2 hari sebagai dinas_luar, ALPHA 2 hari (4 & 5 Nov)
        Attendance::create(['employee_id' => $emp->id, 'shift_id' => $shift->id, 'date' => '2026-11-02', 'clock_in' => '08:00:00', 'clock_out' => '17:00:00', 'status' => 'present', 'attendance_type' => 'dinas_luar']);
        Attendance::create(['employee_id' => $emp->id, 'shift_id' => $shift->id, 'date' => '2026-11-03', 'clock_in' => '08:00:00', 'clock_out' => '17:00:00', 'status' => 'present', 'attendance_type' => 'dinas_luar']);

        Carbon::setTestNow('2026-11-06 10:00:00');
        $period = AttendanceCalculatorService::getMonthPeriodDetails('2026-11');
        $recap = AttendanceCalculatorService::calculateMonthlyRecap(
            Employee::where('id', $emp->id)->get(),
            Attendance::where('employee_id', $emp->id)->get(),
            $period,
            null,
            WorkSchedule::where('employee_id', $emp->id)->get(),
            collect()
        );

        $row = $recap->first();
        $this->assertEquals(2, $row['total_present']);
        $this->assertEquals(2, $row['total_field_duty']);
        $this->assertEquals(2, $row['total_alpha']);
    }

    public function test_sync_monthly_to_payroll_does_not_charge_official_leave_as_permit_and_respects_custom_penalty(): void
    {
        $shift = Shift::create(['name' => 'Shift Pagi', 'start_time' => '08:00', 'end_time' => '17:00']);
        $user = User::create(['name' => 'Hadi Staff', 'email' => 'hadi@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Hadi Staff', 'email' => 'hadi@test.local', 'shift_id' => $shift->id]);

        // 1 hari kerja hadir, 1 hari permit (custom penalty Rp 15.000), 1 hari cuti resmi (leave = Rp 0)
        WorkSchedule::create(['employee_id' => $emp->id, 'date' => '2026-11-02', 'shift_id' => $shift->id, 'status' => 'work']);
        $wsPermit = WorkSchedule::create(['employee_id' => $emp->id, 'date' => '2026-11-03', 'shift_id' => null, 'status' => 'permit', 'notes' => '[Izin Tidak Masuk] Urusan keluarga']);
        $wsLeave = WorkSchedule::create(['employee_id' => $emp->id, 'date' => '2026-11-04', 'shift_id' => null, 'status' => 'leave', 'notes' => '[Cuti] Cuti tahunan']);

        Attendance::create(['employee_id' => $emp->id, 'shift_id' => $shift->id, 'date' => '2026-11-02', 'clock_in' => '08:00:00', 'clock_out' => '17:00:00', 'status' => 'present']);
        AttendanceLeave::create(['employee_id' => $emp->id, 'date' => '2026-11-03', 'type' => 'permit', 'reason' => 'Urusan keluarga', 'penalty_amount' => 15000, 'work_schedule_id' => $wsPermit->id]);
        AttendanceLeave::create(['employee_id' => $emp->id, 'date' => '2026-11-04', 'type' => 'leave', 'reason' => 'Cuti tahunan', 'penalty_amount' => 0, 'work_schedule_id' => $wsLeave->id]);

        Carbon::setTestNow('2026-11-05 10:00:00');
        AttendanceCalculatorService::syncMonthlyToPayroll('2026-11');

        $permitDeds = Deduction::where('user_id', $user->id)->where('reference_id', 'like', 'ATT_PERMIT_%')->get();
        $this->assertCount(1, $permitDeds);
        $this->assertEquals("ATT_PERMIT_{$emp->id}_2026-11-03", $permitDeds->first()->reference_id);
        $this->assertEquals(15000.0, (float) $permitDeds->first()->amount);
    }

    public function test_sync_monthly_to_payroll_creates_alpha_deductions_for_standard_non_roster_employees(): void
    {
        $shift = Shift::create(['name' => 'Shift Pagi', 'start_time' => '08:00', 'end_time' => '17:00']);
        $user = User::create(['name' => 'Indra Standar', 'email' => 'indra@test.local', 'role' => 'staff']);
        $emp = Employee::create(['name' => 'Indra Standar', 'email' => 'indra@test.local', 'shift_id' => $shift->id]);

        // Tanpa WorkSchedule: 2 Nov (Sen) hadir, 3 Nov (Sel) tidak hadir (Alpha), evaluasi 4 Nov pukul 10:00 WIB
        Attendance::create(['employee_id' => $emp->id, 'shift_id' => $shift->id, 'date' => '2026-11-02', 'clock_in' => '08:00:00', 'clock_out' => '17:00:00', 'status' => 'present']);

        Carbon::setTestNow('2026-11-04 10:00:00');
        AttendanceCalculatorService::syncMonthlyToPayroll('2026-11');

        $alphaDeds = Deduction::where('user_id', $user->id)->where('reference_id', 'like', 'ATT_ALPHA_%')->get();
        $this->assertCount(1, $alphaDeds);
        $this->assertEquals("ATT_ALPHA_{$emp->id}_2026-11-03", $alphaDeds->first()->reference_id);
    }

    public function test_shift_controller_blocks_unauthorized_mutations(): void
    {
        $regularUser = User::create(['name' => 'Staff Biasa', 'email' => 'staff@test.local', 'role' => 'staff']);
        $ctrl = new ShiftController();

        $this->expectException(HttpException::class);
        $ctrl->store($this->makeRequestAs($regularUser, '/shifts', 'POST', [
            'name' => 'Shift Hack',
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]));
    }
}

