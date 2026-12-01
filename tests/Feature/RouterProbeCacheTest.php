<?php

namespace Tests\Feature;

use App\Services\RouterProbeCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RouterProbeCacheTest extends TestCase
{
    public function test_reuses_the_sample_and_refreshes_after_expiration(): void
    {
        config(['cache.default' => 'array']); Cache::clear();
        $cache = app(RouterProbeCache::class); $reads = 0;
        $probe = function () use (&$reads) { return ['reads' => ++$reads]; };
        $this->assertSame(['reads'=>1], $cache->remember('router-test', 30, $probe));
        $this->assertSame(['reads'=>1], $cache->remember('router-test', 30, $probe));
        Cache::forget('router-test');
        $this->assertSame(['reads'=>2], $cache->remember('router-test', 30, $probe));
    }

    public function test_uses_recent_result_when_another_request_holds_the_lock(): void
    {
        config(['cache.default' => 'array']); Cache::clear();
        $key = 'router-test-busy'; Cache::put($key.':stale', ['state'=>'previous'], 60);
        $lock = Cache::lock('router-probe-lock:'.hash('sha256', $key), 20);
        $this->assertTrue($lock->get());
        try {
            $result = app(RouterProbeCache::class)->remember($key, 30, fn () => ['state'=>'new']);
            $this->assertSame(['state'=>'previous'], $result);
        } finally { $lock->release(); }
    }
}
