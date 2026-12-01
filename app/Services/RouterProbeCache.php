<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

class RouterProbeCache
{
    /** Share simultaneous reads; a recent prior result is preferable to another API login. */
    public function remember(string $key, int $seconds, callable $probe): array
    {
        $value = Cache::get($key);
        if (is_array($value)) return $value;

        try {
            $lock = Cache::lock('router-probe-lock:'.hash('sha256', $key), 20);
            $lock->block(3);
        } catch (Throwable $e) {
            $value = Cache::get($key) ?? Cache::get($key.':stale');
            return is_array($value) ? $value : $probe();
        }

        try {
            $value = Cache::get($key);
            if (is_array($value)) return $value;
            $value = $probe();
            Cache::put($key, $value, $seconds);
            Cache::put($key.':stale', $value, $seconds * 2);
            return $value;
        } finally {
            $lock->release();
        }
    }
}
