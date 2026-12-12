<?php

namespace Tests\Unit;

use App\Http\Controllers\ResellerBillingController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ResellerBillingAuditTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function invokePrivate(object $instance, string $method, array $args = []): mixed
    {
        $ref = new ReflectionMethod($instance, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($instance, $args);
    }

    public function test_reseller_billing_routes_include_promise_and_rollback(): void
    {
        $promiseRoute = Route::getRoutes()->getByName('reseller-billing.promise');
        $rollbackRoute = Route::getRoutes()->getByName('reseller-billing.rollback');

        $this->assertNotNull($promiseRoute);
        $this->assertContains('POST', $promiseRoute->methods());
        $this->assertSame('reseller-billing/{invoice}/promise', $promiseRoute->uri());
        $this->assertSame(ResellerBillingController::class . '@promise', $promiseRoute->getActionName());

        $this->assertNotNull($rollbackRoute);
        $this->assertContains('POST', $rollbackRoute->methods());
        $this->assertSame('reseller-billing/{invoice}/rollback', $rollbackRoute->uri());
        $this->assertSame(ResellerBillingController::class . '@rollback', $rollbackRoute->getActionName());
    }

    public function test_super_admin_with_assigned_area_still_has_global_scope(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->area_id = 1;
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $admin->shouldReceive('getAccessibleAreaIds')->andReturn([1]);

        $collector = Mockery::mock(User::class)->makePartial();
        $collector->area_id = 2;
        $collector->role = 'penagih';
        $collector->shouldReceive('isAdmin')->andReturn(false);
        $collector->shouldReceive('hasAnyRole')->andReturn(false);
        $collector->shouldReceive('can')->andReturn(false);
        $collector->shouldReceive('getAccessibleAreaIds')->andReturn([2]);

        $controller = new ResellerBillingController();

        $this->assertSame([], $this->invokePrivate($controller, 'scopedAreaIds', [$admin]));
        $this->assertSame([2], $this->invokePrivate($controller, 'scopedAreaIds', [$collector]));
    }

    public function test_authorize_reseller_invoice_blocks_non_reseller_invoice(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $regularInvoice = new Invoice(['is_reseller_balance' => false]);
        $controller = new ResellerBillingController();

        try {
            $this->invokePrivate($controller, 'authorizeResellerInvoice', [$regularInvoice, false]);
            $this->fail('Expected 404 HttpException for non-reseller invoice.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_authorize_reseller_invoice_blocks_collector_for_finance_actions_and_wrong_area(): void
    {
        $collector = Mockery::mock(User::class)->makePartial();
        $collector->area_id = 2;
        $collector->role = 'penagih';
        $collector->shouldReceive('isAdmin')->andReturn(false);
        $collector->shouldReceive('hasAnyRole')->andReturn(false);
        $collector->shouldReceive('can')->andReturn(false);
        $collector->shouldReceive('getAccessibleAreaIds')->andReturn([2]);
        $this->be($collector);

        $controller = new ResellerBillingController();

        // Same area, finance action (destroy/rollback) -> 403
        $sameAreaInvoice = new Invoice(['is_reseller_balance' => true]);
        $sameAreaInvoice->setRelation('customer', new Customer(['area_id' => 2]));
        try {
            $this->invokePrivate($controller, 'authorizeResellerInvoice', [$sameAreaInvoice, true]);
            $this->fail('Expected 403 for collector on finance action.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Different area, collect/promise -> 403
        $otherAreaInvoice = new Invoice(['is_reseller_balance' => true]);
        $otherAreaInvoice->setRelation('customer', new Customer(['area_id' => 3]));
        try {
            $this->invokePrivate($controller, 'authorizeResellerInvoice', [$otherAreaInvoice, false]);
            $this->fail('Expected 403 for collector on other area.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Same area, collect/promise -> allowed
        $this->invokePrivate($controller, 'authorizeResellerInvoice', [$sameAreaInvoice, false]);
        $this->assertTrue(true);
    }

    public function test_collector_cannot_bypass_verification_with_is_direct_payment(): void
    {
        $collector = Mockery::mock(User::class)->makePartial();
        $collector->area_id = 2;
        $collector->role = 'penagih';
        $collector->shouldReceive('isAdmin')->andReturn(false);
        $collector->shouldReceive('hasAnyRole')->andReturn(false);
        $collector->shouldReceive('can')->andReturn(false);
        $collector->shouldReceive('getAccessibleAreaIds')->andReturn([2]);
        $this->be($collector);

        $invoice = new Invoice(['is_reseller_balance' => true, 'amount' => 100000, 'status' => 'unpaid']);
        $invoice->setRelation('customer', new Customer(['area_id' => 2]));

        $req = Request::create('/reseller-billing/1/collect', 'POST', [
            'amount' => 50000,
            'payment_date' => '2026-12-12',
            'payment_method' => 'cash',
            'is_direct_payment' => true,
        ]);

        $controller = new ResellerBillingController();
        $response = $controller->collect($req, $invoice);

        $this->assertStringContainsString('hanya diperbolehkan untuk Admin atau Keuangan', (string) $response->getSession()->get('error'));
    }

    public function test_preserve_request_ref_in_notes_keeps_req_token_intact(): void
    {
        $controller = new ResellerBillingController();

        $merged = $this->invokePrivate($controller, 'preserveRequestRefInNotes', [
            'Kasbon Saldo Reseller via Admin. Ref: REQ-42',
            'Janji bayar tanggal 20',
        ]);
        $this->assertSame('Janji bayar tanggal 20 | Ref: REQ-42', $merged);

        // Already contains token -> no duplication
        $unchanged = $this->invokePrivate($controller, 'preserveRequestRefInNotes', [
            'Kasbon Saldo Reseller via Admin. Ref: REQ-42',
            'Catatan baru Ref: REQ-42',
        ]);
        $this->assertSame('Catatan baru Ref: REQ-42', $unchanged);
    }

    public function test_approve_and_cancel_reject_non_reseller_payment(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $payment = new Payment(['status' => 'pending', 'amount' => 150000]);
        $payment->setRelation('invoice', new Invoice(['is_reseller_balance' => false]));

        $controller = new ResellerBillingController();

        try {
            $controller->approve(Request::create('/reseller-settlements/1/approve', 'POST'), $payment);
            $this->fail('Expected 404 for non-reseller payment approve.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        try {
            $controller->cancel(Request::create('/reseller-settlements/1/cancel', 'POST'), $payment);
            $this->fail('Expected 404 for non-reseller payment cancel.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_reseller_billing_print_routes_are_registered_in_correct_order(): void
    {
        $printList = Route::getRoutes()->getByName('reseller-billing.print');
        $printReseller = Route::getRoutes()->getByName('reseller-billing.print-reseller');
        $printInvoice = Route::getRoutes()->getByName('reseller-billing.print-invoice');

        $this->assertNotNull($printList);
        $this->assertSame('reseller-billing/print', $printList->uri());
        $this->assertSame(ResellerBillingController::class . '@printList', $printList->getActionName());

        $this->assertNotNull($printReseller);
        $this->assertSame('reseller-billing/reseller/{reseller}/print', $printReseller->uri());
        $this->assertSame(ResellerBillingController::class . '@printReseller', $printReseller->getActionName());

        $this->assertNotNull($printInvoice);
        $this->assertSame('reseller-billing/{invoice}/print', $printInvoice->uri());
        $this->assertSame(ResellerBillingController::class . '@printInvoice', $printInvoice->getActionName());
    }

    public function test_print_invoice_blocks_non_reseller_invoice_with_404(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $regularInvoice = new Invoice(['is_reseller_balance' => false]);
        $controller = new ResellerBillingController();

        try {
            $controller->printInvoice(Request::create('/reseller-billing/1/print', 'GET'), $regularInvoice);
            $this->fail('Expected 404 for non-reseller invoice print.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }
}
