<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramBotService
{
    private const API_BASE = 'https://api.telegram.org';

    /**
     * Escape karakter khusus agar aman untuk Telegram parse_mode=HTML.
     */
    public static function escapeHtml(?string $text): string
    {
        return htmlspecialchars((string) ($text ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Parse target Chat ID Telegram.
     * Mendukung format:
     * - "123456789" (chat pribadi)
     * - "-1001234567890" (grup / supergroup / channel)
     * - "-1001234567890:42" atau "-1001234567890/42" (grup forum dengan message_thread_id)
     *
     * @return array{chat_id: string, thread_id: ?int}|null
     */
    public static function parseTarget(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $threadId = null;
        if (preg_match('/^([^:\/]+)[:\/](\d+)$/', $trimmed, $m)) {
            $chatId = trim($m[1]);
            $threadId = (int) $m[2];
        } else {
            $chatId = $trimmed;
        }

        // Validasi format: angka (positif/negatif) atau @channelusername
        if (!preg_match('/^(-?\d+|@[A-Za-z0-9_]{4,})$/', $chatId)) {
            return null;
        }

        return [
            'chat_id' => $chatId,
            'thread_id' => $threadId && $threadId > 0 ? $threadId : null,
        ];
    }

    /**
     * Verifikasi Bot Token via getMe.
     */
    public function getMe(string $botToken): array
    {
        $token = trim($botToken);
        if ($token === '') {
            return ['success' => false, 'message' => 'Bot Token Telegram belum diisi.'];
        }

        try {
            $response = Http::connectTimeout(5)->timeout(10)->get(self::API_BASE . "/bot{$token}/getMe");
            $data = $response->json();

            if ($response->successful() && !empty($data['ok']) && !empty($data['result'])) {
                $bot = $data['result'];
                return [
                    'success' => true,
                    'bot' => [
                        'id' => $bot['id'] ?? null,
                        'name' => trim(($bot['first_name'] ?? '') . ' ' . ($bot['last_name'] ?? '')),
                        'username' => $bot['username'] ?? null,
                    ],
                ];
            }

            $desc = (string) ($data['description'] ?? ('HTTP ' . $response->status()));
            return [
                'success' => false,
                'message' => $this->friendlyError($desc, $response->status()),
            ];
        } catch (Throwable $e) {
            Log::warning('[TelegramBot] getMe failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Gagal menghubungi server Telegram API: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Deteksi Chat ID dari update terbaru (memudahkan admin menemukan ID Grup/Pribadi tanpa ribet).
     */
    public function getRecentChats(string $botToken): array
    {
        $token = trim($botToken);
        if ($token === '') {
            return ['success' => false, 'message' => 'Bot Token Telegram belum diisi.', 'chats' => []];
        }

        try {
            $response = Http::connectTimeout(5)->timeout(10)->get(self::API_BASE . "/bot{$token}/getUpdates", [
                'limit' => 50,
            ]);
            $data = $response->json();

            if (!$response->successful() || empty($data['ok'])) {
                $desc = (string) ($data['description'] ?? ('HTTP ' . $response->status()));
                return [
                    'success' => false,
                    'message' => $this->friendlyError($desc, $response->status()),
                    'chats' => [],
                ];
            }

            $chatsById = [];
            foreach (($data['result'] ?? []) as $upd) {
                $msg = $upd['message']
                    ?? $upd['channel_post']
                    ?? $upd['edited_message']
                    ?? $upd['my_chat_member']
                    ?? null;
                $chat = is_array($msg) ? ($msg['chat'] ?? null) : null;
                if (!is_array($chat) || !isset($chat['id'])) {
                    continue;
                }

                $cid = (string) $chat['id'];
                $type = (string) ($chat['type'] ?? 'private');
                $title = (string) ($chat['title'] ?? trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? '')));
                $username = !empty($chat['username']) ? '@' . $chat['username'] : null;
                $threadId = isset($msg['message_thread_id']) && is_numeric($msg['message_thread_id'])
                    ? (int) $msg['message_thread_id']
                    : null;

                $key = $threadId ? "{$cid}:{$threadId}" : $cid;
                $chatsById[$key] = [
                    'id' => $key,
                    'chat_id' => $cid,
                    'thread_id' => $threadId,
                    'type' => $type,
                    'title' => $title ?: ($username ?: $cid),
                    'username' => $username,
                ];
            }

            return [
                'success' => true,
                'chats' => array_values($chatsById),
            ];
        } catch (Throwable $e) {
            Log::warning('[TelegramBot] getUpdates failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Gagal membaca daftar chat Telegram: ' . $e->getMessage(),
                'chats' => [],
            ];
        }
    }

    /**
     * Kirim pesan teks ke Chat ID / Grup / Channel Telegram.
     */
    public function sendMessage(string $botToken, string $target, string $message, string $parseMode = 'HTML'): array
    {
        $token = trim($botToken);
        if ($token === '') {
            return ['success' => false, 'message' => 'Bot Token Telegram belum diatur.'];
        }

        $parsed = self::parseTarget($target);
        if (!$parsed) {
            return ['success' => false, 'message' => "Format Chat ID Telegram '{$target}' tidak valid."];
        }

        // Telegram limit 4096 karakter per pesan
        $safeMessage = mb_strlen($message) > 4000 ? (mb_substr($message, 0, 3980) . "\n...(dipotong)") : $message;

        $payload = [
            'chat_id' => $parsed['chat_id'],
            'text' => $safeMessage,
            'disable_web_page_preview' => true,
        ];
        if ($parseMode !== '') {
            $payload['parse_mode'] = $parseMode;
        }
        if ($parsed['thread_id'] !== null) {
            $payload['message_thread_id'] = $parsed['thread_id'];
        }

        try {
            $response = Http::connectTimeout(5)->timeout(10)->post(
                self::API_BASE . "/bot{$token}/sendMessage",
                $payload
            );
            $data = $response->json();

            if ($response->successful() && !empty($data['ok'])) {
                return [
                    'success' => true,
                    'message_id' => $data['result']['message_id'] ?? null,
                    'chat_id' => $parsed['chat_id'],
                    'timestamp' => now('Asia/Jakarta')->toIso8601String(),
                ];
            }

            $desc = (string) ($data['description'] ?? ('HTTP ' . $response->status()));
            return [
                'success' => false,
                'message' => $this->friendlyError($desc, $response->status()),
            ];
        } catch (Throwable $e) {
            Log::error("[TelegramBot] sendMessage exception to {$target}: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Gagal terhubung ke Telegram API: ' . $e->getMessage(),
            ];
        }
    }

    private function friendlyError(string $desc, int $status): string
    {
        $lower = strtolower($desc);
        if ($status === 401 || str_contains($lower, 'unauthorized')) {
            return 'Bot Token Telegram tidak valid (Unauthorized). Periksa kembali token dari @BotFather.';
        }
        if (str_contains($lower, 'chat not found')) {
            return 'Chat ID tidak ditemukan. Pastikan Bot sudah ditambahkan ke grup atau sudah dikirimi pesan /start terlebih dahulu.';
        }
        if (str_contains($lower, 'bot was blocked')) {
            return 'Bot diblokir oleh penerima di Telegram.';
        }
        if (str_contains($lower, 'not enough rights') || str_contains($lower, 'have no rights')) {
            return 'Bot belum memiliki izin mengirim pesan di grup/channel tersebut.';
        }
        if (str_contains($lower, 'webhook is active')) {
            return 'Bot sedang memakai Webhook sehingga getUpdates tidak tersedia. Masukkan Chat ID secara manual (contoh: -100xxxxxxxxxx).';
        }
        return "Telegram API error: {$desc}";
    }
}
