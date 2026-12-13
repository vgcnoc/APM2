<?php

namespace Tests\Unit;

use App\Http\Controllers\Auth\RegisterResellerController;
use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\ResellerClientController;
use App\Http\Controllers\ResellerReportController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\ResellerTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\PaymentGatewayService;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class MasterBillerSystemAuditFixTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('session.driver', 'array');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createMinimalSchema();

        $mockRadius = Mockery::mock(RadiusService::class)->shouldIgnoreMissing();
        $mockRadius->shouldReceive('isUsernameTakenAcrossSystem')->andReturn(false);
        $mockRadius->shouldReceive('ensureVoucherProfileGroupSynced')->andReturnNull();
        $mockRadius->shouldReceive('syncVouchers')->andReturnNull();
        $mockRadius->shouldReceive('syncCustomer')->andReturnNull();
        $this->app->instance(RadiusService::class, $mockRadius);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createMinimalSchema(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('PT VIRUZS');
            $table->string('code')->nullable();
            $table->string('brand_name')->nullable();
            $table->string('logo_url')->nullable();
            $table->boolean('is_holding')->default(true);
            $table->string('status')->default('active');
            $table->json('allowed_modules')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('internet_packages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('fee_reseller', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('package_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('customer_code')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('area')->nullable();
            $table->string('identity_photo')->nullable();
            $table->string('status')->default('active');
            $table->string('service_status')->default('berbayar');
            $table->string('billing_type')->default('pascabayar');
            $table->timestamp('billing_isolated_at')->nullable();
            $table->boolean('billing_isolation_pending')->default(false);
            $table->date('suspend_start')->nullable();
            $table->date('suspend_end')->nullable();
            $table->boolean('is_reseller')->default(false);
            $table->date('registration_date')->nullable();
            $table->timestamps();
        });

        Schema::create('resellers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('outlet_name')->nullable();
            $table->decimal('balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('tier')->default('regular');
            $table->boolean('can_sell_vouchers')->nullable()->default(true);
            $table->boolean('can_pay_bills')->nullable()->default(true);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('referral_code')->nullable();
            $table->decimal('override_fee', 15, 2)->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('reseller_id');
            $table->string('type');
            $table->decimal('amount', 15, 2);
            $table->text('description')->nullable();
            $table->string('reference_id')->nullable();
            $table->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('reseller_id');
            $table->decimal('amount', 15, 2);
            $table->string('payment_method')->default('transfer');
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('fee_reseller', 15, 2)->default(0);
            $table->string('duration')->nullable();
            $table->boolean('is_customer_free')->default(false);
            $table->timestamps();
        });

        Schema::create('reseller_voucher_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('voucher_profile_id');
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('voucher_profile_id');
            $table->decimal('sell_price', 12, 2)->nullable();
            $table->decimal('fee_reseller', 12, 2)->nullable();
            $table->unsignedBigInteger('reseller_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('code')->unique();
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->string('buyer_name')->nullable();
            $table->string('buyer_phone')->nullable();
            $table->string('status')->default('available');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_free')->default(false);
            $table->string('payment_method')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('reseller_id')->nullable();
            $table->string('invoice_number');
            $table->decimal('amount', 15, 2)->default(0);
            $table->integer('period_month')->nullable();
            $table->integer('period_year')->nullable();
            $table->string('status')->default('unpaid');
            $table->string('payment_channel')->nullable();
            $table->string('payment_ref')->nullable();
            $table->string('payment_url')->nullable();
            $table->text('payment_gateway_payload')->nullable();
            $table->boolean('is_reseller_balance')->default(false);
            $table->text('notes')->nullable();
            $table->date('issued_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('isolation_at')->nullable();
            $table->date('promise_date')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('payment_method')->default('cash');
            $table->string('payment_channel')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('reference_number')->nullable();
            $table->string('status')->default('verified');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('collected_by')->nullable();
            $table->timestamps();
        });

        Schema::create('incomes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('income_category_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('area')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('income_date')->nullable();
            $table->text('description')->nullable();
            $table->string('source')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('reference_no')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('income_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('color')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('area')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('expense_date')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('color')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('expense_id')->nullable();
            $table->string('transaction_number')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action')->nullable();
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->text('old_values')->nullable();
            $table->text('new_values')->nullable();
            $table->text('description')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
    }

    public function test_standalone_master_biller_can_top_up_and_settle_without_customer_record(): void
    {
        $user = User::create([
            'name' => 'NUDIY',
            'email' => 'nudiy@example.com',
            'phone' => '081234567890',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $master = Reseller::create([
            'customer_id' => null,
            'user_id' => $user->id,
            'outlet_name' => 'NUDIY',
            'balance' => 1000000,
            'tier' => 'master',
            'is_active' => true,
            'status' => 'active',
        ]);

        $this->actingAs($user);

        $pgService = app(PaymentGatewayService::class);
        $result = $pgService->createResellerTopUp($master, 2000000, 'QRIS');

        $this->assertTrue($result['success']);
        $this->assertNotEmpty($result['invoice_id']);

        $invoice = Invoice::findOrFail($result['invoice_id']);
        $this->assertNull($invoice->customer_id);
        $this->assertSame($master->id, (int) $invoice->reseller_id);
        $this->assertTrue((bool) $invoice->is_reseller_balance);

        // Pastikan authorizeInvoiceAccess() mengizinkan reseller mandiri membuka halaman pembayaran miliknya
        $controller = new PaymentGatewayController($pgService);
        $payReq = Request::create('/payment-gateway/pay/' . $invoice->id, 'GET');
        $payReq->setUserResolver(fn () => $user);
        $payResp = $controller->pay($payReq, $invoice);
        $this->assertInstanceOf(\Inertia\Response::class, $payResp);

        // Settle invoice via webhook/simulator — saldo bertambah tepat 1x (idempotent)
        $this->assertTrue($pgService->settleInvoice($invoice, ['channel' => 'QRIS', 'reference' => 'PG-TEST-001']));
        $this->assertTrue($pgService->settleInvoice($invoice->fresh(), ['channel' => 'QRIS', 'reference' => 'PG-TEST-001']));

        $master->refresh();
        $this->assertEquals(3000000.0, (float) $master->balance);
        $this->assertSame(1, ResellerTransaction::where('reseller_id', $master->id)->where('reference_id', 'PG-TEST-001')->count());
        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());

        // Pastikan faktur & mutasi terlihat di /client-area/billing untuk mitra mandiri
        $clientController = new ResellerClientController();
        $billingReq = Request::create('/client-area/billing', 'GET');
        $billingReq->setUserResolver(fn () => $user);
        $billingResp = $clientController->billing($billingReq);
        $props = $this->extractInertiaProps($billingResp);

        $this->assertSame(1, $props['invoices']->total());
        $this->assertSame(1, $props['transactions']->total());
        $this->assertEquals(2000000.0, (float) $props['tx_summary']['total_credit']);
    }

    public function test_inertia_middleware_shares_biller_receipt_and_info_flash_keys(): void
    {
        $request = Request::create('/client-area/biller', 'GET');
        $session = app('session.store');
        $session->start();
        $session->flash('billerReceipt', ['reference_number' => 'LOKET-123']);
        $session->flash('info', 'Tagihan sudah lunas');
        $request->setLaravelSession($session);

        $middleware = new HandleInertiaRequests();
        $shared = $middleware->share($request);

        $this->assertArrayHasKey('billerReceipt', $shared['flash']);
        $this->assertArrayHasKey('info', $shared['flash']);
        $this->assertSame('LOKET-123', ($shared['flash']['billerReceipt'])()['reference_number']);
        $this->assertSame('Tagihan sudah lunas', ($shared['flash']['info'])());
    }

    public function test_demoted_ex_master_does_not_receive_override_royalty(): void
    {
        $exMasterUser = User::create([
            'name' => 'Ex Master',
            'email' => 'exmaster@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $exMaster = Reseller::create([
            'user_id' => $exMasterUser->id,
            'balance' => 100000,
            'tier' => 'regular', // sudah diturunkan dari master ke regular
            'is_active' => true,
            'status' => 'active',
        ]);

        $subUser = User::create([
            'name' => 'Sub Loket',
            'email' => 'sub@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $sub = Reseller::create([
            'user_id' => $subUser->id,
            'parent_id' => $exMaster->id,
            'balance' => 500000,
            'tier' => 'regular',
            'can_pay_bills' => true,
            'is_active' => true,
            'status' => 'active',
        ]);

        $pkg = InternetPackage::create(['name' => 'Paket 20M', 'price' => 150000, 'fee_reseller' => 5000]);
        $customer = Customer::create([
            'customer_code' => 'CUS-9001',
            'name' => 'Warga Uji',
            'package_id' => $pkg->id,
            'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-TEST-9001',
            'amount' => 150000,
            'status' => 'unpaid',
            'is_reseller_balance' => false,
            'period_month' => 12,
            'period_year' => 2026,
            'issued_date' => now(),
            'due_date' => now()->addDays(5),
        ]);

        $this->actingAs($subUser);
        $controller = new ResellerClientController();
        $req = Request::create('/client-area/biller/pay/' . $invoice->id, 'POST');
        $req->setUserResolver(fn () => $subUser);
        $controller->payCustomerInvoice($req, $invoice);

        $exMaster->refresh();
        $this->assertEquals(100000.0, (float) $exMaster->balance);
        $this->assertSame(0, ResellerTransaction::where('reseller_id', $exMaster->id)->where('reference_id', 'like', 'OVR-%')->count());
    }

    public function test_total_downlines_balance_excludes_inactive_or_pending_downlines(): void
    {
        $masterUser = User::create([
            'name' => 'Master NUDIY',
            'email' => 'master2@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $master = Reseller::create([
            'user_id' => $masterUser->id,
            'balance' => 5000000,
            'tier' => 'master',
            'is_active' => true,
            'status' => 'active',
        ]);

        $activeSubUser = User::create([
            'name' => 'Aktif Sub',
            'email' => 'aktifsub@example.com',
            'address' => 'Jl. Merdeka No. 7',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'user_id' => $activeSubUser->id,
            'parent_id' => $master->id,
            'balance' => 250000,
            'tier' => 'regular',
            'is_active' => true,
            'status' => 'active',
        ]);

        $inactiveSubUser = User::create([
            'name' => 'Nonaktif Sub',
            'email' => 'nonaktifsub@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => false,
        ]);
        Reseller::create([
            'user_id' => $inactiveSubUser->id,
            'parent_id' => $master->id,
            'balance' => 999000,
            'tier' => 'regular',
            'is_active' => false,
            'status' => 'pending',
        ]);

        $this->actingAs($masterUser);
        $controller = new ResellerClientController();
        $req = Request::create('/client-area/dashboard', 'GET');
        $req->setUserResolver(fn () => $masterUser);
        $props = $this->extractInertiaProps($controller->dashboard($req));

        $this->assertCount(1, $props['downlines']);
        $this->assertSame('Jl. Merdeka No. 7', $props['downlines'][0]['address']);
        $this->assertEquals(250000.0, (float) $props['total_downlines_balance']);
    }

    public function test_register_reseller_rejects_invalid_referral_code_and_saves_outlet_name_when_valid(): void
    {
        $masterUser = User::create([
            'name' => 'Master Valid',
            'email' => 'mvalid@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $master = Reseller::create([
            'user_id' => $masterUser->id,
            'tier' => 'master',
            'referral_code' => 'MSTR-VALID',
            'is_active' => true,
            'status' => 'active',
        ]);

        $controller = new RegisterResellerController();

        // 1. Kode referral salah harus ditolak dengan ValidationException
        $invalidReq = Request::create('/register-reseller', 'POST', [
            'tier' => 'regular',
            'master_referral_code' => 'MSTR-SALAH',
            'name' => 'Budi',
            'store_name' => 'Berkah Cell',
            'phone' => '081234567801',
            'email' => 'budi1@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'address' => 'Desa Sirnajaya',
            'terms' => '1',
        ]);

        try {
            $controller->store($invalidReq);
            $this->fail('Seharusnya menolak kode referral yang tidak valid.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('master_referral_code', $e->errors());
        }

        // 2. Kode referral valid menyimpan parent_id & outlet_name
        $validReq = Request::create('/register-reseller', 'POST', [
            'tier' => 'regular',
            'master_referral_code' => 'mstr-valid',
            'name' => 'Budi',
            'store_name' => 'Berkah Cell',
            'phone' => '081234567802',
            'email' => 'budi2@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'address' => 'Desa Sirnajaya',
            'terms' => '1',
        ]);
        $controller->store($validReq);

        $created = Reseller::whereHas('user', fn ($u) => $u->where('email', 'budi2@example.com'))->firstOrFail();
        $this->assertSame($master->id, (int) $created->parent_id);
        $this->assertSame('Berkah Cell', $created->outlet_name);
    }

    public function test_financial_report_does_not_double_count_reseller_balance_payments(): void
    {
        $masterUser = User::create([
            'name' => 'Master Finance',
            'email' => 'mfin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $master = Reseller::create([
            'user_id' => $masterUser->id,
            'balance' => 2000000,
            'tier' => 'master',
            'is_active' => true,
            'status' => 'active',
        ]);

        // 1. Top up reseller Rp 2.000.000 (uang kas masuk ke ISP)
        $topUpInv = Invoice::create([
            'customer_id' => null,
            'reseller_id' => $master->id,
            'invoice_number' => 'INV-TOPUP-01',
            'amount' => 2000000,
            'status' => 'paid',
            'is_reseller_balance' => true,
            'issued_date' => now(),
            'due_date' => now(),
            'period_month' => (int) now()->month,
            'period_year' => (int) now()->year,
        ]);
        Payment::create([
            'invoice_id' => $topUpInv->id,
            'customer_id' => null,
            'amount' => 2000000,
            'payment_method' => 'payment_gateway',
            'payment_date' => now(),
            'status' => 'verified',
        ]);

        // 2. Pembayaran tagihan pelanggan Rp 150.000 via saldo loket reseller (BUKAN kas baru!)
        $cust = Customer::create(['customer_code' => 'CUS-100', 'name' => 'Pelanggan A', 'status' => 'active']);
        $custInv = Invoice::create([
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-CUST-01',
            'amount' => 150000,
            'status' => 'paid',
            'is_reseller_balance' => false,
            'issued_date' => now(),
            'due_date' => now(),
            'period_month' => (int) now()->month,
            'period_year' => (int) now()->year,
        ]);
        Payment::create([
            'invoice_id' => $custInv->id,
            'customer_id' => $cust->id,
            'amount' => 150000,
            'payment_method' => 'reseller_balance',
            'payment_date' => now(),
            'status' => 'verified',
        ]);

        // 3. Pembayaran tunai pelanggan langsung Rp 100.000 (kas masuk ke ISP)
        $custInv2 = Invoice::create([
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-CUST-02',
            'amount' => 100000,
            'status' => 'paid',
            'is_reseller_balance' => false,
            'issued_date' => now(),
            'due_date' => now(),
            'period_month' => (int) now()->month,
            'period_year' => (int) now()->year,
        ]);
        Payment::create([
            'invoice_id' => $custInv2->id,
            'customer_id' => $cust->id,
            'amount' => 100000,
            'payment_method' => 'cash',
            'payment_date' => now(),
            'status' => 'verified',
        ]);

        $finController = new FinancialReportController();
        $req = Request::create('/financial-reports', 'GET', [
            'month' => (int) now()->month,
            'year' => (int) now()->year,
        ]);
        $props = $this->extractInertiaProps($finController->index($req));

        $this->assertEquals(100000.0, (float) $props['summary']['omzet_customer']);
        $this->assertEquals(2000000.0, (float) $props['summary']['omzet_reseller']);
        $this->assertEquals(150000.0, (float) $props['summary']['omzet_loket_reseller']);
        // Total omzet kas riil = 2.000.000 + 100.000 = 2.100.000 (BUKAN 2.250.000!)
        $this->assertEquals(2100000.0, (float) $props['summary']['total_omzet']);
    }

    public function test_voucher_profit_uses_snapshot_and_ignores_unused_expired_vouchers(): void
    {
        $user = User::create([
            'name' => 'Reseller Voucher',
            'email' => 'rv@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $reseller = Reseller::create([
            'user_id' => $user->id,
            'balance' => 50000,
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'is_active' => true,
            'status' => 'active',
        ]);

        $profile = VoucherProfile::create([
            'name' => 'Paket 5 Jam',
            'price' => 3000,
            'fee_reseller' => 1000,
        ]);

        // Voucher 1: terjual/dipakai dengan snapshot harga lama (3000 / fee 1000)
        Voucher::create([
            'voucher_profile_id' => $profile->id,
            'sell_price' => 3000,
            'fee_reseller' => 1000,
            'reseller_id' => $reseller->id,
            'code' => 'VCUSED1',
            'username' => 'VCUSED1',
            'password' => 'VCUSED1',
            'status' => 'used',
            'used_at' => now(),
            'is_free' => false,
        ]);

        // Voucher 2: hangus/expired TANPA pernah dipakai (used_at = null) -> TIDAK boleh dihitung untung!
        Voucher::create([
            'voucher_profile_id' => $profile->id,
            'sell_price' => 3000,
            'fee_reseller' => 1000,
            'reseller_id' => $reseller->id,
            'code' => 'VCEXP1',
            'username' => 'VCEXP1',
            'password' => 'VCEXP1',
            'status' => 'expired',
            'used_at' => null,
            'is_free' => false,
        ]);

        // Admin mengubah harga profil di kemudian hari -> histori keuntungan voucher lama TIDAK boleh berubah!
        $profile->update(['price' => 5000, 'fee_reseller' => 2000]);

        $this->actingAs($user);
        $controller = new ResellerClientController();
        $req = Request::create('/client-area/dashboard', 'GET');
        $req->setUserResolver(fn () => $user);
        $props = $this->extractInertiaProps($controller->dashboard($req));

        $this->assertEquals(3000.0, (float) $props['income']);
        $this->assertEquals(1000.0, (float) $props['total_margin']);
    }

    public function test_reseller_report_reconciles_global_and_per_reseller_income_and_filters_standalone_area(): void
    {
        $area = Area::create(['name' => 'Wilayah Timur']);
        $user = User::create([
            'name' => 'Mitra Mandiri Timur',
            'email' => 'timur@example.com',
            'area_id' => $area->id,
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $reseller = Reseller::create([
            'customer_id' => null,
            'user_id' => $user->id,
            'balance' => 1500000,
            'tier' => 'master',
            'is_active' => true,
            'status' => 'active',
        ]);

        // Request 1 sudah punya invoice + payment verified
        $req1 = ResellerBalanceRequest::create([
            'reseller_id' => $reseller->id,
            'amount' => 1000000,
            'payment_method' => 'transfer',
            'status' => 'approved',
        ]);
        $inv1 = Invoice::create([
            'customer_id' => null,
            'reseller_id' => $reseller->id,
            'invoice_number' => 'INV-R1',
            'amount' => 1000000,
            'status' => 'paid',
            'is_reseller_balance' => true,
            'notes' => 'Pembelian Saldo Reseller via Admin. Ref: REQ-' . $req1->id,
            'issued_date' => now(),
            'due_date' => now(),
        ]);
        Payment::create([
            'invoice_id' => $inv1->id,
            'customer_id' => null,
            'amount' => 1000000,
            'payment_method' => 'transfer',
            'payment_date' => now(),
            'status' => 'verified',
        ]);

        // Request 2 adalah direct transfer historis TANPA invoice
        ResellerBalanceRequest::create([
            'reseller_id' => $reseller->id,
            'amount' => 500000,
            'payment_method' => 'cash',
            'status' => 'approved',
        ]);

        // Royalti override
        ResellerTransaction::create([
            'reseller_id' => $reseller->id,
            'type' => 'credit',
            'amount' => 500,
            'description' => 'Royalti Sub-Reseller',
            'reference_id' => 'OVR-101',
        ]);

        $reportController = new ResellerReportController();
        $req = Request::create('/reseller-reports', 'GET', ['area_id' => $area->id]);
        $props = $this->extractInertiaProps($reportController->index($req));

        $this->assertCount(1, $props['resellers']);
        $this->assertEquals(1500000.0, (float) $props['stats']['pemasukan']);
        $this->assertEquals(1500000.0, (float) $props['resellers'][0]['total_paid']);
        $this->assertEquals(500.0, (float) $props['stats']['royalti_override']);
        $this->assertSame('Wilayah Timur', $props['resellers'][0]['area_name']);
    }

    private function extractInertiaProps(\Inertia\Response $response): array
    {
        $ref = new \ReflectionProperty($response, 'props');
        $ref->setAccessible(true);
        return $ref->getValue($response);
    }
}
