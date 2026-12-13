<?php

namespace Tests\Unit;

use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\ResellerClientController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\VoucherProfileController;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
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
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ResellerPortalAuditFixTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('phone')->nullable();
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

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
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
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->integer('period_month')->nullable();
            $table->integer('period_year')->nullable();
            $table->string('status')->default('unpaid');
            $table->string('payment_channel')->nullable();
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
            $table->unsignedBigInteger('customer_id');
            $table->decimal('amount', 15, 2);
            $table->string('payment_method')->nullable();
            $table->string('payment_channel')->nullable();
            $table->timestamp('payment_date')->nullable();
            $table->string('reference_number')->nullable();
            $table->string('status')->default('verified');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('collected_by')->nullable();
            $table->timestamps();
        });
    }

    public function test_voucher_profiles_routes_require_menu_vouchers_profiles_permission(): void
    {
        foreach (['vouchers.profiles.index', 'vouchers.profiles.store', 'vouchers.profiles.update.post', 'vouchers.profiles.destroy.post'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route {$name} must exist");
            $this->assertContains('permission:menu_vouchers_profiles', $route->gatherMiddleware());
        }
    }

    public function test_reseller_cannot_bypass_balance_via_cash_or_drain_another_reseller_in_voucher_store(): void
    {
        $userA = User::create([
            'name' => 'Reseller A',
            'email' => 'resellera@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $userB = User::create([
            'name' => 'Reseller B',
            'email' => 'resellerb@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $resellerA = Reseller::create(['user_id' => $userA->id, 'balance' => 10000, 'is_active' => true, 'status' => 'active', 'can_sell_vouchers' => true]);
        $resellerB = Reseller::create(['user_id' => $userB->id, 'balance' => 50000, 'is_active' => true, 'status' => 'active', 'can_sell_vouchers' => true]);

        $profile = VoucherProfile::create([
            'name' => '5 JAM',
            'price' => 3000,
            'fee_reseller' => 1000,
            'duration' => '5h',
            'is_customer_free' => false,
        ]);

        $this->be($userA);

        $request = Request::create('/vouchers', 'POST', [
            'mode' => 'single',
            'voucher_profile_id' => $profile->id,
            'username' => 'TESTBYPASS1',
            'login_type' => 'username_only',
            'reseller_id' => $resellerB->id,
            'reseller_payment' => 'cash',
        ]);

        $controller = new VoucherController();
        $controller->store($request);

        $resellerA->refresh();
        $resellerB->refresh();

        // Reseller A's own balance MUST be deducted Rp 2.000 (modal), Reseller B untouched!
        $this->assertEquals(8000.0, (float) $resellerA->balance);
        $this->assertEquals(50000.0, (float) $resellerB->balance);

        $voucher = Voucher::where('code', 'TESTBYPASS1')->first();
        $this->assertNotNull($voucher);
        $this->assertSame($resellerA->id, (int) $voucher->reseller_id);
        $this->assertSame('balance', $voucher->payment_method);
    }

    public function test_reseller_cannot_edit_voucher_profile_or_print_other_customers_free_hotspot(): void
    {
        $resellerUser = User::create([
            'name' => 'Reseller X',
            'email' => 'resellerx@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create(['user_id' => $resellerUser->id, 'balance' => 10000, 'is_active' => true, 'status' => 'active']);
        $profile = VoucherProfile::create(['name' => '5 JAM', 'price' => 3000, 'fee_reseller' => 1000, 'duration' => '5h']);

        $this->be($resellerUser);

        try {
            (new VoucherProfileController())->update(Request::create('/vouchers/profiles/' . $profile->id . '/update', 'POST', [
                'name' => 'HACKED',
                'price' => 0,
                'fee_reseller' => 0,
                'duration' => '5h',
                'shared_users' => 1,
            ]), $profile);
            $this->fail('Expected 403 when reseller attempts to update voucher profile');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        try {
            (new VoucherController())->print(Request::create('/vouchers/print', 'GET', ['customer_ids' => '1,2']));
            $this->fail('Expected 403 when reseller attempts to print customer free hotspot credentials');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_search_customer_blocks_regular_customer_and_inactive_reseller(): void
    {
        $customerUser = User::create([
            'name' => 'Pelanggan Biasa',
            'email' => 'pelanggan@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->be($customerUser);

        $res1 = (new ResellerClientController())->searchCustomer(Request::create('/client-area/biller/search-customer', 'GET', ['q' => '08']));
        $this->assertSame(403, $res1->getStatusCode());

        $inactiveUser = User::create([
            'name' => 'Reseller Nonaktif',
            'email' => 'inactive@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create(['user_id' => $inactiveUser->id, 'is_active' => false, 'status' => 'pending', 'can_pay_bills' => true]);
        $this->be($inactiveUser);

        $res2 = (new ResellerClientController())->searchCustomer(Request::create('/client-area/biller/search-customer', 'GET', ['q' => '08']));
        $this->assertSame(403, $res2->getStatusCode());
    }

    public function test_pay_customer_invoice_blocks_cancelled_clears_isolation_properly_and_records_outlet_name(): void
    {
        $resellerUser = User::create([
            'name' => 'Nudiy',
            'email' => 'nudiy@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $reseller = Reseller::create([
            'user_id' => $resellerUser->id,
            'outlet_name' => 'Nudiy Cell',
            'balance' => 500000,
            'is_active' => true,
            'status' => 'active',
            'can_pay_bills' => true,
        ]);

        $pkg = InternetPackage::create(['name' => '20M', 'price' => 150000, 'fee_reseller' => 5000]);
        $customer = Customer::create([
            'customer_code' => 'CUS-900',
            'name' => 'Riski',
            'package_id' => $pkg->id,
            'status' => 'suspended',
            'service_status' => 'isolir',
        ]);
        $customer->forceFill(['billing_isolated_at' => now()])->save();

        $cancelledInv = Invoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-CANCEL-1',
            'amount' => 150000,
            'status' => 'cancelled',
            'is_reseller_balance' => false,
        ]);

        $inv1 = Invoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-001',
            'amount' => 150000,
            'status' => 'overdue',
            'is_reseller_balance' => false,
            'issued_date' => now()->subMonths(2)->toDateString(),
            'due_date' => now()->subMonths(1)->toDateString(),
        ]);
        $inv2 = Invoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-002',
            'amount' => 150000,
            'status' => 'overdue',
            'is_reseller_balance' => false,
            'issued_date' => now()->subMonths(1)->toDateString(),
            'due_date' => now()->subDays(10)->toDateString(),
        ]);

        $this->be($resellerUser);
        $ctrl = new ResellerClientController();

        // 1. Cancelled invoice MUST be rejected (balance unchanged)
        $ctrl->payCustomerInvoice(Request::create("/client-area/biller/pay/{$cancelledInv->id}", 'POST'), $cancelledInv);
        $this->assertEquals(500000.0, (float) $reseller->fresh()->balance);

        // 2. Pay first invoice while second is still unpaid -> customer stays isolated
        $ctrl->payCustomerInvoice(Request::create("/client-area/biller/pay/{$inv1->id}", 'POST'), $inv1);
        $this->assertEquals(355000.0, (float) $reseller->fresh()->balance); // 500k - (150k - 5k fee)
        $this->assertSame('suspended', $customer->fresh()->status);
        $this->assertNotNull($customer->fresh()->billing_isolated_at);

        $payment1 = Payment::where('invoice_id', $inv1->id)->first();
        $this->assertNotNull($payment1);
        $this->assertStringContainsString('Nudiy Cell', (string) $payment1->notes);

        // 3. Pay second (final) invoice -> isolation fully cleared!
        $ctrl->payCustomerInvoice(Request::create("/client-area/biller/pay/{$inv2->id}", 'POST'), $inv2);
        $this->assertEquals(210000.0, (float) $reseller->fresh()->balance);
        $freshCustomer = $customer->fresh();
        $this->assertSame('active', $freshCustomer->status);
        $this->assertNull($freshCustomer->billing_isolated_at);
        $this->assertSame('berbayar', $freshCustomer->service_status);
    }

    public function test_transfer_balance_blocks_inactive_target_and_does_not_hijack_parent_id(): void
    {
        $masterUser = User::create([
            'name' => 'Master A',
            'email' => 'mastera@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $master = Reseller::create([
            'user_id' => $masterUser->id,
            'balance' => 1000000,
            'tier' => 'master',
            'is_active' => true,
            'status' => 'active',
        ]);

        $inactiveTargetUser = User::create([
            'name' => 'Target Nonaktif',
            'email' => 'inacttarget@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $inactiveTarget = Reseller::create([
            'user_id' => $inactiveTargetUser->id,
            'balance' => 0,
            'tier' => 'regular',
            'is_active' => false,
            'status' => 'pending',
        ]);

        $indepUser = User::create([
            'name' => 'Reseller Mandiri',
            'email' => 'mandiri@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $indepTarget = Reseller::create([
            'user_id' => $indepUser->id,
            'balance' => 50000,
            'tier' => 'regular',
            'parent_id' => null,
            'is_active' => true,
            'status' => 'active',
        ]);

        $this->be($masterUser);
        $ctrl = new ResellerClientController();

        // 1. Transfer to inactive reseller MUST fail
        $ctrl->transferBalance(Request::create('/client-area/transfer-balance', 'POST', [
            'target_reseller_id' => $inactiveTarget->id,
            'amount' => 100000,
        ]));
        $this->assertEquals(1000000.0, (float) $master->fresh()->balance);
        $this->assertEquals(0.0, (float) $inactiveTarget->fresh()->balance);

        // 2. Transfer to independent reseller succeeds WITHOUT hijacking parent_id
        $ctrl->transferBalance(Request::create('/client-area/transfer-balance', 'POST', [
            'target_reseller_id' => $indepTarget->id,
            'amount' => 100000,
        ]));
        $this->assertEquals(900000.0, (float) $master->fresh()->balance);
        $this->assertEquals(150000.0, (float) $indepTarget->fresh()->balance);
        $this->assertNull($indepTarget->fresh()->parent_id);
    }

    public function test_simulate_success_blocks_non_admin_reseller_even_in_sandbox(): void
    {
        $resellerUser = User::create([
            'name' => 'Reseller Sim',
            'email' => 'sim@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        $customer = Customer::create([
            'user_id' => $resellerUser->id,
            'name' => 'Reseller Sim',
            'status' => 'active',
        ]);
        Reseller::create(['user_id' => $resellerUser->id, 'customer_id' => $customer->id, 'is_active' => true]);
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => 'TOPUP-1',
            'amount' => 5000000,
            'status' => 'unpaid',
            'is_reseller_balance' => true,
        ]);

        $mockPg = Mockery::mock(PaymentGatewayService::class);
        $mockPg->shouldNotReceive('settleInvoice');

        $this->be($resellerUser);
        $req = Request::create("/payment-gateway/simulate/{$invoice->id}", 'POST');
        $req->setUserResolver(fn () => $resellerUser);

        try {
            (new PaymentGatewayController($mockPg))->simulateSuccess($req, $invoice);
            $this->fail('Expected 403 when non-admin reseller calls simulateSuccess');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
