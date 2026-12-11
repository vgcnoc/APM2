<?php

namespace App\Console\Commands;

use App\Services\RadiusService;
use Illuminate\Console\Command;

class RepairFreeHotspots extends Command
{
    protected $signature = 'radius:repair-free-hotspots
        {--apply : Terapkan perbaikan ke database ONT, Voucher, dan VizBillRadius (default hanya dry-run)}
        {--only-conflicts : Hanya perbaiki yang bentrok dengan PPPoE tanpa membuat akun baru bagi yang kosong}
        {--randomize-sequential : Ubah akun otomatis berpola urut HSxxxx menjadi username & password acak unik berbeda}';

    protected $description = 'Audit, perbaiki bentrok PPPoE/Hotspot Gratis, buat kredensial acak unik untuk yang kosong, dan sinkronkan ke VizBillRadius';

    public function handle(RadiusService $radius): int
    {
        $dryRun = !$this->option('apply');
        $generateMissing = !$this->option('only-conflicts');
        $randomizeSequential = (bool) $this->option('randomize-sequential');

        $this->info($dryRun
            ? '=== DRY-RUN Audit Hotspot Gratis Pelanggan ONT (gunakan --apply untuk menerapkan) ==='
            : '=== Menerapkan Perbaikan & Sinkronisasi Hotspot Gratis Pelanggan ONT ===');

        $result = $radius->repairAndSyncFreeHotspots($generateMissing, $dryRun, null, $randomizeSequential);

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total ONT free_hotspot diperiksa', $result['checked']],
                ['Bentrok PPPoE == Hotspot diperbaiki', $result['repaired_conflicts']],
                ['Hotspot kosong dibuatkan akun acak unik', $result['generated_missing']],
                ['Akun urut HSxxxx diacak ulang (user & pass beda)', $result['randomized_sequential']],
                ['Akun aktif siap pakai (vcp_free)', $result['synced_active']],
                ['Akun nonaktif / isolir dibersihkan', $result['deactivated_inactive']],
                ['Dilewati (paket Hotspot Member)', $result['skipped_hotspot_package']],
                ['Error', $result['errors']],
            ]
        );

        if (!empty($result['samples'])) {
            $this->info('Contoh perubahan (maks 15):');
            $this->table(
                ['Kode', 'Pelanggan', 'Aksi', 'PPPoE', 'Hotspot Lama', 'Hotspot Baru'],
                array_map(fn ($s) => [
                    $s['customer_code'],
                    $s['name'],
                    $s['action'],
                    $s['pppoe_user'],
                    $s['old_hotspot'],
                    $s['new_hotspot'],
                ], $result['samples'])
            );
        }

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
