<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\RadiusService;
use App\Services\VoucherDeletionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class VoucherDataSafetyAndAuditTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.enabled' => false,
            'radius.connection' => 'sqlite',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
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

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 15, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 10, 2);
            $t->decimal('fee_admin', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->decimal('fee_partner', 15, 2)->default(0);
            $t->string('duration');
            $t->integer('shared_users')->default(1);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('require_kasbon')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('sell_price', 12, 2)->nullable();
            $t->decimal('fee_reseller', 12, 2)->nullable();
            $t->string('code')->unique();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_free')->default(false);
            $t->string('payment_method')->nullable();
            $t->date('kasbon_due_date')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->unsignedBigInteger('kasbon_invoice_id')->nullable();
            $t->timestamp('consignment_settled_at')->nullable();
            $t->decimal('consignment_paid_amount', 15, 2)->default(0);
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('hotspot_voucher_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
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

        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username');
            $t->timestamp('acctstarttime')->nullable();
        });

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'VIRUZS Pusat', 'is_holding' => true, 'status' => 'active'],
            ['id' => 5, 'name' => 'Dania Net', 'is_holding' => false, 'status' => 'active'],
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'superadmin@test.local',
            'role' => 'super admin',
            'is_active' => true,
        ]);

        $radiusMock = \Mockery::mock(RadiusService::class)->makePartial();
        $radiusMock->shouldReceive('guard')->andReturn(false);
        $radiusMock->shouldReceive('isProtectedCustomerCredentialForVoucher')->andReturn(false);
        $radiusMock->shouldReceive('disconnect')->andReturn(true);
        $radiusMock->shouldReceive('removeUser')->andReturn(true);
        $radiusMock->shouldReceive('voucherGroup')->andReturnUsing(fn ($id) => "vcp_{$id}");
        $radiusMock->shouldReceive('removeGroup')->andReturn(true);
        $this->app->instance(RadiusService::class, $radiusMock);

        session()->start();
    }

    public function test_restrict_migration_blocks_cascade_delete_and_profile_destroy_logs_audit(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $migration = require database_path('migrations/2026_12_25_160000_restrict_voucher_profile_cascade_deletes.php');
        $migration->up();

        $usedProfile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '5 JAM',
            'price' => 3000,
            'fee_reseller' => 1000,
            'duration' => '5h',
        ]);
        $emptyProfile = VoucherProfile::create([
            'company_id' => 1,
            'name' => 'PAKET KOSONG',
            'price' => 2000,
            'fee_reseller' => 500,
            'duration' => '3h',
        ]);

        Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $usedProfile->id,
            'code' => 'RINI-KEEP-1',
            'username' => 'RINI-KEEP-1',
            'status' => 'available',
            'payment_method' => 'consignment',
        ]);

        // Even at DB level, deleting a referenced profile MUST fail with FK restriction rather than cascading vouchers
        $threw = false;
        try {
            DB::table('voucher_profiles')->where('id', $usedProfile->id)->delete();
        } catch (\Throwable $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Database FK should restrict deleting a referenced voucher profile');
        $this->assertDatabaseHas('vouchers', ['code' => 'RINI-KEEP-1']);

        $mw = [CheckPermission::class, EnsureCompanyModule::class, PermissionMiddleware::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class];

        // Controller blocks deleting used profile
        $this->actingAs($this->admin)
            ->withoutMiddleware($mw)
            ->post("/vouchers/profiles/{$usedProfile->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('voucher_profiles', ['id' => $usedProfile->id]);

        // Controller allows deleting unused profile and writes AuditLog
        $this->actingAs($this->admin)
            ->withoutMiddleware($mw)
            ->post("/vouchers/profiles/{$emptyProfile->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('voucher_profiles', ['id' => $emptyProfile->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Hapus Profil Voucher',
            'entity_type' => VoucherProfile::class,
        ]);
    }

    public function test_voucher_deletion_service_protects_sold_unsettled_consignment_and_writes_audit_log(): void
    {
        Auth::setUser($this->admin);

        $profile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '12 JAM',
            'price' => 5000,
            'fee_reseller' => 1000,
            'duration' => '12h',
        ]);
        $reseller = Reseller::create([
            'company_id' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        $soldConsignmentExpired = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'KNS-SOLD-EXP',
            'username' => 'KNS-SOLD-EXP',
            'status' => 'expired',
            'payment_method' => 'consignment',
            'used_at' => now()->subDay(),
            'consignment_settled_at' => null,
        ]);

        $unusedConsignment = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'KNS-UNUSED',
            'username' => 'KNS-UNUSED',
            'status' => 'available',
            'payment_method' => 'consignment',
        ]);

        $service = app(VoucherDeletionService::class);

        $blocked = $service->deleteVouchers(collect([$soldConsignmentExpired]), $this->admin, '');
        $this->assertFalse($blocked['success']);
        $this->assertDatabaseHas('vouchers', ['id' => $soldConsignmentExpired->id]);

        $ok = $service->deleteVouchers(collect([$unusedConsignment]), $this->admin, '');
        $this->assertTrue($ok['success']);
        $this->assertSame(1, $ok['deleted_count']);
        $this->assertDatabaseMissing('vouchers', ['id' => $unusedConsignment->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'Hapus Voucher',
            'entity_type' => Voucher::class,
        ]);
        $log = AuditLog::latest('id')->first();
        $this->assertStringContainsString('KNS-UNUSED', (string) $log->notes);
    }

    public function test_dashboard_delete_all_expired_preserves_paid_reseller_vouchers_and_logs_audit(): void
    {
        $profile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '5 JAM',
            'price' => 3000,
            'fee_reseller' => 1000,
            'duration' => '5h',
        ]);
        $reseller = Reseller::create([
            'company_id' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        $officeExpired = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => null,
            'sell_price' => 3000,
            'code' => 'OFF-EXP-1',
            'username' => 'OFF-EXP-1',
            'status' => 'expired',
            'payment_method' => 'system',
        ]);

        $resellerExpired = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 3000,
            'fee_reseller' => 1000,
            'code' => 'RSL-EXP-1',
            'username' => 'RSL-EXP-1',
            'status' => 'expired',
            'payment_method' => 'cash',
            'used_at' => now()->subDay(),
        ]);

        $mw = [CheckPermission::class, EnsureCompanyModule::class, PermissionMiddleware::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class];

        $this->actingAs($this->admin)
            ->withoutMiddleware($mw)
            ->postJson('/dashboard/vouchers/delete-expired', [])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted_count', 1)
            ->assertJsonPath('remaining_expired_count', 1)
            ->assertJsonPath('remaining_deletable_count', 0)
            ->assertJsonPath('remaining_protected_count', 1);

        $this->assertDatabaseMissing('vouchers', ['id' => $officeExpired->id]);
        $this->assertDatabaseHas('vouchers', ['id' => $resellerExpired->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Hapus Voucher']);
    }

    public function test_bulk_delete_many_expired_vouchers_writes_large_audit_log_and_handles_zero_deletable_reseller_only(): void
    {
        $migration = require database_path('migrations/2026_12_26_173000_expand_audit_logs_status_columns_to_longtext.php');
        $migration->up();

        $profile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '3 JAM',
            'price' => 2000,
            'fee_reseller' => 500,
            'duration' => '3h',
        ]);
        $reseller = Reseller::create([
            'company_id' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 35; $i++) {
            Voucher::create([
                'company_id' => 1,
                'voucher_profile_id' => $profile->id,
                'reseller_id' => null,
                'sell_price' => 2000,
                'code' => sprintf('BULK-OFF-%03d', $i),
                'username' => sprintf('BULK-OFF-%03d', $i),
                'status' => 'expired',
                'payment_method' => 'system',
            ]);
        }

        $resellerBalanceExp = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 2000,
            'fee_reseller' => 500,
            'code' => 'RSL-BAL-EXP',
            'username' => 'RSL-BAL-EXP',
            'status' => 'expired',
            'payment_method' => 'balance',
            'used_at' => now()->subDay(),
        ]);

        $resellerConsignmentExp = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 2000,
            'fee_reseller' => 500,
            'code' => 'RSL-KNS-EXP',
            'username' => 'RSL-KNS-EXP',
            'status' => 'expired',
            'payment_method' => 'consignment',
            'used_at' => now()->subDay(),
        ]);

        $mw = [CheckPermission::class, EnsureCompanyModule::class, PermissionMiddleware::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class];

        // 1. Hapus 35 voucher sekaligus (>255 byte status_before JSON) harus sukses penuh + audit log tersimpan
        $this->actingAs($this->admin)
            ->withoutMiddleware($mw)
            ->postJson('/dashboard/vouchers/delete-expired', [])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted_count', 35)
            ->assertJsonPath('remaining_expired_count', 2)
            ->assertJsonPath('remaining_deletable_count', 0)
            ->assertJsonPath('remaining_protected_count', 2);

        $latestLog = AuditLog::latest('id')->first();
        $this->assertNotNull($latestLog);
        $this->assertGreaterThan(255, strlen((string) $latestLog->status_before));
        $decoded = json_decode((string) $latestLog->status_before, true);
        $this->assertSame(35, $decoded['deleted_count'] ?? null);

        // 2. Saat tersisa hanya voucher reseller dilindungi, delete-expired harus mengembalikan sisa akurat (bukan 0 palsu)
        $this->actingAs($this->admin)
            ->withoutMiddleware($mw)
            ->postJson('/dashboard/vouchers/delete-expired', [])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted_count', 0)
            ->assertJsonPath('remaining_expired_count', 2)
            ->assertJsonPath('remaining_deletable_count', 0)
            ->assertJsonPath('remaining_protected_count', 2);

        $this->assertDatabaseHas('vouchers', ['id' => $resellerBalanceExp->id]);
        $this->assertDatabaseHas('vouchers', ['id' => $resellerConsignmentExp->id]);
    }

    public function test_bulk_delete_with_skip_protected_deletes_eligible_and_preserves_settled_consignment(): void
    {
        $profile = VoucherProfile::create([
            'company_id' => 1,
            'name' => '5 JAM',
            'price' => 3000,
            'fee_reseller' => 1000,
            'duration' => '5h',
        ]);
        $reseller = Reseller::create([
            'company_id' => 1,
            'balance' => 0,
            'is_active' => true,
        ]);

        $settledConsignment = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 3000,
            'fee_reseller' => 1000,
            'code' => '7Q5PDN',
            'username' => '7Q5PDN',
            'status' => 'expired',
            'payment_method' => 'consignment',
            'used_at' => now()->subDays(2),
            'consignment_settled_at' => now()->subDay(),
            'consignment_paid_amount' => 2000,
        ]);

        $resellerBalanceExp1 = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 3000,
            'fee_reseller' => 1000,
            'code' => 'VCXC',
            'username' => 'VCXC',
            'status' => 'expired',
            'payment_method' => 'balance',
            'used_at' => now()->subDay(),
        ]);

        $resellerBalanceExp2 = Voucher::create([
            'company_id' => 1,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $reseller->id,
            'sell_price' => 3000,
            'fee_reseller' => 1000,
            'code' => 'Y2WR',
            'username' => 'Y2WR',
            'status' => 'expired',
            'payment_method' => 'balance',
            'used_at' => now()->subDay(),
        ]);

        $service = app(VoucherDeletionService::class);

        // Mode skipProtected=true: menghapus 2 voucher balance expired, melewati 1 konsinyasi terproteksi
        $res = $service->deleteVouchers(
            collect([$settledConsignment, $resellerBalanceExp1, $resellerBalanceExp2]),
            $this->admin,
            '',
            true
        );

        $this->assertTrue($res['success']);
        $this->assertSame(2, $res['deleted_count']);
        $this->assertSame(1, $res['skipped_count']);
        $this->assertDatabaseHas('vouchers', ['id' => $settledConsignment->id]);
        $this->assertDatabaseMissing('vouchers', ['id' => $resellerBalanceExp1->id]);
        $this->assertDatabaseMissing('vouchers', ['id' => $resellerBalanceExp2->id]);

        // Jika seluruh batch hanya berisi voucher terproteksi -> gagal informatif dengan skipped_count=1
        $allProtected = $service->deleteVouchers(collect([$settledConsignment]), $this->admin, '', true);
        $this->assertFalse($allProtected['success']);
        $this->assertSame(0, $allProtected['deleted_count']);
        $this->assertSame(1, $allProtected['skipped_count']);
    }
}
