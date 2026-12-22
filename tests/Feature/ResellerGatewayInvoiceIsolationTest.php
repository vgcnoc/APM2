<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResellerGatewayInvoiceIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('payment_ref')->nullable();
            $t->string('payment_url')->nullable();
            $t->string('payment_channel')->nullable();
            $t->text('payment_gateway_payload')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->timestamp('payment_date')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('payment_method')->nullable();
            $t->text('notes')->nullable();
            $t->string('status')->default('verified');
            $t->unsignedBigInteger('collected_by')->nullable();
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

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'Pusat',
            'is_holding' => true,
            'is_active' => true,
        ]);

        DB::table('users')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        DB::table('customers')->insert([
            'id' => 1202,
            'company_id' => 1,
            'name' => 'SRI RAHAYU',
            'customer_code' => 'CUS-002144',
            'phone' => '628572126746',
            'is_reseller' => true,
        ]);

        DB::table('resellers')->insert([
            'id' => 52,
            'company_id' => 1,
            'customer_id' => 1202,
            'outlet_name' => 'SRI RAHAYU',
            'balance' => 0,
            'is_active' => true,
            'status' => 'active',
        ]);

        $this->withoutMiddleware([
            CheckPermission::class,
            EnsureCompanyModule::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
    }

    public function test_failed_payment_gateway_reseller_top_up_rolls_back_orphan_invoice(): void
    {
        $reseller = Reseller::findOrFail(52);

        $service = \Mockery::mock(PaymentGatewayService::class)->makePartial();
        $service->shouldReceive('createPaymentTransaction')
            ->once()
            ->andReturn(['success' => false, 'message' => 'Gateway error: channel unavailable']);

        $result = $service->createResellerTopUp($reseller, 20000, 'BRIVA');

        $this->assertFalse($result['success']);
        $this->assertNull($result['invoice_id']);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
    }

    public function test_unpaid_gateway_top_up_invoice_is_excluded_from_kasbon_scope_and_blocked_from_manual_collect(): void
    {
        $admin = User::findOrFail(1);

        $unpaidPgInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => 1202,
            'reseller_id' => 52,
            'amount' => 50000,
            'status' => 'unpaid',
            'issued_date' => now()->toDateString(),
            'due_date' => now()->addDay()->toDateString(),
            'period_month' => (int) now()->format('n'),
            'period_year' => (int) now()->format('Y'),
            'is_reseller_balance' => true,
            'notes' => 'Top Up Saldo Mandiri Reseller via Payment Gateway (BRIVA) [Reseller #52]',
        ]);

        $paidPgInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => 1202,
            'reseller_id' => 52,
            'amount' => 30000,
            'status' => 'paid',
            'issued_date' => now()->toDateString(),
            'due_date' => now()->addDay()->toDateString(),
            'period_month' => (int) now()->format('n'),
            'period_year' => (int) now()->format('Y'),
            'is_reseller_balance' => true,
            'notes' => 'Top Up Saldo Mandiri Reseller via Payment Gateway (QRIS) [Reseller #52]',
        ]);

        $realKasbonInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => 1202,
            'reseller_id' => 52,
            'amount' => 20000,
            'status' => 'unpaid',
            'issued_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'period_month' => (int) now()->format('n'),
            'period_year' => (int) now()->format('Y'),
            'is_reseller_balance' => true,
            'notes' => 'Kasbon Saldo Reseller via Admin. Ref: REQ-99',
        ]);

        // Scope must exclude unpaid PG invoice, keep paid PG invoice and real kasbon invoice
        $visibleIds = Invoice::withoutGlobalScopes()
            ->where('is_reseller_balance', true)
            ->excludeUnpaidResellerGatewayTopUps()
            ->pluck('id')
            ->all();

        $this->assertNotContains($unpaidPgInvoice->id, $visibleIds);
        $this->assertContains($paidPgInvoice->id, $visibleIds);
        $this->assertContains($realKasbonInvoice->id, $visibleIds);
        $this->assertTrue($unpaidPgInvoice->isUnpaidResellerGatewayTopUp());
        $this->assertFalse($paidPgInvoice->isUnpaidResellerGatewayTopUp());
        $this->assertFalse($realKasbonInvoice->isUnpaidResellerGatewayTopUp());

        // Collector/Admin trying to collect cash on an unpaid PG top-up invoice must be rejected!
        $resp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$unpaidPgInvoice->id}/collect", [
                'amount' => 50000,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'is_direct_payment' => true,
            ]);
        $resp->assertRedirect();
        $resp->assertSessionHas('error');
        $this->assertSame('unpaid', $unpaidPgInvoice->fresh()->status);
        $this->assertSame(0, DB::table('payments')->count());
    }
}
