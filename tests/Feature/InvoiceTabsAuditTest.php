<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionObject;
use Tests\TestCase;

class InvoiceTabsAuditTest extends TestCase
{
    private User $admin;
    private InternetPackage $pkg;
    private Area $area;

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
        Carbon::setTestNow(Carbon::create(2027, 1, 1, 17, 0, 0, 'Asia/Jakarta'));

        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable()->default(1); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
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
        Schema::create('areas', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->string('name'); $t->timestamps();
        });
        Schema::create('user_areas', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('area_id');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name'); $t->string('email')->nullable(); $t->string('role')->default('admin'); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name')->nullable(); $t->string('email')->nullable(); $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->string('name'); $t->decimal('price', 12, 2)->default(0); $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('odp_id')->nullable(); $t->string('status')->nullable(); $t->timestamps();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable(); $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('customer_code')->nullable(); $t->string('name'); $t->string('phone')->nullable(); $t->string('area')->nullable(); $t->string('address')->nullable();
            $t->string('status')->default('active'); $t->string('service_status')->default('berbayar'); $t->boolean('is_reseller')->default(false);
            $t->decimal('custom_price', 12, 2)->nullable(); $t->decimal('tax_ppn', 5, 2)->nullable();
            $t->string('billing_type')->nullable(); $t->string('billing_cycle')->nullable(); $t->integer('billing_day')->nullable();
            $t->string('isolate_mode')->nullable(); $t->integer('isolate_days')->nullable(); $t->integer('isolate_day')->nullable(); $t->string('isolate_time')->nullable();
            $t->dateTime('billing_isolated_at')->nullable(); $t->dateTime('billing_manual_active_at')->nullable(); $t->boolean('billing_isolation_pending')->default(false);
            $t->date('activation_date')->nullable(); $t->date('registration_date')->nullable();
            $t->date('suspend_start')->nullable(); $t->date('suspend_end')->nullable();
            $t->timestamps();
        });
        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id'); $t->string('status')->default('pending'); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable(); $t->integer('period_month')->default(1); $t->integer('period_year')->default(2027);
            $t->unsignedBigInteger('amount')->default(0); $t->unsignedBigInteger('original_amount')->nullable(); $t->unsignedBigInteger('discount_amount')->default(0); $t->string('discount_reason', 255)->nullable();
            $t->date('issued_date')->nullable(); $t->date('due_date')->nullable(); $t->dateTime('isolation_at')->nullable(); $t->date('promise_date')->nullable();
            $t->string('status')->default('unpaid'); $t->boolean('is_prorata')->default(false); $t->string('billing_type')->nullable(); $t->string('billing_cycle')->nullable();
            $t->boolean('is_reseller_balance')->default(false); $t->text('notes')->nullable(); $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('invoice_id'); $t->unsignedBigInteger('collector_id')->nullable();
            $t->unsignedBigInteger('amount')->default(0); $t->string('status')->default('verified'); $t->string('payment_method')->default('cash');
            $t->dateTime('payment_date')->nullable(); $t->text('notes')->nullable(); $t->timestamps();
        });
        Schema::create('bank_accounts', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->string('bank_name')->nullable(); $t->string('account_number')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('data_privacy_masks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('module')->nullable(); $t->boolean('is_active')->default(false); $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'PT VIRUZS', 'created_at' => now(), 'updated_at' => now()]);
        $this->area = Area::create(['company_id' => 1, 'name' => 'BC 2']);
        $this->pkg = InternetPackage::create(['company_id' => 1, 'name' => 'INTERNET HEBAT 20 MBPS', 'price' => 117118]);
        $this->admin = User::create(['company_id' => 1, 'name' => 'Super Admin', 'email' => 'admin@viruzs.test', 'role' => 'admin']);
        \App\Models\Setting::clearCache();
        $this->actingAs($this->admin);
        session(['active_company_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function invokeTab(string $tab, array $extra = []): array
    {
        $req = Request::create('/invoices', 'GET', array_merge(['tab' => $tab], $extra));
        $req->setUserResolver(fn () => $this->admin);
        $this->app->instance('request', $req);

        $resp = app(InvoiceController::class)->index($req);
        $ref = new ReflectionObject($resp);
        $prop = $ref->getProperty('props');
        $prop->setAccessible(true);
        return $prop->getValue($resp);
    }

    public function test_all_11_tabs_badges_match_table_rows_and_enforce_dedup_promise_and_period_rules(): void
    {
        // 1. Customer with prior-month prorata issued Jan 1 (TIA RUSMIATI) -> enters Daftar Tagihan Jan 2027
        $tia = Customer::create([
            'company_id' => 1, 'area_id' => $this->area->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-001', 'name' => 'TIA RUSMIATI', 'status' => 'active',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $tia->id, 'invoice_number' => 'INV-202701-0019',
            'period_year' => 2026, 'period_month' => 12, 'amount' => 46129, 'issued_date' => '2027-01-01',
            'due_date' => '2027-01-12', 'status' => 'unpaid', 'is_prorata' => true, 'billing_type' => 'prorata',
        ]);

        // 2. Customer on Cuti with TWO historical invoices (1 paid Nov + 1 unpaid Dec) -> Stop Sementara must show 1 row (deduped!)
        $cutiCust = Customer::create([
            'company_id' => 1, 'area_id' => $this->area->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-002', 'name' => 'Ibu Cuti', 'status' => 'suspended',
            'suspend_start' => '2026-12-15', 'suspend_end' => '2027-01-15',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cutiCust->id, 'invoice_number' => 'INV-202611-0001',
            'period_year' => 2026, 'period_month' => 11, 'amount' => 130001, 'issued_date' => '2026-11-01',
            'due_date' => '2026-11-12', 'status' => 'paid',
        ]);
        $cutiUnpaid = Invoice::create([
            'company_id' => 1, 'customer_id' => $cutiCust->id, 'invoice_number' => 'INV-202612-0001',
            'period_year' => 2026, 'period_month' => 12, 'amount' => 55000, 'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12', 'status' => 'unpaid',
        ]);

        // 3. Janji Bayar: 1 active (>= today) & 1 expired (< today) -> Janji Bayar tab must only show active (1), expired returns to Tunggakan Bulan Lalu
        $activePromiseCust = Customer::create([
            'company_id' => 1, 'area_id' => $this->area->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-003', 'name' => 'Janji Aktif', 'status' => 'active',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $activePromiseCust->id, 'invoice_number' => 'INV-202612-0002',
            'period_year' => 2026, 'period_month' => 12, 'amount' => 130001, 'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12', 'promise_date' => '2027-01-10', 'status' => 'unpaid',
        ]);
        $expiredPromiseCust = Customer::create([
            'company_id' => 1, 'area_id' => $this->area->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-004', 'name' => 'Janji Kadaluarsa', 'status' => 'suspended',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $expiredPromiseCust->id, 'invoice_number' => 'INV-202612-0003',
            'period_year' => 2026, 'period_month' => 12, 'amount' => 130001, 'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12', 'promise_date' => '2026-12-28', 'status' => 'unpaid',
        ]);

        // 4. Upgrade / Downgrade: 1 in Dec 2026 + 1 in Jan 2027 -> Jan 2027 must only show 1!
        $upgCust = Customer::create([
            'company_id' => 1, 'area_id' => $this->area->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-005', 'name' => 'Upgrade User', 'status' => 'active',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $upgCust->id, 'invoice_number' => 'INV-202612-0004',
            'period_year' => 2026, 'period_month' => 12, 'amount' => 150000, 'issued_date' => '2026-12-10',
            'due_date' => '2026-12-12', 'status' => 'paid', 'billing_type' => 'upgrade', 'notes' => 'Upgrade Paket',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $upgCust->id, 'invoice_number' => 'INV-202701-0020',
            'period_year' => 2027, 'period_month' => 1, 'amount' => 166500, 'issued_date' => '2027-01-01',
            'due_date' => '2027-01-12', 'status' => 'unpaid', 'billing_type' => 'upgrade', 'notes' => 'Upgrade Jan',
        ]);

        // 5. New installation activated 1 Jan 2027 (full pascabayar, issued Feb 1 2027) -> MUST appear in Pasang Baru (Bulan Ini)
        $newCust = Customer::create([
            'company_id' => 1, 'area_id' => $this->area->id, 'package_id' => $this->pkg->id,
            'customer_code' => 'CUS-006', 'name' => 'Entin Pasang Baru', 'status' => 'active',
            'activation_date' => '2027-01-01',
        ]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $newCust->id, 'invoice_number' => 'INV-202702-0001',
            'period_year' => 2027, 'period_month' => 1, 'amount' => 130001, 'issued_date' => '2027-02-01',
            'due_date' => '2027-02-12', 'status' => 'unpaid', 'is_prorata' => false, 'billing_type' => 'pascabayar',
        ]);

        // Assert every single one of the 12 tabs has exact badge === table_total parity
        $tabs = ['semua', 'belum_lunas', 'jatuh_tempo', 'piutang', 'lunas', 'prorata', 'pasang_baru', 'upgrade', 'janji_bayar', 'terisolir', 'stop_sementara', 'stop_permanen'];
        $results = [];
        foreach ($tabs as $tab) {
            $props = $this->invokeTab($tab);
            $paginator = $props['invoices'];
            $actualTotal = $paginator->total();
            $badgeCount = $props['stats'][$tab];
            $this->assertSame($badgeCount, $actualTotal, "Badge vs table mismatch on tab [{$tab}]");
            $results[$tab] = ['badge' => $badgeCount, 'items' => $paginator->items()];
        }

        // Verify Stop Sementara deduplicated to 1 customer and picked the unpaid invoice
        $this->assertSame(1, $results['stop_sementara']['badge']);
        $this->assertSame($cutiUnpaid->id, $results['stop_sementara']['items'][0]['id']);

        // Verify Janji Bayar shows ONLY the 1 active commitment (not the expired Dec 28 one)
        $this->assertSame(1, $results['janji_bayar']['badge']);
        $this->assertSame('INV-202612-0002', $results['janji_bayar']['items'][0]['invoice_number']);

        // Verify Upgrade/Downgrade in Jan 2027 shows ONLY Jan 2027 (1), not Dec 2026
        $this->assertSame(1, $results['upgrade']['badge']);
        $this->assertSame('INV-202701-0020', $results['upgrade']['items'][0]['invoice_number']);

        // Verify TIA RUSMIATI is in Daftar Tagihan Jan 2027 and NOT in Pelanggan Prorata Jan 2027
        $daftarNumbers = collect($results['semua']['items'])->pluck('invoice_number')->all();
        $this->assertContains('INV-202701-0019', $daftarNumbers);
        $this->assertNotContains('INV-202702-0001', $daftarNumbers);
        $this->assertSame(0, $results['prorata']['badge']);

        // Verify Pasang Baru (Bulan Ini) shows Entin (#INV-202702-0001) even though issued_date is Feb 1
        $this->assertSame(1, $results['pasang_baru']['badge']);
        $this->assertSame('INV-202702-0001', $results['pasang_baru']['items'][0]['invoice_number']);

        // Verify Tunggakan Bulan Lalu includes cutiUnpaid + expiredPromiseCust (2), excluding activePromise & TIA
        $this->assertSame(2, $results['belum_lunas']['badge']);
    }
}
