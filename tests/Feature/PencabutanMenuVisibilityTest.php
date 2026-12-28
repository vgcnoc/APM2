<?php

namespace Tests\Feature;

use App\Http\Controllers\AreaMonitoringController;
use App\Http\Controllers\CustomerBillingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NetworkMapController;
use App\Http\Controllers\NetworkRadarController;
use App\Http\Controllers\ResellerClientController;
use App\Http\Controllers\WhatsAppBlastController;
use App\Models\Area;
use App\Models\CbpRequest;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Tests\TestCase;

class PencabutanMenuVisibilityTest extends TestCase
{
    private User $admin;
    private Area $area;
    private InternetPackage $package;
    private Customer $activeCust;
    private Customer $terminatedCust;
    private Customer $openCbpCust;
    private Customer $reactivatedCompletedCbpCust;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::connection('sqlite')->getPdo()->sqliteCreateFunction('GREATEST', fn ($a, $b) => max((float) $a, (float) $b), 2);
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta'));

        $this->createSchema();

        Company::create(['id' => 1, 'name' => 'PT VizBill', 'code' => 'VB']);
        $this->area = Area::create(['id' => 1, 'company_id' => 1, 'name' => 'Area Utama', 'code' => 'A1']);
        $this->package = InternetPackage::create([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Home 10M',
            'speed_mbps' => 10,
            'price' => 150000,
            'access_mode' => 'pppoe',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // 1. Pelanggan normal terisolir & menunggak (HARUS tampil di menu operasional)
        $this->activeCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-0001',
            'name' => 'Budi Aktif Terisolir',
            'phone' => '0811111111',
            'address' => 'Jl. Merdeka 1',
            'area_id' => 1,
            'area' => 'Area Utama',
            'package_id' => 1,
            'status' => 'suspended',
            'service_status' => 'berbayar',
            'activation_date' => '2026-08-01',
            'latitude' => -6.9001,
            'longitude' => 106.9001,
        ]);
        $this->activeCust->forceFill(['billing_isolated_at' => now()->subDays(2)])->saveQuietly();

        // 2. Pelanggan Terminated (punya invoice unpaid + koordinat + stale billing_isolated_at di DB)
        $this->terminatedCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-0002',
            'name' => 'Siti Stop Permanen',
            'phone' => '0822222222',
            'address' => 'Jl. Cabut 2',
            'area_id' => 1,
            'area' => 'Area Utama',
            'package_id' => 1,
            'status' => 'terminated',
            'service_status' => 'berbayar',
            'activation_date' => '2026-05-01',
            'cancel_date' => '2026-12-10',
            'cancel_reason' => 'Berhenti langganan',
            'latitude' => -6.9002,
            'longitude' => 106.9002,
        ]);
        // Simulasikan stale legacy row sebelum hook jalan
        DB::table('customers')->where('id', $this->terminatedCust->id)->update([
            'billing_isolated_at' => now()->subDays(5),
        ]);

        // 3. Pelanggan masih suspended/active di DB tetapi sedang OPEN CBP (pending/assigned)
        $this->openCbpCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-0003',
            'name' => 'Andi Progress Pencabutan',
            'phone' => '0833333333',
            'address' => 'Jl. Pencabutan 3',
            'area_id' => 1,
            'area' => 'Area Utama',
            'package_id' => 1,
            'status' => 'suspended',
            'service_status' => 'berbayar',
            'activation_date' => '2026-06-01',
            'latitude' => -6.9003,
            'longitude' => 106.9003,
        ]);
        $this->openCbpCust->forceFill(['billing_isolated_at' => now()->subDay()])->saveQuietly();
        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-0003',
            'customer_id' => $this->openCbpCust->id,
            'status' => 'assigned',
            'reason' => 'Cabut perangkat menunggak',
        ]);

        // 4. Pelanggan pernah CBP completed tapi sudah reaktivasi (tetap harus muncul di menu aktif)
        $this->reactivatedCompletedCbpCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-0004',
            'name' => 'Dedi Reaktivasi',
            'phone' => '0844444444',
            'address' => 'Jl. Reaktivasi 4',
            'area_id' => 1,
            'area' => 'Area Utama',
            'package_id' => 1,
            'status' => 'active',
            'service_status' => 'berbayar',
            'activation_date' => '2026-07-01',
            'latitude' => -6.9004,
            'longitude' => 106.9004,
        ]);
        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-0004',
            'customer_id' => $this->reactivatedCompletedCbpCust->id,
            'status' => 'completed',
            'reason' => 'CBP lama selesai',
        ]);

        // Buat invoice Desember 2026 (jatuh tempo / janji bayar) + November 2026 (belum_lunas menunggak tanpa janji bayar)
        $this->createUnpaidInvoice($this->activeCust, 'INV-202612-0001', 12, '2026-12-25');
        $this->createUnpaidInvoice($this->activeCust, 'INV-202611-0001', 11, null);
        $this->createUnpaidInvoice($this->terminatedCust, 'INV-202612-0002', 12, '2026-12-25');
        $this->createUnpaidInvoice($this->terminatedCust, 'INV-202611-0002', 11, null);
        $this->createUnpaidInvoice($this->openCbpCust, 'INV-202612-0003', 12, '2026-12-25');
        $this->createUnpaidInvoice($this->openCbpCust, 'INV-202611-0003', 11, null);
        Invoice::create([
            'company_id' => 1,
            'customer_id' => $this->terminatedCust->id,
            'invoice_number' => 'INV-202612-0099',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 150000,
            'status' => 'paid',
            'is_reseller_balance' => false,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-10',
            'paid_at' => '2026-12-05',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createUnpaidInvoice(Customer $cust, string $num, int $month = 12, ?string $promiseDate = '2026-12-25'): Invoice
    {
        return Invoice::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'invoice_number' => $num,
            'period_month' => $month,
            'period_year' => 2026,
            'amount' => 150000,
            'status' => 'unpaid',
            'is_reseller_balance' => false,
            'issued_date' => sprintf('2026-%02d-01', $month),
            'due_date' => sprintf('2026-%02d-10', $month),
            'promise_date' => $promiseDate,
            'isolation_at' => sprintf('2026-%02d-11 00:00:00', $month),
        ]);
    }

    public function test_saving_terminated_customer_automatically_clears_isolation_and_suspend_fields(): void
    {
        $cust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-0099',
            'name' => 'Test Clear Fields',
            'area_id' => 1,
            'package_id' => 1,
            'status' => 'suspended',
            'suspend_start' => '2026-12-01',
            'suspend_end' => '2026-12-20',
        ]);
        $cust->forceFill([
            'billing_isolated_at' => now(),
            'billing_manual_active_at' => now(),
            'billing_isolation_pending' => true,
        ])->saveQuietly();

        $cust->update(['status' => 'terminated']);
        $cust->refresh();

        $this->assertNull($cust->billing_isolated_at);
        $this->assertNull($cust->billing_manual_active_at);
        $this->assertFalse((bool) $cust->billing_isolation_pending);
        $this->assertNull($cust->suspend_start);
        $this->assertNull($cust->suspend_end);
    }

    public function test_customer_exclude_terminated_and_pencabutan_scope(): void
    {
        $ids = Customer::excludeTerminatedAndPencabutan()->orderBy('id')->pluck('id')->all();

        $this->assertContains($this->activeCust->id, $ids);
        $this->assertContains($this->reactivatedCompletedCbpCust->id, $ids);
        $this->assertNotContains($this->terminatedCust->id, $ids);
        $this->assertNotContains($this->openCbpCust->id, $ids);
    }

    public function test_invoice_operational_tabs_exclude_pencabutan_while_stop_permanen_and_lunas_preserve_them(): void
    {
        $this->actingAs($this->admin);
        Inertia::setRootView('app');
        $controller = app(InvoiceController::class);

        foreach (['semua', 'belum_lunas', 'jatuh_tempo', 'janji_bayar', 'terisolir'] as $tab) {
            $request = Request::create('/invoices', 'GET', ['tab' => $tab, 'period' => '2026-12']);
            $request->setUserResolver(fn () => $this->admin);
            $response = $controller->index($request);
            $props = $this->extractInertiaProps($response);
            $customerIds = collect($props['invoices']['data'] ?? [])->pluck('customer.id')->all();

            $this->assertContains($this->activeCust->id, $customerIds, "Active customer missing on tab {$tab}");
            $this->assertNotContains($this->terminatedCust->id, $customerIds, "Terminated leaked on tab {$tab}");
            $this->assertNotContains($this->openCbpCust->id, $customerIds, "Open CBP leaked on tab {$tab}");
            $this->assertSame(1, $props['stats']['belum_lunas']);
            $this->assertSame(1, $props['stats']['terisolir']);
            $this->assertSame(3, $props['stats']['stop_permanen']);
        }

        // Tab stop_permanen mengikuti periode aktif (2026-12 = 3 invoice, 2026-11 = 2 invoice)
        $stopReq = Request::create('/invoices', 'GET', ['tab' => 'stop_permanen', 'period' => '2026-12']);
        $stopReq->setUserResolver(fn () => $this->admin);
        $stopProps = $this->extractInertiaProps($controller->index($stopReq));
        $stopNumbersDec = collect($stopProps['invoices']['data'] ?? [])->pluck('invoice_number')->all();
        $stopCustIds = collect($stopProps['invoices']['data'] ?? [])->pluck('customer.id')->unique()->values()->all();
        $this->assertSame(3, $stopProps['stats']['stop_permanen']);
        $this->assertCount(3, $stopNumbersDec);
        $this->assertContains('INV-202612-0002', $stopNumbersDec);
        $this->assertContains('INV-202612-0099', $stopNumbersDec);
        $this->assertContains('INV-202612-0003', $stopNumbersDec);
        $this->assertNotContains('INV-202611-0002', $stopNumbersDec);
        $this->assertNotContains('INV-202611-0003', $stopNumbersDec);
        $this->assertContains($this->terminatedCust->id, $stopCustIds);
        $this->assertContains($this->openCbpCust->id, $stopCustIds);

        $stopNovReq = Request::create('/invoices', 'GET', ['tab' => 'stop_permanen', 'period' => '2026-11']);
        $stopNovReq->setUserResolver(fn () => $this->admin);
        $stopNovProps = $this->extractInertiaProps($controller->index($stopNovReq));
        $stopNumbersNov = collect($stopNovProps['invoices']['data'] ?? [])->pluck('invoice_number')->all();
        $this->assertSame(2, $stopNovProps['stats']['stop_permanen']);
        $this->assertCount(2, $stopNumbersNov);
        $this->assertContains('INV-202611-0002', $stopNumbersNov);
        $this->assertContains('INV-202611-0003', $stopNumbersNov);
        $this->assertNotContains('INV-202612-0002', $stopNumbersNov);

        // Tab lunas tetap menjaga riwayat pembayaran pelanggan berhenti
        $paidReq = Request::create('/invoices', 'GET', ['tab' => 'lunas', 'period' => '2026-12']);
        $paidReq->setUserResolver(fn () => $this->admin);
        $paidProps = $this->extractInertiaProps($controller->index($paidReq));
        $paidNumbers = collect($paidProps['invoices']['data'] ?? [])->pluck('invoice_number')->all();
        $this->assertContains('INV-202612-0099', $paidNumbers);
    }

    public function test_area_and_customer_monitoring_exclude_pencabutan_from_terisolir_and_menunggak(): void
    {
        $this->actingAs($this->admin);
        $areaCtrl = app(AreaMonitoringController::class);

        // Terisolir drilldown hanya berisi activeCust (bukan terminatedCust yg punya stale billing_isolated_at atau openCbpCust)
        $terisolirReq = Request::create('/monitoring/area/customers', 'GET', [
            'month' => 12,
            'year' => 2026,
            'area_id' => 'all',
            'category' => 'terisolir',
        ]);
        $terisolirReq->setUserResolver(fn () => $this->admin);
        $terisolirData = json_decode($areaCtrl->customers($terisolirReq)->getContent(), true);
        $ids = collect($terisolirData['items'] ?? [])->pluck('customer_id')->all();
        $this->assertSame([$this->activeCust->id], $ids);

        // Stop Permanen drilldown tetap menampilkan terminatedCust dan openCbpCust
        $stopReq = Request::create('/monitoring/area/customers', 'GET', [
            'month' => 12,
            'year' => 2026,
            'area_id' => 'all',
            'category' => 'stop_permanen',
        ]);
        $stopReq->setUserResolver(fn () => $this->admin);
        $stopData = json_decode($areaCtrl->customers($stopReq)->getContent(), true);
        $stopIds = collect($stopData['items'] ?? [])->pluck('customer_id')->all();
        $this->assertContains($this->terminatedCust->id, $stopIds);
        $this->assertContains($this->openCbpCust->id, $stopIds);
    }

    public function test_billing_field_biller_search_radar_map_whatsapp_and_generate_invoices_exclude_pencabutan(): void
    {
        $this->actingAs($this->admin);

        // 1. Penagihan Lapangan (unpaid)
        $billingCtrl = app(CustomerBillingController::class);
        $billReq = Request::create('/billing', 'GET', ['tab' => 'unpaid']);
        $billReq->setUserResolver(fn () => $this->admin);
        $billProps = $this->extractInertiaProps($billingCtrl->index($billReq));
        $billCustIds = collect($billProps['invoices']['data'] ?? [])->pluck('customer.id')->filter()->values()->all();
        $this->assertContains($this->activeCust->id, $billCustIds);
        $this->assertNotContains($this->terminatedCust->id, $billCustIds);
        $this->assertNotContains($this->openCbpCust->id, $billCustIds);

        // 2. Loket Biller search & payment guard
        $resellerUser = User::create([
            'id' => 2,
            'company_id' => 1,
            'name' => 'Biller Agen',
            'email' => 'biller@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'id' => 1,
            'company_id' => 1,
            'user_id' => 2,
            'balance' => 500000,
            'is_active' => true,
            'can_pay_bills' => true,
            'status' => 'active',
        ]);
        $this->actingAs($resellerUser);
        $billerCtrl = app(ResellerClientController::class);
        $searchResp = json_decode($billerCtrl->searchCustomer(Request::create('/reseller-client/search', 'GET', ['q' => 'CUS-000']))->getContent(), true);
        $foundIds = collect($searchResp['customers'] ?? [])->pluck('id')->all();
        $this->assertContains($this->activeCust->id, $foundIds);
        $this->assertContains($this->reactivatedCompletedCbpCust->id, $foundIds);
        $this->assertNotContains($this->terminatedCust->id, $foundIds);
        $this->assertNotContains($this->openCbpCust->id, $foundIds);

        $openCbpInvoice = Invoice::where('customer_id', $this->openCbpCust->id)->firstOrFail();
        $payResp = $billerCtrl->payCustomerInvoice(Request::create('/reseller-client/pay', 'POST'), $openCbpInvoice);
        $this->assertStringContainsString('pencabutan', strtolower((string) session('error')));

        // 3. Radar Jaringan & Pemetaan Jaringan
        $this->actingAs($this->admin);
        $radarProps = $this->extractInertiaProps(app(NetworkRadarController::class)->index(Request::create('/network-radar', 'GET')));
        $radarIds = collect($radarProps['customers'] ?? [])->pluck('id')->all();
        $this->assertContains($this->activeCust->id, $radarIds);
        $this->assertNotContains($this->terminatedCust->id, $radarIds);
        $this->assertNotContains($this->openCbpCust->id, $radarIds);

        $mapReq = Request::create('/network-map', 'GET', ['refresh' => 1]);
        $mapReq->setUserResolver(fn () => $this->admin);
        $mapProps = $this->extractInertiaProps(app(NetworkMapController::class)->index($mapReq));
        $mapIds = collect($mapProps['customers'] ?? [])->pluck('id')->all();
        $this->assertContains($this->activeCust->id, $mapIds);
        $this->assertNotContains($this->terminatedCust->id, $mapIds);
        $this->assertNotContains($this->openCbpCust->id, $mapIds);

        // 4. WhatsApp Blast
        $waCtrl = app(WhatsAppBlastController::class);
        $waAll = json_decode($waCtrl->getRecipients(Request::create('/wa/recipients', 'GET', ['target_type' => 'all_customers']))->getContent(), true);
        $waAllIds = collect($waAll['recipients'] ?? [])->pluck('id')->all();
        $this->assertContains($this->activeCust->id, $waAllIds);
        $this->assertNotContains($this->terminatedCust->id, $waAllIds);
        $this->assertNotContains($this->openCbpCust->id, $waAllIds);

        $waTerm = json_decode($waCtrl->getRecipients(Request::create('/wa/recipients', 'GET', ['target_type' => 'terminated']))->getContent(), true);
        $waTermIds = collect($waTerm['recipients'] ?? [])->pluck('id')->all();
        $this->assertContains($this->terminatedCust->id, $waTermIds);
        $this->assertContains($this->openCbpCust->id, $waTermIds);

        // 5. GenerateInvoices tidak menerbitkan tagihan baru untuk customer yang punya open CBP
        DB::table('invoices')->whereIn('customer_id', [$this->openCbpCust->id, $this->reactivatedCompletedCbpCust->id])->delete();
        Artisan::call('app:generate-invoices', ['--force' => true]);
        $this->assertFalse(Invoice::where('customer_id', $this->openCbpCust->id)->exists());
        $this->assertTrue(Invoice::where('customer_id', $this->reactivatedCompletedCbpCust->id)->exists());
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
            $t->id();
            $t->string('name');
            $t->string('brand_name')->nullable();
            $t->string('code')->nullable();
            $t->string('phone')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->integer('speed_mbps')->default(10);
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('access_mode')->default('pppoe');
            $t->boolean('is_active')->default(true);
            $t->integer('shared_device')->nullable();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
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
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('user_areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('area_id');
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->integer('billing_day')->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->boolean('is_audited')->default(false);
            $t->boolean('connection_disabled')->default(false);
            $t->boolean('connection_access_pending')->default(false);
            $t->boolean('billing_isolation_pending')->default(false);
            $t->text('connection_disable_state')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('cancel_date')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->string('cancel_stage')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->timestamp('billing_manual_active_at')->nullable();
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('cbp_number')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('status')->default('pending');
            $t->date('scheduled_date')->nullable();
            $t->text('reason')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->date('promise_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('collector_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('verified');
            $t->string('payment_method')->default('cash');
            $t->date('payment_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('brand')->nullable();
            $t->string('ip_address')->nullable();
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->timestamps();
        });
        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('location')->nullable();
            $t->integer('capacity')->default(8);
            $t->string('status')->default('active');
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->timestamps();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('parent_odp_id')->nullable();
            $t->string('name');
            $t->string('location')->nullable();
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->string('status')->default('active');
            $t->string('type')->nullable();
            $t->boolean('is_split')->default(false);
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('status')->nullable();
            $t->decimal('rx_power', 8, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->string('feasibility')->nullable();
            $t->text('photos')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
        });
        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('wa_campaigns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('customer_installed_materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('material_id')->nullable();
            $t->decimal('quantity', 10, 2)->default(1);
            $t->string('status')->default('installed');
            $t->timestamps();
        });
        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->string('type')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action')->nullable();
            $t->string('model_type')->nullable();
            $t->unsignedBigInteger('model_id')->nullable();
            $t->text('old_values')->nullable();
            $t->text('new_values')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });
    }
}
