<?php

namespace Tests\Feature;

use App\Http\Controllers\VoucherController;
use App\Models\Radius\Nas;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\MikroTikProbeService;
use App\Services\RadiusService;
use App\Services\RouterProbeCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerformanceOptimizationRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        DB::purge('radius');

        $sqlitePdo = DB::connection('sqlite')->getPdo();
        DB::connection('radius')->setPdo($sqlitePdo);

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('type')->default('other');
            $t->string('secret')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->string('api_user')->nullable();
            $t->string('api_password')->nullable();
            $t->integer('coa_port')->default(3799);
            $t->unsignedBigInteger('company_id')->nullable();
            $t->timestamps();
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->string('framedipaddress')->nullable();
            $t->string('callingstationid')->nullable();
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctupdatetime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
            $t->integer('acctsessiontime')->default(0);
            $t->string('acctterminatecause')->nullable();
        });

        Schema::create('radcheck', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('radreply', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->string('duration')->nullable();
            $t->integer('shared_users')->default(1);
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->string('code')->nullable();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('status')->default('available');
            $t->dateTime('used_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function test_stale_while_revalidate_runs_synchronously_in_console_when_expired(): void
    {
        Cache::clear();

        $cache = app(RouterProbeCache::class);
        $key = 'swr-test-key';
        Cache::put($key . ':stale', ['status' => 'stale_cached', 'count' => 12], 300);

        $calledSynchronously = 0;
        $res = $cache->rememberStaleWhileRevalidate($key, 45, function () use (&$calledSynchronously) {
            $calledSynchronously++;
            return ['status' => 'fresh_probe', 'count' => 99];
        }, 300, false);

        $this->assertSame(['status' => 'fresh_probe', 'count' => 99], $res);
        $this->assertSame(1, $calledSynchronously);
    }

    public function test_mikrotik_probe_service_handles_empty_or_incomplete_nas_gracefully(): void
    {
        $nas = Nas::create([
            'nasname' => '10.99.0.10',
            'shortname' => 'TESTNAS',
            'type' => 'other',
            'secret' => 'secret123',
            'vpn_ip' => '10.99.0.10',
            'api_user' => '',
            'api_password' => '',
        ]);

        $results = app(MikroTikProbeService::class)->probeBatch([$nas], [$nas->id => 8728], 'traffic', 1.0);
        $this->assertArrayHasKey($nas->id, $results);
        $this->assertSame('offline', $results[$nas->id]['status']);
    }

    public function test_radius_disconnect_without_accounting_does_not_broadcast_to_other_nases(): void
    {
        Nas::create([
            'nasname' => '10.99.1.10',
            'shortname' => 'NAS1',
            'type' => 'other',
            'secret' => 'sec1',
            'vpn_ip' => '10.99.1.10',
            'coa_port' => 3799,
        ]);
        Nas::create([
            'nasname' => '10.99.1.11',
            'shortname' => 'NAS2',
            'type' => 'other',
            'secret' => 'sec2',
            'vpn_ip' => '10.99.1.11',
            'coa_port' => 3799,
        ]);

        Process::fake([
            '*' => Process::result(output: 'Received Disconnect-ACK Id 1 from 10.99.1.10:3799'),
        ]);

        $count = app(RadiusService::class)->disconnect('TESTUSER');
        $this->assertSame(0, $count);
        Process::assertNothingRan();
    }

    public function test_voucher_expire_throttle_skips_repeat_http_checks_within_window(): void
    {
        Cache::clear();

        $profile = VoucherProfile::create([
            'name' => 'TEST-1H',
            'price' => 2000,
            'duration' => '1h',
            'shared_users' => 1,
        ]);

        Voucher::create([
            'voucher_profile_id' => $profile->id,
            'code' => 'EXPTEST1',
            'username' => 'EXPTEST1',
            'password' => 'EXPTEST1',
            'status' => 'used',
            'used_at' => now()->subHours(3),
            'is_active' => true,
        ]);

        $first = VoucherController::checkAndExpireVouchers(false);
        $this->assertSame(1, $first);

        Voucher::create([
            'voucher_profile_id' => $profile->id,
            'code' => 'EXPTEST2',
            'username' => 'EXPTEST2',
            'password' => 'EXPTEST2',
            'status' => 'used',
            'used_at' => now()->subHours(3),
            'is_active' => true,
        ]);

        $throttled = VoucherController::checkAndExpireVouchers(false);
        $this->assertSame(0, $throttled);

        $forced = VoucherController::checkAndExpireVouchers(true);
        $this->assertSame(1, $forced);
    }
}
