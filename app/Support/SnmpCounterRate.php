<?php

namespace App\Support;

final class SnmpCounterRate
{
    /** Subtract decimal Counter64 strings before converting the small delta to float. */
    public static function delta(string $current, string $previous): ?float
    {
        if (!preg_match('/^[0-9]{1,20}$/D', $current) || !preg_match('/^[0-9]{1,20}$/D', $previous)) return null;
        $current = ltrim($current, '0') ?: '0';
        $previous = ltrim($previous, '0') ?: '0';
        if (strlen($current) < strlen($previous) || (strlen($current) === strlen($previous) && strcmp($current, $previous) < 0)) return null;
        $previous = str_pad($previous, strlen($current), '0', STR_PAD_LEFT);
        $result = ''; $borrow = 0;
        for ($i = strlen($current) - 1; $i >= 0; $i--) {
            $digit = (int) $current[$i] - (int) $previous[$i] - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $result = (string) ($digit < 0 ? $digit + 10 : $digit).$result;
        }
        return (float) $result;
    }

    public static function rates(array $current, ?array $previous, float $maxGap = 40): ?array
    {
        if (!$previous || empty($current['running']) || empty($previous['running']) || !empty($current['disabled']) || !empty($previous['disabled'])) return null;
        $gap = (float) ($current['at'] ?? 0) - (float) ($previous['at'] ?? 0);
        if ($gap < 3 || $gap > $maxGap) return null;
        if (($current['uptime'] ?? 0) < ($previous['uptime'] ?? 0)) return null;
        if (($current['discontinuity'] ?? null) !== ($previous['discontinuity'] ?? null)) return null;
        if (($current['index'] ?? null) !== ($previous['index'] ?? null)) return null;
        $rx = self::delta((string) ($current['rx'] ?? ''), (string) ($previous['rx'] ?? ''));
        $tx = self::delta((string) ($current['tx'] ?? ''), (string) ($previous['tx'] ?? ''));
        if ($rx === null || $tx === null) return null;
        return ['rx_mbps' => round($rx * 8 / $gap / 1000000, 4), 'tx_mbps' => round($tx * 8 / $gap / 1000000, 4)];
    }
}
