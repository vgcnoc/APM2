<?php

namespace Tests\Feature;

use App\Http\Controllers\ResellerBalanceRequestController;
use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Support\ResellerDepositPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResellerMinimumDepositEnforcementTest extends TestCase
{
    private User $staff;
    private Reseller $master;
    private Reseller $billerReseller;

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

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('tier')->default('regular');
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->decimal('amount', 12, 2);
            $t->string('payment_method')->default('transfer');
            $t->date('order_date')->nullable();
            $t->date('due_date')->nullable();
            $t->string('status')->default('pending');
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('type');
            $t->decimal('amount', 12, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->unsignedInteger('period_month')->nullable();
            $t->unsignedInteger('period_year')->nullable();
            $t->integer('amount')->default(0);
            $t->date('due_date')->nullable();
            $t->date('issued_date')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->timestamp('isolation_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->integer('amount')->default(0);
            $t->string('payment_method')->nullable();
            $t->string('payment_channel')->nullable();
            $t->date('payment_date')->nullable();
            $t->string('reference_number')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_image')->nullable();
            $t->string('status')->default('verified');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('kasbon_invoice_id')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->string('payment_method')->nullable();
            $t->timestamps();
        });

        Schema::create('incomes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('description')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->date('date')->nullable();
            $t->string('category')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Setting::clearCache();
        Setting::set('reseller_min_deposit_biller_reseller', '300000');
        Setting::set('reseller_min_deposit_master', '1000000');

        $this->staff = User::create([
            'company_id' => 1,
            'name' => 'Karyawan Admin',
            'email' => 'karyawan@example.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);

        $masterUser = User::create([
            'company_id' => 1,
            'name' => 'Master Agen',
            'email' => 'master@example.com',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
        ]);

        $billerUser = User::create([
            'company_id' => 1,
            'name' => 'Loket Biller Reseller',
            'email' => 'biller@example.com',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
        ]);

        $this->master = Reseller::create([
            'company_id' => 1,
            'user_id' => $masterUser->id,
            'outlet_name' => 'Master Cell',
            'balance' => 5000000,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'master',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
        ]);

        $this->billerReseller = Reseller::create([
            'company_id' => 1,
            'user_id' => $billerUser->id,
            'outlet_name' => 'Biller Plus Cell',
            'balance' => 100000,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
        ]);
    }

    public function test_employee_topup_below_configured_minimum_is_rejected_and_meets_minimum_succeeds(): void
    {
        Auth::login($this->staff);
        $controller = app(ResellerBalanceRequestController::class);

        // 1. Biller + Reseller minimal Rp 300.000, karyawan coba input Rp 150.000 -> DITOLAK
        $reqLow = Request::create('/reseller-requests', 'POST', [
            'reseller_id' => $this->billerReseller->id,
            'amount' => 150000,
            'payment_method' => 'transfer',
            'order_date' => now()->toDateString(),
        ]);
        $respLow = $controller->store($reqLow);
        $this->assertTrue(session()->has('errors') || str_contains((string) $respLow->getSession()?->get('error'), 'Minimal pengisian saldo'));
        $this->assertEquals(100000, (float) $this->billerReseller->fresh()->balance);
        $this->assertSame(0, ResellerBalanceRequest::count());

        // 2. Karyawan input Rp 300.000 (sesuai minimal) -> BERHASIL
        $reqOk = Request::create('/reseller-requests', 'POST', [
            'reseller_id' => $this->billerReseller->id,
            'amount' => 300000,
            'payment_method' => 'transfer',
            'order_date' => now()->toDateString(),
        ]);
        $controller->store($reqOk);
        $this->assertEquals(400000, (float) $this->billerReseller->fresh()->balance);
        $this->assertSame(1, ResellerBalanceRequest::count());

        // Verifikasi nama akun pembuat tercatat pada balance request & mutasi saldo
        $savedReq = ResellerBalanceRequest::with('creator')->firstOrFail();
        $this->assertSame($this->staff->id, (int) $savedReq->created_by);
        $this->assertSame('Karyawan Admin', $savedReq->creator?->name);

        $savedTx = \App\Models\ResellerTransaction::with('creator')->firstOrFail();
        $this->assertSame($this->staff->id, (int) $savedTx->created_by);
        $this->assertSame('Karyawan Admin', $savedTx->creator?->name);
        $this->assertStringContainsString('oleh Karyawan Admin', (string) $savedTx->description);
    }

    public function test_employee_correction_update_below_configured_minimum_is_rejected(): void
    {
        Auth::login($this->staff);
        $controller = app(ResellerBalanceRequestController::class);

        $balanceRequest = ResellerBalanceRequest::create([
            'company_id' => 1,
            'reseller_id' => $this->billerReseller->id,
            'amount' => 300000,
            'payment_method' => 'transfer',
            'order_date' => now()->toDateString(),
            'status' => 'approved',
            'approved_by' => $this->staff->id,
        ]);

        // Koreksi turun ke Rp 200.000 (di bawah minimal Rp 300.000 untuk Biller + Reseller) -> DITOLAK
        $reqLow = Request::create('/reseller-requests/' . $balanceRequest->id, 'PUT', [
            'amount' => 200000,
            'payment_method' => 'transfer',
            'reason' => 'Tes koreksi bawah minimal',
        ]);
        $respLow = $controller->update($reqLow, $balanceRequest);
        $this->assertTrue(session()->has('errors') || str_contains((string) $respLow->getSession()?->get('error'), 'Minimal pengisian saldo'));
        $this->assertEquals(300000, (float) $balanceRequest->fresh()->amount);
        $this->assertEquals(100000, (float) $this->billerReseller->fresh()->balance);
    }
}
