<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OntRemoteProxyAccess;
use App\Services\OntRemoteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OntRemoteProxyAccessTest extends TestCase
{
    private Store $login;
    private Request $request;
    private array $lease;
    private OntRemoteProxyAccess $access;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'radius.connection' => 'sqlite',
            'cache.default' => 'array', 'session.driver' => 'file', 'session.domain' => null,
            'ont_remote.proxy_enabled' => true, 'radius.ont_remote_enabled' => true,
            'ont_remote.proxy_origin' => 'https://remote.viruzs.net', 'app.url' => 'https://vizbill.viruzs.net']);
        DB::purge('sqlite'); Cache::flush();
        Schema::create('companies', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('status'); $t->boolean('is_holding'); $t->softDeletes(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->boolean('is_active')->default(true); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->string('name'); $t->string('guard_name'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->integer('role_id'); $t->string('model_type'); $t->integer('model_id'); });
        Schema::create('nas', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->string('nasname'); });
        Schema::create('routers', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->integer('nas_id'); });
        DB::table('companies')->insert(['id' => 1, 'name' => 'Holding', 'status' => 'active', 'is_holding' => true]);
        DB::table('users')->insert(['id' => 7, 'company_id' => 1, 'name' => 'Test Admin', 'email' => 'test@example.test', 'password' => 'test-hash', 'role' => 'admin', 'is_active' => true]);
        DB::table('nas')->insert([['id' => 1, 'company_id' => 1, 'nasname' => '10.9.0.11'], ['id' => 2, 'company_id' => 2, 'nasname' => '10.9.0.12']]);
        DB::table('routers')->insert(['id' => 1, 'company_id' => 1, 'nas_id' => 1]);
        $this->app->instance('forced_company_id', 1);
        $user = User::findOrFail(7);
        $this->actingAs($user);
        // A real server-backed session protocol, using an in-memory handler for tests.
        $this->login = new Store('vizbill-test', new ArraySessionHandler(120), str_repeat('s', 40));
        $this->login->put(Auth::guard('web')->getName(), 7);
        $this->login->save();
        $manager = \Mockery::mock(SessionManager::class);
        $manager->shouldReceive('driver')->andReturn($this->login);
        $this->app->instance('session', $manager);
        $this->request = Request::create('https://vizbill.viruzs.net/radius/online-users/ont-remote/connect/1');
        $this->request->setLaravelSession($this->login);
        $this->request->setUserResolver(fn () => $user);
        $this->lease = ['nas_id' => 1, 'user_id' => 7, 'session_id' => 10, 'ip' => '10.12.0.20', 'host' => '10.9.0.11',
            'proxy' => true, 'source_address' => '10.9.0.1', 'opened_at' => now()->toIso8601String(), 'watchdog' => 'test-watchdog'];
        $remote = \Mockery::mock(OntRemoteService::class);
        $remote->shouldReceive('proxyLease')->with(1, 7)->andReturnUsing(fn () => $this->lease);
        $this->app->instance(OntRemoteService::class, $remote);
        $this->access = new OntRemoteProxyAccess;
    }

    private function ticket(): string
    {
        $url = $this->access->mint($this->request, 1);
        $this->assertStringStartsWith('https://remote.viruzs.net/_vizbill/connect?ticket=', $url);
        $this->assertStringNotContainsString($this->login->getId(), $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        return $query['ticket'];
    }

    public function test_one_use_ticket_and_grant_never_contain_a_borrowed_login_cookie(): void
    {
        $ticket = $this->ticket();
        [$token, $grant] = $this->access->exchange($ticket);
        $this->assertNotSame($ticket, $token);
        $this->assertSame(7, $this->access->resolve($token)['user_id']);
        $this->assertSame(1, $grant['nas_id']);
        $this->expectException(HttpException::class);
        $this->access->exchange($ticket);
    }

    public function test_logout_invalidates_existing_proxy_grant_immediately(): void
    {
        [$token] = $this->access->exchange($this->ticket());
        $this->login->forget(Auth::guard('web')->getName()); $this->login->save();
        $this->expectException(HttpException::class);
        $this->access->resolve($token);
    }

    public function test_disabled_user_cannot_keep_using_a_grant(): void
    {
        [$token] = $this->access->exchange($this->ticket());
        DB::table('users')->where('id', 7)->update(['is_active' => false]);
        $this->expectException(HttpException::class);
        $this->access->resolve($token);
    }

    public function test_password_change_invalidates_existing_grant(): void
    {
        [$token] = $this->access->exchange($this->ticket());
        DB::table('users')->where('id', 7)->update(['password' => 'new-test-hash']);
        $this->expectException(HttpException::class);
        $this->access->resolve($token);
    }

    public function test_changing_lease_or_selected_workspace_invalidates_the_grant(): void
    {
        [$token] = $this->access->exchange($this->ticket());
        $this->lease['ip'] = '10.12.0.99';
        $this->expectException(HttpException::class);
        $this->access->resolve($token);
    }

    public function test_ticket_expires_before_exchange(): void
    {
        $ticket = $this->ticket();
        $this->travel(31)->seconds();
        $this->expectException(HttpException::class);
        $this->access->exchange($ticket);
    }

    public function test_switching_workspace_invalidates_remote_grant(): void
    {
        [$token] = $this->access->exchange($this->ticket());
        $this->login->put('active_company_id', 2); $this->login->save();
        $this->expectException(HttpException::class);
        $this->access->resolve($token);
    }

    public function test_proxy_host_without_a_grant_does_not_serve_the_admin_login_or_set_app_cookies(): void
    {
        $response = $this->get('https://remote.viruzs.net/login');
        $response->assertUnauthorized();
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString("form-action 'self'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_proxy_exchange_does_not_leave_authentication_or_company_state_in_the_worker(): void
    {
        $ticket = $this->ticket();
        Auth::guard('web')->forgetUser();
        $this->app->instance('forced_company_id', 99);
        $response = $this->get('https://remote.viruzs.net/_vizbill/connect?ticket='.$ticket);
        $response->assertOk();
        $this->assertFalse(Auth::guard('web')->hasUser());
        $this->assertSame(99, app('forced_company_id'));
    }

    public function test_explicit_standard_https_port_is_normalized(): void
    {
        config(['ont_remote.proxy_origin' => 'https://remote.viruzs.net:443']);
        $this->assertSame('https://remote.viruzs.net', OntRemoteProxyAccess::origin());
    }

    public function test_foreign_company_nas_is_not_a_valid_broker_target(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->access->mint($this->request, 2);
    }

    public function test_proxy_route_does_not_run_web_session_or_csrf_cookie_middleware(): void
    {
        $router = app('router');
        $route = $router->getRoutes()->getByName('ont-proxy.request');
        $middleware = $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());
        foreach ([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\Cookie\Middleware\EncryptCookies::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class] as $class) $this->assertNotContains($class, $middleware);
        $this->assertSame('remote.viruzs.net', $route->getDomain());
        $broker = $router->getRoutes()->getByName('radius.online-users.ont-remote.connect');
        $this->assertContains('auth', $broker->gatherMiddleware());
        $this->assertContains('permission:menu_routers|menu_radius_nas', $broker->gatherMiddleware());
    }
}
