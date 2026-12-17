<?php

namespace Tests\Feature;

use App\Models\Radius\RadAcct;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingKnownSessionDisconnectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','radius.connection'=>'sqlite']);
        DB::purge('sqlite');
        Schema::create('radacct',function(Blueprint $t){
            $t->id('radacctid');$t->string('username');$t->timestamp('acctupdatetime');
            $t->timestamp('acctstoptime')->nullable();$t->string('acctterminatecause')->nullable();
        });
    }

    public function test_no_accounting_session_never_falls_back_to_all_nas(): void
    {
        $radius=new KnownSessionsRadius;
        $this->assertSame(0,$radius->disconnectKnownSessions('offline user'));
        $this->assertSame([],$radius->attempted);
    }

    public function test_only_matching_fresh_sessions_are_contacted_and_only_acknowledged_rows_close(): void
    {
        foreach([
            ['username'=>'target user','acctupdatetime'=>now()],
            ['username'=>'target user','acctupdatetime'=>now()],
            ['username'=>'target user','acctupdatetime'=>now()->subHour()],
            ['username'=>'unrelated','acctupdatetime'=>now()],
        ] as $row) DB::table('radacct')->insert($row);
        $radius=new KnownSessionsRadius;$radius->ack=[1];
        $this->assertSame(1,$radius->disconnectKnownSessions('target user'));
        $this->assertSame([1,2],$radius->attempted);
        $this->assertNotNull(DB::table('radacct')->where('radacctid',1)->value('acctstoptime'));
        $this->assertSame(3,DB::table('radacct')->whereNull('acctstoptime')->count());
    }
}

class KnownSessionsRadius extends RadiusService
{
    public array $attempted=[];
    public array $ack=[];
    public function disconnectSession(RadAcct $session,bool $allowFallbackWithoutIp=true): bool
    {
        $this->attempted[]=$session->getKey();
        return in_array($session->getKey(),$this->ack,true);
    }
}
