<?php

namespace App\Console\Commands;

use App\Services\AutoInvoiceWhatsAppService;
use Illuminate\Console\Command;

class SendScheduledInvoiceWhatsApp extends Command
{
    protected $signature = 'billing:send-auto-invoices
        {--company= : Jalankan khusus untuk ID perusahaan tertentu}
        {--limit= : Batasi jumlah pesan pada siklus ini}
        {--force : Abaikan batas jam kirim (tetap cek aktif/nonaktif & idempotensi)}
        {--no-sleep : Tanpa jeda antar pesan (khusus testing)}';

    protected $description = 'Kirim tagihan invoice otomatis via WhatsApp sesuai tanggal terbit yang diatur di Pengaturan Billing';

    public function handle(AutoInvoiceWhatsAppService $service): int
    {
        $companyOpt = $this->option('company');
        $companyId = (is_numeric($companyOpt) && (int) $companyOpt > 0) ? (int) $companyOpt : null;
        $limitOpt = $this->option('limit');
        $limit = (is_numeric($limitOpt) && (int) $limitOpt > 0) ? (int) $limitOpt : null;

        $res = $service->dispatchScheduledBatch(
            onlyCompanyId: $companyId,
            ignoreWindow: (bool) $this->option('force'),
            ignoreEnabledFlag: false,
            overrideLimit: $limit,
            sleepBetweenMessages: !(bool) $this->option('no-sleep')
        );

        // Jalankan juga catch-up notifikasi WA pelunasan pembayaran (bulk pay / WA sempat terputus)
        $paidRes = $service->dispatchPendingPaidReceipts(
            onlyCompanyId: $companyId,
            limitPerCompany: $limit ?? 8,
            sleepBetweenMessages: !(bool) $this->option('no-sleep')
        );

        if (!empty($res['skipped_gateway_offline']) && !empty($paidRes['skipped_gateway_offline'])) {
            $this->warn($res['skipped_reason'] ?? 'WA Gateway offline.');
            return self::SUCCESS;
        }

        if ($res['sent'] === 0 && $res['failed'] === 0 && $paidRes['sent'] === 0 && $paidRes['failed'] === 0 && !empty($res['skipped_reason'])) {
            $this->line($res['skipped_reason']);
            return self::SUCCESS;
        }

        $this->info("Auto-Invoice WA selesai: tagihan ({$res['sent']} terkirim, {$res['failed']} gagal) | pelunasan ({$paidRes['sent']} terkirim, {$paidRes['failed']} gagal).");
        return self::SUCCESS;
    }
}
