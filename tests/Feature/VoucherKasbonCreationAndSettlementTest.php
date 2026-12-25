<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\ConsignmentSettlement;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\RadiusService;
use App\Services\VoucherFinancialService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherKasbonCreationAndSettlementTest extends TestCase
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
            $t->boolean('is_holding')->default(false);
            $t->boolean('is_active')->default(true);
            $t->json('enabled_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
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
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('reseller_voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('voucher_profile_id');
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->string('name');
            $t->string('customer_code')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('is_reseller')->default(true);
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('duration')->nullable();
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('require_kasbon')->default(false);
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
            $t->boolean('can_sell_vouchers')->default(true);
            $t->string('voucher_payment_scheme', 30)->default('flexible');
            $t->boolean('can_pay_bills')->default(true);
            $t->string('tier')->default('regular');
            $t->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->string('proof_image')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('renewed_from_id')->nullable();
            $t->unsignedBigInteger('kasbon_invoice_id')->nullable();
            $t->date('kasbon_due_date')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->string('kasbon_notes')->nullable();
            $t->decimal('consignment_paid_amount', 15, 2)->default(0);
            $t->timestamp('consignment_settled_at')->nullable();
            $t->string('consignment_settlement_channel', 32)->nullable();
            $t->unsignedBigInteger('consignment_settled_by')->nullable();
            $t->string('consignment_settlement_notes', 255)->nullable();
            $t->decimal('sell_price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('code')->unique();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_free')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_renewal_archive')->default(false);
            $t->string('payment_method')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamp('expired_at')->nullable();
            $t->timestamps();
        });

        Schema::create('consignment_settlements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('reference_id')->nullable();
            $t->string('status')->nullable();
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

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Pusat', 'is_holding' => true, 'is_active' => true],
            ['id' => 2, 'name' => 'Mitra Lain', 'is_holding' => false, 'is_active' => true],
        ]);

        DB::table('voucher_profiles')->insert([
            'id' => 10,
            'company_id' => 1,
            'name' => 'Paket 24 Jam',
            'price' => 5000,
            'fee_reseller' => 1000,
            'duration' => '1d',
            'is_customer_free' => false,
        ]);

        DB::table('customers')->insert([
            'id' => 20,
            'company_id' => 1,
            'name' => 'Warung Jaya',
            'customer_code' => 'CUS-001',
            'phone' => '628123456789',
        ]);

        DB::table('resellers')->insert([
            'id' => 30,
            'company_id' => 1,
            'user_id' => 2,
            'customer_id' => 20,
            'outlet_name' => 'Counter Jaya',
            'balance' => 50000,
            'is_active' => true,
            'status' => 'active',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
            'tier' => 'regular',
        ]);

        $radiusMock = \Mockery::mock(RadiusService::class);
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $radiusMock->shouldReceive('guard')->andReturnNull();
        $radiusMock->shouldReceive('findUsernameCollisionDetail')->andReturn(null);
        $radiusMock->shouldReceive('isUsernameTakenAcrossSystem')->andReturn(false);
        $radiusMock->shouldReceive('ensureVoucherProfileGroupSynced')->andReturnNull();
        $radiusMock->shouldReceive('syncVouchers')->andReturnNull();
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

    private function makeUser(int $id, int $companyId, string $role): User
    {
        DB::table('users')->insertOrIgnore([
            'id' => $id,
            'company_id' => $companyId,
            'name' => ucfirst($role) . ' #' . $id,
            'email' => "{$role}{$id}@test.local",
            'password' => bcrypt('secret'),
            'role' => $role,
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    public function test_admin_can_create_and_settle_direct_office_kasbon_without_double_counting(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');

        // 1. Admin creates 1 single direct office kasbon voucher
        $respSingle = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'single',
                'voucher_profile_id' => 10,
                'username' => 'KSB001',
                'login_type' => 'username_only',
                'cost_type' => 'paid',
                'office_payment' => 'kasbon',
                'kasbon_due_date' => '2026-12-30',
                'kasbon_notes' => 'Titip kasir sore',
            ]);
        $respSingle->assertRedirect();
        $respSingle->assertSessionHas('success');

        $vSingle = Voucher::withoutGlobalScopes()->where('code', 'KSB001')->firstOrFail();
        $this->assertSame($admin->id, (int) $vSingle->created_by);
        $this->assertSame('Admin #1', $vSingle->creator?->name);
        $this->assertSame('kasbon', $vSingle->payment_method);
        $this->assertNull($vSingle->kasbon_paid_at);
        $this->assertNull($vSingle->kasbon_invoice_id);
        $this->assertSame('2026-12-30', $vSingle->kasbon_due_date->toDateString());
        $this->assertSame('Titip kasir sore', $vSingle->kasbon_notes);

        // Mark as used BEFORE settlement — must still be 0 in VoucherFinancialService!
        $vSingle->update(['status' => 'used', 'used_at' => now()]);

        $svc = app(VoucherFinancialService::class);
        $start = now()->startOfDay();
        $end = now()->endOfDay();
        $beforeSummary = $svc->getSummary($start, $end);
        $this->assertSame(0.0, $beforeSummary['total']);
        $this->assertSame(0.0, $beforeSummary['kasbon_settled_amount']);

        // 2. Settle single kasbon via transfer
        $settleResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/vouchers/{$vSingle->id}/settle-kasbon", [
                'payment_channel' => 'transfer',
                'notes' => 'Transfer BCA',
            ]);
        $settleResp->assertRedirect();
        $this->assertNull(session('error'), 'Unexpected settle error: ' . (string) session('error'));
        $settleResp->assertSessionHas('success');

        $vSingle->refresh();
        $this->assertSame('transfer', $vSingle->payment_method);
        $this->assertNotNull($vSingle->kasbon_paid_at);

        // Must be counted ONCE in kasbon_settled_amount and 0 in system_amount (ZERO double counting!)
        $afterSummary = $svc->getSummary($start, $end);
        $this->assertSame(0.0, $afterSummary['system_amount']);
        $this->assertSame(5000.0, $afterSummary['kasbon_settled_amount']);
        $this->assertSame(1, $afterSummary['kasbon_settled_count']);
        $this->assertSame(5000.0, $afterSummary['total']);

        // Verify ledger entry & BKM receipt resolution for prefix `vks`
        $ledger = $svc->getLedgerEntries($start, $end);
        $this->assertCount(1, $ledger);
        $this->assertStringStartsWith('vks_', $ledger[0]['id']);
        $rawId = (int) substr($ledger[0]['id'], 4);
        $receipt = $svc->resolveReceiptData('vks', $rawId);
        $this->assertNotNull($receipt);
        $this->assertSame(5000.0, (float) $receipt['amount']);
        $this->assertSame('TRANSFER BANK', $receipt['method']);
    }

    public function test_admin_bulk_reseller_kasbon_supports_partial_and_full_bulk_settlement_without_double_counting(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');

        $respBulk = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'bulk',
                'voucher_profile_id' => 10,
                'amount' => 5,
                'length' => 6,
                'prefix' => 'KB',
                'type' => 'vc',
                'combination' => 'alphanumeric',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'kasbon',
                'kasbon_due_date' => '2026-12-31',
                'kasbon_notes' => 'Stok akhir tahun',
            ]);
        $respBulk->assertRedirect();
        $respBulk->assertSessionHas('success');

        // Reseller balance must remain untouched (50,000)
        $this->assertSame(50000.0, (float) Reseller::find(30)->balance);

        // 1 Reseller Kasbon Invoice created for 5 * (5000 - 1000) = 20,000
        $invoice = Invoice::withoutGlobalScopes()->where('reseller_id', 30)->where('is_reseller_balance', true)->firstOrFail();
        $this->assertSame(20000.0, (float) $invoice->amount);
        $this->assertSame('unpaid', $invoice->status);

        $batchVouchers = Voucher::withoutGlobalScopes()->where('kasbon_invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertCount(5, $batchVouchers);
        $this->assertTrue($batchVouchers->every(fn ($v) => (int) $v->created_by === $admin->id));

        // Partial bulk settlement of 2 out of 5 vouchers via cash (2 * 4000 = 8000)
        $firstTwoIds = $batchVouchers->take(2)->pluck('id')->all();
        $partialResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers/bulk-settle-kasbon', [
                'ids' => $firstTwoIds,
                'payment_channel' => 'cash',
                'notes' => 'Setoran tahap 1',
            ]);
        $partialResp->assertRedirect();
        $this->assertNull(session('error'), 'Unexpected partial settle error: ' . (string) session('error'));
        $partialResp->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('partial', $invoice->status);
        $this->assertSame(8000.0, (float) $invoice->payments()->where('status', 'verified')->sum('amount'));
        $this->assertSame(2, Voucher::withoutGlobalScopes()->where('kasbon_invoice_id', $invoice->id)->whereNotNull('kasbon_paid_at')->count());
        $this->assertSame(3, Voucher::withoutGlobalScopes()->where('kasbon_invoice_id', $invoice->id)->where('payment_method', 'kasbon')->whereNull('kasbon_paid_at')->count());

        // Settle remaining 3 vouchers via transfer (3 * 4000 = 12000 -> invoice becomes paid, total 20000)
        $remainingThreeIds = $batchVouchers->slice(2)->pluck('id')->all();
        $fullResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers/bulk-settle-kasbon', [
                'ids' => $remainingThreeIds,
                'payment_channel' => 'transfer',
                'notes' => 'Pelunasan sisa',
            ]);
        $fullResp->assertRedirect();
        $fullResp->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(20000.0, (float) $invoice->payments()->where('status', 'verified')->sum('amount'));
        $this->assertSame(5, Voucher::withoutGlobalScopes()->where('kasbon_invoice_id', $invoice->id)->whereNotNull('kasbon_paid_at')->count());

        // VoucherFinancialService MUST exclude invoiced reseller kasbons (already counted via payments / omzet_reseller)
        $svc = app(VoucherFinancialService::class);
        $summary = $svc->getSummary(now()->startOfDay(), now()->endOfDay());
        $this->assertSame(0.0, $summary['total']);
    }

    public function test_reseller_billing_collect_and_cancel_sync_linked_kasbon_vouchers_two_ways(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'bulk',
                'voucher_profile_id' => 10,
                'amount' => 3,
                'length' => 6,
                'prefix' => 'SYNC',
                'type' => 'vc',
                'combination' => 'alphanumeric',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'kasbon',
            ])->assertRedirect();

        $invoice = Invoice::withoutGlobalScopes()->where('reseller_id', 30)->firstOrFail();
        $this->assertSame(12000.0, (float) $invoice->amount);

        // Pay invoice from Penagihan Reseller (/reseller-billing/{invoice}/collect with is_direct_payment=true)
        $collectResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$invoice->id}/collect", [
                'amount' => 12000,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'is_direct_payment' => true,
                'notes' => 'Bayar lunas di loket',
            ]);
        $collectResp->assertRedirect();
        $this->assertNull(session('error'), 'Collect error: ' . (string) session('error'));

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(
            3,
            Voucher::withoutGlobalScopes()
                ->where('kasbon_invoice_id', $invoice->id)
                ->where('payment_method', 'cash')
                ->whereNotNull('kasbon_paid_at')
                ->count()
        );

        // Cancel that payment from Pelunasan Kasbon (/reseller-settlements/{payment}/cancel) -> vouchers must revert to kasbon!
        $payment = Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame($admin->id, (int) $payment->verified_by);
        $this->assertNotNull($payment->verified_at);
        $this->assertSame('Admin #1', $payment->verifier?->name);
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-settlements/{$payment->id}/cancel")
            ->assertRedirect();

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(
            3,
            Voucher::withoutGlobalScopes()
                ->where('kasbon_invoice_id', $invoice->id)
                ->where('payment_method', 'kasbon')
                ->whereNull('kasbon_paid_at')
                ->count()
        );
    }

    public function test_reseller_portal_user_cannot_bypass_balance_to_kasbon_and_tenant_isolation_holds(): void
    {
        $resellerUser = $this->makeUser(2, 1, 'reseller');
        $otherCompanyAdmin = $this->makeUser(3, 2, 'admin');

        // Reseller tries to submit reseller_payment=kasbon -> MUST be forced to balance!
        $this->actingAs($resellerUser)
            ->withSession(['login_portal' => 'reseller', 'active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'single',
                'voucher_profile_id' => 10,
                'username' => 'RSLFORCE1',
                'login_type' => 'username_only',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'kasbon',
            ])->assertRedirect();

        $v = Voucher::withoutGlobalScopes()->where('code', 'RSLFORCE1')->firstOrFail();
        $this->assertSame('balance', $v->payment_method);
        $this->assertNull($v->kasbon_invoice_id);
        $this->assertSame(46000.0, (float) Reseller::find(30)->balance);

        // Tenant isolation: admin of Company 2 cannot settle Company 1 kasbon voucher
        $c1Kasbon = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => 10,
            'sell_price' => 5000,
            'code' => 'C1KSB',
            'username' => 'C1KSB',
            'password' => 'C1KSB',
            'status' => 'available',
            'is_active' => true,
            'is_free' => false,
            'payment_method' => 'kasbon',
        ]);

        $this->withExceptionHandling();
        // Route model binding with CompanyScope returns 404 for cross-company single settle
        $this->actingAs($otherCompanyAdmin)
            ->withSession(['active_company_id' => 2])
            ->post("/vouchers/{$c1Kasbon->id}/settle-kasbon", [
                'payment_channel' => 'cash',
            ])->assertStatus(404);

        // Bulk settle receives raw IDs and must enforce 403 cross-tenant isolation
        $this->actingAs($otherCompanyAdmin)
            ->withSession(['active_company_id' => 2])
            ->post('/vouchers/bulk-settle-kasbon', [
                'ids' => [$c1Kasbon->id],
                'payment_channel' => 'cash',
            ])->assertStatus(403);
    }

    public function test_require_kasbon_profile_forces_system_voucher_into_penagihan_kasbon_invoice_with_zero_double_count(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');

        DB::table('voucher_profiles')->insert([
            'id' => 8,
            'company_id' => 1,
            'name' => '30 DAYS',
            'price' => 30000,
            'fee_reseller' => 0,
            'duration' => '30d',
            'is_customer_free' => false,
            'is_public_hotspot' => true,
            'require_kasbon' => true,
        ]);

        // 1. Single system generate attempting office_payment=system -> MUST be forced to kasbon + Penagihan Kasbon Invoice!
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'single',
                'voucher_profile_id' => 8,
                'username' => 'D30SYS01',
                'login_type' => 'username_only',
                'cost_type' => 'paid',
                'office_payment' => 'system',
                'buyer_name' => 'Pak Budi',
                'buyer_phone' => '081299998888',
            ])->assertRedirect()->assertSessionHas('success');

        $vSingle = Voucher::withoutGlobalScopes()->where('code', 'D30SYS01')->firstOrFail();
        $this->assertSame('kasbon', $vSingle->payment_method);
        $this->assertNotNull($vSingle->kasbon_invoice_id);

        $singleInv = Invoice::withoutGlobalScopes()->findOrFail($vSingle->kasbon_invoice_id);
        $this->assertTrue((bool) $singleInv->is_reseller_balance);
        $this->assertNull($singleInv->reseller_id);
        $this->assertSame(30000.0, (float) $singleInv->amount);
        $this->assertSame('unpaid', $singleInv->status);
        $this->assertStringContainsString('30 DAYS', (string) $singleInv->notes);
        $this->assertStringContainsString('Pak Budi', (string) $singleInv->notes);
        $this->assertStringContainsString('Pembuat: Admin #1', (string) $singleInv->notes);
        $this->assertSame($admin->id, (int) $vSingle->created_by);

        // 2. Bulk system generate (3x 30 DAYS) attempting office_payment=system -> MUST force kasbon + 1 Invoice Rp 90.000
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'bulk',
                'voucher_profile_id' => 8,
                'amount' => 3,
                'length' => 6,
                'prefix' => 'M30',
                'type' => 'vc',
                'combination' => 'alphanumeric',
                'cost_type' => 'paid',
                'office_payment' => 'system',
            ])->assertRedirect()->assertSessionHas('success');

        $bulkVouchers = Voucher::withoutGlobalScopes()->where('code', 'like', 'M30%')->get();
        $this->assertCount(3, $bulkVouchers);
        $bulkInvoiceIds = $bulkVouchers->pluck('kasbon_invoice_id')->unique()->filter()->values();
        $this->assertCount(1, $bulkInvoiceIds);
        $bulkInv = Invoice::withoutGlobalScopes()->findOrFail($bulkInvoiceIds->first());
        $this->assertSame(90000.0, (float) $bulkInv->amount);
        $this->assertSame('unpaid', $bulkInv->status);

        // 3. Wajib Kasbon (30 DAYS): direct bypass ditolak; wajib lewat Penagihan Kasbon (pending) lalu Validasi Finance!
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$singleInv->id}/collect", [
                'amount' => 30000,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'is_direct_payment' => true,
            ])->assertRedirect()->assertSessionHas('error');

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$singleInv->id}/collect", [
                'amount' => 30000,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'is_direct_payment' => false,
            ])->assertRedirect()->assertSessionHas('success');

        $pendingPayment = Payment::withoutGlobalScopes()->where('invoice_id', $singleInv->id)->firstOrFail();
        $this->assertSame('pending', $pendingPayment->status);
        $this->assertSame('kasbon', $vSingle->fresh()->payment_method);

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-settlements/{$pendingPayment->id}/approve")
            ->assertRedirect()->assertSessionHas('success');

        $singleInv->refresh();
        $vSingle->refresh();
        $this->assertSame('paid', $singleInv->status);
        $this->assertSame('cash', $vSingle->payment_method);
        $this->assertNotNull($vSingle->kasbon_paid_at);

        // Must NOT be double-counted in VoucherFinancialService (already counted via invoice payment!)
        $svc = app(VoucherFinancialService::class);
        $summary = $svc->getSummary(now()->startOfDay(), now()->endOfDay());
        $this->assertSame(0.0, $summary['total']);
    }

    public function test_consignment_vouchers_stay_zero_until_sold_and_settled_with_zero_double_counting_and_deletion_guard(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');
        $resellerUser = $this->makeUser(2, 1, 'reseller');
        $otherCompanyAdmin = $this->makeUser(3, 2, 'admin');

        // 1. Admin generates 5 bulk consignment vouchers for Reseller #30 (sell 5000, fee 1000 => modal 4000/pcs)
        $resp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'bulk',
                'voucher_profile_id' => 10,
                'amount' => 5,
                'length' => 6,
                'prefix' => 'KNS',
                'type' => 'vc',
                'combination' => 'alphanumeric',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'consignment',
            ]);
        $resp->assertRedirect()->assertSessionHas('success');

        // Balance untouched, NO invoice created, Buku Kas = Rp 0
        $this->assertSame(50000.0, (float) Reseller::find(30)->balance);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('reseller_id', 30)->count());

        $vouchers = Voucher::withoutGlobalScopes()->where('code', 'like', 'KNS%')->orderBy('id')->get();
        $this->assertCount(5, $vouchers);
        $this->assertTrue($vouchers->every(fn ($v) => $v->payment_method === 'consignment' && $v->consignment_settled_at === null));

        $svc = app(VoucherFinancialService::class);
        $start = now()->startOfDay();
        $end = now()->endOfDay();
        $this->assertSame(0.0, $svc->getSummary($start, $end)['total']);

        // 2. Mark 2 out of 5 consignment vouchers as sold -> Buku Kas STILL Rp 0 before Terima Setoran!
        $soldTwo = $vouchers->take(2);
        foreach ($soldTwo as $sv) {
            $sv->update(['status' => 'used', 'used_at' => now()]);
        }
        $this->assertSame(0.0, $svc->getSummary($start, $end)['total']);

        // 3. Reseller portal user attempting reseller_payment=consignment -> MUST be forced to balance!
        $this->actingAs($resellerUser)
            ->withSession(['login_portal' => 'reseller', 'active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'single',
                'voucher_profile_id' => 10,
                'username' => 'RSLKNS01',
                'login_type' => 'username_only',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'consignment',
            ])->assertRedirect();
        $forced = Voucher::withoutGlobalScopes()->where('code', 'RSLKNS01')->firstOrFail();
        $this->assertSame('balance', $forced->payment_method);
        $this->assertSame(46000.0, (float) Reseller::find(30)->balance);

        // 4. Cross-tenant admin cannot settle Company 1 reseller consignment
        $this->withExceptionHandling();
        $this->actingAs($otherCompanyAdmin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 2])
            ->post('/reseller-voucher-sales/30/settle-consignment', [
                'payment_channel' => 'cash',
            ])->assertStatus(404);
        $this->withoutExceptionHandling();

        // 5. Collector collects PARTIAL Rp 3.000 out of Rp 8.000 WITHOUT direct pay -> MUST be `pending` & Buku Kas = Rp 0!
        $collector = $this->makeUser(4, 1, 'collector');

        // Collector attempting bypass (is_direct_payment=true) MUST be rejected!
        $bypassResp = $this->actingAs($collector)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-voucher-sales/30/settle-consignment', [
                'payment_mode' => 'partial',
                'amount' => 3000,
                'payment_channel' => 'cash',
                'settled_date' => now()->toDateString(),
                'is_direct_payment' => true,
            ]);
        $bypassResp->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, ConsignmentSettlement::withoutGlobalScopes()->count());

        // Collector submits normal pending partial settlement Rp 3.000
        $partialSettleResp = $this->actingAs($collector)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-voucher-sales/30/settle-consignment', [
                'payment_mode' => 'partial',
                'amount' => 3000,
                'payment_channel' => 'cash',
                'settled_date' => now()->toDateString(),
                'notes' => 'Cicilan tahap 1',
                'is_direct_payment' => false,
            ]);
        $partialSettleResp->assertRedirect()->assertSessionHas('success');

        $firstSold = $soldTwo->first()->fresh();
        $secondSold = $soldTwo->last()->fresh();
        // While pending: vouchers NOT mutated yet & Buku Kas STILL Rp 0!
        $this->assertSame(0.0, (float) $firstSold->consignment_paid_amount);
        $this->assertNull($firstSold->consignment_settled_at);
        $this->assertSame(0.0, $svc->getSummary($start, $end)['total']);

        $firstSettlement = ConsignmentSettlement::withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $this->assertSame('pending', $firstSettlement->status);
        $this->assertSame(3000.0, (float) $firstSettlement->amount);
        $this->assertTrue((bool) $firstSettlement->is_partial);
        $this->assertSame(5000.0, (float) $firstSettlement->remaining_after);
        $this->assertSame('cash', $firstSettlement->payment_channel);

        // Deletion guard MUST block deleting sold consignment voucher while a pending settlement exists!
        $delSvc = app(\App\Services\VoucherDeletionService::class);
        $delWhilePending = $delSvc->deleteVouchers(collect([$firstSold]), $admin, 'admin');
        $this->assertFalse($delWhilePending['success']);
        $this->assertStringContainsString('Menunggu Validasi', $delWhilePending['message']);

        // Overpayment attempt while Rp 3.000 is pending (effective remaining = Rp 5.000; trying Rp 6.000 MUST fail!)
        $overpayResp = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-voucher-sales/30/settle-consignment', [
                'payment_mode' => 'partial',
                'amount' => 6000,
                'payment_channel' => 'transfer',
                'settled_date' => now()->toDateString(),
                'is_direct_payment' => true,
            ]);
        $overpayResp->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0.0, $svc->getSummary($start, $end)['total']);

        // 5a. Admin APPROVES pending Rp 3.000 in Pelunasan Reseller (/reseller-settlements/consignment/{id}/approve)
        // NOW FIFO allocates Rp 3.000 to voucher #1 & Buku Kas becomes Rp 3.000!
        $approveResp = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post("/reseller-settlements/consignment/{$firstSettlement->id}/approve");
        $approveResp->assertRedirect()->assertSessionHas('success');

        $firstSettlement->refresh();
        $firstSold->refresh();
        $this->assertSame('verified', $firstSettlement->status);
        $this->assertNotNull($firstSettlement->verified_at);
        $this->assertSame(3000.0, (float) $firstSold->consignment_paid_amount);
        $this->assertNull($firstSold->consignment_settled_at);
        $this->assertSame(0.0, (float) $secondSold->fresh()->consignment_paid_amount);

        // Buku Kas MUST record ONLY Rp 3.000 (actual validated cash received!) with BKM-VCS receipt!
        $partialSummary = $svc->getSummary($start, $end);
        $this->assertSame(3000.0, $partialSummary['consignment_settled_amount']);
        $this->assertSame(3000.0, $partialSummary['total']);

        // Deletion guard MUST block deleting partially-paid consignment voucher!
        $delPartial = $delSvc->deleteVouchers(collect([$firstSold]), $admin, 'admin');
        $this->assertFalse($delPartial['success']);
        $this->assertStringContainsString('memiliki setoran', $delPartial['message']);

        // 5b. Admin settles the remaining Rp 5.000 via Transfer with is_direct_payment=true (direct office payment!)
        $settleResp = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-voucher-sales/30/settle-consignment', [
                'payment_mode' => 'full',
                'payment_channel' => 'transfer',
                'settled_date' => now()->toDateString(),
                'notes' => 'Setoran pelunasan BCA',
                'is_direct_payment' => true,
            ]);
        $settleResp->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, Voucher::withoutGlobalScopes()->where('code', 'like', 'KNS%')->whereNotNull('consignment_settled_at')->count());
        $this->assertSame(3, Voucher::withoutGlobalScopes()->where('code', 'like', 'KNS%')->whereNull('consignment_settled_at')->count());
        $this->assertSame(4000.0, (float) $firstSold->fresh()->consignment_paid_amount);
        $this->assertSame(4000.0, (float) $secondSold->fresh()->consignment_paid_amount);

        // Financial report counts Rp 3.000 + Rp 5.000 = Rp 8.000 ONCE across 2 distinct BKM-VCS receipts (ZERO double counting!)
        $summary = $svc->getSummary($start, $end);
        $this->assertSame(8000.0, $summary['consignment_settled_amount']);
        $this->assertSame(2, $summary['consignment_settled_count']);
        $this->assertSame(0.0, $summary['cash_reseller_amount']);
        $this->assertSame(8000.0, $summary['total']);

        $ledger = $svc->getLedgerEntries($start, $end);
        $this->assertCount(2, $ledger);
        $this->assertStringStartsWith('vcs_', $ledger[0]['id']);
        $this->assertStringStartsWith('vcs_', $ledger[1]['id']);
        $ledgerAmounts = collect($ledger)->pluck('amount')->sort()->values()->all();
        $this->assertSame([3000.0, 5000.0], $ledgerAmounts);

        $transferEntry = collect($ledger)->firstWhere('payment_method', 'TRANSFER');
        $this->assertNotNull($transferEntry);
        $rawId = (int) substr($transferEntry['id'], 4);
        $receipt = $svc->resolveReceiptData('vcs', $rawId);
        $this->assertNotNull($receipt);
        $this->assertSame(5000.0, (float) $receipt['amount']);
        $this->assertSame('TRANSFER BANK', $receipt['method']);
        $this->assertStringStartsWith('BKM-VCS-', $receipt['docNumber']);

        // 6. Settling again when no unsettled sold vouchers remain -> error flash & still Rp 8.000
        $againResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post('/reseller-voucher-sales/30/settle-consignment', [
                'payment_channel' => 'cash',
                'is_direct_payment' => true,
            ]);
        $againResp->assertRedirect()->assertSessionHas('error');
        $this->assertSame(8000.0, $svc->getSummary($start, $end)['total']);

        // 7. Deletion guard: settled consignment cannot be deleted; unsold consignment deletes with Rp 0 balance refund
        $settledOne = $soldTwo->first()->fresh();
        $delSettled = $delSvc->deleteVouchers(collect([$settledOne]), $admin, 'admin');
        $this->assertFalse($delSettled['success']);
        $this->assertStringContainsString('memiliki setoran', $delSettled['message']);

        $unsoldOne = $vouchers->last()->fresh();
        $delUnsold = $delSvc->deleteVouchers(collect([$unsoldOne]), $admin, 'admin');
        $this->assertTrue($delUnsold['success']);
        $this->assertSame(0.0, $delUnsold['total_refunded']);
        $this->assertSame(46000.0, (float) Reseller::find(30)->balance);

        // 8. Mark 1 remaining consignment voucher as sold (Rp 4.000):
        //    8a. Pay PARTIAL Rp 1.500 (direct) + Rp 2.500 (pending -> cancel -> re-pay & approve) via Penagihan Reseller & Pelunasan Reseller!
        $thirdVoucher = $vouchers->get(2)->fresh();
        $thirdVoucher->update(['status' => 'used', 'used_at' => now()]);
        $billingPartialResp = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-billing/reseller/30/settle-consignment', [
                'payment_mode' => 'partial',
                'amount' => 1500,
                'payment_channel' => 'cash',
                'settled_date' => now()->toDateString(),
                'notes' => 'Cicil via penagihan reseller',
                'is_direct_payment' => true,
            ]);
        $billingPartialResp->assertRedirect()->assertSessionHas('success');
        $this->assertNull($thirdVoucher->fresh()->consignment_settled_at);
        $this->assertSame(1500.0, (float) $thirdVoucher->fresh()->consignment_paid_amount);
        $this->assertSame(9500.0, $svc->getSummary($start, $end)['consignment_settled_amount']);

        // Submit remaining Rp 2.500 as PENDING -> cancel it -> verify still Rp 9.500 -> resubmit & approve -> Rp 12.000!
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-billing/reseller/30/settle-consignment', [
                'payment_mode' => 'full',
                'payment_channel' => 'cash',
                'settled_date' => now()->toDateString(),
                'is_direct_payment' => false,
            ])->assertRedirect()->assertSessionHas('success');

        $pendingFinal = ConsignmentSettlement::withoutGlobalScopes()->where('status', 'pending')->latest('id')->firstOrFail();
        $this->assertSame(2500.0, (float) $pendingFinal->amount);
        $this->assertSame(9500.0, $svc->getSummary($start, $end)['consignment_settled_amount']);

        // Cancel pending settlement
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post("/reseller-settlements/consignment/{$pendingFinal->id}/cancel")
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(0, ConsignmentSettlement::withoutGlobalScopes()->where('status', 'pending')->count());

        // Resubmit Rp 2.500 as direct payment -> Rp 12.000!
        $billingFinalResp = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/reseller-billing/reseller/30/settle-consignment', [
                'payment_mode' => 'full',
                'payment_channel' => 'cash',
                'settled_date' => now()->toDateString(),
                'notes' => 'Pelunasan sisa via penagihan reseller',
                'is_direct_payment' => true,
            ]);
        $billingFinalResp->assertRedirect()->assertSessionHas('success');
        $this->assertNotNull($thirdVoucher->fresh()->consignment_settled_at);
        $this->assertSame(4000.0, (float) $thirdVoucher->fresh()->consignment_paid_amount);
        $this->assertSame(12000.0, $svc->getSummary($start, $end)['consignment_settled_amount']);
        $this->assertSame(12000.0, $svc->getSummary($start, $end)['total']);

        // After all sold consignment vouchers are validated/settled, reseller MUST disappear from `tab=consignment` even if unsold stock remains!
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->get('/reseller-billing?tab=consignment')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('stats.consignment.count', 0)
                ->where('stats.consignment.settled_total', 12000)
                ->has('consignmentResellers', 0)
            );

        // 9. Cancel that VERIFIED Rp 2.500 settlement -> MUST reverse voucher #3 back to paid=1500, settled_at=null & Buku Kas=9500!
        $verifiedFinal = ConsignmentSettlement::withoutGlobalScopes()->where('status', 'verified')->latest('id')->firstOrFail();
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post("/reseller-settlements/consignment/{$verifiedFinal->id}/cancel")
            ->assertRedirect()->assertSessionHas('success');
        $this->assertNull($thirdVoucher->fresh()->consignment_settled_at);
        $this->assertSame(1500.0, (float) $thirdVoucher->fresh()->consignment_paid_amount);
        $this->assertSame(9500.0, $svc->getSummary($start, $end)['consignment_settled_amount']);
        $this->assertSame(9500.0, $svc->getSummary($start, $end)['total']);

        // Reversing verified settlement brings reseller back into `tab=consignment` with Rp 2.500 due
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->get('/reseller-billing?tab=consignment')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('stats.consignment.count', 1)
                ->where('stats.consignment.total', 2500)
                ->has('consignmentResellers', 1)
            );
    }

    public function test_voucher_sales_detail_endpoint_separates_sold_stock_expired_and_enforces_company_isolation(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');
        $otherCompanyAdmin = $this->makeUser(3, 2, 'admin');

        Voucher::insert([
            [
                'company_id' => 1, 'reseller_id' => 30, 'voucher_profile_id' => 10,
                'code' => 'DTL-USED', 'username' => 'DTL-USED', 'status' => 'used',
                'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'consignment',
                'is_free' => false, 'used_at' => now()->subHours(2), 'created_at' => now()->subDay(), 'updated_at' => now(),
            ],
            [
                'company_id' => 1, 'reseller_id' => 30, 'voucher_profile_id' => 10,
                'code' => 'DTL-EXPUSED', 'username' => 'DTL-EXPUSED', 'status' => 'expired',
                'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'balance',
                'is_free' => false, 'used_at' => now()->subHour(), 'created_at' => now()->subDay(), 'updated_at' => now(),
            ],
            [
                'company_id' => 1, 'reseller_id' => 30, 'voucher_profile_id' => 10,
                'code' => 'DTL-STOK', 'username' => 'DTL-STOK', 'status' => 'available',
                'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'consignment',
                'is_free' => false, 'used_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'company_id' => 1, 'reseller_id' => 30, 'voucher_profile_id' => 10,
                'code' => 'DTL-EXPUNUSED', 'username' => 'DTL-EXPUNUSED', 'status' => 'expired',
                'sell_price' => 5000, 'fee_reseller' => 1000, 'payment_method' => 'balance',
                'is_free' => false, 'used_at' => null, 'created_at' => now()->subDays(2), 'updated_at' => now(),
            ],
        ]);

        // Cross-company admin MUST be blocked (404 via BelongsToCompany route binding / 403 via guard)
        $this->withExceptionHandling();
        $this->actingAs($otherCompanyAdmin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 2])
            ->getJson('/reseller-voucher-sales/30/detail?period=all')
            ->assertStatus(404);
        $this->withoutExceptionHandling();

        // Status `all` MUST return accurate status_counts and list previously sold vouchers FIRST ahead of newer stock
        $allRes = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->getJson('/reseller-voucher-sales/30/detail?period=all&status=all')
            ->assertOk()
            ->json();

        $this->assertSame(['all' => 4, 'sold' => 2, 'available' => 1, 'expired' => 2], $allRes['status_counts']);
        $this->assertSame(['DTL-EXPUSED', 'DTL-USED', 'DTL-STOK', 'DTL-EXPUNUSED'], array_column($allRes['vouchers'], 'code'));

        // Status `sold` MUST include both `used` and `expired` that have `used_at != null`, sorted newest used_at first
        $soldRes = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->getJson('/reseller-voucher-sales/30/detail?period=all&status=sold')
            ->assertOk()
            ->json();

        $this->assertSame(['DTL-EXPUSED', 'DTL-USED'], array_column($soldRes['vouchers'], 'code'));
        $this->assertSame(1, (int) $soldRes['vouchers'][0]['is_sold']);
        $this->assertNotEmpty($soldRes['vouchers'][0]['expires_at']);

        // Status `expired` MUST display ALL vouchers whose active validity has expired (`status = 'expired'`)
        $expRes = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->getJson('/reseller-voucher-sales/30/detail?period=all&status=expired')
            ->assertOk()
            ->json();

        $this->assertSame(['DTL-EXPUSED', 'DTL-EXPUNUSED'], array_column($expRes['vouchers'], 'code'));

        // `financial_summary` MUST compute totals across active filter, and inverted custom dates MUST auto-swap
        $this->assertSame(4, (int) $allRes['financial_summary']['qty']);
        $this->assertSame(16000.0, (float) $allRes['financial_summary']['modal_total']);
        $this->assertSame(20000.0, (float) $allRes['financial_summary']['sell_total']);
        $this->assertSame(4000.0, (float) $allRes['financial_summary']['profit_total']);

        $todayStr = now()->toDateString();
        $yesterdayStr = now()->subDay()->toDateString();
        $swappedRes = $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->getJson("/reseller-voucher-sales/30/detail?period=custom&start_date={$todayStr}&end_date={$yesterdayStr}")
            ->assertOk()
            ->json();

        $this->assertSame($yesterdayStr, $swappedRes['effective_start_date']);
        $this->assertSame($todayStr, $swappedRes['effective_end_date']);
        $this->assertSame(3, (int) $swappedRes['total_count']);
    }

    public function test_consignment_only_reseller_blocks_kasbon_and_enforces_consignment(): void
    {
        $admin = $this->makeUser(1, 1, 'admin');
        DB::table('resellers')->where('id', 30)->update(['voucher_payment_scheme' => 'consignment']);

        // 1. Attempting kasbon generation (bulk) for a consignment-only reseller MUST fail cleanly
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'bulk',
                'voucher_profile_id' => 10,
                'amount' => 3,
                'length' => 6,
                'type' => 'vc',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'kasbon',
            ])
            ->assertSessionHasErrors('reseller_payment');

        $this->assertSame(0, Voucher::withoutGlobalScopes()->where('reseller_id', 30)->count());
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('reseller_id', 30)->count());

        // 2. Attempting kasbon generation (single) MUST also fail cleanly
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'single',
                'voucher_profile_id' => 10,
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'kasbon',
            ])
            ->assertSessionHasErrors('reseller_payment');

        $this->assertSame(0, Voucher::withoutGlobalScopes()->where('reseller_id', 30)->count());

        // 3. Even if balance/stale option is sent, consignment-only enforces `consignment` without touching wallet
        $this->actingAs($admin)
            ->withSession(['login_portal' => 'admin', 'active_company_id' => 1])
            ->post('/vouchers', [
                'mode' => 'bulk',
                'voucher_profile_id' => 10,
                'amount' => 3,
                'length' => 6,
                'type' => 'vc',
                'cost_type' => 'paid',
                'reseller_id' => 30,
                'reseller_payment' => 'balance',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $created = Voucher::withoutGlobalScopes()->where('reseller_id', 30)->get();
        $this->assertCount(3, $created);
        $this->assertTrue($created->every(fn ($v) => $v->payment_method === 'consignment' && $v->kasbon_invoice_id === null));
        $this->assertSame(50000.0, (float) Reseller::withoutGlobalScopes()->find(30)->balance);
    }
}
