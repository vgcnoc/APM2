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
            Cache::put($key.':stale', $value, max(180, $seconds * 4));
            return $value;
        } finally {
            $lock->release();
        }
    }

    /**
     * Stale-While-Revalidate: return stale cache immediately during HTTP requests
     * and schedule asynchronous cache refresh after FastCGI response flush.
     */
    public function rememberStaleWhileRevalidate(
        string $key,
        int $seconds,
        callable $probe,
        int $staleSeconds = 300,
        bool $force = false
    ): array {
        if ($force) {
            Cache::forget($key);
            return $this->remember($key, $seconds, $probe);
        }

        $value = Cache::get($key);
        if (is_array($value)) {
            return $value;
        }

        $stale = Cache::get($key . ':stale');
        if (is_array($stale) && !app()->runningInConsole()) {
            $pendingKey = $key . ':swr_pending';
            if (Cache::add($pendingKey, 1, 20)) {
                app()->terminating(function () use ($key, $seconds, $staleSeconds, $probe, $pendingKey) {
                    try {
                        $lock = Cache::lock('router-probe-lock:' . hash('sha256', $key), 20);
                        if ($lock->get()) {
                            try {
                                if (!is_array(Cache::get($key))) {
                                    $fresh = $probe();
                                    Cache::put($key, $fresh, $seconds);
                                    Cache::put($key . ':stale', $fresh, max($staleSeconds, $seconds * 4));
                                }
                            } finally {
                                $lock->release();
                            }
                        }
                    } catch (Throwable $e) {
                    } finally {
                        Cache::forget($pendingKey);
                    }
                });
            }

            return $stale;
        }

        return $this->remember($key, $seconds, $probe);
    }
}
