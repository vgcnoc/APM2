<?php

namespace App\Services;

use App\Models\HotspotVoucherOrder;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\ResellerBalanceRequest;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentGatewayService
{
    /**
     * Dapatkan konfigurasi payment gateway dari database settings (mendukung multi-company / kemitraan)
     */
    public function getConfig(?int $companyId = null): array
    {
        // 1. Jika companyId tidak ditentukan, cek dari session atau auth user
        if (!$companyId && auth()->check() && auth()->user()->company_id) {
            $companyId = (int) auth()->user()->company_id;
        }

        // 2. Jika ada companyId spesifik (termasuk holding id 1 jika diset di company_settings)
        if ($companyId) {
            $company = \App\Models\Company::findSafe($companyId);
            if ($company && !$company->is_holding) {
                $pgMode = $company->getPgMode();

                // Jika mitra secara eksplisit memilih mode Nonaktif / Manual, hentikan fallback ke Holding
                if ($pgMode === 'disabled') {
                    return [
                        'provider' => 'none',
                        'environment' => 'sandbox',
                        'merchant_id' => '',
                        'api_key' => '',
                        'private_key' => '',
                        'callback_token' => '',
                    ];
                }

                if ($pgMode === 'custom') {
                    $companyKeys = $company->settings()
                        ->whereIn('key', [
                            'pg_provider', 'pg_environment', 'pg_merchant_id', 'pg_api_key', 'pg_private_key', 'pg_callback_token',
                            'midtrans_server_key', 'midtrans_environment', 'midtrans_merchant_id',
                            'tripay_api_key', 'tripay_environment', 'tripay_merchant_code', 'tripay_private_key',
                        ])
                        ->pluck('value', 'key');

                    $provider = $companyKeys->get('pg_provider');
                    if ($provider && $provider !== 'none') {
                        $apiKey = $companyKeys->get('pg_api_key', '');
                        $merchantId = $companyKeys->get('pg_merchant_id', '');
                        if ($provider === 'midtrans' && $apiKey === '') {
                            $apiKey = (string) $companyKeys->get('midtrans_server_key', '');
                            $merchantId = $merchantId !== '' ? $merchantId : (string) $companyKeys->get('midtrans_merchant_id', '');
                        }
                        if ($provider === 'tripay' && $apiKey === '') {
                            $apiKey = (string) $companyKeys->get('tripay_api_key', '');
                            $merchantId = $merchantId !== '' ? $merchantId : (string) $companyKeys->get('tripay_merchant_code', '');
                        }

                        return [
                            'provider' => $provider,
                            'environment' => $companyKeys->get('pg_environment', 'sandbox'),
                            'merchant_id' => $merchantId,
                            'api_key' => $apiKey,
                            'private_key' => $companyKeys->get('pg_private_key', ''),
                            'callback_token' => $companyKeys->get('pg_callback_token', ''),
                        ];
                    }

                    // Cek Midtrans mandiri mitra (legacy key)
                    $midtransKey = $companyKeys->get('midtrans_server_key');
                    if ($midtransKey) {
                        return [
                            'provider' => 'midtrans',
                            'environment' => $companyKeys->get('midtrans_environment', 'production'),
                            'merchant_id' => $companyKeys->get('midtrans_merchant_id', ''),
                            'api_key' => $midtransKey,
                            'private_key' => '',
                            'callback_token' => '',
                        ];
                    }

                    // Cek Tripay mandiri mitra (legacy key)
                    $tripayKey = $companyKeys->get('tripay_api_key');
                    if ($tripayKey) {
                        return [
                            'provider' => 'tripay',
                            'environment' => $companyKeys->get('tripay_environment', 'production'),
                            'merchant_id' => $companyKeys->get('tripay_merchant_code', ''),
                            'api_key' => $tripayKey,
                            'private_key' => $companyKeys->get('tripay_private_key', ''),
                            'callback_token' => '',
                        ];
                    }
                }
                // Jika pgMode === 'inherit_holding', lanjutkan ke fallback Holding di bawah
            }
        }

        // 3. Fallback: Pengaturan Default / Holding
        return [
            'provider' => Setting::get('pg_provider', 'none'),
            'environment' => Setting::get('pg_environment', 'sandbox'),
            'merchant_id' => Setting::get('pg_merchant_id', ''),
            'api_key' => Setting::get('pg_api_key', ''),
            'private_key' => Setting::get('pg_private_key', ''),
            'callback_token' => Setting::get('pg_callback_token', ''),
        ];
    }

    /**
     * Dapatkan konfigurasi publik yang aman dikirim ke frontend (tanpa API Key / secret)
     */
    public function getPublicConfig(?int $companyId = null): array
    {
        $config = $this->getConfig($companyId);
        $provider = $config['provider'] ?? 'none';
        $environment = $config['environment'] ?? 'sandbox';

        return [
            'provider' => $provider,
            'environment' => $environment,
            'is_production' => $environment === 'production' && !in_array($provider, ['none', 'simulator'], true),
            'is_configured' => !in_array($provider, ['none', 'simulator'], true) && !empty($config['api_key']),
        ];
    }

    /**
     * Peta metadata seluruh channel Duitku (kode Duitku <-> kode internal aplikasi)
     */
    public function getDuitkuChannelCatalog(): array
    {
        return [
            // QRIS & E-Wallet
            'SP' => ['code' => 'QRIS',        'name' => 'QRIS (Semua E-Wallet & M-Banking)', 'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 1,  'description' => 'Scan via BCA, Mandiri, BRI, BNI, GoPay, OVO, Dana, ShopeePay, LinkAja'],
            'NQ' => ['code' => 'QRIS',        'name' => 'QRIS (Semua E-Wallet & M-Banking)', 'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 1,  'description' => 'Scan via BCA, Mandiri, BRI, BNI, GoPay, OVO, Dana, ShopeePay, LinkAja'],
            'LQ' => ['code' => 'QRIS',        'name' => 'QRIS (Semua E-Wallet & M-Banking)', 'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 1,  'description' => 'Scan via BCA, Mandiri, BRI, BNI, GoPay, OVO, Dana, ShopeePay, LinkAja'],
            'GQ' => ['code' => 'QRIS',        'name' => 'QRIS (Semua E-Wallet & M-Banking)', 'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 1,  'description' => 'Scan via BCA, Mandiri, BRI, BNI, GoPay, OVO, Dana, ShopeePay, LinkAja'],
            'DA' => ['code' => 'DANA',        'name' => 'DANA',                              'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 5,  'description' => 'Bayar instan langsung lewat aplikasi DANA'],
            'OV' => ['code' => 'OVO',         'name' => 'OVO',                               'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 6,  'description' => 'Bayar instan langsung lewat aplikasi OVO'],
            'SA' => ['code' => 'SHOPEEPAY',   'name' => 'ShopeePay',                         'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 7,  'description' => 'Bayar instan langsung lewat aplikasi ShopeePay'],
            'LA' => ['code' => 'LINKAJA',     'name' => 'LinkAja',                           'group' => 'E-Wallet & QR',     'icon' => 'qrcode', 'priority' => 8,  'description' => 'Bayar instan langsung lewat aplikasi LinkAja'],

            // Virtual Account
            'BC' => ['code' => 'BCAVA',       'name' => 'BCA Virtual Account',               'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 10, 'description' => 'Transfer via myBCA, BCA Mobile, KlikBCA, ATM BCA'],
            'BR' => ['code' => 'BRIVA',       'name' => 'BRI Virtual Account (BRIVA)',       'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 11, 'description' => 'Transfer via BRImo, ATM BRI, Agen BRILink'],
            'I1' => ['code' => 'BNIVA',       'name' => 'BNI Virtual Account',               'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 12, 'description' => 'Transfer via wondr / BNI Mobile Banking, ATM BNI'],
            'M2' => ['code' => 'MANDIRIVA',   'name' => 'Mandiri Virtual Account',           'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 13, 'description' => 'Transfer via Livin by Mandiri, ATM Mandiri'],
            'BV' => ['code' => 'BSIVA',       'name' => 'BSI Virtual Account',               'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 14, 'description' => 'Transfer via BYOND / BSI Mobile, ATM BSI'],
            'BT' => ['code' => 'PERMATAVA',   'name' => 'Permata Virtual Account',           'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 15, 'description' => 'Transfer via PermataMobile X, ATM Permata, Prima/Bersama'],
            'B1' => ['code' => 'CIMBVA',      'name' => 'CIMB Niaga Virtual Account',        'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 16, 'description' => 'Transfer via OCTO Mobile, OCTO Clicks, ATM CIMB'],
            'VA' => ['code' => 'MAYBANKVA',   'name' => 'Maybank Virtual Account',           'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 17, 'description' => 'Transfer via M2U ID App, ATM Maybank'],
            'DM' => ['code' => 'DANAMONVA',   'name' => 'Danamon Virtual Account',           'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 18, 'description' => 'Transfer via D-Bank PRO, ATM Danamon'],
            'NC' => ['code' => 'BNCVA',       'name' => 'Bank Neo Commerce (BNC) VA',        'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 19, 'description' => 'Transfer via neobank App & jaringan transfer bank'],
            'A1' => ['code' => 'ATMBERSAMA',  'name' => 'ATM Bersama Virtual Account',       'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 20, 'description' => 'Transfer dari semua bank jaringan ATM Bersama'],
            'AG' => ['code' => 'ARTHAGRAHA',  'name' => 'Bank Artha Graha VA',               'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 21, 'description' => 'Transfer via agi Mobile & ATM Artha Graha'],
            'S1' => ['code' => 'SAMPOERNAVA', 'name' => 'Bank Sahabat Sampoerna VA',         'group' => 'Virtual Account',   'icon' => 'bank',   'priority' => 22, 'description' => 'Transfer via Sampoerna Mobile & ATM jaringan'],

            // Retail / Convenience Store
            'FT' => ['code' => 'ALFAMART',    'name' => 'Gerai Alfamart / Pegadaian / Pos',  'group' => 'Convenience Store', 'icon' => 'store',  'priority' => 30, 'description' => 'Bayar tunai di kasir Alfamart, Alfamidi, Dan+Dan, Pos'],
            'IR' => ['code' => 'INDOMARET',   'name' => 'Gerai Indomaret / Ceriamart',       'group' => 'Convenience Store', 'icon' => 'store',  'priority' => 31, 'description' => 'Bayar tunai di kasir Indomaret atau Ceriamart terdekat'],
        ];
    }

    /**
     * Ambil daftar channel aktif langsung dari API Duitku (cached 10 menit)
     */
    public function getDuitkuActiveChannels(array $config, int $amount = 50000): array
    {
        if (empty($config['merchant_id']) || empty($config['api_key'])) {
            return [];
        }

        $isProduction = ($config['environment'] ?? 'sandbox') === 'production';
        $safeAmount = max(10000, $amount);
        $cacheKey = 'duitku_channels_' . md5($config['merchant_id'] . '|' . ($isProduction ? 'prod' : 'sb') . '|' . $safeAmount);

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $channels = (function () use ($config, $isProduction, $safeAmount) {
            $endpoint = $isProduction
                ? 'https://passport.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod'
                : 'https://sandbox.duitku.com/webapi/api/merchant/paymentmethod/getpaymentmethod';

            $datetime = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');
            $signature = hash('sha256', $config['merchant_id'] . $safeAmount . $datetime . $config['api_key']);

            try {
                $response = Http::timeout(12)->post($endpoint, [
                    'merchantcode' => $config['merchant_id'],
                    'amount' => $safeAmount,
                    'datetime' => $datetime,
                    'signature' => $signature,
                ]);

                if (!$response->successful()) {
                    Log::warning('[PaymentGateway] Duitku getpaymentmethod HTTP ' . $response->status() . ': ' . $response->body());
                    return [];
                }

                $paymentFees = $response->json('paymentFee');
                if (!is_array($paymentFees) || empty($paymentFees)) {
                    return [];
                }

                $catalog = $this->getDuitkuChannelCatalog();
                $seenCodes = [];
                $channels = [];

                foreach ($paymentFees as $item) {
                    $duitkuCode = strtoupper(trim((string) ($item['paymentMethod'] ?? '')));
                    if ($duitkuCode === '') {
                        continue;
                    }

                    $meta = $catalog[$duitkuCode] ?? [
                        'code' => $duitkuCode,
                        'name' => $item['paymentName'] ?? $duitkuCode,
                        'group' => 'Lainnya',
                        'icon' => 'bank',
                        'priority' => 50,
                        'description' => 'Pembayaran otomatis via ' . ($item['paymentName'] ?? $duitkuCode),
                    ];

                    // Hindari duplikasi QRIS bila merchant punya lebih dari 1 provider QRIS (SP & NQ)
                    if (isset($seenCodes[$meta['code']])) {
                        continue;
                    }
                    $seenCodes[$meta['code']] = true;

                    $channels[] = [
                        'code' => $meta['code'],
                        'duitku_code' => $duitkuCode,
                        'name' => $meta['name'],
                        'group' => $meta['group'],
                        'icon' => $meta['icon'],
                        'description' => $meta['description'],
                        'fee' => (int) ($item['totalFee'] ?? 0),
                        'image' => $item['paymentImage'] ?? null,
                        'priority' => $meta['priority'],
                    ];
                }

                usort($channels, fn($a, $b) => ($a['priority'] ?? 99) <=> ($b['priority'] ?? 99));

                return array_map(function ($ch) {
                    unset($ch['priority']);
                    return $ch;
                }, $channels);
            } catch (\Throwable $e) {
                Log::error('[PaymentGateway] Duitku getpaymentmethod exception: ' . $e->getMessage());
                return [];
            }
        })();

        if (!empty($channels)) {
            Cache::put($cacheKey, $channels, 600);
        }

        return $channels;
    }

    /**
     * Dapatkan daftar channel pembayaran yang didukung (otomatis sinkron dengan API Duitku bila Duitku aktif)
     */
    public function getAvailableChannels(?int $companyId = null, int $amount = 50000): array
    {
        $config = $this->getConfig($companyId);

        if (($config['provider'] ?? 'none') === 'duitku' && !empty($config['merchant_id']) && !empty($config['api_key'])) {
            $liveChannels = $this->getDuitkuActiveChannels($config, $amount);
            if (!empty($liveChannels)) {
                return $liveChannels;
            }
        }

        return [
            [
                'code' => 'QRIS',
                'name' => 'QRIS (Semua E-Wallet & M-Banking)',
                'group' => 'E-Wallet & QR',
                'icon' => 'qrcode',
                'description' => 'BCA, Mandiri, BRI, BNI, GoPay, OVO, Dana, ShopeePay, LinkAja',
            ],
            [
                'code' => 'BCAVA',
                'name' => 'BCA Virtual Account',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via myBCA, BCA Mobile, KlikBCA, ATM BCA',
            ],
            [
                'code' => 'BRIVA',
                'name' => 'BRI Virtual Account (BRIVA)',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via BRImo, ATM BRI, Agen BRILink',
            ],
            [
                'code' => 'BNIVA',
                'name' => 'BNI Virtual Account',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via BNI Mobile Banking, ATM BNI, SMS Banking',
            ],
            [
                'code' => 'MANDIRIVA',
                'name' => 'Mandiri Virtual Account (Livin)',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via Livin by Mandiri, ATM Mandiri',
            ],
            [
                'code' => 'PERMATAVA',
                'name' => 'Permata Virtual Account',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via PermataMobile X, ATM Permata, Prima/Bersama',
            ],
            [
                'code' => 'CIMBVA',
                'name' => 'CIMB Niaga Virtual Account',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via OCTO Mobile, OCTO Clicks, ATM CIMB',
            ],
            [
                'code' => 'BSIVA',
                'name' => 'BSI Virtual Account',
                'group' => 'Virtual Account',
                'icon' => 'bank',
                'description' => 'Transfer via BSI Mobile, ATM BSI, Bank Syariah Indonesia',
            ],
            [
                'code' => 'ALFAMART',
                'name' => 'Gerai Alfamart / Alfamidi',
                'group' => 'Convenience Store',
                'icon' => 'store',
                'description' => 'Bayar tunai di kasir Alfamart, Alfamidi, atau Dan+Dan terdekat',
            ],
            [
                'code' => 'INDOMARET',
                'name' => 'Gerai Indomaret / Ceriamart',
                'group' => 'Convenience Store',
                'icon' => 'store',
                'description' => 'Bayar tunai di kasir Indomaret atau Ceriamart terdekat',
            ],
        ];
    }

    /**
     * Buat transaksi pembayaran untuk invoice tertentu
     */
    public function createPaymentTransaction(Invoice $invoice, string $channel = 'QRIS', ?string $returnUrl = null): array
    {
        $invoice->loadMissing(['payments' => fn ($q) => $q->withoutGlobalScopes()]);
        if ($invoice->status === 'paid' || $invoice->status === 'cancelled' || $invoice->remaining <= 0) {
            return [
                'success' => false,
                'error' => 'Tagihan sudah lunas atau tidak memiliki sisa pembayaran.',
            ];
        }

        $channel = strtoupper(trim($channel)) ?: 'QRIS';
        $returnUrl = $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id);
        $config = $this->getConfig($invoice->company_id);
        $referenceId = 'PG-' . date('YmdHis') . '-' . $invoice->id;

        // Pilih provider yang aktif
        switch ($config['provider']) {
            case 'tripay':
                if (!empty($config['api_key']) && !empty($config['private_key'])) {
                    return $this->createTripayTransaction($invoice, $channel, $referenceId, $config, $returnUrl);
                }
                break;

            case 'midtrans':
                if (!empty($config['api_key'])) {
                    return $this->createMidtransTransaction($invoice, $channel, $referenceId, $config);
                }
                break;

            case 'xendit':
                if (!empty($config['api_key'])) {
                    return $this->createXenditTransaction($invoice, $channel, $referenceId, $config, $returnUrl);
                }
                break;

            case 'duitku':
                if (!empty($config['api_key']) && !empty($config['merchant_id'])) {
                    return $this->createDuitkuTransaction($invoice, $channel, $referenceId, $config, $returnUrl);
                }
                break;

            case 'ipaymu':
                if (!empty($config['api_key']) && !empty($config['merchant_id'])) {
                    return $this->createIpaymuTransaction($invoice, $channel, $referenceId, $config, $returnUrl);
                }
                break;

            case 'paydisini':
                if (!empty($config['api_key'])) {
                    return $this->createPaydisiniTransaction($invoice, $channel, $referenceId, $config, $returnUrl);
                }
                break;

            case 'mayar':
                if (!empty($config['api_key'])) {
                    return $this->createMayarTransaction($invoice, $channel, $referenceId, $config, $returnUrl);
                }
                break;
        }

        // Fallback / Built-in Automatic Gateway Simulation (Sandbox Cerdas)
        return $this->createSimulatedTransaction($invoice, $channel, $referenceId, $returnUrl);
    }

    /**
     * Resolve identitas pembayar dari Customer atau Mitra Reseller mandiri (tanpa customer_id).
     */
    protected function resolveInvoicePayer(Invoice $invoice): array
    {
        $invoice->loadMissing([
            'customer' => fn ($q) => $q->withoutGlobalScopes(),
            'reseller' => fn ($q) => $q->withoutGlobalScopes()->with(['customer' => fn ($c) => $c->withoutGlobalScopes(), 'user']),
        ]);
        $customer = $invoice->customer ?: $invoice->reseller?->customer;
        $user = $invoice->reseller?->user;

        $name = trim((string) ($customer?->name ?: $invoice->reseller?->outlet_name ?: $user?->name ?: 'Pelanggan APM'));
        $email = trim((string) ($customer?->email ?: $user?->email ?: ''));
        $phone = trim((string) ($customer?->phone ?: $user?->phone ?: ''));

        return [
            'name' => $name !== '' ? $name : 'Pelanggan APM',
            'email' => $email,
            'phone' => $phone,
            'id' => $customer?->id ?? $invoice->reseller_id ?? $invoice->id,
        ];
    }

    /**
     * Buat transaksi via Tripay Closed Payment
     */
    protected function createTripayTransaction(Invoice $invoice, string $channel, string $referenceId, array $config, ?string $returnUrl = null): array
    {
        $isProduction = $config['environment'] === 'production';
        $endpoint = $isProduction 
            ? 'https://tripay.co.id/api/transaction/create'
            : 'https://tripay.co.id/api-sandbox/transaction/create';

        $merchantRef = $invoice->invoice_number . '-' . time();
        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $signature = hash_hmac('sha256', $config['merchant_id'] . $merchantRef . $amount, $config['private_key']);

        $payer = $this->resolveInvoicePayer($invoice);
        $payload = [
            'method'         => $channel === 'QRIS' ? 'QRISC' : $channel,
            'merchant_ref'   => $merchantRef,
            'amount'         => $amount,
            'customer_name'  => $payer['name'],
            'customer_email' => filter_var($payer['email'], FILTER_VALIDATE_EMAIL) ? $payer['email'] : 'billing@apm.net',
            'customer_phone' => $payer['phone'] !== '' ? $payer['phone'] : '081234567890',
            'order_items'    => [
                [
                    'sku'      => $invoice->invoice_number,
                    'name'     => $invoice->notes ?: ('Pembayaran ' . $invoice->invoice_number),
                    'price'    => $amount,
                    'quantity' => 1
                ]
            ],
            'callback_url'   => url('/api/payment-gateway/callback'),
            'return_url'     => $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id),
            'expired_time'   => time() + (24 * 3600),
            'signature'      => $signature
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $config['api_key']
            ])->timeout(15)->post($endpoint, $payload);

            if ($response->successful()) {
                $data = $response->json('data');
                $normalized = [
                    'success' => true,
                    'provider' => 'tripay',
                    'reference' => $data['reference'] ?? $referenceId,
                    'merchant_ref' => $data['merchant_ref'] ?? $referenceId,
                    'payment_method' => $data['payment_name'] ?? $channel,
                    'channel_code' => $channel,
                    'checkout_url' => $data['checkout_url'] ?? null,
                    'qr_string' => $data['qr_string'] ?? null,
                    'qr_url' => $data['qr_url'] ?? null,
                    'pay_code' => $data['pay_code'] ?? null,
                    'amount' => $data['amount'] ?? $amount,
                    'expired_time' => $data['expired_time'] ?? null,
                    'instructions' => $data['instructions'] ?? [],
                    'raw' => $data,
                ];
                $invoice->update([
                    'payment_ref' => $normalized['reference'],
                    'payment_url' => $normalized['checkout_url'],
                    'payment_channel' => $channel,
                    'payment_gateway_payload' => json_encode($normalized),
                ]);

                return $normalized;
            }

            Log::warning('[PaymentGateway] Tripay create failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('[PaymentGateway] Tripay Exception: ' . $e->getMessage());
        }

        if (($config['environment'] ?? 'sandbox') === 'production') {
            return ['success' => false, 'provider' => 'tripay', 'environment' => 'production', 'error' => 'Gagal membuat transaksi Tripay. Silakan coba beberapa saat lagi atau gunakan transfer bank manual.'];
        }

        return $this->createSimulatedTransaction($invoice, $channel, $referenceId);
    }

    /**
     * Buat transaksi via Midtrans Snap
     */
    protected function createMidtransTransaction(Invoice $invoice, string $channel, string $referenceId, array $config): array
    {
        $isProduction = $config['environment'] === 'production';
        $endpoint = $isProduction 
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $serverKey = $config['api_key'];
        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $payer = $this->resolveInvoicePayer($invoice);

        $payload = [
            'transaction_details' => [
                'order_id' => $invoice->invoice_number . '-' . time(),
                'gross_amount' => $amount
            ],
            'customer_details' => [
                'first_name' => $payer['name'],
                'email' => filter_var($payer['email'], FILTER_VALIDATE_EMAIL) ? $payer['email'] : 'billing@apm.net',
                'phone' => $payer['phone'] !== '' ? $payer['phone'] : '081234567890',
            ]
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Basic ' . base64_encode($serverKey . ':'),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ])->timeout(15)->post($endpoint, $payload);

            if ($response->successful()) {
                $data = $response->json();
                $normalized = [
                    'success' => true,
                    'provider' => 'midtrans',
                    'reference' => $payload['transaction_details']['order_id'],
                    'payment_method' => $channel,
                    'channel_code' => $channel,
                    'token' => $data['token'] ?? null,
                    'checkout_url' => $data['redirect_url'] ?? null,
                    'amount' => $amount,
                    'instructions' => [],
                    'raw' => $data,
                ];
                $invoice->update([
                    'payment_ref' => $normalized['reference'],
                    'payment_url' => $normalized['checkout_url'],
                    'payment_channel' => $channel,
                    'payment_gateway_payload' => json_encode($normalized),
                ]);

                return $normalized;
            }
            Log::warning('[PaymentGateway] Midtrans create failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('[PaymentGateway] Midtrans Exception: ' . $e->getMessage());
        }

        if (($config['environment'] ?? 'sandbox') === 'production') {
            return ['success' => false, 'provider' => 'midtrans', 'environment' => 'production', 'error' => 'Gagal membuat transaksi Midtrans. Silakan coba beberapa saat lagi atau gunakan transfer bank manual.'];
        }

        return $this->createSimulatedTransaction($invoice, $channel, $referenceId);
    }

    /**
     * Buat transaksi via Xendit Invoices API
     */
    protected function createXenditTransaction(Invoice $invoice, string $channel, string $referenceId, array $config, ?string $returnUrl = null): array
    {
        $endpoint = 'https://api.xendit.co/v2/invoices';
        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $payer = $this->resolveInvoicePayer($invoice);
        $externalId = $invoice->invoice_number . '-' . time();
        $redirectTarget = $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id);

        $payload = [
            'external_id' => $externalId,
            'amount' => $amount,
            'payer_email' => filter_var($payer['email'], FILTER_VALIDATE_EMAIL) ? $payer['email'] : 'billing@apm.net',
            'description' => $invoice->notes ?: ('Pembayaran ' . $invoice->invoice_number),
            'invoice_duration' => 86400,
            'customer' => [
                'given_names' => $payer['name'],
                'mobile_number' => $payer['phone'] !== '' ? $payer['phone'] : '081234567890',
            ],
            'success_redirect_url' => $redirectTarget,
            'failure_redirect_url' => $redirectTarget,
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Basic ' . base64_encode($config['api_key'] . ':'),
                'Content-Type' => 'application/json'
            ])->timeout(15)->post($endpoint, $payload);

            if ($response->successful()) {
                $data = $response->json();
                $normalized = [
                    'success' => true,
                    'provider' => 'xendit',
                    'reference' => $data['id'] ?? $externalId,
                    'merchant_ref' => $externalId,
                    'payment_method' => $channel,
                    'channel_code' => $channel,
                    'checkout_url' => $data['invoice_url'] ?? null,
                    'amount' => $amount,
                    'instructions' => [
                        'Klik tombol Buka Portal Pembayaran Xendit.',
                        'Pilih metode pembayaran (QRIS, VA Bank, E-Wallet, atau Gerai Retail).',
                        'Selesaikan pembayaran sesuai instruksi di halaman Xendit.'
                    ],
                    'raw' => $data,
                ];
                $invoice->update([
                    'payment_ref' => $normalized['reference'],
                    'payment_url' => $normalized['checkout_url'],
                    'payment_channel' => $channel,
                    'payment_gateway_payload' => json_encode($normalized),
                ]);

                return $normalized;
            }
            Log::warning('[PaymentGateway] Xendit create failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('[PaymentGateway] Xendit Exception: ' . $e->getMessage());
        }

        if (($config['environment'] ?? 'sandbox') === 'production') {
            return ['success' => false, 'provider' => 'xendit', 'environment' => 'production', 'error' => 'Gagal membuat transaksi Xendit. Silakan coba beberapa saat lagi atau gunakan transfer bank manual.'];
        }

        return $this->createSimulatedTransaction($invoice, $channel, $referenceId);
    }

    /**
     * Buat transaksi via Duitku API v2 Inquiry (Production & Sandbox Ready)
     */
    protected function createDuitkuTransaction(Invoice $invoice, string $channel, string $referenceId, array $config, ?string $returnUrl = null): array
    {
        $isProduction = ($config['environment'] ?? 'sandbox') === 'production';
        $endpoint = $isProduction
            ? 'https://passport.duitku.com/webapi/api/merchant/v2/inquiry'
            : 'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry';

        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        if ($amount < 10000) {
            return [
                'success' => false,
                'provider' => 'duitku',
                'channel_code' => $channel,
                'error' => 'Minimal pembayaran melalui Duitku adalah Rp 10.000 (nominal tagihan saat ini Rp ' . number_format($amount, 0, ',', '.') . ').',
            ];
        }

        $customer = $invoice->customer;
        $requestedChannel = strtoupper(trim($channel));

        // Sinkronkan dengan channel aktif merchant Duitku agar selalu akurat
        $activeChannels = $this->getDuitkuActiveChannels($config, $amount);
        $duitkuMethod = null;
        $resolvedChannelCode = $requestedChannel;
        $resolvedChannelName = $requestedChannel;
        $resolvedGroup = 'Virtual Account';

        // 1. Cek langsung pada daftar channel aktif dari API Duitku
        foreach ($activeChannels as $ch) {
            if (strtoupper($ch['code']) === $requestedChannel || strtoupper($ch['duitku_code'] ?? '') === $requestedChannel) {
                $duitkuMethod = $ch['duitku_code'];
                $resolvedChannelCode = $ch['code'];
                $resolvedChannelName = $ch['name'];
                $resolvedGroup = $ch['group'];
                break;
            }
        }

        // 2. Fallback pemetaan manual bila getpaymentmethod tidak mengembalikan daftar
        if (!$duitkuMethod && empty($activeChannels)) {
            $catalog = $this->getDuitkuChannelCatalog();
            foreach ($catalog as $dCode => $meta) {
                if ($meta['code'] === $requestedChannel || $dCode === $requestedChannel) {
                    $duitkuMethod = $dCode;
                    $resolvedChannelCode = $meta['code'];
                    $resolvedChannelName = $meta['name'];
                    $resolvedGroup = $meta['group'];
                    break;
                }
            }
        }

        // 3. Jika channel yang diminta tidak aktif di akun merchant Duitku
        if (!$duitkuMethod) {
            if (!empty($activeChannels)) {
                $firstActive = $activeChannels[0];
                // Jika user minta default 'QRIS' padahal QRIS belum aktif di merchant, fallback otomatis ke channel aktif pertama
                if ($requestedChannel === 'QRIS') {
                    $duitkuMethod = $firstActive['duitku_code'];
                    $resolvedChannelCode = $firstActive['code'];
                    $resolvedChannelName = $firstActive['name'];
                    $resolvedGroup = $firstActive['group'];
                } else {
                    return [
                        'success' => false,
                        'provider' => 'duitku',
                        'channel_code' => $requestedChannel,
                        'error' => "Saluran pembayaran {$requestedChannel} belum aktif pada akun Duitku merchant ini. Silakan pilih saluran pembayaran lain yang tersedia.",
                    ];
                }
            } else {
                $duitkuMethod = 'BR';
                $resolvedChannelCode = 'BRIVA';
                $resolvedChannelName = 'BRI Virtual Account (BRIVA)';
            }
        }

        $payer = $this->resolveInvoicePayer($invoice);
        $invNumber = $invoice->invoice_number ?: ('INV-' . $invoice->id);
        $merchantOrderId = $invNumber . '-' . time();
        $signature = md5($config['merchant_id'] . $merchantOrderId . $amount . $config['api_key']);

        $rawEmail = $payer['email'];
        $customerEmail = filter_var($rawEmail, FILTER_VALIDATE_EMAIL)
            ? $rawEmail
            : ('pelanggan' . $payer['id'] . '@vizbill.viruzs.net');

        $rawPhone = preg_replace('/[^0-9]/', '', $payer['phone']);
        if (str_starts_with($rawPhone, '62')) {
            $rawPhone = '0' . substr($rawPhone, 2);
        } elseif (str_starts_with($rawPhone, '8')) {
            $rawPhone = '0' . $rawPhone;
        }
        $customerPhone = strlen($rawPhone) >= 9 ? substr($rawPhone, 0, 15) : '081234567890';

        $vaName = preg_replace('/[^A-Za-z0-9 ]/', '', $payer['name']);
        $vaName = trim(substr($vaName ?: 'Pelanggan', 0, 20)) ?: 'Pelanggan';
        $productTitle = mb_substr($invoice->notes ?: ('Tagihan Internet ' . $invNumber), 0, 100);

        $payload = [
            'merchantCode' => $config['merchant_id'],
            'paymentAmount' => $amount,
            'paymentMethod' => $duitkuMethod,
            'merchantOrderId' => $merchantOrderId,
            'productDetails' => $productTitle,
            'customerVaName' => $vaName,
            'email' => $customerEmail,
            'phoneNumber' => $customerPhone,
            'itemDetails' => [
                [
                    'name' => $productTitle,
                    'price' => $amount,
                    'quantity' => 1,
                ],
            ],
            'callbackUrl' => url('/api/payment-gateway/callback'),
            'returnUrl' => $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id),
            'signature' => $signature,
            'expiryPeriod' => 1440,
        ];

        $errorMessage = 'Gagal menghubungi server Duitku. Silakan coba beberapa saat lagi atau pilih metode pembayaran lain.';

        try {
            $response = Http::timeout(15)->post($endpoint, $payload);
            $data = $response->json();

            if ($response->successful() && is_array($data) && (($data['statusCode'] ?? '') === '00')) {
                $vaOrCode = $data['vaNumber'] ?? null;
                $qrString = $data['qrString'] ?? null;
                $paymentUrl = $data['paymentUrl'] ?? null;
                $reference = $data['reference'] ?? $merchantOrderId;
                $finalAmount = (int) round((float) ($data['amount'] ?? $amount));

                $instructions = match ($resolvedGroup) {
                    'E-Wallet & QR' => [
                        'Buka aplikasi m-Banking atau E-Wallet (BCA, BRImo, Livin, GoPay, OVO, DANA, ShopeePay, LinkAja).',
                        'Pilih menu Scan QRIS lalu pindai kode QR di atas (atau klik Buka Halaman Pembayaran Duitku).',
                        'Pastikan nominal pembayaran sesuai (Rp ' . number_format($finalAmount, 0, ',', '.') . ') lalu konfirmasi.',
                        'Status tagihan akan otomatis berubah LUNAS dalam hitungan detik setelah pembayaran berhasil.',
                    ],
                    'Convenience Store' => [
                        'Kunjungi gerai Alfamart / Alfamidi / Dan+Dan / Pos terdekat.',
                        'Sampaikan ke kasir ingin membayar tagihan Duitku dengan Kode Pembayaran: ' . ($vaOrCode ?: '-'),
                        'Bayar sesuai nominal Rp ' . number_format($finalAmount, 0, ',', '.') . ' dan simpan struk sebagai bukti.',
                        'Tagihan akan otomatis terverifikasi LUNAS setelah kasir memproses pembayaran.',
                    ],
                    default => [
                        'Buka aplikasi Mobile Banking / Internet Banking / ATM untuk ' . $resolvedChannelName . '.',
                        'Pilih menu Transfer ke Virtual Account lalu masukkan nomor VA: ' . ($vaOrCode ?: '-'),
                        'Periksa nama tujuan (' . $vaName . ') dan nominal Rp ' . number_format($finalAmount, 0, ',', '.') . '.',
                        'Selesaikan transaksi. Status tagihan otomatis LUNAS & koneksi langsung aktif kembali.',
                    ],
                };

                $normalized = [
                    'success' => true,
                    'provider' => 'duitku',
                    'environment' => $isProduction ? 'production' : 'sandbox',
                    'reference' => $reference,
                    'merchant_ref' => $merchantOrderId,
                    'payment_method' => $resolvedChannelName,
                    'channel_code' => $resolvedChannelCode,
                    'duitku_method' => $duitkuMethod,
                    'group' => $resolvedGroup,
                    'pay_code' => $vaOrCode,
                    'qr_string' => $qrString,
                    'checkout_url' => $paymentUrl,
                    'amount' => $finalAmount,
                    'expired_time' => time() + (24 * 3600),
                    'instructions' => $instructions,
                    'raw' => $data,
                ];

                $invoice->update([
                    'payment_ref' => $reference,
                    'payment_url' => $paymentUrl,
                    'payment_channel' => $resolvedChannelCode,
                    'payment_gateway_payload' => json_encode($normalized),
                ]);

                return $normalized;
            }

            $apiMsg = is_array($data)
                ? ($data['Message'] ?? $data['statusMessage'] ?? $data['message'] ?? $response->body())
                : $response->body();
            $errorMessage = 'Duitku menolak permintaan pembayaran (' . $resolvedChannelName . '): ' . mb_substr((string) $apiMsg, 0, 180);
            Log::warning('[PaymentGateway] Duitku create failed (HTTP ' . $response->status() . '): ' . $response->body());
        } catch (\Throwable $e) {
            $errorMessage = 'Koneksi ke server Duitku bermasalah: ' . $e->getMessage();
            Log::error('[PaymentGateway] Duitku Exception: ' . $e->getMessage());
        }

        // Di mode production JANGAN pernah fallback ke simulator palsu!
        if ($isProduction) {
            return [
                'success' => false,
                'provider' => 'duitku',
                'environment' => 'production',
                'channel_code' => $resolvedChannelCode,
                'payment_method' => $resolvedChannelName,
                'error' => $errorMessage,
            ];
        }

        return $this->createSimulatedTransaction($invoice, $resolvedChannelCode, $referenceId);
    }

    /**
     * Cek status transaksi Duitku secara aktif via API /transactionStatus
     * Jika sudah dibayar (statusCode = 00), otomatis lunasi invoice!
     */
    public function checkDuitkuTransactionStatus(Invoice $invoice): array
    {
        if ($invoice->status === 'paid') {
            return [
                'paid' => true,
                'status' => '00',
                'message' => 'Tagihan ini sudah lunas.',
            ];
        }

        $config = $this->getConfig($invoice->company_id);
        if (($config['provider'] ?? 'none') !== 'duitku' || empty($config['merchant_id']) || empty($config['api_key'])) {
            return [
                'paid' => false,
                'status' => 'UNCONFIGURED',
                'message' => 'Gateway Duitku belum dikonfigurasi.',
            ];
        }

        $stored = json_decode((string) ($invoice->payment_gateway_payload ?? '{}'), true);
        $merchantOrderId = $stored['merchant_ref'] ?? $stored['merchantOrderId'] ?? $invoice->payment_ref ?? null;

        if (!$merchantOrderId) {
            return [
                'paid' => false,
                'status' => 'NO_ORDER',
                'message' => 'Belum ada transaksi pembayaran Duitku yang dibuat untuk tagihan ini.',
            ];
        }

        $isProduction = ($config['environment'] ?? 'sandbox') === 'production';
        $endpoint = $isProduction
            ? 'https://passport.duitku.com/webapi/api/merchant/transactionStatus'
            : 'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus';

        $signature = md5($config['merchant_id'] . $merchantOrderId . $config['api_key']);

        try {
            $response = Http::timeout(12)->post($endpoint, [
                'merchantCode' => $config['merchant_id'],
                'merchantOrderId' => $merchantOrderId,
                'signature' => $signature,
            ]);

            $data = $response->json();
            if ($response->successful() && is_array($data)) {
                $statusCode = (string) ($data['statusCode'] ?? '');

                if ($statusCode === '00') {
                    $settled = $this->settleInvoice($invoice, [
                        'channel' => $stored['channel_code'] ?? $invoice->payment_channel ?? 'DUITKU',
                        'reference' => $data['reference'] ?? $invoice->payment_ref ?? $merchantOrderId,
                        'paid_amount' => isset($data['amount']) && is_numeric($data['amount']) ? (float) $data['amount'] : null,
                    ]);

                    return [
                        'paid' => $settled,
                        'status' => '00',
                        'message' => $settled
                            ? 'Pembayaran terverifikasi LUNAS oleh Duitku! Layanan Anda aktif kembali.'
                            : 'Pembayaran diterima Duitku, tetapi gagal menyimpan pelunasan. Hubungi admin.',
                    ];
                }

                if ($statusCode === '01') {
                    return [
                        'paid' => false,
                        'status' => '01',
                        'message' => 'Pembayaran masih menunggu (belum diterima oleh Duitku). Silakan selesaikan transfer lalu cek kembali.',
                    ];
                }

                if ($statusCode === '02') {
                    // Transaksi kadaluarsa / dibatalkan — bersihkan payload lama agar bisa buat baru
                    $invoice->update([
                        'payment_gateway_payload' => null,
                        'payment_url' => null,
                    ]);
                    return [
                        'paid' => false,
                        'status' => '02',
                        'expired' => true,
                        'message' => 'Kode pembayaran sebelumnya sudah kadaluarsa. Silakan pilih saluran pembayaran untuk membuat kode baru.',
                    ];
                }

                return [
                    'paid' => false,
                    'status' => $statusCode ?: 'UNKNOWN',
                    'message' => $data['statusMessage'] ?? 'Status transaksi belum lunas.',
                ];
            }

            Log::warning('[PaymentGateway] Duitku transactionStatus failed: ' . $response->body());
            return [
                'paid' => false,
                'status' => 'ERROR',
                'message' => 'Gagal mengecek status ke Duitku. Silakan coba beberapa saat lagi.',
            ];
        } catch (\Throwable $e) {
            Log::error('[PaymentGateway] Duitku transactionStatus exception: ' . $e->getMessage());
            return [
                'paid' => false,
                'status' => 'EXCEPTION',
                'message' => 'Koneksi ke Duitku bermasalah saat mengecek status.',
            ];
        }
    }

    /**
     * Buat transaksi via iPaymu Direct API
     */
    protected function createIpaymuTransaction(Invoice $invoice, string $channel, string $referenceId, array $config, ?string $returnUrl = null): array
    {
        $isProduction = $config['environment'] === 'production';
        $endpoint = $isProduction 
            ? 'https://my.ipaymu.com/api/v2/payment/direct'
            : 'https://sandbox.ipaymu.com/api/v2/payment/direct';

        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $payer = $this->resolveInvoicePayer($invoice);

        $method = 'qris';
        $ipayChannel = 'mpm';
        if (str_ends_with($channel, 'VA')) {
            $method = 'va';
            $ipayChannel = strtolower(str_replace('VA', '', $channel));
        } elseif ($channel === 'ALFAMART') {
            $method = 'cstore';
            $ipayChannel = 'alfamart';
        } elseif ($channel === 'INDOMARET') {
            $method = 'cstore';
            $ipayChannel = 'indomaret';
        }

        $payload = [
            'name' => $payer['name'],
            'phone' => $payer['phone'] !== '' ? $payer['phone'] : '081234567890',
            'email' => filter_var($payer['email'], FILTER_VALIDATE_EMAIL) ? $payer['email'] : 'billing@apm.net',
            'amount' => $amount,
            'notifyUrl' => url('/api/payment-gateway/callback'),
            'uredirect' => $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id),
            'comments' => $invoice->notes ?: ('Pembayaran ' . $invoice->invoice_number),
            'paymentMethod' => $method,
            'paymentChannel' => $ipayChannel,
        ];

        try {
            $body = json_encode($payload);
            $stringToSign = "POST:" . $config['merchant_id'] . ":" . strtolower(hash('sha256', $body)) . ":" . $config['api_key'];
            $signature = hash_hmac('sha256', $stringToSign, $config['api_key']);

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'signature' => $signature,
                'va' => $config['merchant_id'],
                'timestamp' => date('YmdHis'),
            ])->timeout(15)->post($endpoint, $payload);

            if ($response->successful()) {
                $res = $response->json();
                $data = $res['Data'] ?? [];
                if (($res['Status'] ?? 0) === 200 && !empty($data)) {
                    $normalized = [
                        'success' => true,
                        'provider' => 'ipaymu',
                        'reference' => (string) ($data['TransactionId'] ?? $data['SessionID'] ?? $referenceId),
                        'payment_method' => $channel,
                        'channel_code' => $channel,
                        'pay_code' => $data['PaymentNo'] ?? null,
                        'qr_string' => $data['QrString'] ?? null,
                        'checkout_url' => $data['Url'] ?? null,
                        'amount' => $amount,
                        'instructions' => [],
                        'raw' => $data,
                    ];
                    $invoice->update([
                        'payment_ref' => $normalized['reference'],
                        'payment_url' => $normalized['checkout_url'],
                        'payment_channel' => $channel,
                        'payment_gateway_payload' => json_encode($normalized),
                    ]);

                    return $normalized;
                }
            }
            Log::warning('[PaymentGateway] iPaymu create failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('[PaymentGateway] iPaymu Exception: ' . $e->getMessage());
        }

        if (($config['environment'] ?? 'sandbox') === 'production') {
            return ['success' => false, 'provider' => 'ipaymu', 'environment' => 'production', 'error' => 'Gagal membuat transaksi iPaymu. Silakan coba beberapa saat lagi atau gunakan transfer bank manual.'];
        }

        return $this->createSimulatedTransaction($invoice, $channel, $referenceId);
    }

    /**
     * Buat transaksi via Paydisini API
     */
    protected function createPaydisiniTransaction(Invoice $invoice, string $channel, string $referenceId, array $config, ?string $returnUrl = null): array
    {
        $endpoint = 'https://api.paydisini.co.id/v1/';
        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $payer = $this->resolveInvoicePayer($invoice);
        $uniqueCode = $invoice->invoice_number . '-' . time();

        $serviceMap = [
            'QRIS' => '11',
            'BCAVA' => '1',
            'BRIVA' => '2',
            'BNIVA' => '3',
            'MANDIRIVA' => '4',
            'ALFAMART' => '7',
            'INDOMARET' => '8',
        ];
        $service = $serviceMap[$channel] ?? '11';
        $validTime = 1800; // 30 menit
        $signature = md5($config['api_key'] . $uniqueCode . $service . $amount . $validTime . 'NewTransaction');

        $payload = [
            'key' => $config['api_key'],
            'request' => 'new',
            'unique_code' => $uniqueCode,
            'service' => $service,
            'amount' => $amount,
            'note' => $invoice->notes ?: ('Pembayaran ' . $invoice->invoice_number),
            'valid_time' => $validTime,
            'ewallet_phone' => $payer['phone'] !== '' ? $payer['phone'] : '081234567890',
            'signature' => $signature,
            'return_url' => $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id),
        ];

        try {
            $response = Http::asForm()->timeout(15)->post($endpoint, $payload);
            if ($response->successful()) {
                $res = $response->json();
                if (($res['success'] ?? false) === true) {
                    $data = $res['data'] ?? [];
                    $normalized = [
                        'success' => true,
                        'provider' => 'paydisini',
                        'reference' => (string) ($data['pay_id'] ?? $uniqueCode),
                        'merchant_ref' => $uniqueCode,
                        'payment_method' => $channel,
                        'channel_code' => $channel,
                        'pay_code' => $data['virtual_account'] ?? null,
                        'qr_string' => $data['qr_content'] ?? null,
                        'checkout_url' => $data['checkout_url'] ?? null,
                        'amount' => $amount,
                        'instructions' => [],
                        'raw' => $data,
                    ];
                    $invoice->update([
                        'payment_ref' => $normalized['reference'],
                        'payment_url' => $normalized['checkout_url'],
                        'payment_channel' => $channel,
                        'payment_gateway_payload' => json_encode($normalized),
                    ]);

                    return $normalized;
                }
            }
            Log::warning('[PaymentGateway] Paydisini create failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('[PaymentGateway] Paydisini Exception: ' . $e->getMessage());
        }

        if (($config['environment'] ?? 'sandbox') === 'production') {
            return ['success' => false, 'provider' => 'paydisini', 'environment' => 'production', 'error' => 'Gagal membuat transaksi Paydisini. Silakan coba beberapa saat lagi atau gunakan transfer bank manual.'];
        }

        return $this->createSimulatedTransaction($invoice, $channel, $referenceId);
    }

    /**
     * Buat transaksi via Mayar API
     */
    protected function createMayarTransaction(Invoice $invoice, string $channel, string $referenceId, array $config, ?string $returnUrl = null): array
    {
        $endpoint = 'https://api.mayar.id/hl/v1/payment/create';
        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $payer = $this->resolveInvoicePayer($invoice);

        $payload = [
            'name' => $payer['name'],
            'email' => filter_var($payer['email'], FILTER_VALIDATE_EMAIL) ? $payer['email'] : 'billing@apm.net',
            'mobile' => $payer['phone'] !== '' ? $payer['phone'] : '081234567890',
            'amount' => $amount,
            'description' => $invoice->notes ?: ('Pembayaran ' . $invoice->invoice_number),
            'redirectUrl' => $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id),
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $config['api_key'],
                'Content-Type' => 'application/json'
            ])->timeout(15)->post($endpoint, $payload);

            if ($response->successful()) {
                $res = $response->json();
                $data = $res['data'] ?? [];
                if (!empty($data['link'])) {
                    $normalized = [
                        'success' => true,
                        'provider' => 'mayar',
                        'reference' => (string) ($data['id'] ?? $referenceId),
                        'payment_method' => $channel,
                        'channel_code' => $channel,
                        'checkout_url' => $data['link'] ?? null,
                        'amount' => $amount,
                        'instructions' => [
                            'Klik tombol Buka Portal Pembayaran Mayar.',
                            'Pilih metode pembayaran yang tersedia di Mayar.',
                            'Selesaikan pembayaran sebelum batas waktu berakhir.'
                        ],
                        'raw' => $data,
                    ];
                    $invoice->update([
                        'payment_ref' => $normalized['reference'],
                        'payment_url' => $normalized['checkout_url'],
                        'payment_channel' => $channel,
                        'payment_gateway_payload' => json_encode($normalized),
                    ]);

                    return $normalized;
                }
            }
            Log::warning('[PaymentGateway] Mayar create failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('[PaymentGateway] Mayar Exception: ' . $e->getMessage());
        }

        if (($config['environment'] ?? 'sandbox') === 'production') {
            return ['success' => false, 'provider' => 'mayar', 'environment' => 'production', 'error' => 'Gagal membuat transaksi Mayar. Silakan coba beberapa saat lagi atau gunakan transfer bank manual.'];
        }

        return $this->createSimulatedTransaction($invoice, $channel, $referenceId);
    }

    /**
     * Buat Transaksi Simulator Sandbox (Untuk testing tanpa API key atau mode instan)
     */
    protected function createSimulatedTransaction(Invoice $invoice, string $channel, string $referenceId, ?string $returnUrl = null): array
    {
        $amount = (int) round($invoice->remaining > 0 ? $invoice->remaining : $invoice->amount);
        $codePrefix = match ($channel) {
            'BCAVA' => '7000',
            'BRIVA' => '1280',
            'BNIVA' => '8808',
            'MANDIRIVA' => '8950',
            'PERMATAVA' => '8528',
            'CIMBVA' => '2020',
            'BSIVA' => '9000',
            'ALFAMART' => '1100',
            'INDOMARET' => '2200',
            default => '9901'
        };
        $payCode = $codePrefix . str_pad($invoice->id, 8, '0', STR_PAD_LEFT);

        $simulatedData = [
            'success' => true,
            'provider' => 'simulator',
            'reference' => $referenceId,
            'merchant_ref' => $invoice->invoice_number,
            'payment_method' => $channel,
            'channel_code' => $channel,
            'checkout_url' => $returnUrl ?: url('/payment-gateway/pay/' . $invoice->id),
            'qr_string' => $channel === 'QRIS' ? '00020101021226580014ID.LINKAJA.WWW0118936009110021000' . $invoice->id : null,
            'pay_code' => $payCode,
            'amount' => $amount,
            'expired_time' => time() + (24 * 3600),
            'instructions' => [
                'Buka aplikasi M-Banking atau E-Wallet Anda.',
                'Pilih menu ' . ($channel === 'QRIS' ? 'Scan QRIS' : (in_array($channel, ['ALFAMART', 'INDOMARET']) ? 'Pembayaran Merchant di Kasir' : 'Transfer Virtual Account')) . '.',
                $channel === 'QRIS' ? 'Arahkan kamera ke kode QR di atas.' : 'Masukkan kode pembayaran: ' . $payCode,
                'Periksa nominal pembayaran (Rp ' . number_format($amount, 0, ',', '.') . ').',
                'Konfirmasi pembayaran dan masukkan PIN Anda.',
                'Sistem akan otomatis memverifikasi pembayaran dalam hitungan detik.'
            ]
        ];

        $invoice->update([
            'payment_ref' => $referenceId,
            'payment_url' => $simulatedData['checkout_url'],
            'payment_channel' => $channel,
            'payment_gateway_payload' => json_encode($simulatedData)
        ]);

        return $simulatedData;
    }

    /**
     * Selesaikan Invoice secara otomatis (Settlement/Lunas) — Idempotent & Lock-Safe
     * Dapat dipanggil dari Webhook resmi Tripay/Midtrans/Xendit/Duitku/iPaymu/Paydisini/Mayar atau Simulator
     */
    public function settleInvoice(Invoice $invoice, array $payload = []): bool
    {
        $channel = strtoupper((string) ($payload['channel'] ?? $invoice->payment_channel ?? 'PAYMENT_GATEWAY'));
        $refId = (string) ($payload['reference'] ?? $invoice->payment_ref ?? ('PG-' . time()));

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::withoutGlobalScopes()
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes()->with(['reseller' => fn ($r) => $r->withoutGlobalScopes()]),
                    'reseller' => fn ($q) => $q->withoutGlobalScopes(),
                    'payments' => fn ($q) => $q->withoutGlobalScopes(),
                ])
                ->where('id', $invoice->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedInvoice) {
                DB::rollBack();
                return false;
            }

            if ($lockedInvoice->status === 'cancelled') {
                DB::rollBack();
                Log::warning('[PaymentGatewayService] Rejected settlement for cancelled invoice', [
                    'invoice_id' => $lockedInvoice->id,
                    'reference' => $refId,
                ]);
                return false;
            }

            if ($lockedInvoice->status === 'paid') {
                DB::commit();
                return true; // Sudah lunas sebelumnya (idempotent)
            }

            // Validasi nominal pembayaran dari webhook jika tersedia (cegah pelunasan dengan nominal kurang)
            $expectedRemaining = (int) round($lockedInvoice->remaining > 0 ? $lockedInvoice->remaining : $lockedInvoice->amount);
            if (isset($payload['paid_amount']) && is_numeric($payload['paid_amount'])) {
                $paidAmount = (int) round((float) $payload['paid_amount']);
                if ($paidAmount + 1 < $expectedRemaining) {
                    DB::rollBack();
                    Log::warning('[PaymentGatewayService] Rejected underpaid webhook settlement', [
                        'invoice_id' => $lockedInvoice->id,
                        'expected' => $expectedRemaining,
                        'paid_amount' => $paidAmount,
                        'reference' => $refId,
                    ]);
                    return false;
                }
            }

            // Cegah duplikasi payment bila webhook terkirim dua kali dengan reference sama
            if ($refId !== '' && Payment::withoutGlobalScopes()
                ->where('invoice_id', $lockedInvoice->id)
                ->where('reference_number', $refId)
                ->exists()
            ) {
                DB::commit();
                return true;
            }

            $amount = (int) round($lockedInvoice->remaining > 0 ? $lockedInvoice->remaining : $lockedInvoice->amount);

            // 1. Buat record pembayaran terverifikasi (otomatis memicu Payment::syncInvoiceStatus & lepas isolir)
            Payment::create([
                'company_id' => $lockedInvoice->company_id,
                'invoice_id' => $lockedInvoice->id,
                'customer_id' => $lockedInvoice->customer_id,
                'amount' => $amount,
                'payment_method' => 'payment_gateway',
                'payment_channel' => $channel,
                'payment_date' => Carbon::now(),
                'reference_number' => $refId,
                'status' => 'verified',
                'notes' => 'Pembayaran Otomatis via Payment Gateway (' . $channel . '). Ref: ' . $refId,
                'collected_by' => null, // Diproses oleh sistem otomatis
            ]);

            // 2. Update status invoice ke Paid
            $lockedInvoice->update([
                'status' => 'paid',
                'payment_channel' => $channel,
            ]);

            $customer = $lockedInvoice->customer;

            // 3. JIKA INVOICE RESELLER SALDO (Top Up Mandiri atau Pelunasan Kasbon — mendukung mitra dengan maupun tanpa customer_id)
            if ($lockedInvoice->is_reseller_balance) {
                $targetResellerId = $lockedInvoice->reseller_id ?: $customer?->reseller?->id;
                $reseller = $targetResellerId
                    ? Reseller::withoutGlobalScopes()->where('id', $targetResellerId)->lockForUpdate()->first()
                    : null;

                if ($reseller) {
                    $isTopUp = str_contains(strtolower($lockedInvoice->notes ?? ''), 'top up')
                            || str_contains(strtolower($lockedInvoice->notes ?? ''), 'isi saldo');

                    if ($isTopUp) {
                        $reseller->balance = (float) $reseller->balance + $amount;
                        $reseller->save();

                        ResellerTransaction::create([
                            'reseller_id' => $reseller->id,
                            'type' => 'credit',
                            'amount' => $amount,
                            'description' => 'Top Up Saldo Mandiri Otomatis via Payment Gateway (' . $channel . ')',
                            'reference_id' => $refId,
                        ]);
                    }
                }
            }

            DB::commit();
            if ($lockedInvoice->is_reseller_balance) {
                \App\Support\ResellerDepositPolicy::invalidateInertiaResellerMetaCache();
            }
            Log::info("[PaymentGateway] Settle Invoice Success: {$lockedInvoice->invoice_number} ({$refId}) Amount: {$amount}");
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("[PaymentGateway] Settle Invoice Failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Top up saldo mandiri untuk reseller (mendukung mitra mandiri tanpa customer_id maupun reseller pelanggan).
     */
    public function createResellerTopUp(Reseller $reseller, float $amount, string $channel = 'QRIS'): array
    {
        $reseller->loadMissing(['customer', 'user']);
        $companyId = $reseller->company_id
            ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: 1));

        // Buat invoice baru untuk transaksi top up ini (terhubung ke reseller_id & opsional customer_id)
        $invoice = Invoice::create([
            'company_id' => $companyId,
            'customer_id' => $reseller->customer_id,
            'reseller_id' => $reseller->id,
            'amount' => $amount,
            'status' => 'unpaid',
            'issued_date' => Carbon::now(),
            'due_date' => Carbon::now()->addDay(),
            'period_month' => (int) date('n'),
            'period_year' => (int) date('Y'),
            'is_reseller_balance' => true,
            'notes' => 'Top Up Saldo Mandiri Reseller via Payment Gateway (' . strtoupper($channel) . ') [Reseller #' . $reseller->id . ']',
        ]);

        try {
            $result = $this->createPaymentTransaction($invoice, $channel);
        } catch (\Throwable $e) {
            // Rollback invoice agar tidak meninggalkan tagihan unpaid hantu saat API Payment Gateway error
            try {
                $invoice->delete();
            } catch (\Throwable $delErr) {
                Log::warning('[PaymentGateway] Gagal menghapus invoice orphan top-up reseller #' . $invoice->id . ': ' . $delErr->getMessage());
            }
            throw $e;
        }

        if (empty($result['success'])) {
            // Jangan tinggalkan invoice unpaid hantu saat pembuatan transaksi VA/QRIS di Payment Gateway gagal
            try {
                $invoice->delete();
            } catch (\Throwable $delErr) {
                Log::warning('[PaymentGateway] Gagal menghapus invoice top-up gagal #' . $invoice->id . ': ' . $delErr->getMessage());
            }
            $result['invoice_id'] = null;
            return $result;
        }

        $result['invoice_id'] = $invoice->id;
        return $result;
    }

    /**
     * Ambil kebijakan biaya layanan Payment Gateway untuk pembelian voucher hotspot mandiri (ditanggung pembeli).
     */
    public function getHotspotFeePolicy(?int $companyId = null): array
    {
        $readSetting = function (string $key, $default) use ($companyId) {
            if ($companyId) {
                $company = \App\Models\Company::find($companyId);
                if ($company) {
                    $val = $company->getSetting($key);
                    if ($val !== null && $val !== '') {
                        return $val;
                    }
                }
            }
            return Setting::get($key, $default);
        };

        return [
            'qris_percent' => max(0.0, (float) $readSetting('hotspot_fee_qris_percent', '0.7')),
            'va_fixed' => max(0, (int) round((float) $readSetting('hotspot_fee_va_fixed', '3500'))),
            'retail_fixed' => max(0, (int) round((float) $readSetting('hotspot_fee_retail_fixed', '5000'))),
        ];
    }

    /**
     * Hitung biaya layanan Payment Gateway yang dibebankan ke pembeli (ditanggung pembeli).
     */
    public function calculateHotspotGatewayFee(array $channelMeta, int $subtotal, ?int $companyId = null): int
    {
        if ($subtotal <= 0) {
            return 0;
        }

        $apiFee = (int) round((float) ($channelMeta['fee'] ?? 0));
        $policy = $this->getHotspotFeePolicy($companyId);
        $code = strtoupper((string) ($channelMeta['code'] ?? ''));
        $group = (string) ($channelMeta['group'] ?? '');

        if ($group === 'E-Wallet & QR' || $code === 'QRIS') {
            $configuredFee = $policy['qris_percent'] > 0
                ? (int) ceil($subtotal * ($policy['qris_percent'] / 100))
                : 0;
        } elseif ($group === 'Convenience Store' || in_array($code, ['ALFAMART', 'INDOMARET'], true)) {
            $configuredFee = $policy['retail_fixed'];
        } else {
            $configuredFee = $policy['va_fixed'];
        }

        return max($apiFee, $configuredFee);
    }

    /**
     * Ambil daftar saluran pembayaran beserta estimasi biaya admin yang ditanggung pembeli.
     */
    public function getHotspotChannelsWithFees(?int $companyId = null, int $subtotal = 10000): array
    {
        $channels = $this->getAvailableChannels($companyId, max(10000, $subtotal));

        return array_map(function (array $ch) use ($subtotal, $companyId) {
            $buyerFee = $this->calculateHotspotGatewayFee($ch, $subtotal, $companyId);
            $ch['buyer_fee'] = $buyerFee;
            $ch['total_amount'] = $subtotal + $buyerFee;
            return $ch;
        }, $channels);
    }

    /**
     * Buat transaksi Payment Gateway untuk pembelian Voucher Hotspot Mandiri (HotspotVoucherOrder).
     * Seluruh nominal (harga voucher + biaya gateway) ditanggung pembeli; voucher terbit HANYA setelah PAID.
     */
    public function createHotspotVoucherTransaction(HotspotVoucherOrder $order, string $channel = 'QRIS'): array
    {
        $order->loadMissing('profile');
        $config = $this->getConfig($order->company_id);
        $provider = $config['provider'] ?? 'none';
        $isProduction = ($config['environment'] ?? 'sandbox') === 'production';
        $amount = (int) round((float) $order->total_amount);
        $requestedChannel = strtoupper(trim($channel ?: 'QRIS'));
        $merchantOrderId = $order->order_number . '-' . time();
        $returnUrl = url('/hotspot/beli?order=' . urlencode($order->order_number));
        $callbackUrl = url('/api/payment-gateway/callback');

        $productTitle = mb_substr(
            'Voucher Hotspot ' . ($order->profile?->name ?? 'WiFi') . ($order->quantity > 1 ? " x{$order->quantity}" : ''),
            0,
            100
        );
        $buyerName = trim((string) ($order->buyer_name ?: 'Pembeli Hotspot'));
        $buyerEmail = 'hotspot-' . $order->id . '@vizbill.viruzs.net';
        $rawPhone = preg_replace('/[^0-9]/', '', (string) ($order->buyer_phone ?? ''));
        if (str_starts_with($rawPhone, '62')) {
            $rawPhone = '0' . substr($rawPhone, 2);
        } elseif (str_starts_with($rawPhone, '8')) {
            $rawPhone = '0' . $rawPhone;
        }
        $buyerPhone = strlen($rawPhone) >= 9 ? substr($rawPhone, 0, 15) : '081234567890';

        // 1. DUITKU
        if ($provider === 'duitku' && !empty($config['api_key']) && !empty($config['merchant_id'])) {
            if ($amount < 10000) {
                return [
                    'success' => false,
                    'provider' => 'duitku',
                    'channel_code' => $requestedChannel,
                    'error' => 'Minimal transaksi online melalui Duitku adalah Rp 10.000 (total saat ini Rp ' . number_format($amount, 0, ',', '.') . '). Naikkan jumlah voucher atau pilih paket >= Rp 10.000.',
                ];
            }

            $activeChannels = $this->getDuitkuActiveChannels($config, $amount);
            $duitkuMethod = null;
            $resolvedCode = $requestedChannel;
            $resolvedName = $requestedChannel;
            $resolvedGroup = 'Virtual Account';

            foreach ($activeChannels as $ch) {
                if (strtoupper($ch['code']) === $requestedChannel || strtoupper($ch['duitku_code'] ?? '') === $requestedChannel) {
                    $duitkuMethod = $ch['duitku_code'];
                    $resolvedCode = $ch['code'];
                    $resolvedName = $ch['name'];
                    $resolvedGroup = $ch['group'];
                    break;
                }
            }

            if (!$duitkuMethod && empty($activeChannels)) {
                foreach ($this->getDuitkuChannelCatalog() as $dCode => $meta) {
                    if ($meta['code'] === $requestedChannel || $dCode === $requestedChannel) {
                        $duitkuMethod = $dCode;
                        $resolvedCode = $meta['code'];
                        $resolvedName = $meta['name'];
                        $resolvedGroup = $meta['group'];
                        break;
                    }
                }
            }

            if (!$duitkuMethod) {
                if (!empty($activeChannels) && $requestedChannel === 'QRIS') {
                    $first = $activeChannels[0];
                    $duitkuMethod = $first['duitku_code'];
                    $resolvedCode = $first['code'];
                    $resolvedName = $first['name'];
                    $resolvedGroup = $first['group'];
                } else {
                    return [
                        'success' => false,
                        'provider' => 'duitku',
                        'channel_code' => $requestedChannel,
                        'error' => "Metode pembayaran {$requestedChannel} belum aktif pada akun Duitku. Silakan pilih saluran pembayaran lain yang tersedia.",
                    ];
                }
            }

            $endpoint = $isProduction
                ? 'https://passport.duitku.com/webapi/api/merchant/v2/inquiry'
                : 'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry';

            $vaName = preg_replace('/[^A-Za-z0-9 ]/', '', $buyerName);
            $vaName = trim(substr($vaName ?: 'Pelanggan', 0, 20)) ?: 'Pelanggan';
            $signature = md5($config['merchant_id'] . $merchantOrderId . $amount . $config['api_key']);

            $payload = [
                'merchantCode' => $config['merchant_id'],
                'paymentAmount' => $amount,
                'paymentMethod' => $duitkuMethod,
                'merchantOrderId' => $merchantOrderId,
                'productDetails' => $productTitle,
                'customerVaName' => $vaName,
                'email' => $buyerEmail,
                'phoneNumber' => $buyerPhone,
                'itemDetails' => [[
                    'name' => $productTitle,
                    'price' => $amount,
                    'quantity' => 1,
                ]],
                'callbackUrl' => $callbackUrl,
                'returnUrl' => $returnUrl,
                'signature' => $signature,
                'expiryPeriod' => 60,
            ];

            try {
                $response = Http::timeout(15)->post($endpoint, $payload);
                $data = $response->json();

                if ($response->successful() && is_array($data) && (($data['statusCode'] ?? '') === '00')) {
                    $vaOrCode = $data['vaNumber'] ?? null;
                    $qrString = $data['qrString'] ?? null;
                    $paymentUrl = $data['paymentUrl'] ?? null;
                    $reference = $data['reference'] ?? $merchantOrderId;
                    $finalAmount = (int) round((float) ($data['amount'] ?? $amount));

                    $instructions = match ($resolvedGroup) {
                        'E-Wallet & QR' => [
                            'Buka aplikasi m-Banking atau E-Wallet (GoPay, OVO, DANA, ShopeePay, LinkAja, QRIS Bank).',
                            'Scan kode QR di atas (atau buka tautan pembayaran Duitku).',
                            'Pastikan nominal sesuai: Rp ' . number_format($finalAmount, 0, ',', '.') . '.',
                            'Voucher akan otomatis muncul di halaman ini beberapa detik setelah pembayaran sukses.',
                        ],
                        'Convenience Store' => [
                            'Kunjungi gerai ' . $resolvedName . ' terdekat.',
                            'Berikan Kode Pembayaran kepada kasir: ' . ($vaOrCode ?: '-'),
                            'Bayar sesuai nominal Rp ' . number_format($finalAmount, 0, ',', '.') . ' dan simpan struk.',
                        ],
                        default => [
                            'Buka aplikasi m-Banking / Internet Banking / ATM untuk ' . $resolvedName . '.',
                            'Pilih menu Virtual Account dan masukkan nomor VA: ' . ($vaOrCode ?: '-'),
                            'Pastikan nama (' . $vaName . ') & nominal Rp ' . number_format($finalAmount, 0, ',', '.') . ' sudah sesuai.',
                            'Setelah bayar, klik Cek Status Pembayaran (atau tunggu beberapa detik). Voucher tampil otomatis.',
                        ],
                    };

                    $normalized = [
                        'success' => true,
                        'provider' => 'duitku',
                        'environment' => $isProduction ? 'production' : 'sandbox',
                        'reference' => $reference,
                        'merchant_ref' => $merchantOrderId,
                        'payment_method' => $resolvedName,
                        'channel_code' => $resolvedCode,
                        'group' => $resolvedGroup,
                        'pay_code' => $vaOrCode,
                        'qr_string' => $qrString,
                        'checkout_url' => $paymentUrl,
                        'amount' => $finalAmount,
                        'expired_time' => now()->addMinutes(60)->timestamp,
                        'instructions' => $instructions,
                    ];

                    $order->update([
                        'payment_provider' => 'duitku',
                        'payment_channel' => $resolvedCode,
                        'payment_ref' => $reference,
                        'payment_url' => $paymentUrl,
                        'pay_code' => $vaOrCode,
                        'qr_string' => $qrString,
                        'payment_payload' => json_encode($normalized),
                        'expires_at' => now()->addMinutes(60),
                    ]);

                    return $normalized;
                }

                $apiMsg = is_array($data)
                    ? ($data['Message'] ?? $data['statusMessage'] ?? $data['message'] ?? $response->body())
                    : $response->body();
                Log::warning('[HotspotGateway] Duitku create failed: ' . $response->body());
                if ($isProduction) {
                    return [
                        'success' => false,
                        'provider' => 'duitku',
                        'channel_code' => $resolvedCode,
                        'error' => 'Duitku menolak permintaan pembayaran: ' . mb_substr((string) $apiMsg, 0, 180),
                    ];
                }
            } catch (\Throwable $e) {
                Log::error('[HotspotGateway] Duitku Exception: ' . $e->getMessage());
                if ($isProduction) {
                    return [
                        'success' => false,
                        'provider' => 'duitku',
                        'channel_code' => $resolvedCode,
                        'error' => 'Koneksi ke server Duitku bermasalah. Silakan coba kembali.',
                    ];
                }
            }
        }

        // 2. TRIPAY
        if ($provider === 'tripay' && !empty($config['api_key']) && !empty($config['private_key'])) {
            $endpoint = $isProduction
                ? 'https://tripay.co.id/api/transaction/create'
                : 'https://tripay.co.id/api-sandbox/transaction/create';
            $signature = hash_hmac('sha256', $config['merchant_id'] . $merchantOrderId . $amount, $config['private_key']);

            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $config['api_key'],
                ])->timeout(15)->post($endpoint, [
                    'method' => $requestedChannel === 'QRIS' ? 'QRISC' : $requestedChannel,
                    'merchant_ref' => $merchantOrderId,
                    'amount' => $amount,
                    'customer_name' => $buyerName,
                    'customer_email' => $buyerEmail,
                    'customer_phone' => $buyerPhone,
                    'order_items' => [[
                        'sku' => $order->order_number,
                        'name' => $productTitle,
                        'price' => $amount,
                        'quantity' => 1,
                    ]],
                    'callback_url' => $callbackUrl,
                    'return_url' => $returnUrl,
                    'expired_time' => time() + 3600,
                    'signature' => $signature,
                ]);

                if ($response->successful()) {
                    $data = $response->json('data') ?? [];
                    $normalized = [
                        'success' => true,
                        'provider' => 'tripay',
                        'reference' => $data['reference'] ?? $merchantOrderId,
                        'merchant_ref' => $data['merchant_ref'] ?? $merchantOrderId,
                        'payment_method' => $data['payment_name'] ?? $requestedChannel,
                        'channel_code' => $requestedChannel,
                        'checkout_url' => $data['checkout_url'] ?? null,
                        'qr_string' => $data['qr_string'] ?? null,
                        'pay_code' => $data['pay_code'] ?? null,
                        'amount' => (int) ($data['amount'] ?? $amount),
                        'expired_time' => $data['expired_time'] ?? (time() + 3600),
                        'instructions' => $data['instructions'] ?? [],
                    ];

                    $order->update([
                        'payment_provider' => 'tripay',
                        'payment_channel' => $requestedChannel,
                        'payment_ref' => $normalized['reference'],
                        'payment_url' => $normalized['checkout_url'],
                        'pay_code' => $normalized['pay_code'],
                        'qr_string' => $normalized['qr_string'],
                        'payment_payload' => json_encode($normalized),
                        'expires_at' => now()->addMinutes(60),
                    ]);

                    return $normalized;
                }
                Log::warning('[HotspotGateway] Tripay create failed: ' . $response->body());
                if ($isProduction) {
                    return ['success' => false, 'provider' => 'tripay', 'error' => 'Gagal membuat transaksi Tripay.'];
                }
            } catch (\Throwable $e) {
                Log::error('[HotspotGateway] Tripay Exception: ' . $e->getMessage());
                if ($isProduction) {
                    return ['success' => false, 'provider' => 'tripay', 'error' => 'Koneksi Tripay bermasalah.'];
                }
            }
        }

        // 3. MIDTRANS
        if ($provider === 'midtrans' && !empty($config['api_key'])) {
            $endpoint = $isProduction
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Basic ' . base64_encode($config['api_key'] . ':'),
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(15)->post($endpoint, [
                    'transaction_details' => [
                        'order_id' => $merchantOrderId,
                        'gross_amount' => $amount,
                    ],
                    'customer_details' => [
                        'first_name' => $buyerName,
                        'email' => $buyerEmail,
                        'phone' => $buyerPhone,
                    ],
                    'callbacks' => [
                        'finish' => $returnUrl,
                    ],
                ]);
                if ($response->successful()) {
                    $data = $response->json();
                    $normalized = [
                        'success' => true,
                        'provider' => 'midtrans',
                        'reference' => $merchantOrderId,
                        'merchant_ref' => $merchantOrderId,
                        'payment_method' => $requestedChannel,
                        'channel_code' => $requestedChannel,
                        'checkout_url' => $data['redirect_url'] ?? null,
                        'amount' => $amount,
                        'expired_time' => time() + 3600,
                        'instructions' => ['Klik tombol Buka Halaman Pembayaran Midtrans lalu selesaikan pembayaran.'],
                    ];
                    $order->update([
                        'payment_provider' => 'midtrans',
                        'payment_channel' => $requestedChannel,
                        'payment_ref' => $merchantOrderId,
                        'payment_url' => $normalized['checkout_url'],
                        'payment_payload' => json_encode($normalized),
                        'expires_at' => now()->addMinutes(60),
                    ]);
                    return $normalized;
                }
                if ($isProduction) {
                    return ['success' => false, 'provider' => 'midtrans', 'error' => 'Gagal membuat transaksi Midtrans.'];
                }
            } catch (\Throwable $e) {
                if ($isProduction) {
                    return ['success' => false, 'provider' => 'midtrans', 'error' => 'Koneksi Midtrans bermasalah.'];
                }
            }
        }

        // 4. XENDIT
        if ($provider === 'xendit' && !empty($config['api_key'])) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Basic ' . base64_encode($config['api_key'] . ':'),
                    'Content-Type' => 'application/json',
                ])->timeout(15)->post('https://api.xendit.co/v2/invoices', [
                    'external_id' => $merchantOrderId,
                    'amount' => $amount,
                    'payer_email' => $buyerEmail,
                    'description' => $productTitle,
                    'invoice_duration' => 3600,
                    'customer' => [
                        'given_names' => $buyerName,
                        'mobile_number' => $buyerPhone,
                    ],
                    'success_redirect_url' => $returnUrl,
                    'failure_redirect_url' => $returnUrl,
                ]);
                if ($response->successful()) {
                    $data = $response->json();
                    $normalized = [
                        'success' => true,
                        'provider' => 'xendit',
                        'reference' => $data['id'] ?? $merchantOrderId,
                        'merchant_ref' => $merchantOrderId,
                        'payment_method' => $requestedChannel,
                        'channel_code' => $requestedChannel,
                        'checkout_url' => $data['invoice_url'] ?? null,
                        'amount' => $amount,
                        'expired_time' => time() + 3600,
                        'instructions' => ['Klik tombol Buka Halaman Pembayaran Xendit lalu selesaikan pembayaran.'],
                    ];
                    $order->update([
                        'payment_provider' => 'xendit',
                        'payment_channel' => $requestedChannel,
                        'payment_ref' => $normalized['reference'],
                        'payment_url' => $normalized['checkout_url'],
                        'payment_payload' => json_encode($normalized),
                        'expires_at' => now()->addMinutes(60),
                    ]);
                    return $normalized;
                }
                if ($isProduction) {
                    return ['success' => false, 'provider' => 'xendit', 'error' => 'Gagal membuat transaksi Xendit.'];
                }
            } catch (\Throwable $e) {
                if ($isProduction) {
                    return ['success' => false, 'provider' => 'xendit', 'error' => 'Koneksi Xendit bermasalah.'];
                }
            }
        }

        if ($provider === 'none') {
            return [
                'success' => false,
                'provider' => 'none',
                'error' => 'Payment Gateway belum diaktifkan oleh Admin ISP.',
            ];
        }

        if ($isProduction && $provider !== 'simulator') {
            return [
                'success' => false,
                'provider' => $provider,
                'error' => 'Konfigurasi Payment Gateway (' . strtoupper($provider) . ') belum lengkap untuk transaksi production.',
            ];
        }

        // Sandbox Simulator fallback
        $codePrefix = match ($requestedChannel) {
            'BCAVA' => '7000',
            'BRIVA' => '1280',
            'BNIVA' => '8808',
            'MANDIRIVA' => '8950',
            'PERMATAVA' => '8528',
            'CIMBVA' => '2020',
            'BSIVA' => '9000',
            'ALFAMART' => '1100',
            'INDOMARET' => '2200',
            default => '9901',
        };
        $payCode = $codePrefix . str_pad((string) $order->id, 8, '0', STR_PAD_LEFT);
        $qrString = '00020101021226580014ID.VIZBILL.HS0118936009110022000' . str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
        $simData = [
            'success' => true,
            'provider' => 'simulator',
            'environment' => 'sandbox',
            'reference' => $merchantOrderId,
            'merchant_ref' => $merchantOrderId,
            'payment_method' => $requestedChannel,
            'channel_code' => $requestedChannel,
            'pay_code' => $payCode,
            'qr_string' => $qrString,
            'checkout_url' => $returnUrl,
            'amount' => $amount,
            'expired_time' => time() + 3600,
            'instructions' => [
                'Mode Simulator Sandbox aktif (bukan transaksi uang asli).',
                'Kode pembayaran / QR dummy siap diuji menggunakan tombol Simulasi Bayar Sukses.',
            ],
        ];

        $order->update([
            'payment_provider' => 'simulator',
            'payment_channel' => $requestedChannel,
            'payment_ref' => $merchantOrderId,
            'payment_url' => $returnUrl,
            'pay_code' => $payCode,
            'qr_string' => $qrString,
            'payment_payload' => json_encode($simData),
            'expires_at' => now()->addMinutes(60),
        ]);

        return $simData;
    }

    /**
     * Cek status transaksi Duitku untuk order pembelian voucher hotspot.
     */
    public function checkHotspotOrderDuitkuStatus(HotspotVoucherOrder $order): array
    {
        if ($order->status === 'paid') {
            return [
                'paid' => true,
                'status' => '00',
                'message' => 'Pembayaran lunas dan voucher sudah diterbitkan.',
            ];
        }

        $config = $this->getConfig($order->company_id);
        if (($config['provider'] ?? 'none') !== 'duitku' || empty($config['merchant_id']) || empty($config['api_key'])) {
            return [
                'paid' => false,
                'status' => 'PENDING',
                'message' => 'Menunggu konfirmasi otomatis dari Payment Gateway.',
            ];
        }

        $stored = json_decode((string) ($order->payment_payload ?? '{}'), true);
        $merchantOrderId = $stored['merchant_ref'] ?? $stored['merchantOrderId'] ?? $order->payment_ref ?? null;
        if (!$merchantOrderId) {
            return [
                'paid' => false,
                'status' => 'NO_ORDER',
                'message' => 'Transaksi pembayaran belum dibuat.',
            ];
        }

        $isProduction = ($config['environment'] ?? 'sandbox') === 'production';
        $endpoint = $isProduction
            ? 'https://passport.duitku.com/webapi/api/merchant/transactionStatus'
            : 'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus';

        $signature = md5($config['merchant_id'] . $merchantOrderId . $config['api_key']);

        try {
            $response = Http::timeout(12)->post($endpoint, [
                'merchantCode' => $config['merchant_id'],
                'merchantOrderId' => $merchantOrderId,
                'signature' => $signature,
            ]);
            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                $statusCode = (string) ($data['statusCode'] ?? '');

                if ($statusCode === '00') {
                    $settled = $this->settleHotspotOrder($order, [
                        'channel' => $order->payment_channel ?? ($stored['channel_code'] ?? 'DUITKU'),
                        'reference' => $data['reference'] ?? $order->payment_ref ?? $merchantOrderId,
                        'paid_amount' => $data['amount'] ?? null,
                    ]);

                    return [
                        'paid' => $settled,
                        'status' => '00',
                        'message' => $settled
                            ? 'Pembayaran diterima! Voucher WiFi siap digunakan.'
                            : 'Pembayaran diterima, tetapi penerbitan voucher gagal. Hubungi admin.',
                    ];
                }

                if ($statusCode === '01') {
                    return [
                        'paid' => false,
                        'status' => '01',
                        'message' => 'Menunggu pembayaran masuk dari Duitku.',
                    ];
                }

                if ($statusCode === '02') {
                    $order->update(['status' => 'expired']);
                    return [
                        'paid' => false,
                        'status' => '02',
                        'expired' => true,
                        'message' => 'Waktu pembayaran sudah habis (kadaluarsa). Silakan buat pesanan baru.',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[HotspotGateway] Duitku status check error: ' . $e->getMessage());
        }

        return [
            'paid' => false,
            'status' => 'PENDING',
            'message' => 'Menunggu konfirmasi pembayaran.',
        ];
    }

    /**
     * Terbitkan voucher hotspot secara idempotent dan atomic setelah pembayaran terverifikasi LUNAS.
     */
    public function settleHotspotOrder(HotspotVoucherOrder $order, array $payload = []): bool
    {
        $channel = strtoupper((string) ($payload['channel'] ?? $order->payment_channel ?? 'PAYMENT_GATEWAY'));
        $refId = (string) ($payload['reference'] ?? $order->payment_ref ?? ('HS-' . time()));

        $radiusSvc = app(RadiusService::class);
        $createdVouchers = [];
        $profile = null;
        $lockedOrder = null;

        DB::beginTransaction();
        try {
            $lockedOrder = HotspotVoucherOrder::where('id', $order->id)->lockForUpdate()->first();
            if (!$lockedOrder) {
                DB::rollBack();
                return false;
            }

            if ($lockedOrder->status === 'paid') {
                DB::commit();
                return true;
            }

            $expectedTotal = (int) round((float) $lockedOrder->total_amount);
            if (isset($payload['paid_amount']) && is_numeric($payload['paid_amount'])) {
                $paidAmount = (int) round((float) $payload['paid_amount']);
                if ($paidAmount > 0 && $paidAmount + 1 < $expectedTotal) {
                    DB::rollBack();
                    Log::warning('[HotspotGateway] Rejected underpaid hotspot order', [
                        'order_number' => $lockedOrder->order_number,
                        'expected' => $expectedTotal,
                        'paid' => $paidAmount,
                    ]);
                    return false;
                }
            }

            $profile = VoucherProfile::withoutGlobalScopes()
                ->where('company_id', $lockedOrder->company_id ?: 1)
                ->find($lockedOrder->voucher_profile_id)
                ?? VoucherProfile::withoutGlobalScopes()->find($lockedOrder->voucher_profile_id);
            if (!$profile) {
                DB::rollBack();
                Log::error('[HotspotGateway] Missing VoucherProfile on order ' . $lockedOrder->order_number);
                return false;
            }

            $qty = max(1, (int) $lockedOrder->quantity);
            $generatedIds = [];
            for ($i = 0; $i < $qty; $i++) {
                $code = $this->generateUniqueHotspotVoucherCode($radiusSvc);
                $voucher = Voucher::create([
                    'company_id' => $lockedOrder->company_id ?: 1,
                    'voucher_profile_id' => $profile->id,
                    'sell_price' => (float) $profile->price,
                    'fee_reseller' => 0,
                    'reseller_id' => null,
                    'customer_id' => null,
                    'code' => $code,
                    'username' => $code,
                    'password' => $code,
                    'buyer_name' => $lockedOrder->buyer_name,
                    'buyer_phone' => $lockedOrder->buyer_phone,
                    'status' => 'available',
                    'is_active' => true,
                    'is_free' => false,
                    'payment_method' => 'payment_gateway',
                ]);
                $createdVouchers[] = $voucher;
                $generatedIds[] = $voucher->id;
            }

            $lockedOrder->update([
                'status' => 'paid',
                'paid_at' => Carbon::now(),
                'payment_channel' => $channel,
                'payment_ref' => $refId,
                'voucher_ids' => $generatedIds,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[HotspotGateway] Settle HotspotOrder failed: ' . $e->getMessage());
            return false;
        }

        if ($profile && !empty($createdVouchers)) {
            try {
                $radiusSvc->ensureVoucherProfileGroupSynced($profile);
                $radiusSvc->syncVouchers(collect($createdVouchers));
            } catch (\Throwable $e) {
                Log::warning('[HotspotGateway] RADIUS sync warning on order ' . $lockedOrder->order_number . ': ' . $e->getMessage());
            }
        }

        if ($lockedOrder && !empty($lockedOrder->buyer_phone) && !$lockedOrder->wa_sent_at && !empty($createdVouchers)) {
            $this->sendHotspotOrderWhatsappReceipt($lockedOrder, $profile, $createdVouchers);
        }

        Log::info("[HotspotGateway] Order {$lockedOrder->order_number} settled ({$channel} / {$refId}) -> " . count($createdVouchers) . " voucher(s).");

        return true;
    }

    protected function generateUniqueHotspotVoucherCode(RadiusService $radiusSvc): string
    {
        for ($attempt = 0; $attempt < 25; $attempt++) {
            $candidate = 'HS' . strtoupper(Str::random(6));
            $exists = Voucher::withoutGlobalScopes()
                ->where(function ($q) use ($candidate) {
                    $q->where('code', $candidate)->orWhere('username', $candidate);
                })
                ->exists();
            if ($exists) {
                continue;
            }
            if ($radiusSvc->isUsernameTakenAcrossSystem($candidate)) {
                continue;
            }
            return $candidate;
        }

        return 'HS' . strtoupper(Str::random(8));
    }

    protected function sendHotspotOrderWhatsappReceipt(HotspotVoucherOrder $order, ?VoucherProfile $profile, array $vouchers): void
    {
        try {
            if (Setting::get('wa_enabled', '0') !== '1') {
                return;
            }

            $wa = app(WhatsAppGatewayService::class);
            $status = $wa->getStatus();
            if (empty($status['connected'])) {
                return;
            }

            $companyName = Setting::get('company_name', 'WiFi Hotspot');
            $lines = [
                "*VOUCHER WIFI {$companyName}*",
                "Pesanan: {$order->order_number}",
                'Paket: ' . ($profile?->name ?? 'Hotspot') . ' (' . ($profile?->duration ?? '-') . ')',
                'Total Bayar: Rp ' . number_format((float) $order->total_amount, 0, ',', '.'),
                '',
                '*Kode Voucher / Login Anda:*',
            ];
            foreach ($vouchers as $idx => $v) {
                $num = count($vouchers) > 1 ? ($idx + 1) . '. ' : '';
                $lines[] = "{$num}`{$v->username}`";
            }
            $lines[] = '';
            $lines[] = 'Masukkan kode di atas pada halaman login WiFi Hotspot Anda. Terima kasih!';

            $res = $wa->sendMessage((string) $order->buyer_phone, implode("\n", $lines));
            if (!empty($res['success'])) {
                $order->update(['wa_sent_at' => Carbon::now()]);
            }
        } catch (\Throwable $e) {
            Log::warning('[HotspotGateway] WA receipt failed: ' . $e->getMessage());
        }
    }
}
