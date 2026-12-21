<?php

namespace Tests\Feature;

use App\Http\Middleware\AffiliatePortalSession;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\BillingIsolationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CustomerBillingPromiseAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            AffiliatePortalSession::class,
        ]);

        $this->setupInMemorySchema();
    }

    private function setupInMemorySchema(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_holding')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('role')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->json('accessible_areas')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('name');
            $table->string('status')->default('active');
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
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('customer_code')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('area')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->unsignedBigInteger('sales_id')->nullable();
            $table->string('status')->default('active');
            $table->date('registration_date')->nullable();
            $table->date('suspend_start')->nullable();
            $table->date('suspend_end')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('invoice_number');
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_reseller_balance')->default(false);
            $table->string('status')->default('unpaid');
            $table->date('due_date')->nullable();
            $table->date('issued_date')->nullable();
            $table->date('promise_date')->nullable();
            $table->longText('customer_promise_signature')->nullable();
            $table->longText('collector_promise_signature')->nullable();
            $table->string('promise_signer_name')->nullable();
            $table->string('promise_collector_name')->nullable();
            $table->timestamp('promise_signed_at')->nullable();
            $table->string('promise_proof_photo')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status')->default('verified');
            $table->timestamps();
        });

        Schema::create('technician_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('technician_id')->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('surveyor_id')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role')->nullable();
            $table->string('action')->nullable();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('status_before')->nullable();
            $table->text('status_after')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            'menu_customer_billing',
            'customer_billing_collect',
            'customer_billing_promise',
            'customer_billing_view_own',
            'customer_billing_view_area',
            'customer_billing_view_all',
            'invoices_promise',
            'invoices_rollback',
            'invoices_view_own',
        ] as $perm) {
            Permission::create(['name' => $perm, 'guard_name' => 'web']);
        }

        Company::create(['id' => 1, 'name' => 'Holding', 'is_holding' => true, 'is_active' => true, 'status' => 'active']);
        Area::create(['id' => 2, 'company_id' => 1, 'name' => 'Area Dua']);
        Area::create(['id' => 3, 'company_id' => 1, 'name' => 'Area Tiga']);

        $mockIsolation = $this->createMock(BillingIsolationService::class);
        $mockIsolation->method('syncPromiseDateAcrossOpenInvoices')->willReturn(0);
        $mockIsolation->method('setConnectionForBilling')->willReturn([
            'state' => 'enabled',
            'pending' => false,
        ]);
        $this->app->instance(BillingIsolationService::class, $mockIsolation);
    }

    public function test_field_collector_in_assigned_area_can_save_promise_from_customer_billing(): void
    {
        $collector = User::create([
            'company_id' => 1,
            'name' => 'Supriatna',
            'email' => 'supriatna@example.com',
            'role' => 'teknisi',
            'area_id' => 3,
            'is_active' => true,
        ]);
        $collector->givePermissionTo(['menu_customer_billing', 'customer_billing_collect', 'customer_billing_view_own']);

        $customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'C-001',
            'name' => 'Pelanggan Area 3',
            'area_id' => 3,
            'area' => 'Area Tiga',
            'sales_id' => 999, // bukan sales milik collector, tapi di area kerja collector
            'status' => 'suspended',
        ]);

        $invoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-2026-001',
            'amount' => 150000,
            'is_reseller_balance' => false,
            'status' => 'unpaid',
            'due_date' => '2026-12-10',
        ]);

        $response = $this->actingAs($collector)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-billing/{$invoice->id}/promise", [
                'promise_date' => '2026-12-25',
                'notes' => 'Janji bayar saat kunjungan penagihan',
                'internet_action' => 'on',
                'signer_name' => 'Pelanggan Area 3',
                'collector_name' => 'Supriatna',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertSame('2026-12-25', $invoice->fresh()->promise_date->format('Y-m-d'));

        $sigResponse = $this->actingAs($collector)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-billing/{$invoice->id}/promise-signature", [
                'signer_name' => 'Pelanggan Area 3 Updated',
            ]);

        $sigResponse->assertRedirect();
        $this->assertSame('Pelanggan Area 3 Updated', $invoice->fresh()->promise_signer_name);
    }

    public function test_field_collector_cannot_save_promise_for_other_area_invoice(): void
    {
        $collector = User::create([
            'company_id' => 1,
            'name' => 'Kolektor Area 3',
            'email' => 'area3@example.com',
            'role' => 'kolektor & sales',
            'area_id' => 3,
            'is_active' => true,
        ]);
        $collector->givePermissionTo(['menu_customer_billing', 'customer_billing_collect', 'customer_billing_view_area']);

        $otherCustomer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'C-002',
            'name' => 'Pelanggan Area 2',
            'area_id' => 2,
            'area' => 'Area Dua',
            'sales_id' => 999,
            'status' => 'active',
        ]);

        $otherInvoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $otherCustomer->id,
            'invoice_number' => 'INV-2026-002',
            'amount' => 150000,
            'is_reseller_balance' => false,
            'status' => 'unpaid',
            'due_date' => '2026-12-10',
        ]);

        $response = $this->actingAs($collector)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-billing/{$otherInvoice->id}/promise", [
                'promise_date' => '2026-12-25',
            ]);

        $response->assertStatus(403);
        $this->assertNull($otherInvoice->fresh()->promise_date);
    }

    public function test_user_without_collect_or_promise_permission_is_denied_and_rollback_stays_restricted(): void
    {
        $viewerOnly = User::create([
            'company_id' => 1,
            'name' => 'Viewer Saja',
            'email' => 'viewer@example.com',
            'role' => 'staff',
            'area_id' => 3,
            'is_active' => true,
        ]);
        $viewerOnly->givePermissionTo(['menu_customer_billing']);

        $collector = User::create([
            'company_id' => 1,
            'name' => 'Kolektor Biasa',
            'email' => 'kolektor@example.com',
            'role' => 'kolektor',
            'area_id' => 3,
            'is_active' => true,
        ]);
        $collector->givePermissionTo(['menu_customer_billing', 'customer_billing_collect', 'customer_billing_view_own']);

        $customer = Customer::create([
            'company_id' => 1,
            'customer_code' => 'C-003',
            'name' => 'Pelanggan Area 3B',
            'area_id' => 3,
            'area' => 'Area Tiga',
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-2026-003',
            'amount' => 150000,
            'is_reseller_balance' => false,
            'status' => 'paid',
            'due_date' => '2026-12-10',
        ]);

        $this->actingAs($viewerOnly)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-billing/{$invoice->id}/promise", ['promise_date' => '2026-12-25'])
            ->assertStatus(403);

        $this->actingAs($collector)
            ->withSession(['active_company_id' => 1])
            ->post("/customer-billing/{$invoice->id}/rollback")
            ->assertStatus(403);
    }
}
