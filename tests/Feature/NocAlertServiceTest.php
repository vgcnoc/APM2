<?php

namespace Tests\Feature;

use App\Models\NasDowntimeLog;
use App\Models\Setting;
use App\Services\NocAlertService;
use App\Services\TelegramBotService;
use App\Services\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NocAlertServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('cache.default', 'array');
        Cache::flush();

        Schema::dropIfExists('nas_downtime_logs');
        Schema::dropIfExists('settings');

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_downtime_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('nas_id');
            $table->string('router_name');
            $table->string('downtime_type')->default('offline');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->integer('duration_seconds')->default(0);
            $table->string('period_month', 7)->nullable();
            $table->string('last_error')->nullable();
            $table->boolean('is_resolved')->default(false);
            $table->timestamps();
        });

        Setting::clearCache();
    }

    private function sampleSnapshot(string $status = 'offline', int $nasId = 10, bool $isHolding = false): array
    {
        return [
            'mitra' => [
                [
                    'id' => $isHolding ? 1 : 5,
                    'name' => $isHolding ? 'VIRUZS Pusat' : 'Dania & Net <Mitra>',
                    'is_holding' => $isHolding,
                    'mitra_type_label' => $isHolding ? 'Holding Pusat' : 'Mitra Reseller',
                    'phone' => $isHolding ? null : '081299998888',
                    'customers_total' => 138,
                    'nas_online' => $status === 'online' ? 1 : 0,
                    'nas_total' => 1,
                    'routers' => [
                        [
                            'nas_id' => $nasId,
                            'name' => 'BARENGKOK <CORE>',
                            'ip' => '157.66.141.247',
                            'status' => $status,
                            'status_label' => $status === 'online' ? 'Online (API + VPN)' : 'Offline',
                            'error' => $status === 'online' ? null : 'Router API tidak terjangkau',
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_anti_flap_prevents_false_alarm_and_phantom_recovery(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true, 'ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $service = app(NocAlertService::class);
        $service->saveConfig([
            'enabled' => true,
            'scope' => 'all',
            'wa_enabled' => true,
            'wa_targets_raw' => "08123456789\n120363999@g.us",
            'tg_enabled' => true,
            'tg_bot_token' => '123456789:AAH_TEST_TOKEN_1234567890',
            'tg_chat_ids_raw' => '-1001234567890:42',
            'confirm_seconds' => 60,
            'reminder_minutes' => 0,
            'send_recovery' => true,
            'include_radius_only' => false,
            'notify_mitra_owner' => false,
            'muted_nas_ids' => [],
        ]);

        $t0 = Carbon::create(2026, 12, 28, 15, 45, 0, 'Asia/Jakarta');

        // T=0: baru offline -> masuk fase confirming, tidak kirim pesan
        $r1 = $service->evaluateSnapshot($this->sampleSnapshot('offline', 10), $t0);
        $this->assertSame(0, $r1['alerts_sent']);
        Http::assertNothingSent();

        // T+30s: masih < 60s -> belum kirim
        $r2 = $service->evaluateSnapshot($this->sampleSnapshot('offline', 10), $t0->copy()->addSeconds(30));
        $this->assertSame(0, $r2['alerts_sent']);
        Http::assertNothingSent();

        // T+45s: kembali online sebelum konfirmasi tercapai -> TIDAK kirim recovery palsu
        $r3 = $service->evaluateSnapshot($this->sampleSnapshot('online', 10), $t0->copy()->addSeconds(45));
        $this->assertSame(0, $r3['recoveries_sent']);
        Http::assertNothingSent();
    }

    public function test_full_lifecycle_down_dedup_reminder_and_recovery_across_wa_and_telegram(): void
    {
        Http::fake([
            '*/api/send-message' => Http::response(['success' => true, 'messageId' => 'wa-1'], 200),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200),
        ]);

        $service = app(NocAlertService::class);
        $service->saveConfig([
            'enabled' => true,
            'scope' => 'all',
            'wa_enabled' => true,
            'wa_targets_raw' => "08123456789\n120363999@g.us",
            'tg_enabled' => true,
            'tg_bot_token' => '123456789:AAH_TEST_TOKEN_1234567890',
            'tg_chat_ids_raw' => '-1001234567890:42',
            'confirm_seconds' => 60,
            'reminder_minutes' => 30,
            'send_recovery' => true,
            'include_radius_only' => false,
            'notify_mitra_owner' => true,
            'muted_nas_ids' => [],
        ]);

        $t0 = Carbon::create(2026, 12, 28, 15, 45, 0, 'Asia/Jakarta');
        NasDowntimeLog::create([
            'company_id' => 5,
            'nas_id' => 10,
            'router_name' => 'BARENGKOK <CORE>',
            'downtime_type' => 'offline',
            'started_at' => $t0,
            'period_month' => '2026-12',
            'is_resolved' => false,
        ]);

        // T+65s: melewati confirm_seconds -> kirim DOWN (3 WA: 2 target + 1 mitra owner, 1 Telegram dengan thread_id 42)
        $rDown = $service->evaluateSnapshot($this->sampleSnapshot('offline', 10), $t0->copy()->addSeconds(65));
        $this->assertSame(1, $rDown['alerts_sent']);

        Http::assertSentCount(4);
        Http::assertSent(function ($req) {
            return str_contains($req->url(), 'api.telegram.org/bot123456789:AAH_TEST_TOKEN_1234567890/sendMessage')
                && $req['chat_id'] === '-1001234567890'
                && $req['message_thread_id'] === 42
                && str_contains($req['text'], 'Dania &amp; Net &lt;Mitra&gt;')
                && str_contains($req['text'], 'BARENGKOK &lt;CORE&gt;');
        });

        // T+120s: masih down & belum 30m -> TIDAK boleh duplicate
        $rDup = $service->evaluateSnapshot($this->sampleSnapshot('offline', 10), $t0->copy()->addSeconds(120));
        $this->assertSame(0, $rDup['alerts_sent']);
        $this->assertSame(0, $rDup['reminders_sent']);
        Http::assertSentCount(4);

        // T+32m: melewati reminder_minutes (30m) -> kirim REMINDER (+4 request = 8)
        $rRem = $service->evaluateSnapshot($this->sampleSnapshot('offline', 10), $t0->copy()->addMinutes(32));
        $this->assertSame(1, $rRem['reminders_sent']);
        Http::assertSentCount(8);

        // T+40m: kembali online -> kirim RECOVERY (+4 request = 12)
        $rRec = $service->evaluateSnapshot($this->sampleSnapshot('online', 10), $t0->copy()->addMinutes(40));
        $this->assertSame(1, $rRec['recoveries_sent']);
        Http::assertSentCount(12);

        // T+41m: masih online -> tidak ada duplicate recovery
        $rClean = $service->evaluateSnapshot($this->sampleSnapshot('online', 10), $t0->copy()->addMinutes(41));
        $this->assertSame(0, $rClean['recoveries_sent']);
        Http::assertSentCount(12);
    }

    public function test_muted_router_and_scope_filter_are_respected_and_channels_are_isolated(): void
    {
        // WA gagal (503), Telegram sukses (200) -> Telegram tetap terkirim & insiden tetap tertandai terkirim!
        Http::fake([
            '*/api/send-message' => Http::response(['success' => false, 'message' => 'WA Gateway Offline'], 503),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        $service = app(NocAlertService::class);
        $service->saveConfig([
            'enabled' => true,
            'scope' => 'mitra', // Hanya Mitra, Holding harus dilewati
            'wa_enabled' => true,
            'wa_targets_raw' => '08123456789',
            'tg_enabled' => true,
            'tg_bot_token' => '999888777:AAH_TOKEN_OK_123456789012',
            'tg_chat_ids_raw' => '-100555666',
            'confirm_seconds' => 0,
            'reminder_minutes' => 0,
            'send_recovery' => true,
            'include_radius_only' => false,
            'notify_mitra_owner' => false,
            'muted_nas_ids' => [99],
        ]);

        $t0 = Carbon::create(2026, 12, 28, 16, 0, 0, 'Asia/Jakarta');

        // Holding router dilewati karena scope='mitra'
        $rHold = $service->evaluateSnapshot($this->sampleSnapshot('offline', 1, true), $t0);
        $this->assertSame(0, $rHold['checked']);
        $this->assertSame(0, $rHold['alerts_sent']);

        // Muted router (#99) dilewati
        $rMute = $service->evaluateSnapshot($this->sampleSnapshot('offline', 99, false), $t0);
        $this->assertSame(0, $rMute['checked']);
        $this->assertSame(0, $rMute['alerts_sent']);

        // Mitra router (#20) -> WA fail, Telegram tetap terkirim!
        $rActive = $service->evaluateSnapshot($this->sampleSnapshot('offline', 20, false), $t0);
        $this->assertSame(1, $rActive['alerts_sent']);

        $logs = $service->getDeliveryLogs();
        $this->assertCount(2, $logs);
        $this->assertTrue(collect($logs)->contains(fn ($l) => $l['channel'] === 'telegram' && $l['success'] === true));
        $this->assertTrue(collect($logs)->contains(fn ($l) => $l['channel'] === 'whatsapp' && $l['success'] === false));
    }

    public function test_telegram_target_parser_and_token_masking(): void
    {
        $this->assertEquals(['chat_id' => '-100123456789', 'thread_id' => 42], TelegramBotService::parseTarget('-100123456789:42'));
        $this->assertEquals(['chat_id' => '-100123456789', 'thread_id' => 7], TelegramBotService::parseTarget('-100123456789/7'));
        $this->assertEquals(['chat_id' => '@noc_alerts', 'thread_id' => null], TelegramBotService::parseTarget('@noc_alerts'));
        $this->assertNull(TelegramBotService::parseTarget('invalid chat id!'));

        $masked = NocAlertService::maskToken('1234567890:AAH1234567890abcdef');
        $this->assertStringStartsWith('12345678', $masked);
        $this->assertStringEndsWith('abcdef', $masked);
        $this->assertStringContainsString('•', $masked);

        $this->assertTrue(NocAlertService::isValidTelegramBotToken('1234567890:AAH1234567890abcdefghijk'));
        $this->assertFalse(NocAlertService::isValidTelegramBotToken('myPass123'));
        $this->assertFalse(NocAlertService::isValidTelegramBotToken(''));
    }
}
