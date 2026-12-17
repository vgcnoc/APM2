<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\BillingIsolationService;
use App\Services\RadiusService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingConnectionRetryTest extends TestCase
{
    private BillingRetryRadius $radius;
    private string $previousTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $this->app->instance('env', 'testing');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite', 'cache.default' => 'array', 'session.driver' => 'array',
            'app.timezone' => 'UTC', 'billing.timezone' => 'Asia/Jakarta']);
        DB::purge('sqlite');
        Carbon::setTestNow(Carbon::parse('2026-10-14 05:00:00', 'UTC'));
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('key')->unique(); $t->text('value')->nullable(); $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('customer_code'); $t->string('status');
            $t->string('service_status')->default('berbayar'); $t->integer('package_id')->nullable();
            $t->boolean('connection_disabled')->default(false); $t->text('connection_disable_state')->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->date('suspend_start')->nullable(); $t->date('suspend_end')->nullable(); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->integer('customer_id'); $t->integer('company_id')->default(1);
            $t->string('invoice_number'); $t->integer('amount'); $t->string('status');
            $t->date('issued_date'); $t->date('due_date'); $t->date('promise_date')->nullable();
            $t->boolean('is_reseller_balance')->default(false); $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->integer('invoice_id'); $t->integer('customer_id'); $t->integer('company_id')->nullable();
            $t->integer('amount'); $t->string('status'); $t->date('payment_date')->nullable();
            $t->string('payment_method')->nullable(); $t->text('notes')->nullable();
            $t->string('proof_image')->nullable(); $t->integer('collected_by')->nullable(); $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id(); $t->integer('customer_id'); $t->string('pppoe_user')->nullable(); $t->string('hotspot_user')->nullable();
        });
        Schema::create('internet_packages', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            foreach (['user_id','user_name','role','action','entity_type','entity_id','status_before','status_after','notes','ip_address'] as $field) $t->text($field)->nullable();
            $t->timestamps();
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->id('radacctid'); $t->string('username'); $t->dateTime('acctupdatetime'); $t->dateTime('acctstoptime')->nullable();
        });
        (require base_path('database/migrations/2026_10_26_210000_add_scheduled_billing_isolation.php'))->up();
        (require base_path('database/migrations/2026_12_17_193000_create_invoice_payment_requests_table.php'))->up();
        Setting::set('isolate_day', '13'); Setting::set('isolate_time', '20:44');
        $this->radius = new BillingRetryRadius;
        $this->app->instance(RadiusService::class, $this->radius);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    private function invoice(array $customer = []): Invoice
    {
        $id = DB::table('customers')->insertGetId(array_replace([
            'name' => 'Fixture', 'customer_code' => 'TEST-RETRY', 'status' => 'suspended', 'service_status' => 'berbayar',
            'package_id' => 1, 'billing_isolated_at' => now(), 'billing_isolation_pending' => false,
        ], $customer));
        DB::table('onts')->insert(['customer_id' => $id, 'pppoe_user' => 'fixture user']);
        $invoice = DB::table('invoices')->insertGetId(['customer_id' => $id, 'invoice_number' => 'TEST-RETRY-'.$id,
            'amount' => 150000, 'status' => 'unpaid', 'issued_date' => '2026-10-01', 'due_date' => '2026-10-13']);
        return Invoice::findOrFail($invoice);
    }

    private function promise(Invoice $invoice, string $action = 'on'): array
    {
        $request = Request::create('/invoices/'.$invoice->id.'/promise', 'POST', [
            'promise_date' => '2026-10-16', 'internet_action' => $action,
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);
        return app(InvoiceController::class)->promise($request, $invoice, $this->radius)->getData(true);
    }

    private function pay(Invoice $invoice, int $amount, string $action, ?string $key = null): string
    {
        $request = Request::create('/invoices/'.$invoice->id.'/pay', 'POST', [
            'amount' => $amount, 'method' => 'cash', 'internet_action' => $action,
            'request_key' => $key,
        ]);
        app(InvoiceController::class)->pay($request, $invoice, $this->radius);
        return session('success');
    }

    public function test_promise_opens_access_until_the_end_of_the_promised_day_in_wib(): void
    {
        $invoice = $this->invoice();
        $response = $this->promise($invoice);
        $this->assertTrue($response['success']);
        $this->assertStringContainsString('berhasil disinkronkan', $response['message']);
        $this->assertSame('active', $invoice->customer->fresh()->status);
        $this->assertSame('pkg_1', $this->radius->group);
        Carbon::setTestNow(Carbon::parse('2026-10-16 16:59:59', 'UTC'));
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('active', $invoice->customer->fresh()->status);
        Carbon::setTestNow(Carbon::parse('2026-10-16 17:00:00', 'UTC'));
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('suspended', $invoice->customer->fresh()->status);
        $this->assertSame('isolir', $this->radius->group);
    }

    public function test_failed_promise_sync_is_pending_has_honest_message_and_retries(): void
    {
        $invoice = $this->invoice(); $this->radius->fail = true;
        $response = $this->promise($invoice);
        $this->assertTrue($response['success']); // Promise persisted, not a claim of network success.
        $this->assertStringContainsString('dicoba ulang otomatis', $response['message']);
        $this->assertStringNotContainsString('berhasil disinkronkan', $response['message']);
        $this->assertSame('active', $invoice->customer->fresh()->status);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertSame('isolir', $this->radius->group);
        $this->radius->fail = false;
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertSame('pkg_1', $this->radius->group);
        $attempts = $this->radius->attempts;
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertSame($attempts, $this->radius->attempts);
    }

    public function test_already_active_customer_still_gets_a_durable_retry_flag(): void
    {
        $invoice = $this->invoice(['status' => 'active', 'billing_isolated_at' => null]);
        $this->radius->fail = true;
        $this->promise($invoice);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->radius->fail = false;
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('pkg_1', $this->radius->group);
    }

    public function test_radius_disabled_and_unacknowledged_disconnect_are_not_reported_as_complete(): void
    {
        $invoice = $this->invoice();
        $this->radius->available = false;
        $response = $this->promise($invoice);
        $this->assertStringContainsString('dicoba ulang otomatis', $response['message']);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->radius->available = true;
        $this->radius->disconnectResult = 0;
        DB::table('radacct')->insert(['username' => 'fixture user', 'acctupdatetime' => now(), 'acctstoptime' => null]);
        $response = $this->promise($invoice->fresh());
        $this->assertStringContainsString('dicoba ulang otomatis', $response['message']);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->radius->disconnectResult = 1;
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_retry_checks_current_deadline_instead_of_reopening_an_expired_promise(): void
    {
        $invoice = $this->invoice(); $this->radius->fail = true;
        $this->promise($invoice);
        Carbon::setTestNow(Carbon::parse('2026-10-16 17:00:00', 'UTC'));
        $this->radius->fail = false;
        $this->artisan('billing:suspend-overdue')->assertExitCode(0);
        $this->assertSame('suspended', $invoice->customer->fresh()->status);
        $this->assertSame('isolir', $this->radius->group);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_off_request_retries_without_reopening_during_a_valid_promise(): void
    {
        $invoice = $this->invoice(); $this->radius->fail = true;
        $response = $this->promise($invoice, 'off');
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertStringContainsString('dicoba ulang otomatis', $response['message']);
        $this->radius->fail = false;
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('suspended', $invoice->customer->fresh()->status);
        $this->assertSame('isolir', $this->radius->group);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_partial_then_full_payment_releases_and_failed_full_payment_sync_retries(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 50000, 'off');
        $this->assertSame(0, $this->radius->attempts);
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertSame('suspended', $invoice->customer->fresh()->status);
        $this->radius->fail = true;
        $message = $this->pay($invoice->fresh(), 100000, 'on');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', $invoice->customer->fresh()->status);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertStringContainsString('dicoba ulang otomatis', $message);
        $this->assertSame(0, $this->radius->attempts);
        $this->radius->fail = false;
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('pkg_1', $this->radius->group);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_manual_disable_and_service_isolir_are_not_silently_cleared(): void
    {
        foreach ([['connection_disabled' => true, 'connection_disable_state' => '{"owned":"unchanged"}'], ['service_status' => 'isolir']] as $attributes) {
            $invoice = $this->invoice($attributes);
            $response = $this->promise($invoice);
            $this->assertStringContainsString('tetap diblokir', $response['message']);
            $this->assertStringNotContainsString('buka isolir berhasil', $response['message']);
            foreach ($attributes as $field => $value) $this->assertEquals($field === 'connection_disable_state' ? json_decode($value, true) : $value, $invoice->customer->fresh()->getAttribute($field));
        }
    }

    public function test_all_customer_devices_are_synchronized_not_just_the_first_ont(): void
    {
        $invoice = $this->invoice();
        DB::table('onts')->insert(['customer_id' => $invoice->customer_id, 'pppoe_user' => 'second fixture']);
        $this->promise($invoice);
        $this->assertSame(2, $this->radius->attempts);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_terminated_customer_is_not_reactivated_by_the_billing_action(): void
    {
        $invoice = $this->invoice(['status' => 'terminated']);
        $response = $this->promise($invoice);
        $this->assertSame('terminated', $invoice->customer->fresh()->status);
        $this->assertSame(0, $this->radius->attempts);
        $this->assertStringContainsString('tidak diubah', $response['message']);
    }

    public function test_rollback_never_changes_the_network_and_commit_syncs_afterwards(): void
    {
        $invoice = $this->invoice();
        DB::table('invoices')->where('id', $invoice->id)->update(['promise_date' => '2026-10-16']);
        DB::beginTransaction();
        $result = app(BillingIsolationService::class)->setConnectionForBilling($invoice->customer, true);
        $this->assertTrue($result['pending']);
        $this->assertSame(0, $this->radius->attempts);
        DB::rollBack();
        $this->assertSame('suspended', $invoice->customer->fresh()->status);
        $this->assertSame(0, $this->radius->attempts);
        DB::beginTransaction();
        app(BillingIsolationService::class)->setConnectionForBilling($invoice->customer, true);
        $this->assertSame(0, $this->radius->attempts);
        DB::commit();
        $this->assertSame('pkg_1', $this->radius->group);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_another_due_invoice_can_still_reisolate_after_a_single_invoice_promise(): void
    {
        $invoice = $this->invoice();
        DB::table('invoices')->insert(['customer_id' => $invoice->customer_id, 'invoice_number' => 'ANOTHER-DUE', 'amount' => 50000,
            'status' => 'overdue', 'issued_date' => '2026-09-01', 'due_date' => '2026-09-13']);
        $this->promise($invoice);
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('suspended', $invoice->customer->fresh()->status);
        $this->assertSame('isolir', $this->radius->group);
    }

    public function test_busy_lock_does_not_claim_the_requested_state_was_applied(): void
    {
        $invoice = $this->invoice();
        Carbon::setTestNow(); // Lock timeout must use a moving clock.
        $lock = Cache::lock('customer:connection-access:'.$invoice->customer_id, 180);
        $this->assertTrue($lock->get());
        try {
            $response = $this->promise($invoice);
            $this->assertStringContainsString('belum diproses', $response['message']);
            $this->assertSame('suspended', $invoice->customer->fresh()->status);
            $this->assertSame(0, $this->radius->attempts);
        } finally { $lock->release(); }
    }
}

class BillingRetryRadius extends RadiusService
{
    public bool $fail = false;
    public bool $available = true;
    public int $disconnectResult = 1;
    public int $attempts = 0;
    public string $group = 'isolir';
    public function enabled(): bool { return $this->available; }
    public function syncIsolirGroup(): void {}
    public function syncCustomer(Customer $customer, array $staleUsernames = []): void
    {
        $this->attempts++;
        if ($this->fail) throw new \RuntimeException('Simulated connection failure');
        $this->group = $customer->connection_disabled ? 'reject'
            : ($customer->status === 'suspended' || $customer->service_status === 'isolir' ? 'isolir' : 'pkg_1');
    }
    public function customerAccounts(Customer $customer): array { return ['fixture user' => 'fixture password']; }
    public function disconnectKnownSessions(string $username): int { return $this->disconnectResult; }
}
