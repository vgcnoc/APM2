<?php

namespace Tests\Feature;

use App\Http\Controllers\MaterialController;
use App\Models\Area;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\Ont;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MaterialSendToOntTest extends TestCase
{
    private User $admin;
    private Area $areaBc1;
    private Area $areaBc2;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('category');
            $t->string('unit')->default('unit');
            $t->decimal('meter_per_roll', 12, 2)->nullable();
            $t->decimal('total_rolls', 12, 2)->default(0);
            $t->decimal('pcs_per_pack', 12, 2)->nullable();
            $t->decimal('total_packs', 12, 2)->default(0);
            $t->decimal('cm_per_pcs', 12, 2)->nullable();
            $t->decimal('total_pieces', 12, 2)->default(0);
            $t->decimal('stock', 12, 2)->default(0);
            $t->decimal('initial_stock', 12, 2)->default(0);
            $t->decimal('price_per_unit', 12, 2)->default(0);
            $t->decimal('selling_price', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_migration')->nullable();
            $t->boolean('is_catalog')->nullable();
            $t->boolean('requires_sn')->default(false);
            $t->boolean('requires_mac')->default(false);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('material_stocks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('material_id');
            $t->unsignedBigInteger('area_id');
            $t->decimal('stock', 12, 2)->default(0);
            $t->decimal('initial_stock', 12, 2)->default(0);
            $t->decimal('total_rolls', 12, 2)->default(0);
            $t->decimal('total_packs', 12, 2)->default(0);
            $t->decimal('total_pieces', 12, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->integer('port_number')->nullable();
            $t->decimal('rx_power', 8, 2)->nullable();
            $t->decimal('tx_power', 8, 2)->nullable();
            $t->string('status')->default('Sudah Set');
            $t->text('description')->nullable();
            $t->unsignedBigInteger('material_transaction_item_id')->nullable();
            $t->unsignedBigInteger('material_id')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('vlan_id')->nullable();
            $t->timestamps();
        });

        Schema::create('pgk_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->nullable();
        });

        Schema::create('pgs_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->nullable();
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

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@vizbill.test',
            'role' => 'admin',
        ]);

        $this->areaBc1 = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $this->areaBc2 = Area::create(['company_id' => 1, 'name' => 'BC 2']);

        $this->actingAs($this->admin);
    }

    public function test_can_send_manual_sns_from_ont_material_and_preserve_warehouse_stock(): void
    {
        $mat = Material::create([
            'company_id' => 1,
            'name' => 'ONT cmc',
            'category' => 'ONT',
            'unit' => 'unit',
            'stock' => 23,
            'initial_stock' => 21,
            'is_active' => true,
            'requires_sn' => true,
        ]);

        MaterialStock::create([
            'material_id' => $mat->id,
            'area_id' => $this->areaBc1->id,
            'stock' => 23,
            'initial_stock' => 21,
        ]);

        $req = Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
            'area_id' => $this->areaBc1->id,
            'brand' => 'ONT cmc',
            'model' => 'XPON',
            'status' => 'Sudah Set',
            'mode' => 'manual',
            'sn_list' => "CMC0001\nCMC0002, CMC0003",
        ]);

        $resp = app(MaterialController::class)->sendToOnt($req, $mat);
        $this->assertSame(302, $resp->getStatusCode());

        $this->assertDatabaseCount('onts', 3);
        $this->assertDatabaseHas('onts', [
            'serial_number' => 'CMC0001',
            'brand' => 'ONT cmc',
            'model' => 'XPON',
            'area_id' => $this->areaBc1->id,
            'status' => 'Sudah Set',
            'customer_id' => null,
        ]);

        // Warehouse ONT stock remains intact (not double-deducted before customer install)
        $this->assertSame(23.0, (float) MaterialStock::where('material_id', $mat->id)->where('area_id', $this->areaBc1->id)->value('stock'));

        // Newly sent ONTs immediately qualify for Penugasan Instalasi
        $availCount = Ont::availableForAssignment()->where('area_id', $this->areaBc1->id)->count();
        $this->assertSame(3, $availCount);
        $this->assertSame($mat->id, (int) Ont::first()->material_id);
    }

    public function test_blocks_resending_when_all_warehouse_units_are_already_in_data_ont(): void
    {
        $mat = Material::create([
            'company_id' => 1,
            'name' => 'ONT RESELLER',
            'category' => 'ONT',
            'unit' => 'pcs',
            'stock' => 2,
            'initial_stock' => 2,
            'is_active' => true,
        ]);

        MaterialStock::create([
            'material_id' => $mat->id,
            'area_id' => $this->areaBc1->id,
            'stock' => 2,
            'initial_stock' => 2,
        ]);

        // Kirim 1 unit dulu -> masih boleh kirim 1 unit lagi
        app(MaterialController::class)->sendToOnt(
            Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
                'area_id' => $this->areaBc1->id,
                'status' => 'Sudah Set',
                'mode' => 'manual',
                'sn_list' => 'SN-RES-1',
            ]),
            $mat
        );

        // Coba kirim 2 unit sekaligus saat sisa tinggal 1 -> harus ditolak
        try {
            app(MaterialController::class)->sendToOnt(
                Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
                    'area_id' => $this->areaBc1->id,
                    'status' => 'Sudah Set',
                    'mode' => 'manual',
                    'sn_list' => "SN-RES-2\nSN-RES-3",
                ]),
                $mat
            );
            $this->fail('Expected ValidationException when exceeding remaining unregistered units');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sn_list', $e->errors());
        }

        // Kirim sisa 1 unit -> total 2/2 masuk Data ONT
        app(MaterialController::class)->sendToOnt(
            Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
                'area_id' => $this->areaBc1->id,
                'status' => 'Sudah Set',
                'mode' => 'manual',
                'sn_list' => 'SN-RES-2',
            ]),
            $mat
        );

        // Setelah semua terkirim (2/2), kirim ulang harus ditolak
        try {
            app(MaterialController::class)->sendToOnt(
                Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
                    'area_id' => $this->areaBc1->id,
                    'status' => 'Sudah Set',
                    'mode' => 'auto',
                    'quantity' => 1,
                ]),
                $mat
            );
            $this->fail('Expected ValidationException when all units already sent');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('area_id', $e->errors());
        }
    }

    public function test_can_auto_generate_sns_and_rejects_excess_or_empty_area_or_duplicates(): void
    {
        $mat = Material::create([
            'company_id' => 1,
            'name' => 'ONT ZVOLIN P613s',
            'category' => 'ONT',
            'unit' => 'unit',
            'stock' => 2,
            'initial_stock' => 2,
            'is_active' => true,
        ]);

        MaterialStock::create([
            'material_id' => $mat->id,
            'area_id' => $this->areaBc1->id,
            'stock' => 2,
            'initial_stock' => 2,
        ]);
        MaterialStock::create([
            'material_id' => $mat->id,
            'area_id' => $this->areaBc2->id,
            'stock' => 0,
            'initial_stock' => 0,
        ]);

        // Auto-generate 2 units
        $reqAuto = Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
            'area_id' => $this->areaBc1->id,
            'brand' => 'ONT ZVOLIN P613s',
            'status' => 'Belum Set/Baru Input',
            'mode' => 'auto',
            'quantity' => 2,
        ]);
        $resp = app(MaterialController::class)->sendToOnt($reqAuto, $mat);
        $this->assertSame(302, $resp->getStatusCode());
        $this->assertDatabaseCount('onts', 2);

        $firstSn = Ont::first()->serial_number;
        $this->assertStringStartsWith('AUTO-', $firstSn);

        // Reject sending to BC 2 with 0 stock
        try {
            $reqZero = Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
                'area_id' => $this->areaBc2->id,
                'status' => 'Sudah Set',
                'mode' => 'auto',
                'quantity' => 1,
            ]);
            app(MaterialController::class)->sendToOnt($reqZero, $mat);
            $this->fail('Expected ValidationException for 0 stock area');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('area_id', $e->errors());
        }

        // Reject duplicate SN already existing in onts
        $respDup = app(MaterialController::class)->sendToOnt(
            Request::create("/materials/{$mat->id}/send-to-ont", 'POST', [
                'area_id' => $this->areaBc1->id,
                'status' => 'Sudah Set',
                'mode' => 'manual',
                'sn_list' => $firstSn,
            ]),
            $mat
        );
        $this->assertNotEmpty(session('errors')->get('sn_list'));
    }

    public function test_rejects_non_ont_material(): void
    {
        $cable = Material::create([
            'company_id' => 1,
            'name' => 'Kabel Dropcore 1 Core',
            'category' => 'Kabel',
            'unit' => 'meter',
            'stock' => 1000,
            'is_active' => true,
        ]);

        $resp = app(MaterialController::class)->sendToOnt(
            Request::create("/materials/{$cable->id}/send-to-ont", 'POST', [
                'area_id' => $this->areaBc1->id,
                'status' => 'Sudah Set',
                'mode' => 'auto',
                'quantity' => 1,
            ]),
            $cable
        );
        $this->assertNotEmpty(session('errors')->get('material'));
        $this->assertDatabaseCount('onts', 0);
    }
}
