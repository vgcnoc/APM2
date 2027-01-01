<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\SmartInvoiceIssuanceService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SmartInvoiceIssuanceTest extends TestCase
{
    private User $admin;
    private InternetPackage $pkg;
    private Area $areaBc1;
    private Area $areaBc2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'app.timezone' => 'Asia/Jakarta',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::create(2027, 1, 1, 16, 30, 0, 'Asia/Jakarta'));

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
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
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('user_areas', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('area_id');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('is_reseller')->default(false);
            $t->decimal('custom_price', 12, 2)->nullable();
            $t->decimal('tax_ppn', 5, 2)->nullable();
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->integer('billing_day')->nullable();
            $t->string('isolate_mode')->nullable();
            $t->integer('isolate_days')->nullable();
            $t->integer('isolate_day')->nullable();
            $t->string('isolate_time')->nullable();
            $t->dateTime('billing_isolated_at')->nullable();
            $t->dateTime('billing_manual_active_at')->nullable();
            $t->boolean('billing_isolation_pending')->default(false);
            $t->string('prorata_formula')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
        });
        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->timestamps();
        });
        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
        });
        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->string('status')->default('pending');
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->default(1);
            $t->integer('period_year')->default(2027);
            $t->unsignedBigInteger('amount')->default(0);
            $t->unsignedBigInteger('original_amount')->nullable();
            $t->unsignedBigInteger('discount_amount')->default(0);
            $t->string('discount_reason', 255)->nullable();
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable();
            $t->string('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'PT VIRUZS', 'created_at' => now(), 'updated_at' => now()]);
        Setting::clearCache();
        Setting::insert([
            ['company_id' => 1, 'key' => 'billing_cycle', 'value' => 'calendar', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => 1, 'key' => 'billing_type', 'value' => 'pascabayar', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => 1, 'key' => 'invoice_issue_date', 'value' => '1', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => 1, 'key' => 'tax_ppn', 'value' => '11', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => 1, 'key' => 'isolate_mode', 'value' => 'fixed_date', 'created_at' => now(), 'updated_at' => now()],
            ['company_id' => 1, 'key' => 'isolate_day', 'value' => '20', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->areaBc1 = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $this->areaBc2 = Area::create(['company_id' => 1, 'name' => 'BC 2']);
        $this->pkg = InternetPackage::create(['company_id' => 1, 'name' => 'INTERNET HEBAT 20 MBPS', 'price' => 150000]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@viruzs.test',
            'role' => 'admin',
        ]);
        $this->actingAs($this->admin);
        session(['active_company_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_diagnose_classifies_all_unissued_categories_and_calculates_ppn(): void
    {
        // 1. Already has Jan 2027 invoice
        $already = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-001', 'name' => 'Sudah Terbit', 'status' => 'active', 'service_status' => 'berbayar',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $already->id, 'period_month' => 1, 'period_year' => 2027,
            'amount' => 166500, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-20', 'status' => 'unpaid',
        ]);

        // 2. Ready to issue (active, no invoice)
        $ready = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-002', 'name' => 'Budi Siap Terbit', 'status' => 'active', 'service_status' => 'berbayar',
        ]);

        // 3. Already billed first cycle (period Dec 2026, issued 2027-01-01)
        $firstCycle = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-003', 'name' => 'Ade First Cycle', 'status' => 'active', 'service_status' => 'berbayar',
            'activation_date' => '2026-12-10',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $firstCycle->id, 'invoice_number' => 'INV-202701-0001',
            'period_month' => 12, 'period_year' => 2026, 'amount' => 118161, 'issued_date' => '2027-01-01',
            'due_date' => '2027-01-20', 'status' => 'unpaid', 'billing_type' => 'prorata', 'is_prorata' => true,
        ]);

        // 4. Arrears >= 2
        $arrears = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc2->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-004', 'name' => 'Siti Tunggakan', 'status' => 'suspended', 'service_status' => 'berbayar',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $arrears->id, 'period_month' => 11, 'period_year' => 2026,
            'amount' => 166500, 'issued_date' => '2026-11-01', 'due_date' => '2026-11-20', 'status' => 'overdue',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $arrears->id, 'period_month' => 12, 'period_year' => 2026,
            'amount' => 166500, 'issued_date' => '2026-12-01', 'due_date' => '2026-12-20', 'status' => 'overdue',
        ]);

        // 5. Suspended manual without arrears
        $suspendedManual = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc2->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-005', 'name' => 'Dedi Isolir Manual', 'status' => 'suspended', 'service_status' => 'berbayar',
        ]);

        // 6. Active Cuti (full Jan 2027)
        $onCuti = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-006', 'name' => 'Rina Cuti', 'status' => 'suspended', 'service_status' => 'berbayar',
            'suspend_start' => '2026-12-28', 'suspend_end' => '2027-01-31',
        ]);

        // 7. Gratis & Free Home
        Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-007', 'name' => 'Pak RT Gratis', 'status' => 'active', 'service_status' => 'gratis',
        ]);
        Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-008', 'name' => 'Kantor Free Home', 'status' => 'active', 'service_status' => 'free_home',
        ]);

        // 8. Future-scheduled anniversary customer (activation 21 Dec -> scheduled 21 Jan 2027)
        $scheduledLater = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-008B', 'name' => 'Aan Anniversary', 'status' => 'active', 'service_status' => 'berbayar',
            'billing_cycle' => 'anniversary', 'activation_date' => '2026-12-21',
        ]);

        // 9. Terminated (must be completely excluded)
        Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-009', 'name' => 'Mantan Berhenti', 'status' => 'terminated', 'service_status' => 'berhenti',
        ]);

        $svc = app(SmartInvoiceIssuanceService::class);
        $diag = $svc->diagnose(1, 2027, $this->admin);

        $this->assertSame(9, $diag['summary']['total_customers']);
        $this->assertSame(1, $diag['summary']['already_issued']);
        $this->assertSame(8, $diag['summary']['unissued_total']);
        $this->assertSame(1, $diag['summary']['ready']);
        $this->assertSame(1, $diag['summary']['scheduled_later']);
        $this->assertSame(1, $diag['summary']['already_billed_first_cycle']);
        $this->assertSame(1, $diag['summary']['arrears_2plus']);
        $this->assertSame(1, $diag['summary']['suspended_no_arrears']);
        $this->assertSame(1, $diag['summary']['on_cuti']);
        $this->assertSame(2, $diag['summary']['gratis_or_free']);

        $byId = collect($diag['candidates'])->keyBy('id');
        $this->assertSame('scheduled_later', $byId[$scheduledLater->id]['reason_code']);
        $this->assertFalse($byId[$scheduledLater->id]['can_auto_issue']);
        $this->assertTrue($byId[$scheduledLater->id]['can_override_issue']);
        $this->assertSame('2027-01-21', $byId[$scheduledLater->id]['suggested_issued_date']);
        // 150.000 + 11% PPN = 166.500
        $this->assertSame('ready', $byId[$ready->id]['reason_code']);
        $this->assertSame(166500, $byId[$ready->id]['suggested_amount']);
        $this->assertTrue($byId[$ready->id]['can_auto_issue']);

        $this->assertSame('already_billed_first_cycle', $byId[$firstCycle->id]['reason_code']);
        $this->assertFalse($byId[$firstCycle->id]['can_override_issue']);
        $this->assertSame('INV-202701-0001', $byId[$firstCycle->id]['existing_first_invoice_number']);

        $this->assertSame('arrears_2plus', $byId[$arrears->id]['reason_code']);
        $this->assertTrue($byId[$arrears->id]['can_override_issue']);

        $this->assertSame('suspended_no_arrears', $byId[$suspendedManual->id]['reason_code']);
        $this->assertSame('on_cuti', $byId[$onCuti->id]['reason_code']);
    }

    public function test_issue_batch_enforces_protection_rules_and_prevents_duplicates(): void
    {
        $ready = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-101', 'name' => 'Andi Ready', 'status' => 'active', 'service_status' => 'berbayar',
        ]);
        $arrears = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-102', 'name' => 'Bambang Arrears', 'status' => 'suspended', 'service_status' => 'berbayar',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $arrears->id, 'period_month' => 11, 'period_year' => 2026,
            'amount' => 166500, 'issued_date' => '2026-11-01', 'due_date' => '2026-11-20', 'status' => 'overdue',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $arrears->id, 'period_month' => 12, 'period_year' => 2026,
            'amount' => 166500, 'issued_date' => '2026-12-01', 'due_date' => '2026-12-20', 'status' => 'overdue',
        ]);
        $firstCycle = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-103', 'name' => 'Citra First Cycle', 'status' => 'active', 'service_status' => 'berbayar',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $firstCycle->id, 'invoice_number' => 'INV-202701-0050',
            'period_month' => 12, 'period_year' => 2026, 'amount' => 100000, 'issued_date' => '2027-01-01',
            'due_date' => '2027-01-20', 'status' => 'unpaid',
        ]);
        $gratis = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-104', 'name' => 'Gratis User', 'status' => 'active', 'service_status' => 'gratis',
        ]);
        $futureAnniv = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-105', 'name' => 'Future Anniversary', 'status' => 'active', 'service_status' => 'berbayar',
            'billing_cycle' => 'anniversary', 'activation_date' => '2026-12-21',
        ]);

        $svc = app(SmartInvoiceIssuanceService::class);
        $res = $svc->issueForCustomers(
            [$ready->id, $arrears->id, $firstCycle->id, $gratis->id, $futureAnniv->id],
            1,
            2027,
            ['allow_override' => false],
            $this->admin
        );

        $this->assertSame(1, $res['issued_count']);
        $this->assertSame(4, $res['skipped_count']);
        $this->assertSame(166500, $res['total_amount']);
        $this->assertSame($ready->id, $res['issued_items'][0]['customer_id']);
        $this->assertStringStartsWith('INV-202701-', $res['issued_items'][0]['invoice_number']);

        // Retry same customer -> strictly skipped (anti-duplicate)
        $retry = $svc->issueForCustomers([$ready->id], 1, 2027, ['allow_override' => true], $this->admin);
        $this->assertSame(0, $retry['issued_count']);
        $this->assertSame(1, $retry['skipped_count']);
        $this->assertSame(1, Invoice::where('customer_id', $ready->id)->where('period_month', 1)->where('period_year', 2027)->count());

        // Override mode issues arrears, but STILL blocks firstCycle & gratis
        $overrideRes = $svc->issueForCustomers(
            [$arrears->id, $firstCycle->id, $gratis->id],
            1,
            2027,
            ['allow_override' => true],
            $this->admin
        );
        $this->assertSame(1, $overrideRes['issued_count']);
        $this->assertSame(2, $overrideRes['skipped_count']);
        $this->assertSame($arrears->id, $overrideRes['issued_items'][0]['customer_id']);

        // AuditLog recorded for both issued invoices
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'Terbit Invoice Cerdas')->count());
    }

    public function test_custom_mode_supports_prorata_days_and_custom_amount_and_dates(): void
    {
        $custProrata = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-201', 'name' => 'Prorata Customer', 'status' => 'active', 'service_status' => 'berbayar',
        ]);
        $custCustom = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-202', 'name' => 'Custom Nominal Customer', 'status' => 'active', 'service_status' => 'berbayar',
        ]);

        $svc = app(SmartInvoiceIssuanceService::class);

        // Prorata 15/31 hari: round(166500 * 15 / 31) = 80565
        $resProrata = $svc->issueForCustomers([$custProrata->id], 1, 2027, [
            'custom_mode' => true,
            'prorata_days' => 15,
            'issued_date' => '2027-01-05',
            'due_date' => '2027-01-25',
            'notes' => 'Penyesuaian pemasangan ulang',
        ], $this->admin);

        $this->assertSame(1, $resProrata['issued_count']);
        $inv1 = Invoice::find($resProrata['issued_items'][0]['invoice_id']);
        $this->assertTrue((bool) $inv1->is_prorata);
        $this->assertSame('prorata', $inv1->billing_type);
        $this->assertSame('2027-01-05', Carbon::parse($inv1->issued_date)->toDateString());
        $this->assertSame('2027-01-25', Carbon::parse($inv1->due_date)->toDateString());
        $this->assertStringContainsString('Prorata Manual (15/31 hari', (string) $inv1->notes);
        $this->assertStringContainsString('Penyesuaian pemasangan ulang', (string) $inv1->notes);
        $this->assertGreaterThan(75000, (int) $inv1->amount);
        $this->assertLessThan(85000, (int) $inv1->amount);

        // Custom nominal Rp 125.000
        $resCustom = $svc->issueForCustomers([$custCustom->id], 1, 2027, [
            'custom_mode' => true,
            'custom_amount' => 125000,
            'due_date' => '2027-01-28',
            'notes' => 'Kesepakatan khusus pelanggan',
        ], $this->admin);

        $this->assertSame(1, $resCustom['issued_count']);
        $inv2 = Invoice::find($resCustom['issued_items'][0]['invoice_id']);
        $this->assertSame(125000, (int) $inv2->amount);
        $this->assertSame('2027-01-28', Carbon::parse($inv2->due_date)->toDateString());
        $this->assertSame('Kesepakatan khusus pelanggan', $inv2->notes);
    }

    public function test_area_scoped_user_cannot_view_or_issue_other_area_customers(): void
    {
        $custBc1 = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-301', 'name' => 'Warga BC 1', 'status' => 'active', 'service_status' => 'berbayar',
        ]);
        $custBc2 = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc2->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-302', 'name' => 'Warga BC 2', 'status' => 'active', 'service_status' => 'berbayar',
        ]);

        // Create a non-admin area staff restricted to BC 1
        $staffBc1 = User::create([
            'company_id' => 1,
            'area_id' => $this->areaBc1->id,
            'name' => 'Admin BC 1',
            'email' => 'bc1@viruzs.test',
            'role' => 'cs',
        ]);
        DB::table('user_areas')->insert(['user_id' => $staffBc1->id, 'area_id' => $this->areaBc1->id]);
        $permId = DB::table('permissions')->insertGetId([
            'name' => 'invoices_view_area', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permId, 'model_type' => User::class, 'model_id' => $staffBc1->id,
        ]);

        $this->actingAs($staffBc1);
        $svc = app(SmartInvoiceIssuanceService::class);

        $diag = $svc->diagnose(1, 2027, $staffBc1);
        $candidateIds = collect($diag['candidates'])->pluck('id')->all();
        $this->assertContains($custBc1->id, $candidateIds);
        $this->assertNotContains($custBc2->id, $candidateIds);

        // Attempting to issue for both BC 1 and BC 2 -> only BC 1 succeeds, BC 2 skipped
        $res = $svc->issueForCustomers([$custBc1->id, $custBc2->id], 1, 2027, [], $staffBc1);
        $this->assertSame(1, $res['issued_count']);
        $this->assertSame(1, $res['skipped_count']);
        $this->assertSame($custBc1->id, $res['issued_items'][0]['customer_id']);
        $this->assertSame($custBc2->id, $res['skipped_items'][0]['customer_id']);
        $this->assertSame(0, Invoice::where('customer_id', $custBc2->id)->count());
    }

    public function test_controller_preview_and_store_endpoints_work_end_to_end(): void
    {
        $cust = Customer::create([
            'company_id' => 1, 'area_id' => $this->areaBc1->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-401', 'name' => 'Endpoint Customer', 'status' => 'active', 'service_status' => 'berbayar',
        ]);

        $controller = app(InvoiceController::class);
        $svc = app(SmartInvoiceIssuanceService::class);

        $previewReq = Request::create('/invoices/smart-issue/preview', 'GET', [
            'month' => 1,
            'year' => 2027,
            'reason' => 'ready',
        ]);
        $previewReq->setUserResolver(fn () => $this->admin);
        $previewResp = $controller->smartIssuePreview($previewReq);
        $this->assertSame(200, $previewResp->getStatusCode());
        $previewJson = $previewResp->getData(true);
        $this->assertTrue($previewJson['success']);
        $this->assertSame(1, $previewJson['data']['summary']['ready']);
        $this->assertSame($cust->id, $previewJson['data']['candidates'][0]['id']);

        $storeReq = Request::create('/invoices/smart-issue/store', 'POST', [
            'customer_ids' => [$cust->id],
            'month' => 1,
            'year' => 2027,
            'allow_override' => false,
        ]);
        $storeReq->setUserResolver(fn () => $this->admin);
        $storeResp = $controller->smartIssueStore($storeReq);
        $this->assertSame(200, $storeResp->getStatusCode());
        $storeJson = $storeResp->getData(true);
        $this->assertTrue($storeJson['success']);
        $this->assertSame(1, $storeJson['result']['issued_count']);
        $this->assertSame(166500, $storeJson['result']['total_amount']);
    }
}
