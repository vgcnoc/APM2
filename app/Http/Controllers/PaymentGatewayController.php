<?php

namespace App\Http\Controllers;

use App\Models\HotspotVoucherOrder;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Illuminate\Support\Facades\Log;

class PaymentGatewayController extends Controller
{
    protected PaymentGatewayService $pgService;

    public function __construct(PaymentGatewayService $pgService)
    {
        $this->pgService = $pgService;
    }

    /**
     * Pastikan pengguna portal (pelanggan / reseller) hanya dapat mengakses tagihan miliknya sendiri.
     */
    protected function authorizeInvoiceAccess(Request $request, Invoice $invoice): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        $loginPortal = $request->hasSession() ? (string) $request->session()->get('login_portal', '') : '';

        $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
            || in_array($role, ['superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['super admin', 'superadmin', 'super-admin']));

        $isAdmin = (method_exists($user, 'isAdmin') && $user->isAdmin())
            || in_array($role, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));

        $portalRoles = ['customer', 'reseller', 'biller', 'affiliate', 'pelanggan'];
        $hasPortalRole = in_array($role, $portalRoles, true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($portalRoles));

        $inExternalPortal = in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true);

        // Staf/Admin yang berada di panel internal & berizin penagihan boleh mengakses invoice dalam cakupan cabangnya
        if (!$inExternalPortal && $isAdmin) {
            if ($isSuperAdmin) {
                return;
            }
            $userCompanyId = (int) ($user->company_id ?: 1);
            $invCompanyId = (int) ($invoice->company_id ?: 1);
            if ($userCompanyId !== $invCompanyId) {
                abort(403, 'Anda tidak memiliki akses ke tagihan cabang perusahaan lain.');
            }
            return;
        }

        if (!$inExternalPortal && !$hasPortalRole && method_exists($user, 'can')) {
            $hasBillingPerm = $user->can('invoices_view_all')
                || $user->can('invoices_pay')
                || $user->can('menu_invoices')
                || $user->can('menu_reseller_billing');
            if ($hasBillingPerm) {
                $userCompanyId = (int) ($user->company_id ?: 1);
                $invCompanyId = (int) ($invoice->company_id ?: 1);
                if ($isSuperAdmin || $userCompanyId === $invCompanyId) {
                    return;
                }
                abort(403, 'Anda tidak memiliki akses ke tagihan cabang perusahaan lain.');
            }
        }

        $allowedCustomerIds = [];
        foreach (\App\Models\Customer::withoutGlobalScopes()->where('user_id', $user->id)->pluck('id') as $cid) {
            $allowedCustomerIds[] = (int) $cid;
        }

        if (!empty($user->email)) {
            $emailLower = mb_strtolower(trim((string) $user->email));
            foreach (\App\Models\Customer::withoutGlobalScopes()->whereNull('user_id')->whereRaw('LOWER(TRIM(email)) = ?', [$emailLower])->pluck('id') as $cid) {
                $allowedCustomerIds[] = (int) $cid;
            }
        }

        $allowedResellerIds = Reseller::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach (Reseller::withoutGlobalScopes()->where('user_id', $user->id)->whereNotNull('customer_id')->pluck('customer_id') as $cid) {
            $allowedCustomerIds[] = (int) $cid;
        }

        if (!empty($allowedCustomerIds)) {
            foreach (Reseller::withoutGlobalScopes()->whereIn('customer_id', $allowedCustomerIds)->pluck('id') as $rid) {
                $allowedResellerIds[] = (int) $rid;
            }
        }

        $allowedCustomerIds = array_values(array_unique(array_filter($allowedCustomerIds)));
        $allowedResellerIds = array_values(array_unique(array_filter($allowedResellerIds)));

        $matchesCustomer = $invoice->customer_id && in_array((int) $invoice->customer_id, $allowedCustomerIds, true);
        $matchesReseller = $invoice->reseller_id && in_array((int) $invoice->reseller_id, $allowedResellerIds, true);

        if (!$matchesCustomer && !$matchesReseller) {
            abort(403, 'Anda tidak memiliki akses ke tagihan ini.');
        }
    }

    /**
     * Memulai transaksi pembayaran untuk invoice
     */
    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'invoice_id' => 'required|exists:invoices,id',
            'channel' => 'nullable|string|max:30',
        ]);

        $invoice = Invoice::withoutGlobalScopes()->with([
            'customer.reseller',
            'payments' => fn ($q) => $q->withoutGlobalScopes(),
        ])->findOrFail($validated['invoice_id']);
        $this->authorizeInvoiceAccess($request, $invoice);

        if ($invoice->status === 'cancelled' || str_starts_with(strtoupper((string) $invoice->invoice_number), 'INV-MIG-')) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Tagihan ini tidak dapat dibayar secara online.'], 422);
            }
            return redirect()->route('payment-gateway.pay', $invoice->id)
                ->with('error', 'Tagihan ini telah dibatalkan atau tidak dapat dibayar melalui portal.');
        }

        if ($cutiBlockMsg = app(\App\Services\CutiBillingService::class)->paymentBlockMessage($invoice->customer)) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $cutiBlockMsg], 422);
            }
            return redirect()->route('payment-gateway.pay', $invoice->id)
                ->with('error', $cutiBlockMsg);
        }

        if ($invoice->status === 'paid' || $invoice->remaining <= 0) {
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'paid' => true, 'message' => 'Tagihan ini sudah lunas.']);
            }
            return back()->with('info', 'Tagihan ini sudah lunas.');
        }

        $amount = (int) round($invoice->remaining);
        $channels = $this->pgService->getAvailableChannels($invoice->company_id, $amount);
        $allowedCodes = collect($channels)->pluck('code')->map(fn ($c) => strtoupper(trim((string) $c)))->filter()->values()->all();
        $defaultChannel = $allowedCodes[0] ?? 'BRIVA';
        $channel = !empty($validated['channel']) ? strtoupper(trim((string) $validated['channel'])) : $defaultChannel;

        if (!empty($allowedCodes) && !in_array($channel, $allowedCodes, true)) {
            $msg = 'Saluran pembayaran yang dipilih tidak tersedia atau sudah nonaktif.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->route('payment-gateway.pay', $invoice->id)
                ->with('payment_error', $msg)
                ->with('payment_error_channel', $channel);
        }

        $result = $this->pgService->createPaymentTransaction($invoice, $channel);

        if ($request->wantsJson()) {
            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if (!($result['success'] ?? false)) {
            return redirect()
                ->route('payment-gateway.pay', $invoice->id)
                ->with('payment_error', $result['error'] ?? 'Gagal membuat transaksi pembayaran. Silakan pilih saluran pembayaran lain.')
                ->with('payment_error_channel', $result['channel_code'] ?? $channel);
        }

        return redirect()->route('payment-gateway.pay', $invoice->id);
    }

    /**
     * Reseller Top Up Saldo Mandiri Otomatis
     */
    public function topUpReseller(Request $request)
    {
        $user = auth()->user();
        $reseller = Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
        if (!$reseller) {
            $customer = \App\Models\Customer::withoutGlobalScopes()->where('user_id', $user->id)->first(['id']);
            if ($customer) {
                $reseller = Reseller::withoutGlobalScopes()->where('customer_id', $customer->id)->first();
            }
        }

        if (!$reseller) {
            return back()->with('error', 'Akun Anda tidak terdaftar sebagai reseller.');
        }

        if (!$reseller->is_active || in_array(strtolower((string) $reseller->status), ['pending', 'rejected', 'suspended'], true)) {
            return back()->with('error', 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.');
        }

        $minDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($reseller);
        $maxDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMax($reseller);
        $belowMinMessage = \App\Support\ResellerDepositPolicy::buildBelowMinMessage($reseller);

        $validated = $request->validate([
            'amount' => "required|integer|min:{$minDeposit}|max:{$maxDeposit}",
            'channel' => 'nullable|string|max:30',
        ], [
            'amount.integer' => 'Nominal pengisian saldo harus berupa bilangan bulat Rupiah.',
            'amount.min' => $belowMinMessage,
            'amount.max' => 'Maksimal pengisian saldo per transaksi adalah Rp ' . number_format($maxDeposit, 0, ',', '.') . '.',
        ]);

        $resellerCompanyId = (int) ($reseller->company_id ?: ($user->company_id ?: 1));
        $channels = $this->pgService->getAvailableChannels($resellerCompanyId, (int) $validated['amount']);
        $allowedCodes = collect($channels)->pluck('code')->map(fn ($c) => strtoupper(trim((string) $c)))->filter()->values()->all();
        $requestedChannel = !empty($validated['channel']) ? strtoupper(trim((string) $validated['channel'])) : null;

        if ($requestedChannel !== null && !empty($allowedCodes) && !in_array($requestedChannel, $allowedCodes, true)) {
            return back()->withErrors([
                'channel' => "Saluran pembayaran '{$requestedChannel}' sedang tidak aktif atau tidak tersedia.",
            ])->withInput();
        }

        $channel = $requestedChannel ?: ($channels[0]['code'] ?? 'BRIVA');

        try {
            $result = $this->pgService->createResellerTopUp($reseller, (float) $validated['amount'], $channel);
        } catch (\Throwable $e) {
            Log::error('[PaymentGateway] Reseller top-up failed: ' . $e->getMessage());
            return back()->with('error', 'Gagal memproses pengisian saldo: ' . $e->getMessage());
        }

        if (!($result['success'] ?? false)) {
            if (!empty($result['invoice_id'])) {
                return redirect()
                    ->route('payment-gateway.pay', $result['invoice_id'])
                    ->with('payment_error', $result['error'] ?? 'Gagal membuat transaksi top up. Silakan coba saluran pembayaran lain.')
                    ->with('payment_error_channel', $result['channel_code'] ?? $channel);
            }
            return back()->with('error', $result['error'] ?? 'Gagal membuat transaksi top up. Silakan coba saluran pembayaran lain.');
        }

        // Redirect langsung ke halaman pembayaran untuk invoice yang baru dibuat
        $invoiceId = $result['invoice_id'] ?? (!empty($result['reference']) ? Invoice::withoutGlobalScopes()->where('payment_ref', $result['reference'])->value('id') : null);
        if ($invoiceId) {
            return redirect()->route('payment-gateway.pay', $invoiceId);
        }

        return redirect()->route('client-area.dashboard')->with('success', 'Transaksi top up telah dibuat. Silakan lakukan pembayaran.');
    }

    /**
     * Siapkan data invoice lengkap dengan sisa tagihan (remaining) & total sudah dibayar (total_paid)
     * untuk tampilan checkout Pay.vue agar sinkron dengan nominal yang ditagihkan ke Payment Gateway.
     */
    protected function serializeInvoiceForPay(Invoice $invoice, bool $maskPrivateDetails = false): array
    {
        $invoice->loadMissing([
            'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['package' => fn ($p) => $p->withoutGlobalScopes()]),
            'payments' => fn ($q) => $q->withoutGlobalScopes(),
        ]);

        if (!$maskPrivateDetails) {
            $invoice->loadMissing(['customer.reseller', 'reseller.user', 'reseller.customer']);
        }

        $totalPaid = (int) $invoice->total_paid;
        $pendingAmount = (int) round($invoice->payments->where('status', 'pending')->sum('amount'));
        $remaining = (int) $invoice->remaining;

        if ($maskPrivateDetails) {
            $phone = (string) ($invoice->customer?->phone ?? '');
            $maskedPhone = strlen($phone) >= 6
                ? substr($phone, 0, 2) . str_repeat('*', max(4, strlen($phone) - 5)) . substr($phone, -3)
                : '';

            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'period_label' => $invoice->period_label,
                'amount' => (int) round($invoice->amount),
                'total_paid' => $totalPaid,
                'pending_amount' => $pendingAmount,
                'remaining' => $remaining,
                'status' => $invoice->status,
                'issued_date' => $invoice->issued_date,
                'due_date' => $invoice->due_date,
                'payment_channel' => $invoice->payment_channel,
                'payment_ref' => $invoice->payment_ref,
                'is_reseller_balance' => (bool) $invoice->is_reseller_balance,
                'customer' => $invoice->customer ? [
                    'id' => $invoice->customer->id,
                    'name' => $invoice->customer->name,
                    'customer_code' => $invoice->customer->customer_code,
                    'phone' => $maskedPhone,
                    'package' => $invoice->customer->package ? [
                        'name' => $invoice->customer->package->name,
                    ] : null,
                ] : null,
            ];
        }

        $arr = $invoice->toArray();
        $arr['total_paid'] = $totalPaid;
        $arr['pending_amount'] = $pendingAmount;
        $arr['remaining'] = $remaining;
        $arr['period_label'] = $invoice->period_label;

        return $arr;
    }

    /**
     * Render halaman pembayaran (dipakai bersama oleh route auth & public signed route).
     */
    protected function renderPayPage(Request $request, Invoice $invoice, bool $isPublicGuest = false)
    {
        $relations = [
            'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['package' => fn ($p) => $p->withoutGlobalScopes()]),
            'payments' => fn ($q) => $q->withoutGlobalScopes(),
        ];
        if (!$isPublicGuest) {
            $relations['customer.reseller'] = fn ($q) => $q->withoutGlobalScopes();
            $relations['reseller'] = fn ($q) => $q->withoutGlobalScopes()->with(['user', 'customer']);
        }
        $invoice->load($relations);

        $amount = (int) round(max(0, $invoice->remaining));
        $publicConfig = $this->pgService->getPublicConfig($invoice->company_id);
        $channels = $this->pgService->getAvailableChannels($invoice->company_id, $amount);
        $defaultChannel = $channels[0]['code'] ?? 'BRIVA';

        $payload = json_decode((string) ($invoice->payment_gateway_payload ?? '{}'), true);
        if (!is_array($payload)) {
            $payload = [];
        }

        // Recreating a sandbox fallback or expired transaction must keep the
        // customer's selected channel rather than resetting it to the first one.
        $availableCodes = collect($channels)->pluck('code')->all();
        $storedChannel = strtoupper(trim((string) ($payload['channel_code'] ?? $invoice->payment_channel ?? '')));
        $selectedChannel = in_array($storedChannel, $availableCodes, true) ? $storedChannel : $defaultChannel;

        $flashError = session('payment_error');
        $flashErrorChannel = session('payment_error_channel');

        $signedReturnUrl = $isPublicGuest
            ? URL::temporarySignedRoute('payment-gateway.public-pay', now()->addMinutes(60), ['invoice' => $invoice->id])
            : null;

        if (!in_array($invoice->status, ['paid', 'cancelled'], true) && $amount > 0 && empty($flashError)) {
            $payloadProvider = (string) ($payload['provider'] ?? '');
            $payloadAmount = isset($payload['amount']) ? (int) round((float) $payload['amount']) : 0;
            $needsCreate = empty($payload)
                || $payloadProvider === ''
                || ($payload['success'] ?? true) === false
                || ($payloadProvider === 'simulator' && $publicConfig['is_production'])
                || ($publicConfig['provider'] !== 'none' && $payloadProvider !== $publicConfig['provider'])
                || ($payloadAmount > 0 && $payloadAmount !== $amount)
                || (!empty($payload['expired_time']) && (int) $payload['expired_time'] < time());

            if ($needsCreate) {
                $payload = $this->pgService->createPaymentTransaction($invoice, $selectedChannel, $signedReturnUrl);
                $invoice->refresh();
                $invoice->load($relations);
            }
        }

        if (!empty($flashError)) {
            $payload['error'] = $flashError;
            if (!empty($flashErrorChannel)) {
                $payload['channel_code'] = $flashErrorChannel;
            }
        }

        $invCompany = $invoice->company_id ? \App\Models\Company::find($invoice->company_id) : null;
        $paymentBanks = !$invoice->is_reseller_balance
            ? \App\Http\Controllers\CustomerIsolationController::resolveOfficialBanks($invCompany)
            : [];
        $companyName = $invCompany
            ? ($invCompany->brand_name ?: $invCompany->name)
            : \App\Models\Setting::get('company_name', config('app.name', 'VIRUZS'));
        $companyPhone = $invCompany
            ? ($invCompany->phone ?: \App\Models\Setting::get('company_phone', ''))
            : \App\Models\Setting::get('company_phone', '');

        $props = [
            'invoice' => $this->serializeInvoiceForPay($invoice, $isPublicGuest),
            'channels' => $channels,
            'paymentData' => $payload,
            'config' => $publicConfig,
            'isPublicGuest' => $isPublicGuest,
            'paymentBanks' => $paymentBanks,
            'companyName' => $companyName,
            'companyPhone' => $companyPhone,
        ];

        if ($isPublicGuest) {
            $props['checkoutUrl'] = URL::temporarySignedRoute('payment-gateway.public-checkout', now()->addMinutes(60), ['invoice' => $invoice->id]);
            $props['checkStatusUrl'] = URL::temporarySignedRoute('payment-gateway.public-check-status', now()->addMinutes(60), ['invoice' => $invoice->id]);
            $props['backUrl'] = route('customer.isolated', ['q' => $invoice->customer?->customer_code]);
        }

        return Inertia::render('PaymentGateway/Pay', $props);
    }

    /**
     * Halaman Pembayaran / Checkout (User Terautentikasi)
     */
    public function pay(Request $request, int $invoice)
    {
        $inv = Invoice::withoutGlobalScopes()->findOrFail($invoice);
        $this->authorizeInvoiceAccess($request, $inv);
        return $this->renderPayPage($request, $inv, false);
    }

    /**
     * Halaman Pembayaran Publik via Temporary Signed URL (khusus tagihan pelanggan dari /isolir & cek tagihan).
     */
    public function publicPay(Request $request, int $invoice)
    {
        $inv = Invoice::withoutGlobalScopes()->with([
            'customer.package',
            'payments' => fn ($q) => $q->withoutGlobalScopes(),
        ])->findOrFail($invoice);
        \App\Support\CompanyDomain::assertCompanyId($inv->company_id, $request);
        if ($inv->is_reseller_balance || !$inv->customer_id) {
            abort(403, 'Tautan pembayaran publik hanya berlaku untuk tagihan pelanggan internet.');
        }

        return $this->renderPayPage($request, $inv, true);
    }

    /**
     * Ganti saluran pembayaran dari halaman publik (Temporary Signed URL).
     */
    public function publicCheckout(Request $request, int $invoice)
    {
        $inv = Invoice::withoutGlobalScopes()->with([
            'customer',
            'payments' => fn ($q) => $q->withoutGlobalScopes(),
        ])->findOrFail($invoice);
        \App\Support\CompanyDomain::assertCompanyId($inv->company_id, $request);
        if ($inv->is_reseller_balance || !$inv->customer_id) {
            abort(403, 'Tautan pembayaran publik hanya berlaku untuk tagihan pelanggan internet.');
        }

        $validated = $request->validate([
            'channel' => 'nullable|string|max:30',
        ]);

        $signedPayUrl = URL::temporarySignedRoute('payment-gateway.public-pay', now()->addMinutes(60), ['invoice' => $inv->id]);

        if ($inv->status === 'cancelled' || str_starts_with(strtoupper((string) $inv->invoice_number), 'INV-MIG-')) {
            return redirect()->to($signedPayUrl)->with('error', 'Tagihan ini telah dibatalkan atau tidak dapat dibayar.');
        }
        if ($cutiBlockMsg = app(\App\Services\CutiBillingService::class)->paymentBlockMessage($inv->customer)) {
            return redirect()->to($signedPayUrl)->with('error', $cutiBlockMsg);
        }
        if ($inv->status === 'paid' || $inv->remaining <= 0) {
            return redirect()->to($signedPayUrl)->with('info', 'Tagihan ini sudah lunas.');
        }

        $amount = (int) round($inv->remaining);
        $channels = $this->pgService->getAvailableChannels($inv->company_id, $amount);
        $allowedCodes = collect($channels)->pluck('code')->map(fn ($c) => strtoupper(trim((string) $c)))->filter()->values()->all();
        $defaultChannel = $allowedCodes[0] ?? 'BRIVA';
        $channel = !empty($validated['channel']) ? strtoupper(trim((string) $validated['channel'])) : $defaultChannel;

        if (!empty($allowedCodes) && !in_array($channel, $allowedCodes, true)) {
            return redirect()
                ->to($signedPayUrl)
                ->with('payment_error', 'Saluran pembayaran yang dipilih tidak tersedia.')
                ->with('payment_error_channel', $channel);
        }

        $result = $this->pgService->createPaymentTransaction($inv, $channel, $signedPayUrl);

        if (!($result['success'] ?? false)) {
            return redirect()
                ->to($signedPayUrl)
                ->with('payment_error', $result['error'] ?? 'Gagal membuat transaksi pembayaran. Silakan pilih saluran pembayaran lain.')
                ->with('payment_error_channel', $result['channel_code'] ?? $channel);
        }

        return redirect()->to($signedPayUrl);
    }

    /**
     * Cek status pembayaran dari halaman publik (Temporary Signed URL).
     */
    public function publicCheckStatus(Request $request, int $invoice)
    {
        $inv = Invoice::withoutGlobalScopes()->findOrFail($invoice);
        \App\Support\CompanyDomain::assertCompanyId($inv->company_id, $request);
        if ($inv->is_reseller_balance || !$inv->customer_id) {
            abort(403, 'Tautan pembayaran publik hanya berlaku untuk tagihan pelanggan internet.');
        }

        if ($inv->status === 'cancelled') {
            return response()->json(['paid' => false, 'status' => 'CANCELLED', 'message' => 'Tagihan ini telah dibatalkan.'], 422);
        }

        if ($inv->status === 'paid') {
            return response()->json(['paid' => true, 'status' => '00', 'message' => 'Tagihan ini sudah lunas.']);
        }

        $config = $this->pgService->getConfig($inv->company_id);
        if (($config['provider'] ?? 'none') === 'duitku') {
            $result = $this->pgService->checkDuitkuTransactionStatus($inv);
        } else {
            $result = [
                'paid' => false,
                'status' => 'PENDING',
                'message' => 'Status pembayaran masih menunggu konfirmasi otomatis dari gateway.',
            ];
        }

        return response()->json($result);
    }

    /**
     * Cek status pembayaran langsung ke API Payment Gateway (Duitku /transactionStatus)
     */
    public function checkStatus(Request $request, int $invoice)
    {
        $inv = Invoice::withoutGlobalScopes()->findOrFail($invoice);
        $this->authorizeInvoiceAccess($request, $inv);
        $invoice = $inv;
        if ($invoice->status === 'cancelled') {
            if ($request->wantsJson()) {
                return response()->json(['paid' => false, 'status' => 'CANCELLED', 'message' => 'Tagihan ini telah dibatalkan.'], 422);
            }
            return redirect()->route('payment-gateway.pay', $invoice->id)->with('error', 'Tagihan ini telah dibatalkan.');
        }
        if ($invoice->status === 'paid') {
            if ($request->wantsJson()) {
                return response()->json(['paid' => true, 'status' => '00', 'message' => 'Tagihan ini sudah lunas.']);
            }
            return redirect()->route('payment-gateway.pay', $invoice->id)->with('success', 'Tagihan ini sudah lunas.');
        }

        $config = $this->pgService->getConfig($invoice->company_id);
        if (($config['provider'] ?? 'none') === 'duitku') {
            $result = $this->pgService->checkDuitkuTransactionStatus($invoice);
        } else {
            $result = [
                'paid' => false,
                'status' => 'PENDING',
                'message' => 'Status pembayaran masih menunggu konfirmasi otomatis dari gateway.',
            ];
        }

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('payment-gateway.pay', $invoice->id)
            ->with(($result['paid'] ?? false) ? 'success' : 'info', $result['message'] ?? 'Status pembayaran diperiksa.');
    }

    /**
     * Ekstrak nomor invoice murni dari merchantOrderId seperti "INV-202612-1494-1796738808"
     */
    protected function extractInvoiceNumber(?string $orderId): ?string
    {
        if (!$orderId) {
            return null;
        }
        $clean = trim($orderId);
        // Hapus akhiran timestamp unix (-1796738808) tanpa memotong tanda '-' milik nomor invoice
        $stripped = preg_replace('/-\d{9,12}$/', '', $clean);
        return $stripped ?: $clean;
    }

    /**
     * Cari Invoice secara akurat berdasarkan reference / merchantOrderId / invoice_number
     */
    protected function findInvoiceByGatewayRefs(?string $reference, ?string $orderId = null): ?Invoice
    {
        $refs = array_values(array_filter(array_unique([
            $reference ? trim($reference) : null,
            $orderId ? trim($orderId) : null,
        ])));

        $invNumber = $this->extractInvoiceNumber($orderId ?: $reference);

        if (empty($refs) && !$invNumber) {
            return null;
        }

        return Invoice::withoutGlobalScopes()
            ->where(function ($q) use ($refs, $invNumber, $orderId) {
                if (!empty($refs)) {
                    $q->whereIn('payment_ref', $refs);
                }
                if ($invNumber) {
                    $q->orWhere('invoice_number', $invNumber);
                }
                if ($orderId && strlen(trim($orderId)) >= 5) {
                    $escapedOrder = addcslashes(trim($orderId), '%_\\');
                    $q->orWhere('payment_gateway_payload', 'like', '%"' . $escapedOrder . '"%');
                }
            })
            ->first();
    }

    /**
     * Cari Order Pembelian Voucher Hotspot berdasarkan reference / merchantOrderId / order_number
     */
    protected function findHotspotOrderByGatewayRefs(?string $reference, ?string $orderId = null): ?HotspotVoucherOrder
    {
        $refs = array_values(array_filter(array_unique([
            $reference ? trim($reference) : null,
            $orderId ? trim($orderId) : null,
        ])));

        $orderNumber = $this->extractInvoiceNumber($orderId ?: $reference);
        if (empty($refs) && !$orderNumber) {
            return null;
        }

        return HotspotVoucherOrder::query()
            ->where(function ($q) use ($refs, $orderNumber, $orderId) {
                if (!empty($refs)) {
                    $q->whereIn('payment_ref', $refs);
                }
                if ($orderNumber) {
                    $q->orWhere('order_number', $orderNumber);
                }
                if ($orderId && strlen(trim($orderId)) >= 5) {
                    $escapedOrder = addcslashes(trim($orderId), '%_\\');
                    $q->orWhere('payment_payload', 'like', '%"' . $escapedOrder . '"%');
                }
            })
            ->first();
    }

    /**
     * Terapkan pelunasan webhook untuk Invoice ataupun HotspotVoucherOrder.
     */
    protected function settleWebhookTarget(
        ?Invoice $prematchedInvoice,
        ?HotspotVoucherOrder $prematchedOrder,
        ?string $reference,
        ?string $orderId,
        array $payload
    ): bool {
        $invoice = $prematchedInvoice ?: $this->findInvoiceByGatewayRefs($reference, $orderId);
        if ($invoice) {
            return $this->pgService->settleInvoice($invoice, $payload);
        }

        $hotspotOrder = $prematchedOrder ?: $this->findHotspotOrderByGatewayRefs($reference, $orderId);
        if ($hotspotOrder) {
            $this->pgService->settleHotspotOrder($hotspotOrder, $payload);
            return true;
        }

        return false;
    }

    /**
     * Webhook Callback dari Payment Gateway (Tripay, Midtrans, Xendit, Duitku, iPaymu, Paydisini, Mayar, dll)
     */
    public function callback(Request $request)
    {
        Log::info('[PaymentGateway Webhook] Received:', $request->all());

        $data = $request->all();
        $nestedData = is_array($data['data'] ?? null) ? $data['data'] : [];
        $refCandidate = $data['reference'] ?? $request->reference ?? $request->transaction_id ?? $request->pay_id ?? $request->trx_id ?? ($nestedData['id'] ?? null) ?? ($data['id'] ?? null);
        $orderCandidate = $data['merchantOrderId'] ?? $data['merchant_ref'] ?? $request->order_id ?? $request->external_id ?? $request->unique_code ?? null;
        $companyId = null;

        $matchedInvoice = $this->findInvoiceByGatewayRefs(
            is_scalar($refCandidate) ? (string) $refCandidate : null,
            is_scalar($orderCandidate) ? (string) $orderCandidate : null
        );
        $matchedOrder = null;
        if ($matchedInvoice) {
            $companyId = $matchedInvoice->company_id;
        } else {
            $matchedOrder = $this->findHotspotOrderByGatewayRefs(
                is_scalar($refCandidate) ? (string) $refCandidate : null,
                is_scalar($orderCandidate) ? (string) $orderCandidate : null
            );
            if ($matchedOrder) {
                $companyId = $matchedOrder->company_id;
            }
        }

        $config = $this->pgService->getConfig($companyId);
        $provider = $config['provider'];

        $scalar = static fn (mixed $v, string $default = ''): string => is_scalar($v) ? trim((string) $v) : $default;

        // 1. Validasi Tripay Callback
        if ($provider === 'tripay') {
            $callbackSignature = $scalar($request->header('X-Callback-Signature'));
            $privateKey = $scalar($config['private_key'] ?? '');
            $json = $request->getContent();
            $signature = hash_hmac('sha256', $json, $privateKey);

            if ($privateKey === '' || $callbackSignature === '' || !hash_equals($signature, $callbackSignature)) {
                Log::warning('[PaymentGateway Webhook] Tripay invalid signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            $merchantRef = $scalar($data['merchant_ref'] ?? '');
            $reference = $scalar($data['reference'] ?? '');
            $status = strtoupper($scalar($data['status'] ?? ''));

            if ($status === 'PAID') {
                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $reference, $merchantRef, [
                    'channel' => $scalar($data['payment_method'] ?? '', 'QRIS'),
                    'reference' => $reference !== '' ? $reference : $merchantRef,
                    'paid_amount' => $data['total_amount'] ?? $data['amount_received'] ?? null,
                ])) {
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 2. Validasi Midtrans Callback
        if ($provider === 'midtrans') {
            $orderId = $scalar($request->input('order_id'));
            $statusCode = $scalar($request->input('status_code'));
            $grossAmount = $scalar($request->input('gross_amount'));
            $serverKey = $scalar($config['api_key'] ?? '');
            $inputSignature = $scalar($request->input('signature_key'));

            $signature = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
            if ($serverKey === '' || $inputSignature === '' || !hash_equals($signature, $inputSignature)) {
                Log::warning('[PaymentGateway Webhook] Midtrans invalid signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            $transactionStatus = $scalar($request->input('transaction_status'));
            $fraudStatus = strtolower($scalar($request->input('fraud_status'), 'accept'));
            if ($transactionStatus === 'settlement' || ($transactionStatus === 'capture' && $fraudStatus === 'accept')) {
                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $orderId, $orderId, [
                    'channel' => $scalar($request->input('payment_type'), 'QRIS'),
                    'reference' => $scalar($request->input('transaction_id'), $orderId),
                    'paid_amount' => is_numeric($grossAmount) ? (float) $grossAmount : null,
                ])) {
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 3. Validasi Xendit Callback
        if ($provider === 'xendit') {
            $xenditToken = $scalar($request->header('x-callback-token'));
            $expectedToken = $scalar($config['callback_token'] ?: ($config['private_key'] ?? ''));

            if ($expectedToken === '' || $xenditToken === '' || !hash_equals($expectedToken, $xenditToken)) {
                Log::warning('[PaymentGateway Webhook] Xendit invalid token');
                return response()->json(['success' => false, 'message' => 'Invalid callback token'], 403);
            }

            $status = strtoupper($scalar($request->input('status')));
            if ($status === 'PAID') {
                $externalId = $scalar($request->input('external_id'));
                $xenditId = $scalar($request->input('id'));
                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $xenditId, $externalId, [
                    'channel' => $scalar($request->input('payment_method'), 'XENDIT'),
                    'reference' => $xenditId !== '' ? $xenditId : $externalId,
                    'paid_amount' => $request->input('paid_amount') ?? $request->input('amount'),
                ])) {
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 4. Validasi Duitku Callback
        if ($provider === 'duitku') {
            $merchantOrderId = $scalar($request->input('merchantOrderId'));
            $amountRaw = $scalar($request->input('amount'));
            $resultCode = $scalar($request->input('resultCode'));
            $signature = strtolower($scalar($request->input('signature')));

            if ($merchantOrderId === '' || $amountRaw === '' || $signature === '' || empty($config['api_key'])) {
                Log::warning('[PaymentGateway Webhook] Duitku incomplete payload');
                return response()->json(['success' => false, 'message' => 'Incomplete payload'], 400);
            }

            $expectedRaw = md5($config['merchant_id'] . $amountRaw . $merchantOrderId . $config['api_key']);
            $amountIntStr = (string) (int) round((float) $amountRaw);
            $expectedInt = md5($config['merchant_id'] . $amountIntStr . $merchantOrderId . $config['api_key']);

            if (!hash_equals($expectedRaw, $signature) && !hash_equals($expectedInt, $signature)) {
                Log::warning('[PaymentGateway Webhook] Duitku invalid signature', [
                    'merchantOrderId' => $merchantOrderId,
                    'amount' => $amountRaw,
                ]);
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            if ($resultCode === '00') {
                $reference = $scalar($request->input('reference'));
                $rawCode = strtoupper($scalar($request->input('paymentCode'), 'DUITKU'));
                $catalog = $this->pgService->getDuitkuChannelCatalog();
                $friendlyChannel = $catalog[$rawCode]['code'] ?? $rawCode;

                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $reference, $merchantOrderId, [
                    'channel' => $friendlyChannel,
                    'reference' => $reference !== '' ? $reference : $merchantOrderId,
                    'paid_amount' => is_numeric($amountRaw) ? (float) $amountRaw : null,
                ])) {
                    return response()->json(['success' => true]);
                }

                Log::warning('[PaymentGateway Webhook] Duitku paid callback but target not found', [
                    'merchantOrderId' => $merchantOrderId,
                    'reference' => $reference,
                ]);
            }

            return response()->json(['success' => true]);
        }

        // 5. Validasi iPaymu Callback (Wajib verifikasi callback token / signature)
        if ($provider === 'ipaymu') {
            $expectedToken = $scalar($config['callback_token'] ?: ($config['api_key'] ?? ''));
            $receivedToken = $scalar(
                $request->header('x-callback-token')
                    ?: $request->header('signature')
                    ?: $request->input('signature')
            );
            $rawBodySig = $expectedToken !== '' ? hash_hmac('sha256', $request->getContent(), $expectedToken) : '';

            $isValid = $expectedToken !== '' && $receivedToken !== '' && (
                hash_equals($expectedToken, $receivedToken)
                || hash_equals($rawBodySig, $receivedToken)
            );
            if (!$isValid) {
                Log::warning('[PaymentGateway Webhook] iPaymu invalid/missing signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            $status = strtolower($scalar($request->input('status')));
            if ($status === 'berhasil') {
                $trxId = $scalar($request->input('trx_id') ?: $request->input('sid'));
                $reference = $scalar($request->input('reference'));
                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $trxId, $reference, [
                    'channel' => $scalar($request->input('channel'), 'IPAYMU'),
                    'reference' => $trxId !== '' ? $trxId : $reference,
                    'paid_amount' => $request->input('total') ?? $request->input('amount'),
                ])) {
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 6. Validasi Paydisini Callback
        if ($provider === 'paydisini') {
            $uniqueCode = $scalar($request->input('unique_code'));
            $status = $scalar($request->input('status'));
            $signature = $scalar($request->input('signature'));
            $apiKey = $scalar($config['api_key'] ?? '');

            $expectedSignature = md5($apiKey . $uniqueCode . 'Callback');
            if ($apiKey === '' || $signature === '' || !hash_equals($expectedSignature, $signature)) {
                Log::warning('[PaymentGateway Webhook] Paydisini invalid signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            if ($status === 'Success') {
                $payId = $scalar($request->input('pay_id'));
                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $payId, $uniqueCode, [
                    'channel' => $scalar($request->input('service_name'), 'PAYDISINI'),
                    'reference' => $payId !== '' ? $payId : $uniqueCode,
                    'paid_amount' => $request->input('amount'),
                ])) {
                    return response()->json(['success' => true, 'message' => 'Payment settled']);
                }
            }

            return response()->json(['success' => true]);
        }

        // 7. Validasi Mayar Callback (Wajib verifikasi webhook token / signature)
        if ($provider === 'mayar') {
            $expectedToken = $scalar($config['callback_token'] ?: ($config['private_key'] ?? ''));
            $receivedToken = $scalar(
                $request->header('x-callback-token')
                    ?: $request->header('x-mayar-signature')
                    ?: $request->header('x-webhook-token')
            );
            $rawBodySig = $expectedToken !== '' ? hash_hmac('sha256', $request->getContent(), $expectedToken) : '';

            $isValid = $expectedToken !== '' && $receivedToken !== '' && (
                hash_equals($expectedToken, $receivedToken)
                || hash_equals($rawBodySig, $receivedToken)
            );
            if (!$isValid) {
                Log::warning('[PaymentGateway Webhook] Mayar invalid/missing webhook token');
                return response()->json(['success' => false, 'message' => 'Invalid webhook token'], 403);
            }

            $event = $scalar($request->input('event'));
            if (in_array($event, ['payment.received', 'payment.success'], true)) {
                $payloadData = is_array($request->input('data')) ? $request->input('data') : [];
                $id = $scalar($payloadData['id'] ?? '');
                if ($this->settleWebhookTarget($matchedInvoice, $matchedOrder, $id, null, [
                    'channel' => 'MAYAR',
                    'reference' => $id,
                    'paid_amount' => $payloadData['amount'] ?? null,
                ])) {
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 8. Tolak webhook bila provider tidak aktif / tidak dikenal (cegah pelunasan palsu tanpa verifikasi)
        Log::warning('[PaymentGateway Webhook] Rejected callback for unsupported/inactive provider', [
            'provider' => $provider,
        ]);

        return response()->json(['success' => false, 'message' => 'Unsupported or unconfigured payment gateway provider'], 403);
    }

    /**
     * Konfirmasi Pembayaran Instan (HANYA untuk mode Sandbox / Simulator — DIBLOKIR di Production!)
     */
    public function simulateSuccess(Request $request, int $invoice)
    {
        $invoice = Invoice::withoutGlobalScopes()->findOrFail($invoice);
        $this->authorizeInvoiceAccess($request, $invoice);

        $user = $request->user();
        $role = strtolower(trim((string) ($user?->role ?? '')));
        $isAdmin = $user && (
            (method_exists($user, 'isAdmin') && $user->isAdmin())
            || in_array($role, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
        );

        if (!$isAdmin) {
            abort(403, 'Hanya Administrator yang diizinkan menjalankan simulasi pembayaran sandbox.');
        }

        $publicConfig = $this->pgService->getPublicConfig($invoice->company_id);
        if (($publicConfig['provider'] ?? 'none') === 'none' || $publicConfig['is_production']) {
            Log::warning('[PaymentGateway] Blocked simulateSuccess attempt in production or disabled PG', [
                'invoice_id' => $invoice->id,
                'user_id' => auth()->id(),
                'ip' => $request->ip(),
            ]);
            abort(403, 'Simulasi pembayaran tidak diizinkan saat Payment Gateway nonaktif atau berada pada mode Production.');
        }

        $channel = $request->input('channel', $invoice->payment_channel ?? 'QRIS');

        $success = $this->pgService->settleInvoice($invoice, [
            'channel' => $channel,
            'reference' => $invoice->payment_ref ?: ('SIM-' . time()),
        ]);

        if ($success) {
            $isReseller = $invoice->is_reseller_balance;
            $isTopUp = str_contains(strtolower($invoice->notes ?? ''), 'top up') 
                    || str_contains(strtolower($invoice->notes ?? ''), 'isi saldo');

            if ($isReseller && $isTopUp) {
                return redirect()->route('client-area.dashboard')->with('success', 'Pembayaran berhasil! Saldo dompet Anda otomatis bertambah Rp ' . number_format($invoice->amount, 0, ',', '.') . '.');
            } elseif ($isReseller) {
                return redirect()->route('client-area.dashboard')->with('success', 'Pembayaran kasbon berhasil! Tagihan kasbon Anda telah lunas.');
            } else {
                return redirect()->route('customer-area.billing')->with('success', 'Pembayaran berhasil! Tagihan internet Anda telah lunas dan layanan aktif.');
            }
        }

        return back()->with('error', 'Gagal memproses verifikasi pembayaran.');
    }
}
