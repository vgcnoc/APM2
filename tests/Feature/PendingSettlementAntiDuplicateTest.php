<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerBillingController;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingIsolationService;
use App\Services\InvoicePaymentService;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PendingSettlementAntiDuplicateTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role')->default('admin');
            $table->boolean('is_active')->default(true);
            $table->decimal('incentive_rate', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('customer_code')->nullable();
            $table->string('status')->default('active');
            $table->string('service_status')->default('berbayar');
            $table->unsignedBigInteger('package_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('area')->nullable();
            $table->date('suspend_start')->nullable();
            $table->date('suspend_end')->nullable();
            $table->timestamp('billing_isolated_at')->nullable();
            $table->boolean('billing_isolation_pending')->default(false);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->string('invoice_number');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status')->default('unpaid');
            $table->boolean('is_reseller_balance')->default(false);
            $table->date('issued_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('promise_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('payment_method')->default('cash');
            $table->string('payment_channel')->nullable();
            $table->string('internet_action')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('reference_number')->nullable();
            $table->text('notes')->nullable();
            $table->string('proof_image')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('collected_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role')->nullable();
            $table->string('action')->nullable();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        Schema::create('incentives', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('reference_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('type')->default('auto');
            $table->string('description')->nullable();
            $table->date('incentive_date')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        $adminId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->admin = User::findOrFail($adminId);
        $this->actingAs($this->admin);
    }

    private function makeFixture(string $code = 'ANTI-DUP-1', int $amount = 129750): Invoice
    {
        $customerId = DB::table('customers')->insertGetId([
            'company_id' => 1,
            'name' => 'Untung Fixture',
            'customer_code' => $code,
            'status' => 'active',
            'service_status' => 'berbayar',
            'billing_isolation_pending' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Invoice::withoutGlobalScopes()->findOrFail(DB::table('invoices')->insertGetId([
            'company_id' => 1,
            'customer_id' => $customerId,
            'invoice_number' => $code,
            'amount' => $amount,
            'status' => 'partial',
            'is_reseller_balance' => false,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12',
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function test_invoice_payment_service_blocks_when_pending_settlement_exists(): void
    {
        $invoice = $this->makeFixture('INV-PENDING-BLOCK', 129750);

        $collectorId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'Solehudin',
            'email' => 'solehudin@test.local',
            'role' => 'teknisi',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payments')->insert([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => 100000,
            'payment_method' => 'cash',
            'payment_date' => '2026-12-19',
            'status' => 'verified',
            'collected_by' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payments')->insert([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => 29750,
            'payment_method' => 'cash',
            'payment_date' => '2026-12-28',
            'status' => 'pending',
            'collected_by' => $collectorId,
            'notes' => 'Lunas',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/invoices/' . $invoice->id . '/pay', 'POST', [
            'amount' => 29750,
            'method' => 'cash',
        ]);

        try {
            app(InvoicePaymentService::class)->record($request, $invoice);
            $this->fail('InvoicePaymentService::record must reject payment when a pending settlement exists.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
            $this->assertStringContainsString('MENUNGGU VALIDASI', $e->errors()['amount'][0]);
            $this->assertStringContainsString('Solehudin', $e->errors()['amount'][0]);
        }

        $this->assertSame(2, Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(100000, (int) Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->where('status', 'verified')->sum('amount'));
    }

    public function test_settlement_approve_blocks_when_invoice_is_already_fully_paid(): void
    {
        $invoice = $this->makeFixture('INV-ALREADY-PAID', 129750);
        DB::table('invoices')->where('id', $invoice->id)->update(['status' => 'paid']);

        DB::table('payments')->insert([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => 129750,
            'payment_method' => 'cash',
            'payment_date' => '2026-12-28',
            'status' => 'verified',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pendingId = DB::table('payments')->insertGetId([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => 29750,
            'payment_method' => 'cash',
            'payment_date' => '2026-12-28',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pendingPayment = Payment::withoutGlobalScopes()->findOrFail($pendingId);

        $request = Request::create('/customer-settlements/' . $pendingPayment->id . '/approve', 'POST');
        $request->setUserResolver(fn () => $this->admin);

        app(CustomerBillingController::class)->approve($request, $pendingPayment);

        $this->assertSame('pending', $pendingPayment->fresh()->status);
        $this->assertSame(129750, (int) Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->where('status', 'verified')->sum('amount'));
        $this->assertStringContainsString('Validasi ditolak', (string) session('error'));
    }

    public function test_direct_collect_blocks_overriding_pending_settlement(): void
    {
        $invoice = $this->makeFixture('INV-DIRECT-BLOCK', 129750);

        DB::table('payments')->insert([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => 100000,
            'payment_method' => 'cash',
            'payment_date' => '2026-12-19',
            'status' => 'verified',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payments')->insert([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => 29750,
            'payment_method' => 'cash',
            'payment_date' => '2026-12-28',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/customer-billing/' . $invoice->id . '/collect', 'POST', [
            'amount' => 29750,
            'payment_date' => '2026-12-28',
            'payment_method' => 'cash',
            'is_direct_payment' => true,
        ]);
        $request->setUserResolver(fn () => $this->admin);

        app(CustomerBillingController::class)->collect($request, $invoice);

        $this->assertSame(2, Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->count());
        $this->assertStringContainsString('setoran pending', (string) session('error'));
    }
}
