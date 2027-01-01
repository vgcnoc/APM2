<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductController;
use App\Models\Area;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductCatalogAuditTest extends TestCase
{
    private User $admin;
    private Area $areaCo1;
    private Area $areaCo2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable()->default(1); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->default('admin'); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('areas', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->string('name'); $t->timestamps();
        });
        Schema::create('materials', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name'); $t->string('category')->nullable(); $t->string('supplier')->nullable(); $t->string('unit')->default('pcs');
            $t->decimal('price_per_unit', 12, 2)->default(0); $t->decimal('selling_price', 12, 2)->default(0);
            $t->text('description')->nullable();
            $t->decimal('stock', 12, 2)->default(0); $t->decimal('initial_stock', 12, 2)->default(0);
            $t->decimal('meter_per_roll', 12, 2)->nullable(); $t->decimal('total_rolls', 12, 2)->default(0);
            $t->decimal('pcs_per_pack', 12, 2)->nullable(); $t->decimal('total_packs', 12, 2)->default(0);
            $t->decimal('cm_per_pcs', 12, 2)->nullable(); $t->decimal('total_pieces', 12, 2)->default(0);
            $t->boolean('is_active')->default(true); $t->boolean('is_catalog')->default(true); $t->boolean('is_migration')->default(false);
            $t->boolean('requires_sn')->default(false); $t->boolean('requires_mac')->default(false);
            $t->timestamps();
        });
        Schema::create('material_stocks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->nullable(); $t->unsignedBigInteger('material_id'); $t->unsignedBigInteger('area_id');
            $t->decimal('stock', 12, 2)->default(0); $t->decimal('initial_stock', 12, 2)->default(0);
            $t->decimal('total_rolls', 12, 2)->default(0); $t->decimal('total_packs', 12, 2)->default(0); $t->decimal('total_pieces', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->default(1); $t->string('transaction_number')->nullable();
            $t->string('type')->default('in'); $t->string('status')->default('approved'); $t->string('purpose')->nullable();
            $t->timestamps();
        });
        Schema::create('material_transaction_items', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('material_transaction_id'); $t->unsignedBigInteger('material_id');
            $t->string('material_name')->nullable(); $t->decimal('quantity', 12, 2)->default(0);
            $t->timestamps();
        });

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'PT VIRUZS', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'MITRA LAIN', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->areaCo1 = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $this->areaCo2 = Area::create(['company_id' => 2, 'name' => 'Mitra Area 2']);

        $this->admin = User::create(['company_id' => 1, 'name' => 'Super Admin', 'email' => 'admin@viruzs.test', 'role' => 'admin']);
        $this->actingAs($this->admin);
        session(['active_company_id' => 1]);
    }

    public function test_store_initializes_branch_stocks_only_for_own_company_and_recalcs_unit_totals(): void
    {
        $req = Request::create('/produk', 'POST', [
            'name' => 'Kabel Drop Core 100m',
            'category' => 'Kabel',
            'supplier' => 'FiberStar',
            'unit' => 'meter',
            'meter_per_roll' => 100,
            'stock' => 300,
            'price_per_unit' => 250000,
            'selling_price' => 300000,
            'is_active' => true,
        ]);
        $req->setUserResolver(fn () => $this->admin);

        app(ProductController::class)->store($req);

        $product = Material::where('name', 'Kabel Drop Core 100m')->firstOrFail();
        $this->assertEquals(3.0, (float) $product->total_rolls);
        $this->assertEquals(300.0, (float) $product->initial_stock);

        $initializedAreaIds = MaterialStock::where('material_id', $product->id)->pluck('area_id')->all();
        $this->assertSame([$this->areaCo1->id], $initializedAreaIds);
        $this->assertNotContains($this->areaCo2->id, $initializedAreaIds);
    }

    public function test_update_recalcs_unit_totals_and_check_duplicate_returns_smart_unit_fields(): void
    {
        $solasi = Material::create([
            'company_id' => 1, 'name' => 'Solasi Internasional', 'category' => 'Isolasi', 'unit' => 'cm',
            'cm_per_pcs' => 1500, 'stock' => 3000, 'initial_stock' => 3000, 'price_per_unit' => 3.23, 'selling_price' => 4.00,
            'is_catalog' => true, 'is_active' => true, 'is_migration' => false,
        ]);

        // checkDuplicate includes cm_per_pcs so UI converts per-CM price cleanly to per-Pcs
        $dupReq = Request::create('/produk/check-duplicate', 'GET', ['name' => 'Solasi Internasional']);
        $dupResp = app(ProductController::class)->checkDuplicate($dupReq)->getData(true);
        $this->assertTrue($dupResp['exists']);
        $this->assertEquals(1500.0, $dupResp['product']['cm_per_pcs']);

        // update stock to 4500 cm -> total_pieces must become 3
        $updReq = Request::create("/produk/{$solasi->id}", 'PUT', [
            'name' => 'Solasi Internasional',
            'category' => 'Isolasi',
            'unit' => 'cm',
            'cm_per_pcs' => 1500,
            'stock' => 4500,
            'price_per_unit' => 3.23,
            'selling_price' => 4.00,
            'is_active' => true,
        ]);
        $updReq->setUserResolver(fn () => $this->admin);
        app(ProductController::class)->update($updReq, $solasi->id);

        $solasi->refresh();
        $this->assertEquals(4500.0, (float) $solasi->stock);
        $this->assertEquals(3.0, (float) $solasi->total_pieces);
    }

    public function test_destroy_blocks_deletion_when_branch_has_active_physical_stock_and_allows_when_zero(): void
    {
        $product = Material::create([
            'company_id' => 1, 'name' => 'Klem Kabel Test', 'category' => 'Klem', 'unit' => 'pcs',
            'pcs_per_pack' => 50, 'stock' => 100, 'initial_stock' => 250, 'is_catalog' => true, 'is_active' => true, 'is_migration' => false,
        ]);
        $branchStock = MaterialStock::create([
            'company_id' => 1, 'material_id' => $product->id, 'area_id' => $this->areaCo1->id,
            'stock' => 150, 'initial_stock' => 150,
        ]);

        // Attempt delete while BC 1 still has 150 pcs -> MUST be blocked and preserve branch stock
        $respBlocked = app(ProductController::class)->destroy($product->id);
        $this->assertNotNull(session('error'));
        $this->assertStringContainsString('BC 1', (string) session('error'));
        $this->assertNotNull(Material::find($product->id));
        $this->assertEquals(150.0, (float) $branchStock->fresh()->stock);

        // Once branch stock is emptied (0), delete succeeds cleanly
        $branchStock->update(['stock' => 0]);
        session()->forget('error');
        app(ProductController::class)->destroy($product->id);
        $this->assertNull(session('error'));
        $this->assertNull(Material::find($product->id));
    }
}
