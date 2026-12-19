<?php

namespace Tests\Feature;

use App\Http\Controllers\CbpRequestController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NetworkDataController;
use App\Http\Controllers\OperationalDailyProgressController;
use App\Models\Area;
use App\Models\CbpRequest;
use App\Models\Customer;
use App\Models\CustomerInstalledMaterial;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Odp;
use App\Models\Ont;
use App\Models\TechnicianSchedule;
use App\Models\User;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class CbpCompletionLifecycleTest extends TestCase
{
    private Area $area;
    private InternetPackage $package;
    private User $admin;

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
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(100000);
            $t->string('type')->default('pppoe');
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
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
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('billing_type')->default('postpaid');
            $t->string('billing_cycle')->default('monthly');
            $t->unsignedInteger('billing_day')->default(1);
            $t->string('status')->nullable()->default('active');
            $t->string('service_status')->default('berbayar');
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('cancel_date')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->timestamp('billing_manual_active_at')->nullable();
            $t->boolean('billing_isolation_pending')->default(false);
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->string('status')->nullable()->default('active');
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->string('status')->nullable()->default('active');
            $t->timestamps();
        });
        Schema::create('odp_ports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('odp_id');
            $t->integer('port_number');
            $t->string('status')->default('available');
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('customer_installed_materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('material_id')->nullable();
            $t->string('item_name');
            $t->decimal('quantity', 10, 2)->default(1);
            $t->string('unit')->default('pcs');
            $t->string('serial_number')->nullable();
            $t->string('status')->default('installed');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('type')->default('installation');
            $t->string('status')->default('pending');
            $t->date('scheduled_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('cbp_number')->unique();
            $t->unsignedBigInteger('customer_id');
            $t->text('reason')->nullable();
            $t->string('status')->default('pending');
            $t->date('scheduled_date')->nullable();
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('notes')->nullable();
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->string('photo')->nullable();
            $t->text('photos')->nullable();
            $t->timestamp('sent_to_schedule_at')->nullable();
            $t->unsignedBigInteger('sent_to_schedule_by')->nullable();
            $t->text('dispatch_notes')->nullable();
            $t->timestamp('rescheduled_at')->nullable();
            $t->unsignedBigInteger('rescheduled_by')->nullable();
            $t->text('reschedule_reason')->nullable();
            $t->integer('reschedule_count')->default(0);
            $t->timestamps();
        });
        Schema::create('cbp_request_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cbp_request_id');
            $t->unsignedBigInteger('user_id');
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number');
            $t->decimal('amount', 12, 2)->default(100000);
            $t->decimal('paid_amount', 12, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('due_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('type')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('status')->default('pending');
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

        DB::table('companies')->insert(['id' => 1, 'name' => 'Test ISP']);
        $this->area = Area::create(['company_id' => 1, 'name' => 'BC 3', 'code' => 'BC3']);
        $this->package = InternetPackage::create(['company_id' => 1, 'name' => 'Paket 10M', 'price' => 100000]);
        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'area_id' => $this->area->id,
        ]);

        $this->actingAs($this->admin);
    }

    public function test_completed_cbp_prevents_ghost_cbp_on_customer_terminate_and_invoice_stop_permanen(): void
    {
        $customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-002228',
            'name' => 'Salman banny',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'status' => 'terminated',
            'service_status' => 'berhenti',
            'activation_date' => '2026-08-01',
        ]);

        // Historical dismantled material + completed old installation before CBP
        CustomerInstalledMaterial::create([
            'customer_id' => $customer->id,
            'item_name' => 'ONT ZTE',
            'status' => 'dismantled',
        ]);
        $oldSchedule = new TechnicianSchedule([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'type' => 'installation',
            'status' => 'done',
            'scheduled_date' => '2026-08-01',
        ]);
        $oldSchedule->created_at = '2026-08-01 10:00:00';
        $oldSchedule->updated_at = '2026-08-01 10:00:00';
        $oldSchedule->saveQuietly();

        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-20261122-0001',
            'customer_id' => $customer->id,
            'status' => 'completed',
            'completed_at' => '2026-11-22 14:35:00',
        ]);

        $this->assertTrue($customer->hasCompletedDismantleWithoutNewEquipment());
        $this->assertFalse($customer->needsDeviceDismantleCbp());

        // Triggering Customer::updated termination must NOT create a ghost CBP
        $customer->update(['status' => 'active']);
        $customer->update(['status' => 'terminated']);
        $this->assertSame(1, CbpRequest::where('customer_id', $customer->id)->count());

        // Triggering InvoiceController::stopPermanen must NOT create a ghost CBP either
        $invoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202612-1207',
            'amount' => 150000,
            'status' => 'unpaid',
        ]);

        $controller = app(InvoiceController::class);
        $request = Request::create("/invoices/{$invoice->id}/stop-permanen", 'POST', [
            'reason' => 'Tunggakan',
            'notes' => 'sudah di cabut tinggal isi',
        ]);
        $request->setUserResolver(fn () => $this->admin);

        $response = $controller->stopPermanen($request, $invoice, app(RadiusService::class));
        $this->assertTrue($response->isRedirect());
        $this->assertSame(1, CbpRequest::where('customer_id', $customer->id)->count());
    }

    public function test_manual_store_rejects_already_dismantled_or_open_cbp_customer(): void
    {
        $customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-9001',
            'name' => 'Siti Dismantled',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'status' => 'terminated',
            'service_status' => 'berhenti',
            'activation_date' => '2026-07-01',
        ]);

        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-20261110-0001',
            'customer_id' => $customer->id,
            'status' => 'completed',
            'completed_at' => '2026-11-10 12:00:00',
        ]);

        $controller = app(CbpRequestController::class);
        $request = Request::create('/cbp', 'POST', [
            'customer_id' => $customer->id,
            'reason' => 'Test duplikat',
        ]);
        $request->setUserResolver(fn () => $this->admin);

        $controller->store($request, app(RadiusService::class));
        $this->assertSame(1, CbpRequest::where('customer_id', $customer->id)->count());
    }

    public function test_customer_with_newer_ont_after_completed_cbp_still_needs_new_cbp(): void
    {
        $customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-9002',
            'name' => 'Reinstalled User',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'status' => 'active',
            'activation_date' => '2026-12-01',
        ]);

        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-20261101-0001',
            'customer_id' => $customer->id,
            'status' => 'completed',
            'completed_at' => '2026-11-01 12:00:00',
        ]);

        Ont::create([
            'ont_id' => 'V1001',
            'company_id' => 1,
            'customer_id' => $customer->id,
            'area_id' => $this->area->id,
            'serial_number' => 'ZTEG-NEW-001',
            'status' => 'active',
        ]);

        $this->assertFalse($customer->hasCompletedDismantleWithoutNewEquipment());
        $this->assertTrue($customer->needsDeviceDismantleCbp());

        $customer->update(['status' => 'terminated', 'service_status' => 'berhenti']);
        $this->assertSame(2, CbpRequest::where('customer_id', $customer->id)->count());
    }

    public function test_operational_daily_progress_hides_duplicate_open_and_old_completed_cbps(): void
    {
        $today = now()->toDateString();

        // Customer 1: already completed earlier, has erroneous newer pending CBP -> BOTH must be hidden on $today
        $doneCustomer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-DONE',
            'name' => 'Salman Already Done',
            'area_id' => $this->area->id,
            'status' => 'terminated',
            'activation_date' => '2026-08-01',
        ]);
        $oldCompleted = CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-20261122-0099',
            'customer_id' => $doneCustomer->id,
            'status' => 'completed',
            'scheduled_date' => $today, // even if scheduled_date matches today, completed earlier must stay hidden!
            'reschedule_count' => 1,
            'rescheduled_at' => now(),
            'completed_at' => now()->subDays(5),
        ]);
        $oldCompleted->created_at = now()->subDays(7);
        $oldCompleted->saveQuietly();

        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-20261219-0099',
            'customer_id' => $doneCustomer->id,
            'status' => 'pending',
            'scheduled_date' => $today,
            'sent_to_schedule_at' => now(),
        ]);

        // Customer 2: legitimate open CBP with attached ONT -> MUST still appear
        $activePullCustomer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-OPEN',
            'name' => 'Pending Pull Customer',
            'area_id' => $this->area->id,
            'status' => 'terminated',
            'activation_date' => '2026-09-01',
        ]);
        Ont::create([
            'ont_id' => 'V1002',
            'company_id' => 1,
            'customer_id' => $activePullCustomer->id,
            'area_id' => $this->area->id,
            'serial_number' => 'ZTEG-STILL-ACTIVE',
            'status' => 'active',
        ]);
        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-20261219-0100',
            'customer_id' => $activePullCustomer->id,
            'status' => 'pending',
            'scheduled_date' => $today,
            'sent_to_schedule_at' => now(),
        ]);

        $controller = app(OperationalDailyProgressController::class);
        $method = new ReflectionMethod($controller, 'getCbpData');
        $method->setAccessible(true);

        $rows = $method->invoke($controller, $today, $this->area->id);

        $names = array_column($rows, 'customer_name');
        $this->assertNotContains('Salman Already Done', $names);
        $this->assertContains('Pending Pull Customer', $names);
    }

    public function test_pull_ont_auto_completes_open_cbp_when_no_remaining_devices(): void
    {
        $customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-PULL',
            'name' => 'Manual Pull Customer',
            'area_id' => $this->area->id,
            'status' => 'terminated',
            'service_status' => 'berhenti',
        ]);
        $ont = Ont::create([
            'ont_id' => 'V1003',
            'company_id' => 1,
            'customer_id' => $customer->id,
            'area_id' => $this->area->id,
            'serial_number' => 'SN-PULL-123',
            'status' => 'active',
        ]);
        $cbp = CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-PULL-0001',
            'customer_id' => $customer->id,
            'status' => 'pending',
        ]);

        $controller = app(CustomerController::class);
        $request = Request::create("/customers/{$customer->id}/pull-ont", 'POST');
        $request->setUserResolver(fn () => $this->admin);

        $controller->pullOnt($request, $customer);

        $ont->refresh();
        $cbp->refresh();

        $this->assertNull($ont->customer_id);
        $this->assertSame('in_stock', $ont->status);
        $this->assertSame('completed', $cbp->status);
        $this->assertNotNull($cbp->completed_at);
    }

    public function test_cancel_cbp_preserves_valid_service_status_and_reactivate_cancels_open_cbp(): void
    {
        $gratisCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-GRATIS',
            'name' => 'Gratis Customer',
            'area_id' => $this->area->id,
            'status' => 'terminated',
            'service_status' => 'gratis',
        ]);
        $cbp1 = CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-CANCEL-0001',
            'customer_id' => $gratisCust->id,
            'status' => 'pending',
        ]);

        $cbpController = app(CbpRequestController::class);
        $cancelReq = Request::create("/cbp/{$cbp1->id}/cancel", 'POST', [
            'cancel_reason' => 'Lanjut langganan',
            'reactivate_customer' => true,
        ]);
        $cancelReq->setUserResolver(fn () => $this->admin);
        $cbpController->cancel($cancelReq, $cbp1);

        $gratisCust->refresh();
        $this->assertSame('active', $gratisCust->status);
        $this->assertSame('gratis', $gratisCust->service_status);

        // Reactivate via CustomerController cancels any open CBP ticket
        $berbayarCust = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-REACT',
            'name' => 'Reactivate Customer',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'status' => 'terminated',
            'service_status' => 'berhenti',
        ]);
        $cbp2 = CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-REACT-0001',
            'customer_id' => $berbayarCust->id,
            'status' => 'pending',
        ]);

        $custController = app(CustomerController::class);
        $reactReq = Request::create("/customers/{$berbayarCust->id}/reactivate", 'POST', [
            'target_status' => 'active',
        ]);
        $reactReq->setUserResolver(fn () => $this->admin);
        $custController->reactivate($reactReq, $berbayarCust, app(RadiusService::class));

        $cbp2->refresh();
        $this->assertSame('canceled', $cbp2->status);
    }

    public function test_network_data_terminated_scopes_kpis_to_area_and_searches_by_serial_number(): void
    {
        $areaBc2 = Area::create(['company_id' => 1, 'name' => 'BC 2', 'code' => 'BC2']);

        $odpBc2 = Odp::create(['company_id' => 1, 'area_id' => $areaBc2->id, 'name' => 'ODP-BC2-01', 'status' => 'active']);
        $odpBc3 = Odp::create(['company_id' => 1, 'area_id' => $this->area->id, 'name' => 'ODP-BC3-01', 'status' => 'active']);

        // Pelanggan BC 2 dengan ONT
        $custBc2 = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-BC2-01',
            'name' => 'Herni BC2',
            'area_id' => $areaBc2->id,
            'status' => 'terminated',
            'service_status' => 'berbayar',
        ]);
        Ont::create([
            'ont_id' => 'V2001',
            'company_id' => 1,
            'customer_id' => $custBc2->id,
            'area_id' => $areaBc2->id,
            'odp_id' => $odpBc2->id,
            'port_number' => 7,
            'serial_number' => 'WHTCA907DOOO',
            'status' => 'active',
        ]);
        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-BC2-0001',
            'customer_id' => $custBc2->id,
            'status' => 'pending',
        ]);

        // Pelanggan BC 3 dengan ONT (untuk memastikan KPI ikut terfilter per wilayah)
        $custBc3 = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-BC3-01',
            'name' => 'Sri BC3',
            'area_id' => $this->area->id,
            'status' => 'terminated',
            'service_status' => 'berbayar',
        ]);
        Ont::create([
            'ont_id' => 'V2002',
            'company_id' => 1,
            'customer_id' => $custBc3->id,
            'area_id' => $this->area->id,
            'odp_id' => $odpBc3->id,
            'port_number' => 4,
            'serial_number' => 'ZICG2979E4A5',
            'status' => 'active',
        ]);
        CbpRequest::create([
            'company_id' => 1,
            'cbp_number' => 'CBP-BC3-0001',
            'customer_id' => $custBc3->id,
            'status' => 'assigned',
        ]);

        $controller = app(NetworkDataController::class);
        $propsProp = new \ReflectionProperty(\Inertia\Response::class, 'props');
        $propsProp->setAccessible(true);

        // 1. Filter area BC 2 -> KPI counts harus mengikuti BC 2 (= 1, bukan total global 2)
        $reqArea = Request::create('/network-data/terminated', 'GET', ['area_id' => $areaBc2->id]);
        $reqArea->setUserResolver(fn () => $this->admin);
        $resArea = $controller->terminated($reqArea);
        $propsArea = $propsProp->getValue($resArea);
        $this->assertSame(1, $propsArea['counts']['total']);
        $this->assertSame(1, $propsArea['counts']['port_occupied']);
        $this->assertSame(1, $propsArea['customers']->total());

        // 2. Search by serial_number + sort odp_name tidak boleh crash kolom 'sn' dan tidak duplikat
        $reqSearch = Request::create('/network-data/terminated', 'GET', [
            'search' => 'WHTCA907DOOO',
            'sort_by' => 'odp_name',
        ]);
        $reqSearch->setUserResolver(fn () => $this->admin);
        $resSearch = $controller->terminated($reqSearch);
        $propsSearch = $propsProp->getValue($resSearch);
        $this->assertSame(1, $propsSearch['customers']->total());
        $this->assertSame('Herni BC2', $propsSearch['customers']->items()[0]->name);
    }
}
