<?php

namespace App\Services;

use App\Models\Company;
use App\Models\NasDowntimeLog;
use App\Models\Radius\Nas;
use App\Models\Router;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class NocAlertService
{
    public const LOGS_CACHE_KEY = 'noc_alert:delivery_logs:v1';
    public const STATE_CACHE_PREFIX = 'noc_alert:nas_state:v1:';
    public const MAX_LOGS = 50;

    public function __construct(
        private WhatsAppGatewayService $waGateway,
        private TelegramBotService $telegramBot
    ) {
    }

    /**
     * Ambil seluruh konfigurasi notifikasi NOC (Holding global).
     */
    public function getConfig(bool $maskSecrets = false): array
    {
        $tgToken = trim((string) Setting::get('noc_alert_tg_bot_token', ''));
        $mutedRaw = Setting::get('noc_alert_muted_nas_ids', '[]');
        $mutedIds = is_string($mutedRaw) ? (json_decode($mutedRaw, true) ?: []) : (is_array($mutedRaw) ? $mutedRaw : []);
        $mutedIds = array_values(array_unique(array_filter(array_map('intval', $mutedIds))));

        $waTargetsRaw = (string) Setting::get('noc_alert_wa_targets', '');
        $tgChatsRaw = (string) Setting::get('noc_alert_tg_chat_ids', '');

        $scope = (string) Setting::get('noc_alert_scope', 'all');
        if (!in_array($scope, ['all', 'mitra', 'holding'], true)) {
            $scope = 'all';
        }

        $config = [
            'enabled' => Setting::get('noc_alert_enabled', '0') === '1',
            'scope' => $scope,
            'wa_enabled' => Setting::get('noc_alert_wa_enabled', '0') === '1',
            'wa_targets_raw' => $waTargetsRaw,
            'wa_targets' => self::parseTargetList($waTargetsRaw),
            'tg_enabled' => Setting::get('noc_alert_tg_enabled', '0') === '1',
            'tg_bot_token_configured' => $tgToken !== '',
            'tg_bot_token_masked' => self::maskToken($tgToken),
            'tg_chat_ids_raw' => $tgChatsRaw,
            'tg_chat_ids' => self::parseTargetList($tgChatsRaw),
            'confirm_seconds' => max(0, min(600, (int) Setting::get('noc_alert_confirm_seconds', '60'))),
            'reminder_minutes' => max(0, min(1440, (int) Setting::get('noc_alert_reminder_minutes', '0'))),
            'send_recovery' => Setting::get('noc_alert_send_recovery', '1') === '1',
            'include_radius_only' => Setting::get('noc_alert_include_radius_only', '0') === '1',
            'notify_mitra_owner' => Setting::get('noc_alert_notify_mitra_owner', '0') === '1',
            'muted_nas_ids' => $mutedIds,
        ];

        if (!$maskSecrets) {
            $config['tg_bot_token'] = $tgToken;
        }

        return $config;
    }

    /**
     * Simpan pengaturan notifikasi NOC secara aman (token Telegram tetap utuh bila field kosong & tidak diminta hapus).
     */
    public function saveConfig(array $input): array
    {
        $scope = in_array(($input['scope'] ?? 'all'), ['all', 'mitra', 'holding'], true)
            ? (string) $input['scope']
            : 'all';

        $waTargets = self::parseTargetList((string) ($input['wa_targets_raw'] ?? ''));
        $tgChats = self::parseTargetList((string) ($input['tg_chat_ids_raw'] ?? ''));

        $confirmSeconds = max(0, min(600, (int) ($input['confirm_seconds'] ?? 60)));
        $reminderMinutes = max(0, min(1440, (int) ($input['reminder_minutes'] ?? 0)));
        $mutedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['muted_nas_ids'] ?? [])))));

        Setting::set('noc_alert_enabled', !empty($input['enabled']) ? '1' : '0');
        Setting::set('noc_alert_scope', $scope);
        Setting::set('noc_alert_wa_enabled', !empty($input['wa_enabled']) ? '1' : '0');
        Setting::set('noc_alert_wa_targets', implode("\n", $waTargets));
        Setting::set('noc_alert_tg_enabled', !empty($input['tg_enabled']) ? '1' : '0');
        Setting::set('noc_alert_tg_chat_ids', implode("\n", $tgChats));
        Setting::set('noc_alert_confirm_seconds', (string) $confirmSeconds);
        Setting::set('noc_alert_reminder_minutes', (string) $reminderMinutes);
        Setting::set('noc_alert_send_recovery', !empty($input['send_recovery']) ? '1' : '0');
        Setting::set('noc_alert_include_radius_only', !empty($input['include_radius_only']) ? '1' : '0');
        Setting::set('noc_alert_notify_mitra_owner', !empty($input['notify_mitra_owner']) ? '1' : '0');
        Setting::set('noc_alert_muted_nas_ids', json_encode($mutedIds));

        if (!empty($input['clear_tg_bot_token'])) {
            Setting::set('noc_alert_tg_bot_token', '');
        } elseif (isset($input['tg_bot_token']) && trim((string) $input['tg_bot_token']) !== '') {
            $tokenCandidate = trim((string) $input['tg_bot_token']);
            // Hanya simpan bila format valid Telegram Bot Token (mencegah browser password autofill tersimpan)
            if (self::isValidTelegramBotToken($tokenCandidate)) {
                Setting::set('noc_alert_tg_bot_token', $tokenCandidate);
            }
        }

        Setting::clearCache();

        return $this->getConfig(true);
    }

    /**
     * Evaluasi seluruh snapshot MRTG/NOC (Pusat + Mitra) dan kirim alert WA/Telegram
     * untuk router yang benar-benar DOWN, butuh REMINDER, atau baru PULIH (RECOVERY).
     *
     * Aman terhadap eksekusi paralel berkat atomic Cache::lock per NAS.
     *
     * @param array<string, mixed> $snapshot Output dari RouterTrafficService::getMitraConnectionsSnapshot(false, null, true)
     * @return array{checked: int, alerts_sent: int, recoveries_sent: int, reminders_sent: int, skipped_reason: ?string}
     */
    public function evaluateSnapshot(array $snapshot, ?Carbon $now = null): array
    {
        $now = ($now ?: now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $config = $this->getConfig(false);

        if (!$config['enabled']) {
            return ['checked' => 0, 'alerts_sent' => 0, 'recoveries_sent' => 0, 'reminders_sent' => 0, 'skipped_reason' => 'master_disabled'];
        }

        $hasWaChannel = $config['wa_enabled'] && (!empty($config['wa_targets']) || $config['notify_mitra_owner']);
        $hasTgChannel = $config['tg_enabled'] && $config['tg_bot_token'] !== '' && !empty($config['tg_chat_ids']);

        if (!$hasWaChannel && !$hasTgChannel) {
            return ['checked' => 0, 'alerts_sent' => 0, 'recoveries_sent' => 0, 'reminders_sent' => 0, 'skipped_reason' => 'no_active_channel'];
        }

        $mitras = $snapshot['mitra'] ?? $snapshot['mitras'] ?? [];
        if (empty($mitras) || !is_array($mitras)) {
            return ['checked' => 0, 'alerts_sent' => 0, 'recoveries_sent' => 0, 'reminders_sent' => 0, 'skipped_reason' => 'empty_snapshot'];
        }

        // Ambil semua log downtime terbuka dari DB untuk referensi incident ID & started_at yang persisten
        $openLogsByNas = [];
        if (Schema::hasTable('nas_downtime_logs')) {
            $openLogsByNas = NasDowntimeLog::query()
                ->where('is_resolved', false)
                ->get()
                ->keyBy('nas_id')
                ->all();
        }

        $checked = 0;
        $alertsSent = 0;
        $recoveriesSent = 0;
        $remindersSent = 0;

        foreach ($mitras as $mitra) {
            $isHolding = !empty($mitra['is_holding']);
            if ($config['scope'] === 'mitra' && $isHolding) {
                continue;
            }
            if ($config['scope'] === 'holding' && !$isHolding) {
                continue;
            }

            $routers = $mitra['routers'] ?? [];
            foreach ($routers as $router) {
                $nasId = (int) ($router['nas_id'] ?? 0);
                if ($nasId <= 0) {
                    continue;
                }
                if (in_array($nasId, $config['muted_nas_ids'], true)) {
                    continue;
                }

                $checked++;
                $lock = Cache::lock("noc_alert:eval_nas:{$nasId}", 25);
                if (!$lock->get()) {
                    continue;
                }

                try {
                    $outcome = $this->evaluateSingleRouter(
                        $mitra,
                        $router,
                        $openLogsByNas[$nasId] ?? null,
                        $config,
                        $now
                    );

                    if ($outcome === 'down_sent') {
                        $alertsSent++;
                    } elseif ($outcome === 'reminder_sent') {
                        $remindersSent++;
                    } elseif ($outcome === 'recovery_sent') {
                        $recoveriesSent++;
                    }
                } catch (Throwable $e) {
                    Log::error("[NocAlert] Error evaluating NAS #{$nasId}: " . $e->getMessage());
                } finally {
                    $lock->release();
                }
            }
        }

        return [
            'checked' => $checked,
            'alerts_sent' => $alertsSent,
            'recoveries_sent' => $recoveriesSent,
            'reminders_sent' => $remindersSent,
            'skipped_reason' => null,
        ];
    }

    /**
     * Evaluasi state machine untuk 1 router NAS (Anti-Flap + Cooldown + Recovery).
     */
    protected function evaluateSingleRouter(
        array $mitra,
        array $router,
        ?NasDowntimeLog $openLog,
        array $config,
        Carbon $now
    ): string {
        $nasId = (int) $router['nas_id'];
        $stateKey = self::STATE_CACHE_PREFIX . $nasId;
        $state = Cache::get($stateKey, []);
        if (!is_array($state)) {
            $state = [];
        }

        $status = (string) ($router['status'] ?? 'online');
        $isDown = $status === 'offline' || ($config['include_radius_only'] && $status === 'radius_only');
        $isUnknown = $status === 'unknown';

        // Router SNMP unknown belum tentu outage — jangan trigger down dan jangan kirim recovery palsu
        if ($isUnknown) {
            return 'noop_unknown';
        }

        if ($isDown) {
            $startedAtTs = $openLog && $openLog->started_at
                ? $openLog->started_at->timestamp
                : (int) ($state['first_down_ts'] ?? $now->timestamp);
            $incidentKey = $openLog ? ('log:' . $openLog->id) : ('ts:' . $startedAtTs);
            $elapsedSec = max(0, $now->timestamp - $startedAtTs);

            // Jika ini insiden baru (berbeda dari state lama), reset tracker alert
            if (($state['incident_key'] ?? null) !== $incidentKey) {
                $state = [
                    'incident_key' => $incidentKey,
                    'first_down_ts' => $startedAtTs,
                    'down_alert_sent' => false,
                    'down_alert_ts' => null,
                    'last_reminder_ts' => null,
                    'last_status' => $status,
                ];
            }

            // Belum kirim DOWN alert: cek syarat konfirmasi anti-flap
            if (empty($state['down_alert_sent'])) {
                if ($elapsedSec < (int) $config['confirm_seconds']) {
                    // Masih dalam masa konfirmasi anti-flapping
                    Cache::put($stateKey, $state, now()->addDays(14));
                    return 'confirming';
                }

                $context = $this->buildAlertContext($mitra, $router, $startedAtTs, $now, $elapsedSec);
                $results = $this->dispatchEvent('down', $context, $config);

                // Tandai sudah dikirim jika minimal 1 kanal sukses (atau tetap tandai dengan retry window 2 menit jika gagal total agar tidak spam error loop)
                if ($results['any_success']) {
                    $state['down_alert_sent'] = true;
                    $state['down_alert_ts'] = $now->timestamp;
                    $state['last_reminder_ts'] = $now->timestamp;
                    $state['last_status'] = $status;
                    Cache::put($stateKey, $state, now()->addDays(14));
                    return 'down_sent';
                }

                // Jika semua kanal gagal (misal WA Gateway offline sementara), simpan retry cooldown 120 detik agar tidak membanjiri log
                $lastFailTs = (int) ($state['last_fail_ts'] ?? 0);
                if (($now->timestamp - $lastFailTs) >= 120) {
                    $state['last_fail_ts'] = $now->timestamp;
                    Cache::put($stateKey, $state, now()->addDays(14));
                }
                return 'dispatch_failed';
            }

            // Sudah pernah kirim DOWN alert: cek apakah perlu kirim REMINDER berkala
            $reminderMins = (int) $config['reminder_minutes'];
            if ($reminderMins > 0) {
                $lastRefTs = (int) ($state['last_reminder_ts'] ?? $state['down_alert_ts'] ?? $startedAtTs);
                if (($now->timestamp - $lastRefTs) >= ($reminderMins * 60)) {
                    $context = $this->buildAlertContext($mitra, $router, $startedAtTs, $now, $elapsedSec);
                    $results = $this->dispatchEvent('reminder', $context, $config);
                    if ($results['any_success']) {
                        $state['last_reminder_ts'] = $now->timestamp;
                        Cache::put($stateKey, $state, now()->addDays(14));
                        return 'reminder_sent';
                    }
                }
            }

            return 'already_alerted';
        }

        // Router ONLINE (atau radius_only saat include_radius_only=false)
        if (!empty($state['down_alert_sent'])) {
            $startedAtTs = (int) ($state['first_down_ts'] ?? $now->timestamp);
            $totalDowntimeSec = max(1, $now->timestamp - $startedAtTs);

            // Hapus state terlebih dahulu / setelah kirim agar tidak pernah double recovery
            if ($config['send_recovery']) {
                $context = $this->buildAlertContext($mitra, $router, $startedAtTs, $now, $totalDowntimeSec);
                $this->dispatchEvent('recovery', $context, $config);
                Cache::forget($stateKey);
                return 'recovery_sent';
            }

            Cache::forget($stateKey);
            return 'resolved_silent';
        }

        // Jika masih dalam fase confirming lalu langsung pulih -> batalkan diam-diam (anti false alarm!)
        if (!empty($state)) {
            Cache::forget($stateKey);
        }

        return 'online_clean';
    }

    /**
     * Kirim pesan uji coba (Test Alert) dari tombol di UI tanpa mengganggu state router nyata.
     */
    public function sendTestAlert(string $channel = 'both', ?array $overrideInput = null): array
    {
        $config = $this->getConfig(false);

        if (is_array($overrideInput)) {
            if (array_key_exists('wa_targets_raw', $overrideInput)) {
                $config['wa_targets'] = self::parseTargetList((string) $overrideInput['wa_targets_raw']);
            }
            if (array_key_exists('tg_chat_ids_raw', $overrideInput)) {
                $config['tg_chat_ids'] = self::parseTargetList((string) $overrideInput['tg_chat_ids_raw']);
            }
            if (!empty($overrideInput['tg_bot_token']) && trim((string) $overrideInput['tg_bot_token']) !== '') {
                $config['tg_bot_token'] = trim((string) $overrideInput['tg_bot_token']);
            }
        }

        $now = now('Asia/Jakarta');
        $context = [
            'company_name' => 'VIRUZS NOC (Uji Coba)',
            'mitra_type_label' => 'Tes Sistem Alert',
            'router_name' => 'ROUTER-TEST-NOC',
            'ip' => '10.255.255.1',
            'status_label' => 'SIMULASI TEST KONEKSI',
            'customers_total' => 0,
            'nas_online' => 1,
            'nas_total' => 1,
            'started_at' => $now,
            'now' => $now,
            'duration_seconds' => 0,
            'error' => 'Ini adalah pesan uji coba dari MRTG & NOC Command Center.',
            'mitra_phone' => null,
            'is_holding' => true,
        ];

        $testConfig = $config;
        $testConfig['wa_enabled'] = in_array($channel, ['whatsapp', 'both'], true);
        $testConfig['tg_enabled'] = in_array($channel, ['telegram', 'both'], true);
        $testConfig['notify_mitra_owner'] = false;

        return $this->dispatchEvent('test', $context, $testConfig);
    }

    /**
     * Eksekusi pengiriman ke WhatsApp & Telegram secara independen dan catat riwayat pengiriman.
     */
    protected function dispatchEvent(string $eventType, array $context, array $config): array
    {
        $waText = $this->formatWhatsAppMessage($eventType, $context);
        $tgHtml = $this->formatTelegramHtml($eventType, $context);

        $deliveries = [];
        $anySuccess = false;

        // 1. WhatsApp Channel
        if (!empty($config['wa_enabled'])) {
            $targets = $config['wa_targets'] ?? [];
            if (!empty($config['notify_mitra_owner']) && empty($context['is_holding']) && !empty($context['mitra_phone'])) {
                $mitraPhone = trim((string) $context['mitra_phone']);
                if ($mitraPhone !== '' && !in_array($mitraPhone, $targets, true)) {
                    $targets[] = $mitraPhone;
                }
            }

            if (empty($targets)) {
                $deliveries[] = [
                    'channel' => 'whatsapp',
                    'target' => '-',
                    'success' => false,
                    'message' => 'Belum ada nomor/grup tujuan WhatsApp yang diisi.',
                ];
            } else {
                foreach ($targets as $target) {
                    try {
                        $res = $this->waGateway->sendMessage($target, $waText);
                        $ok = !empty($res['success']);
                        if ($ok) {
                            $anySuccess = true;
                        }
                        $entry = [
                            'channel' => 'whatsapp',
                            'target' => $target,
                            'success' => $ok,
                            'message' => $ok ? 'Terkirim via WhatsApp Gateway' : (string) ($res['message'] ?? 'Gagal kirim WA'),
                        ];
                    } catch (Throwable $e) {
                        $entry = [
                            'channel' => 'whatsapp',
                            'target' => $target,
                            'success' => false,
                            'message' => 'Exception WA: ' . $e->getMessage(),
                        ];
                    }

                    $deliveries[] = $entry;
                    $this->appendDeliveryLog($eventType, $context, $entry);
                }
            }
        }

        // 2. Telegram Channel
        if (!empty($config['tg_enabled'])) {
            $token = trim((string) ($config['tg_bot_token'] ?? ''));
            $chatIds = $config['tg_chat_ids'] ?? [];

            if ($token === '') {
                $deliveries[] = [
                    'channel' => 'telegram',
                    'target' => '-',
                    'success' => false,
                    'message' => 'Bot Token Telegram belum diisi.',
                ];
            } elseif (empty($chatIds)) {
                $deliveries[] = [
                    'channel' => 'telegram',
                    'target' => '-',
                    'success' => false,
                    'message' => 'Belum ada Chat ID Telegram yang diisi.',
                ];
            } else {
                foreach ($chatIds as $chatId) {
                    try {
                        $res = $this->telegramBot->sendMessage($token, $chatId, $tgHtml, 'HTML');
                        $ok = !empty($res['success']);
                        if ($ok) {
                            $anySuccess = true;
                        }
                        $entry = [
                            'channel' => 'telegram',
                            'target' => $chatId,
                            'success' => $ok,
                            'message' => $ok ? 'Terkirim via Telegram Bot API' : (string) ($res['message'] ?? 'Gagal kirim Telegram'),
                        ];
                    } catch (Throwable $e) {
                        $entry = [
                            'channel' => 'telegram',
                            'target' => $chatId,
                            'success' => false,
                            'message' => 'Exception Telegram: ' . $e->getMessage(),
                        ];
                    }

                    $deliveries[] = $entry;
                    $this->appendDeliveryLog($eventType, $context, $entry);
                }
            }
        }

        return [
            'any_success' => $anySuccess,
            'deliveries' => $deliveries,
        ];
    }

    protected function buildAlertContext(array $mitra, array $router, int $startedAtTs, Carbon $now, int $durationSec): array
    {
        return [
            'company_id' => (int) ($mitra['id'] ?? 0),
            'company_name' => (string) ($mitra['name'] ?? 'Mitra'),
            'mitra_type_label' => (string) ($mitra['mitra_type_label'] ?? 'Mitra'),
            'is_holding' => !empty($mitra['is_holding']),
            'mitra_phone' => $mitra['phone'] ?? null,
            'nas_id' => (int) ($router['nas_id'] ?? 0),
            'router_name' => (string) ($router['name'] ?? 'Router'),
            'ip' => (string) ($router['ip'] ?? ($router['api_host'] ?? '-')),
            'status' => (string) ($router['status'] ?? 'offline'),
            'status_label' => (string) ($router['status_label'] ?? 'Offline'),
            'customers_total' => (int) ($mitra['customers_total'] ?? 0),
            'nas_online' => (int) ($mitra['nas_online'] ?? 0),
            'nas_total' => (int) ($mitra['nas_total'] ?? 1),
            'started_at' => Carbon::createFromTimestamp($startedAtTs, 'Asia/Jakarta'),
            'now' => $now,
            'duration_seconds' => $durationSec,
            'error' => (string) ($router['error'] ?? 'Router tidak merespons probe monitoring'),
        ];
    }

    public function formatWhatsAppMessage(string $eventType, array $ctx): string
    {
        $startedStr = $ctx['started_at']->locale('id')->translatedFormat('d M Y H:i:s') . ' WIB';
        $nowStr = $ctx['now']->locale('id')->translatedFormat('d M Y H:i:s') . ' WIB';
        $durStr = NasDowntimeLog::formatDuration((int) ($ctx['duration_seconds'] ?? 0));

        if ($eventType === 'test') {
            return implode("\n", [
                '🔔 *TES NOTIFIKASI NOC — WHATSAPP AKTIF*',
                '',
                '✅ Koneksi notifikasi otomatis *MRTG & NOC Command Center* ke WhatsApp berhasil terhubung.',
                "🕐 *Waktu Uji:* {$nowStr}",
                '📡 Sistem siap mengirim alarm otomatis saat Router/Mitra *DOWN* maupun *PULIH (UP)*.',
            ]);
        }

        if ($eventType === 'recovery') {
            return implode("\n", [
                '✅ *NOC PULIH — ROUTER KEMBALI ONLINE*',
                '',
                "🏢 *Mitra/Unit:* {$ctx['company_name']} ({$ctx['mitra_type_label']})",
                "📡 *Router:* {$ctx['router_name']}",
                "🌐 *IP Address:* {$ctx['ip']}",
                "🟢 *Status:* ONLINE (Normal)",
                "👥 *Pelanggan:* {$ctx['customers_total']} pelanggan",
                "🕐 *Mulai Down:* {$startedStr}",
                "🕐 *Pulih Pada:* {$nowStr}",
                "⏱ *Total Downtime:* {$durStr}",
                '',
                '_Notifikasi otomatis MRTG & NOC Command Center._',
            ]);
        }

        $header = $eventType === 'reminder'
            ? '⏳ *PENGINGAT NOC — ROUTER MASIH DOWN*'
            : '🚨 *ALARM NOC — ROUTER DOWN*';

        $lines = [
            $header,
            '',
            "🏢 *Mitra/Unit:* {$ctx['company_name']} ({$ctx['mitra_type_label']})",
            "📡 *Router:* {$ctx['router_name']}",
            "🌐 *IP Address:* {$ctx['ip']}",
            "⚠️ *Status:* {$ctx['status_label']} (NAS Online: {$ctx['nas_online']}/{$ctx['nas_total']})",
            "👥 *Pelanggan Terdampak:* {$ctx['customers_total']} pelanggan",
            "🕐 *Terdeteksi Down:* {$startedStr}",
        ];
        if ((int) ($ctx['duration_seconds'] ?? 0) > 0) {
            $lines[] = "⏱ *Durasi Down:* {$durStr}";
        }
        if (!empty($ctx['error'])) {
            $lines[] = "🔍 *Keterangan:* {$ctx['error']}";
        }
        $lines[] = '';
        $lines[] = '_Segera cek di MRTG & NOC Command Center._';

        return implode("\n", $lines);
    }

    public function formatTelegramHtml(string $eventType, array $ctx): string
    {
        $e = fn (?string $s) => TelegramBotService::escapeHtml($s);
        $startedStr = $e($ctx['started_at']->locale('id')->translatedFormat('d M Y H:i:s') . ' WIB');
        $nowStr = $e($ctx['now']->locale('id')->translatedFormat('d M Y H:i:s') . ' WIB');
        $durStr = $e(NasDowntimeLog::formatDuration((int) ($ctx['duration_seconds'] ?? 0)));

        if ($eventType === 'test') {
            return implode("\n", [
                '🔔 <b>TES NOTIFIKASI NOC — TELEGRAM AKTIF</b>',
                '',
                '✅ Koneksi notifikasi otomatis <b>MRTG &amp; NOC Command Center</b> ke Telegram Bot berhasil terhubung.',
                "🕐 <b>Waktu Uji:</b> <code>{$nowStr}</code>",
                '📡 Sistem siap mengirim alarm otomatis saat Router/Mitra <b>DOWN</b> maupun <b>PULIH (UP)</b>.',
            ]);
        }

        if ($eventType === 'recovery') {
            return implode("\n", [
                '✅ <b>NOC PULIH — ROUTER KEMBALI ONLINE</b>',
                '',
                "🏢 <b>Mitra/Unit:</b> {$e($ctx['company_name'])} ({$e($ctx['mitra_type_label'])})",
                "📡 <b>Router:</b> <code>{$e($ctx['router_name'])}</code>",
                "🌐 <b>IP Address:</b> <code>{$e($ctx['ip'])}</code>",
                '🟢 <b>Status:</b> ONLINE (Normal)',
                "👥 <b>Pelanggan:</b> {$ctx['customers_total']} pelanggan",
                "🕐 <b>Mulai Down:</b> <code>{$startedStr}</code>",
                "🕐 <b>Pulih Pada:</b> <code>{$nowStr}</code>",
                "⏱ <b>Total Downtime:</b> <b>{$durStr}</b>",
                '',
                '<i>Notifikasi otomatis MRTG &amp; NOC Command Center.</i>',
            ]);
        }

        $header = $eventType === 'reminder'
            ? '⏳ <b>PENGINGAT NOC — ROUTER MASIH DOWN</b>'
            : '🚨 <b>ALARM NOC — ROUTER DOWN</b>';

        $lines = [
            $header,
            '',
            "🏢 <b>Mitra/Unit:</b> {$e($ctx['company_name'])} ({$e($ctx['mitra_type_label'])})",
            "📡 <b>Router:</b> <code>{$e($ctx['router_name'])}</code>",
            "🌐 <b>IP Address:</b> <code>{$e($ctx['ip'])}</code>",
            "⚠️ <b>Status:</b> {$e($ctx['status_label'])} (NAS Online: {$ctx['nas_online']}/{$ctx['nas_total']})",
            "👥 <b>Pelanggan Terdampak:</b> {$ctx['customers_total']} pelanggan",
            "🕐 <b>Terdeteksi Down:</b> <code>{$startedStr}</code>",
        ];
        if ((int) ($ctx['duration_seconds'] ?? 0) > 0) {
            $lines[] = "⏱ <b>Durasi Down:</b> <b>{$durStr}</b>";
        }
        if (!empty($ctx['error'])) {
            $lines[] = "🔍 <b>Keterangan:</b> {$e($ctx['error'])}";
        }
        $lines[] = '';
        $lines[] = '<i>Segera cek di MRTG &amp; NOC Command Center.</i>';

        return implode("\n", $lines);
    }

    /**
     * Daftar router aktif (Pusat + Mitra) untuk UI Mode Maintenance / Mute.
     */
    public function listAllRoutersForMute(): array
    {
        if (!Schema::hasTable('nas')) {
            return [];
        }

        $companies = Company::query()->get(['id', 'name', 'is_holding'])->keyBy('id');
        $routersByNas = Schema::hasTable('routers')
            ? Router::withoutGlobalScopes()->whereNotNull('nas_id')->get(['id', 'nas_id', 'name'])->keyBy('nas_id')
            : collect();

        return Nas::withoutGlobalScopes()
            ->orderBy('company_id')
            ->orderBy('shortname')
            ->get(['id', 'company_id', 'shortname', 'nasname'])
            ->map(function ($nas) use ($companies, $routersByNas) {
                $cid = (int) ($nas->company_id ?: 1);
                $comp = $companies->get($cid);
                $r = $routersByNas->get($nas->id);
                return [
                    'nas_id' => (int) $nas->id,
                    'router_name' => (string) ($r?->name ?: ($nas->shortname ?: $nas->nasname)),
                    'ip' => \App\Support\NasAddress::ip($nas->nasname),
                    'company_id' => $cid,
                    'company_name' => (string) ($comp?->name ?? 'Pusat'),
                    'is_holding' => (bool) ($comp?->is_holding ?? ($cid === 1)),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Ambil riwayat pengiriman notifikasi NOC terbaru (ring buffer 50 entri).
     */
    public function getDeliveryLogs(): array
    {
        $logs = Cache::get(self::LOGS_CACHE_KEY, []);
        return is_array($logs) ? $logs : [];
    }

    protected function appendDeliveryLog(string $eventType, array $context, array $entry): void
    {
        try {
            $logs = $this->getDeliveryLogs();
            array_unshift($logs, [
                'time' => now('Asia/Jakarta')->format('d M Y H:i:s'),
                'event' => $eventType,
                'company_name' => (string) ($context['company_name'] ?? '-'),
                'router_name' => (string) ($context['router_name'] ?? '-'),
                'ip' => (string) ($context['ip'] ?? '-'),
                'channel' => (string) ($entry['channel'] ?? '-'),
                'target' => (string) ($entry['target'] ?? '-'),
                'success' => (bool) ($entry['success'] ?? false),
                'message' => (string) ($entry['message'] ?? ''),
            ]);
            $logs = array_slice($logs, 0, self::MAX_LOGS);
            Cache::put(self::LOGS_CACHE_KEY, $logs, now()->addDays(30));
        } catch (Throwable $e) {
            // Non-fatal
        }
    }

    public static function parseTargetList(string $raw): array
    {
        $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];
        $clean = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $clean[] = $t;
            }
        }
        return array_values(array_unique($clean));
    }

    public static function isValidTelegramBotToken(string $token): bool
    {
        return (bool) preg_match('/^\d{5,}:[A-Za-z0-9_-]{20,}$/', trim($token));
    }

    public static function maskToken(string $token): string
    {
        $t = trim($token);
        if ($t === '') {
            return '';
        }
        $len = strlen($t);
        if ($len <= 12) {
            return str_repeat('*', max(4, $len - 4)) . substr($t, -4);
        }
        return substr($t, 0, 8) . '••••••••' . substr($t, -6);
    }
}
