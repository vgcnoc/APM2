<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\User;
use App\Services\BillingIsolationSchedule;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerActivationCustomScheduleTest extends TestCase
{
    private Area $area;
    private InternetPackage $package;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Jakarta'));

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('session.driver', 'array');
        Config::set('cache.default', 'array');
        Config::set('radius.enabled', false);
        DB::purge('sqlite');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->createSchema();
        $this->seedFixtures();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createSchema(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('status')->default('active');
            $t->text('allowed_modules')->nullable();
            $t->text('enabled_features')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('booking_fee', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(150000);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('access_mode')->default('pppoe');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->string('customer_code')->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->decimal('base_amount', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->decimal('tax_ppn', 8, 2)->default(0);
            $t->decimal('tax_bhp', 8, 2)->default(0);
            $t->decimal('tax_uso', 8, 2)->default(0);
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->integer('billing_day')->nullable();
            $t->string('prorata_formula', 32)->nullable();
            $t->string('isolate_mode', 20)->nullable();
            $t->unsignedTinyInteger('isolate_days')->nullable();
            $t->unsignedTinyInteger('isolate_day')->nullable();
            $t->string('isolate_time', 5)->nullable();
            $t->string('service_status')->default('berbayar');
            $t->string('status')->default('installing');
            $t->boolean('is_audited')->default(true);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('psb_payment_status')->nullable();
            $t->string('psb_payment_method')->nullable();
            $t->text('psb_notes')->nullable();
            $t->timestamp('psb_paid_at')->nullable();
            $t->unsignedBigInteger('psb_received_by')->nullable();
            $t->unsignedBigInteger('psb_income_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('master_fees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('amount', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('due_date')->nullable();
            $t->date('issued_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->string('status')->default('active');
            $t->integer('port_number')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('vlan_mode')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('access_mode')->default('PPPOE');
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('ip_login')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
        });

        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->string('type')->default('installation');
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamp('incentive_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable();
            $t->string('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('pgk_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('pgs_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('verified');
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS',
            'code' => 'VRS',
            'is_holding' => true,
            'status' => 'active',
        ]);

        // Disable feature_ftth_required & feature_psb_survey_required so test activates cleanly without physical ODP setup
        DB::table('company_settings')->insert([
            ['company_id' => 1, 'key' => 'feature_ftth_required', 'value' => '0'],
            ['company_id' => 1, 'key' => 'feature_psb_survey_required', 'value' => '0'],
        ]);

        // Company global defaults: calendar, issue_date=1, fixed_date=12 at 23:59, prorata_formula=exact_days
        DB::table('settings')->insert([
            ['company_id' => 1, 'key' => 'billing_cycle', 'value' => 'calendar'],
            ['company_id' => 1, 'key' => 'billing_type', 'value' => 'pascabayar'],
            ['company_id' => 1, 'key' => 'invoice_issue_date', 'value' => '1'],
            ['company_id' => 1, 'key' => 'isolate_mode', 'value' => 'fixed_date'],
            ['company_id' => 1, 'key' => 'isolate_day', 'value' => '12'],
            ['company_id' => 1, 'key' => 'isolate_days', 'value' => '3'],
            ['company_id' => 1, 'key' => 'isolate_time', 'value' => '23:59'],
            ['company_id' => 1, 'key' => 'prorata_formula', 'value' => 'exact_days'],
            ['company_id' => 1, 'key' => 'tax_ppn', 'value' => '0'],
        ]);

        $this->area = Area::create(['company_id' => 1, 'name' => 'Sirnajaya']);
        $this->package = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Paket 300Rb',
            'price' => 300000,
            'installation_fee' => 0,
            'access_mode' => 'pppoe',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        DB::table('roles')->insert(['id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert([
            'role_id' => 1,
            'model_type' => User::class,
            'model_id' => $this->admin->id,
        ]);
    }

    public function test_activation_applies_per_customer_prorata_cycle_and_isolation_schedule_without_clobbering(): void
    {
        $this->actingAs($this->admin);
        $this->withoutExceptionHandling();

        // Pelanggan 1: Pascabayar + custom_date tgl 15 + fixed_30 prorata + H+5 jam 18:30 WIB
        $custDueDays = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-SCH-01',
            'name' => 'Pelanggan H+5 Custom 15',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 300000,
            'installation_fee' => 0,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-05',
        ]);

        $res1 = $this->post("/customers/{$custDueDays->id}/activate", [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'pascabayar',
            'billing_cycle' => 'custom_date',
            'billing_day' => 15,
            'is_prorata' => true,
            'prorata_formula' => 'fixed_30',
            'isolate_mode' => 'due_days',
            'isolate_days' => 5,
            'isolate_time' => '18:30',
            'enable_tax' => false,
            'tax_ppn' => 0,
            'psb_payment_status' => 'free',
        ]);
        $res1->assertRedirect();

        $custDueDays->refresh();
        $this->assertSame('custom_date', $custDueDays->billing_cycle);
        $this->assertSame(15, $custDueDays->billing_day);
        $this->assertSame('fixed_30', $custDueDays->prorata_formula);
        $this->assertSame('due_days', $custDueDays->isolate_mode);
        $this->assertSame(5, $custDueDays->isolate_days);
        $this->assertNull($custDueDays->isolate_day);
        $this->assertSame('18:30', $custDueDays->isolate_time);

        $inv1 = Invoice::where('customer_id', $custDueDays->id)->firstOrFail();
        // Aktivasi 5 Des, next cut-off tgl 15 Des -> 10 hari aktif; fixed_30 => round(300000 / 30 * 10) = 100000
        $this->assertSame(100000.0, (float) $inv1->amount);
        $this->assertSame('2026-12-15', $inv1->issued_date->format('Y-m-d'));
        // H+5 dari 15 Des = 20 Des 18:30 WIB
        $this->assertSame('2026-12-20', Carbon::parse($inv1->due_date)->format('Y-m-d'));
        $this->assertSame('2026-12-20 18:30', Carbon::parse($inv1->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // Pelanggan 2: Prabayar + Tanggal Tetap Tgl 20 jam 21:00 WIB
        $custFixedDate = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-SCH-02',
            'name' => 'Pelanggan Fixed Date 20',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 300000,
            'installation_fee' => 0,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-05',
        ]);

        $this->post("/customers/{$custFixedDate->id}/activate", [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'billing_cycle' => 'calendar',
            'isolate_mode' => 'fixed_date',
            'isolate_day' => 20,
            'isolate_time' => '21:00',
            'enable_tax' => false,
            'tax_ppn' => 0,
            'psb_payment_status' => 'free',
        ])->assertRedirect();

        $custFixedDate->refresh();
        $inv2 = Invoice::where('customer_id', $custFixedDate->id)->firstOrFail();
        $this->assertSame('2026-12-05', $inv2->issued_date->format('Y-m-d'));
        $this->assertSame('2026-12-20', Carbon::parse($inv2->due_date)->format('Y-m-d'));
        $this->assertSame('2026-12-20 21:00', Carbon::parse($inv2->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // Pelanggan 3: Ikuti Default Perusahaan (fixed_date=12 jam 23:59)
        $custDefault = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-SCH-03',
            'name' => 'Pelanggan Default',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 300000,
            'installation_fee' => 0,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-05',
        ]);

        $this->post("/customers/{$custDefault->id}/activate", [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'billing_cycle' => 'default',
            'isolate_mode' => 'default',
            'enable_tax' => false,
            'tax_ppn' => 0,
            'psb_payment_status' => 'free',
        ])->assertRedirect();

        $inv3 = Invoice::where('customer_id', $custDefault->id)->firstOrFail();
        $this->assertSame('2026-12-12 23:59', Carbon::parse($inv3->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // Refresh global outstanding ketika pengaturan perusahaan berubah ke Tgl 25 jam 09:00 ->
        // Pelanggan Default ikut berubah, Pelanggan 1 & 2 custom TETAP terjaga!
        \App\Models\Setting::setForCompany(1, 'isolate_day', '25');
        \App\Models\Setting::setForCompany(1, 'isolate_time', '09:00');

        app(BillingIsolationSchedule::class)->refreshOutstanding(1);

        $this->assertSame('2026-12-20 18:30', Carbon::parse($inv1->fresh()->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-20 21:00', Carbon::parse($inv2->fresh()->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-25 09:00', Carbon::parse($inv3->fresh()->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // Edit Aktivasi mengubah jadwal Pelanggan 1 menjadi fixed_date Tgl 28 jam 15:00 WIB -> invoice belum lunas langsung ter-update
        $this->post("/customers/{$custDueDays->id}/update-activation", [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'pascabayar',
            'billing_cycle' => 'custom_date',
            'billing_day' => 15,
            'prorata_formula' => 'exact_days',
            'isolate_mode' => 'fixed_date',
            'isolate_day' => 28,
            'isolate_time' => '15:00',
        ])->assertRedirect();

        $custDueDays->refresh();
        $this->assertSame('fixed_date', $custDueDays->isolate_mode);
        $this->assertSame(28, $custDueDays->isolate_day);
        $this->assertNull($custDueDays->isolate_days);
        $this->assertSame('15:00', $custDueDays->isolate_time);
        $this->assertSame('2026-12-28 15:00', Carbon::parse($inv1->fresh()->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // Pemanggil lain (mis. Show.vue) yang tidak mengirim isolate_mode TIDAK menghapus setelan custom pelanggan
        $this->post("/customers/{$custDueDays->id}/update-activation", [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'pascabayar',
            'billing_cycle' => 'custom_date',
            'billing_day' => 15,
        ])->assertRedirect();

        $custDueDays->refresh();
        $this->assertSame('fixed_date', $custDueDays->isolate_mode);
        $this->assertSame(28, $custDueDays->isolate_day);
        $this->assertSame('15:00', $custDueDays->isolate_time);
    }

    public function test_prabayar_kalender_serentak_disallows_due_days_and_supports_prorata_first_month(): void
    {
        $this->actingAs($this->admin);
        $this->withoutExceptionHandling();

        // Set default perusahaan sementara ke due_days (H+3) agar menguji proteksi fallback Prabayar + Kalender Serentak
        \App\Models\Setting::setForCompany(1, 'isolate_mode', 'due_days');
        \App\Models\Setting::setForCompany(1, 'isolate_days', '3');
        \App\Models\Setting::setForCompany(1, 'isolate_day', '15');

        // 1. Prabayar + Kalender Serentak + is_prorata = true (fixed_30) meskipun request mengirim due_days
        $custProrata = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-PRA-PRO-01',
            'name' => 'Prabayar Prorata Kalender',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 300000,
            'installation_fee' => 0,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-16',
        ]);

        $this->post("/customers/{$custProrata->id}/activate", [
            'activation_date' => '2026-12-16',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'billing_cycle' => 'calendar',
            'is_prorata' => true,
            'prorata_formula' => 'fixed_30',
            'isolate_mode' => 'due_days',
            'isolate_days' => 5,
            'isolate_time' => '20:00',
            'enable_tax' => false,
            'tax_ppn' => 0,
            'psb_payment_status' => 'free',
        ])->assertRedirect();

        $custProrata->refresh();
        $this->assertSame('prabayar', $custProrata->billing_type);
        $this->assertSame('calendar', $custProrata->billing_cycle);
        $this->assertSame('fixed_30', $custProrata->prorata_formula);
        // H+Hari (due_days) wajib dipaksa menjadi fixed_date pada Prabayar + Kalender Serentak
        $this->assertSame('fixed_date', $custProrata->isolate_mode);
        $this->assertNull($custProrata->isolate_days);
        $this->assertSame(15, $custProrata->isolate_day);

        $invProrata = Invoice::where('customer_id', $custProrata->id)->firstOrFail();
        // Aktivasi 16 Des -> siklus berikutnya 1 Jan (16 hari aktif); fixed_30 => round(300000 / 30 * 16) = 160000
        $this->assertTrue((bool) $invProrata->is_prorata);
        $this->assertSame('prorata', $invProrata->billing_type);
        $this->assertSame(160000.0, (float) $invProrata->amount);
        // Prabayar tetap terbit saat aktivasi dan isolir mengikuti fixed_date (15 Jan karena tgl 15 < 16 Des)
        $this->assertSame('2026-12-16', $invProrata->issued_date->format('Y-m-d'));
        $this->assertSame('2027-01-15 20:00', Carbon::parse($invProrata->isolation_at)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));

        // 2. Prabayar + Kalender Serentak + is_prorata = false (bayar penuh 1 bulan) & isolate_mode = 'default' -> tidak mewarisi due_days
        $custFull = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-PRA-FULL-02',
            'name' => 'Prabayar Penuh Kalender',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 300000,
            'installation_fee' => 0,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-16',
        ]);

        $this->post("/customers/{$custFull->id}/activate", [
            'activation_date' => '2026-12-16',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'billing_cycle' => 'calendar',
            'is_prorata' => false,
            'isolate_mode' => 'default',
            'enable_tax' => false,
            'tax_ppn' => 0,
            'psb_payment_status' => 'free',
        ])->assertRedirect();

        $custFull->refresh();
        $this->assertSame('fixed_date', $custFull->isolate_mode);
        $this->assertSame(15, $custFull->isolate_day);

        $invFull = Invoice::where('customer_id', $custFull->id)->firstOrFail();
        $this->assertFalse((bool) $invFull->is_prorata);
        $this->assertSame('prabayar', $invFull->billing_type);
        $this->assertSame(300000.0, (float) $invFull->amount);

        // 3. Edit Aktivasi yang mempertahankan prorata_formula namun beralih ke Prabayar + Kalender -> H+Hari otomatis dinormalkan ke fixed_date
        $this->post("/customers/{$custProrata->id}/update-activation", [
            'activation_date' => '2026-12-16',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'billing_cycle' => 'calendar',
            'prorata_formula' => 'mid_month',
            'isolate_mode' => 'due_days',
            'isolate_days' => 4,
            'isolate_day' => 22,
            'isolate_time' => '17:00',
        ])->assertRedirect();

        $custProrata->refresh();
        $this->assertSame('mid_month', $custProrata->prorata_formula);
        $this->assertSame('fixed_date', $custProrata->isolate_mode);
        $this->assertSame(22, $custProrata->isolate_day);
        $this->assertNull($custProrata->isolate_days);
        $this->assertSame('17:00', $custProrata->isolate_time);
    }
}
