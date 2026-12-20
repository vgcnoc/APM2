<?php

namespace Tests\Feature;

use App\Http\Controllers\DataMaskingController;
use App\Http\Controllers\SettingController;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MultiCompanySettingsIsolationTest extends TestCase
{
    private Company $holding;
    private Company $boinet;
    private Company $compactMitra;
    private User $superAdmin;
    private User $boinetAdmin;
    private User $compactAdmin;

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
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('status')->default('active');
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
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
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

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('billing_type')->default('prabayar');
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->timestamps();
        });

        Cache::flush();
        Setting::clearCache();

        $this->holding = Company::create([
            'name' => 'VIRUZS Holding',
            'code' => 'PST',
            'brand_name' => 'VIRUZS',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->boinet = Company::create([
            'name' => 'BOINET',
            'code' => 'BOI',
            'brand_name' => 'BOINET',
            'is_holding' => false,
            'allowed_modules' => ['customers', 'billing', 'payroll', 'attendance'],
            'status' => 'active',
        ]);

        $this->compactMitra = Company::create([
            'name' => 'Mitra Tanpa Payroll',
            'code' => 'MTP',
            'is_holding' => false,
            'allowed_modules' => ['customers', 'billing'],
            'status' => 'active',
        ]);

        $this->superAdmin = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Admin',
            'email' => 'super@viruzs.net',
            'password' => bcrypt('secret'),
            'role' => 'superadmin',
        ]);

        $this->boinetAdmin = User::create([
            'company_id' => $this->boinet->id,
            'name' => 'Admin Boinet',
            'email' => 'admin@boinet.id',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);

        $this->compactAdmin = User::create([
            'company_id' => $this->compactMitra->id,
            'name' => 'Admin Compact',
            'email' => 'admin@compact.id',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);

        // Set Holding secrets & config
        Setting::set('flip_disbursement_enabled', '1');
        Setting::set('flip_secret_key', 'HOLDING_FLIP_SECRET_123');
        Setting::set('pg_provider', 'midtrans');
        Setting::set('pg_api_key', 'HOLDING_MIDTRANS_SECRET');
        Setting::set('payroll_payment_date', '13');
        Setting::set('attendance_late_amount', '10000');
    }

    public function test_super_admin_switched_to_boinet_can_access_all_settings_without_403_and_secrets_are_isolated(): void
    {
        Auth::login($this->superAdmin);
        session(['active_company_id' => $this->boinet->id]);

        $controller = app(SettingController::class);

        // Payroll page renders cleanly & does NOT expose Holding secret keys
        $payrollResp = $controller->payroll();
        $this->assertSame('Settings/Payroll', $this->extractInertiaComponent($payrollResp));
        $payrollProps = $this->extractInertiaProps($payrollResp);
        $this->assertSame('', $payrollProps['flip_secret_key']);
        $this->assertFalse($payrollProps['flip_disbursement_enabled']);
        $this->assertSame('13', (string) $payrollProps['payroll_payment_date']);

        // Billing page renders cleanly & does NOT expose Holding PG key
        $billingResp = $controller->billing();
        $this->assertSame('Settings/Billing', $this->extractInertiaComponent($billingResp));
        $billingProps = $this->extractInertiaProps($billingResp);
        $this->assertSame('none', $billingProps['pg_provider']);
        $this->assertSame('', $billingProps['pg_api_key']);

        // Attendance page renders cleanly
        $attendanceResp = $controller->attendance();
        $this->assertSame('Settings/Attendance', $this->extractInertiaComponent($attendanceResp));

        // Data masking page no longer throws 403 for Super Admin switched to BOINET
        $maskingController = app(DataMaskingController::class);
        $maskingResp = $maskingController->index();
        $this->assertSame('Settings/DataMasking', $this->extractInertiaComponent($maskingResp));
    }

    public function test_updating_payroll_billing_attendance_while_on_boinet_saves_to_company_settings_without_touching_holding(): void
    {
        Auth::login($this->boinetAdmin);
        session()->forget('active_company_id');

        $controller = app(SettingController::class);

        $reqPayroll = Request::create('/settings/payroll', 'POST', [
            'payroll_cutoff_date' => 25,
            'payroll_payment_date' => 28,
            'payroll_components' => ['insentif'],
            'payroll_note' => 'Catatan Boinet',
            'payroll_incentive_mode' => 'Bulanan (sekali sebulan)',
            'active_disbursement_provider' => 'flip',
            'flip_disbursement_enabled' => true,
            'flip_secret_key' => 'BOINET_FLIP_KEY',
        ]);
        $controller->updatePayroll($reqPayroll);

        $this->assertSame('28', (string) Setting::forCompany($this->boinet->id, 'payroll_payment_date'));
        $this->assertSame('BOINET_FLIP_KEY', (string) Setting::ownForCompany($this->boinet->id, 'flip_secret_key'));
        // Holding stays untouched
        $this->assertSame('13', (string) Setting::get('payroll_payment_date'));
        $this->assertSame('HOLDING_FLIP_SECRET_123', (string) Setting::get('flip_secret_key'));

        $reqAttendance = Request::create('/settings/attendance', 'POST', [
            'attendance_late_enabled' => true,
            'attendance_late_amount' => 25000,
            'attendance_late_mode' => 'Per Kejadian',
            'attendance_late_tolerance' => 5,
            'attendance_missing_out_enabled' => true,
            'attendance_missing_out_amount' => 10000,
            'attendance_early_leave_enabled' => true,
            'attendance_early_leave_amount' => 10000,
            'attendance_early_leave_tolerance' => 0,
            'attendance_sick_no_cert_enabled' => true,
            'attendance_sick_no_cert_amount' => 20000,
            'attendance_permit_enabled' => true,
            'attendance_permit_amount' => 25000,
            'attendance_alpha_enabled' => true,
            'attendance_alpha_amount' => 35000,
            'attendance_cron_enabled' => true,
            'attendance_cron_hour' => 23,
            'attendance_cron_minute' => 30,
        ]);
        $controller->updateAttendance($reqAttendance);

        $this->assertSame('25000', (string) Setting::forCompany($this->boinet->id, 'attendance_late_amount'));
        $this->assertSame('10000', (string) Setting::get('attendance_late_amount'));

        $reqBilling = Request::create('/settings/billing', 'POST', [
            'billing_cycle' => 'calendar',
            'billing_type' => 'pascabayar',
            'invoice_issue_date' => 5,
            'isolate_days' => 5,
            'isolate_day' => 20,
            'isolate_time' => '10:30',
            'pg_provider' => 'tripay',
            'pg_api_key' => 'BOINET_TRIPAY_KEY',
        ]);
        $controller->updateBilling($reqBilling);

        $this->assertSame('calendar', (string) Setting::forCompany($this->boinet->id, 'billing_cycle'));
        $this->assertSame('BOINET_TRIPAY_KEY', (string) Setting::ownForCompany($this->boinet->id, 'pg_api_key'));
        $this->assertSame('custom', $this->boinet->fresh()->getPgMode());
        $this->assertSame('HOLDING_MIDTRANS_SECRET', (string) Setting::get('pg_api_key'));
    }

    public function test_mitra_without_payroll_module_is_blocked_from_payroll_settings(): void
    {
        Auth::login($this->compactAdmin);
        session()->forget('active_company_id');

        $controller = app(SettingController::class);

        $this->expectException(HttpException::class);
        $controller->payroll();
    }

    private function extractInertiaComponent($response): ?string
    {
        $ref = new \ReflectionClass($response);
        $prop = $ref->getProperty('component');
        $prop->setAccessible(true);
        return $prop->getValue($response);
    }

    private function extractInertiaProps($response): array
    {
        $ref = new \ReflectionClass($response);
        $prop = $ref->getProperty('props');
        $prop->setAccessible(true);
        return $prop->getValue($response);
    }
}
