<?php

namespace Tests\Unit;

use App\Support\SnmpCounterRate;
use PHPUnit\Framework\TestCase;

class SnmpCounterRateTest extends TestCase
{
    private function sample(array $changes = []): array
    {
        return array_replace(['index' => 2, 'running' => true, 'at' => 100, 'uptime' => 100000, 'discontinuity' => '0', 'rx' => '1000000', 'tx' => '2000000'], $changes);
    }

    public function test_counter64_difference_preserves_small_deltas_above_float_precision(): void
    {
        $this->assertSame(10.0, SnmpCounterRate::delta('18446744073709551615', '18446744073709551605'));
        $this->assertSame(1000.0, SnmpCounterRate::delta('10000000000000000000', '9999999999999999000'));
        $this->assertSame(0.0, SnmpCounterRate::delta('000100', '100'));
    }

    public function test_first_sample_is_unavailable_not_synthetic_zero(): void
    {
        $this->assertNull(SnmpCounterRate::rates($this->sample(), null));
    }

    public function test_delta_is_converted_from_bytes_to_megabits_per_second(): void
    {
        $this->assertSame(['rx_mbps' => 8.0, 'tx_mbps' => 4.0], SnmpCounterRate::rates($this->sample(['at' => 110, 'rx' => '11000000', 'tx' => '7000000']), $this->sample()));
    }

    public function test_reboot_interface_change_discontinuity_wrap_and_stale_samples_are_rejected(): void
    {
        foreach ([['uptime' => 10], ['index' => 9], ['discontinuity' => '90'], ['rx' => '1'], ['tx' => '1'], ['running' => false], ['disabled' => true], ['at' => 101], ['at' => 190]] as $change) {
            $this->assertNull(SnmpCounterRate::rates($this->sample(array_replace(['at' => 110], $change)), $this->sample()), json_encode($change));
        }
    }

    public function test_malformed_counters_are_rejected(): void
    {
        foreach (['-2', '2.5', 'No Such Object', 'abc', '', '123456789012345678901'] as $value) $this->assertNull(SnmpCounterRate::delta($value, '0'));
    }
}
