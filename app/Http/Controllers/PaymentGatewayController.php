<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Reseller;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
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
        $isPortalOnlyRole = in_array($role, ['customer', 'reseller', 'biller', 'affiliate', 'pelanggan'], true);
        $isAdmin = (method_exists($user, 'isAdmin') && $user->isAdmin())
            || in_array($role, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin']));

        if ($isAdmin || !$isPortalOnlyRole) {
            return;
        }

        $allowedCustomerIds = [];
        if ($user->customer) {
            $allowedCustomerIds[] = (int) $user->customer->id;
        }

        foreach (\App\Models\Customer::withoutGlobalScopes()->where('user_id', $user->id)->pluck('id') as $cid) {
            $allowedCustomerIds[] = (int) $cid;
        }

        if (!empty($user->email)) {
            foreach (\App\Models\Customer::withoutGlobalScopes()->where('email', $user->email)->pluck('id') as $cid) {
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

        $invoice = Invoice::with('customer.reseller')->findOrFail($validated['invoice_id']);
        $this->authorizeInvoiceAccess($request, $invoice);

        if ($invoice->status === 'paid') {
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'paid' => true, 'message' => 'Tagihan ini sudah lunas.']);
            }
            return back()->with('info', 'Tagihan ini sudah lunas.');
        }

        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $channels = $this->pgService->getAvailableChannels($invoice->company_id, $amount);
        $defaultChannel = $channels[0]['code'] ?? 'BRIVA';
        $channel = $validated['channel'] ?: $defaultChannel;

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
        $reseller = Reseller::where('user_id', $user->id)->first()
            ?: ($user->customer?->reseller);

        if (!$reseller) {
            return back()->with('error', 'Akun Anda tidak terdaftar sebagai reseller.');
        }

        if (!$reseller->is_active || $reseller->status === 'pending') {
            return back()->with('error', 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.');
        }

        $minDeposit = $reseller->isMaster()
            ? (int) \App\Models\Setting::get('biller_min_deposit', \App\Models\Setting::get('master_reseller_min_deposit', 2000000))
            : (int) \App\Models\Setting::get('reseller_min_deposit', 20000);
        $maxDeposit = $reseller->isMaster() ? 50000000 : 10000000;

        $validated = $request->validate([
            'amount' => "required|numeric|min:{$minDeposit}|max:{$maxDeposit}",
            'channel' => 'nullable|string|max:20',
        ], [
            'amount.min' => 'Minimal pengisian saldo untuk ' . ($reseller->isMaster() ? 'Master Biller' : 'Mitra Loket') . ' adalah Rp ' . number_format($minDeposit, 0, ',', '.') . '.',
            'amount.max' => 'Maksimal pengisian saldo per transaksi adalah Rp ' . number_format($maxDeposit, 0, ',', '.') . '.',
        ]);

        $channels = $this->pgService->getAvailableChannels($user->company_id, (int) round((float) $validated['amount']));
        $channel = $validated['channel'] ?: ($channels[0]['code'] ?? 'BRIVA');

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
        $invoiceId = $result['invoice_id'] ?? (!empty($result['reference']) ? Invoice::where('payment_ref', $result['reference'])->value('id') : null);
        if ($invoiceId) {
            return redirect()->route('payment-gateway.pay', $invoiceId);
        }

        return redirect()->route('client-area.dashboard')->with('success', 'Transaksi top up telah dibuat. Silakan lakukan pembayaran.');
    }

    /**
     * Halaman Pembayaran / Checkout
     */
    public function pay(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($request, $invoice);
        $invoice->load(['customer.package', 'customer.reseller', 'reseller.user', 'reseller.customer']);

        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $publicConfig = $this->pgService->getPublicConfig($invoice->company_id);
        $channels = $this->pgService->getAvailableChannels($invoice->company_id, $amount);
        $defaultChannel = $channels[0]['code'] ?? 'BRIVA';

        $payload = json_decode((string) ($invoice->payment_gateway_payload ?? '{}'), true);
        if (!is_array($payload)) {
            $payload = [];
        }

        $flashError = session('payment_error');
        $flashErrorChannel = session('payment_error_channel');

        if ($invoice->status !== 'paid' && empty($flashError)) {
            $needsCreate = empty($payload)
                || empty($payload['provider'])
                || (($payload['provider'] ?? '') === 'simulator' && $publicConfig['is_production'])
                || (!empty($payload['expired_time']) && (int) $payload['expired_time'] < time());

            if ($needsCreate) {
                $payload = $this->pgService->createPaymentTransaction($invoice, $defaultChannel);
                $invoice->refresh();
            }
        }

        if (!empty($flashError)) {
            $payload['error'] = $flashError;
            if (!empty($flashErrorChannel)) {
                $payload['channel_code'] = $flashErrorChannel;
            }
        }

        return Inertia::render('PaymentGateway/Pay', [
            'invoice' => $invoice,
            'channels' => $channels,
            'paymentData' => $payload,
            'config' => $publicConfig,
        ]);
    }

    /**
     * Cek status pembayaran langsung ke API Payment Gateway (Duitku /transactionStatus)
     */
    public function checkStatus(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($request, $invoice);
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
                if ($orderId) {
                    $q->orWhere('payment_gateway_payload', 'like', '%' . $orderId . '%');
                }
            })
            ->first();
    }

    /**
     * Webhook Callback dari Payment Gateway (Tripay, Midtrans, Xendit, Duitku, iPaymu, Paydisini, Mayar, dll)
     */
    public function callback(Request $request)
    {
        Log::info('[PaymentGateway Webhook] Received:', $request->all());

        $data = $request->all();
        $refCandidate = $data['reference'] ?? $request->reference ?? $request->transaction_id ?? $request->pay_id ?? $request->trx_id ?? null;
        $orderCandidate = $data['merchantOrderId'] ?? $data['merchant_ref'] ?? $request->order_id ?? $request->external_id ?? $request->unique_code ?? null;
        $companyId = null;

        $matchedInvoice = $this->findInvoiceByGatewayRefs(
            is_scalar($refCandidate) ? (string) $refCandidate : null,
            is_scalar($orderCandidate) ? (string) $orderCandidate : null
        );
        if ($matchedInvoice) {
            $companyId = $matchedInvoice->company_id;
        }

        $config = $this->pgService->getConfig($companyId);
        $provider = $config['provider'];

        // 1. Validasi Tripay Callback
        if ($provider === 'tripay') {
            $callbackSignature = $request->header('X-Callback-Signature');
            $json = $request->getContent();
            $signature = hash_hmac('sha256', $json, $config['private_key']);

            if ($callbackSignature !== $signature) {
                Log::warning('[PaymentGateway Webhook] Tripay invalid signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            $merchantRef = $data['merchant_ref'] ?? null;
            $status = strtoupper($data['status'] ?? '');

            if ($status === 'PAID') {
                $invoice = Invoice::withoutGlobalScopes()
                    ->where('payment_ref', $data['reference'] ?? '')
                    ->orWhere('invoice_number', explode('-', $merchantRef)[0])
                    ->first();

                if ($invoice) {
                    $this->pgService->settleInvoice($invoice, [
                        'channel' => $data['payment_method'] ?? 'QRIS',
                        'reference' => $data['reference'] ?? $merchantRef,
                    ]);
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 2. Validasi Midtrans Callback
        if ($provider === 'midtrans') {
            $orderId = $request->order_id;
            $statusCode = $request->status_code;
            $grossAmount = $request->gross_amount;
            $serverKey = $config['api_key'];
            $inputSignature = $request->signature_key;

            $signature = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
            if ($inputSignature !== $signature) {
                Log::warning('[PaymentGateway Webhook] Midtrans invalid signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            $transactionStatus = $request->transaction_status;
            if ($transactionStatus === 'settlement' || $transactionStatus === 'capture') {
                $invoice = Invoice::withoutGlobalScopes()
                    ->where('payment_ref', $orderId)
                    ->orWhere('invoice_number', explode('-', $orderId)[0])
                    ->first();
                if ($invoice) {
                    $this->pgService->settleInvoice($invoice, [
                        'channel' => $request->payment_type ?? 'QRIS',
                        'reference' => $request->transaction_id ?? $orderId,
                    ]);
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 3. Validasi Xendit Callback
        if ($provider === 'xendit') {
            $xenditToken = $request->header('x-callback-token');
            $expectedToken = $config['callback_token'] ?: $config['private_key'];

            if (!empty($expectedToken) && $xenditToken !== $expectedToken) {
                Log::warning('[PaymentGateway Webhook] Xendit invalid token');
                return response()->json(['success' => false, 'message' => 'Invalid callback token'], 403);
            }

            $status = strtoupper($request->status ?? '');
            if ($status === 'PAID') {
                $externalId = $request->external_id;
                $invoice = Invoice::withoutGlobalScopes()
                    ->where('payment_ref', $request->id)
                    ->orWhere('payment_ref', $externalId)
                    ->orWhere('invoice_number', explode('-', $externalId)[0])
                    ->first();

                if ($invoice) {
                    $this->pgService->settleInvoice($invoice, [
                        'channel' => $request->payment_method ?? 'XENDIT',
                        'reference' => $request->id ?? $externalId,
                    ]);
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 4. Validasi Duitku Callback
        if ($provider === 'duitku') {
            $merchantOrderId = (string) ($request->input('merchantOrderId') ?? '');
            $amountRaw = (string) ($request->input('amount') ?? '');
            $resultCode = (string) ($request->input('resultCode') ?? '');
            $signature = strtolower((string) ($request->input('signature') ?? ''));

            if ($merchantOrderId === '' || $amountRaw === '' || $signature === '') {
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
                $invoice = $matchedInvoice ?: $this->findInvoiceByGatewayRefs(
                    (string) ($request->input('reference') ?? ''),
                    $merchantOrderId
                );

                if ($invoice) {
                    $rawCode = strtoupper((string) ($request->input('paymentCode') ?? 'DUITKU'));
                    $catalog = $this->pgService->getDuitkuChannelCatalog();
                    $friendlyChannel = $catalog[$rawCode]['code'] ?? $rawCode;

                    $this->pgService->settleInvoice($invoice, [
                        'channel' => $friendlyChannel,
                        'reference' => (string) ($request->input('reference') ?: $merchantOrderId),
                    ]);
                    return response()->json(['success' => true]);
                }

                Log::warning('[PaymentGateway Webhook] Duitku paid callback but invoice not found', [
                    'merchantOrderId' => $merchantOrderId,
                    'reference' => $request->input('reference'),
                ]);
            }

            return response()->json(['success' => true]);
        }

        // 5. Validasi iPaymu Callback
        if ($provider === 'ipaymu') {
            $status = strtolower($request->status ?? '');
            if ($status === 'berhasil') {
                $trxId = $request->trx_id ?? $request->sid;
                $invoice = Invoice::withoutGlobalScopes()
                    ->where('payment_ref', $trxId)
                    ->orWhere('payment_ref', $request->reference)
                    ->first();

                if ($invoice) {
                    $this->pgService->settleInvoice($invoice, [
                        'channel' => $request->channel ?? 'IPAYMU',
                        'reference' => $trxId,
                    ]);
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 6. Validasi Paydisini Callback
        if ($provider === 'paydisini') {
            $uniqueCode = $request->unique_code;
            $status = $request->status;
            $signature = $request->signature;

            $expectedSignature = md5($config['api_key'] . $uniqueCode . 'Callback');
            if ($signature !== $expectedSignature) {
                Log::warning('[PaymentGateway Webhook] Paydisini invalid signature');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }

            if ($status === 'Success') {
                $invoice = Invoice::withoutGlobalScopes()
                    ->where('payment_ref', $request->pay_id ?? '')
                    ->orWhere('payment_ref', $uniqueCode)
                    ->orWhere('invoice_number', explode('-', $uniqueCode)[0])
                    ->first();

                if ($invoice) {
                    $this->pgService->settleInvoice($invoice, [
                        'channel' => $request->service_name ?? 'PAYDISINI',
                        'reference' => $request->pay_id ?? $uniqueCode,
                    ]);
                    return response()->json(['success' => true, 'message' => 'Payment settled']);
                }
            }

            return response()->json(['success' => true]);
        }

        // 7. Validasi Mayar Callback
        if ($provider === 'mayar') {
            $event = $request->event ?? '';
            if (in_array($event, ['payment.received', 'payment.success'])) {
                $data = $request->data ?? [];
                $id = $data['id'] ?? null;
                $invoice = Invoice::withoutGlobalScopes()->where('payment_ref', $id)->first();

                if ($invoice) {
                    $this->pgService->settleInvoice($invoice, [
                        'channel' => 'MAYAR',
                        'reference' => $id,
                    ]);
                    return response()->json(['success' => true]);
                }
            }

            return response()->json(['success' => true]);
        }

        // 8. Fallback Generic Callback
        $ref = $request->reference ?? $request->order_id ?? $request->merchant_ref ?? $request->external_id ?? $request->unique_code;
        if ($ref) {
            $invoice = Invoice::withoutGlobalScopes()
                ->where('payment_ref', $ref)
                ->orWhere('invoice_number', explode('-', $ref)[0])
                ->first();
            if ($invoice) {
                $this->pgService->settleInvoice($invoice, [
                    'channel' => $request->channel ?? $request->payment_method ?? 'PAYMENT_GATEWAY',
                    'reference' => $ref,
                ]);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Konfirmasi Pembayaran Instan (HANYA untuk mode Sandbox / Simulator — DIBLOKIR di Production!)
     */
    public function simulateSuccess(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($request, $invoice);

        $user = $request->user();
        $role = strtolower(trim((string) ($user?->role ?? '')));
        $isAdmin = $user && (
            (method_exists($user, 'isAdmin') && $user->isAdmin())
            || in_array($role, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin']))
        );

        if (!$isAdmin) {
            abort(403, 'Hanya Administrator yang diizinkan menjalankan simulasi pembayaran sandbox.');
        }

        $publicConfig = $this->pgService->getPublicConfig($invoice->company_id);
        if ($publicConfig['is_production']) {
            Log::warning('[PaymentGateway] Blocked simulateSuccess attempt in production', [
                'invoice_id' => $invoice->id,
                'user_id' => auth()->id(),
                'ip' => $request->ip(),
            ]);
            abort(403, 'Simulasi pembayaran tidak diizinkan saat Payment Gateway berada pada mode Production.');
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
