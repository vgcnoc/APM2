<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\BillingIsolationService;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/BillingConnectionRetryTest.php';

class InvoicePaymentAtomicityTest extends BillingConnectionRetryTest
{
    private function fixture(string $code = 'TEST-PAYMENT'): Invoice
    {
        $id = DB::table('customers')->insertGetId([
            'name'=>'Payment fixture', 'customer_code'=>$code, 'status'=>'suspended', 'package_id'=>1,
            'billing_isolated_at'=>now(), 'billing_isolation_pending'=>false,
        ]);
        DB::table('onts')->insert(['customer_id'=>$id, 'pppoe_user'=>'fixture user']);
        return Invoice::findOrFail(DB::table('invoices')->insertGetId([
            'customer_id'=>$id, 'invoice_number'=>$code, 'amount'=>150000, 'status'=>'unpaid',
            'issued_date'=>'2026-10-01','due_date'=>'2026-10-13',
        ]));
    }

    private function record(Invoice $invoice, int $amount, ?string $key = null, string $action = 'on'): void
    {
        $request = Request::create('/invoices/'.$invoice->id.'/pay','POST',[
            'amount'=>$amount, 'method'=>'cash','internet_action'=>$action,'request_key'=>$key,
        ]);
        app(InvoiceController::class)->pay($request,$invoice,app(RadiusService::class));
    }

    public function test_payment_never_calls_router_even_if_router_would_fail(): void
    {
        $invoice=$this->fixture();
        $radius=app(RadiusService::class); $radius->fail=true;
        $this->record($invoice,150000,(string) \Illuminate\Support\Str::uuid());
        $this->assertSame(0,$radius->attempts);
        $this->assertSame('paid',$invoice->fresh()->status);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertSame('active',$invoice->customer->fresh()->status);
        $this->assertSame(1,DB::table('invoice_payment_requests')->count());
        $radius->fail=false;
        $this->artisan('billing:sync-pending')->assertExitCode(0);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
    }

    public function test_same_partial_payment_request_is_replayed_without_second_payment(): void
    {
        $invoice=$this->fixture(); $key=(string)\Illuminate\Support\Str::uuid();
        $this->record($invoice,50000,$key,'off');
        $this->record($invoice->fresh(),50000,$key,'off');
        $this->assertSame(1,Payment::count());
        $this->assertSame(50000,(int)Payment::sum('amount'));
        $this->assertSame('partial',$invoice->fresh()->status);
        $this->assertStringContainsString('tidak dicatat ulang',session('success'));
    }

    public function test_same_full_payment_request_is_replayed_without_second_payment(): void
    {
        $invoice=$this->fixture(); $key=(string)\Illuminate\Support\Str::uuid();
        $this->record($invoice,150000,$key);
        $this->record($invoice->fresh(),150000,$key);
        $this->assertSame(1,Payment::count());
    }

    public function test_request_key_cannot_be_reused_with_different_amount_or_invoice(): void
    {
        $invoice=$this->fixture(); $key=(string)\Illuminate\Support\Str::uuid();
        $this->record($invoice,50000,$key,'off');
        try { $this->record($invoice,40000,$key,'off'); $this->fail('Different payload must be rejected'); }
        catch(ValidationException $e){$this->assertArrayHasKey('request_key',$e->errors());}
        $other=$this->fixture('OTHER-PAYMENT');
        try { $this->record($other,50000,$key,'off'); $this->fail('Different invoice must be rejected'); }
        catch(ValidationException $e){$this->assertArrayHasKey('request_key',$e->errors());}
        $this->assertSame(1,Payment::count());
    }

    public function test_paid_invoice_rejects_legacy_or_new_key_retries_even_with_other_unpaid_invoices(): void
    {
        $invoice=$this->fixture();
        $this->record($invoice,150000);
        DB::table('invoices')->insert(['customer_id'=>$invoice->customer_id,'invoice_number'=>'OTHER-OPEN',
            'amount'=>50000,'status'=>'unpaid','issued_date'=>'2026-11-01','due_date'=>'2026-11-13']);
        foreach([null,(string)\Illuminate\Support\Str::uuid()] as $key){
            try{$this->record($invoice,150000,$key);$this->fail('Paid invoice must reject a fresh attempt');}
            catch(ValidationException $e){$this->assertArrayHasKey('amount',$e->errors());}
        }
        $this->assertSame(1,Payment::count());
        $this->assertSame(0,DB::table('invoice_payment_requests')->count());
    }

    public function test_atomic_failure_rolls_back_payments_receipt_and_connection_changes(): void
    {
        $invoice=$this->fixture();
        DB::statement('CREATE TRIGGER fail_payment_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, \'Simulated audit failure\'); END');
        try{$this->record($invoice,150000,(string)\Illuminate\Support\Str::uuid());$this->fail('Expected rollback');}
        catch(\Illuminate\Database\QueryException $e){$this->assertStringContainsString('Simulated audit failure',$e->getMessage());}
        $this->assertSame(0,Payment::count());
        $this->assertSame(0,DB::table('invoice_payment_requests')->count());
        $this->assertSame('unpaid',$invoice->fresh()->status);
        $this->assertSame('suspended',$invoice->customer->fresh()->status);
        $this->assertFalse($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertSame(0,app(RadiusService::class)->attempts);
    }

    public function test_multi_invoice_allocation_and_intentional_excess_are_preserved_atomically(): void
    {
        $invoice=$this->fixture();
        $older=DB::table('invoices')->insertGetId(['customer_id'=>$invoice->customer_id,'invoice_number'=>'OLDER',
            'amount'=>100000,'status'=>'unpaid','issued_date'=>'2026-09-01','due_date'=>'2026-09-13']);
        $this->record($invoice,275000,(string)\Illuminate\Support\Str::uuid());
        $this->assertSame('paid',$invoice->fresh()->status);
        $this->assertSame('paid',Invoice::find($older)->status);
        $this->assertSame(275000,(int)Payment::sum('amount'));
        $this->assertSame(175000,(int)$invoice->payments()->sum('amount'));
        $this->assertSame(0,app(RadiusService::class)->attempts);
    }

    public function test_payment_does_not_wait_for_background_network_lock(): void
    {
        $invoice=$this->fixture();
        $lock=Cache::lock('customer:connection-access:'.$invoice->customer_id,180);
        $this->assertTrue($lock->get());
        try{$this->record($invoice,150000);$this->assertSame('paid',$invoice->fresh()->status);}
        finally{$lock->release();}
    }

    public function test_pending_dry_run_never_calls_a_router_or_changes_state(): void
    {
        $invoice=$this->fixture(); $this->record($invoice,50000,null,'off');
        $this->artisan('billing:sync-pending',['--dry-run'=>true])->expectsOutput('Pending billing connections: 1')->assertExitCode(0);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
        $this->assertSame(0,app(RadiusService::class)->attempts);
    }

    public function test_pending_worker_rotates_past_unreachable_customers(): void
    {
        $one=$this->fixture();$two=$this->fixture('SECOND');
        $this->record($one,150000);$this->record($two,150000);
        app(RadiusService::class)->fail=true;
        $this->artisan('billing:sync-pending',['--limit'=>1])->assertExitCode(0);
        $this->assertSame($one->customer_id,(int)Cache::get('billing:pending-sync:cursor'));
        $this->artisan('billing:sync-pending',['--limit'=>1])->assertExitCode(0);
        $this->assertSame($two->customer_id,(int)Cache::get('billing:pending-sync:cursor'));
        $this->assertTrue($one->customer->fresh()->billing_isolation_pending);
        $this->assertTrue($two->customer->fresh()->billing_isolation_pending);
    }

    public function test_old_network_result_does_not_acknowledge_a_newer_connection_request(): void
    {
        $invoice=$this->fixture();$this->record($invoice,150000);
        $radius=\Mockery::mock(RadiusService::class);
        $radius->shouldReceive('enabled')->andReturn(true);
        $radius->shouldReceive('syncIsolirGroup')->once();
        $radius->shouldReceive('syncCustomer')->once()->andReturnUsing(function(Customer $customer){
            DB::table('customers')->where('id',$customer->id)->update(['status'=>'suspended','billing_isolation_pending'=>true]);
        });
        $radius->shouldReceive('disconnectKnownSessions')->once()->andReturn(1);
        $this->app->instance(RadiusService::class,$radius);
        $this->app->forgetInstance(BillingIsolationService::class);
        app(BillingIsolationService::class)->reconcile($invoice->customer);
        $this->assertSame('suspended',$invoice->customer->fresh()->status);
        $this->assertTrue($invoice->customer->fresh()->billing_isolation_pending);
    }
}
