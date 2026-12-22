<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingIsolationService;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerBillingInternetControlTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->json('enabled_modules')->nullable();
            $t->softDeletes();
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

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('area_user', function (Blueprint $t) {
            $t->unsignedBigInteger('area_id');
            $t->unsignedBigInteger('user_id');
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->decimal('incentive_rate', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->string('phone')->nullable();
            $t->string('status')->default('suspended');
            $t->string('service_status')->nullable();
            $t->boolean('connection_disabled')->default(false);
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->boolean('billing_isolation_pending')->default(false);
            $t->timestamp('billing_manual_active_at')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->timestamps();
        });

        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(150000);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('invoice_number');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->date('promise_date')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->timestamp('payment_date')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('payment_method')->nullable();
            $t->string('payment_channel')->nullable();
            $t->string('internet_action', 16)->nullable();
            $t->string('reference_number')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_image')->nullable();
            $t->string('status')->default('pending');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->nullable();
            $t->string('description')->nullable();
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
            $t->text('status_before')->nullable();
            $t->text('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Pusat', 'is_holding' => true, 'is_active' => true]);
        DB::table('areas')->insert(['id' => 1, 'company_id' => 1, 'name' => 'Area 1']);
        DB::table('packages')->insert(['id' => 1, 'name' => 'Home 20Mbps', 'price' => 166500]);

        DB::table('users')->insert([
            [
                'id' => 1,
                'company_id' => 1,
                'area_id' => 1,
                'name' => 'Super Admin',
                'email' => 'admin@test.local',
                'password' => bcrypt('secret'),
                'role' => 'admin',
                'is_active' => true,
            ],
            [
                'id' => 2,
                'company_id' => 1,
                'area_id' => 1,
                'name' => 'Penagih Lapangan',
                'email' => 'collector@test.local',
                'password' => bcrypt('secret'),
                'role' => 'collector',
                'is_active' => true,
            ],
        ]);

        // Give collector basic collect permission & flush Spatie permission cache
        DB::table('permissions')->insert(['id' => 1, 'name' => 'customer_billing_collect', 'guard_name' => 'web']);
        DB::table('model_has_permissions')->insert(['permission_id' => 1, 'model_type' => User::class, 'model_id' => 2]);
        DB::table('area_user')->insert(['area_id' => 1, 'user_id' => 2]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('customers')->insert([
            'id' => 10,
            'company_id' => 1,
            'area_id' => 1,
            'package_id' => 1,
            'name' => 'Pelanggan Rumah A',
            'customer_code' => 'CUS-100',
            'status' => 'suspended',
            'billing_isolated_at' => now()->subDays(2),
        ]);

        DB::table('invoices')->insert([
            'id' => 100,
            'company_id' => 1,
            'invoice_number' => 'INV-202612-1494',
            'customer_id' => 10,
            'amount' => 166500,
            'status' => 'unpaid',
            'issued_date' => now()->subDays(15)->toDateString(),
            'due_date' => now()->subDays(3)->toDateString(),
            'period_month' => now()->month,
            'period_year' => now()->year,
            'is_reseller_balance' => false,
        ]);

        $radiusMock = \Mockery::mock(RadiusService::class);
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $this->app->instance(RadiusService::class, $radiusMock);

        $this->withoutMiddleware([
            CheckPermission::class,
            EnsureCompanyModule::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
        $this->withoutExceptionHandling();
    }

    public function test_partial_collect_with_internet_on_activates_immediately_and_cancel_reisolates(): void
    {
        $admin = User::findOrFail(1);
        $collector = User::findOrFail(2);
        $customer = Customer::findOrFail(10);

        // 1. Collector collects partial Rp 83.250 with internet_action = 'on' (pending validation)
        $resp = $this->actingAs($collector)
            ->withSession(['active_company_id' => 1])
            ->post('/customer-billing/100/collect', [
                'amount' => 83250,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'notes' => 'Cicil setengah + buka internet',
                'internet_action' => 'on',
            ]);
        $resp->assertRedirect()->assertSessionHas('success');

        $payment = Payment::withoutGlobalScopes()->where('invoice_id', 100)->firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('on', $payment->internet_action);

        // Customer immediately flips to active with billing_manual_active_at protecting current cycle!
        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertNotNull($customer->billing_manual_active_at);

        // Reconcile cron MUST NOT re-isolate customer while billing_manual_active_at protects current overdue!
        app(BillingIsolationService::class)->reconcile($customer);
        $this->assertSame('active', $customer->fresh()->status);

        // 2. Finance CANCELS the pending payment -> billing_manual_active_at cleared & customer AUTO RE-ISOLATES!
        $cancelResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-settlements/{$payment->id}/cancel");
        $cancelResp->assertRedirect()->assertSessionHas('success');

        $customer->refresh();
        $this->assertNull($customer->billing_manual_active_at);
        $this->assertSame('suspended', $customer->status);
    }

    public function test_full_collect_with_explicit_internet_off_stays_isolated_even_after_approval(): void
    {
        $admin = User::findOrFail(1);
        $collector = User::findOrFail(2);
        $customer = Customer::findOrFail(10);

        // Collector submits full payment Rp 166.500 with explicit internet_action = 'off'
        $this->actingAs($collector)
            ->withSession(['active_company_id' => 1])
            ->post('/customer-billing/100/collect', [
                'amount' => 166500,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'notes' => 'Tetap matikan dulu sesuai request',
                'internet_action' => 'off',
            ])->assertRedirect()->assertSessionHas('success');

        $payment = Payment::withoutGlobalScopes()->where('invoice_id', 100)->firstOrFail();
        $this->assertSame('off', $payment->internet_action);
        $this->assertSame('suspended', $customer->fresh()->status);

        // Admin approves in Pelunasan Pelanggan -> invoice becomes paid, verified_by = admin, internet STAYS suspended!
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-settlements/{$payment->id}/approve")
            ->assertRedirect()->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('verified', $payment->status);
        $this->assertSame($admin->id, (int) $payment->verified_by);
        $this->assertSame('paid', Invoice::findOrFail(100)->status);
        $this->assertSame('suspended', $customer->fresh()->status);
    }

    public function test_direct_partial_payment_with_internet_on_activates_and_records_verifier(): void
    {
        $admin = User::findOrFail(1);
        $customer = Customer::findOrFail(10);

        $resp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/customer-billing/100/collect', [
                'amount' => 83250,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'transfer',
                'notes' => 'Bayar sebagian langsung di kantor',
                'is_direct_payment' => true,
                'internet_action' => 'on',
            ]);
        $resp->assertRedirect();
        $this->assertNull(session('error'), 'Unexpected error: ' . (string) session('error'));
        $resp->assertSessionHas('success');

        $payment = Payment::withoutGlobalScopes()->where('invoice_id', 100)->firstOrFail();
        $this->assertSame('verified', $payment->status);
        $this->assertSame($admin->id, (int) $payment->verified_by);
        $this->assertSame('on', $payment->internet_action);
        $this->assertSame('partial', Invoice::findOrFail(100)->status);
        $this->assertSame('active', $customer->fresh()->status);
        $this->assertNotNull($customer->fresh()->billing_manual_active_at);
    }
}
