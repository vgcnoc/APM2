<?php

namespace Tests\Unit;

use App\Http\Controllers\DashboardController;
use PHPUnit\Framework\TestCase;

class DashboardRealtimeSummaryTest extends TestCase
{
    public function test_summary_preserves_widget_values_and_omits_full_connection_lists(): void
    {
        $stats = [
            'real_online' => 8,
            'capacity_devices' => [['name' => 'router']],
            'expired_vouchers' => [['id' => 7]],
            'unpaid_customers' => [['id' => 2]],
            'isolir_customers' => [['id' => 3]],
            'connection_feed' => [['id' => 1]],
            'pppoe' => ['items' => [['id' => 9]]],
            'hotspot' => ['items' => [['id' => 10]]],
        ];

        $summary = DashboardController::realtimeWidgetSummary($stats);

        $this->assertSame(8, $summary['real_online']);
        $this->assertSame($stats['capacity_devices'], $summary['capacity_devices']);
        $this->assertSame($stats['expired_vouchers'], $summary['expired_vouchers']);
        $this->assertSame($stats['unpaid_customers'], $summary['unpaid_customers']);
        $this->assertSame($stats['isolir_customers'], $summary['isolir_customers']);
        $this->assertArrayNotHasKey('connection_feed', $summary);
        $this->assertArrayNotHasKey('pppoe', $summary);
        $this->assertArrayNotHasKey('hotspot', $summary);
    }
}
