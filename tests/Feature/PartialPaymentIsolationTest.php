<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingIsolationService;
use App\Services\RadiusService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PartialPaymentIsolationTest extends TestCase
{
    private PartialPaymentFakeRadius $radius;
    private string $previousTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'UTC',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::parse('2026-12-19 08:06:26', 'UTC'));

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('admin');
            $t->unsignedBigInteger('company_id')->default(1);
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
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('customer_code');
            $t->string('status');
            $t->string('service_status')->default('berbayar');
            $t->integer('package_id')->nullable();
            $t->boolean('connection_disabled')->default(false);
            $t->text('connection_disable_state')->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number');
            $t->integer('amount');
            $t->string('status');
            $t->date('issued_date');
            $t->date('due_date');
            $t->date('promise_date')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id');
            $t->integer('amount');
            $t->string('status');
            $t->date('payment_date')->nullable();
            $t->string('payment_method')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_image')->nullable();
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'user_name', 'role', 'action', 'entity_type', 'entity_id', 'status_before', 'status_after', 'notes', 'ip_address'] as $field) {
                $t->text($field)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->id('radacctid');
            $t->string('username');
            $t->dateTime('acctupdatetime');
            $t->dateTime('acctstoptime')->nullable();
        });

        (require base_path('database/migrations/2026_10_26_210000_add_scheduled_billing_isolation.php'))->up();
        (require base_path('database/migrations/2026_12_17_193000_create_invoice_payment_requests_table.php'))->up();
        (require base_path('database/migrations/2026_12_19_152000_add_billing_manual_active_at_to_customers_table.php'))->up();

        Setting::set('isolate_day', '12');
        Setting::set('isolate_time', '23:59');

        $admin = User::findOrFail(DB::table('users')->insertGetId([
            'name' => 'Admin Test',
            'email' => 'admin@test.local',
            'password' => 'secret',
            'role' => 'admin',
            'company_id' => 1,
        ]));
        $this->actingAs($admin);

        $this->radius = new PartialPaymentFakeRadius();
        $this->app->instance(RadiusService::class, $this->radius);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    private function createSuspendedInvoiceCustomer(): array
    {
        $customerId = DB::table('customers')->insertGetId([
            'name' => 'YANAH',
            'customer_code' => 'CUS-TEST-783',
            'status' => 'suspended',
            'service_status' => 'berbayar',
            'package_id' => 1,
            'billing_isolated_at' => '2026-12-12 16:59:00',
            'billing_isolation_pending' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('onts')->insert(['customer_id' => $customerId, 'pppoe_user' => 'yanah-pppoe']);
        $invoiceId = DB::table('invoices')->insertGetId([
            'customer_id' => $customerId,
            'invoice_number' => 'INV-202612-0755',
            'amount' => 166500,
            'status' => 'unpaid',
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-12',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [Customer::findOrFail($customerId), Invoice::findOrFail($invoiceId)];
    }

    public function test_partial_payment_with_internet_on_stays_active_across_sync_and_cron_until_next_cycle(): void
    {
        [$customer, $invoice] = $this->createSuspendedInvoiceCustomer();

        $request = Request::create('/invoices/'.$invoice->id.'/pay', 'POST', [
            'amount' => 100000,
            'method' => 'cash',
            'internet_action' => 'on',
            'request_key' => (string) Str::uuid(),
        ]);
        app(InvoiceController::class)->pay($request, $invoice, $this->radius);

        $customer->refresh();
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertSame('active', $customer->status);
        $this->assertNull($customer->billing_isolated_at);
        $this->assertNull($customer->suspend_start);
        $this->assertNotNull($customer->billing_manual_active_at);
        $this->assertTrue($customer->billing_isolation_pending);

        // Simulated worker sync 10 seconds later + 5-min billing cron MUST NOT re-isolate
        Carbon::setTestNow(Carbon::parse('2026-12-19 08:06:36', 'UTC'));
        $this->artisan('billing:sync-pending')->assertExitCode(0);
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertSame('pkg_1', $this->radius->group);
        $this->assertFalse($customer->billing_isolation_pending);

        // Next month's invoice past its later deadline (Jan 12 2027 23:59 WIB) MUST still auto-isolate
        DB::table('invoices')->insert([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202701-0755',
            'amount' => 166500,
            'status' => 'unpaid',
            'issued_date' => '2027-01-01',
            'due_date' => '2027-01-12',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Carbon::setTestNow(Carbon::parse('2027-01-12 17:00:00', 'UTC'));
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);

        $customer->refresh();
        $this->assertSame('suspended', $customer->status);
        $this->assertSame('isolir', $this->radius->group);
        $this->assertNull($customer->billing_manual_active_at);
    }

    public function test_partial_payment_with_internet_off_uses_billing_isolated_at_and_releases_when_paid_in_full(): void
    {
        [$customer, $invoice] = $this->createSuspendedInvoiceCustomer();

        $request = Request::create('/invoices/'.$invoice->id.'/pay', 'POST', [
            'amount' => 83250,
            'method' => 'cash',
            'internet_action' => 'off',
            'request_key' => (string) Str::uuid(),
        ]);
        app(InvoiceController::class)->pay($request, $invoice, $this->radius);

        $customer->refresh();
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertSame('suspended', $customer->status);
        $this->assertNull($customer->suspend_start);
        $this->assertNotNull($customer->billing_isolated_at);
        $this->assertNull($customer->billing_manual_active_at);

        $this->artisan('billing:sync-pending')->assertExitCode(0);
        $this->assertSame('suspended', $customer->fresh()->status);
        $this->assertSame('isolir', $this->radius->group);

        // Pay remaining balance without passing explicit internet_action (like gateway settlement or default auto-release)
        $payFullRequest = Request::create('/invoices/'.$invoice->id.'/pay', 'POST', [
            'amount' => 83250,
            'method' => 'cash',
            'request_key' => (string) Str::uuid(),
        ]);
        app(InvoiceController::class)->pay($payFullRequest, $invoice->fresh(), $this->radius);
        $this->artisan('billing:sync-pending')->assertExitCode(0);

        $customer->refresh();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', $customer->status);
        $this->assertSame('pkg_1', $this->radius->group);
        $this->assertNull($customer->billing_isolated_at);
    }

    public function test_manual_lanjutkan_langganan_buka_isolir_survives_overdue_cron(): void
    {
        [$customer, $invoice] = $this->createSuspendedInvoiceCustomer();

        $request = Request::create('/invoices/'.$invoice->id.'/lanjutkan-langganan', 'POST');
        app(InvoiceController::class)->lanjutkanLangganan($request, $invoice, $this->radius, app(\App\Services\CutiBillingService::class));

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertNotNull($customer->billing_manual_active_at);

        Carbon::setTestNow(Carbon::parse('2026-12-19 08:15:00', 'UTC'));
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);

        $this->assertSame('active', $customer->fresh()->status);
        $this->assertSame('pkg_1', $this->radius->group);
    }

    public function test_partial_payment_with_internet_off_and_active_promise_does_not_reopen_early(): void
    {
        [$customer, $invoice] = $this->createSuspendedInvoiceCustomer();
        $invoice->update(['promise_date' => '2026-12-22']);

        $request = Request::create('/invoices/'.$invoice->id.'/pay', 'POST', [
            'amount' => 83250,
            'method' => 'cash',
            'internet_action' => 'off',
            'request_key' => (string) Str::uuid(),
        ]);
        app(InvoiceController::class)->pay($request, $invoice->fresh(), $this->radius);

        $this->artisan('billing:sync-pending')->assertExitCode(0);
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);

        $customer->refresh();
        $this->assertSame('suspended', $customer->status);
        $this->assertSame('isolir', $this->radius->group);
    }

    public function test_promise_with_internet_on_covers_older_unpaid_invoices_and_survives_cron_until_promise_expires(): void
    {
        [$customer, $decInvoice] = $this->createSuspendedInvoiceCustomer();

        // Older unpaid invoice from previous month without promise_date (root cause of sudden re-isolation!)
        $novInvoiceId = DB::table('invoices')->insertGetId([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202611-0755',
            'amount' => 166500,
            'status' => 'unpaid',
            'issued_date' => '2026-11-01',
            'due_date' => '2026-11-12',
            'isolation_at' => '2026-11-12 16:59:00',
            'promise_date' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/invoices/'.$decInvoice->id.'/promise', 'POST', [
            'promise_date' => '2026-12-31',
            'internet_action' => 'on',
            'notes' => 'Janji bayar akhir bulan',
        ]);
        app(InvoiceController::class)->promise($request, $decInvoice, $this->radius);

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertSame('pkg_1', $this->radius->group);
        $this->assertSame('2026-12-31', Invoice::find($novInvoiceId)->promise_date->format('Y-m-d'));

        // 5-min cron runs -> MUST stay active while promise_date is valid
        Carbon::setTestNow(Carbon::parse('2026-12-19 08:15:00', 'UTC'));
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertSame('active', $customer->fresh()->status);
        $this->assertSame('pkg_1', $this->radius->group);

        // After promise_date expires (Jan 1 2027 00:05 WIB = Dec 31 2026 17:05 UTC) -> MUST auto-isolate
        Carbon::setTestNow(Carbon::parse('2026-12-31 17:05:00', 'UTC'));
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertSame('suspended', $customer->fresh()->status);
        $this->assertSame('isolir', $this->radius->group);
    }

    public function test_promise_without_explicit_internet_action_reopens_isolated_customer(): void
    {
        [$customer, $invoice] = $this->createSuspendedInvoiceCustomer();

        $request = Request::create('/invoices/'.$invoice->id.'/promise', 'POST', [
            'promise_date' => '2026-12-28',
        ]);
        app(InvoiceController::class)->promise($request, $invoice, $this->radius);

        $customer->refresh();
        $this->assertSame('active', $customer->status);
        $this->assertSame('pkg_1', $this->radius->group);
    }

    public function test_partial_payment_before_isolation_deadline_with_internet_on_stays_active_past_same_month_deadline(): void
    {
        // Dec 10 2026 (2 days BEFORE Dec 12 23:59 WIB isolation deadline)
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:00:00', 'UTC'));
        [$customer, $invoice] = $this->createSuspendedInvoiceCustomer();
        $customer->forceFill(['status' => 'active', 'billing_isolated_at' => null])->saveQuietly();
        $this->radius->group = 'pkg_1';

        $request = Request::create('/invoices/'.$invoice->id.'/pay', 'POST', [
            'amount' => 100000,
            'method' => 'cash',
            'internet_action' => 'on',
            'request_key' => (string) Str::uuid(),
        ]);
        app(InvoiceController::class)->pay($request, $invoice, $this->radius);

        // Run cron on Dec 10 (before deadline) - must NOT wipe billing_manual_active_at
        $this->artisan('billing:sync-pending')->assertExitCode(0);
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertNotNull($customer->fresh()->billing_manual_active_at);

        // Run cron on Dec 13 (past Dec 12 23:59 WIB deadline) - must STAY active
        Carbon::setTestNow(Carbon::parse('2026-12-13 01:00:00', 'UTC'));
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertSame('active', $customer->fresh()->status);
        $this->assertSame('pkg_1', $this->radius->group);
    }
}

class PartialPaymentFakeRadius extends RadiusService
{
    public string $group = 'isolir';

    public function enabled(): bool
    {
        return true;
    }

    public function syncIsolirGroup(): void {}

    public function syncCustomer(Customer $customer, array $staleUsernames = []): void
    {
        $this->group = $customer->connection_disabled
            ? 'reject'
            : ($customer->status === 'suspended' || $customer->service_status === 'isolir' ? 'isolir' : 'pkg_1');
    }

    public function customerAccounts(Customer $customer): array
    {
        return ['yanah-pppoe' => 'secret'];
    }

    public function disconnectKnownSessions(string $username): int
    {
        return 1;
    }
}
