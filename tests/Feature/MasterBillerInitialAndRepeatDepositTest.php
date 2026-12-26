<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\ResellerTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Support\ResellerDepositPolicy;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class MasterBillerInitialAndRepeatDepositTest extends TestCase
{
    private User $admin;
    private Reseller $masterBiller;
    private User $masterUser;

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
            $t->text('address')->nullable();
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
            $t->string('referral_code')->nullable();
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->decimal('override_fee', 12, 2)->nullable();
            $t->json('allowed_voucher_profile_ids')->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->decimal('amount', 15, 2);
            $t->string('payment_method')->default('transfer');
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
            $t->unsignedBigInteger('kasbon_invoice_id')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->string('payment_method')->nullable();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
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

        DB::table('companies')->insert(['id' => 1, 'name' => 'VIRUZS', 'is_holding' => true, 'is_active' => true]);
        Setting::set('biller_min_deposit', '1000000');
        Setting::set('master_reseller_min_deposit', '1000000');
        Setting::set('master_biller_repeat_min_deposit', '700000');

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->masterUser = User::create([
            'company_id' => 1,
            'name' => 'Master Test',
            'email' => 'master@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);

        $this->masterBiller = Reseller::create([
            'company_id' => 1,
            'user_id' => $this->masterUser->id,
            'outlet_name' => 'Master Loket Test',
            'balance' => 0,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'master',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
        ]);
    }

    public function test_master_biller_requires_1m_initially_and_drops_to_700k_after_completed_deposit(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        $today = Carbon::today('Asia/Jakarta')->toDateString();

        // 1. Fresh Master Biller: initial minimum is 1.000.000; 700.000 is rejected
        $this->assertFalse(ResellerDepositPolicy::hasCompletedMasterBillerInitialDeposit($this->masterBiller));
        $this->assertSame(1000000, ResellerDepositPolicy::getEffectiveTopUpMin($this->masterBiller));

        $this->actingAs($this->admin)
            ->post('/reseller-requests', [
                'reseller_id' => $this->masterBiller->id,
                'amount' => 700000,
                'payment_method' => 'transfer',
                'order_date' => $today,
            ])
            ->assertSessionHasErrors('amount');

        // Also test PaymentGatewayController endpoint enforces 1.000.000 initially
        $this->actingAs($this->masterUser)
            ->post('/client-area/top-up-balance', [
                'amount' => 700000,
                'channel' => 'QRIS',
            ])
            ->assertSessionHasErrors('amount');

        // 2. Pending / rejected requests and OVR/TRF-FEE bonus credits must NOT bypass initial 1.000.000
        ResellerBalanceRequest::create([
            'company_id' => 1,
            'reseller_id' => $this->masterBiller->id,
            'amount' => 1000000,
            'payment_method' => 'transfer',
            'status' => 'pending',
        ]);
        ResellerBalanceRequest::create([
            'company_id' => 1,
            'reseller_id' => $this->masterBiller->id,
            'amount' => 1000000,
            'payment_method' => 'transfer',
            'status' => 'rejected',
        ]);
        ResellerTransaction::create([
            'company_id' => 1,
            'reseller_id' => $this->masterBiller->id,
            'type' => 'credit',
            'amount' => 1000,
            'reference_id' => 'OVR-100',
            'description' => 'Override Royalti Pasif Downline',
        ]);
        ResellerTransaction::create([
            'company_id' => 1,
            'reseller_id' => $this->masterBiller->id,
            'type' => 'credit',
            'amount' => 1000,
            'reference_id' => 'TRF-FEE-200',
            'description' => 'Bonus Transfer Master Biller',
        ]);

        $this->assertFalse(ResellerDepositPolicy::hasCompletedMasterBillerInitialDeposit($this->masterBiller));
        $this->assertSame(1000000, ResellerDepositPolicy::getEffectiveTopUpMin($this->masterBiller));

        // 3. Complete initial deposit of 1.000.000
        $resp = $this->actingAs($this->admin)
            ->post('/reseller-requests', [
                'reseller_id' => $this->masterBiller->id,
                'amount' => 1000000,
                'payment_method' => 'transfer',
                'order_date' => $today,
            ]);
        $resp->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));

        $this->masterBiller->refresh();
        $firstApprovedReq = ResellerBalanceRequest::where('reseller_id', $this->masterBiller->id)
            ->where('status', 'approved')
            ->firstOrFail();

        $this->assertEquals(1000000.0, (float) $this->masterBiller->balance);
        $this->assertTrue(ResellerDepositPolicy::hasCompletedMasterBillerInitialDeposit($this->masterBiller));
        $this->assertSame(700000, ResellerDepositPolicy::getEffectiveTopUpMin($this->masterBiller));

        // 4. Anti-bypass check on correction: cannot reduce the ONLY initial approved deposit below 1.000.000!
        $this->actingAs($this->admin)
            ->put('/reseller-requests/' . $firstApprovedReq->id, [
                'amount' => 700000,
            ])
            ->assertSessionHasErrors('amount');

        // 5. Subsequent top-ups: 699.000 is rejected, 700.000 is accepted!
        $this->actingAs($this->admin)
            ->post('/reseller-requests', [
                'reseller_id' => $this->masterBiller->id,
                'amount' => 699000,
                'payment_method' => 'transfer',
                'order_date' => $today,
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAs($this->masterUser)
            ->post('/client-area/top-up-balance', [
                'amount' => 699000,
                'channel' => 'QRIS',
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAs($this->admin)
            ->post('/reseller-requests', [
                'reseller_id' => $this->masterBiller->id,
                'amount' => 700000,
                'payment_method' => 'transfer',
                'order_date' => $today,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->masterBiller->refresh();
        $this->assertEquals(1700000.0, (float) $this->masterBiller->balance);
    }

    public function test_admin_can_configure_master_biller_initial_and_repeat_minimum_in_settings(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        $this->actingAs($this->admin)
            ->post('/settings/resellers/save-registration-settings', [
                'reseller_registration_enabled' => true,
                'biller_registration_enabled' => true,
                'reseller_feature_vouchers_enabled' => true,
                'reseller_feature_billing_enabled' => true,
                'reseller_min_deposit' => 25000,
                'biller_regular_min_deposit' => 200000,
                'biller_reseller_min_deposit' => 300000,
                'biller_min_deposit' => 1500000,
                'master_biller_repeat_min_deposit' => 500000,
                'reseller_registration_require_approval' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Setting::clearCache();
        $this->assertSame(1500000, ResellerDepositPolicy::getMasterBillerMinDeposit());
        $this->assertSame(500000, ResellerDepositPolicy::getMasterBillerRepeatMinDeposit());
        $this->assertSame(1500000, ResellerDepositPolicy::getEffectiveTopUpMin($this->masterBiller));

        // After approved deposit, Master Biller drops to new configured 500.000
        ResellerBalanceRequest::create([
            'company_id' => 1,
            'reseller_id' => $this->masterBiller->id,
            'amount' => 1500000,
            'payment_method' => 'transfer',
            'status' => 'approved',
        ]);
        $this->assertSame(500000, ResellerDepositPolicy::getEffectiveTopUpMin($this->masterBiller));

        $bannerCfg = ResellerDepositPolicy::getBenefitBannerConfig($this->masterBiller);
        $masterTier = collect($bannerCfg['tiers'] ?? [])->firstWhere('type', ResellerDepositPolicy::TYPE_MASTER_BILLER);
        $this->assertNotNull($masterTier);
        $this->assertSame('Rp 500.000', $masterTier['repeat_min_deposit_formatted'] ?? null);
        $keys = array_column($masterTier['highlights'] ?? [], 'key');
        $this->assertContains('repeat_deposit', $keys);
        $this->assertContains('instant_downline', $keys);
        $this->assertContains('official_kit', $keys);
        $this->assertCount(9, $keys);
    }

    public function test_store_user_and_approve_reject_master_biller_initial_balance_below_minimum_and_small_tx_does_not_bypass(): void
    {
        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            CheckPermission::class,
            HandleInertiaRequests::class,
            PermissionMiddleware::class,
        ]);
        app()->instance('forced_company_id', 1);

        // 1. Small initial transaction (< 1.000.000) must NOT mark initial deposit as completed
        ResellerTransaction::create([
            'company_id' => 1,
            'reseller_id' => $this->masterBiller->id,
            'type' => 'credit',
            'amount' => 50000,
            'reference_id' => 'INIT-OLD-50K',
            'description' => 'Saldo Modal Awal Lama',
        ]);
        $this->assertFalse(ResellerDepositPolicy::hasCompletedMasterBillerInitialDeposit($this->masterBiller));
        $this->assertSame(1000000, ResellerDepositPolicy::getEffectiveTopUpMin($this->masterBiller));

        // 2. Creating Master Biller via storeUser with Rp 50.000 must be rejected
        $this->actingAs($this->admin)
            ->post('/settings/resellers/users/store', [
                'name' => 'Deri Gantinayasa',
                'email' => 'apkdey86@gmail.com',
                'phone' => '088298509080',
                'password' => 'reseller123',
                'tier' => 'master',
                'balance' => 50000,
                'can_pay_bills' => true,
                'can_sell_vouchers' => true,
            ])
            ->assertSessionHasErrors('balance');

        // 3. Creating Master Biller with 0 without defer flag must also be rejected
        $this->actingAs($this->admin)
            ->post('/settings/resellers/users/store', [
                'name' => 'Deri Zero',
                'email' => 'deri0@gmail.com',
                'phone' => '088298509081',
                'password' => 'reseller123',
                'tier' => 'master',
                'balance' => 0,
                'can_pay_bills' => true,
                'can_sell_vouchers' => true,
            ])
            ->assertSessionHasErrors('balance');

        // 4. Creating Master Biller with defer_initial_deposit=true starts at Rp 0 and still enforces Rp 1.000.000 on first top-up
        $this->actingAs($this->admin)
            ->post('/settings/resellers/users/store', [
                'name' => 'Deri Defer',
                'email' => 'deri.defer@gmail.com',
                'phone' => '088298509082',
                'password' => 'reseller123',
                'tier' => 'master',
                'balance' => 50000, // ignored/forced to 0 when deferred
                'defer_initial_deposit' => true,
                'can_pay_bills' => true,
                'can_sell_vouchers' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $deferredMaster = Reseller::whereHas('user', fn ($q) => $q->where('email', 'deri.defer@gmail.com'))->firstOrFail();
        $this->assertEquals(0.0, (float) $deferredMaster->balance);
        $this->assertFalse(ResellerDepositPolicy::hasCompletedMasterBillerInitialDeposit($deferredMaster));
        $this->assertSame(1000000, ResellerDepositPolicy::getEffectiveTopUpMin($deferredMaster));

        // 5. Creating Master Biller with valid >= 1.000.000 succeeds and unlocks 700.000 repeat min
        $this->actingAs($this->admin)
            ->post('/settings/resellers/users/store', [
                'name' => 'Deri Valid',
                'email' => 'deri.valid@gmail.com',
                'phone' => '088298509083',
                'password' => 'reseller123',
                'tier' => 'master',
                'balance' => 1000000,
                'can_pay_bills' => true,
                'can_sell_vouchers' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $validMaster = Reseller::whereHas('user', fn ($q) => $q->where('email', 'deri.valid@gmail.com'))->firstOrFail();
        $this->assertEquals(1000000.0, (float) $validMaster->balance);
        $this->assertTrue(ResellerDepositPolicy::hasCompletedMasterBillerInitialDeposit($validMaster));
        $this->assertSame(700000, ResellerDepositPolicy::getEffectiveTopUpMin($validMaster));

        // 6. approveReseller rejects initial_balance = 50000 for pending Master Biller
        $pendingUser = User::create([
            'company_id' => 1,
            'name' => 'Pending Master',
            'email' => 'pending.master@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => false,
        ]);
        $pendingMaster = Reseller::create([
            'company_id' => 1,
            'user_id' => $pendingUser->id,
            'balance' => 0,
            'is_active' => false,
            'status' => 'pending',
            'tier' => 'master',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
        ]);

        $this->actingAs($this->admin)
            ->post("/settings/resellers/{$pendingMaster->id}/approve", [
                'initial_balance' => 50000,
            ])
            ->assertSessionHasErrors('initial_balance');
    }
}
