<?php

namespace Tests\Feature;

use App\Http\Controllers\ResellerBillingController;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\RadiusService;
use App\Services\VoucherDeletionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MandatoryKasbonBillingValidationTest extends TestCase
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
            $t->boolean('is_holding')->default(false);
            $t->boolean('is_active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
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
            $t->decimal('incentive_rate', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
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

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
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
            $t->decimal('balance', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('approved');
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('duration')->default('30d');
            $t->decimal('price', 12, 2)->default(100000);
            $t->decimal('fee_reseller', 12, 2)->default(10000);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('require_kasbon')->default(false);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->integer('amount')->default(0);
            $t->date('due_date')->nullable();
            $t->date('issued_date')->nullable();
            $t->date('promise_date')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
            $t->string('promise_proof_photo')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->integer('amount')->default(0);
            $t->string('payment_method')->default('cash');
            $t->date('payment_date')->nullable();
            $t->text('notes')->nullable();
            $t->string('status')->default('pending');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->string('proof_image')->nullable();
            $t->string('reference_number')->nullable();
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('type')->default('auto');
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamp('incentive_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('renewed_from_id')->nullable();
            $t->string('code');
            $t->string('username');
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_renewal_archive')->default(false);
            $t->boolean('is_free')->default(false);
            $t->decimal('sell_price', 12, 2)->nullable();
            $t->decimal('fee_reseller', 12, 2)->nullable();
            $t->string('payment_method')->nullable();
            $t->date('kasbon_due_date')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->unsignedBigInteger('kasbon_invoice_id')->nullable();
            $t->text('kasbon_notes')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->string('buyer_name')->nullable();
            $t->string('buyer_phone')->nullable();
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

        DB::table('companies')->insert(['id' => 1, 'name' => 'VIRUZS', 'is_active' => true]);
        DB::table('users')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Profil 30 DAYS (Wajib Kasbon) & profil reguler (kasbon biasa)
        DB::table('voucher_profiles')->insert([
            [
                'id' => 1, 'company_id' => 1, 'name' => '30 HARI', 'duration' => '30d',
                'price' => 100000, 'fee_reseller' => 0, 'require_kasbon' => true,
            ],
            [
                'id' => 2, 'company_id' => 1, 'name' => '5 JAM', 'duration' => '5h',
                'price' => 5000, 'fee_reseller' => 0, 'require_kasbon' => false,
            ],
        ]);

        session()->start();
    }

    private function actAsAdmin(): void
    {
        $admin = User::find(1);
        Auth::setUser($admin);
        $this->actingAs($admin);

        $radiusMock = \Mockery::mock(RadiusService::class);
        $radiusMock->shouldReceive('guard')->andReturnNull();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $radiusMock->shouldReceive('ensureVoucherProfileGroupSynced')->andReturn(true);
        $radiusMock->shouldReceive('syncVouchers')->andReturn(true);
        $radiusMock->shouldReceive('isUsernameTakenAcrossSystem')->andReturn(false);
        $this->app->instance(RadiusService::class, $radiusMock);
    }

    public function test_mandatory_kasbon_30_day_cannot_be_settled_from_data_voucher_and_must_go_through_billing_and_validation(): void
    {
        $this->actAsAdmin();

        $invoice = Invoice::create([
            'company_id' => 1,
            'invoice_number' => 'INV-30DAY-01',
            'amount' => 100000,
            'status' => 'unpaid',
            'issued_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'period_month' => (int) now()->format('n'),
            'period_year' => (int) now()->format('Y'),
            'is_reseller_balance' => true,
            'notes' => 'Kasbon Voucher System VCMES58 (30 HARI)',
        ]);

        $voucher30 = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => 1,
            'sell_price' => 100000,
            'fee_reseller' => 0,
            'code' => 'VCMES58',
            'username' => 'VCMES58',
            'password' => 'VCMES58',
            'buyer_name' => 'Hikmah Aprilianti',
            'status' => 'used',
            'is_active' => true,
            'payment_method' => 'kasbon',
            'kasbon_invoice_id' => $invoice->id,
        ]);

        // 1. Pelunasan langsung via Data Voucher (single) HARUS DITOLAK
        $admin = User::find(1);
        $this->withoutMiddleware([
            CheckPermission::class,
            EnsureCompanyModule::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/vouchers/{$voucher30->id}/settle-kasbon", [
                'payment_channel' => 'cash',
            ])->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('Wajib Kasbon', (string) session('error'));
        $voucher30->refresh();
        $this->assertSame('kasbon', $voucher30->payment_method);
        $this->assertNull($voucher30->kasbon_paid_at);

        // 2. Collect dengan bypass langsung di kantor HARUS DITOLAK (wajib validasi)
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$invoice->id}/collect", [
                'amount' => 100000,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'is_direct_payment' => true,
            ])->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('wajib melalui validasi', strtolower((string) session('error')));
        $this->assertSame(0, Payment::count());
        $this->assertSame('unpaid', $invoice->fresh()->status);

        // 3. Collect reguler via Penagihan Kasbon -> menghasilkan Payment pending
        $collectResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$invoice->id}/collect", [
                'amount' => 100000,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'transfer',
                'notes' => 'Tagih lapangan 30 hari',
                'is_direct_payment' => false,
            ])->assertRedirect();
        $this->assertSame([], session('errors')?->all() ?? []);
        $this->assertNull(session('error'), (string) session('error'));
        $collectResp->assertSessionHas('success');

        $payment = Payment::firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('kasbon', $voucher30->fresh()->payment_method);
        $this->assertNull($voucher30->fresh()->kasbon_paid_at);

        // 4. Hapus voucher saat payment masih Pending HARUS DITOLAK
        $delResult = app(VoucherDeletionService::class)->deleteVouchers(collect([$voucher30->fresh()]), $admin);
        $this->assertFalse($delResult['success']);

        // 5. Cek tampilan di menu Validasi (settlements) tidak boleh muncul "Reseller #Unknown"
        $billingCtrl = new ResellerBillingController();
        $settleReq = Request::create('/reseller-settlements', 'GET', ['tab' => 'pending']);
        $settleReq->headers->set('X-Inertia', 'true');
        $route = new Route(['GET'], '/reseller-settlements', fn () => null);
        $route->name('reseller-settlements.index');
        $settleReq->setRouteResolver(fn () => $route);
        $this->app->instance('request', $settleReq);

        $settleProps = json_decode($billingCtrl->settlements($settleReq)->toResponse($settleReq)->getContent(), true)['props'];
        $row = $settleProps['payments']['data'][0];
        $this->assertSame('Hikmah Aprilianti', $row['reseller_name']);
        $this->assertTrue($row['is_system_voucher_kasbon']);
        $this->assertTrue($row['requires_validation_kasbon']);
        $this->assertStringContainsString('VCMES58', $row['voucher_summary']);

        // 6. Hapus tagihan ketika voucher masih aktif HARUS DITOLAK
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->delete("/reseller-billing/{$invoice->id}")
            ->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull(Invoice::find($invoice->id));

        // 7. Validasi (Approve) di Pelunasan Reseller -> Invoice PAID & Voucher 30 Hari otomatis LUNAS
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-settlements/{$payment->id}/approve")
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('transfer', $voucher30->fresh()->payment_method);
        $this->assertNotNull($voucher30->fresh()->kasbon_paid_at);

        // 8. Rollback pada Penagihan Kasbon -> Invoice kembali unpaid & Voucher kembali kasbon (kasbon_paid_at = null)
        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/reseller-billing/{$invoice->id}/rollback")
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame('kasbon', $voucher30->fresh()->payment_method);
        $this->assertNull($voucher30->fresh()->kasbon_paid_at);
    }

    public function test_renewing_expired_voucher_into_30_day_require_kasbon_forces_kasbon_invoice_and_deletable_when_unpaid(): void
    {
        $this->actAsAdmin();
        $admin = User::find(1);
        $this->withoutMiddleware([
            CheckPermission::class,
            EnsureCompanyModule::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);

        $expired = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => 2,
            'sell_price' => 5000,
            'fee_reseller' => 0,
            'code' => 'EX30A',
            'username' => 'EX30A',
            'password' => 'EX30A',
            'status' => 'expired',
            'is_active' => true,
            'payment_method' => 'system',
        ]);

        // Admin mencoba renew dengan payment_mode = cash ke profil 30 HARI (require_kasbon = true) -> dipaksa kasbon + buat Invoice
        $renewResp = $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->post("/vouchers/{$expired->id}/renew", [
                'voucher_profile_id' => 1,
                'payment_mode' => 'cash',
                'buyer_name' => 'Pak Andi',
            ])->assertRedirect();
        $this->assertSame([], session('errors')?->all() ?? []);
        $this->assertNull(session('error'), (string) session('error'));
        $renewResp->assertSessionHas('success');

        $renewed = Voucher::where('renewed_from_id', $expired->id)->firstOrFail();
        $this->assertSame('kasbon', $renewed->payment_method);
        $this->assertNotNull($renewed->kasbon_invoice_id);
        $inv = Invoice::findOrFail($renewed->kasbon_invoice_id);
        $this->assertTrue((bool) $inv->is_reseller_balance);
        $this->assertSame(100000, (int) $inv->amount);

        // Jika voucher belum terbayar/dipakai lalu dihapus -> invoice kosong ikut bersih agar tidak jadi piutang hantu
        $delResult = app(VoucherDeletionService::class)->deleteVouchers(collect([$renewed]), User::find(1));
        $this->assertTrue($delResult['success']);
        $this->assertNull(Invoice::find($inv->id));
    }
}
