<?php

namespace Tests\Feature;

use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FtthController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MaterialHandoverController;
use App\Http\Controllers\MaterialTransactionController;
use App\Http\Controllers\OdpController;
use App\Http\Controllers\OltController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfitSharingController;
use App\Http\Controllers\ProjectInvoiceController;
use App\Http\Controllers\Radius\OnlineUserController;
use App\Http\Controllers\TaxReportController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\FtthCableRoute;
use App\Models\FtthDesign;
use App\Models\FtthDesignDevice;
use App\Models\FtthDesignMaterial;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MaterialTransaction;
use App\Models\MaterialTransactionItem;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Olt;
use App\Models\Ont;
use App\Models\Role;
use App\Models\User;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ThreeDomainsAuditFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        date_default_timezone_set('Asia/Jakarta');
        DB::purge('sqlite');
        DB::purge('radius');

        $this->createSchemas();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Company::create([
            'id' => 1,
            'name' => 'PT Viruzs',
            'code' => 'VGC',
            'status' => 'active',
            'is_holding' => true,
        ]);
        Company::create([
            'id' => 2,
            'name' => 'PT Cabang Lain',
            'code' => 'OTH',
            'status' => 'active',
            'is_holding' => false,
        ]);

        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'Area A']);
        Area::create(['id' => 2, 'company_id' => 1, 'name' => 'Area B']);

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
            $t->json('allowed_modules')->nullable();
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

        Schema::create('ftth_designs', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('pic')->nullable();
            $t->string('status')->default('draft');
            $t->decimal('total_distance', 12, 2)->default(0);
            $t->decimal('slack_percentage', 5, 2)->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('ftth_design_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('design_id');
            $t->string('device_type');
            $t->unsignedBigInteger('device_id')->nullable();
            $t->string('name')->nullable();
            $t->decimal('latitude', 11, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->json('meta')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });

        Schema::create('ftth_cable_routes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('design_id');
            $t->string('start_type')->nullable();
            $t->unsignedBigInteger('start_id')->nullable();
            $t->string('end_type')->nullable();
            $t->unsignedBigInteger('end_id')->nullable();
            $t->string('cable_type')->nullable();
            $t->integer('core_count')->nullable();
            $t->decimal('distance', 12, 2)->default(0);
            $t->json('route_points')->nullable();
            $t->string('route_type')->nullable();
            $t->timestamps();
        });

        Schema::create('ftth_design_materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('design_id');
            $t->unsignedBigInteger('material_id');
            $t->decimal('quantity', 10, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->integer('total_pon_ports')->default(4);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('olt_area', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('olt_id');
            $t->unsignedBigInteger('area_id');
        });

        Schema::create('olt_pons', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('olt_id');
            $t->integer('port_number');
            $t->string('name')->nullable();
            $t->integer('capacity')->default(64);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->unsignedBigInteger('pon_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('parent_odc_id')->nullable();
            $t->string('name');
            $t->string('type')->default('Normal');
            $t->integer('capacity')->default(16);
            $t->string('status')->default('active');
            $t->boolean('is_split')->default(false);
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('parent_odp_id')->nullable();
            $t->string('name');
            $t->string('type')->default('Normal');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->string('status')->default('active');
            $t->boolean('is_split')->default(false);
            $t->string('photo')->nullable();
            $t->timestamps();
        });

        Schema::create('odp_ports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('odp_id');
            $t->integer('port_number');
            $t->string('status')->default('available');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->decimal('price', 12, 2)->default(100000);
            $t->integer('speed_mbps')->default(10);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->nullable();
            $t->date('registration_date')->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->decimal('custom_price', 12, 2)->nullable();
            $t->decimal('ppn_percentage', 5, 2)->nullable();
            $t->boolean('has_ppn')->default(false);
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('material_transaction_item_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number');
            $t->string('brand')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->integer('port_number')->nullable();
            $t->string('status')->default('aktif');
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->string('category')->default('Perangkat');
            $t->string('unit')->default('pcs');
            $t->decimal('stock', 12, 2)->default(0);
            $t->decimal('total_rolls', 12, 2)->default(0);
            $t->decimal('total_packs', 12, 2)->default(0);
            $t->decimal('total_pieces', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_catalog')->default(true);
            $t->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('expense_id')->nullable();
            $t->string('transaction_number')->nullable();
            $t->string('type')->default('out');
            $t->string('status')->default('pending');
            $t->string('handover_status')->nullable();
            $t->string('technician_name')->nullable();
            $t->string('purpose')->nullable();
            $t->date('date')->nullable();
            $t->timestamps();
        });

        Schema::create('material_transaction_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('material_transaction_id');
            $t->unsignedBigInteger('material_id');
            $t->decimal('quantity', 10, 2)->default(1);
            $t->boolean('is_registered_to_ont')->default(false);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number');
            $t->decimal('amount', 12, 2);
            $t->decimal('discount', 12, 2)->default(0);
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->decimal('amount', 12, 2);
            $t->string('description');
            $t->date('expense_date');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('code');
            $t->string('username')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::connection('radius')->create('routers', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->unsignedBigInteger('nas_id')->nullable();
            $t->string('name')->nullable();
            $t->timestamps();
        });

        Schema::connection('radius')->create('nas', function (Blueprint $t) {
            $t->id();
            $t->integer('company_id')->default(1);
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->string('secret')->default('sec');
        });

        Schema::connection('radius')->create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username');
            $t->string('nasipaddress');
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
            $t->dateTime('acctupdatetime')->nullable();
            $t->integer('acctsessiontime')->default(0);
            $t->bigInteger('acctinputoctets')->default(0);
            $t->bigInteger('acctoutputoctets')->default(0);
            $t->string('framedipaddress')->nullable();
            $t->string('callingstationid')->nullable();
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

    public function test_ftth_blocks_view_only_user_on_write_and_cleans_children_on_destroy(): void
    {
        $viewOnly = $this->makeUser('staff', ['menu_ftth', 'ftth_view_all']);
        Auth::login($viewOnly);

        $controller = new FtthController();
        $design = FtthDesign::create([
            'company_id' => 1,
            'area_id' => 1,
            'name' => 'Desain Area A',
            'status' => 'draft',
        ]);
        FtthDesignDevice::create(['design_id' => $design->id, 'device_type' => 'odp', 'latitude' => -6.9, 'longitude' => 106.9]);
        FtthCableRoute::create(['design_id' => $design->id, 'distance' => 250]);
        $mat = Material::create(['company_id' => 1, 'name' => 'Kabel FO']);
        FtthDesignMaterial::create(['design_id' => $design->id, 'material_id' => $mat->id, 'quantity' => 5]);

        try {
            $controller->destroy($design);
            $this->fail('View-only FTTH user should not be allowed to delete a design');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseHas('ftth_designs', ['id' => $design->id]);

        $manager = $this->makeUser('staff', ['menu_ftth', 'ftth_manage', 'ftth_view_all']);
        Auth::login($manager);
        $controller->destroy($design);

        $this->assertDatabaseMissing('ftth_designs', ['id' => $design->id]);
        $this->assertDatabaseMissing('ftth_design_devices', ['design_id' => $design->id]);
        $this->assertDatabaseMissing('ftth_cable_routes', ['design_id' => $design->id]);
        $this->assertDatabaseMissing('ftth_design_materials', ['design_id' => $design->id]);
    }

    public function test_olt_bulk_destroy_skips_olts_with_connected_odcs(): void
    {
        $admin = $this->makeUser('admin');
        Auth::login($admin);

        $oltWithOdc = Olt::create(['company_id' => 1, 'area_id' => 1, 'name' => 'OLT Connected']);
        Odc::create(['company_id' => 1, 'olt_id' => $oltWithOdc->id, 'area_id' => 1, 'name' => 'ODC-01']);

        $oltEmpty = Olt::create(['company_id' => 1, 'area_id' => 1, 'name' => 'OLT Empty']);

        $req = Request::create('/olts/bulk-destroy', 'POST', [
            'ids' => [$oltWithOdc->id, $oltEmpty->id],
        ]);
        $req->setUserResolver(fn () => $admin);

        $controller = new OltController();
        $controller->bulkDestroy($req);

        $this->assertDatabaseHas('olts', ['id' => $oltWithOdc->id]);
        $this->assertDatabaseMissing('olts', ['id' => $oltEmpty->id]);
    }

    public function test_odp_destroy_blocks_view_only_and_update_syncs_ports_and_status(): void
    {
        $olt = Olt::create(['company_id' => 1, 'area_id' => 1, 'name' => 'OLT-1']);
        $odc = Odc::create(['company_id' => 1, 'olt_id' => $olt->id, 'area_id' => 1, 'name' => 'ODC-1']);
        $odp = Odp::create([
            'company_id' => 1,
            'odc_id' => $odc->id,
            'area_id' => 1,
            'name' => 'ODP-FULL',
            'type' => 'Normal',
            'total_ports' => 4,
            'used_ports' => 4,
            'status' => 'full',
        ]);
        // Odp::saved() sudah membuat OdpPort 1..4 secara otomatis
        $this->assertSame(4, OdpPort::where('odp_id', $odp->id)->count());

        $viewOnly = $this->makeUser('staff', ['menu_network_odp', 'network_odp_view_all']);
        Auth::login($viewOnly);

        $controller = new OdpController();
        try {
            $controller->destroy($odp);
            $this->fail('View-only user must not delete ODP');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $editor = $this->makeUser('staff', ['menu_network_odp', 'network_odp_edit', 'network_odp_view_all']);
        Auth::login($editor);

        $req = Request::create("/odps/{$odp->id}", 'POST', [
            'odc_id' => $odc->id,
            'area_id' => 1,
            'name' => 'ODP-UPGRADED',
            'type' => 'Normal',
            'total_ports' => 8,
            'status' => 'full',
        ]);
        $req->setUserResolver(fn () => $editor);

        $controller->update($req, $odp);

        $odp->refresh();
        $this->assertSame('active', $odp->status);
        $this->assertSame(8, OdpPort::where('odp_id', $odp->id)->count());
    }

    public function test_online_users_matches_free_hotspot_and_respects_company_scope_and_disconnect_guard(): void
    {
        $pkg = InternetPackage::create(['company_id' => 1, 'name' => 'Home 10M', 'price' => 100000]);
        $cust1 = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-001',
            'name' => 'Sandi',
            'area_id' => 1,
            'package_id' => $pkg->id,
        ]);
        Ont::create([
            'company_id' => 1,
            'customer_id' => $cust1->id,
            'serial_number' => 'SN-SANDI',
            'pppoe_user' => 'VGC0001@vnet.id',
            'hotspot_user' => 'FREE-SANDI',
        ]);

        // Pelanggan dari company 2 tidak boleh bocor saat session active_company_id = 1
        $custOther = Customer::create([
            'company_id' => 2,
            'customer_code' => 'CUS-OTHER',
            'name' => 'Other Tenant Customer',
            'area_id' => 1,
            'package_id' => $pkg->id,
        ]);
        Ont::create([
            'company_id' => 2,
            'customer_id' => $custOther->id,
            'serial_number' => 'SN-OTHER',
            'pppoe_user' => 'OTHER01@vnet.id',
        ]);

        DB::connection('radius')->table('nas')->insert([
            'company_id' => 1,
            'nasname' => '10.10.10.1',
            'shortname' => 'RTR-1',
            'secret' => 'secret123',
        ]);
        DB::connection('radius')->table('radacct')->insert([
            [
                'username' => 'FREE-SANDI',
                'nasipaddress' => '10.10.10.1',
                'acctstarttime' => now()->subMinutes(10)->toDateTimeString(),
                'acctupdatetime' => now()->toDateTimeString(),
                'acctstoptime' => null,
            ],
            [
                'username' => 'OTHER01@vnet.id',
                'nasipaddress' => '10.10.10.1',
                'acctstarttime' => now()->subMinutes(5)->toDateTimeString(),
                'acctupdatetime' => now()->toDateTimeString(),
                'acctstoptime' => null,
            ],
        ]);

        $viewer = $this->makeUser('staff', ['menu_radius_online_users']);
        Auth::login($viewer);

        $req = Request::create('/radius/online-users', 'GET');
        $req->setUserResolver(fn () => $viewer);

        $controller = new OnlineUserController();
        $inertiaResponse = $controller->index($req);
        $ref = new \ReflectionProperty($inertiaResponse, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($inertiaResponse);

        $rows = collect($props['users']->items())->keyBy('username');
        $this->assertSame('Sandi', $rows->get('FREE-SANDI')->customer_name);
        $this->assertSame('hotspot', $rows->get('FREE-SANDI')->user_type);
        $this->assertSame('unknown', $rows->get('OTHER01@vnet.id')->user_type);

        // View-only user must not be allowed to disconnect
        $discReq = Request::create('/radius/online-users/disconnect', 'POST', [
            'username' => 'FREE-SANDI',
        ]);
        $discReq->setUserResolver(fn () => $viewer);
        try {
            $controller->disconnect($discReq, app(RadiusService::class));
            $this->fail('View-only online-users user must not disconnect sessions');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_register_ont_refuses_to_overwrite_active_customer_ont(): void
    {
        $admin = $this->makeUser('admin');
        Auth::login($admin);

        $cust = Customer::create(['company_id' => 1, 'customer_code' => 'CUS-900', 'name' => 'Pelanggan Aktif']);
        $activeOnt = Ont::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'serial_number' => 'SN-ACTIVE-001',
            'status' => 'aktif',
        ]);

        $mat = Material::create(['company_id' => 1, 'name' => 'ONT ZTE']);
        $trx = MaterialTransaction::create([
            'company_id' => 1,
            'area_id' => 1,
            'transaction_number' => 'SJ-001',
            'technician_name' => 'Teknisi A',
            'purpose' => 'Instalasi',
            'date' => now()->toDateString(),
        ]);
        $item = MaterialTransactionItem::create([
            'material_transaction_id' => $trx->id,
            'material_id' => $mat->id,
            'quantity' => 1,
        ]);

        $req = Request::create("/material-transactions/{$item->id}/register-ont", 'POST', [
            'sn_list' => 'SN-ACTIVE-001',
        ]);
        $req->setUserResolver(fn () => $admin);

        $controller = new MaterialTransactionController();
        $response = $controller->registerOnt($req, $item);

        $this->assertTrue($response->getSession()->has('errors'));
        $activeOnt->refresh();
        $this->assertSame('aktif', $activeOnt->status);
        $this->assertSame($cust->id, $activeOnt->customer_id);
        $this->assertFalse((bool) $item->fresh()->is_registered_to_ont);
    }

    public function test_tax_report_includes_paid_customers_with_null_service_status(): void
    {
        $admin = $this->makeUser('admin');
        Auth::login($admin);

        $pkg = InternetPackage::create(['company_id' => 1, 'name' => 'Paket 100K', 'price' => 100000]);

        $custNull = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-NULL',
            'name' => 'Pelanggan Null Status',
            'area_id' => 1,
            'package_id' => $pkg->id,
            'service_status' => null,
        ]);
        $custGratis = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-FREE',
            'name' => 'Pelanggan Gratis',
            'area_id' => 1,
            'package_id' => $pkg->id,
            'service_status' => 'gratis',
        ]);

        Invoice::create([
            'company_id' => 1,
            'customer_id' => $custNull->id,
            'invoice_number' => 'INV-202612-0001',
            'amount' => 100000,
            'period_month' => 12,
            'period_year' => 2026,
            'issued_date' => '2026-12-01',
            'status' => 'paid',
        ]);
        Invoice::create([
            'company_id' => 1,
            'customer_id' => $custGratis->id,
            'invoice_number' => 'INV-202612-0002',
            'amount' => 100000,
            'period_month' => 12,
            'period_year' => 2026,
            'issued_date' => '2026-12-01',
            'status' => 'paid',
        ]);

        $req = Request::create('/tax-report', 'GET', ['month' => 12, 'year' => 2026]);
        $req->setUserResolver(fn () => $admin);

        $controller = new TaxReportController();
        $inertiaResponse = $controller->index($req);
        $ref = new \ReflectionProperty($inertiaResponse, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($inertiaResponse);

        $names = collect($props['customers']->items())->pluck('name')->all();
        $this->assertContains('Pelanggan Null Status', $names);
        $this->assertNotContains('Pelanggan Gratis', $names);
    }

    public function test_invoice_update_and_stop_permanen_enforce_permissions_and_protect_paid_amount(): void
    {
        $cust = Customer::create(['company_id' => 1, 'customer_code' => 'CUS-INV', 'name' => 'Budi', 'area_id' => 1]);
        $paidInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202612-9001',
            'amount' => 150000,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-10',
            'status' => 'paid',
        ]);

        $viewOnly = $this->makeUser('staff', ['menu_invoices', 'invoices_view_all']);
        Auth::login($viewOnly);

        $controller = new InvoiceController();

        // View-only user blocked on update()
        $req = Request::create("/invoices/{$paidInvoice->id}", 'PUT', [
            'amount' => 1000,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-10',
        ]);
        $req->setUserResolver(fn () => $viewOnly);
        try {
            $controller->update($req, $paidInvoice);
            $this->fail('View-only user must not update invoice');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // View-only user blocked on stopPermanen()
        $stopReq = Request::create("/invoices/{$paidInvoice->id}/stop-permanen", 'POST');
        $stopReq->setUserResolver(fn () => $viewOnly);
        try {
            $controller->stopPermanen($stopReq, $paidInvoice, app(RadiusService::class));
            $this->fail('View-only user must not stop permanen customer');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Even admin cannot directly alter amount of an already paid invoice
        $admin = $this->makeUser('admin');
        Auth::login($admin);
        $adminReq = Request::create("/invoices/{$paidInvoice->id}", 'PUT', [
            'amount' => 50000,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-10',
        ]);
        $adminReq->setUserResolver(fn () => $admin);

        $resp = $controller->update($adminReq, $paidInvoice);
        $this->assertNotNull($resp->getSession()->get('error'));
        $this->assertEquals(150000, (float) $paidInvoice->fresh()->amount);
    }

    public function test_project_invoice_and_profit_sharing_block_view_only_mutations(): void
    {
        $viewOnly = $this->makeUser('staff', ['menu_project_invoices', 'menu_profit_sharing']);
        Auth::login($viewOnly);

        // ProjectInvoiceController::store must require project_invoices_create, NOT menu_project_invoices
        $projController = new ProjectInvoiceController();
        try {
            $projController->store(Request::create('/project-invoices', 'POST'));
            $this->fail('View-only menu_project_invoices must not create project invoice');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // ProfitSharingController::storeScheme must require profit_sharing_manage, NOT menu_profit_sharing
        $psController = new ProfitSharingController();
        try {
            $psController->storeScheme(Request::create('/profit-sharing/schemes', 'POST'));
            $this->fail('View-only menu_profit_sharing must not create scheme');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_expense_destroy_protects_payroll_and_warehouse_guards_work(): void
    {
        $admin = $this->makeUser('admin');
        Auth::login($admin);

        $payrollExpense = Expense::create([
            'company_id' => 1,
            'amount' => 3000000,
            'description' => 'Pencairan Gaji Karyawan Desember 2026 - Imalulhakim',
            'expense_date' => '2026-12-20',
            'user_id' => $admin->id,
        ]);

        $expController = new ExpenseController();
        $resp = $expController->destroy($payrollExpense);
        $this->assertNotNull($resp->getSession()->get('error'));
        $this->assertDatabaseHas('expenses', ['id' => $payrollExpense->id]);

        // View-only user blocked on ProductController::store & MaterialHandoverController::approveRequest
        $viewer = $this->makeUser('staff', ['menu_products', 'menu_material_handovers']);
        Auth::login($viewer);

        try {
            (new ProductController())->store(Request::create('/produk', 'POST'));
            $this->fail('View-only user must not create product');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $trx = MaterialTransaction::create(['company_id' => 1, 'area_id' => 1, 'transaction_number' => 'REQ-01']);
        try {
            (new MaterialHandoverController())->approveRequest(Request::create("/material-handovers/{$trx->id}/approve-request", 'POST'), $trx);
            $this->fail('View-only user must not approve material request');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_ont_store_rejects_duplicate_active_serial_number(): void
    {
        $admin = $this->makeUser('admin');
        Auth::login($admin);

        $cust = Customer::create(['company_id' => 1, 'customer_code' => 'CUS-SN1', 'name' => 'Nanang']);
        Ont::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'serial_number' => 'ZICG276C8B45',
            'status' => 'active',
        ]);

        $req = Request::create('/onts', 'POST', [
            'serial_number' => 'zicg276c8b45',
            'brand' => 'SIGMA',
            'status' => 'Sudah Set',
        ]);
        $req->setUserResolver(fn () => $admin);

        $resp = (new \App\Http\Controllers\OntController())->store($req);
        $this->assertTrue($resp->getSession()->has('errors'));
        $this->assertSame(1, Ont::whereRaw('LOWER(serial_number) = ?', ['zicg276c8b45'])->count());
    }
}
