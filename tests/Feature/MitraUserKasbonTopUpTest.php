<?php

namespace Tests\Feature;

use App\Http\Controllers\ResellerBalanceRequestController;
use App\Http\Controllers\ResellerBillingController;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MitraUserKasbonTopUpTest extends TestCase
{
    private User $admin;
    private Reseller $mitraUser;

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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('is_reseller')->default(false);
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

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('duration')->nullable();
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
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('status_before')->nullable();
            $t->text('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Pusat', 'is_holding' => true, 'is_active' => true]);
        DB::table('areas')->insert(['id' => 5, 'company_id' => 1, 'name' => 'BC 2']);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $mitraUserLogin = User::create([
            'company_id' => 1,
            'area_id' => 5,
            'name' => 'Anwarkoma (jualanbaso)',
            'email' => 'anwar@test.local',
            'phone' => '085723644974',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $this->mitraUser = Reseller::create([
            'company_id' => 1,
            'user_id' => $mitraUserLogin->id,
            'customer_id' => null,
            'outlet_name' => 'jualanbaso',
            'balance' => 0,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => false,
        ]);
    }

    public function test_admin_can_top_up_mitra_user_via_kasbon_and_manage_billing(): void
    {
        $this->withoutExceptionHandling();
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
        ]);
        Auth::login($this->admin);
        app()->instance('forced_company_id', 1);

        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $tomorrow = Carbon::tomorrow('Asia/Jakarta')->toDateString();

        // 1. Admin top-up Mitra User (customer_id = null) via Kasbon
        $req = Request::create('/reseller-requests', 'POST', [
            'reseller_id' => $this->mitraUser->id,
            'amount' => 50000,
            'payment_method' => 'kasbon',
            'order_date' => $today,
            'due_date' => $tomorrow,
            'notes' => 'Kasbon saldo Mitra User',
        ]);
        $req->setUserResolver(fn () => $this->admin);

        app(ResellerBalanceRequestController::class)->store($req);

        $this->mitraUser->refresh();
        $this->assertEquals(50000.0, (float) $this->mitraUser->balance);

        $invoice = Invoice::where('reseller_id', $this->mitraUser->id)
            ->where('is_reseller_balance', true)
            ->first();
        $this->assertNotNull($invoice);
        $this->assertNull($invoice->customer_id);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(1, ResellerTransaction::where('reseller_id', $this->mitraUser->id)->where('type', 'credit')->count());

        // 2. Penagihan Reseller harus menampilkan invoice Mitra User (termasuk filter area & search nama)
        $this->actingAs($this->admin)
            ->get('/reseller-billing?tab=issued_today&area_id=5&search=jualanbaso')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ResellerBilling/Index')
                ->where('stats.issued_today.count', 1)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.display_name', 'jualanbaso')
            );

        // 3. Pelunasan Reseller harus menampilkan nama/outlet Mitra User tanpa customer_id
        Payment::create([
            'company_id' => 1,
            'invoice_id' => $invoice->id,
            'customer_id' => null,
            'payment_date' => now('Asia/Jakarta'),
            'amount' => 50000,
            'payment_method' => 'cash',
            'status' => 'pending',
            'collected_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get('/reseller-settlements?tab=pending&area_id=5&search=jualanbaso')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ResellerBilling/Settlements')
                ->where('stats.pending_kasbon_count', 1)
                ->has('payments.data', 1)
                ->where('payments.data.0.reseller_name', 'jualanbaso')
                ->where('payments.data.0.reseller_code', 'MITRA-' . $this->mitraUser->id)
            );

        // 4. Pembatalan tagihan kasbon dengan adjust_balance=true tetap menarik saldo Mitra User
        $destroyReq = Request::create('/reseller-billing/' . $invoice->id, 'DELETE', [
            'adjust_balance' => true,
        ]);
        $destroyReq->setUserResolver(fn () => $this->admin);
        app(ResellerBillingController::class)->destroy($destroyReq, $invoice);

        $this->mitraUser->refresh();
        $this->assertEquals(0.0, (float) $this->mitraUser->balance);
        $this->assertNull(Invoice::find($invoice->id));
    }
}
