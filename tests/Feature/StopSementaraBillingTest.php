<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerAreaController;
use App\Http\Controllers\CustomerBillingController;
use App\Http\Controllers\CustomerMonitoringController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ResellerClientController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCutiPeriod;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingIsolationService;
use App\Services\CutiBillingService;
use App\Services\InvoicePaymentService;
use App\Services\RadiusService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StopSementaraBillingTest extends TestCase
{
    private User $admin;
    private Customer $customer;
    private Invoice $decInvoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');
        DB::connection('sqlite')->getPdo()->sqliteCreateFunction('GREATEST', fn ($a, $b) => max((float) $a, (float) $b), 2);
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));

        $this->createSchema();

        Company::create(['id' => 1, 'name' => 'PT VizBill', 'code' => 'VB']);
        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'Area Utama', 'code' => 'A1']);
        InternetPackage::create([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Home 10M',
            'speed_mbps' => 10,
            'price' => 310000,
            'access_mode' => 'pppoe',
            'is_active' => true,
        ]);

        foreach ([
            'billing_type' => 'pascabayar',
            'billing_cycle' => 'calendar',
            'invoice_issue_date' => '1',
            'isolate_day' => '12',
            'isolate_time' => '23:59',
            'prorata_formula' => 'exact_days',
            'tax_ppn' => '0',
        ] as $k => $v) {
            Setting::create(['company_id' => 1, 'key' => $k, 'value' => $v]);
        }

        $this->admin = User::create([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-0001',
            'name' => 'Yeti Pelanggan',
            'phone' => '08123456789',
            'address' => 'Jl. Cuti 1',
            'area_id' => 1,
            'area' => 'Area Utama',
            'package_id' => 1,
            'base_amount' => 310000,
            'tax_ppn' => 0,
            'status' => 'suspended',
            'service_status' => 'berbayar',
            'billing_type' => 'pascabayar',
            'activation_date' => '2026-08-01',
        ]);
        // Simulasikan isolir lama sebelum cuti
        $this->customer->forceFill(['billing_isolated_at' => now()->subDays(5)])->saveQuietly();

        $this->decInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $this->customer->id,
            'invoice_number' => 'INV-202612-0001',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 310000,
            'status' => 'unpaid',
            'billing_type' => 'pascabayar',
            'is_reseller_balance' => false,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12',
            'isolation_at' => '2026-12-12 16:59:00',
        ]);

        // Mock RadiusService agar tidak menyentuh network saat unit test
        $radiusMock = $this->mock(RadiusService::class);
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $radiusMock->shouldReceive('guard')->andReturnNull();
        $radiusMock->shouldReceive('syncCustomer')->andReturnNull();
        $radiusMock->shouldReceive('customerAccounts')->andReturn([]);
        $radiusMock->shouldReceive('disconnect')->andReturnTrue();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_stop_sementara_exposes_dates_clears_isolation_and_prorates_only_active_days_before_cuti(): void
    {
        $this->actingAs($this->admin);
        Inertia::setRootView('app');
        $invCtrl = app(InvoiceController::class);

        $req = Request::create('/invoices/' . $this->decInvoice->id . '/stop-sementara', 'POST', [
            'start_date' => '2026-12-18',
            'end_date' => '2027-01-18',
            'reason' => 'Pulang kampung 1 bulan',
        ]);
        $req->setUserResolver(fn () => $this->admin);
        app()->call([$invCtrl, 'stopSementara'], ['request' => $req, 'invoice' => $this->decInvoice]);

        $this->customer->refresh();
        $this->decInvoice->refresh();

        // 1. Flag isolir bersih & status cuti aktif
        $this->assertSame('suspended', $this->customer->status);
        $this->assertSame('2026-12-18', $this->customer->suspend_start->format('Y-m-d'));
        $this->assertSame('2027-01-18', $this->customer->suspend_end->format('Y-m-d'));
        $this->assertNull($this->customer->billing_isolated_at);
        $this->assertTrue($this->customer->isOnActiveCuti());

        // 2. CustomerCutiPeriod tercipta sebagai active
        $period = CustomerCutiPeriod::where('customer_id', $this->customer->id)->first();
        $this->assertNotNull($period);
        $this->assertSame('active', $period->status);

        // 3. Tagihan Des 2026 otomatis diprorata hanya 17 hari pakai aktif (1-17 Des = 17/31 * 310000 = 170000)
        $this->assertSame(170000, $this->decInvoice->amount);
        $this->assertTrue((bool) $this->decInvoice->is_prorata);
        $this->assertSame('prorata', $this->decInvoice->billing_type);
        $this->assertSame('2027-02-12', $this->decInvoice->due_date->format('Y-m-d'));

        // 4. InvoiceController::index mengirim suspend_start, suspend_end, dan is_on_active_cuti ke UI
        $indexReq = Request::create('/invoices', 'GET', ['tab' => 'stop_sementara', 'period' => '2026-12']);
        $indexReq->setUserResolver(fn () => $this->admin);
        $props = $this->extractInertiaProps($invCtrl->index($indexReq));
        $row = collect($props['invoices']['data'] ?? [])->firstWhere('id', $this->decInvoice->id);
        $this->assertNotNull($row);
        $this->assertSame('2026-12-18', $row['customer']['suspend_start']);
        $this->assertSame('2027-01-18', $row['customer']['suspend_end']);
        $this->assertTrue($row['customer']['is_on_active_cuti']);

        // 5. CustomerMonitoring tidak menghitung pelanggan Cuti ke dalam terisolir tunggakan
        $monReq = Request::create('/monitoring/customers', 'GET', ['tab' => 'stop_sementara']);
        $monReq->setUserResolver(fn () => $this->admin);
        $monProps = $this->extractInertiaProps(app(CustomerMonitoringController::class)->index($monReq));
        $this->assertSame(0, $monProps['stats']['stop_karena_tunggakan_count']);
        $this->assertSame(1, $monProps['stats']['stop_sementara_cuti_count']);
    }

    public function test_during_active_cuti_no_payments_are_accepted_and_no_new_invoices_are_generated(): void
    {
        app(CutiBillingService::class)->startOrUpdateCuti($this->customer, '2026-12-18', '2027-01-18', 'Cuti');
        $this->actingAs($this->admin);

        // 1. InvoicePaymentService menolak pembayaran saat cuti aktif
        $payReq = Request::create('/invoices/' . $this->decInvoice->id . '/pay', 'POST', [
            'amount' => 170000,
            'method' => 'cash',
        ]);
        $payReq->setUserResolver(fn () => $this->admin);
        $blocked = false;
        try {
            app(InvoicePaymentService::class)->record($payReq, $this->decInvoice->fresh());
        } catch (ValidationException $e) {
            $blocked = str_contains(strtolower(json_encode($e->errors())), 'stop sementara');
        }
        $this->assertTrue($blocked, 'InvoicePaymentService must reject payment during active cuti');

        // 2. Penagihan Lapangan tidak menampilkan di tab unpaid & menolak collect()
        $billReq = Request::create('/billing', 'GET', ['tab' => 'unpaid']);
        $billReq->setUserResolver(fn () => $this->admin);
        $billProps = $this->extractInertiaProps(app(CustomerBillingController::class)->index($billReq));
        $this->assertEmpty($billProps['invoices']['data'] ?? []);

        $collectReq = Request::create('/billing/' . $this->decInvoice->id . '/collect', 'POST', [
            'amount' => 170000,
            'payment_date' => '2026-12-19',
            'payment_method' => 'cash',
        ]);
        $collectReq->setUserResolver(fn () => $this->admin);
        app(CustomerBillingController::class)->collect($collectReq, $this->decInvoice->fresh());
        $this->assertStringContainsString('stop sementara', strtolower((string) session('error')));

        // 3. Loket Biller menyembunyikan dari search & menolak pembayaran
        $billerUser = User::create([
            'id' => 2, 'company_id' => 1, 'name' => 'Biller', 'email' => 'biller@test.local',
            'password' => bcrypt('x'), 'role' => 'reseller', 'is_active' => true,
        ]);
        Reseller::create([
            'id' => 1, 'company_id' => 1, 'user_id' => 2, 'balance' => 1000000,
            'is_active' => true, 'can_pay_bills' => true, 'status' => 'active',
        ]);
        $this->actingAs($billerUser);
        $billerCtrl = app(ResellerClientController::class);
        $searchData = json_decode($billerCtrl->searchCustomer(Request::create('/search', 'GET', ['q' => 'CUS-0001']))->getContent(), true);
        $this->assertEmpty($searchData['customers']);
        $billerCtrl->payCustomerInvoice(Request::create('/pay', 'POST'), $this->decInvoice->fresh());
        $this->assertStringContainsString('stop sementara', strtolower((string) session('error')));

        // 4. Portal Pelanggan upload bukti transfer ditolak selama cuti
        $portalUser = User::create([
            'id' => 3, 'company_id' => 1, 'name' => 'Yeti Portal', 'email' => 'yeti@test.local',
            'password' => bcrypt('x'), 'role' => 'customer', 'is_active' => true,
        ]);
        $this->customer->update(['user_id' => 3]);
        $this->actingAs($portalUser);
        $portalReq = Request::create('/customer/billing/transfer-proof', 'POST', [
            'invoice_id' => $this->decInvoice->id,
            'bank_destination' => 'BRI',
            'sender_name' => 'Yeti',
            'amount' => 170000,
            'transfer_date' => '2026-12-19',
        ], [], ['proof_image' => UploadedFile::fake()->image('proof.png')]);
        $portalReq->setUserResolver(fn () => $portalUser);
        app(CustomerAreaController::class)->storeTransferProof($portalReq);
        $this->assertStringContainsString('stop sementara', strtolower((string) session('error')));

        // 5. GenerateInvoices pada 1 Jan & tepat di hari terakhir cuti (18 Jan jam 14:00) tetap SKIP tagihan baru
        $this->actingAs($this->admin);
        Carbon::setTestNow(Carbon::parse('2027-01-01 08:00:00', 'Asia/Jakarta'));
        Artisan::call('app:generate-invoices');
        $this->assertFalse(Invoice::where('customer_id', $this->customer->id)->where('period_year', 2027)->where('period_month', 1)->exists());

        Carbon::setTestNow(Carbon::parse('2027-01-18 14:00:00', 'Asia/Jakarta'));
        $this->customer->refresh();
        $this->assertTrue($this->customer->isOnActiveCuti(), 'Cuti must remain active until endOfDay on suspend_end');
        Artisan::call('app:generate-invoices', ['--force' => true]);
        $this->assertFalse(Invoice::where('customer_id', $this->customer->id)->where('period_year', 2027)->where('period_month', 1)->exists());
    }

    public function test_lanjutkan_langganan_requires_permission_defers_isolation_and_next_cycle_generates_prorata(): void
    {
        app(CutiBillingService::class)->startOrUpdateCuti($this->customer, '2026-12-18', '2027-01-18', 'Cuti');

        // 1. Staf tanpa izin harus mendapat 403 pada lanjutkanLangganan
        $unauthStaff = User::create([
            'id' => 4, 'company_id' => 1, 'name' => 'CS Biasa', 'email' => 'cs@test.local',
            'password' => bcrypt('x'), 'role' => 'cs', 'is_active' => true,
        ]);
        $this->actingAs($unauthStaff);
        $unauthReq = Request::create('/invoices/' . $this->decInvoice->id . '/lanjutkan-langganan', 'POST');
        $unauthReq->setUserResolver(fn () => $unauthStaff);
        $got403 = false;
        try {
            app()->call([app(InvoiceController::class), 'lanjutkanLangganan'], [
                'request' => $unauthReq,
                'invoice' => $this->decInvoice->fresh(),
            ]);
        } catch (HttpException $e) {
            $got403 = ($e->getStatusCode() === 403);
        }
        $this->assertTrue($got403);

        // 2. Setelah tanggal cuti berakhir (19 Jan 2027 00:05), BillingIsolationService::reconcile otomatis lanjutkan & geser isolir ke 12 Feb
        Carbon::setTestNow(Carbon::parse('2027-01-19 00:05:00', 'Asia/Jakarta'));
        Artisan::call('billing:suspend-overdue');

        $this->customer->refresh();
        $this->decInvoice->refresh();
        $period = CustomerCutiPeriod::where('customer_id', $this->customer->id)->first();

        $this->assertSame('active', $this->customer->status);
        $this->assertNull($this->customer->suspend_start);
        $this->assertNull($this->customer->suspend_end);
        $this->assertNull($this->customer->billing_isolated_at);
        $this->assertSame('completed', $period->status);
        $this->assertSame('2027-01-18', $period->actual_end_date->format('Y-m-d'));
        $this->assertSame('2027-02-12', $this->decInvoice->due_date->format('Y-m-d'));

        // 3. Tanggal 1 Feb 2027: GenerateInvoices menerbitkan tagihan prorata Jan 19-31 (13/31 * 310000 = 130000) + Feb penuh (310000)
        // Pertama bayar decInvoice terlebih dahulu agar unpaidCount < 2 seperti kondisi wajar
        $this->actingAs($this->admin);
        $payReq = Request::create('/invoices/' . $this->decInvoice->id . '/pay', 'POST', [
            'amount' => 170000,
            'method' => 'cash',
        ]);
        $payReq->setUserResolver(fn () => $this->admin);
        app(InvoicePaymentService::class)->record($payReq, $this->decInvoice);

        Carbon::setTestNow(Carbon::parse('2027-02-01 01:00:00', 'Asia/Jakarta'));
        Artisan::call('app:generate-invoices');

        $janInv = Invoice::where('customer_id', $this->customer->id)->where('period_year', 2027)->where('period_month', 1)->first();
        $febInv = Invoice::where('customer_id', $this->customer->id)->where('period_year', 2027)->where('period_month', 2)->first();

        $this->assertNotNull($janInv, 'Resumed January active days must be billed via prorata');
        $this->assertSame(130000, $janInv->amount); // 13 hari (19-31 Jan) dari 31 hari
        $this->assertTrue((bool) $janInv->is_prorata);
        $this->assertSame('2027-02-12', $janInv->due_date->format('Y-m-d'));

        $this->assertNotNull($febInv);
        $this->assertSame(310000, $febInv->amount);
        $this->assertSame('2027-02-12', $febInv->due_date->format('Y-m-d'));
    }

    public function test_scheduled_future_cuti_stays_active_until_start_date_arrives(): void
    {
        $this->customer->update(['status' => 'active']);
        app(CutiBillingService::class)->startOrUpdateCuti($this->customer, '2026-12-25', '2027-01-10', 'Liburan Natal');

        $this->customer->refresh();
        $this->assertSame('active', $this->customer->status);
        $this->assertTrue($this->customer->hasScheduledCuti());
        $this->assertFalse($this->customer->isOnActiveCuti());
        $this->assertSame(310000, $this->decInvoice->fresh()->amount);

        // Ketika tanggal masuk 25 Des 2026, scheduler mengaktifkan cuti & menyesuaikan tagihan Des ke 24/31 hari
        Carbon::setTestNow(Carbon::parse('2026-12-25 06:00:00', 'Asia/Jakarta'));
        app(BillingIsolationService::class)->reconcile($this->customer);

        $this->customer->refresh();
        $this->decInvoice->refresh();
        $this->assertSame('suspended', $this->customer->status);
        $this->assertNull($this->customer->billing_isolated_at);
        $this->assertSame(240000, $this->decInvoice->amount); // 1-24 Des = 24/31 hari
        $this->assertSame('active', CustomerCutiPeriod::where('customer_id', $this->customer->id)->value('status'));
    }

    private function extractInertiaProps($response): array
    {
        $reflection = new \ReflectionClass($response);
        $prop = $reflection->getProperty('props');
        $prop->setAccessible(true);
        $props = $prop->getValue($response);

        array_walk($props, function (&$value) {
            if ($value instanceof \Closure) {
                $value = $value();
            }
        });

        return json_decode(json_encode($props), true) ?? [];
    }

    private function createSchema(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('brand_name')->nullable();
            $t->string('code')->nullable(); $t->string('phone')->nullable();
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key'); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('areas', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name'); $t->string('code')->nullable(); $t->text('description')->nullable(); $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('name');
            $t->integer('speed_mbps')->default(10); $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0); $t->string('access_mode')->default('pppoe');
            $t->boolean('is_active')->default(true); $t->integer('shared_device')->nullable(); $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key'); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable(); $t->string('name'); $t->string('email')->nullable();
            $t->string('phone')->nullable(); $t->string('password')->nullable();
            $t->string('role')->default('admin'); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name'); $t->string('email')->nullable(); $t->string('phone')->nullable();
            $t->string('position')->nullable(); $t->string('status')->default('active'); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id');
        });
        Schema::create('user_areas', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('area_id'); $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('customer_code')->nullable();
            $t->string('name'); $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->text('address')->nullable();
            $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('area_id')->nullable(); $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable(); $t->decimal('base_amount', 15, 2)->default(0);
            $t->decimal('tax_ppn', 5, 2)->nullable();
            $t->string('status')->default('active'); $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->nullable(); $t->string('billing_cycle')->nullable(); $t->integer('billing_day')->nullable();
            $t->boolean('is_reseller')->default(false); $t->boolean('is_migrated')->default(false); $t->boolean('is_audited')->default(false);
            $t->boolean('connection_disabled')->default(false); $t->boolean('connection_access_pending')->default(false);
            $t->boolean('billing_isolation_pending')->default(false); $t->text('connection_disable_state')->nullable();
            $t->date('registration_date')->nullable(); $t->date('activation_date')->nullable();
            $t->date('cancel_date')->nullable(); $t->string('cancel_reason')->nullable(); $t->string('cancel_stage')->nullable();
            $t->date('suspend_start')->nullable(); $t->date('suspend_end')->nullable();
            $t->timestamp('billing_isolated_at')->nullable(); $t->timestamp('billing_manual_active_at')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable(); $t->string('referral_code')->nullable(); $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('customer_cuti_periods', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('customer_id');
            $t->date('start_date'); $t->date('end_date'); $t->date('actual_end_date')->nullable();
            $t->string('status', 20)->default('active'); $t->text('reason')->nullable();
            $t->unsignedBigInteger('created_by')->nullable(); $t->unsignedBigInteger('resumed_by')->nullable();
            $t->timestamp('resumed_at')->nullable(); $t->timestamps();
        });
        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('cbp_number')->nullable();
            $t->unsignedBigInteger('customer_id'); $t->string('status')->default('pending'); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable(); $t->integer('period_month')->nullable(); $t->integer('period_year')->nullable();
            $t->integer('amount')->default(0); $t->string('status')->default('unpaid');
            $t->string('billing_type')->nullable(); $t->string('billing_cycle')->nullable();
            $t->boolean('is_prorata')->default(false); $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable(); $t->date('due_date')->nullable(); $t->date('promise_date')->nullable();
            $t->timestamp('isolation_at')->nullable(); $t->timestamp('paid_at')->nullable();
            $t->text('notes')->nullable(); $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('collector_id')->nullable();
            $t->unsignedBigInteger('collected_by')->nullable(); $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('verified'); $t->string('payment_method')->default('cash');
            $t->date('payment_date')->nullable(); $t->text('notes')->nullable(); $t->string('proof_image')->nullable(); $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name')->nullable(); $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true); $t->boolean('can_pay_bills')->default(true); $t->string('status')->default('active'); $t->timestamps();
        });
        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('type')->nullable(); $t->decimal('amount', 15, 2)->default(0); $t->text('description')->nullable(); $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable(); $t->string('pppoe_user')->nullable(); $t->string('hotspot_user')->nullable();
            $t->string('status')->nullable(); $t->timestamps();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('name')->nullable(); $t->timestamps();
        });
        Schema::create('surveys', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->timestamp('rolled_back_at')->nullable(); $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable(); $t->string('role')->nullable();
            $t->string('action')->nullable(); $t->string('entity_type')->nullable(); $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable(); $t->string('status_after')->nullable();
            $t->text('notes')->nullable(); $t->string('ip_address')->nullable(); $t->timestamps();
        });
        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('affiliate_id')->nullable(); $t->string('type')->nullable();
            $t->decimal('amount', 15, 2)->default(0); $t->string('status')->default('pending'); $t->timestamps();
        });
        Schema::create('incentives', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('employee_id')->nullable(); $t->string('reference_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0); $t->string('status')->default('pending'); $t->timestamps();
        });
    }
}
