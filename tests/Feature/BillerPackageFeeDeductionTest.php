<?php

namespace Tests\Feature;

use App\Http\Controllers\ResellerClientController;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillerPackageFeeDeductionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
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
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('biller');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('fee_reseller', 12, 2)->default(0);
            $t->decimal('fee_admin', 12, 2)->default(0);
            $t->decimal('fee_partner', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->string('area')->nullable();
            $t->string('identity_photo')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('active');
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->decimal('base_amount', 12, 2)->default(0);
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
            $t->boolean('can_pay_bills')->default(true);
            $t->boolean('can_sell_vouchers')->default(false);
            $t->string('tier')->default('regular');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 12, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number');
            $t->boolean('is_reseller_balance')->default(false);
            $t->integer('period_month')->default(12);
            $t->integer('period_year')->default(2026);
            $t->decimal('amount', 12, 2);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->string('payment_channel')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id');
            $t->decimal('amount', 12, 2);
            $t->string('payment_method')->nullable();
            $t->string('payment_channel')->nullable();
            $t->timestamp('payment_date')->nullable();
            $t->string('reference_number')->nullable();
            $t->string('status')->default('verified');
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->timestamps();
        });
    }

    public function test_biller_payment_deducts_2500_fee_from_package_price_without_extra_admin(): void
    {
        $companyId = DB::table('companies')->insertGetId(['name' => 'VIRUZS', 'created_at' => now(), 'updated_at' => now()]);
        $area = Area::create(['company_id' => $companyId, 'name' => 'Desa Sirnajaya']);

        $billerUser = User::create([
            'company_id' => $companyId,
            'name' => 'Loket Berkah',
            'email' => 'loket@test.local',
            'password' => bcrypt('secret'),
            'role' => 'biller',
            'is_active' => true,
        ]);

        $reseller = Reseller::create([
            'company_id' => $companyId,
            'user_id' => $billerUser->id,
            'outlet_name' => 'Loket Berkah Cell',
            'balance' => 500000,
            'is_active' => true,
            'can_pay_bills' => true,
            'status' => 'active',
        ]);

        // Package with explicit fee_reseller = 0 must fallback cleanly to 2500
        $pkg = InternetPackage::create([
            'company_id' => $companyId,
            'name' => 'INTERNET HEBAT 35 MBPS',
            'price' => 150000,
            'fee_reseller' => 0,
        ]);

        $cust = Customer::create([
            'company_id' => $companyId,
            'area_id' => $area->id,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-000101',
            'name' => 'Budi Santoso',
            'phone' => '08123456789',
            'status' => 'active',
            'service_status' => 'active',
            'base_amount' => 150000,
        ]);

        $inv = Invoice::create([
            'company_id' => $companyId,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202612-001',
            'is_reseller_balance' => false,
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 150000,
            'issued_date' => now()->toDateString(),
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'unpaid',
        ]);

        $this->actingAs($billerUser);
        $ctrl = app(ResellerClientController::class);

        $searchRes = $ctrl->searchCustomer(Request::create('/client-area/biller/search-customer', 'GET', ['q' => 'Budi']))->getData(true);
        $this->assertTrue($searchRes['success']);
        $this->assertSame(2500, (int) $searchRes['customers'][0]['unpaid_invoices'][0]['fee_reseller']);
        $this->assertSame(147500, (int) $searchRes['customers'][0]['unpaid_invoices'][0]['modal_cost']);

        $resp = $ctrl->payCustomerInvoice(Request::create('/client-area/biller/pay/' . $inv->id, 'POST'), $inv);
        $receipt = $resp->getSession()->get('billerReceipt');

        $this->assertNotNull($receipt);
        $this->assertSame(150000.0, (float) $receipt['amount']);
        $this->assertSame(2500.0, (float) $receipt['fee_reseller']);
        $this->assertSame(147500.0, (float) $receipt['modal_cost']);
        $this->assertSame(0, (int) $receipt['admin_fee']);
        $this->assertSame(150000.0, (float) $receipt['total_collected']);

        // Reseller wallet deducted by 147,500 only (500,000 - 147,500 = 352,500)
        $this->assertSame(352500.0, (float) $reseller->fresh()->balance);
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame(150000.0, (float) Payment::where('invoice_id', $inv->id)->first()->amount);
    }

    public function test_biller_payment_respects_tambah_admin_mode_when_explicitly_enabled(): void
    {
        $companyId = DB::table('companies')->insertGetId(['name' => 'VIRUZS', 'created_at' => now(), 'updated_at' => now()]);
        Setting::set('biller_fee_mode', 'tambah_admin');
        Setting::set('biller_admin_fee', '2500');

        $billerUser = User::create([
            'company_id' => $companyId,
            'name' => 'Loket Admin',
            'email' => 'loket2@test.local',
            'password' => bcrypt('secret'),
            'role' => 'biller',
            'is_active' => true,
        ]);

        Reseller::create([
            'company_id' => $companyId,
            'user_id' => $billerUser->id,
            'balance' => 300000,
            'is_active' => true,
            'can_pay_bills' => true,
            'status' => 'active',
        ]);

        $pkg = InternetPackage::create([
            'company_id' => $companyId,
            'name' => 'PAKET 20 MBPS',
            'price' => 150000,
            'fee_reseller' => 2500,
        ]);

        $cust = Customer::create([
            'company_id' => $companyId,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-000102',
            'name' => 'Siti Aminah',
            'status' => 'active',
            'service_status' => 'active',
            'base_amount' => 150000,
        ]);

        $inv = Invoice::create([
            'company_id' => $companyId,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202612-002',
            'is_reseller_balance' => false,
            'amount' => 150000,
            'status' => 'unpaid',
        ]);

        $this->actingAs($billerUser);
        $resp = app(ResellerClientController::class)->payCustomerInvoice(Request::create('/client-area/biller/pay/' . $inv->id, 'POST'), $inv);
        $receipt = $resp->getSession()->get('billerReceipt');

        $this->assertSame(2500, (int) $receipt['admin_fee']);
        $this->assertSame(152500.0, (float) $receipt['total_collected']);
    }
}
