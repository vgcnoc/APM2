<?php

namespace Tests\Feature;

use App\Models\Radius\RadCheck;
use App\Models\Radius\RadUserGroup;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RadiusCredentialWhitespaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('radcheck', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->string('attribute');
            $table->string('op');
            $table->string('value');
        });
        Schema::create('radusergroup', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->string('groupname');
            $table->integer('priority');
        });
    }

    public function test_sync_preserves_password_spaces_and_does_not_merge_distinct_usernames(): void
    {
        $radius = app(RadiusService::class);
        $accounts = ['dede mulyadi' => '  exact password  ', 'dede  mulyadi' => 'second pass', 'dedemulyadi' => 'unrelated'];
        foreach ($accounts as $username => $password) {
            $radius->upsertUser($username, $password, 'pkg_1');
        }
        foreach ($accounts as $username => $password) {
            $this->assertSame($password, RadCheck::where('username', $username)->value('value'));
            $this->assertSame('pkg_1', RadUserGroup::where('username', $username)->value('groupname'));
        }
        $radius->upsertUser('dede mulyadi', ' new exact password ', 'pkg_2');
        $this->assertSame(' new exact password ', RadCheck::where('username', 'dede mulyadi')->value('value'));
        $this->assertSame('second pass', RadCheck::where('username', 'dede  mulyadi')->value('value'));
        $this->assertSame('unrelated', RadCheck::where('username', 'dedemulyadi')->value('value'));
        $this->assertSame(3, RadCheck::count());
        $this->assertSame(3, RadUserGroup::count());
        $this->assertSame(['Cleartext-Password'], RadCheck::distinct()->pluck('attribute')->all());
    }
}
