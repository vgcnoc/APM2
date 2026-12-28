<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentGatewayController;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\PaymentGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentChannelSelectionTest extends TestCase
{
    private PaymentGatewayService $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array', 'cache.default' => 'array', 'radius.enabled' => false]);
        DB::purge('sqlite');
        Http::preventStrayRequests();
        Schema::create('companies', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->boolean('is_holding')->default(true); $t->softDeletes();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->string('key'); $t->text('value')->nullable();
        });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('package_id')->nullable();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('user_id')->nullable(); $t->integer('customer_id')->nullable();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('customer_id')->nullable(); $t->integer('reseller_id')->nullable();
            $t->string('invoice_number'); $t->integer('amount'); $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false); $t->string('payment_ref')->nullable();
            $t->text('payment_url')->nullable(); $t->string('payment_channel')->nullable();
            $t->text('payment_gateway_payload')->nullable(); $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('invoice_id'); $t->integer('amount'); $t->string('status');
        });
        DB::table('companies')->insert(['id' => 1, 'name' => 'Test company']);
        DB::table('invoices')->insert(['id' => 1, 'company_id' => 1, 'invoice_number' => 'CHANNEL-TEST', 'amount' => 123532]);
        Setting::clearCache();
        $this->gateway = new class extends PaymentGatewayService {
            public array $createdChannels = [];
            public function getConfig(?int $companyId = null): array
            {
                return ['provider' => 'duitku', 'environment' => 'sandbox', 'api_key' => '', 'merchant_id' => ''];
            }
            public function getAvailableChannels(?int $companyId = null, int $amount = 0): array
            {
                return array_map(fn ($code) => ['code' => $code, 'name' => $code],
                    ['QRIS', 'BCAVA', 'BRIVA', 'BNIVA', 'MANDIRIVA', 'PERMATAVA', 'CIMBVA', 'BSIVA', 'ALFAMART', 'INDOMARET']);
            }
            public function createPaymentTransaction(Invoice $invoice, string $channel = 'QRIS', ?string $returnUrl = null): array
            {
                $this->createdChannels[] = $channel;
                return parent::createPaymentTransaction($invoice, $channel, $returnUrl);
            }
        };
    }

    protected function tearDown(): void
    {
        Setting::clearCache();
        parent::tearDown();
    }

    private function page(bool $public = false): array
    {
        $controller = new class($this->gateway) extends PaymentGatewayController {
            public function show(Request $request, Invoice $invoice, bool $public)
            {
                return $this->renderPayPage($request, $invoice, $public);
            }
        };
        $request = Request::create('https://vizbill.viruzs.net/payment-gateway/pay/1');
        $request->headers->set('X-Inertia', 'true');
        $request->setLaravelSession(session()->driver());
        app()->instance('request', $request);
        return $controller->show($request, Invoice::findOrFail(1), $public)->toResponse($request)->getData(true)['props'];
    }

    public function test_every_sandbox_channel_survives_the_checkout_redirect_and_refresh(): void
    {
        foreach ($this->gateway->getAvailableChannels() as $channel) {
            $code = $channel['code'];
            $this->gateway->createPaymentTransaction(Invoice::findOrFail(1), $code);
            $props = $this->page();
            $this->assertSame($code, $props['invoice']['payment_channel']);
            $this->assertSame($code, $props['paymentData']['channel_code']);
            $this->assertSame($code === 'QRIS', !empty($props['paymentData']['qr_string']));
            $this->assertSame($code, end($this->gateway->createdChannels));
            $this->assertSame('unpaid', $props['invoice']['status']);
        }
        $this->assertSame(0, DB::table('payments')->count());
        Http::assertNothingSent();
    }

    public function test_public_signed_checkout_keeps_the_selected_bank(): void
    {
        $this->gateway->createPaymentTransaction(Invoice::findOrFail(1), 'BRIVA');
        $props = $this->page(true);
        $this->assertTrue($props['isPublicGuest']);
        $this->assertSame('BRIVA', $props['paymentData']['channel_code']);
        $this->assertSame('BRIVA', $props['invoice']['payment_channel']);
        $this->assertStringContainsString('/payment-gateway/public-pay/1', $props['paymentData']['checkout_url']);
    }

    public function test_legacy_simulator_payload_uses_the_invoice_channel(): void
    {
        $payload = $this->gateway->createPaymentTransaction(Invoice::findOrFail(1), 'ALFAMART');
        unset($payload['channel_code']);
        DB::table('invoices')->where('id', 1)->update(['payment_gateway_payload' => json_encode($payload)]);
        $props = $this->page();
        $this->assertSame('ALFAMART', $props['paymentData']['channel_code']);
        $this->assertNotEmpty($props['paymentData']['pay_code']);
        $this->assertEmpty($props['paymentData']['qr_string']);
    }

    public function test_expired_transaction_recreates_the_same_selected_channel(): void
    {
        $payload = $this->gateway->createPaymentTransaction(Invoice::findOrFail(1), 'BCAVA');
        $payload['expired_time'] = 1;
        DB::table('invoices')->where('id', 1)->update(['payment_gateway_payload' => json_encode($payload)]);
        $props = $this->page();
        $this->assertSame('BCAVA', $props['paymentData']['channel_code']);
        $this->assertGreaterThan(time(), $props['paymentData']['expired_time']);
    }

    public function test_unavailable_stored_channel_falls_back_to_an_available_one(): void
    {
        $this->gateway->createPaymentTransaction(Invoice::findOrFail(1), 'REMOVED');
        $props = $this->page();
        $this->assertSame('QRIS', $props['paymentData']['channel_code']);
    }

    public function test_valid_real_gateway_payload_is_preserved_without_recreating(): void
    {
        $payload = $this->gateway->createPaymentTransaction(Invoice::findOrFail(1), 'BNIVA');
        $payload['provider'] = 'duitku';
        DB::table('invoices')->where('id', 1)->update(['payment_gateway_payload' => json_encode($payload)]);
        $this->gateway->createdChannels = [];
        $props = $this->page();
        $this->assertSame([], $this->gateway->createdChannels);
        $this->assertSame('BNIVA', $props['paymentData']['channel_code']);
    }
}
