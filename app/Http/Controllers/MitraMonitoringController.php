<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Services\DowntimeRecorderService;
use App\Services\NocAlertService;
use App\Services\RouterTrafficService;
use App\Services\TelegramBotService;
use App\Services\WhatsAppGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MitraMonitoringController extends Controller
{
    public function __construct(private RouterTrafficService $trafficService)
    {
    }

    /**
     * Halaman NOC Command Center khusus Holding Pusat untuk memantau koneksi seluruh Mitra.
     */
    public function index(Request $request): Response
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');
        $includeHolding = $request->has('include_holding') ? $request->boolean('include_holding') : true;

        $snapshot = $this->trafficService->getMitraConnectionsSnapshot(
            $request->boolean('_refresh'),
            $request->filled('company_id') ? (int) $request->input('company_id') : null,
            $includeHolding
        );

        $pollMeta = $request->user()?->getNocPollSyncMeta('mitra_poll_sec', 15) ?? ['poll_sec' => 15, 'ver' => 0];
        $alertCfg = app(NocAlertService::class)->getConfig(true);

        return Inertia::render('MitraMonitoring/Index', [
            'initialSnapshot' => $snapshot,
            'initialIncludeHolding' => $includeHolding,
            'initialPollInterval' => (int) ($pollMeta['poll_sec'] ?? 15),
            'initialPollVersion' => (int) ($pollMeta['ver'] ?? 0),
            'canScanPorts' => $this->hasHoldingPermission($request->user(), 'mitra_monitoring_port_scan'),
            'initialAlertSummary' => [
                'enabled' => (bool) $alertCfg['enabled'],
                'wa_enabled' => (bool) $alertCfg['wa_enabled'],
                'tg_enabled' => (bool) $alertCfg['tg_enabled'],
                'mitra_alerts_enabled' => (bool) ($alertCfg['mitra_alerts_enabled'] ?? false),
            ],
        ]);
    }

    /**
     * Endpoint JSON polling real-time untuk halaman Monitor Koneksi Mitra.
     */
    public function api(Request $request): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');
        $includeHolding = $request->has('include_holding') ? $request->boolean('include_holding') : true;
        $pollSec = $request->filled('poll_sec') ? max(4, min(45, (int) $request->input('poll_sec'))) : null;

        $snapshot = $this->trafficService->getMitraConnectionsSnapshot(
            $request->boolean('_refresh'),
            $request->filled('company_id') ? (int) $request->input('company_id') : null,
            $includeHolding,
            $pollSec
        );
        $snapshot['sync_poll'] = $request->user()?->getNocPollSyncMeta('mitra_poll_sec', 15) ?? ['poll_sec' => 15, 'ver' => 0];

        return response()->json($snapshot);
    }

    /**
     * Endpoint on-demand untuk memindai seluruh interface/port MikroTik NAS ala MRTG.
     */
    public function interfaces(Request $request, int $nasId): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'mitra_monitoring_port_scan');

        return response()->json($this->trafficService->probeNasInterfaces($nasId));
    }

    /**
     * Endpoint JSON riwayat & rekap downtime (1 hari, 3 hari, 7 hari, 30 hari, & per bulan).
     */
    public function downtime(Request $request, DowntimeRecorderService $downtimeRecorder): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');
        $includeHolding = $request->has('include_holding') ? $request->boolean('include_holding') : true;

        $companies = Company::query()
            ->when(!$includeHolding, fn ($q) => $q->where('is_holding', false))
            ->get(['id', 'name']);
        $scopedIds = $companies->pluck('id')->map(fn ($id) => (int) $id)->all();
        $companyNames = $companies->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();

        $companyId = $request->filled('company_id') && is_numeric($request->input('company_id'))
            ? (int) $request->input('company_id')
            : null;
        if ($companyId !== null && !in_array($companyId, $scopedIds, true)) {
            $companyId = null;
        }

        $month = $request->filled('month') ? (string) $request->input('month') : 'all';
        $window = $request->filled('window') ? (string) $request->input('window') : 'all';

        return response()->json($downtimeRecorder->queryLogs(
            $companyId,
            $month,
            $window,
            $scopedIds,
            $companyNames
        ));
    }

    /**
     * Ambil pengaturan notifikasi otomatis NOC (WhatsApp & Telegram), status WA Gateway, daftar router, & riwayat pengiriman.
     */
    public function alertSettings(
        Request $request,
        NocAlertService $alertService,
        WhatsAppGatewayService $waGateway
    ): JsonResponse {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');

        $waStatus = $waGateway->getStatus();

        return response()->json([
            'config' => $alertService->getConfig(true),
            'wa_status' => [
                'connected' => !empty($waStatus['connected']),
                'status' => $waStatus['status'] ?? 'offline',
                'user' => $waStatus['user'] ?? null,
                'message' => $waStatus['message'] ?? null,
            ],
            'routers' => $alertService->listAllRoutersForMute(),
            'mitras' => $alertService->listMitrasForRouting(),
            'default_mitra_templates' => NocAlertService::defaultMitraTemplates(),
            'logs' => $alertService->getDeliveryLogs(),
        ]);
    }

    /**
     * Simpan pengaturan notifikasi otomatis NOC (WhatsApp & Telegram).
     */
    public function saveAlertSettings(Request $request, NocAlertService $alertService): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');

        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'scope' => 'required|in:all,mitra,holding',
            'wa_enabled' => 'required|boolean',
            'wa_targets_raw' => 'nullable|string|max:5000',
            'tg_enabled' => 'required|boolean',
            'tg_bot_token' => 'nullable|string|max:255',
            'clear_tg_bot_token' => 'nullable|boolean',
            'tg_chat_ids_raw' => 'nullable|string|max:5000',
            'confirm_seconds' => 'required|integer|min:0|max:600',
            'reminder_minutes' => 'required|integer|min:0|max:1440',
            'send_recovery' => 'required|boolean',
            'include_radius_only' => 'required|boolean',
            'notify_mitra_owner' => 'required|boolean',
            'muted_nas_ids' => 'nullable|array',
            'muted_nas_ids.*' => 'integer|min:1',
            'mitra_alerts_enabled' => 'nullable|boolean',
            'mitra_send_recovery' => 'nullable|boolean',
            'mitra_template_down' => 'nullable|string|max:3500',
            'mitra_template_recovery' => 'nullable|string|max:3500',
            'mitra_routes' => 'nullable|array',
        ]);

        // Validasi format Bot Token Telegram bila diisi (mencegah autofill password browser tersimpan sebagai token)
        $tgTokenInput = trim((string) ($validated['tg_bot_token'] ?? ''));
        if ($tgTokenInput !== '' && !NocAlertService::isValidTelegramBotToken($tgTokenInput)) {
            if (!empty($validated['tg_enabled'])) {
                return response()->json([
                    'message' => 'Format Bot Token Telegram tidak valid. Token dari @BotFather harus berbentuk angka:kode (contoh: 1234567890:AAHxxxxxxx...).',
                ], 422);
            }
            // Bila Telegram nonaktif dan field terisi autofill browser, abaikan field token agar tidak merusak konfigurasi
            unset($validated['tg_bot_token']);
        }

        $waGateway = app(WhatsAppGatewayService::class);
        $waStatus = $waGateway->getStatus();
        $waConnected = !empty($waStatus['connected']);
        $deferredInviteLinks = 0;
        $resolveNotes = [];

        // Auto-konversi tautan undangan grup WA (https://chat.whatsapp.com/...) menjadi ID Grup (@g.us) bila WA Gateway terhubung.
        // Bila WA Gateway belum terhubung, tautan TETAP disimpan apa adanya agar pengaturan tidak gagal disimpan.
        $rawWaTargets = NocAlertService::parseTargetList((string) ($validated['wa_targets_raw'] ?? ''));
        if (!empty($rawWaTargets)) {
            $normalizedWaTargets = [];
            foreach ($rawWaTargets as $t) {
                if (preg_match('/chat\.whatsapp\.com\/(?:invite\/)?[A-Za-z0-9]{10,40}/i', $t)) {
                    if ($waConnected) {
                        $resolved = $waGateway->resolveInviteTarget($t);
                        if (!empty($resolved['success']) && !empty($resolved['jid'])) {
                            $normalizedWaTargets[] = $resolved['jid'];
                            continue;
                        }
                        $resolveNotes[] = 'Internal NOC: ' . ($resolved['message'] ?? 'link disimpan apa adanya');
                    } else {
                        $deferredInviteLinks++;
                    }
                }
                $normalizedWaTargets[] = $t;
            }
            $validated['wa_targets_raw'] = implode("\n", array_values(array_unique($normalizedWaTargets)));
        }

        // Validasi format Chat ID Telegram bila diisi
        $tgChats = NocAlertService::parseTargetList((string) ($validated['tg_chat_ids_raw'] ?? ''));
        foreach ($tgChats as $cid) {
            if (TelegramBotService::parseTarget($cid) === null) {
                return response()->json([
                    'message' => "Format Chat ID Telegram tidak valid: '{$cid}'. Gunakan angka (contoh: -1001234567890 atau -1001234567890:12) atau @username channel.",
                ], 422);
            }
        }

        // Auto-konversi link grup WA & validasi Chat ID Telegram pada rute masing-masing Mitra
        if (!empty($validated['mitra_routes']) && is_array($validated['mitra_routes'])) {
            $mitraNamesById = Company::query()->pluck('name', 'id')->all();

            foreach ($validated['mitra_routes'] as $mCid => &$mRoute) {
                if (!is_array($mRoute)) {
                    continue;
                }
                $mLabel = $mitraNamesById[(int) $mCid] ?? ("Mitra #{$mCid}");
                $mWaTargets = NocAlertService::parseTargetList((string) ($mRoute['wa_targets_raw'] ?? ''));
                if (!empty($mWaTargets)) {
                    $resolvedList = [];
                    foreach ($mWaTargets as $t) {
                        if (preg_match('/chat\.whatsapp\.com\/(?:invite\/)?[A-Za-z0-9]{10,40}/i', $t)) {
                            if ($waConnected) {
                                $resolved = $waGateway->resolveInviteTarget($t);
                                if (!empty($resolved['success']) && !empty($resolved['jid'])) {
                                    $resolvedList[] = $resolved['jid'];
                                    continue;
                                }
                                $resolveNotes[] = "{$mLabel}: " . ($resolved['message'] ?? 'link disimpan apa adanya');
                            } else {
                                $deferredInviteLinks++;
                            }
                        }
                        $resolvedList[] = $t;
                    }
                    $mRoute['wa_targets_raw'] = implode("\n", array_values(array_unique($resolvedList)));
                }

                $mTgTargets = NocAlertService::parseTargetList((string) ($mRoute['tg_chat_ids_raw'] ?? ''));
                foreach ($mTgTargets as $tgCid) {
                    if (TelegramBotService::parseTarget($tgCid) === null) {
                        return response()->json([
                            'message' => "Chat ID Telegram Mitra {$mLabel} tidak valid: '{$tgCid}'.",
                        ], 422);
                    }
                }
            }
            unset($mRoute);
        }

        $saved = $alertService->saveConfig($validated);

        try {
            AuditLog::create([
                'user_id' => $request->user()?->id,
                'action' => 'update_noc_alert_settings',
                'model_type' => 'Setting',
                'model_id' => 0,
                'description' => sprintf(
                    'Memperbarui pengaturan notifikasi otomatis NOC (Aktif: %s, WA: %s, Telegram: %s, Mitra: %s, Scope: %s, Konfirmasi: %ds)',
                    $saved['enabled'] ? 'YA' : 'TIDAK',
                    $saved['wa_enabled'] ? 'ON' : 'OFF',
                    $saved['tg_enabled'] ? 'ON' : 'OFF',
                    !empty($saved['mitra_alerts_enabled']) ? 'ON' : 'OFF',
                    $saved['scope'],
                    $saved['confirm_seconds']
                ),
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            // Non-fatal
        }

        $successMessage = 'Pengaturan notifikasi otomatis NOC (WA & Telegram) berhasil disimpan.';
        if ($deferredInviteLinks > 0) {
            $successMessage = "Pengaturan berhasil disimpan! ({$deferredInviteLinks} link grup WA tersimpan dan akan otomatis dikonversi setelah WA Gateway di-scan QR).";
        } elseif (!empty($resolveNotes)) {
            $successMessage = 'Pengaturan berhasil disimpan (catatan konversi link: ' . implode(' · ', array_slice($resolveNotes, 0, 2)) . ').';
        }

        return response()->json([
            'success' => true,
            'message' => $successMessage,
            'config' => $saved,
        ]);
    }

    /**
     * Kirim pesan uji coba notifikasi NOC (WhatsApp / Telegram / Keduanya).
     */
    public function testAlert(Request $request, NocAlertService $alertService): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');

        $validated = $request->validate([
            'channel' => 'required|in:whatsapp,telegram,both',
            'wa_targets_raw' => 'nullable|string|max:5000',
            'tg_bot_token' => 'nullable|string|max:255',
            'tg_chat_ids_raw' => 'nullable|string|max:5000',
        ]);

        $override = [];
        if ($request->has('wa_targets_raw')) {
            $override['wa_targets_raw'] = (string) ($validated['wa_targets_raw'] ?? '');
        }
        if ($request->has('tg_chat_ids_raw')) {
            $override['tg_chat_ids_raw'] = (string) ($validated['tg_chat_ids_raw'] ?? '');
        }
        if (!empty($validated['tg_bot_token'])) {
            $override['tg_bot_token'] = (string) $validated['tg_bot_token'];
        }

        $result = $alertService->sendTestAlert($validated['channel'], $override);

        return response()->json([
            'success' => (bool) $result['any_success'],
            'deliveries' => $result['deliveries'],
            'logs' => $alertService->getDeliveryLogs(),
        ]);
    }

    /**
     * Kirim pesan uji coba resmi NOC khusus ke Grup WA milik 1 Mitra tertentu.
     */
    public function testMitraAlert(Request $request, NocAlertService $alertService): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');

        $validated = $request->validate([
            'company_id' => 'required|integer|min:2',
            'event_type' => 'nullable|in:down,recovery',
            'wa_targets_raw' => 'nullable|string|max:3000',
            'use_owner_phone' => 'nullable|boolean',
            'tg_chat_ids_raw' => 'nullable|string|max:3000',
            'mitra_template_down' => 'nullable|string|max:3500',
            'mitra_template_recovery' => 'nullable|string|max:3500',
        ]);

        $result = $alertService->sendTestMitraAlert((int) $validated['company_id'], $validated);

        return response()->json([
            'success' => (bool) $result['any_success'],
            'deliveries' => $result['deliveries'],
            'logs' => $alertService->getDeliveryLogs(),
        ]);
    }

    /**
     * Ambil daftar Grup WhatsApp dari WA Gateway untuk dipilih sebagai tujuan alert NOC.
     */
    public function waGroups(Request $request, WhatsAppGatewayService $waGateway): JsonResponse
    {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');

        return response()->json($waGateway->getGroups());
    }

    /**
     * Verifikasi Bot Token Telegram & auto-deteksi Chat ID terbaru (grup/pribadi/forum topic).
     */
    public function tgDiscoverChats(
        Request $request,
        NocAlertService $alertService,
        TelegramBotService $telegramBot
    ): JsonResponse {
        $this->authorizeHoldingAccess($request->user(), 'menu_mitra_monitoring');

        $token = trim((string) $request->input('tg_bot_token', ''));
        if ($token === '') {
            $cfg = $alertService->getConfig(false);
            $token = trim((string) ($cfg['tg_bot_token'] ?? ''));
        }

        if ($token === '') {
            return response()->json([
                'success' => false,
                'message' => 'Masukkan Bot Token Telegram dari @BotFather terlebih dahulu.',
                'bot' => null,
                'chats' => [],
            ], 422);
        }

        $me = $telegramBot->getMe($token);
        if (empty($me['success'])) {
            return response()->json([
                'success' => false,
                'message' => $me['message'] ?? 'Bot Token tidak valid.',
                'bot' => null,
                'chats' => [],
            ], 422);
        }

        $recent = $telegramBot->getRecentChats($token);

        return response()->json([
            'success' => true,
            'bot' => $me['bot'],
            'chats' => $recent['chats'] ?? [],
            'warning' => empty($recent['success']) ? ($recent['message'] ?? null) : null,
        ]);
    }

    /**
     * Pastikan hanya pengguna Holding Pusat berwenang (Super Admin Holding atau karyawan Holding yang dicentang izinnya di Role & Akses).
     */
    protected function authorizeHoldingAccess(?User $user, string $requiredPermission = 'menu_mitra_monitoring'): void
    {
        if (!$user) {
            abort(403, 'Akses ditolak.');
        }

        $homeCompanyId = (int) ($user->company_id ?: 1);
        $homeCompany = Company::findSafe($homeCompanyId);
        $isHomeHolding = $homeCompanyId === 1 || ($homeCompany && $homeCompany->is_holding);

        if (!$isHomeHolding) {
            abort(403, 'Menu Monitor Koneksi Mitra hanya tersedia untuk Holding Pusat.');
        }

        $activeCompany = Company::resolveActiveCompany();
        if ($activeCompany && !$activeCompany->is_holding) {
            abort(403, 'Menu Monitor Koneksi Mitra tidak tersedia di workspace Mitra.');
        }

        if (!$this->hasHoldingPermission($user, $requiredPermission)) {
            abort(403, 'Anda tidak memiliki izin Role & Akses untuk Monitor Koneksi Mitra.');
        }
    }

    protected function hasHoldingPermission(?User $user, string $permission): bool
    {
        if (!$user) {
            return false;
        }

        $role = strtolower((string) ($user->role ?? ''));
        if (
            (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
            || in_array($role, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
        ) {
            return true;
        }

        return (method_exists($user, 'hasPermission') && $user->hasPermission($permission))
            || $user->can($permission);
    }
}
