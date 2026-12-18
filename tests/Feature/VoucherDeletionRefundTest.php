<?php

namespace Tests\Feature;

use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Services\RadiusService;
use App\Services\VoucherDeletionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherDeletionRefundTest extends TestCase
{
    private VoucherDeletionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->nullable();
            $t->integer('user_id')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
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

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->nullable();
            $t->integer('voucher_profile_id')->nullable();
            $t->integer('reseller_id')->nullable();
            $t->integer('renewed_from_id')->nullable();
            $t->integer('kasbon_invoice_id')->nullable();
            $t->timestamp('kasbon_paid_at')->nullable();
            $t->decimal('sell_price', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->string('code')->unique();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->boolean('is_free')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_renewal_archive')->default(false);
            $t->string('payment_method')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        DB::table('resellers')->insert([
            'id' => 9,
            'company_id' => 1,
            'user_id' => 77,
            'balance' => 10000,
        ]);

        $radiusMock = \Mockery::mock(RadiusService::class);
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $this->service = new VoucherDeletionService($radiusMock);
    }

    private function mockActor(string $role, int $id = 1): User
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->id = $id;
        $user->company_id = 1;
        $user->role = $role;
        $user->shouldReceive('hasAnyRole')->andReturnUsing(fn ($roles) => in_array($role, $roles, true));
        return $user;
    }

    public function test_unused_balance_voucher_refunds_reseller_modal_atomically(): void
    {
        $v = Voucher::create([
            'company_id' => 1,
            'reseller_id' => 9,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'V-BAL001',
            'username' => 'V-BAL001',
            'status' => 'available',
            'payment_method' => 'balance',
        ]);

        $res = $this->service->deleteVouchers(collect([$v]), $this->mockActor('reseller', 77), 'reseller');

        $this->assertTrue($res['success']);
        $this->assertSame(1, $res['deleted_count']);
        $this->assertSame(1, $res['refunded_count']);
        $this->assertSame(4000.0, (float) $res['total_refunded']);
        $this->assertSame(14000.0, (float) Reseller::find(9)->balance);
        $this->assertDatabaseHas('reseller_transactions', [
            'reseller_id' => 9,
            'type' => 'credit',
            'amount' => 4000,
            'reference_id' => 'VOUCHER-REFUND-' . $v->id,
        ]);
        $this->assertNull(Voucher::find($v->id));
    }

    public function test_reseller_cannot_delete_used_voucher_and_admin_delete_never_refunds_used_or_expired(): void
    {
        $used = Voucher::create([
            'company_id' => 1,
            'reseller_id' => 9,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'V-USED1',
            'username' => 'V-USED1',
            'status' => 'used',
            'payment_method' => 'balance',
            'used_at' => now(),
        ]);

        $resReseller = $this->service->deleteVouchers(collect([$used]), $this->mockActor('reseller', 77), 'reseller');
        $this->assertFalse($resReseller['success']);
        $this->assertNotNull(Voucher::find($used->id));
        $this->assertSame(10000.0, (float) Reseller::find(9)->balance);

        $resAdmin = $this->service->deleteVouchers(collect([$used]), $this->mockActor('admin', 1), '');
        $this->assertTrue($resAdmin['success']);
        $this->assertSame(0, $resAdmin['refunded_count']);
        $this->assertSame(10000.0, (float) Reseller::find(9)->balance);
        $this->assertNull(Voucher::find($used->id));
    }

    public function test_cash_free_kasbon_expired_and_duplicate_refund_never_credit_balance(): void
    {
        $vCash = Voucher::create([
            'company_id' => 1,
            'reseller_id' => 9,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'V-CASH1',
            'username' => 'V-CASH1',
            'status' => 'available',
            'payment_method' => 'cash',
        ]);
        $vExpired = Voucher::create([
            'company_id' => 1,
            'reseller_id' => 9,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'V-EXP1',
            'username' => 'V-EXP1',
            'status' => 'expired',
            'payment_method' => 'balance',
        ]);
        $vEligible = Voucher::create([
            'company_id' => 1,
            'reseller_id' => 9,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'V-BAL002',
            'username' => 'V-BAL002',
            'status' => 'available',
            'payment_method' => 'balance',
        ]);

        // Pre-seed duplicate reference guard test
        $vDup = Voucher::create([
            'company_id' => 1,
            'reseller_id' => 9,
            'sell_price' => 5000,
            'fee_reseller' => 1000,
            'code' => 'V-DUP1',
            'username' => 'V-DUP1',
            'status' => 'available',
            'payment_method' => 'balance',
        ]);
        ResellerTransaction::create([
            'reseller_id' => 9,
            'type' => 'credit',
            'amount' => 4000,
            'reference_id' => 'VOUCHER-REFUND-' . $vDup->id,
        ]);

        $res = $this->service->deleteVouchers(
            collect([$vCash, $vExpired, $vEligible, $vDup]),
            $this->mockActor('admin', 1),
            ''
        );

        $this->assertTrue($res['success']);
        $this->assertSame(4, $res['deleted_count']);
        $this->assertSame(1, $res['refunded_count']);
        $this->assertSame(4000.0, (float) $res['total_refunded']);
        $this->assertSame(14000.0, (float) Reseller::find(9)->balance);
    }
}
