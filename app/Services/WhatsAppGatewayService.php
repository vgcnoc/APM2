<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppGatewayService
{
    /**
     * Dapatkan URL base WA Gateway Node.js
     */
    public function getGatewayUrl(): string
    {
        return rtrim(Setting::get('wa_gateway_url', 'http://127.0.0.1:3001'), '/');
    }

    /**
     * Cek status koneksi WA dan ambil QR code
     */
    public function getStatus(): array
    {
        $url = $this->getGatewayUrl();

        try {
            $response = Http::timeout(5)->get("{$url}/api/status");

            if ($response->successful()) {
                return $response->json();
            }

            return [
                'status' => 'error',
                'connected' => false,
                'message' => 'WA Gateway merespons dengan kode HTTP: ' . $response->status(),
                'engine' => 'Baileys Multi-Device Engine',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'offline',
                'connected' => false,
                'message' => 'Layanan WA Gateway (Port 3001) belum aktif di server. Jalankan `node wa-gateway/server.js`.',
                'error_detail' => $e->getMessage(),
                'engine' => 'Baileys Multi-Device Engine',
            ];
        }
    }

    /**
     * Kirim pesan WhatsApp (Teks atau Gambar)
     */
    public function sendMessage(string $phone, string $message, ?string $mediaUrl = null): array
    {
        $url = $this->getGatewayUrl();

        try {
            $payload = [
                'phone' => $phone,
                'message' => $message,
            ];

            if (!empty($mediaUrl)) {
                $payload['media_url'] = $mediaUrl;
            }

            $response = Http::timeout(25)->post("{$url}/api/send-message", $payload);
            $data = $response->json();

            if ($response->successful() && !empty($data['success'])) {
                return [
                    'success' => true,
                    'messageId' => $data['messageId'] ?? null,
                    'timestamp' => $data['timestamp'] ?? now()->toIso8601String(),
                ];
            }

            return [
                'success' => false,
                'gateway_offline' => $response->status() === 503,
                'message' => $data['message'] ?? 'Gagal mengirim pesan melalui WhatsApp Gateway.',
            ];
        } catch (\Exception $e) {
            Log::error("[WhatsAppGateway] Send message exception to {$phone}: " . $e->getMessage());
            return [
                'success' => false,
                'gateway_offline' => true,
                'message' => 'Koneksi ke gateway gagal: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Putuskan sesi / logout WA
     */
    public function logout(): array
    {
        $url = $this->getGatewayUrl();
        try {
            $response = Http::timeout(10)->post("{$url}/api/logout");
            return $response->json();
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Gagal logout dari gateway: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Restart layanan socket (opsional: $resetSession=true untuk menghapus sesi rusak & memaksa QR baru)
     */
    public function restart(bool $resetSession = false): array
    {
        $url = $this->getGatewayUrl();
        try {
            $response = Http::timeout(10)->post("{$url}/api/restart", [
                'reset_session' => $resetSession,
            ]);
            return $response->json() ?? [
                'success' => $response->successful(),
                'message' => $response->successful()
                    ? 'Layanan WhatsApp Gateway sedang direstart...'
                    : 'WA Gateway merespons kode HTTP ' . $response->status(),
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Gagal restart gateway: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Ambil daftar Grup WhatsApp yang diikuti oleh akun WA Gateway (untuk pilihan grup alert NOC).
     */
    public function getGroups(): array
    {
        $url = $this->getGatewayUrl();
        try {
            $response = Http::connectTimeout(4)->timeout(10)->get("{$url}/api/groups");
            $data = $response->json();
            if ($response->successful() && !empty($data['success'])) {
                return [
                    'success' => true,
                    'groups' => is_array($data['groups'] ?? null) ? $data['groups'] : [],
                ];
            }

            return [
                'success' => false,
                'message' => $data['message'] ?? 'Endpoint daftar grup belum tersedia di WA Gateway (restart service wa-gateway jika baru di-update).',
                'groups' => [],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Tidak dapat menghubungi WA Gateway: ' . $e->getMessage(),
                'groups' => [],
            ];
        }
    }

    /**
     * Konversi tautan undangan grup WhatsApp (https://chat.whatsapp.com/...) menjadi ID Grup (@g.us).
     */
    public function resolveInviteTarget(string $target): array
    {
        $url = $this->getGatewayUrl();
        try {
            $response = Http::connectTimeout(4)->timeout(18)->post("{$url}/api/resolve-invite", [
                'target' => $target,
            ]);
            $data = $response->json();
            if ($response->successful() && !empty($data['success']) && !empty($data['jid'])) {
                return [
                    'success' => true,
                    'jid' => (string) $data['jid'],
                    'subject' => $data['subject'] ?? null,
                    'resolved_from_invite' => !empty($data['resolved_from_invite']),
                ];
            }

            return [
                'success' => false,
                'message' => (string) ($data['message'] ?? 'Gagal mengonversi tautan undangan grup WhatsApp.'),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Tidak dapat menghubungi WA Gateway untuk membaca tautan grup: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Smart Salam Waktu Indonesia (Pagi / Siang / Sore / Malam)
     */
    public static function getTimeGreeting(): string
    {
        $hour = (int) now()->timezone('Asia/Jakarta')->format('H');
        if ($hour >= 4 && $hour < 11) {
            return 'Pagi';
        } elseif ($hour >= 11 && $hour < 15) {
            return 'Siang';
        } elseif ($hour >= 15 && $hour < 18) {
            return 'Sore';
        } else {
            return 'Malam';
        }
    }

    /**
     * Smart Spintax Parser
     * contoh: "{Halo|Hai|Selamat {salam}} {nama}" -> acak setiap penerima
     */
    public static function parseSpintax(string $text): string
    {
        return preg_replace_callback('/\{([^{}]*)\}/', function ($matches) {
            $parts = explode('|', $matches[1]);
            return $parts[array_rand($parts)];
        }, $text);
    }

    /**
     * Render Template Pintar dengan Variabel Personalisasi
     */
    public static function renderMessage(string $template, array $data): string
    {
        $companyId = !empty($data['company_id']) ? (int) $data['company_id'] : null;
        $brand = \App\Support\CompanyDomain::companyBrandProfile($companyId);
        $companyName = $brand['name'] ?: Setting::get('company_name', Setting::get('app_name', 'ISP Internet'));
        $salam = self::getTimeGreeting();
        $portalUrl = \App\Support\CompanyDomain::urlForCompany($companyId, '/login?portal=customer');
        $payUrl = !empty($data['invoice_id'])
            ? \App\Support\CompanyDomain::urlForCompany($companyId, '/payment-gateway/pay/' . (int) $data['invoice_id'])
            : \App\Support\CompanyDomain::urlForCompany($companyId, '/login');
        $isolirQuery = !empty($data['customer_id']) ? '?q=' . urlencode((string) $data['customer_id']) : '';
        $isolirUrl = \App\Support\CompanyDomain::urlForCompany($companyId, '/isolir' . $isolirQuery);

        $confirmPhoneRaw = trim((string) ($data['confirm_phone'] ?? ($brand['phone'] ?: Setting::get('company_phone', ''))));
        $confirmDigits = preg_replace('/[^0-9]/', '', $confirmPhoneRaw);
        if (str_starts_with($confirmDigits, '0')) {
            $confirmDigits = '62' . substr($confirmDigits, 1);
        } elseif (str_starts_with($confirmDigits, '8')) {
            $confirmDigits = '62' . $confirmDigits;
        }
        $waConfirmText = !empty($data['confirm_wa_text'])
            ? (string) $data['confirm_wa_text']
            : ('Halo Admin ' . $companyName
                . ', saya ' . ($data['name'] ?? 'Pelanggan')
                . ' (' . ($data['customer_id'] ?? $data['id'] ?? '-') . ')'
                . ' ingin mengirim bukti transfer pembayaran tagihan ' . ($data['invoice_number'] ?? '') . '.');
        $confirmWaUrl = $confirmDigits !== ''
            ? 'https://wa.me/' . $confirmDigits . '?text=' . rawurlencode(trim($waConfirmText))
            : $portalUrl;

        $variables = [
            '{nama}' => $data['name'] ?? 'Pelanggan',
            '{id_pelanggan}' => $data['customer_id'] ?? $data['id'] ?? '-',
            '{telepon}' => $data['phone'] ?? '-',
            '{paket}' => $data['package_name'] ?? 'Internet',
            '{tagihan}' => !empty($data['unpaid_amount']) ? 'Rp ' . number_format((float) $data['unpaid_amount'], 0, ',', '.') : 'Rp 0',
            '{total_tunggakan}' => !empty($data['total_unpaid_amount'])
                ? 'Rp ' . number_format((float) $data['total_unpaid_amount'], 0, ',', '.')
                : (!empty($data['unpaid_amount']) ? 'Rp ' . number_format((float) $data['unpaid_amount'], 0, ',', '.') : 'Rp 0'),
            '{nomor_invoice}' => $data['invoice_number'] ?? '-',
            '{periode}' => $data['period_label'] ?? '-',
            '{tanggal_terbit}' => $data['issued_date'] ?? '-',
            '{jatuh_tempo}' => $data['due_date'] ?? '-',
            '{alamat}' => $data['address'] ?? '-',
            '{area}' => $data['area_name'] ?? 'Pusat',
            '{salam}' => $salam,
            '{perusahaan}' => $companyName,
            '{link_portal}' => $portalUrl,
            '{link_bayar}' => $payUrl,
            '{link_isolir}' => $isolirUrl,
            '{user_login}' => $data['portal_username'] ?? '-',
            '{pass_login}' => $data['portal_password'] ?? 'Gunakan password akun Anda (hubungi CS jika lupa)',
            '{rekening_bank}' => $data['bank_accounts_text'] ?? 'Lihat rekening resmi di Portal Pelanggan',
            '{no_konfirmasi}' => $confirmPhoneRaw !== '' ? $confirmPhoneRaw : '-',
            '{link_konfirmasi_wa}' => $confirmWaUrl,
            '{nominal_bayar}' => array_key_exists('paid_amount', $data) && $data['paid_amount'] !== null
                ? 'Rp ' . number_format((float) $data['paid_amount'], 0, ',', '.')
                : (!empty($data['unpaid_amount']) ? 'Rp ' . number_format((float) $data['unpaid_amount'], 0, ',', '.') : 'Rp 0'),
            '{diskon}' => !empty($data['discount_amount'])
                ? 'Rp ' . number_format((float) $data['discount_amount'], 0, ',', '.')
                : 'Rp 0',
            '{metode_bayar}' => $data['payment_method_label'] ?? 'Pembayaran Resmi',
            '{waktu_bayar}' => $data['paid_at_formatted'] ?? now()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB',
            '{link_kwitansi}' => !empty($data['invoice_id'])
                ? \App\Support\CompanyDomain::urlForCompany($companyId, '/my/billing/' . (int) $data['invoice_id'] . '/print')
                : $portalUrl,
        ];

        $rendered = str_replace(array_keys($variables), array_values($variables), $template);

        // Eksekusi spintax anti-ban setelah variabel diisi
        return self::parseSpintax($rendered);
    }
}
