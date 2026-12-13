<?php

namespace Tests\Unit;

use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ResellerVoucherSalesAccessTest extends TestCase
{
    public function test_permissions_are_registered_in_permission_registry(): void
    {
        $allNames = PermissionRegistry::allNames();

        $this->assertContains('menu_reseller_voucher_sales', $allNames);
        $this->assertContains('reseller_voucher_sales_export', $allNames);

        $resellerGroup = collect(PermissionRegistry::get())
            ->firstWhere('group', 'Mitra & Reseller Hotspot');

        $this->assertNotNull($resellerGroup);
        $groupPermNames = collect($resellerGroup['permissions'])->pluck('name')->all();
        $this->assertContains('menu_reseller_voucher_sales', $groupPermNames);
        $this->assertContains('reseller_voucher_sales_export', $groupPermNames);
    }

    public function test_reseller_voucher_sales_routes_are_protected_by_permission_middleware(): void
    {
        $indexRoute = Route::getRoutes()->getByName('reseller-voucher-sales.index');
        $detailRoute = Route::getRoutes()->getByName('reseller-voucher-sales.detail');

        $this->assertNotNull($indexRoute);
        $this->assertNotNull($detailRoute);
        $this->assertContains('permission:menu_reseller_voucher_sales', $indexRoute->gatherMiddleware());
        $this->assertContains('permission:menu_reseller_voucher_sales', $detailRoute->gatherMiddleware());
    }
}
