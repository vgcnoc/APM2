<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Services\RadiusService;
use App\Services\RouterOsApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class RadiusDisconnectSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'radius.connection'=>'sqlite','cache.default'=>'array','session.driver'=>'array','radius.enabled'=>true]);
        DB::purge('sqlite');
        Schema::create('nas', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable();
            foreach (['nasname','vpn_ip','secret','api_user','api_password'] as $c) $t->string($c)->nullable();
            $t->integer('coa_port')->default(3799);
        });
        Schema::create('routers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable(); $t->integer('nas_id');
            $t->integer('api_port')->nullable();
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->id('radacctid');
            foreach (['username','nasipaddress','framedipaddress','callingstationid','framedprotocol','acctterminatecause'] as $c) $t->string($c)->nullable();
            foreach (['acctstarttime','acctupdatetime','acctstoptime'] as $c) $t->dateTime($c)->nullable();
        });
        foreach (['radusergroup','radgroupreply','radgroupcheck'] as $table) Schema::create($table, function (Blueprint $t) {
            $t->id(); foreach (['username','groupname','attribute','value'] as $c) $t->string($c)->nullable();
        });
    }

    private function nas(string $ip = '192.0.2.10', int $company = 1): Nas
    {
        return Nas::create(['nasname'=>$ip,'company_id'=>$company,'secret'=>'test-secret','coa_port'=>3799]);
    }

    private function accountingSession(array $values = []): RadAcct
    {
        return RadAcct::create(array_replace(['username'=>'target user','nasipaddress'=>'192.0.2.10',
            'framedipaddress'=>'10.20.0.10','framedprotocol'=>'PPP','acctstarttime'=>now()->subMinutes(2),
            'acctupdatetime'=>now(),'acctstoptime'=>null], $values));
    }

    public function test_missing_or_invalid_client_ip_never_sends_any_packet(): void
    {
        $nas=$this->nas(); Process::fake(); $service=app(RadiusService::class);
        foreach ([null,'','0.0.0.0','not-an-ip',"10.20.0.1\nUser-Name = other",'2001:db8::1'] as $ip) {
            $this->assertFalse($service->sendDisconnectToNas($nas,'target user',$ip));
        }
        $this->assertFalse($service->sendDisconnectToNas($nas,"bad\nuser",'10.20.0.10'));
        $this->assertFalse($service->sendDisconnectToNas($nas,'target user','10.20.0.10','192.0.2.99'));
        Process::assertNothingRan();
    }

    public function test_failed_ip_targeted_disconnect_never_retries_without_ip(): void
    {
        $nas=$this->nas(); Process::fake(['*'=>Process::result(output:'Received Disconnect-NAK',exitCode:1)]);
        $this->assertFalse(app(RadiusService::class)->sendDisconnectToNas($nas,'target user','10.20.0.10',null,true));
        Process::assertRanTimes(fn($p)=>true,1);
        Process::assertRan(fn($p)=>$p->input === "User-Name = \"target user\"\nFramed-IP-Address = 10.20.0.10\n");
    }

    public function test_only_fresh_matching_session_is_targeted_and_only_acknowledged_row_closes(): void
    {
        $this->nas(); $this->nas('192.0.2.11',2);
        $good=$this->accountingSession(); $failed=$this->accountingSession(['framedipaddress'=>'10.20.0.11']);
        $this->accountingSession(['acctupdatetime'=>now()->subHour()]);
        $this->accountingSession(['username'=>'unrelated']);
        $this->accountingSession(['nasipaddress'=>'192.0.2.11']);
        Process::fake(function ($p) {
            return str_contains((string)$p->input, 'Framed-IP-Address = 10.20.0.10')
                ? Process::result(output:'Received Disconnect-ACK') : Process::result(output:'Received Disconnect-NAK',exitCode:1);
        });
        $count=Company::scoped(1,fn()=>app(RadiusService::class)->disconnect('target user'));
        $this->assertSame(1,$count); Process::assertRanTimes(fn($p)=>true,2);
        $this->assertNotNull($good->fresh()->acctstoptime);
        $this->assertNull($failed->fresh()->acctstoptime);
        $this->assertSame(4,RadAcct::online()->count());
    }

    public function test_no_accounting_never_broadcasts_even_when_all_nases_are_in_scope(): void
    {
        $this->nas(); $this->nas('192.0.2.11',2); Process::fake();
        $this->assertSame(0,app(RadiusService::class)->disconnect('absent user')); Process::assertNothingRan();
    }

    public function test_session_from_other_partner_is_not_contacted(): void
    {
        $this->nas('192.0.2.10',2); $session=$this->accountingSession(); Process::fake();
        $this->assertFalse(Company::scoped(1,fn()=>app(RadiusService::class)->disconnectSession($session)));
        Process::assertNothingRan();
    }

    public function test_single_device_with_missing_nas_does_not_broadcast_a_private_client_ip(): void
    {
        $this->nas(); $this->nas('192.0.2.11',2); Process::fake();
        $this->assertSame(0,app(RadiusService::class)->disconnectSingleDevice('absent user','10.20.0.10'));
        Process::assertNothingRan();
    }

    public function test_single_device_rejects_accounting_id_for_another_username(): void
    {
        $this->nas();$other=$this->accountingSession(['username'=>'other']);Process::fake();
        $this->assertSame(0,app(RadiusService::class)->disconnectSingleDevice('target user',null,null,$other->getKey()));
        $this->assertNull($other->fresh()->acctstoptime);Process::assertNothingRan();
    }

    public function test_single_device_explicit_nas_sends_only_to_that_nas(): void
    {
        $this->nas();$this->nas('192.0.2.11');Process::fake(['*'=>Process::result(output:'Received Disconnect-ACK')]);
        $this->assertSame(1,app(RadiusService::class)->disconnectSingleDevice('target user','10.20.0.10',null,null,'192.0.2.10'));
        Process::assertRanTimes(fn($p)=>true,1);
        Process::assertRan(fn($p)=>in_array('192.0.2.10:3799',$p->command,true));
    }

    public function test_force_with_no_accounting_does_not_broadcast_coa(): void
    {
        $this->nas();$this->nas('192.0.2.11');Process::fake();
        $summary=app(RadiusService::class)->forceDisconnectUsernames(null,['absent user']);
        $this->assertSame(0,$summary['coa_kicked']);$this->assertSame(0,$summary['radacct_closed']);Process::assertNothingRan();
    }

    public function test_force_closes_only_the_accounting_row_with_ack_and_keeps_failed_session_open(): void
    {
        $this->nas();$good=$this->accountingSession();$failed=$this->accountingSession(['framedipaddress'=>'10.20.0.11']);
        Process::fake(fn($p)=>str_contains((string)$p->input,'Framed-IP-Address = 10.20.0.10')
            ?Process::result(output:'Received Disconnect-ACK'):Process::result(output:'Received Disconnect-NAK',exitCode:1));
        $summary=app(RadiusService::class)->forceDisconnectUsernames(null,['target user']);
        $this->assertSame(1,$summary['coa_kicked']);$this->assertSame(1,$summary['radacct_closed']);
        $this->assertNotNull($good->fresh()->acctstoptime);$this->assertNull($failed->fresh()->acctstoptime);Process::assertRanTimes(fn($p)=>true,2);
    }

    public function test_simultaneous_limit_failure_is_not_recorded_as_success(): void
    {
        $this->nas();$this->accountingSession();$this->accountingSession(['framedipaddress'=>'10.20.0.11']);
        DB::table('radusergroup')->insert(['username'=>'target user','groupname'=>'test']);
        DB::table('radgroupreply')->insert(['groupname'=>'test','attribute'=>'Port-Limit','value'=>'1']);
        Process::fake(['*'=>Process::result(output:'Received Disconnect-NAK',exitCode:1)]);
        $this->assertSame(0,app(RadiusService::class)->auditSimultaneousSessions());
        $this->assertSame(2,RadAcct::online()->count());Process::assertRanTimes(fn($p)=>true,1);
    }

    public function test_force_api_removes_cookie_before_session_and_does_not_close_same_user_on_another_nas(): void
    {
        $nas=$this->nas();$nas->api_user='test-api';$nas->api_password='test-password';$nas->save();
        $this->nas('192.0.2.11');
        $good=$this->accountingSession(['framedprotocol'=>'']);
        $failedSameNas=$this->accountingSession(['framedipaddress'=>'10.20.0.12','framedprotocol'=>'']);
        $other=$this->accountingSession(['nasipaddress'=>'192.0.2.11','framedipaddress'=>'10.20.0.11','framedprotocol'=>'']);
        $events=[];$removed=false;
        $client=Mockery::mock(RouterOsApiClient::class);
        $client->shouldReceive('connect')->once()->with('192.0.2.10',8728,'test-api','test-password',Mockery::any());
        $client->shouldReceive('command')->andReturnUsing(function($path,$params=[])use(&$events,&$removed){
            $events[]=$path;
            if($path==='/ip/hotspot/active/print'&&!$removed)return ['rows'=>[
                ['.id'=>'*S1','user'=>'target user','address'=>'10.20.0.10','mac-address'=>'AA:BB:CC:DD:EE:01'],
                ['.id'=>'*S2','user'=>'target user','address'=>'10.20.0.12','mac-address'=>'AA:BB:CC:DD:EE:02'],
            ]];
            if($path==='/ip/hotspot/cookie/print'&&!$removed)return ['rows'=>[['.id'=>'*C1','user'=>'target user','mac-address'=>'AA:BB:CC:DD:EE:01']]];
            if($path==='/ip/hotspot/active/remove'){
                if(($params['.id']??'')==='*S2')throw new \RuntimeException('Synthetic remove failure');
                $removed=true;
            }
            return ['rows'=>[]];
        });
        $client->shouldReceive('close')->once();$this->app->instance(RouterOsApiClient::class,$client);
        Process::fake(['*'=>Process::result(output:'Received Disconnect-NAK',exitCode:1)]);
        $result=app(RadiusService::class)->forceDisconnectUsernames(null,['target user'],true,false);
        $this->assertSame(1,$result['api_kicked']);$this->assertSame(1,$result['cookies_removed']);
        $this->assertSame(1,$result['radacct_closed']);$this->assertNotNull($good->fresh()->acctstoptime);$this->assertNull($other->fresh()->acctstoptime);
        $this->assertNull($failedSameNas->fresh()->acctstoptime);
        $this->assertLessThan(array_search('/ip/hotspot/active/remove',$events,true),array_search('/ip/hotspot/cookie/remove',$events,true));
        Process::assertRanTimes(fn($p)=>true,2);
        Process::assertRan(fn($p)=>in_array('192.0.2.11:3799',$p->command,true)&&str_contains($p->input,'Framed-IP-Address = 10.20.0.11'));
    }

    public function test_force_does_not_contact_or_close_the_same_username_in_another_partner(): void
    {
        $this->nas();$this->nas('192.0.2.11',2);
        $foreign=$this->accountingSession(['nasipaddress'=>'192.0.2.11']);Process::fake();
        $result=Company::scoped(1,fn()=>app(RadiusService::class)->forceDisconnectUsernames(null,['target user']));
        $this->assertSame(0,$result['coa_kicked']);$this->assertSame(0,$result['radacct_closed']);
        $this->assertNull($foreign->fresh()->acctstoptime);Process::assertNothingRan();
    }
}
