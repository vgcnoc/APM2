<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use App\Models\Area;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\WaCampaign;
use App\Models\WaLog;
use App\Models\Setting;
use App\Services\AutoInvoiceWhatsAppService;
use App\Services\WhatsAppGatewayService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class WhatsAppBlastController extends Controller
{
    protected WhatsAppGatewayService $waService;
    protected AutoInvoiceWhatsAppService $autoInvoiceService;

    public function __construct(WhatsAppGatewayService $waService, AutoInvoiceWhatsAppService $autoInvoiceService)
    {
        $this->waService = $waService;
        $this->autoInvoiceService = $autoInvoiceService;
    }

    /**
     * Halaman Utama WhatsApp Blast
     */
    public function index(Request $request)
    {
        // 1. Data Area & Paket untuk filter
        $areas = Area::select('id', 'name')->orderBy('name')->get();
        $packages = InternetPackage::select('id', 'name')->orderBy('name')->get();

        // 2. Statistik target penerima
        $technicianRoles = [
            'teknisi', 'teknisi-2', 'kepala teknisi', 'maintenance', 'maintenance-1',
            'teknisi tim serbu', 'tim serbu', 'technician', 'lead_technician',
        ];
        $stats = [
            'total_customers' => Customer::excludeTerminatedAndPencabutan()->count(),
            'active_customers' => Customer::excludeTerminatedAndPencabutan()->where('status', 'active')->count(),
            'isolir_customers' => Customer::excludeTerminatedAndPencabutan()->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('status', 'suspended')->whereNull('suspend_end');
                })->orWhere('status', 'isolir');
            })->count(),
            'booking_customers' => Customer::excludeTerminatedAndPencabutan()->where('status', 'booking')->count(),
            'terminated_customers' => Customer::whereIn('status', Customer::TERMINATED_STATUSES)->orWhere('service_status', 'berhenti')->orWhereHas('cbpRequests', fn($cq) => $cq->whereIn('status', Customer::OPEN_CBP_STATUSES))->count(),
            'total_resellers' => User::forCurrentCompany()->where('role', 'reseller')->where('is_active', true)->count(),
            'total_technicians' => User::forCurrentCompany()->whereIn('role', $technicianRoles)->where('is_active', true)->count(),
        ];

        // 3. Riwayat Kampanye Blast Terakhir
        $campaigns = WaCampaign::with(['creator:id,name', 'area:id,name'])
            ->latest()
            ->paginate(15);

        // 4. Status WA Gateway
        $gatewayStatus = $this->waService->getStatus();

        // 5. Pengaturan Gateway tersimpan
        $gatewaySettings = [
            'gateway_url' => $this->waService->getGatewayUrl(),
            'anti_ban_delay_min' => (int) Setting::get('wa_anti_ban_delay_min', 5),
            'anti_ban_delay_max' => (int) Setting::get('wa_anti_ban_delay_max', 12),
            'batch_size' => (int) Setting::get('wa_batch_size', 20),
            'batch_pause' => (int) Setting::get('wa_batch_pause', 25),
        ];

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();

        return Inertia::render('WhatsApp/Blast', [
            'areas' => $areas,
            'packages' => $packages,
            'stats' => $stats,
            'campaigns' => $campaigns,
            'gatewayStatus' => $gatewayStatus,
            'gatewaySettings' => $gatewaySettings,
            'autoInvoiceConfig' => $this->autoInvoiceService->getConfig($activeCompanyId),
            'autoInvoiceQueue' => $this->autoInvoiceService->getQueueSummary($activeCompanyId),
            'autoInvoiceSample' => $this->autoInvoiceService->buildSampleRecipient($activeCompanyId),
            'autoPaidConfig' => $this->autoInvoiceService->getPaidConfig($activeCompanyId),
            'autoPaidQueue' => $this->autoInvoiceService->getPaidQueueSummary($activeCompanyId),
            'autoPaidSample' => $this->autoInvoiceService->buildPaidSampleRecipient($activeCompanyId),
        ]);
    }

    /**
     * API Get Live Status & QR Code dari Baileys
     */
    public function getStatus()
    {
        return response()->json($this->waService->getStatus());
    }

    /**
     * API Logout Sesi WhatsApp
     */
    public function logout()
    {
        if (!auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin Holding yang dapat memutus sesi WhatsApp Gateway.');
        }
        $result = $this->waService->logout();
        return response()->json($result);
    }

    /**
     * API Restart Sesi WhatsApp (opsional: reset_session=true untuk menghapus sesi rusak & buat QR baru)
     */
    public function restart(Request $request)
    {
        if (!auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin Holding yang dapat me-restart layanan WhatsApp Gateway.');
        }
        $resetSession = $request->boolean('reset_session');
        $result = $this->waService->restart($resetSession);
        return response()->json($result);
    }

    /**
     * Ambil daftar calon penerima pesan berdasarkan filter (Pratinjau Cerdas)
     */
    public function getRecipients(Request $request)
    {
        $targetType = $request->input('target_type', 'all_customers');
        $areaId = $request->input('area_id');
        $packageId = $request->input('package_id');
        $onlyUnpaid = $request->boolean('only_unpaid');

        $recipients = collect();

        if (in_array($targetType, ['all_customers', 'active', 'isolir', 'booking', 'terminated'])) {
            $query = Customer::with(['package:id,name', 'areaRef:id,name', 'user:id,email,password'])
                ->whereNotNull('phone')
                ->where('phone', '!=', '');

            if ($targetType === 'terminated') {
                $query->where(function ($q) {
                    $q->whereIn('status', Customer::TERMINATED_STATUSES)
                      ->orWhere('service_status', 'berhenti')
                      ->orWhereHas('cbpRequests', fn($cq) => $cq->whereIn('status', Customer::OPEN_CBP_STATUSES));
                });
            } else {
                $query->excludeTerminatedAndPencabutan();
                if ($targetType === 'isolir') {
                    $query->where(function ($q) {
                        $q->where(function ($sub) {
                            $sub->where('status', 'suspended')->whereNull('suspend_end');
                        })->orWhere('status', 'isolir');
                    });
                } elseif ($targetType !== 'all_customers') {
                    $query->where('status', $targetType);
                }
            }

            if ($areaId) {
                $query->where('area_id', $areaId);
            }

            if ($packageId) {
                $query->where('package_id', $packageId);
            }

            $customers = $query->get();

            // Ambil data invoice unpaid/partial/overdue (kecuali kasbon reseller)
            $customerIds = $customers->pluck('id');
            $unpaidInvoices = Invoice::whereIn('customer_id', $customerIds)
                ->where('is_reseller_balance', false)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->latest()
                ->get()
                ->groupBy('customer_id');

            $activeCompanyIdForBanks = \App\Models\Role::resolveActiveCompanyId();
            $autoCfgForBlast = $this->autoInvoiceService->getConfig($activeCompanyIdForBanks);

            foreach ($customers as $c) {
                $invList = $unpaidInvoices->get($c->id);
                $hasUnpaid = $invList && $invList->isNotEmpty();
                $firstInv = $hasUnpaid ? $invList->first() : null;
                $totalUnpaid = $hasUnpaid ? $invList->sum('amount') : 0;

                if ($onlyUnpaid && !$hasUnpaid) {
                    continue;
                }

                $portalCreds = $this->autoInvoiceService->resolveCustomerPortalCredentials($c, (int) ($c->company_id ?: 1), false);

                $recipients->push([
                    'type' => 'customer',
                    'id' => $c->id,
                    'company_id' => $c->company_id ?: 1,
                    'portal_origin' => \App\Support\CompanyDomain::originForCompany($c->company_id),
                    'customer_id' => $c->customer_code ?: $c->id,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'package_name' => $c->package->name ?? '-',
                    'area_name' => $c->areaRef->name ?? ($c->area ?? 'Pusat'),
                    'address' => $c->address ?? '-',
                    'unpaid_amount' => (float) $totalUnpaid,
                    'total_unpaid_amount' => (float) $totalUnpaid,
                    'invoice_id' => $firstInv?->id,
                    'invoice_number' => $firstInv ? ($firstInv->invoice_number ?? $firstInv->id) : '-',
                    'period_label' => $firstInv ? $firstInv->period_label : now()->timezone('Asia/Jakarta')->translatedFormat('F Y'),
                    'issued_date' => $firstInv && $firstInv->issued_date ? $firstInv->issued_date->format('d M Y') : '-',
                    'due_date' => $firstInv && $firstInv->due_date ? $firstInv->due_date->format('d M Y') : '-',
                    'portal_username' => $portalCreds['username'],
                    'portal_password' => $portalCreds['password'],
                    'confirm_phone' => $autoCfgForBlast['confirm_phone'] ?? '',
                    'bank_accounts_text' => $autoCfgForBlast['bank_accounts_text'] ?? '',
                ]);
            }
        } elseif ($targetType === 'resellers') {
            $resellers = User::forCurrentCompany()->where('role', 'reseller')
                ->where('is_active', true)
                ->whereNotNull('phone')
                ->get();

            foreach ($resellers as $r) {
                $recipients->push([
                    'type' => 'reseller',
                    'id' => $r->id,
                    'company_id' => $r->company_id ?: 1,
                    'portal_origin' => \App\Support\CompanyDomain::originForCompany($r->company_id),
                    'customer_id' => 'RSL-' . $r->id,
                    'name' => $r->name,
                    'phone' => $r->phone,
                    'package_name' => 'Reseller Mitra',
                    'area_name' => 'Mitra',
                    'address' => '-',
                    'unpaid_amount' => 0,
                    'invoice_number' => '-',
                    'due_date' => '-',
                ]);
            }
        } elseif ($targetType === 'technicians') {
            $technicianRoles = [
                'teknisi', 'teknisi-2', 'kepala teknisi', 'maintenance', 'maintenance-1',
                'teknisi tim serbu', 'tim serbu', 'technician', 'lead_technician',
            ];
            $techs = User::forCurrentCompany()->whereIn('role', $technicianRoles)
                ->where('is_active', true)
                ->whereNotNull('phone')
                ->get();

            foreach ($techs as $t) {
                $recipients->push([
                    'type' => 'technician',
                    'id' => $t->id,
                    'customer_id' => 'STAF-' . $t->id,
                    'name' => $t->name,
                    'phone' => $t->phone,
                    'package_name' => ucfirst(str_replace('_', ' ', $t->role)),
                    'area_name' => 'Internal',
                    'address' => '-',
                    'unpaid_amount' => 0,
                    'invoice_number' => '-',
                    'due_date' => '-',
                ]);
            }
        }

        return response()->json([
            'total' => $recipients->count(),
            'recipients' => $recipients->values()->all(),
        ]);
    }

    /**
     * Inisialisasi Kampanye Baru
     */
    public function createCampaign(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'target_type' => 'required|string',
            'target_area_id' => 'nullable|integer',
            'message' => 'required|string',
            'media_url' => 'nullable|url:http,https|max:2048',
            'total_recipients' => 'required|integer|min:1',
            'delay_seconds' => 'nullable|integer|min:2|max:60',
        ]);

        $campaign = WaCampaign::create([
            'company_id' => \App\Models\Role::resolveActiveCompanyId(),
            'title' => $validated['title'],
            'target_type' => $validated['target_type'],
            'target_area_id' => $validated['target_area_id'] ?? null,
            'message' => $validated['message'],
            'media_url' => $validated['media_url'] ?? null,
            'total_recipients' => $validated['total_recipients'],
            'delay_seconds' => $validated['delay_seconds'] ?? 5,
            'status' => 'processing',
            'created_by' => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'campaign_id' => $campaign->id,
            'message' => 'Kampanye WhatsApp Blast berhasil diinisialisasi.',
        ]);
    }

    /**
     * Kirim Satu Batch Pesan (Realtime Streaming Endpoint)
     * Dipanggil oleh Frontend dalam loop berulang dengan jeda acak anti-banned
     */
    public function dispatchRecipient(Request $request, WaCampaign $campaign)
    {
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        if ((int) ($campaign->company_id ?: 1) !== $activeCompanyId && !auth()->user()?->isSuperAdmin()) {
            abort(403, 'Kampanye ini bukan milik perusahaan Anda.');
        }

        $request->validate([
            'recipient' => 'required|array',
            'recipient.name' => 'required|string',
            'recipient.phone' => 'required|string',
        ]);

        $recipientData = $request->input('recipient');
        $phone = $recipientData['phone'];
        $name = $recipientData['name'];

        // Jika pengiriman blast pelanggan memakai tag login & pelanggan belum punya akun, siapkan otomatis saat kirim
        if (($recipientData['type'] ?? 'customer') === 'customer' && !empty($recipientData['id'])
            && (str_contains((string) $campaign->message, '{user_login}') || str_contains((string) $campaign->message, '{pass_login}'))) {
            $custModel = Customer::withoutGlobalScopes()->with('user')->find((int) $recipientData['id']);
            if ($custModel) {
                $cid = (int) ($custModel->company_id ?: ($campaign->company_id ?: $activeCompanyId));
                $autoCfg = $this->autoInvoiceService->getConfig($cid);
                $creds = $this->autoInvoiceService->resolveCustomerPortalCredentials($custModel, $cid, !empty($autoCfg['auto_create_portal']));
                $recipientData['portal_username'] = $creds['username'];
                $recipientData['portal_password'] = $creds['password'];
                $recipientData['confirm_phone'] = $recipientData['confirm_phone'] ?? ($autoCfg['confirm_phone'] ?? '');
                $recipientData['bank_accounts_text'] = $recipientData['bank_accounts_text'] ?? ($autoCfg['bank_accounts_text'] ?? '');
            }
        }

        // 1. Render template dengan spintax dan smart variables
        $messageToSend = WhatsAppGatewayService::renderMessage($campaign->message, $recipientData);

        // 2. Kirim melalui Baileys gateway service
        $sendResult = $this->waService->sendMessage($phone, $messageToSend, $campaign->media_url);

        $isSuccess = !empty($sendResult['success']);
        $status = $isSuccess ? 'sent' : 'failed';
        $errorMsg = $isSuccess ? null : ($sendResult['message'] ?? 'Gagal kirim');

        // 3. Catat di tabel wa_logs
        $log = WaLog::create([
            'company_id' => $campaign->company_id ?: $activeCompanyId,
            'wa_campaign_id' => $campaign->id,
            'recipient_name' => $name,
            'recipient_phone' => $phone,
            'recipient_type' => $recipientData['type'] ?? 'customer',
            'recipient_id' => $recipientData['id'] ?? null,
            'message_sent' => $messageToSend,
            'status' => $status,
            'error_message' => $errorMsg,
            'sent_at' => $isSuccess ? now() : null,
        ]);

        // 4. Update counter kampanye
        if ($isSuccess) {
            $campaign->increment('sent_count');
        } else {
            $campaign->increment('failed_count');
        }

        return response()->json([
            'success' => $isSuccess,
            'status' => $status,
            'messageId' => $sendResult['messageId'] ?? null,
            'error' => $errorMsg,
            'sent_message_preview' => mb_substr($messageToSend, 0, 80) . '...',
            'campaign_stats' => [
                'sent' => $campaign->sent_count,
                'failed' => $campaign->failed_count,
                'total' => $campaign->total_recipients,
            ]
        ]);
    }

    /**
     * Selesaikan kampanye
     */
    public function completeCampaign(Request $request, WaCampaign $campaign)
    {
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        if ((int) ($campaign->company_id ?: 1) !== $activeCompanyId && !auth()->user()?->isSuperAdmin()) {
            abort(403, 'Kampanye ini bukan milik perusahaan Anda.');
        }

        $validated = $request->validate([
            'status' => 'nullable|string|in:completed,cancelled,failed,paused,sending',
        ]);

        $campaign->update([
            'status' => $validated['status'] ?? 'completed',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status kampanye diperbarui menjadi: ' . $campaign->status,
        ]);
    }

    /**
     * Kirim Pesan Uji Coba Cepat (Test Send)
     */
    public function testSend(Request $request)
    {
        $request->validate([
            'phone' => 'required|string',
            'message' => 'required|string',
            'media_url' => 'nullable|url:http,https|max:2048',
        ]);

        $dummyRecipient = [
            'name' => 'Uji Coba Admin',
            'phone' => $request->phone,
            'customer_id' => 'TEST-001',
            'package_name' => 'Paket Ultra 50 Mbps',
            'area_name' => 'Pusat Operasional',
            'address' => 'Jl. Uji Coba No. 1',
            'unpaid_amount' => 175000,
            'invoice_number' => 'INV-TEST-2026',
            'due_date' => now()->addDays(3)->format('d M Y'),
        ];

        $rendered = WhatsAppGatewayService::renderMessage($request->message, $dummyRecipient);
        $result = $this->waService->sendMessage($request->phone, $rendered, $request->media_url);

        return response()->json([
            'success' => !empty($result['success']),
            'message' => !empty($result['success']) ? 'Pesan uji coba berhasil dikirim ke ' . $request->phone : ($result['message'] ?? 'Gagal mengirim pesan.'),
            'rendered_message' => $rendered,
            'raw_result' => $result,
        ]);
    }

    /**
     * Simpan Pengaturan Gateway
     */
    public function updateSettings(Request $request)
    {
        if (!auth()->user()?->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin Holding yang dapat mengubah pengaturan WA Gateway.');
        }

        $request->validate([
            'wa_gateway_url' => [
                'required',
                'url',
                function ($attribute, $value, $fail) {
                    $parsed = parse_url((string) $value);
                    $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
                    $host = strtolower((string) ($parsed['host'] ?? ''));
                    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                        $fail('URL WA Gateway harus menggunakan protokol http atau https yang valid.');
                        return;
                    }
                    // Izinkan host lokal resmi (localhost / 127.0.0.1 / ::1) untuk Baileys VPS lokal
                    $isLocalGateway = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
                    // Blokir metadata cloud SSRF dan IP privat/reserved non-loopback
                    if (in_array($host, ['169.254.169.254', '100.100.100.200', 'metadata.google.internal', 'metadata'], true)) {
                        $fail('Host WA Gateway tersebut tidak diizinkan.');
                        return;
                    }
                    if (!$isLocalGateway) {
                        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
                        foreach ($ips as $ip) {
                            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                                $fail('IP internal / private network tidak diizinkan untuk WA Gateway eksternal.');
                                return;
                            }
                        }
                    }
                },
            ],
            'wa_anti_ban_delay_min' => 'required|integer|min:2|max:30',
            'wa_anti_ban_delay_max' => 'required|integer|min:3|max:60',
            'wa_batch_size' => 'required|integer|min:5|max:100',
            'wa_batch_pause' => 'required|integer|min:10|max:120',
        ]);

        Setting::set('wa_gateway_url', $request->wa_gateway_url);
        Setting::set('wa_anti_ban_delay_min', $request->wa_anti_ban_delay_min);
        Setting::set('wa_anti_ban_delay_max', $request->wa_anti_ban_delay_max);
        Setting::set('wa_batch_size', $request->wa_batch_size);
        Setting::set('wa_batch_pause', $request->wa_batch_pause);

        return back()->with('success', 'Pengaturan WhatsApp Gateway & Anti-Banned berhasil disimpan.');
    }

    /**
     * Ambil status live antrean & sinkronisasi jadwal Auto-Invoice WhatsApp
     */
    public function getAutoInvoiceStatus()
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        return response()->json([
            'config' => $this->autoInvoiceService->getConfig($companyId),
            'queue' => $this->autoInvoiceService->getQueueSummary($companyId),
            'paid_config' => $this->autoInvoiceService->getPaidConfig($companyId),
            'paid_queue' => $this->autoInvoiceService->getPaidQueueSummary($companyId),
        ]);
    }

    /**
     * Simpan Pengaturan Kirim Tagihan Invoice Otomatis (per perusahaan aktif)
     */
    public function saveAutoInvoiceSettings(Request $request)
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'send_start' => ['required', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'send_end' => ['required', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'per_minute' => 'required|integer|min:1|max:15',
            'catchup_days' => 'required|integer|min:0|max:3',
            'include_prorata' => 'required|boolean',
            'area_id' => 'nullable|integer|exists:areas,id',
            'auto_create_portal' => 'nullable|boolean',
            'confirm_phone' => 'nullable|string|max:40',
            'template' => 'required|string|min:10|max:3500',
        ]);

        if ($validated['send_end'] <= $validated['send_start']) {
            return response()->json([
                'success' => false,
                'message' => 'Jam selesai kirim harus lebih besar dari jam mulai kirim.',
            ], 422);
        }

        $config = $this->autoInvoiceService->saveConfigForActiveCompany($validated);
        $queue = $this->autoInvoiceService->getQueueSummary($config['company_id']);

        return response()->json([
            'success' => true,
            'message' => !empty($config['enabled'])
                ? 'Pengaturan Tagihan Invoice Otomatis disimpan & AKTIF mengikuti tanggal terbit Billing.'
                : 'Pengaturan Tagihan Invoice Otomatis disimpan (status nonaktif).',
            'config' => $config,
            'queue' => $queue,
        ]);
    }

    /**
     * Jalankan 1 batch aman pengiriman invoice terbit hari ini secara langsung (manual trigger)
     */
    public function runAutoInvoiceNow(Request $request)
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $res = $this->autoInvoiceService->dispatchScheduledBatch(
            onlyCompanyId: $companyId,
            ignoreWindow: true,
            ignoreEnabledFlag: true,
            overrideLimit: 5,
            sleepBetweenMessages: true
        );
        $queue = $this->autoInvoiceService->getQueueSummary($companyId);

        if (!empty($res['skipped_gateway_offline'])) {
            return response()->json([
                'success' => false,
                'message' => $res['skipped_reason'] ?? 'WhatsApp Gateway belum terhubung.',
                'result' => $res,
                'queue' => $queue,
            ], 422);
        }

        $msg = ($res['sent'] > 0 || $res['failed'] > 0)
            ? "Batch selesai: {$res['sent']} tagihan terkirim, {$res['failed']} gagal."
            : ($res['skipped_reason'] ?? 'Tidak ada antrean tagihan terbit yang menunggu kirim.');

        return response()->json([
            'success' => true,
            'message' => $msg,
            'result' => $res,
            'queue' => $queue,
        ]);
    }

    /**
     * Reset invoice yang gagal di jendela terbit aktif agar dicoba kirim ulang
     */
    public function resetAutoInvoiceFailed()
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $resetCount = $this->autoInvoiceService->resetFailedForCompany($companyId);
        $queue = $this->autoInvoiceService->getQueueSummary($companyId);

        return response()->json([
            'success' => true,
            'reset_count' => $resetCount,
            'message' => $resetCount > 0
                ? "{$resetCount} tagihan gagal berhasil di-reset dan masuk kembali ke antrean otomatis."
                : 'Tidak ada tagihan gagal yang perlu di-reset pada jendela terbit saat ini.',
            'queue' => $queue,
        ]);
    }

    /**
     * Uji coba kirim 1 pesan tagihan otomatis ke nomor WA admin menggunakan data invoice sampel nyata
     */
    public function testSendAutoInvoice(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:8|max:30',
            'template' => 'required|string|min:10|max:3500',
            'confirm_phone' => 'nullable|string|max:40',
        ]);

        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $sample = $this->autoInvoiceService->buildSampleRecipient($companyId);
        $sample['phone'] = $validated['phone'];
        if (!empty($validated['confirm_phone'])) {
            $sample['confirm_phone'] = trim((string) $validated['confirm_phone']);
        }

        $rendered = WhatsAppGatewayService::renderMessage($validated['template'], $sample);
        $result = $this->waService->sendMessage($validated['phone'], $rendered);

        return response()->json([
            'success' => !empty($result['success']),
            'message' => !empty($result['success'])
                ? 'Contoh tagihan otomatis berhasil dikirim ke ' . $validated['phone']
                : ($result['message'] ?? 'Gagal mengirim pesan uji coba.'),
            'rendered_message' => $rendered,
        ]);
    }

    /**
     * Simpan Pengaturan Notifikasi Pelunasan Pembayaran Otomatis (per perusahaan aktif)
     */
    public function saveAutoPaidSettings(Request $request)
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'template' => 'required|string|min:10|max:3500',
            'confirm_phone' => 'nullable|string|max:40',
        ]);

        $paidConfig = $this->autoInvoiceService->savePaidConfigForActiveCompany($validated);
        $paidQueue = $this->autoInvoiceService->getPaidQueueSummary($paidConfig['company_id']);

        return response()->json([
            'success' => true,
            'message' => !empty($paidConfig['enabled'])
                ? 'Notifikasi WA Pelunasan Pembayaran disimpan & AKTIF otomatis saat tagihan dilunaskan!'
                : 'Pengaturan Notifikasi WA Pelunasan Pembayaran disimpan (status nonaktif).',
            'paid_config' => $paidConfig,
            'paid_queue' => $paidQueue,
        ]);
    }

    /**
     * Uji coba kirim 1 contoh pesan konfirmasi pelunasan (kwitansi digital) ke WA admin
     */
    public function testSendAutoPaid(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:8|max:30',
            'template' => 'required|string|min:10|max:3500',
            'confirm_phone' => 'nullable|string|max:40',
        ]);

        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $sample = $this->autoInvoiceService->buildPaidSampleRecipient($companyId);
        $sample['phone'] = $validated['phone'];
        if (!empty($validated['confirm_phone'])) {
            $sample['confirm_phone'] = trim((string) $validated['confirm_phone']);
        }

        $rendered = WhatsAppGatewayService::renderMessage($validated['template'], $sample);
        $result = $this->waService->sendMessage($validated['phone'], $rendered);

        return response()->json([
            'success' => !empty($result['success']),
            'message' => !empty($result['success'])
                ? 'Contoh konfirmasi pelunasan berhasil dikirim ke ' . $validated['phone']
                : ($result['message'] ?? 'Gagal mengirim pesan uji coba.'),
            'rendered_message' => $rendered,
        ]);
    }

    /**
     * Reset notifikasi pelunasan gagal agar dicoba kirim ulang
     */
    public function resetAutoPaidFailed()
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $resetCount = $this->autoInvoiceService->resetFailedPaidForCompany($companyId);
        $paidQueue = $this->autoInvoiceService->getPaidQueueSummary($companyId);

        return response()->json([
            'success' => true,
            'reset_count' => $resetCount,
            'message' => $resetCount > 0
                ? "{$resetCount} notifikasi lunas gagal berhasil di-reset dan akan segera dikirim ulang."
                : 'Tidak ada notifikasi lunas gagal yang perlu di-reset.',
            'paid_queue' => $paidQueue,
        ]);
    }
}
