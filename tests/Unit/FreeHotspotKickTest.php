<?php

namespace Tests\Unit;

use App\Http\Controllers\VoucherController;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\User;
use App\Models\Voucher;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FreeHotspotKickTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_free_customer_hotspot_disconnect_route_is_registered(): void
    {
        $route = Route::getRoutes()->getByName('vouchers.free.customer.disconnect');
        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertSame('vouchers/free/customer/{customer}/disconnect', $route->uri());
        $this->assertSame(
            VoucherController::class . '@disconnectCustomerFreeHotspot',
            $route->getActionName()
        );
    }

    public function test_disconnect_customer_free_hotspot_blocks_unauthorized_user(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('isAdmin')->andReturn(false);
        $user->shouldReceive('can')->andReturn(false);
        $this->be($user);

        $customer = new Customer(['name' => 'LINA MARYANA']);
        $controller = new VoucherController();

        $this->expectException(HttpException::class);
        $controller->disconnectCustomerFreeHotspot(Request::create('/vouchers/free/customer/1/disconnect', 'POST'), $customer);
    }

    public function test_disconnect_customer_free_hotspot_refuses_pppoe_conflict(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $customer = new Customer(['name' => 'CONFLICT USER', 'customer_code' => 'CUS-999']);
        $ont = new Ont([
            'free_hotspot' => true,
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'SAMEUSER',
            'hotspot_user' => 'sameuser',
        ]);
        $customer->setRelation('ont', $ont);
        $customer->setRelation('package', new InternetPackage(['name' => 'PPPOE 10M', 'access_mode' => 'pppoe']));

        $radius = Mockery::mock(RadiusService::class)->makePartial();
        $radius->shouldNotReceive('forceDisconnectUsernames');
        $this->app->instance(RadiusService::class, $radius);

        $controller = new VoucherController();
        $response = $controller->disconnectCustomerFreeHotspot(
            Request::create('/vouchers/free/customer/1/disconnect', 'POST'),
            $customer
        );

        $this->assertStringContainsString('bentrok dengan akun PPPoE', (string) $response->getSession()->get('error'));
    }

    public function test_disconnect_customer_free_hotspot_calls_force_disconnect_without_ppp_and_clears_cookies(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $customer = new Customer(['name' => 'LINA MARYANA', 'customer_code' => 'CUS-001814']);
        $customer->id = 1814;
        $ont = new Ont([
            'free_hotspot' => true,
            'access_mode' => 'PPPOE',
            'pppoe_user' => 'VGC1814@vnet.id',
            'hotspot_user' => 'LIN456',
        ]);
        $customer->setRelation('ont', $ont);
        $customer->setRelation('package', new InternetPackage(['name' => 'SPESIAL PROMO UP TO 6M', 'access_mode' => 'pppoe']));

        $radius = Mockery::mock(RadiusService::class)->makePartial();
        $radius->shouldReceive('forceDisconnectUsernames')
            ->once()
            ->with($customer, ['LIN456'], true, false, 'Admin-Reset')
            ->andReturn([
                'kicked' => 1,
                'coa_kicked' => 1,
                'api_kicked' => 0,
                'cookies_removed' => 1,
                'radacct_closed' => 1,
            ]);
        $this->app->instance(RadiusService::class, $radius);

        $controller = new VoucherController();
        $response = $controller->disconnectCustomerFreeHotspot(
            Request::create('/vouchers/free/customer/1814/disconnect', 'POST'),
            $customer
        );

        $msg = (string) $response->getSession()->get('success');
        $this->assertStringContainsString('LIN456', $msg);
        $this->assertStringContainsString('LINA MARYANA', $msg);
        $this->assertStringContainsString('1 cookie hotspot dibersihkan', $msg);
    }

    public function test_disconnect_customer_free_hotspot_reports_offline_when_no_active_session(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $customer = new Customer(['name' => 'Riski', 'customer_code' => 'CUS-001900']);
        $customer->id = 957;
        $ont = new Ont([
            'free_hotspot' => true,
            'access_mode' => 'PPPOE',
            'pppoe_user' => '@VIR578',
            'hotspot_user' => 'R1SK1',
        ]);
        $customer->setRelation('ont', $ont);
        $customer->setRelation('package', new InternetPackage(['name' => 'REGULER', 'access_mode' => 'pppoe']));

        $radius = Mockery::mock(RadiusService::class)->makePartial();
        $radius->shouldReceive('forceDisconnectUsernames')
            ->once()
            ->with($customer, ['R1SK1'], true, false, 'Admin-Reset')
            ->andReturn([
                'kicked' => 0,
                'coa_kicked' => 0,
                'api_kicked' => 0,
                'cookies_removed' => 0,
                'radacct_closed' => 0,
            ]);
        $this->app->instance(RadiusService::class, $radius);

        $controller = new VoucherController();
        $response = $controller->disconnectCustomerFreeHotspot(
            Request::create('/vouchers/free/customer/957/disconnect', 'POST'),
            $customer
        );

        $this->assertStringContainsString('sudah Offline', (string) $response->getSession()->get('error'));
    }

    public function test_disconnect_free_voucher_uses_force_disconnect_without_ppp(): void
    {
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->shouldReceive('isAdmin')->andReturn(true);
        $this->be($admin);

        $voucher = new Voucher(['code' => 'FREE-ABC123', 'username' => 'FREE-ABC123']);
        $voucher->id = 42;
        $voucher->setRelation('customer', null);

        $radius = Mockery::mock(RadiusService::class)->makePartial();
        $radius->shouldReceive('forceDisconnectUsernames')
            ->once()
            ->with(null, ['FREE-ABC123'], true, false, 'Admin-Reset')
            ->andReturn([
                'kicked' => 1,
                'coa_kicked' => 0,
                'api_kicked' => 1,
                'cookies_removed' => 1,
                'radacct_closed' => 1,
            ]);
        $this->app->instance(RadiusService::class, $radius);

        $controller = new VoucherController();
        $response = $controller->disconnectFreeSession($voucher);

        $this->assertStringContainsString('FREE-ABC123', (string) $response->getSession()->get('success'));
        $this->assertStringContainsString('1 cookie hotspot dibersihkan', (string) $response->getSession()->get('success'));
    }
}
