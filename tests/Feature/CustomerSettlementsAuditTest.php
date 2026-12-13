<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerBillingController;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class CustomerSettlementsAuditTest extends TestCase
{
    private function setupInMemorySchema(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('role')->nullable();
            $table->boolean('is_active')->default(true);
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
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('invoice_number');
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_reseller_balance')->default(false);
            $table->string('status')->default('unpaid');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('collected_by')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('payment_channel', 150)->nullable();
            $table->string('reference_number')->nullable();
            $table->string('proof_image')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function test_authorization_blocks_collectors_from_approving_or_canceling_verified_payments(): void
    {
        $this->setupInMemorySchema();

        $admin = (new User())->forceFill(['id' => 1, 'name' => 'Super Admin', 'role' => 'admin']);
        $finance = (new User())->forceFill(['id' => 2, 'name' => 'Niken Kusumawati', 'role' => 'hrd & finance']);
        $collectorA = (new User())->forceFill(['id' => 10, 'name' => 'Kolektor A', 'role' => 'kolektor']);
        $collectorB = (new User())->forceFill(['id' => 11, 'name' => 'Kolektor B', 'role' => 'kolektor']);

        $pendingByA = (new Payment())->forceFill(['id' => 101, 'status' => 'pending', 'collected_by' => 10]);
        $verifiedByA = (new Payment())->forceFill(['id' => 102, 'status' => 'verified', 'collected_by' => 10]);
        $selfUploadPending = (new Payment())->forceFill(['id' => 103, 'status' => 'pending', 'collected_by' => null]);

        $controller = new CustomerBillingController();
        $canValidate = new ReflectionMethod($controller, 'canValidateSettlements');
        $canValidate->setAccessible(true);
        $canCancel = new ReflectionMethod($controller, 'canCancelSettlement');
        $canCancel->setAccessible(true);

        // Admin & HRD/Finance berhak memvalidasi & membatalkan semua setoran
        $this->assertTrue($canValidate->invoke($controller, $admin));
        $this->assertTrue($canValidate->invoke($controller, $finance));
        $this->assertTrue($canCancel->invoke($controller, $admin, $verifiedByA));
        $this->assertTrue($canCancel->invoke($controller, $finance, $verifiedByA));
        $this->assertTrue($canCancel->invoke($controller, $finance, $selfUploadPending));

        // Kolektor tidak boleh approve, tidak boleh cancel yang sudah verified, dan tidak boleh cancel milik kolektor lain / upload mandiri
        $this->assertFalse($canValidate->invoke($controller, $collectorA));
        $this->assertFalse($canCancel->invoke($controller, $collectorA, $verifiedByA));
        $this->assertFalse($canCancel->invoke($controller, $collectorB, $pendingByA));
        $this->assertFalse($canCancel->invoke($controller, $collectorA, $selfUploadPending));

        // Kolektor hanya boleh membatalkan setoran pending yang ia input sendiri
        $this->assertTrue($canCancel->invoke($controller, $collectorA, $pendingByA));
    }

    public function test_common_settlement_filters_handle_self_transfer_payment_gateway_proof_and_dates(): void
    {
        $this->setupInMemorySchema();

        DB::table('customers')->insert(['id' => 1, 'customer_code' => 'CUS-0001', 'name' => 'Budi', 'phone' => '08123']);
        DB::table('invoices')->insert(['id' => 1, 'customer_id' => 1, 'invoice_number' => 'INV-202612-0001', 'amount' => 150000, 'is_reseller_balance' => false, 'status' => 'paid']);

        DB::table('payments')->insert([
            [
                'id' => 1,
                'invoice_id' => 1,
                'customer_id' => 1,
                'collected_by' => null,
                'amount' => 150000,
                'payment_method' => 'transfer',
                'payment_channel' => 'Seabank - 901157538752 a.n. Deri Gantinayasa',
                'proof_image' => 'payment-proofs/cus-1.jpg',
                'payment_date' => '2026-12-13',
                'status' => 'verified',
                'notes' => '[Upload Bukti Transfer Mandiri via Client Area]',
            ],
            [
                'id' => 2,
                'invoice_id' => 1,
                'customer_id' => 1,
                'collected_by' => null,
                'amount' => 150000,
                'payment_method' => 'payment_gateway',
                'payment_channel' => 'QRIS Tripay',
                'proof_image' => null,
                'payment_date' => '2026-12-13',
                'status' => 'verified',
                'notes' => 'Auto callback',
            ],
            [
                'id' => 3,
                'invoice_id' => 1,
                'customer_id' => 1,
                'collected_by' => 2,
                'amount' => 150000,
                'payment_method' => 'transfer',
                'payment_channel' => null,
                'proof_image' => null,
                'payment_date' => '2026-12-09',
                'status' => 'verified',
                'notes' => 'Backdated transfer',
            ],
        ]);

        $controller = new CustomerBillingController();
        $applyFilters = new ReflectionMethod($controller, 'applySettlementCommonFilters');
        $applyFilters->setAccessible(true);

        // 1. Filter self_transfer hanya mengambil upload mandiri (bukan payment_gateway)
        $qSelf = Payment::query();
        $applyFilters->invoke($controller, $qSelf, Request::create('/customer-settlements', 'GET', ['collector_id' => 'self_transfer']), true);
        $this->assertSame([1], $qSelf->pluck('id')->all());

        // 2. Filter payment_gateway hanya mengambil payment_gateway
        $qPg = Payment::query();
        $applyFilters->invoke($controller, $qPg, Request::create('/customer-settlements', 'GET', ['collector_id' => 'payment_gateway']), true);
        $this->assertSame([2], $qPg->pluck('id')->all());

        // 3. Filter with_proof hanya mengambil yang memiliki proof_image
        $qProof = Payment::query();
        $applyFilters->invoke($controller, $qProof, Request::create('/customer-settlements', 'GET', ['has_proof' => 'with_proof']), true);
        $this->assertSame([1], $qProof->pluck('id')->all());

        // 4. Filter tanggal hari ini (2026-12-13) mengecualikan pembayaran backdated (2026-12-09)
        $qToday = Payment::query();
        $applyFilters->invoke($controller, $qToday, Request::create('/customer-settlements', 'GET', ['start_date' => '2026-12-13', 'end_date' => '2026-12-13']), true);
        $this->assertSame([1, 2], $qToday->orderBy('id')->pluck('id')->all());
    }
}
