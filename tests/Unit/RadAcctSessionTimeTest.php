<?php

namespace Tests\Unit;

use App\Models\Radius\RadAcct;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RadAcctSessionTimeTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_normal_synced_session_computes_live_elapsed_and_preserves_start_time(): void
    {
        $now = Carbon::parse('2026-12-13 19:06:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $session = (new RadAcct())->forceFill([
            'acctstarttime' => '2026-12-13 18:00:00',
            'acctupdatetime' => '2026-12-13 19:05:30',
            'acctstoptime' => null,
            'acctsessiontime' => 3930,
        ]);

        // 19:06:00 - 18:00:00 = 3960 seconds (30 seconds fresher than last interim update)
        $this->assertSame(3960, $session->liveSessionTime());
        $this->assertSame('2026-12-13 18:00:00', $session->effectiveStartTime()->format('Y-m-d H:i:s'));
    }

    public function test_future_clock_skew_does_not_invert_into_fake_uptime_or_future_login(): void
    {
        $now = Carbon::parse('2026-12-13 19:06:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        // Simulasi router NAS dengan timezone UTC (+00:00) mengirim waktu +6 jam 53 menit di masa depan
        $session = (new RadAcct())->forceFill([
            'acctstarttime' => '2026-12-14 01:05:29',
            'acctupdatetime' => '2026-12-14 01:58:29',
            'acctstoptime' => null,
            'acctsessiontime' => 3182,
        ]);

        // Harus memakai acctsessiontime asli (3182s = ~53m), bukan abs(now - 01:05) = 21569s (~6h)
        $this->assertSame(3182, $session->liveSessionTime());
        // effectiveStartTime harus jatuh di tanggal 13 Des sekitar 18:12:58, bukan 14 Des 01:05
        $this->assertSame('2026-12-13 18:12:58', $session->effectiveStartTime()->format('Y-m-d H:i:s'));
    }

    public function test_past_clock_skew_does_not_inflate_uptime(): void
    {
        $now = Carbon::parse('2026-12-13 19:06:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        // Simulasi router NAS mundur 3 jam, sesi baru berjalan 10 menit (600 detik)
        $session = (new RadAcct())->forceFill([
            'acctstarttime' => '2026-12-13 15:56:00',
            'acctupdatetime' => '2026-12-13 16:06:00',
            'acctstoptime' => null,
            'acctsessiontime' => 600,
        ]);

        $this->assertSame(600, $session->liveSessionTime());
        $this->assertSame('2026-12-13 18:56:00', $session->effectiveStartTime()->format('Y-m-d H:i:s'));
    }

    public function test_stopped_session_returns_recorded_duration_and_original_start(): void
    {
        $now = Carbon::parse('2026-12-13 19:06:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $session = (new RadAcct())->forceFill([
            'acctstarttime' => '2026-12-13 14:00:00',
            'acctupdatetime' => '2026-12-13 15:00:00',
            'acctstoptime' => '2026-12-13 15:00:00',
            'acctsessiontime' => 3600,
        ]);

        $this->assertSame(3600, $session->liveSessionTime());
        $this->assertSame('2026-12-13 14:00:00', $session->effectiveStartTime()->format('Y-m-d H:i:s'));
    }
}
