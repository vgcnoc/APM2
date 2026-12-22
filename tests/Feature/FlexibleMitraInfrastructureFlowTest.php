<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\OltPon;
use App\Models\Ont;
use App\Models\User;
use App\Services\InfrastructureWorkOrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class FlexibleMitraInfrastructureFlowTest extends TestCase
{
    protected Company $holdingCompany;
    protected Company $mitraCompany;
    protected User $holdingAdmin;
    protected User $mitraAdmin;
    protected Area $holdingAreaA;
    protected Area $holdingAreaB;
    protected Area $mitraAreaA;
    protected Area $mitraAreaB;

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
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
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

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('unit')->default('pcs');
            $t->decimal('stock', 12, 2)->default(100);
            $t->decimal('price', 12, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('user_data_scopes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('scope_type');
            $t->unsignedBigInteger('scope_id')->nullable();
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('hostname')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->integer('total_pon_ports')->default(8);
            $t->string('default_vlan')->nullable();
            $t->json('pon_vlans')->nullable();
            $t->string('location')->nullable();
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->string('status')->default('Active');
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('area_olt', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('area_id');
            $t->unsignedBigInteger('olt_id');
            $t->timestamps();
        });

        Schema::create('olt_pons', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('olt_id');
            $t->integer('port_number');
            $t->string('name')->nullable();
            $t->integer('capacity')->default(128);
            $t->string('status')->default('Active');
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->unsignedBigInteger('pon_id')->nullable();
            $t->integer('pon_port')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('type')->default('Normal');
            $t->string('photo')->nullable();
            $t->string('location')->nullable();
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->integer('capacity')->default(8);
            $t->string('splitter_ratio')->nullable();
            $t->text('description')->nullable();
            $t->string('status')->default('Active');
            $t->string('start_point')->nullable();
            $t->string('end_point')->nullable();
            $t->string('cable_pull')->nullable();
            $t->boolean('is_split')->default(false);
            $t->unsignedBigInteger('parent_odc_id')->nullable();
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->integer('pon_port')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('type')->default('Normal');
            $t->string('address')->nullable();
            $t->decimal('latitude', 10, 8)->nullable();
            $t->decimal('longitude', 11, 8)->nullable();
            $t->string('start_point')->nullable();
            $t->string('end_point')->nullable();
            $t->string('cable_pull')->nullable();
            $t->string('photo')->nullable();
            $t->boolean('is_split')->default(false);
            $t->unsignedBigInteger('parent_odp_id')->nullable();
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->integer('core_capacity')->default(8);
            $t->string('status')->default('Active');
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('odp_ports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('odp_id');
            $t->integer('port_number');
            $t->string('status')->default('Available');
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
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
            $t->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
            $t->primary(['permission_id', 'role_id']);
        });

        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('cbp_number')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status')->default('pending');
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('cbp_request_technician', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cbp_request_id');
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('service_status')->nullable();
            $t->text('notes')->nullable();
            $t->string('status')->default('Aktif');
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('status')->default('Online');
            $t->string('vlan_mode')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('access_mode')->nullable();
            $t->decimal('rx_power', 5, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('transaction_number')->nullable();
            $t->string('type')->nullable();
            $t->unsignedBigInteger('old_ont_id')->nullable();
            $t->string('purpose')->nullable();
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_reference')->nullable();
            $t->timestamps();
        });

        Schema::create('material_handovers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_reference')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });

        Schema::create('infrastructure_work_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('wo_number')->unique();
            $t->string('type');
            $t->string('device_type')->nullable();
            $t->string('target_name');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->integer('pon_port')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->integer('odc_splitter_port')->nullable();
            $t->integer('capacity')->default(8);
            $t->integer('core_capacity')->nullable();
            $t->string('splitter_ratio')->nullable();
            $t->string('location')->nullable();
            $t->decimal('planned_latitude', 10, 7)->nullable();
            $t->decimal('planned_longitude', 10, 7)->nullable();
            $t->decimal('actual_latitude', 10, 7)->nullable();
            $t->decimal('actual_longitude', 10, 7)->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->date('scheduled_date')->nullable();
            $t->string('status')->default('pending');
            $t->string('start_point')->nullable();
            $t->string('end_point')->nullable();
            $t->string('cable_pull')->nullable();
            $t->integer('cable_meter_start')->nullable();
            $t->integer('cable_meter_end')->nullable();
            $t->integer('cable_length_used')->nullable();
            $t->string('photo_pole')->nullable();
            $t->string('photo_splicing')->nullable();
            $t->string('photo_opm')->nullable();
            $t->string('photo_odp')->nullable();
            $t->text('notes')->nullable();
            $t->json('split_units')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedBigInteger('created_odc_id')->nullable();
            $t->unsignedBigInteger('created_odp_id')->nullable();
            $t->timestamps();
        });

        Schema::create('infrastructure_work_order_materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('work_order_id');
            $t->unsignedBigInteger('material_id')->nullable();
            $t->unsignedBigInteger('material_transaction_item_id')->nullable();
            $t->string('trx_number')->nullable();
            $t->decimal('requested_qty', 12, 2)->default(1);
            $t->decimal('used_qty', 12, 2)->nullable();
            $t->decimal('returned_qty', 12, 2)->nullable();
            $t->string('unit')->nullable();
            $t->string('status')->default('allocated');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('infrastructure_work_order_technicians', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('work_order_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role')->nullable();
            $t->timestamps();
        });

        $this->holdingCompany = Company::create([
            'name' => 'VIRUZS Holding',
            'is_holding' => true,
            'is_active' => true,
        ]);

        $this->mitraCompany = Company::create([
            'name' => 'Dania Net Mitra',
            'is_holding' => false,
            'is_active' => true,
            'allowed_modules' => ['network', 'network_data', 'radar_tikor', 'customers'],
        ]);

        $this->holdingAreaA = Area::create(['company_id' => $this->holdingCompany->id, 'name' => 'Holding Area A']);
        $this->holdingAreaB = Area::create(['company_id' => $this->holdingCompany->id, 'name' => 'Holding Area B']);
        $this->mitraAreaA = Area::create(['company_id' => $this->mitraCompany->id, 'name' => 'Mitra Area A']);
        $this->mitraAreaB = Area::create(['company_id' => $this->mitraCompany->id, 'name' => 'Mitra Area B']);

        $this->holdingAdmin = User::create([
            'company_id' => $this->holdingCompany->id,
            'name' => 'Holding Admin',
            'email' => 'holding@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);

        $this->mitraAdmin = User::create([
            'company_id' => $this->mitraCompany->id,
            'name' => 'Mitra Admin',
            'email' => 'mitra@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);

        $this->withoutMiddleware();
    }

    public function test_holding_keeps_strict_olt_odc_odp_and_area_validation(): void
    {
        $oltHolding = Olt::create([
            'company_id' => $this->holdingCompany->id,
            'area_id' => $this->holdingAreaA->id,
            'name' => 'OLT-HOLDING-1',
            'total_pon_ports' => 4,
            'status' => 'Active',
        ]);
        $oltHolding->areas()->sync([$this->holdingAreaA->id]);

        // Holding cannot create OLT without areas
        $this->actingAs($this->holdingAdmin)
            ->post('/olts', [
                'name' => 'OLT-NO-AREA',
                'total_pon_ports' => 8,
            ])
            ->assertSessionHasErrors('area_ids');

        // Holding cannot create ODC without OLT or across mismatched areas
        $this->actingAs($this->holdingAdmin)
            ->post('/odcs', [
                'name' => 'ODC-NO-OLT',
                'type' => 'Normal',
                'area_id' => $this->holdingAreaA->id,
                'capacity' => 8,
            ])
            ->assertSessionHasErrors('olt_id');

        $crossResp = $this->actingAs($this->holdingAdmin)
            ->post('/odcs', [
                'name' => 'ODC-CROSS-AREA',
                'type' => 'Normal',
                'olt_id' => $oltHolding->id,
                'area_id' => $this->holdingAreaB->id,
                'capacity' => 8,
            ]);
        if ($crossResp->exception) {
            throw $crossResp->exception;
        }
        $crossResp->assertStatus(302)->assertSessionHasErrors('area_id');

        // Holding cannot create ODP without ODC
        $this->actingAs($this->holdingAdmin)
            ->post('/odps', [
                'name' => 'ODP-NO-ODC',
                'type' => 'Normal',
                'olt_id' => $oltHolding->id,
                'pon_port' => 1,
                'area_id' => $this->holdingAreaA->id,
                'total_ports' => 8,
            ])
            ->assertSessionHasErrors('odc_id');
    }

    public function test_mitra_can_create_flexible_olt_odc_odp_combinations_without_errors(): void
    {
        $this->actingAs($this->mitraAdmin);

        // 1. Mitra OLT without area
        $this->post('/olts', [
            'name' => 'OLT-MITRA-FLEX',
            'total_pon_ports' => 4,
            'pon_vlans' => [
                ['port' => 2, 'vlans' => [['access_mode' => 'PPPOE', 'vlan_id' => '102'], ['access_mode' => 'HOTSPOT', 'vlan_id' => '202']]],
            ],
        ])->assertSessionHasNoErrors();

        $olt = Olt::where('company_id', $this->mitraCompany->id)->where('name', 'OLT-MITRA-FLEX')->firstOrFail();
        $this->assertNull($olt->area_id);
        $this->assertSame(4, OltPon::where('olt_id', $olt->id)->count());

        // 2. Mitra ODC without OLT (ODC Mandiri) and without Area
        $this->post('/odcs', [
            'name' => 'ODC-MANDIRI-1',
            'type' => 'Normal',
            'capacity' => 8,
        ])->assertSessionHasNoErrors();

        $odcMandiri = Odc::where('name', 'ODC-MANDIRI-1')->firstOrFail();
        $this->assertNull($odcMandiri->olt_id);
        $this->assertNull($odcMandiri->area_id);

        // 3. Mitra ODC linked to OLT in different area (cross-area allowed)
        $this->post('/odcs', [
            'name' => 'ODC-CROSS-MITRA',
            'type' => 'Normal',
            'olt_id' => $olt->id,
            'area_id' => $this->mitraAreaB->id,
            'capacity' => 8,
        ])->assertSessionHasNoErrors();

        $odcCross = Odc::where('name', 'ODC-CROSS-MITRA')->firstOrFail();
        $this->assertSame($olt->id, (int) $odcCross->olt_id);
        $this->assertSame($this->mitraAreaB->id, (int) $odcCross->area_id);

        // 4. Mitra ODP directly to OLT + PON without ODC (OLT -> ODP)
        $this->post('/odps', [
            'name' => 'ODP-DIRECT-OLT',
            'type' => 'Normal',
            'olt_id' => $olt->id,
            'pon_port' => 2,
            'area_id' => $this->mitraAreaA->id,
            'total_ports' => 8,
        ])->assertSessionHasNoErrors();

        $odpDirect = Odp::where('name', 'ODP-DIRECT-OLT')->firstOrFail();
        $this->assertNull($odpDirect->odc_id);
        $this->assertSame($olt->id, (int) $odpDirect->olt_id);
        $this->assertSame(2, (int) $odpDirect->pon_port);

        // 5. Mitra Standalone ODP without ODC, OLT, or Area, including Split 2 without parent_odp_id
        $this->post('/odps', [
            'name' => 'ODP-MANDIRI-NORMAL',
            'type' => 'Normal',
            'total_ports' => 8,
        ])->assertSessionHasNoErrors();

        $this->post('/odps', [
            'name' => 'ODP-MANDIRI-SPLIT2',
            'type' => 'Split 2',
            'total_ports' => 8,
        ])->assertSessionHasNoErrors();

        $odpSplit = Odp::where('name', 'ODP-MANDIRI-SPLIT2')->firstOrFail();
        $this->assertNull($odpSplit->odc_id);
        $this->assertNull($odpSplit->olt_id);
        $this->assertTrue((bool) $odpSplit->is_split);
        $this->assertSame(8, $odpSplit->ports()->count());

        // 6. Ont::clearTopologyVlanCache + resolveHotspotVlanId supports direct OLT -> ODP
        Ont::clearTopologyVlanCache();
        $probeOnt = new Ont(['odp_id' => $odpDirect->id]);
        $this->assertSame('202', $probeOnt->resolveHotspotVlanId());
    }

    public function test_mitra_network_data_topology_and_work_order_support_flexible_flow(): void
    {
        $this->actingAs($this->mitraAdmin);

        $olt = Olt::create([
            'company_id' => $this->mitraCompany->id,
            'name' => 'OLT-MITRA-TOPO',
            'total_pon_ports' => 2,
            'status' => 'Active',
        ]);
        $odcMandiri = Odc::create([
            'company_id' => $this->mitraCompany->id,
            'name' => 'ODC-TOPO-MANDIRI',
            'type' => 'Normal',
            'capacity' => 8,
            'status' => 'Active',
        ]);
        $odpDirect = Odp::create([
            'company_id' => $this->mitraCompany->id,
            'olt_id' => $olt->id,
            'pon_port' => 1,
            'name' => 'ODP-TOPO-DIRECT',
            'type' => 'Normal',
            'total_ports' => 8,
            'core_capacity' => 8,
            'status' => 'Active',
        ]);
        $odpMandiri = Odp::create([
            'company_id' => $this->mitraCompany->id,
            'name' => 'ODP-TOPO-MANDIRI',
            'type' => 'Normal',
            'total_ports' => 8,
            'core_capacity' => 8,
            'status' => 'Active',
        ]);

        // NetworkData index renders successfully with flexible standalone & direct nodes
        $this->withoutExceptionHandling();
        $ndResponse = $this->get('/network-data');
        $ndResponse->assertStatus(200);
        $ndResponse->assertSee('ODP-TOPO-DIRECT');
        $ndResponse->assertSee('ODP-TOPO-MANDIRI');

        // NetworkTopology index includes standaloneOdcs & standaloneOdps props + direct_odps on OLT
        $topoResponse = $this->get('/network-topology');
        $topoResponse->assertStatus(200);
        $topoResponse->assertSee('ODC-TOPO-MANDIRI');
        $topoResponse->assertSee('ODP-TOPO-MANDIRI');
        $topoResponse->assertSee('ODP-TOPO-DIRECT');

        // InfrastructureWorkOrderController & InfrastructureWorkOrderService handles Mitra OLT -> ODP without area/odc
        $material = \Illuminate\Support\Facades\DB::table('materials')->insertGetId([
            'company_id' => $this->mitraCompany->id,
            'name' => 'Box ODP 8 Core',
            'unit' => 'pcs',
            'stock' => 20,
        ]);

        $this->post('/infrastructure/work-orders', [
            'type' => 'odp_deployment',
            'device_type' => 'Normal',
            'target_name' => 'ODP-WO-MITRA',
            'olt_id' => $olt->id,
            'pon_port' => 2,
            'capacity' => 8,
            'scheduled_date' => '2026-12-23',
            'direct_commission' => true,
            'materials' => [
                ['material_id' => $material, 'quantity' => 1, 'unit' => 'pcs'],
            ],
        ])->assertSessionHasNoErrors();

        $wo = \App\Models\InfrastructureWorkOrder::where('target_name', 'ODP-WO-MITRA')->firstOrFail();
        $this->assertNull($wo->area_id);
        $this->assertNull($wo->odc_id);
        $this->assertSame($olt->id, (int) $wo->olt_id);

        $createdOdp = Odp::where('name', 'ODP-WO-MITRA')->firstOrFail();
        $this->assertSame($olt->id, (int) $createdOdp->olt_id);
        $this->assertSame(2, (int) $createdOdp->pon_port);
        $this->assertNull($createdOdp->odc_id);
    }
}
