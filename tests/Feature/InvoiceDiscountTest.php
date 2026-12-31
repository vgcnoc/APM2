<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingIsolationService;
use App\Services\InvoicePaymentService;
use App\Services\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvoiceDiscountTest extends TestCase
{
    private User $admin;
    private Customer $customer;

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
        ]);
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 16, 0, 0, 'Asia/Jakarta'));

        // Mock BillingIsolationService so unit tests never touch MikroTik/RADIUS
        $isolationMock = $this->createMock(BillingIsolationService::class);
        $isolationMock->method('connectionState')->willReturn(['state' => 'enabled', 'pending' => false]);
        $isolationMock->method('setConnectionForBilling')->willReturn(['state' => 'enabled', 'pending' => false]);
        $this->app->instance(BillingIsolationService::class, $isolationMock);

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
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('status')->default('active');
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->default(12);
            $t->integer('period_year')->default(2026);
            $t->unsignedBigInteger('amount')->default(0);
            $t->unsignedBigInteger('original_amount')->nullable();
            $t->unsignedBigInteger('discount_amount')->default(0);
            $t->string('discount_reason', 255)->nullable();
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('billing_type')->nullable();
            $t->text('notes')->nullable();
            $t->dateTime('wa_paid_notified_at')->nullable();
            $t->integer('wa_paid_attempts')->default(0);
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('amount')->default(0);
            $t->unsignedBigInteger('discount_amount')->default(0);
            $t->string('discount_reason', 255)->nullable();
            $t->string('payment_method')->default('cash');
            $t->string('payment_channel')->nullable();
            $t->string('internet_action')->nullable();
            $t->date('payment_date')->nullable();
            $t->string('reference_number')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_image')->nullable();
            $t->string('status')->default('verified');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('invoice_payment_requests', function (Blueprint $t) {
            $t->id();
            $t->string('request_key')->unique();
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('fingerprint', 64);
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
        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('reference_id')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'PT VIRUZS']);

        $this->admin = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'is_active' => true,
        ]));
        $this->customer = Customer::findOrFail(DB::table('customers')->insertGetId([
            'company_id' => 1,
            'customer_code' => 'CUS-009999',
            'name' => 'Pelanggan Uji Diskon',
            'phone' => '081234567890',
            'status' => 'active',
        ]));

        $this->actingAs($this->admin)->withSession(['active_company_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeInvoice(int $amount = 165000, string $number = 'INV-202612-9001'): Invoice
    {
        return Invoice::findOrFail(DB::table('invoices')->insertGetId([
            'company_id' => 1,
            'customer_id' => $this->customer->id,
            'invoice_number' => $number,
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => $amount,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
        ]));
    }

    public function test_nominal_discount_full_settlement_and_rollback_restore_original_amount(): void
    {
        $invoice = $this->makeInvoice(165000);

        $req = Request::create("/invoices/{$invoice->id}/pay", 'POST', [
            'amount' => 150000,
            'method' => 'cash',
            'payment_date' => '2026-12-31',
            'discount_type' => 'nominal',
            'discount_value' => 15000,
            'discount_reason' => 'Kompensasi Gangguan',
            'request_key' => (string) Str::uuid(),
        ]);

        $res = app(InvoicePaymentService::class)->record($req, $invoice);
        $this->assertFalse($res['duplicate']);
        $this->assertSame(15000, $res['discount_applied']);

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(165000, (int) $invoice->original_amount);
        $this->assertSame(15000, (int) $invoice->discount_amount);
        $this->assertSame('Kompensasi Gangguan', $invoice->discount_reason);
        $this->assertSame(150000, (int) $invoice->amount);
        $this->assertSame(150000, $invoice->total_paid);
        $this->assertSame(0, $invoice->remaining);

        $payment = Payment::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame(150000, (int) $payment->amount);
        $this->assertSame(15000, (int) $payment->discount_amount);
        $this->assertSame('Kompensasi Gangguan', $payment->discount_reason);

        // Rollback must delete payment AND restore original pre-discount amount cleanly!
        app(InvoiceController::class)->rollback($invoice);
        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(165000, (int) $invoice->amount);
        $this->assertNull($invoice->original_amount);
        $this->assertSame(0, (int) $invoice->discount_amount);
        $this->assertNull($invoice->discount_reason);
        $this->assertSame(0, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_percentage_discount_and_100_percent_free_settlement(): void
    {
        // 1) Percentage 10% on Rp 200.000 -> Rp 20.000 discount, Rp 180.000 net
        $invPct = $this->makeInvoice(200000, 'INV-202612-9002');
        $reqPct = Request::create("/invoices/{$invPct->id}/pay", 'POST', [
            'amount' => 180000,
            'method' => 'transfer',
            'payment_date' => '2026-12-31',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'discount_reason' => 'Promo Loyalitas',
        ]);
        app(InvoicePaymentService::class)->record($reqPct, $invPct);
        $invPct->refresh();
        $this->assertSame('paid', $invPct->status);
        $this->assertSame(200000, (int) $invPct->original_amount);
        $this->assertSame(20000, (int) $invPct->discount_amount);
        $this->assertSame(180000, (int) $invPct->amount);

        // 2) 100% Free Discount on Rp 165.000 -> Rp 0 cash, status paid, stays paid after syncInvoiceStatus()
        $invFree = $this->makeInvoice(165000, 'INV-202612-9003');
        $reqFree = Request::create("/invoices/{$invFree->id}/pay", 'POST', [
            'amount' => 0,
            'method' => 'discount',
            'payment_date' => '2026-12-31',
            'discount_type' => 'percent',
            'discount_value' => 100,
            'discount_reason' => 'Bebas Tagihan Kompensasi',
        ]);
        app(InvoicePaymentService::class)->record($reqFree, $invFree);
        $invFree->refresh();
        $this->assertSame('paid', $invFree->status);
        $this->assertSame(165000, (int) $invFree->original_amount);
        $this->assertSame(165000, (int) $invFree->discount_amount);
        $this->assertSame(0, (int) $invFree->amount);

        $freePay = Payment::where('invoice_id', $invFree->id)->firstOrFail();
        $this->assertSame(0, (int) $freePay->amount);
        $this->assertSame('discount', $freePay->payment_method);
        $this->assertSame(165000, (int) $freePay->discount_amount);

        // Re-running syncInvoiceStatus must keep 100%-discounted invoice paid!
        $freePay->syncInvoiceStatus();
        $invFree->refresh();
        $this->assertSame('paid', $invFree->status);
    }

    public function test_partial_payment_with_discount_then_final_settlement_without_double_discount(): void
    {
        $invoice = $this->makeInvoice(165000, 'INV-202612-9004');

        // Step 1: Give Rp 15.000 discount (net 150.000) and pay partial Rp 50.000 -> remaining 100.000
        app(InvoicePaymentService::class)->record(Request::create("/invoices/{$invoice->id}/pay", 'POST', [
            'amount' => 50000,
            'method' => 'cash',
            'payment_date' => '2026-12-20',
            'discount_type' => 'nominal',
            'discount_value' => 15000,
            'discount_reason' => 'Keringanan Bayar',
        ]), $invoice);

        $invoice->refresh();
        $this->assertSame('partial', $invoice->status);
        $this->assertSame(165000, (int) $invoice->original_amount);
        $this->assertSame(15000, (int) $invoice->discount_amount);
        $this->assertSame(150000, (int) $invoice->amount);
        $this->assertSame(100000, $invoice->remaining);

        // Step 2: Pay remaining Rp 100.000 with no extra discount -> paid cleanly
        app(InvoicePaymentService::class)->record(Request::create("/invoices/{$invoice->id}/pay", 'POST', [
            'amount' => 100000,
            'method' => 'cash',
            'payment_date' => '2026-12-31',
        ]), $invoice);

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(15000, (int) $invoice->discount_amount);
        $this->assertSame(150000, (int) $invoice->amount);
        $this->assertSame(150000, $invoice->total_paid);
        $this->assertSame(0, $invoice->remaining);
    }

    public function test_validation_rejects_excessive_discount_zero_cash_on_non_zero_net_and_idempotency_mismatch(): void
    {
        $invoice = $this->makeInvoice(165000, 'INV-202612-9005');

        // 1) Discount > remaining must be rejected
        try {
            app(InvoicePaymentService::class)->record(Request::create("/invoices/{$invoice->id}/pay", 'POST', [
                'amount' => 0,
                'method' => 'cash',
                'discount_type' => 'nominal',
                'discount_value' => 200000,
            ]), $invoice);
            $this->fail('Expected ValidationException when discount exceeds remaining');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('discount_value', $e->errors());
        }

        // 2) Amount = 0 while net remaining > 0 must be rejected
        try {
            app(InvoicePaymentService::class)->record(Request::create("/invoices/{$invoice->id}/pay", 'POST', [
                'amount' => 0,
                'method' => 'cash',
                'discount_type' => 'nominal',
                'discount_value' => 15000,
            ]), $invoice);
            $this->fail('Expected ValidationException when amount is 0 and net remaining > 0');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        // DB remains clean after failed validations
        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(165000, (int) $invoice->amount);
        $this->assertSame(0, (int) $invoice->discount_amount);

        // 3) Idempotency fingerprint checks discount changes
        $key = (string) Str::uuid();
        $first = app(InvoicePaymentService::class)->record(Request::create("/invoices/{$invoice->id}/pay", 'POST', [
            'amount' => 150000,
            'method' => 'cash',
            'discount_type' => 'nominal',
            'discount_value' => 15000,
            'discount_reason' => 'Promo',
            'request_key' => $key,
        ]), $invoice);
        $this->assertFalse($first['duplicate']);

        $replay = app(InvoicePaymentService::class)->record(Request::create("/invoices/{$invoice->id}/pay", 'POST', [
            'amount' => 150000,
            'method' => 'cash',
            'discount_type' => 'nominal',
            'discount_value' => 15000,
            'discount_reason' => 'Promo',
            'request_key' => $key,
        ]), $invoice);
        $this->assertTrue($replay['duplicate']);

        // 4) WhatsApp renderMessage supports {diskon} and Rp 0 paid_amount cleanly
        $rendered = WhatsAppGatewayService::renderMessage(
            "Diskon: -{diskon}\nDibayar: {nominal_bayar}",
            ['discount_amount' => 165000, 'paid_amount' => 0, 'unpaid_amount' => 0]
        );
        $this->assertStringContainsString('Diskon: -Rp 165.000', $rendered);
        $this->assertStringContainsString('Dibayar: Rp 0', $rendered);
    }
}
