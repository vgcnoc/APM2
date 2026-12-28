<?php

namespace Tests\Feature;

use App\Models\Radius\RadAcct;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RadiusStaleSessionAccuracyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'radius.interim_interval' => 60,
        ]);
        DB::purge('sqlite');
        DB::purge('radius');

        Schema::connection('radius')->create('radacct', function (Blueprint $t) {
            $t->increments('radacctid');
            $t->string('acctsessionid')->nullable();
            $t->string('username');
            $t->string('nasipaddress')->default('10.9.0.10');
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctupdatetime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
            $t->integer('acctsessiontime')->default(0);
            $t->string('acctterminatecause')->nullable();
            $t->string('framedprotocol')->nullable();
        });
    }

    public function test_online_fresh_excludes_zombie_sessions_and_keeps_fresh_or_newly_started_sessions(): void
    {
        $now = now();

        // 1. Fresh session (interim update 30s ago) -> MUST be included
        DB::connection('radius')->table('radacct')->insert([
            'username' => 'VOUCHER_FRESH',
            'acctstarttime' => $now->copy()->subMinutes(10),
            'acctupdatetime' => $now->copy()->subSeconds(30),
            'acctstoptime' => null,
        ]);

        // 2. Newly started session (acctupdatetime still NULL, started 20s ago) -> MUST be included
        DB::connection('radius')->table('radacct')->insert([
            'username' => 'VOUCHER_JUST_LOGGED_IN',
            'acctstarttime' => $now->copy()->subSeconds(20),
            'acctupdatetime' => null,
            'acctstoptime' => null,
        ]);

        // 3. Stale zombie session (no update for 26 hours, acctstoptime still NULL) -> MUST be excluded
        DB::connection('radius')->table('radacct')->insert([
            'username' => 'VOUCHER_ZOMBIE',
            'acctstarttime' => $now->copy()->subHours(28),
            'acctupdatetime' => $now->copy()->subHours(26),
            'acctstoptime' => null,
        ]);

        // 4. Stale session with NULL update (started 2 hours ago) -> MUST be excluded
        DB::connection('radius')->table('radacct')->insert([
            'username' => 'VOUCHER_NULL_STALE',
            'acctstarttime' => $now->copy()->subHours(2),
            'acctupdatetime' => null,
            'acctstoptime' => null,
        ]);

        // 5. Already closed session -> MUST be excluded
        DB::connection('radius')->table('radacct')->insert([
            'username' => 'VOUCHER_CLOSED',
            'acctstarttime' => $now->copy()->subMinutes(5),
            'acctupdatetime' => $now->copy()->subMinutes(2),
            'acctstoptime' => $now->copy()->subMinute(),
        ]);

        $freshUsers = RadAcct::online()->fresh()->pluck('username')->all();
        sort($freshUsers);

        $this->assertSame(['VOUCHER_FRESH', 'VOUCHER_JUST_LOGGED_IN'], $freshUsers);
    }

    public function test_close_stale_sessions_closes_only_zombie_rows_preserving_last_update_time(): void
    {
        $now = now();
        $zombieLastUpd = $now->copy()->subHours(36)->format('Y-m-d H:i:s');
        $staleStartOnly = $now->copy()->subMinutes(45)->format('Y-m-d H:i:s');

        DB::connection('radius')->table('radacct')->insert([
            [
                'username' => 'ACTIVE_NOW',
                'acctstarttime' => $now->copy()->subMinutes(20)->format('Y-m-d H:i:s'),
                'acctupdatetime' => $now->copy()->subSeconds(45)->format('Y-m-d H:i:s'),
                'acctstoptime' => null,
                'acctterminatecause' => null,
            ],
            [
                'username' => 'ZOMBIE_OLD',
                'acctstarttime' => $now->copy()->subHours(40)->format('Y-m-d H:i:s'),
                'acctupdatetime' => $zombieLastUpd,
                'acctstoptime' => null,
                'acctterminatecause' => null,
            ],
            [
                'username' => 'ZOMBIE_NULL_UPD',
                'acctstarttime' => $staleStartOnly,
                'acctupdatetime' => null,
                'acctstoptime' => null,
                'acctterminatecause' => '',
            ],
        ]);

        $closedCount = RadAcct::closeStaleSessions(15);

        $this->assertSame(2, $closedCount);

        $activeRow = DB::connection('radius')->table('radacct')->where('username', 'ACTIVE_NOW')->first();
        $this->assertNull($activeRow->acctstoptime);

        $zombieRow = DB::connection('radius')->table('radacct')->where('username', 'ZOMBIE_OLD')->first();
        $this->assertSame($zombieLastUpd, $zombieRow->acctstoptime);
        $this->assertSame('Lost-Service', $zombieRow->acctterminatecause);

        $nullUpdRow = DB::connection('radius')->table('radacct')->where('username', 'ZOMBIE_NULL_UPD')->first();
        $this->assertSame($staleStartOnly, $nullUpdRow->acctstoptime);
        $this->assertSame('Lost-Service', $nullUpdRow->acctterminatecause);
    }
}
