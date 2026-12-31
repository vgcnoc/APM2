<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaCampaign;
use App\Models\WaLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AutoInvoiceWhatsAppService
{
    public const MAX_ATTEMPTS = 3;
    protected static array $terminatingPaidQueue = [];
    protected static bool $terminatingRegistered = false;

    public function __construct(
        protected WhatsAppGatewayService $waService
    ) {}

    /**
     * Template pesan konfirmasi pelunasan pembayaran yang profesional, ramah, & berikon.
     */
    public static function defaultPaidTemplate(): string
    {
        return "✅ *KONFIRMASI PEMBAYARAN LUNAS*\n"
            . "🏢 *{perusahaan}*\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "{Halo|Hai|Selamat {salam}} Bapak/Ibu *{nama}* 😊🙏\n\n"
            . "🎉 Terima kasih! Pembayaran tagihan internet Anda telah kami terima dan dinyatakan *LUNAS*.\n\n"
            . "🧾 *BUKTI PEMBAYARAN / KWITANSI DIGITAL:*\n"
            . "• 🆔 ID Pelanggan  : `{id_pelanggan}`\n"
            . "• 📄 No. Invoice   : `{nomor_invoice}`\n"
            . "• 📅 Periode       : *{periode}*\n"
            . "• 📦 Paket Layanan : *{paket}*\n"
            . "• 💰 Total Dibayar : *{nominal_bayar}*\n"
            . "• 💳 Metode Bayar  : *{metode_bayar}*\n"
            . "• 🕒 Waktu Lunas   : {waktu_bayar}\n"
            . "• ✨ Status        : *LUNAS ✅*\n\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "📄 *Cetak / Unduh Kwitansi & Cek Layanan:*\n"
            . "🌐 {link_portal}\n\n"
            . "📞 Butuh bantuan teknis atau layanan? Hubungi CS kami di *{no_konfirmasi}*\n"
            . "💬 {link_konfirmasi_wa}\n\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "Terima kasih telah membayar tepat waktu dan mempercayakan koneksi internet Anda kepada kami 💙✨\n"
            . "Semoga koneksi selalu lancar untuk seluruh keluarga!\n\n"
            . "Salam hangat,\n"
            . "*{perusahaan}*";
    }

    /**
     * Daftarkan pengiriman notifikasi pelunasan setelah respons HTTP selesai dikirim ke browser (0ms blocking).
     */
    public static function queuePaidReceiptAfterResponse(int $invoiceId): void
    {
        if ($invoiceId <= 0 || app()->runningUnitTests()) {
            return;
        }
        if (!in_array($invoiceId, self::$terminatingPaidQueue, true)) {
            self::$terminatingPaidQueue[] = $invoiceId;
        }
        if (!self::$terminatingRegistered) {
            self::$terminatingRegistered = true;
            app()->terminating(function () {
                $ids = array_values(array_unique(self::$terminatingPaidQueue));
                self::$terminatingPaidQueue = [];
                self::$terminatingRegistered = false;

                // Kirim instan maksimal 3 invoice per HTTP request (klik tunggal = instan 1-2 detik;
                // jika bulk pay >3, sisanya otomatis diambil scheduler tiap menit dengan jeda anti-banned).
                $instantIds = array_slice($ids, 0, 3);
                try {
                    $service = app(self::class);
                    foreach ($instantIds as $id) {
                        $service->sendPaidReceiptForInvoice($id, false);
                    }
                } catch (\Throwable $e) {
                    Log::warning('[AutoPaidWA] terminating dispatch warning: ' . $e->getMessage());
                }
            });
        }
    }

    /**
     * Template pesan tagihan otomatis resmi dengan spintax anti-banned & variabel pintar.
     */
    public static function defaultTemplate(): string
    {
        return "🌐 *TAGIHAN LAYANAN INTERNET*\n"
            . "🏢 *{perusahaan}*\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "{Halo|Hai|Selamat {salam}} Bapak/Ibu *{nama}* 👋\n\n"
            . "📄 Tagihan internet Anda untuk periode *{periode}* telah terbit. Berikut rincian lengkapnya:\n\n"
            . "📋 *RINCIAN TAGIHAN:*\n"
            . "• 🆔 ID Pelanggan : `{id_pelanggan}`\n"
            . "• 🧾 No. Invoice  : `{nomor_invoice}`\n"
            . "• 📦 Paket        : *{paket}*\n"
            . "• 📅 Tgl Terbit   : {tanggal_terbit}\n"
            . "• ⏰ Jatuh Tempo  : *{jatuh_tempo}*\n"
            . "• 💰 Total Tagihan: *{tagihan}*\n\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "🔐 *AKUN LOGIN PORTAL PELANGGAN:*\n"
            . "• 🌐 Link Portal : {link_portal}\n"
            . "• 👤 Username    : `{user_login}`\n"
            . "• 🔑 Password    : `{pass_login}`\n"
            . "_(Pilih portal *Pelanggan* untuk cek riwayat tagihan, bayar otomatis QRIS/VA, & lapor gangguan)_\n\n"
            . "⚡ *BAYAR CEPAT OTOMATIS LUNAS (QRIS / VA / MINIMARKET):*\n"
            . "👉 {link_bayar}\n\n"
            . "🏦 *TRANSFER MANUAL REKENING RESMI:*\n"
            . "{rekening_bank}\n\n"
            . "📲 *KONFIRMASI PEMBAYARAN TRANSFER:*\n"
            . "Setelah transfer manual, mohon kirim *bukti transfer* ke nomor WhatsApp Admin/CS berikut:\n"
            . "📞 *{no_konfirmasi}*\n"
            . "💬 Klik langsung: {link_konfirmasi_wa}\n\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "🙏 Mohon lakukan pembayaran sebelum *{jatuh_tempo}* agar koneksi internet Anda tetap lancar dan terhindar dari isolir otomatis.\n\n"
            . "Terima kasih atas kepercayaan Anda 💙\n"
            . "*{perusahaan}*";
    }

    /**
     * Baca konfigurasi Auto-Invoice WhatsApp untuk perusahaan tertentu,
     * sekaligus sinkronisasi live dengan pengaturan tanggal terbit di Pengaturan Billing.
     */
    public function getConfig(?int $companyId = null): array
    {
        $cid = ($companyId && $companyId > 0) ? $companyId : 1;

        $billingCycle = (string) Setting::forCompany($cid, 'billing_cycle', 'anniversary');
        $billingType = (string) Setting::forCompany($cid, 'billing_type', 'prabayar');
        $issueDay = max(1, min(28, (int) Setting::forCompany($cid, 'invoice_issue_date', '1')));
        $isoSettings = app(BillingIsolationSchedule::class)->settings($cid);

        $enabledRaw = Setting::forCompany($cid, 'wa_auto_invoice_enabled', '0');
        $enabled = in_array(strtolower(trim((string) $enabledRaw)), ['1', 'true', 'yes', 'on'], true);

        $sendStart = $this->normalizeTime((string) Setting::forCompany($cid, 'wa_auto_invoice_send_start', '08:00'), '08:00');
        $sendEnd = $this->normalizeTime((string) Setting::forCompany($cid, 'wa_auto_invoice_send_end', '20:00'), '20:00');
        if ($sendEnd <= $sendStart) {
            $sendEnd = '20:00';
            if ($sendStart >= $sendEnd) {
                $sendStart = '08:00';
            }
        }

        $perMinute = max(1, min(15, (int) Setting::forCompany($cid, 'wa_auto_invoice_per_minute', '5')));
        $catchupDays = max(0, min(3, (int) Setting::forCompany($cid, 'wa_auto_invoice_catchup_days', '0')));
        $includeProrataRaw = Setting::forCompany($cid, 'wa_auto_invoice_include_prorata', '1');
        $includeProrata = !in_array(strtolower(trim((string) $includeProrataRaw)), ['0', 'false', 'no', 'off'], true);

        $areaIdRaw = Setting::forCompany($cid, 'wa_auto_invoice_area_id', '');
        $areaId = (is_numeric($areaIdRaw) && (int) $areaIdRaw > 0) ? (int) $areaIdRaw : null;

        $autoCreatePortalRaw = Setting::forCompany($cid, 'wa_auto_invoice_auto_create_portal', '1');
        $autoCreatePortal = !in_array(strtolower(trim((string) $autoCreatePortalRaw)), ['0', 'false', 'no', 'off'], true);

        $brand = \App\Support\CompanyDomain::companyBrandProfile($cid);
        $confirmPhoneDefault = trim((string) ($brand['phone'] ?: Setting::forCompany($cid, 'company_phone', Setting::get('company_phone', ''))));
        $confirmPhone = trim((string) Setting::forCompany($cid, 'wa_auto_invoice_confirm_phone', ''));
        if ($confirmPhone === '') {
            $confirmPhone = $confirmPhoneDefault;
        }

        $template = trim((string) Setting::forCompany($cid, 'wa_auto_invoice_template', ''));
        if ($template === '') {
            $template = self::defaultTemplate();
        }

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = now()->timezone($tz);
        $nextIssueDate = $this->computeNextIssueDate($billingCycle, $issueDay, $now);

        $dueSummary = (($isoSettings['mode'] ?? 'due_days') === 'fixed_date')
            ? 'Tanggal ' . (int) ($isoSettings['fixed_date'] ?? 20) . ' setiap bulan'
            : ((int) ($isoSettings['due_days'] ?? 7)) . ' hari setelah terbit';

        $scheduleLabel = $billingCycle === 'calendar'
            ? "Serentak setiap tanggal {$issueDay} (Siklus Kalender)"
            : 'Mengikuti tanggal aktivasi masing-masing pelanggan (Siklus Anniversary)';

        return [
            'company_id' => $cid,
            'enabled' => $enabled,
            'send_start' => $sendStart,
            'send_end' => $sendEnd,
            'per_minute' => $perMinute,
            'catchup_days' => $catchupDays,
            'include_prorata' => $includeProrata,
            'area_id' => $areaId,
            'auto_create_portal' => $autoCreatePortal,
            'confirm_phone' => $confirmPhone,
            'confirm_phone_default' => $confirmPhoneDefault,
            'bank_accounts_text' => $this->formatCompanyBanksText($cid),
            'template' => $template,
            'default_template' => self::defaultTemplate(),
            'billing_sync' => [
                'billing_cycle' => $billingCycle,
                'billing_type' => $billingType,
                'invoice_issue_date' => $issueDay,
                'due_summary' => $dueSummary,
                'schedule_label' => $scheduleLabel,
                'next_issue_date_formatted' => $nextIssueDate->translatedFormat('d M Y'),
                'is_calendar_issue_today' => $billingCycle === 'calendar' && $now->day === min($issueDay, $now->daysInMonth),
                'within_send_window' => $this->isWithinSendWindow($now, $sendStart, $sendEnd),
                'current_time_wib' => $now->format('H:i') . ' WIB',
            ],
        ];
    }

    /**
     * Simpan konfigurasi Auto-Invoice WhatsApp untuk perusahaan aktif.
     */
    public function saveConfigForActiveCompany(array $data): array
    {
        $sendStart = $this->normalizeTime((string) ($data['send_start'] ?? '08:00'), '08:00');
        $sendEnd = $this->normalizeTime((string) ($data['send_end'] ?? '20:00'), '20:00');
        $perMinute = max(1, min(15, (int) ($data['per_minute'] ?? 5)));
        $catchupDays = max(0, min(3, (int) ($data['catchup_days'] ?? 0)));
        $template = trim((string) ($data['template'] ?? ''));
        if ($template === '') {
            $template = self::defaultTemplate();
        }

        Setting::setForActiveCompany('wa_auto_invoice_enabled', !empty($data['enabled']) ? '1' : '0');
        Setting::setForActiveCompany('wa_auto_invoice_send_start', $sendStart);
        Setting::setForActiveCompany('wa_auto_invoice_send_end', $sendEnd);
        Setting::setForActiveCompany('wa_auto_invoice_per_minute', (string) $perMinute);
        Setting::setForActiveCompany('wa_auto_invoice_catchup_days', (string) $catchupDays);
        Setting::setForActiveCompany('wa_auto_invoice_include_prorata', !empty($data['include_prorata']) ? '1' : '0');
        Setting::setForActiveCompany('wa_auto_invoice_area_id', !empty($data['area_id']) ? (string) (int) $data['area_id'] : '');
        Setting::setForActiveCompany('wa_auto_invoice_auto_create_portal', !isset($data['auto_create_portal']) || !empty($data['auto_create_portal']) ? '1' : '0');
        Setting::setForActiveCompany('wa_auto_invoice_confirm_phone', trim((string) ($data['confirm_phone'] ?? '')));
        Setting::setForActiveCompany('wa_auto_invoice_template', $template);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        return $this->getConfig($activeCompanyId);
    }

    /**
     * Ringkasan antrean & log pengiriman otomatis hari ini (atau jendela catch-up) untuk UI.
     */
    public function getQueueSummary(?int $companyId = null, ?Carbon $now = null): array
    {
        $cid = ($companyId && $companyId > 0) ? $companyId : 1;
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);
        $config = $this->getConfig($cid);

        if (!Schema::hasColumn('invoices', 'wa_invoice_sent_at')) {
            return [
                'window_start' => $now->toDateString(),
                'window_end' => $now->toDateString(),
                'total_issued' => 0,
                'sent_count' => 0,
                'pending_count' => 0,
                'failed_count' => 0,
                'no_phone_count' => 0,
                'recent_logs' => [],
                'migration_pending' => true,
            ];
        }

        [$startDate, $endDate] = $this->resolveIssueWindow($now, $config['catchup_days']);

        $baseIssued = $this->baseWindowInvoicesQuery($cid, $startDate, $endDate, $config);
        $totalIssued = (clone $baseIssued)->count();
        $sentCount = (clone $baseIssued)->whereNotNull('invoices.wa_invoice_sent_at')->count();

        $pendingQuery = $this->eligiblePendingInvoicesQuery($cid, $startDate, $endDate, $config);
        $pendingCount = (clone $pendingQuery)->count();

        $failedCount = (clone $baseIssued)
            ->whereIn('invoices.status', ['unpaid', 'partial', 'overdue'])
            ->whereNull('invoices.wa_invoice_sent_at')
            ->where('invoices.wa_invoice_attempts', '>=', self::MAX_ATTEMPTS)
            ->count();

        $noPhoneCount = (clone $baseIssued)
            ->whereIn('invoices.status', ['unpaid', 'partial', 'overdue'])
            ->whereNull('invoices.wa_invoice_sent_at')
            ->whereHas('customer', function ($cq) {
                $cq->withoutGlobalScopes()->where(function ($sub) {
                    $sub->whereNull('phone')->orWhere('phone', '');
                });
            })
            ->count();

        $recentLogs = Invoice::withoutGlobalScopes()
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name', 'customer_code', 'phone')])
            ->where('company_id', $cid)
            ->where('is_reseller_balance', false)
            ->where(function ($q) {
                $q->whereNotNull('wa_invoice_sent_at')
                  ->orWhere('wa_invoice_attempts', '>', 0);
            })
            ->orderByRaw('COALESCE(wa_invoice_sent_at, updated_at) DESC')
            ->limit(15)
            ->get([
                'id', 'customer_id', 'invoice_number', 'amount', 'issued_date', 'due_date',
                'status', 'wa_invoice_sent_at', 'wa_invoice_attempts', 'wa_invoice_last_error', 'updated_at',
            ])
            ->map(fn ($inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number ?: ('INV-' . $inv->id),
                'customer_name' => $inv->customer?->name ?? 'Pelanggan',
                'customer_code' => $inv->customer?->customer_code ?? '-',
                'phone' => $inv->customer?->phone ?? '-',
                'amount' => (int) $inv->amount,
                'issued_date' => $inv->issued_date ? Carbon::parse($inv->issued_date)->format('d M Y') : '-',
                'status' => $inv->wa_invoice_sent_at
                    ? 'sent'
                    : ($inv->wa_invoice_attempts >= self::MAX_ATTEMPTS ? 'failed' : 'retrying'),
                'attempts' => (int) $inv->wa_invoice_attempts,
                'last_error' => $inv->wa_invoice_last_error,
                'time_formatted' => ($inv->wa_invoice_sent_at ?: $inv->updated_at)
                    ? Carbon::parse($inv->wa_invoice_sent_at ?: $inv->updated_at)->timezone($tz)->format('d M Y, H:i') . ' WIB'
                    : '-',
            ])
            ->values()
            ->all();

        return [
            'window_start' => $startDate,
            'window_end' => $endDate,
            'total_issued' => $totalIssued,
            'sent_count' => $sentCount,
            'pending_count' => $pendingCount,
            'failed_count' => $failedCount,
            'no_phone_count' => $noPhoneCount,
            'recent_logs' => $recentLogs,
            'migration_pending' => false,
        ];
    }

    /**
     * Reset percobaan invoice gagal di jendela terbit aktif agar dicoba kirim ulang.
     */
    public function resetFailedForCompany(int $companyId, ?Carbon $now = null): int
    {
        if (!Schema::hasColumn('invoices', 'wa_invoice_sent_at')) {
            return 0;
        }

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);
        $config = $this->getConfig($companyId);
        [$startDate, $endDate] = $this->resolveIssueWindow($now, $config['catchup_days']);

        return $this->baseWindowInvoicesQuery($companyId, $startDate, $endDate, $config)
            ->whereIn('invoices.status', ['unpaid', 'partial', 'overdue'])
            ->whereNull('invoices.wa_invoice_sent_at')
            ->where('invoices.wa_invoice_attempts', '>', 0)
            ->update([
                'wa_invoice_attempts' => 0,
                'wa_invoice_last_error' => null,
            ]);
    }

    /**
     * Jalankan pengiriman otomatis untuk semua perusahaan aktif (dipanggil scheduler setiap menit)
     * atau untuk 1 perusahaan spesifik (dipanggil manual trigger dari UI).
     */
    public function dispatchScheduledBatch(
        ?int $onlyCompanyId = null,
        bool $ignoreWindow = false,
        bool $ignoreEnabledFlag = false,
        ?int $overrideLimit = null,
        bool $sleepBetweenMessages = true,
        ?Carbon $now = null
    ): array {
        $result = [
            'checked_companies' => 0,
            'sent' => 0,
            'failed' => 0,
            'skipped_gateway_offline' => false,
            'skipped_reason' => null,
            'details' => [],
        ];

        if (!Schema::hasColumn('invoices', 'wa_invoice_sent_at')) {
            $result['skipped_reason'] = 'Kolom tracking wa_invoice_sent_at belum dimigrasi.';
            return $result;
        }

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);

        $companyIds = $onlyCompanyId
            ? [$onlyCompanyId]
            : $this->resolveActiveCompanyIds();

        // Filter perusahaan yang benar-benar memenuhi syarat sebelum menyentuh WA Gateway
        $eligibleCompanies = [];
        foreach ($companyIds as $cid) {
            $cfg = $this->getConfig($cid);
            if (!$ignoreEnabledFlag && !$cfg['enabled']) {
                continue;
            }
            if (!$ignoreWindow && !$this->isWithinSendWindow($now, $cfg['send_start'], $cfg['send_end'])) {
                continue;
            }
            [$startDate, $endDate] = $this->resolveIssueWindow($now, $cfg['catchup_days']);
            $hasPending = $this->eligiblePendingInvoicesQuery($cid, $startDate, $endDate, $cfg)->exists();
            if ($hasPending) {
                $eligibleCompanies[] = ['company_id' => $cid, 'config' => $cfg, 'start' => $startDate, 'end' => $endDate];
            }
        }

        $result['checked_companies'] = count($companyIds);
        if (empty($eligibleCompanies)) {
            $result['skipped_reason'] = 'Tidak ada antrean invoice terbit yang menunggu kirim pada jam ini.';
            return $result;
        }

        // Cek WA Gateway online sekali sebelum kirim agar tidak membakar attempts saat WA terputus
        $gwStatus = $this->waService->getStatus();
        $isConnected = ($gwStatus['status'] ?? '') === 'connected' || !empty($gwStatus['connected']);
        if (!$isConnected) {
            $result['skipped_gateway_offline'] = true;
            $result['skipped_reason'] = 'WhatsApp Gateway belum terhubung (' . ($gwStatus['status'] ?? 'offline') . '). Antrean tetap aman dan akan otomatis terkirim saat WA kembali online.';
            Log::warning('[AutoInvoiceWA] ' . $result['skipped_reason']);
            return $result;
        }

        $delayMin = max(2, min(15, (int) Setting::get('wa_anti_ban_delay_min', 5)));
        $delayMax = max($delayMin, min(20, (int) Setting::get('wa_anti_ban_delay_max', 10)));
        $sentSoFarInRun = 0;

        foreach ($eligibleCompanies as $item) {
            $cid = $item['company_id'];
            $cfg = $item['config'];
            $limit = $overrideLimit !== null ? max(1, min(20, $overrideLimit)) : $cfg['per_minute'];

            $invoices = $this->eligiblePendingInvoicesQuery($cid, $item['start'], $item['end'], $cfg)
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['package:id,name', 'areaRef:id,name', 'user:id,email,password,role']),
                    'payments' => fn ($q) => $q->where('status', 'verified'),
                ])
                ->orderBy('invoices.issued_date')
                ->orderBy('invoices.id')
                ->limit($limit)
                ->get();

            if ($invoices->isEmpty()) {
                continue;
            }

            $campaign = $this->resolveDailyCampaign($cid, $now, $cfg['template']);

            foreach ($invoices as $invoice) {
                $lock = Cache::lock("wa_auto_invoice_send_{$invoice->id}", 90);
                if (!$lock->get()) {
                    continue;
                }

                try {
                    // Re-verify atomic di DB: jangan pernah kirim jika baru saja lunas atau sudah terkirim proses lain
                    $freshInv = Invoice::withoutGlobalScopes()
                        ->where('id', $invoice->id)
                        ->whereNull('wa_invoice_sent_at')
                        ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                        ->first();
                    if (!$freshInv) {
                        continue;
                    }

                    $customer = $invoice->customer;
                    $phone = $this->extractPrimaryPhone($customer?->phone);
                    if (!$customer || $phone === '') {
                        Invoice::withoutGlobalScopes()->where('id', $invoice->id)->update([
                            'wa_invoice_attempts' => self::MAX_ATTEMPTS,
                            'wa_invoice_last_error' => 'Nomor WhatsApp pelanggan kosong atau tidak valid.',
                        ]);
                        $result['failed']++;
                        continue;
                    }

                    // Jeda acak anti-banned antar pesan (mulai dari pesan ke-2)
                    if ($sleepBetweenMessages && $sentSoFarInRun > 0) {
                        sleep(random_int($delayMin, $delayMax));
                    }

                    $recipientPayload = $this->buildRecipientData($invoice, $customer, $cid, $cfg, true);
                    $messageText = WhatsAppGatewayService::renderMessage($cfg['template'], $recipientPayload);
                    $sendRes = $this->waService->sendMessage($phone, $messageText);
                    $sentSoFarInRun++;

                    if (!empty($sendRes['success'])) {
                        Invoice::withoutGlobalScopes()->where('id', $invoice->id)->update([
                            'wa_invoice_sent_at' => now(),
                            'wa_invoice_attempts' => (int) $freshInv->wa_invoice_attempts + 1,
                            'wa_invoice_last_error' => null,
                        ]);

                        $this->recordWaLog($campaign, $cid, $customer, $phone, $messageText, 'sent', null);
                        $result['sent']++;
                        $result['details'][] = [
                            'invoice_id' => $invoice->id,
                            'invoice_number' => $invoice->invoice_number,
                            'customer' => $customer->name,
                            'phone' => $phone,
                            'status' => 'sent',
                        ];
                    } else {
                        $errMsg = mb_substr((string) ($sendRes['message'] ?? 'Gagal kirim via WhatsApp Gateway'), 0, 240);
                        $isGatewayDownError = str_contains(strtolower($errMsg), 'belum aktif')
                            || str_contains(strtolower($errMsg), 'koneksi ke gateway gagal')
                            || str_contains(strtolower($errMsg), 'not connected')
                            || str_contains(strtolower($errMsg), 'disconnected');

                        if ($isGatewayDownError) {
                            // Jangan bakar attempts jika gateway mendadak putus; stop batch agar retry bersih di menit berikutnya
                            $result['skipped_gateway_offline'] = true;
                            $result['skipped_reason'] = 'WA Gateway terputus saat pengiriman: ' . $errMsg;
                            Log::warning('[AutoInvoiceWA] ' . $result['skipped_reason']);
                            break 2;
                        }

                        Invoice::withoutGlobalScopes()->where('id', $invoice->id)->update([
                            'wa_invoice_attempts' => (int) $freshInv->wa_invoice_attempts + 1,
                            'wa_invoice_last_error' => $errMsg,
                        ]);

                        $this->recordWaLog($campaign, $cid, $customer, $phone, $messageText, 'failed', $errMsg);
                        $result['failed']++;
                        $result['details'][] = [
                            'invoice_id' => $invoice->id,
                            'invoice_number' => $invoice->invoice_number,
                            'customer' => $customer->name,
                            'phone' => $phone,
                            'status' => 'failed',
                            'error' => $errMsg,
                        ];
                    }
                } finally {
                    $lock->release();
                }
            }
        }

        return $result;
    }

    /**
     * Render contoh pesan tagihan menggunakan data pelanggan/invoice nyata (atau sampel) untuk pratinjau / test send.
     */
    public function buildSampleRecipient(?int $companyId = null): array
    {
        $cid = ($companyId && $companyId > 0) ? $companyId : 1;
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = now()->timezone($tz);

        $cfg = $this->getConfig($cid);
        $sampleInv = Invoice::withoutGlobalScopes()
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->with(['package:id,name', 'areaRef:id,name', 'user:id,email,password,role'])])
            ->where('company_id', $cid)
            ->where('is_reseller_balance', false)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->latest('id')
            ->first();

        if ($sampleInv && $sampleInv->customer) {
            return $this->buildRecipientData($sampleInv, $sampleInv->customer, $cid, $cfg, false);
        }

        return [
            'company_id' => $cid,
            'id' => 1,
            'customer_id' => 'CUS-001234',
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'package_name' => 'INTERNET HEBAT 20 MBPS',
            'area_name' => 'BC 1',
            'address' => 'Kp. Cilandak RT 01/02',
            'unpaid_amount' => 166500,
            'total_unpaid_amount' => 166500,
            'invoice_id' => null,
            'invoice_number' => 'INV-' . $now->format('Ym') . '-0001',
            'period_label' => $this->formatIndonesianPeriod($now->month, $now->year),
            'issued_date' => $now->translatedFormat('d M Y'),
            'due_date' => $now->copy()->day(min(15, $now->daysInMonth))->translatedFormat('d M Y'),
            'portal_username' => 'cus001234@pelanggan.viruzs.net',
            'portal_password' => 'vz482916',
            'confirm_phone' => $cfg['confirm_phone'] ?: '0858 4637 6400',
            'bank_accounts_text' => $cfg['bank_accounts_text'],
        ];
    }

    protected function buildRecipientData(Invoice $invoice, Customer $customer, int $companyId, ?array $cfg = null, bool $allowProvisionPortal = false): array
    {
        $cfg = $cfg ?? $this->getConfig($companyId);
        $remaining = $invoice->remaining > 0 ? $invoice->remaining : (int) $invoice->amount;
        $totalUnpaid = (int) Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('is_reseller_balance', false)
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->sum('amount');

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $issuedFormatted = $invoice->issued_date
            ? Carbon::parse($invoice->issued_date)->timezone($tz)->translatedFormat('d M Y')
            : now()->timezone($tz)->translatedFormat('d M Y');
        $dueFormatted = $invoice->due_date
            ? Carbon::parse($invoice->due_date)->timezone($tz)->translatedFormat('d M Y')
            : '-';

        $portalCreds = $this->resolveCustomerPortalCredentials(
            $customer,
            $companyId,
            $allowProvisionPortal && !empty($cfg['auto_create_portal'])
        );

        return [
            'type' => 'customer',
            'company_id' => $companyId,
            'id' => $customer->id,
            'customer_id' => $customer->customer_code ?: (string) $customer->id,
            'name' => $customer->name ?: 'Pelanggan',
            'phone' => $this->extractPrimaryPhone($customer->phone),
            'package_name' => $customer->package?->name ?? 'Paket Internet',
            'area_name' => $customer->areaRef?->name ?? ($customer->area ?: 'Pusat'),
            'address' => $customer->address ?: '-',
            'unpaid_amount' => $remaining,
            'total_unpaid_amount' => max($remaining, $totalUnpaid),
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number ?: ('INV-' . $invoice->id),
            'period_label' => $this->formatIndonesianPeriod((int) $invoice->period_month, (int) $invoice->period_year),
            'issued_date' => $issuedFormatted,
            'due_date' => $dueFormatted,
            'portal_username' => $portalCreds['username'],
            'portal_password' => $portalCreds['password'],
            'confirm_phone' => $cfg['confirm_phone'] ?? '',
            'bank_accounts_text' => $cfg['bank_accounts_text'] ?? $this->formatCompanyBanksText($companyId),
        ];
    }

    /**
     * Resolusi kredensial login Portal Pelanggan (email/username & password).
     * Jika pelanggan belum memiliki akun dan $allowCreate = true, sistem otomatis membuatkan
     * akun customer aman dengan password awal unik terenkripsi (tanpa pernah menimpa akun staf).
     */
    public function resolveCustomerPortalCredentials(Customer $customer, int $companyId, bool $allowCreate = false): array
    {
        $customer->loadMissing(['user']);
        $user = $customer->user;

        // Jika belum tertaut user_id, coba cocokkan email valid non-staf yang belum dipakai pelanggan lain
        if (!$user && $allowCreate && Schema::hasTable('users')) {
            $user = $this->autoProvisionPortalAccount($customer, $companyId);
        }

        if (!$user) {
            $previewEmail = $this->generatePortalLoginEmail($customer, $companyId, false);
            return [
                'username' => $previewEmail,
                'password' => $allowCreate ? 'Hubungi CS untuk aktivasi akun' : '(Otomatis dibuat saat kirim)',
            ];
        }

        $resolvedPassword = null;

        // 1. Cek password awal terenkripsi (jika kolom tersedia & masih cocok dengan hash user)
        if (!empty($customer->portal_initial_password)) {
            try {
                $decrypted = Crypt::decryptString((string) $customer->portal_initial_password);
                if ($decrypted !== '' && Hash::check($decrypted, (string) $user->password)) {
                    $resolvedPassword = $decrypted;
                }
            } catch (\Throwable $e) {}
        }

        // 2. Kompatibilitas akun lama yang dibuat dengan password standar 12345678
        if ($resolvedPassword === null && !empty($user->password) && Hash::check('12345678', (string) $user->password)) {
            $resolvedPassword = '12345678';
        }

        // 3. Jika pelanggan sudah mengganti password pribadinya sendiri
        if ($resolvedPassword === null) {
            $resolvedPassword = 'Sesuai password pribadi Anda (hubungi CS jika lupa)';
        }

        return [
            'username' => (string) $user->email,
            'password' => $resolvedPassword,
        ];
    }

    protected function autoProvisionPortalAccount(Customer $customer, int $companyId): ?User
    {
        try {
            $email = $this->generatePortalLoginEmail($customer, $companyId, true);
            $plainPassword = 'vz' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

            $user = DB::transaction(function () use ($customer, $companyId, $email, $plainPassword) {
                $createdUser = User::create([
                    'company_id' => $companyId,
                    'name' => mb_substr(trim((string) $customer->name) ?: ('Pelanggan #' . $customer->id), 0, 255),
                    'email' => $email,
                    'phone' => method_exists(User::class, 'sanitizePhone') ? User::sanitizePhone($customer->phone) : $customer->phone,
                    'password' => bcrypt($plainPassword),
                    'role' => 'customer',
                    'is_active' => true,
                ]);

                if (Schema::hasTable('roles') && method_exists($createdUser, 'assignRole')) {
                    try {
                        $role = Role::firstOrCreate([
                            'name' => 'customer',
                            'company_id' => $companyId,
                            'guard_name' => 'web',
                        ]);
                        $createdUser->assignRole($role);
                    } catch (\Throwable $e) {}
                }

                $updateCustomer = ['user_id' => $createdUser->id];
                if (empty($customer->email)) {
                    $updateCustomer['email'] = $email;
                }
                if (Schema::hasColumn('customers', 'portal_initial_password')) {
                    $updateCustomer['portal_initial_password'] = Crypt::encryptString($plainPassword);
                }

                Customer::withoutGlobalScopes()->where('id', $customer->id)->update($updateCustomer);
                $customer->user_id = $createdUser->id;
                if (isset($updateCustomer['portal_initial_password'])) {
                    $customer->portal_initial_password = $updateCustomer['portal_initial_password'];
                }
                $customer->setRelation('user', $createdUser);

                return $createdUser;
            });

            return $user;
        } catch (\Throwable $e) {
            Log::warning("[AutoInvoiceWA] Gagal auto-provision akun portal untuk customer #{$customer->id}: " . $e->getMessage());
            return null;
        }
    }

    protected function generatePortalLoginEmail(Customer $customer, int $companyId, bool $checkUniqueness = true): string
    {
        $existingEmail = mb_strtolower(trim((string) ($customer->email ?? '')));
        if ($existingEmail !== '' && filter_var($existingEmail, FILTER_VALIDATE_EMAIL)) {
            if (!$checkUniqueness || !User::whereRaw('LOWER(TRIM(email)) = ?', [$existingEmail])->exists()) {
                return $existingEmail;
            }
        }

        $codeSlug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($customer->customer_code ?: ('p' . $customer->id))));
        if ($codeSlug === '') {
            $codeSlug = 'p' . $customer->id;
        }

        $domain = 'pelanggan.viruzs.net';
        if ($companyId > 1) {
            $comp = Company::findSafe($companyId);
            $compSlug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($comp?->code ?: $comp?->brand_name ?: ('mitra' . $companyId))));
            if ($compSlug !== '') {
                $domain = "pelanggan.{$compSlug}.viruzs.net";
            }
        }

        $candidate = "{$codeSlug}@{$domain}";
        if (!$checkUniqueness || !User::whereRaw('LOWER(TRIM(email)) = ?', [$candidate])->exists()) {
            return $candidate;
        }

        $suffix = 2;
        while (User::whereRaw('LOWER(TRIM(email)) = ?', ["{$codeSlug}{$suffix}@{$domain}"])->exists()) {
            $suffix++;
        }

        return "{$codeSlug}{$suffix}@{$domain}";
    }

    public function formatCompanyBanksText(int $companyId): string
    {
        $company = Company::findSafe($companyId);
        $banks = $company ? $company->getEffectivePaymentBanks() : [];
        if (empty($banks)) {
            $decoded = json_decode((string) Setting::get('payment_banks', '[]'), true);
            $banks = is_array($decoded) ? $decoded : [];
        }

        $lines = [];
        foreach ($banks as $b) {
            if (!is_array($b)) {
                continue;
            }
            $bankName = trim((string) ($b['bank_name'] ?? 'Transfer Bank'));
            $accNo = trim((string) ($b['account_number'] ?? ''));
            $accName = trim((string) ($b['account_name'] ?? ''));
            if ($accNo === '') {
                continue;
            }
            $line = "• 💳 *{$bankName}*: `{$accNo}`";
            if ($accName !== '') {
                $line .= " (a/n {$accName})";
            }
            $lines[] = $line;
        }

        if (empty($lines)) {
            return '• 💳 Pembayaran tersedia otomatis melalui link bayar QRIS / Virtual Account di atas.';
        }

        return implode("\n", $lines);
    }

    protected function baseWindowInvoicesQuery(int $companyId, string $startDate, string $endDate, array $config): Builder
    {
        $q = Invoice::withoutGlobalScopes()
            ->where('invoices.company_id', $companyId)
            ->where('invoices.is_reseller_balance', false)
            ->where('invoices.status', '!=', 'cancelled')
            ->where(function ($numQuery) {
                $numQuery->whereNull('invoices.invoice_number')
                    ->orWhere('invoices.invoice_number', 'not like', 'INV-MIG-%');
            })
            ->whereDate('invoices.issued_date', '>=', $startDate)
            ->whereDate('invoices.issued_date', '<=', $endDate);

        if (empty($config['include_prorata'])) {
            $q->where(function ($pq) {
                $pq->whereNull('invoices.is_prorata')->orWhere('invoices.is_prorata', false);
            });
        }

        if (!empty($config['area_id'])) {
            $areaId = (int) $config['area_id'];
            $q->whereHas('customer', fn ($cq) => $cq->withoutGlobalScopes()->where('area_id', $areaId));
        }

        return $q;
    }

    protected function eligiblePendingInvoicesQuery(int $companyId, string $startDate, string $endDate, array $config): Builder
    {
        return $this->baseWindowInvoicesQuery($companyId, $startDate, $endDate, $config)
            ->whereIn('invoices.status', ['unpaid', 'partial', 'overdue'])
            ->whereNull('invoices.wa_invoice_sent_at')
            ->where('invoices.wa_invoice_attempts', '<', self::MAX_ATTEMPTS)
            ->whereHas('customer', function ($cq) {
                $cq->withoutGlobalScopes()
                    ->whereNotIn('status', Customer::TERMINATED_STATUSES)
                    ->where(function ($s) {
                        $s->whereNull('service_status')
                          ->orWhereNotIn('service_status', ['gratis', 'free_home', 'berhenti']);
                    })
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '');
            });
    }

    protected function resolveDailyCampaign(int $companyId, Carbon $now, string $template): ?WaCampaign
    {
        try {
            if (!Schema::hasTable('wa_campaigns')) {
                return null;
            }
            $title = 'Auto Tagihan Invoice — ' . $now->translatedFormat('d M Y');
            $campaign = WaCampaign::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('target_type', 'auto_invoice')
                ->where('title', $title)
                ->first();

            if (!$campaign) {
                $campaign = WaCampaign::withoutGlobalScopes()->create([
                    'company_id' => $companyId,
                    'title' => $title,
                    'target_type' => 'auto_invoice',
                    'message' => $template,
                    'total_recipients' => 0,
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'delay_seconds' => (int) Setting::get('wa_anti_ban_delay_min', 5),
                    'status' => 'completed',
                ]);
            }

            return $campaign;
        } catch (\Throwable $e) {
            Log::warning('[AutoInvoiceWA] resolveDailyCampaign warning: ' . $e->getMessage());
            return null;
        }
    }

    protected function recordWaLog(?WaCampaign $campaign, int $companyId, Customer $customer, string $phone, string $message, string $status, ?string $error): void
    {
        try {
            if (!$campaign || !Schema::hasTable('wa_logs')) {
                return;
            }
            WaLog::create([
                'company_id' => $companyId,
                'wa_campaign_id' => $campaign->id,
                'recipient_name' => $customer->name ?: 'Pelanggan',
                'recipient_phone' => $phone,
                'recipient_type' => 'customer',
                'recipient_id' => $customer->id,
                'message_sent' => $message,
                'status' => $status,
                'error_message' => $error,
                'sent_at' => $status === 'sent' ? now() : null,
            ]);

            $campaign->increment('total_recipients');
            if ($status === 'sent') {
                $campaign->increment('sent_count');
            } else {
                $campaign->increment('failed_count');
            }
        } catch (\Throwable $e) {
            Log::warning('[AutoInvoiceWA] recordWaLog warning: ' . $e->getMessage());
        }
    }

    protected function resolveActiveCompanyIds(): array
    {
        try {
            if (Schema::hasTable('companies')) {
                $ids = Company::query()
                    ->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', 'active');
                    })
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id > 0)
                    ->values()
                    ->all();
                if (!empty($ids)) {
                    return $ids;
                }
            }
        } catch (\Throwable $e) {}

        return [1];
    }

    protected function resolveIssueWindow(Carbon $now, int $catchupDays): array
    {
        $endDate = $now->toDateString();
        $startDate = $catchupDays > 0
            ? $now->copy()->subDays($catchupDays)->toDateString()
            : $endDate;

        return [$startDate, $endDate];
    }

    public function isWithinSendWindow(Carbon $now, string $startHm, string $endHm): bool
    {
        $cur = $now->format('H:i');
        return $cur >= $startHm && $cur <= $endHm;
    }

    protected function normalizeTime(string $val, string $fallback): string
    {
        $val = trim($val);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $val, $m)) {
            return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
        }
        return $fallback;
    }

    protected function computeNextIssueDate(string $cycle, int $issueDay, Carbon $now): Carbon
    {
        if ($cycle !== 'calendar') {
            return $now->copy();
        }
        $thisMonthTarget = min($issueDay, $now->daysInMonth);
        if ($now->day <= $thisMonthTarget) {
            return $now->copy()->day($thisMonthTarget);
        }
        $nextMonth = $now->copy()->addMonthNoOverflow();
        return $nextMonth->day(min($issueDay, $nextMonth->daysInMonth));
    }

    protected function extractPrimaryPhone(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }
        // Jika ada multi nomor dipisah "/" atau "," atau ";", ambil nomor pertama yang valid
        $parts = preg_split('/[\/,;|\n]+/', $raw) ?: [$raw];
        foreach ($parts as $part) {
            $digits = preg_replace('/[^0-9]/', '', $part);
            if (strlen($digits) >= 9 && strlen($digits) <= 15) {
                if (str_starts_with($digits, '0')) {
                    return '62' . substr($digits, 1);
                }
                if (str_starts_with($digits, '8')) {
                    return '62' . $digits;
                }
                return $digits;
            }
        }
        return '';
    }

    protected function formatIndonesianPeriod(int $month, int $year): string
    {
        $names = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        if ($month >= 1 && $month <= 12 && $year > 2000) {
        return $names[$month] . ' ' . $year;
        }
        return now()->timezone(config('billing.timezone', 'Asia/Jakarta'))->translatedFormat('F Y');
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // AUTO-NOTIFIKASI WHATSAPP PELUNASAN PEMBAYARAN (KWITANSI DIGITAL)
    // ═══════════════════════════════════════════════════════════════════════════

    public function getPaidConfig(?int $companyId = null): array
    {
        $cid = ($companyId && $companyId > 0) ? $companyId : 1;
        $enabledRaw = Setting::forCompany($cid, 'wa_auto_paid_enabled', '0');
        $enabled = in_array(strtolower(trim((string) $enabledRaw)), ['1', 'true', 'yes', 'on'], true);
        $enabledSince = trim((string) Setting::forCompany($cid, 'wa_auto_paid_enabled_since', ''));
        $template = trim((string) Setting::forCompany($cid, 'wa_auto_paid_template', ''));
        if ($template === '') {
            $template = self::defaultPaidTemplate();
        }
        $brand = \App\Support\CompanyDomain::companyBrandProfile($cid);
        $confirmDefault = trim((string) ($brand['phone'] ?: Setting::forCompany($cid, 'company_phone', Setting::get('company_phone', ''))));
        $confirmPhone = trim((string) Setting::forCompany($cid, 'wa_auto_invoice_confirm_phone', ''));
        if ($confirmPhone === '') {
            $confirmPhone = $confirmDefault;
        }

        return [
            'company_id' => $cid,
            'enabled' => $enabled,
            'enabled_since' => $enabledSince !== '' ? $enabledSince : null,
            'confirm_phone' => $confirmPhone,
            'template' => $template,
            'default_template' => self::defaultPaidTemplate(),
        ];
    }

    public function savePaidConfigForActiveCompany(array $data): array
    {
        $enabled = !empty($data['enabled']);
        $template = trim((string) ($data['template'] ?? ''));
        if ($template === '') {
            $template = self::defaultPaidTemplate();
        }

        $activeCompanyId = Role::resolveActiveCompanyId();
        $prevEnabled = $this->getPaidConfig($activeCompanyId)['enabled'];

        Setting::setForActiveCompany('wa_auto_paid_enabled', $enabled ? '1' : '0');
        Setting::setForActiveCompany('wa_auto_paid_template', $template);

        // Catat timestamp mulai aktif saat transisi OFF -> ON agar invoice lunas lama tidak pernah terkirim ulang
        if ($enabled && (!$prevEnabled || empty(Setting::forCompany($activeCompanyId, 'wa_auto_paid_enabled_since', '')))) {
            Setting::setForActiveCompany('wa_auto_paid_enabled_since', now()->format('Y-m-d H:i:s'));
        }

        if (array_key_exists('confirm_phone', $data) && trim((string) $data['confirm_phone']) !== '') {
            Setting::setForActiveCompany('wa_auto_invoice_confirm_phone', trim((string) $data['confirm_phone']));
        }

        return $this->getPaidConfig($activeCompanyId);
    }

    public function getPaidQueueSummary(?int $companyId = null, ?Carbon $now = null): array
    {
        $cid = ($companyId && $companyId > 0) ? $companyId : 1;
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);

        if (!Schema::hasColumn('invoices', 'wa_paid_notified_at')) {
            return [
                'sent_today' => 0,
                'pending_count' => 0,
                'failed_count' => 0,
                'recent_logs' => [],
                'migration_pending' => true,
            ];
        }

        $cutoff = $this->resolvePaidLookbackCutoff($cid, $now);

        $sentToday = Invoice::withoutGlobalScopes()
            ->where('company_id', $cid)
            ->where('is_reseller_balance', false)
            ->whereDate('wa_paid_notified_at', $now->toDateString())
            ->count();

        $pendingCount = $this->eligiblePendingPaidQuery($cid, $cutoff)->count();

        $failedCount = Invoice::withoutGlobalScopes()
            ->where('company_id', $cid)
            ->where('is_reseller_balance', false)
            ->where('status', 'paid')
            ->whereNull('wa_paid_notified_at')
            ->where('wa_paid_attempts', '>=', self::MAX_ATTEMPTS)
            ->where('updated_at', '>=', $cutoff)
            ->count();

        $recentLogs = Invoice::withoutGlobalScopes()
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name', 'customer_code', 'phone'),
                'payments' => fn ($q) => $q->where('status', 'verified')->latest('id'),
            ])
            ->where('company_id', $cid)
            ->where('is_reseller_balance', false)
            ->where(function ($q) {
                $q->whereNotNull('wa_paid_notified_at')
                  ->orWhere('wa_paid_attempts', '>', 0);
            })
            ->orderByRaw('COALESCE(wa_paid_notified_at, updated_at) DESC')
            ->limit(15)
            ->get([
                'id', 'customer_id', 'invoice_number', 'amount', 'period_month', 'period_year',
                'wa_paid_notified_at', 'wa_paid_attempts', 'wa_paid_last_error', 'updated_at',
            ])
            ->map(function ($inv) use ($tz) {
                $latestPay = $inv->payments?->first();
                return [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number ?: ('INV-' . $inv->id),
                    'customer_name' => $inv->customer?->name ?? 'Pelanggan',
                    'phone' => $inv->customer?->phone ?? '-',
                    'amount' => (int) ($inv->total_paid > 0 ? $inv->total_paid : $inv->amount),
                    'method' => $this->formatPaymentMethodLabel($latestPay),
                    'status' => $inv->wa_paid_notified_at
                        ? 'sent'
                        : ($inv->wa_paid_attempts >= self::MAX_ATTEMPTS ? 'failed' : 'retrying'),
                    'attempts' => (int) $inv->wa_paid_attempts,
                    'last_error' => $inv->wa_paid_last_error,
                    'time_formatted' => ($inv->wa_paid_notified_at ?: $inv->updated_at)
                        ? Carbon::parse($inv->wa_paid_notified_at ?: $inv->updated_at)->timezone($tz)->format('d M Y, H:i') . ' WIB'
                        : '-',
                ];
            })
            ->values()
            ->all();

        return [
            'sent_today' => $sentToday,
            'pending_count' => $pendingCount,
            'failed_count' => $failedCount,
            'recent_logs' => $recentLogs,
            'migration_pending' => false,
        ];
    }

    /**
     * Kirim notifikasi pelunasan WhatsApp untuk 1 invoice yang sudah LUNAS (100% idempoten).
     */
    public function sendPaidReceiptForInvoice(int $invoiceId, bool $ignoreEnabled = false): array
    {
        if (!Schema::hasColumn('invoices', 'wa_paid_notified_at')) {
            return ['success' => false, 'skipped' => true, 'reason' => 'migration_pending'];
        }

        $lock = Cache::lock("wa_paid_receipt_send_{$invoiceId}", 90);
        if (!$lock->get()) {
            return ['success' => false, 'skipped' => true, 'reason' => 'locked'];
        }

        try {
            $invoice = Invoice::withoutGlobalScopes()
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['package:id,name', 'areaRef:id,name']),
                    'payments' => fn ($q) => $q->where('status', 'verified')->latest('id'),
                ])
                ->where('id', $invoiceId)
                ->where('status', 'paid')
                ->where('is_reseller_balance', false)
                ->whereNull('wa_paid_notified_at')
                ->where('wa_paid_attempts', '<', self::MAX_ATTEMPTS)
                ->first();

            if (!$invoice) {
                return ['success' => false, 'skipped' => true, 'reason' => 'not_eligible_or_already_sent'];
            }

            if (str_starts_with((string) ($invoice->invoice_number ?? ''), 'INV-MIG-')) {
                return ['success' => false, 'skipped' => true, 'reason' => 'migration_invoice'];
            }

            $cid = (int) ($invoice->company_id ?: 1);
            $paidCfg = $this->getPaidConfig($cid);
            if (!$ignoreEnabled && !$paidCfg['enabled']) {
                return ['success' => false, 'skipped' => true, 'reason' => 'disabled'];
            }

            $customer = $invoice->customer;
            if (!$customer || in_array(strtolower((string) $customer->status), Customer::TERMINATED_STATUSES, true)) {
                return ['success' => false, 'skipped' => true, 'reason' => 'customer_inactive'];
            }

            $phone = $this->extractPrimaryPhone($customer->phone);
            if ($phone === '') {
                Invoice::withoutGlobalScopes()->where('id', $invoice->id)->update([
                    'wa_paid_attempts' => self::MAX_ATTEMPTS,
                    'wa_paid_last_error' => 'Nomor WhatsApp pelanggan kosong atau tidak valid.',
                ]);
                return ['success' => false, 'skipped' => false, 'reason' => 'no_phone'];
            }

            $gwStatus = $this->waService->getStatus();
            $isConnected = ($gwStatus['status'] ?? '') === 'connected' || !empty($gwStatus['connected']);
            if (!$isConnected) {
                return ['success' => false, 'skipped' => true, 'gateway_offline' => true, 'reason' => 'gateway_offline'];
            }

            $payload = $this->buildPaidReceiptPayload($invoice, $customer, $cid, $paidCfg);
            $templateToRender = $paidCfg['template'];
            if (!empty($payload['discount_amount']) && !str_contains($templateToRender, '{diskon}')) {
                $reasonSuffix = !empty($payload['discount_reason']) ? " ({$payload['discount_reason']})" : '';
                $discountLine = "• 🏷️ Diskon        : *-{diskon}*{$reasonSuffix}\n";
                if (str_contains($templateToRender, '{nominal_bayar}')) {
                    $templateToRender = preg_replace('/(^[^\n]*\{nominal_bayar\}[^\n]*\n?)/m', $discountLine . '$1', $templateToRender, 1);
                } else {
                    $templateToRender .= "\n" . trim($discountLine);
                }
            }
            $messageText = WhatsAppGatewayService::renderMessage($templateToRender, $payload);
            $sendRes = $this->waService->sendMessage($phone, $messageText);

            $campaign = $this->resolveDailyPaidCampaign($cid, now()->timezone(config('billing.timezone', 'Asia/Jakarta')), $paidCfg['template']);

            if (!empty($sendRes['success'])) {
                Invoice::withoutGlobalScopes()->where('id', $invoice->id)->update([
                    'wa_paid_notified_at' => now(),
                    'wa_paid_attempts' => (int) $invoice->wa_paid_attempts + 1,
                    'wa_paid_last_error' => null,
                ]);
                $this->recordWaLog($campaign, $cid, $customer, $phone, $messageText, 'sent', null);
                return ['success' => true, 'phone' => $phone, 'invoice_number' => $invoice->invoice_number];
            }

            $errMsg = mb_substr((string) ($sendRes['message'] ?? 'Gagal kirim notifikasi pelunasan via WA Gateway'), 0, 240);
            $isGatewayDown = str_contains(strtolower($errMsg), 'belum aktif')
                || str_contains(strtolower($errMsg), 'koneksi ke gateway gagal')
                || str_contains(strtolower($errMsg), 'not connected')
                || str_contains(strtolower($errMsg), 'disconnected');

            if ($isGatewayDown) {
                return ['success' => false, 'skipped' => true, 'gateway_offline' => true, 'reason' => $errMsg];
            }

            Invoice::withoutGlobalScopes()->where('id', $invoice->id)->update([
                'wa_paid_attempts' => (int) $invoice->wa_paid_attempts + 1,
                'wa_paid_last_error' => $errMsg,
            ]);
            $this->recordWaLog($campaign, $cid, $customer, $phone, $messageText, 'failed', $errMsg);

            return ['success' => false, 'skipped' => false, 'error' => $errMsg];
        } finally {
            $lock->release();
        }
    }

    /**
     * Scheduler catch-up tiap menit: kirim notifikasi lunas yang sempat tertunda (bulk pay / WA sempat offline).
     */
    public function dispatchPendingPaidReceipts(
        ?int $onlyCompanyId = null,
        int $limitPerCompany = 8,
        bool $sleepBetweenMessages = true,
        ?Carbon $now = null
    ): array {
        $result = ['sent' => 0, 'failed' => 0, 'skipped_gateway_offline' => false];

        if (!Schema::hasColumn('invoices', 'wa_paid_notified_at')) {
            return $result;
        }

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);
        $companyIds = $onlyCompanyId ? [$onlyCompanyId] : $this->resolveActiveCompanyIds();

        $delayMin = max(2, min(10, (int) Setting::get('wa_anti_ban_delay_min', 4)));
        $delayMax = max($delayMin, min(12, (int) Setting::get('wa_anti_ban_delay_max', 8)));
        $sentSoFar = 0;

        foreach ($companyIds as $cid) {
            $cfg = $this->getPaidConfig($cid);
            if (!$cfg['enabled']) {
                continue;
            }

            $cutoff = $this->resolvePaidLookbackCutoff($cid, $now);
            $pendingIds = $this->eligiblePendingPaidQuery($cid, $cutoff)
                ->orderBy('invoices.updated_at')
                ->limit(max(1, min(20, $limitPerCompany)))
                ->pluck('invoices.id')
                ->all();

            foreach ($pendingIds as $invId) {
                if ($sleepBetweenMessages && $sentSoFar > 0) {
                    sleep(random_int($delayMin, $delayMax));
                }

                $res = $this->sendPaidReceiptForInvoice((int) $invId, false);
                if (!empty($res['gateway_offline'])) {
                    $result['skipped_gateway_offline'] = true;
                    return $result;
                }
                if (!empty($res['success'])) {
                    $result['sent']++;
                    $sentSoFar++;
                } elseif (empty($res['skipped'])) {
                    $result['failed']++;
                }
            }
        }

        return $result;
    }

    public function resetFailedPaidForCompany(int $companyId, ?Carbon $now = null): int
    {
        if (!Schema::hasColumn('invoices', 'wa_paid_notified_at')) {
            return 0;
        }
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);
        $cutoff = $this->resolvePaidLookbackCutoff($companyId, $now);

        return Invoice::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_reseller_balance', false)
            ->where('status', 'paid')
            ->whereNull('wa_paid_notified_at')
            ->where('wa_paid_attempts', '>', 0)
            ->where('updated_at', '>=', $cutoff)
            ->update([
                'wa_paid_attempts' => 0,
                'wa_paid_last_error' => null,
            ]);
    }

    public function buildPaidSampleRecipient(?int $companyId = null): array
    {
        $cid = ($companyId && $companyId > 0) ? $companyId : 1;
        $cfg = $this->getPaidConfig($cid);
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = now()->timezone($tz);

        $samplePaid = Invoice::withoutGlobalScopes()
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['package:id,name', 'areaRef:id,name']),
                'payments' => fn ($q) => $q->where('status', 'verified')->latest('id'),
            ])
            ->where('company_id', $cid)
            ->where('is_reseller_balance', false)
            ->where('status', 'paid')
            ->latest('updated_at')
            ->first();

        if ($samplePaid && $samplePaid->customer) {
            return $this->buildPaidReceiptPayload($samplePaid, $samplePaid->customer, $cid, $cfg);
        }

        return [
            'company_id' => $cid,
            'id' => 1,
            'customer_id' => 'CUS-001234',
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'package_name' => 'INTERNET HEBAT 20 MBPS',
            'area_name' => 'BC 1',
            'address' => 'Kp. Cilandak RT 01/02',
            'invoice_id' => null,
            'invoice_number' => 'INV-' . $now->format('Ym') . '-0001',
            'period_label' => $this->formatIndonesianPeriod($now->month, $now->year),
            'issued_date' => $now->copy()->startOfMonth()->translatedFormat('d M Y'),
            'due_date' => $now->copy()->day(min(15, $now->daysInMonth))->translatedFormat('d M Y'),
            'unpaid_amount' => 166500,
            'paid_amount' => 166500,
            'payment_method_label' => 'Transfer Bank (BRI)',
            'paid_at_formatted' => $now->translatedFormat('d M Y, H:i') . ' WIB',
            'confirm_phone' => $cfg['confirm_phone'] ?: '0858 4637 6400',
        ];
    }

    protected function buildPaidReceiptPayload(Invoice $invoice, Customer $customer, int $companyId, array $paidCfg): array
    {
        $tz = config('billing.timezone', 'Asia/Jakarta');
        $latestPayment = $invoice->payments?->first();
        $discountAmount = (int) ($invoice->discount_amount ?? 0);
        $paidAmount = ($discountAmount > 0 && (int) $invoice->amount === 0)
            ? 0
            : ($invoice->total_paid > 0 ? $invoice->total_paid : (int) $invoice->amount);
        $paidAt = $latestPayment?->verified_at
            ?: ($latestPayment?->created_at ?: ($invoice->updated_at ?: now()));

        return [
            'type' => 'customer',
            'company_id' => $companyId,
            'id' => $customer->id,
            'customer_id' => $customer->customer_code ?: (string) $customer->id,
            'name' => $customer->name ?: 'Pelanggan',
            'phone' => $this->extractPrimaryPhone($customer->phone),
            'package_name' => $customer->package?->name ?? 'Paket Internet',
            'area_name' => $customer->areaRef?->name ?? ($customer->area ?: 'Pusat'),
            'address' => $customer->address ?: '-',
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number ?: ('INV-' . $invoice->id),
            'period_label' => $this->formatIndonesianPeriod((int) $invoice->period_month, (int) $invoice->period_year),
            'issued_date' => $invoice->issued_date ? Carbon::parse($invoice->issued_date)->timezone($tz)->translatedFormat('d M Y') : '-',
            'due_date' => $invoice->due_date ? Carbon::parse($invoice->due_date)->timezone($tz)->translatedFormat('d M Y') : '-',
            'unpaid_amount' => $paidAmount,
            'paid_amount' => $paidAmount,
            'discount_amount' => $discountAmount,
            'discount_reason' => trim((string) ($invoice->discount_reason ?? '')),
            'original_amount' => $invoice->original_amount ? (int) $invoice->original_amount : (int) $invoice->amount,
            'payment_method_label' => $this->formatPaymentMethodLabel($latestPayment),
            'paid_at_formatted' => Carbon::parse($paidAt)->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB',
            'confirm_phone' => $paidCfg['confirm_phone'] ?? '',
            'confirm_wa_text' => 'Halo Admin, saya ' . ($customer->name ?: 'Pelanggan')
                . ' (' . ($customer->customer_code ?: $customer->id) . ')'
                . ' membutuhkan bantuan terkait layanan internet saya.',
        ];
    }

    protected function formatPaymentMethodLabel($payment): string
    {
        if (!$payment) {
            return 'Pembayaran Resmi';
        }
        $method = strtolower(trim((string) ($payment->payment_method ?? '')));
        $channel = trim((string) ($payment->payment_channel ?? ''));

        $base = match ($method) {
            'cash', 'tunai' => 'Tunai / Cash',
            'transfer', 'bank_transfer' => 'Transfer Bank',
            'qris' => 'QRIS Otomatis',
            'gateway', 'payment_gateway', 'online', 'va', 'virtual_account' => 'Pembayaran Online',
            'biller', 'loket', 'reseller', 'saldo' => 'Loket Biller / Mitra',
            'discount', 'diskon' => 'Diskon 100% (Gratis)',
            default => $method !== '' ? ucwords(str_replace('_', ' ', $method)) : 'Pembayaran Resmi',
        };

        if ($channel !== '' && stripos($base, $channel) === false) {
            return "{$base} ({$channel})";
        }

        return $base;
    }

    protected function resolvePaidLookbackCutoff(int $companyId, Carbon $now): Carbon
    {
        $fallback = $now->copy()->subHours(24);
        $sinceRaw = trim((string) Setting::forCompany($companyId, 'wa_auto_paid_enabled_since', ''));
        if ($sinceRaw !== '') {
            try {
                $since = Carbon::parse($sinceRaw, config('billing.timezone', 'Asia/Jakarta'));
                return $since->greaterThan($fallback) ? $since : $fallback;
            } catch (\Throwable $e) {}
        }

        return $fallback;
    }

    protected function eligiblePendingPaidQuery(int $companyId, Carbon $cutoff): Builder
    {
        return Invoice::withoutGlobalScopes()
            ->where('invoices.company_id', $companyId)
            ->where('invoices.is_reseller_balance', false)
            ->where('invoices.status', 'paid')
            ->where(function ($numQuery) {
                $numQuery->whereNull('invoices.invoice_number')
                    ->orWhere('invoices.invoice_number', 'not like', 'INV-MIG-%');
            })
            ->whereNull('invoices.wa_paid_notified_at')
            ->where('invoices.wa_paid_attempts', '<', self::MAX_ATTEMPTS)
            ->where('invoices.updated_at', '>=', $cutoff)
            ->whereHas('customer', function ($cq) {
                $cq->withoutGlobalScopes()
                    ->whereNotIn('status', Customer::TERMINATED_STATUSES)
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '');
            });
    }

    protected function resolveDailyPaidCampaign(int $companyId, Carbon $now, string $template): ?WaCampaign
    {
        try {
            if (!Schema::hasTable('wa_campaigns')) {
                return null;
            }
            $title = 'Auto Konfirmasi Lunas — ' . $now->translatedFormat('d M Y');
            $campaign = WaCampaign::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('target_type', 'auto_paid_receipt')
                ->where('title', $title)
                ->first();

            if (!$campaign) {
                $campaign = WaCampaign::withoutGlobalScopes()->create([
                    'company_id' => $companyId,
                    'title' => $title,
                    'target_type' => 'auto_paid_receipt',
                    'message' => $template,
                    'total_recipients' => 0,
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'delay_seconds' => 3,
                    'status' => 'completed',
                ]);
            }

            return $campaign;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
