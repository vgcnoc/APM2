<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Services\PppSecretBackupService;
use Illuminate\Console\Command;
use Throwable;

class SyncPppLocalBackup extends Command
{
    protected $signature = 'routers:sync-local-backup {--router_id= : Sinkronkan hanya satu router tertentu}';

    protected $description = 'Sinkronkan mirror PPPoE Secret lokal (mode standby/failover) ke router MikroTik yang mengaktifkan backup lokal';

    public function handle(PppSecretBackupService $backupService): int
    {
        $query = Router::withoutGlobalScopes()->with('nas')->where('local_backup_enabled', true);
        if ($this->option('router_id')) {
            $query->where('id', (int) $this->option('router_id'));
        }

        $routers = $query->get();
        if ($routers->isEmpty()) {
            $this->info('Tidak ada router dengan Backup Secret Lokal aktif.');
            return self::SUCCESS;
        }

        foreach ($routers as $router) {
            try {
                $res = $backupService->syncRouter($router, null, false);
                $this->info("[Router #{$router->id} {$router->name}] {$res['message']}");
            } catch (Throwable $e) {
                $this->warn("[Router #{$router->id} {$router->name}] Gagal: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
