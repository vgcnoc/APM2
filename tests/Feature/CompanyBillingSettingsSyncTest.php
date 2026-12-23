<?php

namespace Tests\Feature;

use App\Http\Controllers\CompanyController;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompanyBillingSettingsSyncTest extends TestCase
{
    protected Company $holding;
    protected Company $mitraDania;
    protected User $holdingAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        Cache::flush();

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('logo_url')->nullable();
            $t->string('status')->default('active');
            $t->string('mitra_type')->nullable();
            $t->integer('max_customers')->nullable();
            $t->json('allowed_modules')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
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

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->string('billing_type')->default('pascabayar');
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number');
            $t->decimal('amount', 12, 2)->default(100000);
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->timestamps();
        });

        $this->holding = Company::create([
            'name' => 'VIRUZS',
            'code' => 'PST',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->mitraDania = Company::create([
            'name' => 'Dania net',
            'code' => 'KHD',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $this->holdingAdmin = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Admin',
            'email' => 'admin@vizbill.test',
            'role' => 'super admin',
            'is_active' => true,
        ]);
        Role::create(['name' => 'super admin', 'company_id' => $this->holding->id, 'guard_name' => 'web']);
        $this->holdingAdmin->assignRole('super admin');
    }

    public function test_company_update_persists_full_invoice_settings_and_refreshes_only_target_company(): void
    {
        $custMitra = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->mitraDania->id,
            'name' => 'Pelanggan Mitra',
            'billing_type' => 'pascabayar',
        ]);

        $custHolding = Customer::withoutGlobalScopes()->create([
            'company_id' => $this->holding->id,
            'name' => 'Pelanggan Pusat',
            'billing_type' => 'pascabayar',
        ]);

        $invMitra = Invoice::withoutGlobalScopes()->create([
            'company_id' => $this->mitraDania->id,
            'customer_id' => $custMitra->id,
            'invoice_number' => 'INV-KHD-001',
            'issued_date' => '2026-12-10',
            'due_date' => '2026-12-12',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
        ]);

        $invHolding = Invoice::withoutGlobalScopes()->create([
            'company_id' => $this->holding->id,
            'customer_id' => $custHolding->id,
            'invoice_number' => 'INV-PST-001',
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
        ]);

        $res = $this->actingAs($this->holdingAdmin)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post("/settings/companies/{$this->mitraDania->id}/update", [
                'name' => 'Dania net',
                'code' => 'KHD',
                'status' => 'active',
                'billing_cycle' => 'anniversary',
                'billing_type' => 'prabayar',
                'prorata_first_month' => false,
                'prorata_formula' => 'fixed_30',
                'isolate_mode' => 'due_days',
                'isolate_days' => 7,
                'isolate_time' => '23:59',
                'tax_ppn' => 11,
                'tax_bhp' => 1.25,
                'tax_uso' => 0.5,
            ]);

        $res->assertStatus(302);

        $this->assertSame('anniversary', $this->mitraDania->getOwnSetting('billing_cycle'));
        $this->assertSame('prabayar', $this->mitraDania->getOwnSetting('billing_type'));
        $this->assertSame('due_days', $this->mitraDania->getOwnSetting('isolate_mode'));
        $this->assertSame('7', $this->mitraDania->getOwnSetting('isolate_days'));
        $this->assertSame('23:59', $this->mitraDania->getOwnSetting('isolate_time'));
        $this->assertSame('11', $this->mitraDania->getOwnSetting('tax_ppn'));
        $this->assertSame('1.25', $this->mitraDania->getOwnSetting('tax_bhp'));
        $this->assertSame('0.5', $this->mitraDania->getOwnSetting('tax_uso'));

        // Customer billing_type updated only for mitraDania
        $this->assertSame('prabayar', $custMitra->fresh()->billing_type);
        $this->assertSame('pascabayar', $custHolding->fresh()->billing_type);

        // Outstanding invoice due_date recalculated for mitra (10 + 7 = 2026-12-17), holding stays untouched
        $this->assertSame('2026-12-17', $invMitra->fresh()->due_date->format('Y-m-d'));
        $this->assertSame('2026-12-12', $invHolding->fresh()->due_date->format('Y-m-d'));

        // CompanyController::index exposes exact synced settings
        \Inertia\Inertia::flushShared();
        $req = Request::create('/settings/companies', 'GET');
        $req->headers->set('X-Inertia', 'true');
        $req->setUserResolver(fn () => $this->holdingAdmin);
        $payload = json_decode(app(CompanyController::class)->index($req)->toResponse($req)->getContent(), true);
        $daniaRow = collect($payload['props']['companies'] ?? [])->firstWhere('id', $this->mitraDania->id);

        $this->assertNotNull($daniaRow);
        $this->assertSame('anniversary', $daniaRow['billing_cycle']);
        $this->assertSame('prabayar', $daniaRow['billing_type']);
        $this->assertSame('due_days', $daniaRow['isolate_mode']);
        $this->assertSame(7, $daniaRow['isolate_days']);
        $this->assertSame('23:59', $daniaRow['isolate_time']);
        $this->assertEquals(11.0, $daniaRow['tax_ppn']);
        $this->assertEquals(1.25, $daniaRow['tax_bhp']);
        $this->assertEquals(0.5, $daniaRow['tax_uso']);
    }
}
