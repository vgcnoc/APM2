<?php

namespace App\Console\Commands;

use App\Http\Controllers\CustomerController;
use App\Services\RouterTrafficService;
use Illuminate\Console\Command;
use Throwable;

class WarmRouterCache extends Command
{
    protected $signature = 'routers:warm-cache';

    protected $description = 'Warm MikroTik traffic and live connection caches in parallel so web pages stay instant';

    public function handle(): int
    {
        $t0 = microtime(true);
        try {
            app(RouterTrafficService::class)->getRealTraffic('all', null, true);
        } catch (Throwable $e) {
            $this->warn('Traffic warm failed: ' . $e->getMessage());
        }

        try {
            // Rekam bucket RRD MRTG multi-mitra setiap menit menggunakan cache probe NAS yang baru dipanaskan
            app(RouterTrafficService::class)->getMitraConnectionsSnapshot(false);
        } catch (Throwable $e) {
            $this->warn('Mitra MRTG RRD warm failed: ' . $e->getMessage());
        }

        try {
            app(CustomerController::class)->warmLiveConnectionSessionsCache();
        } catch (Throwable $e) {
            $this->warn('Live connections warm failed: ' . $e->getMessage());
        }

        $ms = round((microtime(true) - $t0) * 1000, 1);
        $this->info("Router probe cache warmed in {$ms}ms.");
        return self::SUCCESS;
    }
}
