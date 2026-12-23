<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\HotspotVoucherOrder;
use App\Models\Setting;
use App\Models\VoucherProfile;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class HotspotPortalController extends Controller
{
    public function __construct(protected PaymentGatewayService $pgService)
    {
    }

    /**
     * Halaman publik pembelian voucher hotspot mandiri (/hotspot/beli).
     * Dapat diakses langsung dari Captive Portal / login.html MikroTik tanpa login akun billing.
     */
    public function index(Request $request)
    {
        $companyId = $this->resolveCompanyId($request->integer('company_id') ?: null);

        $portalEnabled = $this->readCompanyOrGlobalSetting($companyId, 'hotspot_portal_enabled', '1') === '1';
        $portalTitle = $this->readCompanyOrGlobalSetting($companyId, 'hotspot_portal_title', 'Beli Voucher WiFi Hotspot');
        $companyBranding = $this->resolveBranding($companyId);

        $mikrotikContext = [
            'link_login' => $this->sanitizeHttpUrl(
                $request->query('link_login')
                    ?: $request->query('link-login-only')
                    ?: $request->query('link-login')
            ),
            'link_orig' => $this->sanitizeHttpUrl($request->query('link_orig') ?: $request->query('link-orig')),
            'mac' => $this->cleanShortString($request->query('mac'), 50),
            'ip' => $this->cleanShortString($request->query('ip'), 50),
            'company_id' => $companyId,
        ];

        $profiles = VoucherProfile::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->publicHotspotSellable()
            ->orderBy('price')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'price',
                'duration',
                'limit_rate',
                'shared_users',
                'description',
            ])
            ->map(fn (VoucherProfile $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => (int) round((float) $p->price),
                'duration' => $p->duration,
                'limit_rate' => $p->limit_rate ?: 'Unlimited',
                'shared_users' => max(1, (int) $p->shared_users),
                'description' => $p->description,
            ])
            ->values();

        $pgPublic = $this->pgService->getPublicConfig($companyId);
        $feePolicy = $this->pgService->getHotspotFeePolicy($companyId);
        $channels = $pgPublic['is_configured']
            ? $this->pgService->getHotspotChannelsWithFees($companyId, 10000)
            : [];

        $initialOrder = null;
        $orderQuery = trim((string) $request->query('order', ''));
        if ($orderQuery !== '') {
            $foundOrder = HotspotVoucherOrder::with('profile')
                ->when(\App\Support\CompanyDomain::id() !== null, fn ($query) => $query->where('company_id', \App\Support\CompanyDomain::id()))
                ->where('order_number', $orderQuery)
                ->first();

            if ($foundOrder) {
                if ($foundOrder->status === 'pending' && ($pgPublic['provider'] ?? 'none') === 'duitku') {
                    $this->pgService->checkHotspotOrderDuitkuStatus($foundOrder);
                    $foundOrder->refresh();
                    $foundOrder->loadMissing('profile');
                }
                $initialOrder = $this->serializeOrder($foundOrder);
            }
        }

        return Inertia::render('Hotspot/Buy', [
            'portalEnabled' => $portalEnabled,
            'portalTitle' => $portalTitle,
            'company' => $companyBranding,
            'profiles' => $profiles,
            'channels' => $channels,
            'feePolicy' => $feePolicy,
            'pgConfig' => [
                'provider' => $pgPublic['provider'],
                'environment' => $pgPublic['environment'],
                'is_production' => (bool) $pgPublic['is_production'],
                'is_configured' => (bool) $pgPublic['is_configured'],
                'min_amount' => ($pgPublic['provider'] ?? '') === 'duitku' ? 10000 : 1000,
            ],
            'mikrotik' => $mikrotikContext,
            'initialOrder' => $initialOrder,
        ]);
    }

    /**
     * Buat pesanan & transaksi Payment Gateway (biaya admin gateway ditanggung pembeli).
     */
    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'voucher_profile_id' => 'required|integer|exists:voucher_profiles,id',
            'quantity' => 'nullable|integer|min:1|max:20',
            'channel' => 'required|string|max:40',
            'buyer_name' => 'nullable|string|max:80',
            'buyer_phone' => 'nullable|string|max:25',
            'client_mac' => 'nullable|string|max:50',
            'client_ip' => 'nullable|string|max:50',
            'mikrotik_login_url' => 'nullable|string|max:500',
            'company_id' => 'nullable|integer',
        ]);

        $companyId = $this->resolveCompanyId(!empty($validated['company_id']) ? (int) $validated['company_id'] : null);

        if ($this->readCompanyOrGlobalSetting($companyId, 'hotspot_portal_enabled', '1') !== '1') {
            return response()->json([
                'success' => false,
                'message' => 'Pembelian voucher mandiri saat ini sedang dinonaktifkan oleh admin.',
            ], 403);
        }

        $pgPublic = $this->pgService->getPublicConfig($companyId);
        if (empty($pgPublic['is_configured']) || ($pgPublic['provider'] ?? 'none') === 'none') {
            return response()->json([
                'success' => false,
                'message' => 'Payment Gateway belum diaktifkan. Silakan hubungi admin atau beli voucher melalui reseller terdekat.',
            ], 422);
        }

        $profile = VoucherProfile::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->publicHotspotSellable()
            ->find($validated['voucher_profile_id']);

        if (!$profile) {
            return response()->json([
                'success' => false,
                'message' => 'Paket voucher yang dipilih tidak tersedia untuk pembelian mandiri.',
            ], 422);
        }

        $qty = max(1, min(20, (int) ($validated['quantity'] ?? 1)));
        $unitPrice = (int) round((float) $profile->price);
        $subtotal = $unitPrice * $qty;

        $availableChannels = $this->pgService->getAvailableChannels($companyId, max(10000, $subtotal));
        $requestedChannel = strtoupper(trim($validated['channel']));
        $channelMeta = null;
        foreach ($availableChannels as $ch) {
            if (strtoupper($ch['code'] ?? '') === $requestedChannel) {
                $channelMeta = $ch;
                break;
            }
        }

        if (!$channelMeta) {
            return response()->json([
                'success' => false,
                'message' => 'Metode pembayaran yang dipilih tidak tersedia.',
            ], 422);
        }

        $gatewayFee = $this->pgService->calculateHotspotGatewayFee($channelMeta, $subtotal, $companyId);
        $totalAmount = $subtotal + $gatewayFee;

        if (($pgPublic['provider'] ?? '') === 'duitku' && $totalAmount < 10000) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal pembayaran online Duitku adalah Rp 10.000. Naikkan jumlah voucher atau pilih paket minimal Rp 10.000.',
            ], 422);
        }

        $buyerPhone = $this->normalizePhone($validated['buyer_phone'] ?? null);
        $orderNumber = 'HSV-' . date('Ymd') . '-' . strtoupper(Str::random(8));

        $order = HotspotVoucherOrder::create([
            'company_id' => $companyId,
            'order_number' => $orderNumber,
            'voucher_profile_id' => $profile->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'gateway_fee' => $gatewayFee,
            'total_amount' => $totalAmount,
            'buyer_name' => $this->cleanShortString($validated['buyer_name'] ?? null, 80),
            'buyer_phone' => $buyerPhone,
            'client_mac' => $this->cleanShortString($validated['client_mac'] ?? null, 50),
            'client_ip' => $this->cleanShortString($validated['client_ip'] ?? null, 50) ?: $request->ip(),
            'mikrotik_login_url' => $this->sanitizeHttpUrl($validated['mikrotik_login_url'] ?? null),
            'status' => 'pending',
        ]);

        $pgResult = $this->pgService->createHotspotVoucherTransaction($order, $requestedChannel);
        if (empty($pgResult['success'])) {
            $order->delete();
            return response()->json([
                'success' => false,
                'message' => $pgResult['error'] ?? 'Gagal membuat tagihan pembayaran online. Silakan coba saluran lain.',
            ], 422);
        }

        $order->refresh();
        $order->loadMissing('profile');

        return response()->json([
            'success' => true,
            'order' => $this->serializeOrder($order),
        ]);
    }

    /**
     * Cek status pembayaran order (aktif memverifikasi ke Duitku bila masih pending).
     */
    public function status(string $orderNumber)
    {
        $order = HotspotVoucherOrder::with('profile')
            ->when(\App\Support\CompanyDomain::id() !== null, fn ($query) => $query->where('company_id', \App\Support\CompanyDomain::id()))
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        if ($order->status === 'pending') {
            $pgPublic = $this->pgService->getPublicConfig($order->company_id);
            if (($pgPublic['provider'] ?? 'none') === 'duitku') {
                $this->pgService->checkHotspotOrderDuitkuStatus($order);
                $order->refresh();
                $order->loadMissing('profile');
            }

            if ($order->status === 'pending' && $order->expires_at && $order->expires_at->isPast()) {
                $order->update(['status' => 'expired']);
                $order->refresh();
            }
        }

        return response()->json([
            'success' => true,
            'order' => $this->serializeOrder($order),
        ]);
    }

    /**
     * Simulasi pembayaran sukses (KHUSUS mode Simulator Sandbox, diblokir total di Production / Gateway Live).
     */
    public function simulatePay(string $orderNumber)
    {
        $order = HotspotVoucherOrder::with('profile')
            ->when(\App\Support\CompanyDomain::id() !== null, fn ($query) => $query->where('company_id', \App\Support\CompanyDomain::id()))
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $pgPublic = $this->pgService->getPublicConfig($order->company_id);
        if (!empty($pgPublic['is_production']) || ($pgPublic['provider'] ?? '') !== 'simulator') {
            abort(403, 'Simulasi pembayaran tidak diizinkan pada gateway live.');
        }

        $this->pgService->settleHotspotOrder($order, [
            'channel' => $order->payment_channel ?: 'SIMULATOR',
            'reference' => $order->payment_ref ?: ('SIM-' . time()),
            'paid_amount' => (float) $order->total_amount,
        ]);

        $order->refresh();
        $order->loadMissing('profile');

        return response()->json([
            'success' => true,
            'order' => $this->serializeOrder($order),
        ]);
    }

    protected function serializeOrder(HotspotVoucherOrder $order): array
    {
        $payload = json_decode((string) ($order->payment_payload ?? '{}'), true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $vouchers = [];
        if ($order->status === 'paid') {
            $vouchers = $order->resolvedVouchers()->map(fn ($v) => [
                'id' => $v->id,
                'code' => $v->code,
                'username' => $v->username,
                'password' => $v->password,
                'profile_name' => $v->profile?->name ?? $order->profile?->name,
                'duration' => $v->profile?->duration ?? $order->profile?->duration,
                'limit_rate' => $v->profile?->limit_rate ?? $order->profile?->limit_rate,
                'shared_users' => $v->profile?->shared_users ?? $order->profile?->shared_users ?? 1,
            ])->values()->all();
        }

        return [
            'order_number' => $order->order_number,
            'status' => $order->status,
            'profile_name' => $order->profile?->name ?? 'Paket WiFi',
            'duration' => $order->profile?->duration ?? '-',
            'limit_rate' => $order->profile?->limit_rate ?: 'Unlimited',
            'shared_users' => max(1, (int) ($order->profile?->shared_users ?? 1)),
            'quantity' => (int) $order->quantity,
            'unit_price' => (int) round((float) $order->unit_price),
            'subtotal' => (int) round((float) $order->subtotal),
            'gateway_fee' => (int) round((float) $order->gateway_fee),
            'total_amount' => (int) round((float) $order->total_amount),
            'payment_provider' => $order->payment_provider,
            'payment_channel' => $order->payment_channel,
            'payment_method_label' => $payload['payment_method'] ?? $order->payment_channel,
            'payment_ref' => $order->payment_ref,
            'payment_url' => $order->payment_url,
            'pay_code' => $order->pay_code,
            'qr_string' => $order->qr_string,
            'instructions' => $payload['instructions'] ?? [],
            'expires_at' => $order->expires_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'mikrotik_login_url' => $order->mikrotik_login_url,
            'vouchers' => $vouchers,
        ];
    }

    protected function resolveCompanyId(?int $companyId): ?int
    {
        if ($domainId = \App\Support\CompanyDomain::id()) {
            if ($companyId !== null) \App\Support\CompanyDomain::assertCompanyId($companyId);
            return $domainId;
        }
        if ($companyId && Company::where('id', $companyId)->exists()) {
            return $companyId;
        }

        return Company::holding()?->id ?? Company::orderBy('id')->value('id');
    }

    protected function resolveBranding(?int $companyId): array
    {
        $resolvedId = $this->resolveCompanyId($companyId);
        $company = $resolvedId ? Company::find($resolvedId) : null;

        return [
            'name' => $company?->brand_name ?: $company?->name ?: Setting::get('company_name', 'WiFi Hotspot'),
            'tagline' => $company?->tagline ?: 'Internet Cepat & Stabil',
            'logo_url' => $company?->logo_url ?: Setting::get('company_logo'),
            'phone' => $company?->phone ?: Setting::get('company_phone', ''),
        ];
    }

    protected function readCompanyOrGlobalSetting(?int $companyId, string $key, mixed $default = null): mixed
    {
        if ($companyId) {
            $company = Company::find($companyId);
            if ($company) {
                $val = $company->getSetting($key);
                if ($val !== null && $val !== '') {
                    return $val;
                }
            }
        }

        return Setting::get($key, $default);
    }

    protected function sanitizeHttpUrl(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }
        $clean = trim($raw);
        if ($clean === '' || preg_match('/[\r\n\t\s]/', $clean)) {
            return null;
        }
        if (!filter_var($clean, FILTER_VALIDATE_URL)) {
            return null;
        }
        $scheme = strtolower((string) parse_url($clean, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $clean : null;
    }

    protected function cleanShortString(?string $raw, int $maxLen): ?string
    {
        if (!$raw) {
            return null;
        }
        $clean = trim(strip_tags($raw));
        return $clean !== '' ? mb_substr($clean, 0, $maxLen) : null;
    }

    protected function normalizePhone(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if (strlen($digits) < 8) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        return $digits;
    }
}
