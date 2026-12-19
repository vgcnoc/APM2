<?php

namespace Tests\Feature;

use App\Http\Controllers\ChronicMonitoringController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerReportController;
use App\Http\Controllers\NetworkMaintenanceController;
use App\Http\Controllers\ResellerBalanceRequestController;
use App\Http\Controllers\ResellerBillingController;
use App\Http\Controllers\ResellerController;
use App\Http\Controllers\ResellerSettingController;
use App\Http\Controllers\StockInOutController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerSocializationVisit;
use App\Models\Invoice;
use App\Models\MaterialTransaction;
use App\Models\NetworkMaintenance;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RemainingDomainsAuditFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');

        $this->createSchemas();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Company::create(['id' => 1, 'name' => 'PT Viruzs', 'code' => 'VGC', 'status' => 'active', 'is_holding' => true]);
        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'Area A']);
        session(['active_company_id' => 1]);
    }

    private function createSchemas(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_holding')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->integer('area_id')->nullable();
            $t->json('area_ids')->nullable();
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->default('x');
            $t->string('role')->default('staff');
            $t->integer('area_id')->nullable();
            $t->json('area_ids')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_super_admin')->default(false);
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->nullable();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number');
            $t->decimal('amount', 12, 2);
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('amount', 12, 2);
            $t->dateTime('payment_date')->nullable();
            $t->string('payment_method')->default('cash');
            $t->string('status')->default('pending');
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->timestamps();
        });

        Schema::create('network_maintenances', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('maintenance_number')->nullable();
            $t->string('title');
            $t->string('status')->default('scheduled');
            $t->timestamps();
        });

        Schema::create('customer_socialization_visits', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('visit_number')->nullable();
            $t->string('status')->default('scheduled');
            $t->timestamps();
        });

        Schema::create('customer_socialization_visit_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('visit_id');
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('tier')->default('regular');
            $t->decimal('balance', 14, 2)->default(0);
            $t->string('status')->default('pending');
            $t->boolean('is_active')->default(false);
            $t->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->decimal('amount', 14, 2);
            $t->string('payment_method')->default('transfer');
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('transaction_number')->nullable();
            $t->string('purpose')->nullable();
            $t->string('status')->default('approved');
            $t->timestamps();
        });

        Schema::create('material_transaction_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('material_transaction_id');
            $t->unsignedBigInteger('material_id');
            $t->decimal('quantity', 10, 2)->default(1);
            $t->timestamps();
        });
    }

    private function makeUser(string $role, array $perms = [], ?int $areaId = null): User
    {
        $user = User::create([
            'company_id' => 1,
            'name' => 'User ' . uniqid(),
            'email' => uniqid('u_') . '@test.local',
            'role' => $role,
            'area_id' => $areaId,
            'is_active' => true,
            'is_super_admin' => $role === 'super admin',
        ]);

        foreach ($perms as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }

        return $user;
    }

    public function test_network_maintenance_and_chronic_monitoring_block_view_only_writes(): void
    {
        $viewOnly = $this->makeUser('staff', ['menu_network_maintenance', 'menu_chronic_monitoring', 'chronic_monitoring_view_all']);
        Auth::login($viewOnly);

        $maintController = new NetworkMaintenanceController();
        try {
            $maintController->store(Request::create('/network-maintenance', 'POST'));
            $this->fail('View-only maintenance user must not create maintenance');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $maint = NetworkMaintenance::create(['company_id' => 1, 'area_id' => 1, 'title' => 'Perapihan Jalur']);
        try {
            $maintController->destroy($maint);
            $this->fail('View-only maintenance user must not delete maintenance');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $cust = Customer::create(['company_id' => 1, 'name' => 'Pelanggan A', 'area_id' => 1]);
        $visit = CustomerSocializationVisit::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'area_id' => 1,
            'visit_number' => 'VIS-001',
        ]);

        $chronicController = new ChronicMonitoringController();
        try {
            $chronicController->updateVisitReport(Request::create("/chronic/visits/{$visit->id}", 'POST'), $visit);
            $this->fail('View-only chronic user must not submit visit report');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $chronicController->destroyVisit($visit);
            $this->fail('View-only chronic user must not delete visit');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_customer_inline_endpoints_block_view_only_users(): void
    {
        $viewOnly = $this->makeUser('staff', ['menu_customers_all', 'menu_customers_survey', 'menu_customers_installed', 'menu_customers_activation']);
        Auth::login($viewOnly);

        $cust = Customer::create(['company_id' => 1, 'name' => 'Calon Pelanggan', 'area_id' => 1]);
        $ctrl = new CustomerController();

        foreach (['updateSurveySchedule', 'updateSurveyReport', 'updateInstallationSchedule', 'updateInstallationReport', 'updateActivation'] as $method) {
            try {
                $ctrl->{$method}(Request::create("/customers/{$cust->id}/{$method}", 'POST'), $cust);
                $this->fail("View-only user must be blocked from {$method}()");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_customer_report_includes_customers_with_null_service_status(): void
    {
        $admin = $this->makeUser('admin');
        Auth::login($admin);

        $custNull = Customer::create([
            'company_id' => 1,
            'name' => 'Pelanggan Null Service Status',
            'area_id' => 1,
            'status' => 'active',
            'service_status' => null,
        ]);
        $custGratis = Customer::create([
            'company_id' => 1,
            'name' => 'Pelanggan Gratis',
            'area_id' => 1,
            'status' => 'active',
            'service_status' => 'gratis',
        ]);

        Invoice::create([
            'company_id' => 1,
            'customer_id' => $custNull->id,
            'invoice_number' => 'INV-202612-1001',
            'amount' => 120000,
            'issued_date' => now()->toDateString(),
            'status' => 'unpaid',
        ]);
        Invoice::create([
            'company_id' => 1,
            'customer_id' => $custGratis->id,
            'invoice_number' => 'INV-202612-1002',
            'amount' => 999999,
            'issued_date' => now()->toDateString(),
            'status' => 'unpaid',
        ]);

        $req = Request::create('/customer-reports', 'GET', [
            'month' => now()->month,
            'year' => now()->year,
        ]);
        $req->setUserResolver(fn () => $admin);

        $inertiaResp = (new CustomerReportController())->index($req);
        $ref = new \ReflectionProperty($inertiaResp, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($inertiaResp);

        $this->assertEquals(120000.0, (float) $props['summary']['piutang']);
    }

    public function test_reseller_and_balance_and_settlement_controllers_block_view_only_users(): void
    {
        $viewOnly = $this->makeUser('staff', ['menu_resellers', 'menu_reseller_requests', 'menu_reseller_settlements']);
        Auth::login($viewOnly);

        $reseller = Reseller::create(['company_id' => 1, 'tier' => 'regular', 'balance' => 100000, 'status' => 'pending']);
        $balReq = ResellerBalanceRequest::create(['company_id' => 1, 'reseller_id' => $reseller->id, 'amount' => 50000, 'status' => 'pending']);
        $inv = Invoice::create([
            'company_id' => 1,
            'reseller_id' => $reseller->id,
            'invoice_number' => 'INV-RES-1',
            'amount' => 50000,
            'is_reseller_balance' => true,
            'status' => 'unpaid',
        ]);
        $payment = Payment::create([
            'company_id' => 1,
            'invoice_id' => $inv->id,
            'amount' => 50000,
            'status' => 'pending',
        ]);

        $resCtrl = new ResellerController();
        try {
            $resCtrl->update(Request::create("/resellers/{$reseller->id}", 'POST'), $reseller);
            $this->fail('View-only reseller user must not update reseller');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            $resCtrl->destroy($reseller);
            $this->fail('View-only reseller user must not delete reseller');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $balCtrl = new ResellerBalanceRequestController();
        try {
            $balCtrl->approve(Request::create("/reseller-requests/{$balReq->id}/approve", 'POST'), $balReq);
            $this->fail('View-only user must not approve balance request');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $billCtrl = new ResellerBillingController();
        try {
            $billCtrl->approve(Request::create("/reseller-settlements/{$payment->id}/approve", 'POST'), $payment);
            $this->fail('View-only user must not approve reseller settlement');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $setCtrl = new ResellerSettingController();
        try {
            $setCtrl->approveReseller(Request::create("/resellers/{$reseller->id}/approve", 'POST'), $reseller);
            $this->fail('View-only user must not approve self-registered reseller');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_stock_in_out_blocks_unauthorized_writes(): void
    {
        $viewOnly = $this->makeUser('staff', ['menu_materials']);
        Auth::login($viewOnly);

        $ctrl = new StockInOutController();
        try {
            $ctrl->store(Request::create('/stok-in-out', 'POST'));
            $this->fail('View-only user must not create stock in/out');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $trx = MaterialTransaction::create(['company_id' => 1, 'area_id' => 1, 'transaction_number' => 'MUT-01', 'purpose' => 'Mutasi']);
        try {
            $ctrl->destroy($trx->id);
            $this->fail('View-only user must not delete stock in/out');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
