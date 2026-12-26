<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Attendance;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\FieldDuty;
use App\Models\Shift;
use App\Models\SpecialAttendance;
use App\Models\SpecialTeam;
use App\Models\SpecialTeamMember;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class FieldDutySpecialAndRegularSyncTest extends TestCase
{
    private User $admin;
    private Employee $specialEmp;
    private Employee $regularEmp;
    private SpecialTeam $specialTeam;
    private Shift $regularShift;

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
        Storage::fake('public');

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
            $t->string('photo_in')->nullable();
            $t->string('photo_out')->nullable();
            $t->decimal('lat_in', 11, 8)->nullable();
            $t->decimal('lng_in', 11, 8)->nullable();
            $t->decimal('lat_out', 11, 8)->nullable();
            $t->decimal('lng_out', 11, 8)->nullable();
            $t->string('duty_location')->nullable();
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
            $t->string('start_time')->default('08:30:00');
            $t->string('end_time')->default('18:00:00');
            $t->integer('tolerance_minutes')->default(15);
            $t->boolean('without_radius')->default(true);
            $t->decimal('late_deduction_amount', 15, 2)->default(25000);
            $t->decimal('no_out_deduction_amount', 15, 2)->default(25000);
            $t->decimal('alpha_deduction_amount', 15, 2)->default(35000);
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
            $t->string('photo_in')->nullable();
            $t->string('photo_out')->nullable();
            $t->decimal('lat_in', 11, 8)->nullable();
            $t->decimal('lng_in', 11, 8)->nullable();
            $t->decimal('lat_out', 11, 8)->nullable();
            $t->decimal('lng_out', 11, 8)->nullable();
            $t->string('location_in')->nullable();
            $t->string('location_out')->nullable();
            $t->string('status')->default('present');
            $t->integer('late_minutes')->default(0);
            $t->integer('early_leave_minutes')->default(0);
            $t->text('notes')->nullable();
            $t->boolean('is_synced_to_payroll')->default(false);
            $t->timestamps();
        });

        Schema::create('field_duties', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('created_by_user_id')->nullable();
            $t->date('date');
            $t->string('duty_type')->default('reguler');
            $t->string('destination_location')->nullable();
            $t->string('purpose')->nullable();
            $t->string('attendance_mode')->default('replace_out');
            $t->string('check_in_time')->nullable();
            $t->string('check_out_time')->nullable();
            $t->string('check_in_photo')->nullable();
            $t->string('check_out_photo')->nullable();
            $t->decimal('lat_in', 11, 8)->nullable();
            $t->decimal('lng_in', 11, 8)->nullable();
            $t->decimal('lat_out', 11, 8)->nullable();
            $t->decimal('lng_out', 11, 8)->nullable();
            $t->string('location_name_in')->nullable();
            $t->string('location_name_out')->nullable();
            $t->string('status')->default('active');
            $t->string('approval_status')->default('auto');
            $t->unsignedBigInteger('approved_by_user_id')->nullable();
            $t->decimal('duty_allowance_amount', 15, 2)->default(0);
            $t->boolean('is_allowance_synced')->default(false);
            $t->boolean('is_regular_attendance_synced')->default(false);
            $t->text('notes')->nullable();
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
            ['key' => 'duty_replace_regular_in', 'value' => '1'],
            ['key' => 'duty_replace_regular_out', 'value' => '1'],
            ['key' => 'duty_allowance_enabled', 'value' => '0'],
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->specialTeam = SpecialTeam::create([
            'company_id' => 1,
            'name' => 'GRUP TIM KHUSUS',
            'code' => 'TK-01',
            'start_time' => '08:30:00',
            'end_time' => '18:00:00',
            'is_active' => true,
        ]);

        $this->regularShift = Shift::create([
            'company_id' => 1,
            'name' => 'Shift 1-Teknisi',
            'start_time' => '08:35',
            'end_time' => '17:10',
            'is_active' => true,
        ]);

        $this->specialEmp = Employee::create([
            'company_id' => 1,
            'name' => 'Aep Tim Khusus',
            'email' => 'aep@test.local',
            'position' => 'Koordinator Wilayah',
            'status' => 'active',
        ]);
        SpecialTeamMember::create([
            'special_team_id' => $this->specialTeam->id,
            'employee_id' => $this->specialEmp->id,
        ]);

        $this->regularEmp = Employee::create([
            'company_id' => 1,
            'shift_id' => $this->regularShift->id,
            'name' => 'Saepul Reguler',
            'email' => 'saepul@test.local',
            'position' => 'Teknisi',
            'status' => 'active',
        ]);
    }

    private function makeValidBase64Png(): string
    {
        $im = imagecreatetruecolor(120, 120);
        for ($i = 0; $i < 40; $i++) {
            $color = imagecolorallocate($im, ($i * 19) % 255, ($i * 37) % 255, ($i * 53) % 255);
            imageline($im, $i * 3, 0, 120 - $i * 2, 120, $color);
        }
        ob_start();
        imagepng($im);
        $bin = ob_get_clean();
        imagedestroy($im);
        return 'data:image/png;base64,' . base64_encode($bin);
    }

    public function test_special_team_field_duty_checkout_syncs_to_special_attendance_without_orphan_regular_row(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        $date = '2026-12-25';
        $sp = SpecialAttendance::create([
            'company_id' => 1,
            'special_team_id' => $this->specialTeam->id,
            'employee_id' => $this->specialEmp->id,
            'date' => $date,
            'clock_in' => '08:10:49',
            'clock_out' => null,
            'status' => 'present',
        ]);

        Deduction::create([
            'company_id' => 1,
            'user_id' => 1,
            'amount' => 25000,
            'type' => 'auto',
            'reference_id' => "SPECIAL_DED_NO_OUT_{$this->specialTeam->id}_{$this->specialEmp->id}_{$date}",
            'deduction_date' => $date,
            'status' => 'pending',
        ]);

        $duty = FieldDuty::create([
            'company_id' => 1,
            'employee_id' => $this->specialEmp->id,
            'date' => $date,
            'destination_location' => 'Cimanggu',
            'purpose' => 'Survey',
            'attendance_mode' => 'replace_out',
            'check_in_time' => '18:29:09',
            'status' => 'active',
            'approval_status' => 'auto',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 25, 18, 29, 27, 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->post('/absen-tugas-luar/' . $duty->id . '/check-out', [
                'photo' => $this->makeValidBase64Png(),
                'location_name' => 'Cimanggu',
            ])
            ->assertRedirect();

        $sp->refresh();
        $this->assertSame('18:29:27', $sp->clock_out);
        $this->assertSame(0, Attendance::where('employee_id', $this->specialEmp->id)->whereDate('date', $date)->count());
        $this->assertSame(0, Deduction::where('status', 'pending')->count());

        Carbon::setTestNow();
    }

    public function test_regular_replace_out_preserves_wfo_type_and_late_status(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        $date = '2026-12-25';
        $ws = WorkSchedule::create([
            'company_id' => 1,
            'employee_id' => $this->regularEmp->id,
            'shift_id' => $this->regularShift->id,
            'date' => $date,
            'status' => 'work',
        ]);

        $att = Attendance::create([
            'company_id' => 1,
            'employee_id' => $this->regularEmp->id,
            'work_schedule_id' => $ws->id,
            'shift_id' => $this->regularShift->id,
            'attendance_type' => 'wfo',
            'date' => $date,
            'clock_in' => '09:00:00',
            'clock_out' => null,
            'status' => 'late',
            'late_minutes' => 25,
        ]);

        $duty = FieldDuty::create([
            'company_id' => 1,
            'employee_id' => $this->regularEmp->id,
            'date' => $date,
            'destination_location' => 'Tarisi',
            'purpose' => 'Gangguan',
            'attendance_mode' => 'replace_out',
            'check_in_time' => '20:30:00',
            'status' => 'active',
            'approval_status' => 'auto',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 25, 22, 42, 58, 'Asia/Jakarta'));

        $this->actingAs($this->admin)
            ->post('/absen-tugas-luar/' . $duty->id . '/check-out', [
                'photo' => $this->makeValidBase64Png(),
                'location_name' => 'Tarisi',
            ])
            ->assertRedirect();

        $att->refresh();
        $this->assertSame('wfo', $att->attendance_type);
        $this->assertSame('late', $att->status);
        $this->assertSame(25, (int) $att->late_minutes);
        $this->assertSame('22:42:58', $att->clock_out);

        Carbon::setTestNow();
    }
}
