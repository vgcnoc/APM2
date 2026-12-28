<?php

namespace App\Console\Commands;

use App\Models\Radius\RadAcct;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CloseStaleRadiusSessions extends Command
{
    protected $signature = 'radius:close-stale-sessions {--minutes=15 : Ambang batas menit tanpa Interim-Update}';

    protected $description = 'Tutup otomatis sesi RADIUS hantu (stale/zombie) yang tidak lagi menerima Interim-Update';

    public function handle(): int
    {
        $minutes = max(5, (int) $this->option('minutes'));

        try {
            $closed = RadAcct::closeStaleSessions($minutes);
            if ($closed > 0) {
                Cache::forget('live_connection_sessions_v1');
                Log::info("[radius:close-stale-sessions] Menutup {$closed} sesi RADIUS stale (> {$minutes} menit tanpa update).");
            }
            $this->info("Selesai: {$closed} sesi RADIUS stale (> {$minutes} menit) ditutup.");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::warning('[radius:close-stale-sessions] Gagal menutup sesi stale: ' . $e->getMessage());
            $this->error('Gagal menutup sesi stale: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
