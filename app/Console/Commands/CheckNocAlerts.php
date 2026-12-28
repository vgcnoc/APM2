<?php

namespace App\Console\Commands;

use App\Services\NocAlertService;
use App\Services\RouterTrafficService;
use Illuminate\Console\Command;
use Throwable;

class CheckNocAlerts extends Command
{
    protected $signature = 'noc:check-alerts {--refresh : Paksa probe ulang router sebelum evaluasi alert}';

    protected $description = 'Evaluasi status router Pusat & Mitra dan kirim notifikasi otomatis WhatsApp / Telegram saat DOWN atau PULIH';

    public function handle(RouterTrafficService $trafficService, NocAlertService $alertService): int
    {
        try {
            $snapshot = $trafficService->getMitraConnectionsSnapshot(
                (bool) $this->option('refresh'),
                null,
                true
            );
            $summary = $alertService->evaluateSnapshot($snapshot);

            if ($summary['skipped_reason']) {
                $this->line("NOC alerts skipped ({$summary['skipped_reason']}).");
            } else {
                $this->info(sprintf(
                    'NOC alerts evaluated: checked=%d down=%d reminder=%d recovery=%d',
                    $summary['checked'],
                    $summary['alerts_sent'],
                    $summary['reminders_sent'],
                    $summary['recoveries_sent']
                ));
            }
        } catch (Throwable $e) {
            $this->error('NOC alert evaluation failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
