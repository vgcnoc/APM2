<?php

namespace App\Console\Commands;

use App\Http\Controllers\CustomerController;
use App\Models\Company;
use App\Models\Radius\Nas;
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
        $trafficService = app(RouterTrafficService::class);
        $customerController = app(CustomerController::class);

        try {
            $trafficService->getRealTraffic('all', null, true);
        } catch (Throwable $e) {
            $this->warn('Traffic warm failed: ' . $e->getMessage());
        }

        // Rekam history trafik (20 sampel grafik Dashboard Realtime) & live sessions untuk Holding dan setiap Mitra
        // menggunakan cache probe NAS yang baru dipanaskan (0 login MikroTik tambahan)
        try {
            $companyIds = Company::query()->orderBy('id')->pluck('id')->all();
            if (empty($companyIds)) {
                $companyIds = [1];
            }

            foreach ($companyIds as $companyId) {
                $cid = (int) $companyId;
                try {
                    app()->instance('forced_company_id', $cid);
                    if (Nas::forCurrentCompany()->exists()) {
                        $trafficService->getRealTraffic('all', null, false);
                    }
                    $customerController->warmLiveConnectionSessionsCache((string) $cid);
                } catch (Throwable $e) {
                    $this->warn("Company #{$cid} warm failed: " . $e->getMessage());
                } finally {
                    app()->forgetInstance('forced_company_id');
                }
            }
        } catch (Throwable $e) {
            $this->warn('Per-company cache warm failed: ' . $e->getMessage());
        }

        try {
            // Rekam bucket RRD MRTG multi-mitra setiap menit menggunakan cache probe NAS yang baru dipanaskan
            $mitraSnapshot = $trafficService->getMitraConnectionsSnapshot(false, null, true);
            // Evaluasi & kirim notifikasi otomatis WA / Telegram bila ada router DOWN / PULIH (non-blocking terhadap web UI)
            try {
                app(\App\Services\NocAlertService::class)->evaluateSnapshot($mitraSnapshot);
            } catch (Throwable $alertEx) {
                $this->warn('NOC alert dispatch warning: ' . $alertEx->getMessage());
            }
        } catch (Throwable $e) {
            $this->warn('Mitra MRTG RRD warm failed: ' . $e->getMessage());
        }

        try {
            $customerController->warmLiveConnectionSessionsCache('all');
        } catch (Throwable $e) {
            $this->warn('Live connections warm failed: ' . $e->getMessage());
        }

        $ms = round((microtime(true) - $t0) * 1000, 1);
        $this->info("Router probe cache warmed in {$ms}ms.");
        return self::SUCCESS;
    }
}
