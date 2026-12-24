<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ResellerBillingDueLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('domain')->nullable();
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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_reseller')->default(true);
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('tier')->default('regular');
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(false);
            $t->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->decimal('amount', 15, 2);
            $t->string('payment_method')->default('kasbon');
            $t->date('order_date')->nullable();
            $t->date('due_date')->nullable();
            $t->string('status')->default('approved');
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('type');
            $t->decimal('amount', 15, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('invoice_number')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->date('promise_date')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->boolean('is_reseller_balance')->default(true);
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
            $t->text('notes')->nullable();
            $t->string('status')->default('verified');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('kasbon_invoice_id')->nullable();
            $t->decimal('sell_price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('code')->nullable();
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_free')->default(false);
            $t->string('payment_method')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->decimal('consignment_paid_amount', 15, 2)->default(0);
            $t->timestamp('consignment_settled_at')->nullable();
            $t->timestamps();
        });

        Schema::create('consignment_settlements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->decimal('amount', 15, 2);
            $t->string('payment_channel', 32)->default('cash');
            $t->string('status', 24)->default('verified');
            $t->timestamp('settled_at');
            $t->unsignedBigInteger('settled_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->unsignedInteger('voucher_count')->default(0);
            $t->boolean('is_partial')->default(false);
            $t->decimal('remaining_after', 15, 2)->default(0);
            $t->json('allocations')->nullable();
            $t->string('notes', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('duration')->nullable();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Pusat', 'is_holding' => true, 'is_active' => true]);
        DB::table('areas')->insert(['id' => 1, 'company_id' => 1, 'name' => 'BC 1']);
        DB::table('users')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        DB::table('customers')->insert([
            'id' => 10,
            'company_id' => 1,
            'area_id' => 1,
            'name' => 'Reseller Uji Tempo',
            'customer_code' => 'CUS-900',
            'phone' => '628111111111',
            'is_reseller' => true,
        ]);
        DB::table('resellers')->insert([
            'id' => 20,
            'company_id' => 1,
            'customer_id' => 10,
            'outlet_name' => 'Konter Uji Tempo',
            'balance' => 0,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'regular',
        ]);

        $this->withoutMiddleware([
            CheckPermission::class,
            EnsureCompanyModule::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_kasbon_automatically_transitions_from_upcoming_to_due_today_to_overdue(): void
    {
        $admin = User::findOrFail(1);

        // Day 1: 2026-12-22 10:00 WIB — Admin tops up Kasbon Rp 100.000, due tomorrow (2026-12-23)
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/reseller-requests', [
                'reseller_id' => 20,
                'amount' => 100000,
                'payment_method' => 'kasbon',
                'order_date' => '2026-12-22',
                'due_date' => '2026-12-23',
                'notes' => 'Isi saldo kasbon besok bayar',
            ])->assertRedirect()->assertSessionHas('success');

        $inv = Invoice::withoutGlobalScopes()->where('reseller_id', 20)->firstOrFail();
        $this->assertSame('2026-12-22', $inv->issued_date->toDateString());
        $this->assertSame('2026-12-23', $inv->due_date->toDateString());

        // Check Day 1 (2026-12-22): MUST be in `issued_today` (Isi Saldo Hari Ini) and NOT merged into `upcoming` (Berjalan / H-1)!
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=issued_today')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ResellerBilling/Index')
                ->where('stats.issued_today.count', 1)
                ->where('stats.upcoming.count', 0)
                ->where('stats.due_today.count', 0)
                ->where('stats.overdue.count', 0)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.due_stage', 'due_tomorrow')
                ->where('invoices.data.0.due_diff_days', 1)
                ->where('invoices.data.0.is_issued_today', true)
            );

        // Verify `upcoming` (H-1) returns 0 rows on Day 1
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=upcoming')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('invoices.data', 0)
            );

        // Day 2: 2026-12-23 00:05 WIB — AUTOMATICALLY moves to `due_today` (Jatuh Tempo Hari Ini)!
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 0, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=due_today')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.issued_today.count', 0)
                ->where('stats.upcoming.count', 0)
                ->where('stats.due_today.count', 1)
                ->where('stats.overdue.count', 0)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.due_stage', 'due_today')
                ->where('invoices.data.0.due_diff_days', 0)
            );

        // Day 3: 2026-12-24 00:05 WIB — AUTOMATICALLY moves to `overdue` (Menunggak 1 hari)!
        Carbon::setTestNow(Carbon::create(2026, 12, 24, 0, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=overdue')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.issued_today.count', 0)
                ->where('stats.upcoming.count', 0)
                ->where('stats.due_today.count', 0)
                ->where('stats.overdue.count', 1)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.due_stage', 'overdue')
                ->where('invoices.data.0.due_diff_days', -1)
            );

        // Day 3: Pay invoice -> disappears from overdue/due_today/upcoming & lands in `paid`
        $inv->update(['status' => 'paid']);
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=overdue')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.issued_today.count', 0)
                ->where('stats.upcoming.count', 0)
                ->where('stats.due_today.count', 0)
                ->where('stats.overdue.count', 0)
                ->where('stats.paid.count', 1)
                ->has('invoices.data', 0)
            );
    }

    public function test_kasbon_two_days_due_moves_from_issued_today_to_h1_upcoming_then_due_today(): void
    {
        $admin = User::findOrFail(1);

        // Day 1: 2026-12-24 — Admin tops up Kasbon, due 2026-12-26 (+2 days)
        Carbon::setTestNow(Carbon::create(2026, 12, 24, 14, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/reseller-requests', [
                'reseller_id' => 20,
                'amount' => 50000,
                'payment_method' => 'kasbon',
                'order_date' => '2026-12-24',
                'due_date' => '2026-12-26',
                'notes' => 'Isi saldo 2 hari tempo',
            ])->assertRedirect()->assertSessionHas('success');

        // Day 1 (24 Des): Isi Saldo Hari Ini = 1, Berjalan / H-1 = 0
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=issued_today')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.issued_today.count', 1)
                ->where('stats.upcoming.count', 0)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.is_issued_today', true)
                ->where('invoices.data.0.due_diff_days', 2)
            );

        // Day 2 (25 Des): Isi Saldo Hari Ini = 0, Berjalan / H-1 = 1 (tomorrow_count = 1)
        Carbon::setTestNow(Carbon::create(2026, 12, 25, 0, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=upcoming')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.issued_today.count', 0)
                ->where('stats.upcoming.count', 1)
                ->where('stats.upcoming.tomorrow_count', 1)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.due_stage', 'due_tomorrow')
                ->where('invoices.data.0.due_diff_days', 1)
                ->where('invoices.data.0.is_issued_today', false)
            );

        // Day 3 (26 Des): Jatuh Tempo = 1
        Carbon::setTestNow(Carbon::create(2026, 12, 26, 0, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->get('/reseller-billing?tab=due_today')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.issued_today.count', 0)
                ->where('stats.upcoming.count', 0)
                ->where('stats.due_today.count', 1)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.due_stage', 'due_today')
            );
    }
}
