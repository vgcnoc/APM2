<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class CollectorResellerBillingAreaScopeTest extends TestCase
{
    private User $collector;
    private User $csArea2;
    private User $csArea9;
    private Invoice $systemDueTodayArea2;
    private Invoice $systemUpcomingNoCreator;
    private Invoice $mitraNoAreaIssuedToday;
    private Invoice $customerArea2IssuedToday;
    private Invoice $customerArea9DueToday;
    private Invoice $systemDueTodayArea9;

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
            $t->json('accessible_areas')->nullable();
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
            $t->date('registration_date')->nullable();
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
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

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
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

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('duration')->nullable();
            $t->boolean('require_kasbon')->default(false);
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

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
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
        DB::table('areas')->insert([
            ['id' => 2, 'company_id' => 1, 'name' => 'BC 1'],
            ['id' => 9, 'company_id' => 1, 'name' => 'BC 9'],
        ]);

        $this->collector = User::create([
            'company_id' => 1,
            'area_id' => 2,
            'accessible_areas' => [2],
            'name' => 'Ujang Mulyana',
            'email' => 'ujang@test.local',
            'password' => bcrypt('secret'),
            'role' => 'kolektor & sales',
            'is_active' => true,
        ]);

        $this->csArea2 = User::create([
            'company_id' => 1,
            'area_id' => 2,
            'name' => 'Hikmah Area 2',
            'email' => 'hikmah@test.local',
            'password' => bcrypt('secret'),
            'role' => 'staff',
            'is_active' => true,
        ]);

        $this->csArea9 = User::create([
            'company_id' => 1,
            'area_id' => 9,
            'name' => 'CS Area 9',
            'email' => 'cs9@test.local',
            'password' => bcrypt('secret'),
            'role' => 'staff',
            'is_active' => true,
        ]);

        $mitraNoAreaUser = User::create([
            'company_id' => 1,
            'area_id' => null,
            'name' => 'Anwarkoma',
            'email' => 'anwar@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $mitraNoArea = Reseller::create([
            'company_id' => 1,
            'user_id' => $mitraNoAreaUser->id,
            'customer_id' => null,
            'outlet_name' => 'jualanbaso',
            'balance' => 20000,
            'is_active' => true,
        ]);

        $custArea2 = Customer::create([
            'company_id' => 1,
            'area_id' => 2,
            'name' => 'Reseller Area 2',
            'customer_code' => 'RES-002',
            'is_reseller' => true,
        ]);

        $custArea9 = Customer::create([
            'company_id' => 1,
            'area_id' => 9,
            'name' => 'Reseller Area 9',
            'customer_code' => 'RES-009',
            'is_reseller' => true,
        ]);

        $profile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '30 DAYS',
            'price' => 30000,
            'fee_reseller' => 0,
            'duration' => '30d',
            'require_kasbon' => true,
        ]);

        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $yesterday = Carbon::yesterday('Asia/Jakarta')->toDateString();
        $tomorrow = Carbon::tomorrow('Asia/Jakarta')->toDateString();

        // 1. System Kasbon created by Area 2 CS, due today (should appear in due_today for collector)
        $this->systemDueTodayArea2 = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-SYS-AREA2',
            'customer_id' => null,
            'reseller_id' => null,
            'amount' => 30000,
            'status' => 'unpaid',
            'issued_date' => $yesterday,
            'due_date' => $today,
            'is_reseller_balance' => true,
            'notes' => 'Kasbon Voucher System VC7KFZ6',
        ]);
        Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'created_by' => $this->csArea2->id,
            'kasbon_invoice_id' => $this->systemDueTodayArea2->id,
            'code' => 'VC7KFZ6',
            'buyer_name' => 'saepul',
            'payment_method' => 'kasbon',
        ]);

        // 2. Legacy System Kasbon with created_by = null, due tomorrow (should appear in upcoming for collector when no explicit area filter is selected)
        $this->systemUpcomingNoCreator = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-SYS-NOCREATOR',
            'customer_id' => null,
            'reseller_id' => null,
            'amount' => 30000,
            'status' => 'unpaid',
            'issued_date' => $yesterday,
            'due_date' => $tomorrow,
            'is_reseller_balance' => true,
            'notes' => 'Kasbon Voucher System R5678',
        ]);
        Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'created_by' => null,
            'kasbon_invoice_id' => $this->systemUpcomingNoCreator->id,
            'code' => 'R5678',
            'buyer_name' => 'legacy',
            'payment_method' => 'kasbon',
        ]);

        // 3. Mitra User (customer_id = null, user.area_id = null) issued today
        $this->mitraNoAreaIssuedToday = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-MITRA-NOAREA',
            'customer_id' => null,
            'reseller_id' => $mitraNoArea->id,
            'amount' => 20000,
            'status' => 'unpaid',
            'issued_date' => $today,
            'due_date' => Carbon::today('Asia/Jakarta')->addDays(2)->toDateString(),
            'is_reseller_balance' => true,
            'notes' => 'Top Up Kasbon Reseller (Mitra User)',
        ]);

        // 4. Normal Area 2 Reseller issued today
        $this->customerArea2IssuedToday = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-CUST-AREA2',
            'customer_id' => $custArea2->id,
            'amount' => 50000,
            'status' => 'unpaid',
            'issued_date' => $today,
            'due_date' => Carbon::today('Asia/Jakarta')->addDays(2)->toDateString(),
            'is_reseller_balance' => true,
        ]);

        // 5. Area 9 Customer due today (must NOT be visible to Area 2 collector)
        $this->customerArea9DueToday = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-CUST-AREA9',
            'customer_id' => $custArea9->id,
            'amount' => 75000,
            'status' => 'unpaid',
            'issued_date' => $yesterday,
            'due_date' => $today,
            'is_reseller_balance' => true,
        ]);

        // 6. System Kasbon created by Area 9 CS, due today (must NOT be visible to Area 2 collector)
        $this->systemDueTodayArea9 = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-SYS-AREA9',
            'customer_id' => null,
            'reseller_id' => null,
            'amount' => 30000,
            'status' => 'unpaid',
            'issued_date' => $yesterday,
            'due_date' => $today,
            'is_reseller_balance' => true,
            'notes' => 'Kasbon Voucher System AREA9',
        ]);
        Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'created_by' => $this->csArea9->id,
            'kasbon_invoice_id' => $this->systemDueTodayArea9->id,
            'code' => 'AREA9V',
            'buyer_name' => 'otherarea',
            'payment_method' => 'kasbon',
        ]);
    }

    public function test_collector_sees_area_system_kasbon_and_unassigned_items_but_not_other_areas(): void
    {
        $this->withoutExceptionHandling();
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        // Collector overview: should include 4 invoices (#1, #2, #3, #4) and exclude #5 & #6 (Area 9)
        $this->actingAs($this->collector)
            ->get('/reseller-billing?tab=due_today')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ResellerBilling/Index')
                ->where('stats.due_today.count', 1)
                ->where('stats.upcoming.count', 1)
                ->where('stats.issued_today.count', 2)
                ->where('stats.unpaid.count', 4)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.invoice_number', 'INV-SYS-AREA2')
            );

        // Explicit area_id=2 filter must strictly show only items mapped to area 2 (#1 and #4), excluding null-area #2 & #3
        $this->actingAs($this->collector)
            ->get('/reseller-billing?tab=unpaid&area_id=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ResellerBilling/Index')
                ->where('stats.unpaid.count', 2)
                ->where('stats.due_today.count', 1)
                ->where('stats.upcoming.count', 0)
            );
    }

    public function test_collector_can_collect_area2_system_kasbon_and_mitra_no_area_but_is_forbidden_for_area9(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        $today = Carbon::today('Asia/Jakarta')->toDateString();

        // Collector can submit payment on System Kasbon created by Area 2 CS
        $this->actingAs($this->collector)
            ->post('/reseller-billing/' . $this->systemDueTodayArea2->id . '/collect', [
                'amount' => 30000,
                'payment_date' => $today,
                'payment_method' => 'cash',
                'notes' => 'Tagih VC7KFZ6',
            ])
            ->assertRedirect();

        $this->assertSame(1, Payment::where('invoice_id', $this->systemDueTodayArea2->id)->where('status', 'pending')->count());

        // Collector can submit payment on Mitra User (no assigned area)
        $this->actingAs($this->collector)
            ->post('/reseller-billing/' . $this->mitraNoAreaIssuedToday->id . '/collect', [
                'amount' => 20000,
                'payment_date' => $today,
                'payment_method' => 'cash',
            ])
            ->assertRedirect();

        $this->assertSame(1, Payment::where('invoice_id', $this->mitraNoAreaIssuedToday->id)->where('status', 'pending')->count());

        // Collector is forbidden (403) from Area 9 customer or Area 9 system kasbon
        $this->actingAs($this->collector)
            ->post('/reseller-billing/' . $this->customerArea9DueToday->id . '/collect', [
                'amount' => 75000,
                'payment_date' => $today,
                'payment_method' => 'cash',
            ])
            ->assertForbidden();

        $this->actingAs($this->collector)
            ->post('/reseller-billing/' . $this->systemDueTodayArea9->id . '/collect', [
                'amount' => 30000,
                'payment_date' => $today,
                'payment_method' => 'cash',
            ])
            ->assertForbidden();
    }
}
