<?php

namespace Tests\Unit;

use App\Services\OntRemoteHttpProxy;
use App\Services\OntRemoteProxyAccess;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OntRemoteHttpProxyTest extends TestCase
{
    private array $history = [];
    private array $lease = ['host' => '10.9.0.11', 'ip' => '10.200.207.243'];
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ont_remote.proxy_enabled' => true, 'radius.ont_remote_enabled' => true,
            'ont_remote.proxy_origin' => 'https://remote.vizbill.test', 'app.url' => 'https://vizbill.test',
            'session.driver' => 'file', 'session.domain' => null, 'session.cookie' => 'vizbill_session', 'cache.default' => 'array']);
        Cache::flush();
        $this->token = str_repeat('t', 64);
    }

    private function proxy(array $responses): OntRemoteHttpProxy
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        return new OntRemoteHttpProxy(new Client(['handler' => $stack]));
    }

    private function request(string $path = '/', string $method = 'GET', string $body = ''): Request
    {
        return Request::create('https://remote.vizbill.test'.$path, $method, [], [], [], [
            'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'https://remote.vizbill.test',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], $body);
    }

    public function test_fixed_upstream_and_device_redirect_and_cookie_are_safely_rewritten(): void
    {
        $proxy = $this->proxy([new Response(302, ['Location' => 'http://10.200.207.243/login.asp',
            'Set-Cookie' => ['SID=ont-session; Domain=.viruzs.net; Path=/login; HttpOnly', '__Host-vizbill_ont_proxy=evil; Secure; Path=/']])]);
        $request = $this->request('/login.asp?next=ok', 'POST', 'username=test&password=one%20two');
        $request->headers->set('Cookie', 'vizbill_session=secret; XSRF-TOKEN=secret; __Host-vizbill_ont_proxy=secret');
        $response = $proxy->forward($request, $this->lease, $this->token, now()->addMinutes(5)->timestamp);
        $this->assertSame('http://10.9.0.11:8088/login.asp?next=ok', (string) $this->history[0]['request']->getUri());
        $this->assertSame('username=test&password=one%20two', (string) $this->history[0]['request']->getBody());
        $this->assertFalse($this->history[0]['request']->hasHeader('Cookie'));
        $this->assertFalse($this->history[0]['options']['allow_redirects']);
        $this->assertSame('', $this->history[0]['options']['proxy']);
        $this->assertSame('https://remote.vizbill.test/login.asp', $response->headers->get('Location'));
        $cookies = $response->headers->getCookies();
        $this->assertCount(1, $cookies);
        $this->assertNull($cookies[0]->getDomain());
        $this->assertTrue($cookies[0]->isSecure());
        $this->assertTrue($cookies[0]->isHttpOnly());
        $this->assertSame('/', $cookies[0]->getPath());
        $this->assertSame('strict', $cookies[0]->getSameSite());
    }

    public function test_cookie_jars_are_isolated_per_remote_grant_and_framework_cookies_never_escape(): void
    {
        $proxy = $this->proxy([new Response(200, ['Set-Cookie' => 'SID=from-ont; Path=/; HttpOnly']), new Response(200), new Response(200)]);
        $expires = now()->addMinutes(5)->timestamp;
        $proxy->forward($this->request(), $this->lease, $this->token, $expires);
        $proxy->forward($this->request('/status'), $this->lease, $this->token, $expires);
        $proxy->forward($this->request('/status'), $this->lease, str_repeat('x', 64), $expires);
        $this->assertSame('SID=from-ont', $this->history[1]['request']->getHeaderLine('Cookie'));
        $this->assertFalse($this->history[2]['request']->hasHeader('Cookie'));
    }

    public function test_only_known_absolute_device_urls_are_rewritten(): void
    {
        $proxy = $this->proxy([new Response(200, ['Content-Type' => 'text/html'], '<a href="http://10.9.0.11:8088/home.asp">Home</a><script src="/a.js"></script>')]);
        $response = $proxy->forward($this->request(), $this->lease, $this->token, now()->addMinutes(5)->timestamp);
        $this->assertStringContainsString('href="https://remote.vizbill.test/home.asp"', $response->getContent());
        $this->assertStringContainsString('src="/a.js"', $response->getContent());
    }

    public function test_external_redirect_is_not_followed_or_exposed_to_browser(): void
    {
        $proxy = $this->proxy([new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data'])]);
        $this->expectException(HttpException::class);
        $proxy->forward($this->request(), $this->lease, $this->token, now()->addMinutes(5)->timestamp);
    }

    public function test_cross_origin_request_is_refused_before_contacting_a_device(): void
    {
        $request = $this->request('/delete.cgi', 'POST');
        $request->headers->set('Origin', 'https://evil.test');
        $this->expectException(HttpException::class);
        $this->proxy([])->forward($request, $this->lease, $this->token, now()->addMinutes(5)->timestamp);
    }

    public function test_same_site_cross_origin_get_is_also_refused(): void
    {
        $request = $this->request('/delete.cgi');
        $request->headers->set('Sec-Fetch-Site', 'same-site');
        $this->expectException(HttpException::class);
        $this->proxy([])->forward($request, $this->lease, $this->token, now()->addMinutes(5)->timestamp);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPostOrigins')]
    public function test_form_origin_validation_is_not_relaxed_to_accept_null_or_other_origins(?string $origin, string $site): void
    {
        $request = $this->request('/', 'POST');
        $request->headers->set('Sec-Fetch-Site', $site);
        if ($origin === null) $request->headers->remove('Origin');
        else $request->headers->set('Origin', $origin);
        try {
            $this->proxy([])->forward($request, $this->lease, $this->token, now()->addMinutes(5)->timestamp);
            $this->fail('A form without a verified same-origin request must not reach the ONT.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
            $this->assertSame([], $this->history);
        }
    }

    public static function invalidPostOrigins(): array
    {
        return ['opaque' => ['null', 'same-origin'], 'absent' => [null, 'same-origin'],
            'foreign' => ['https://evil.test', 'same-origin'],
            'sibling origin' => ['https://vizbill.test', 'same-site'],
            'cross origin metadata' => ['https://remote.vizbill.test', 'cross-site']];
    }

    public function test_network_path_reference_cannot_replace_the_fixed_upstream_host(): void
    {
        $this->expectException(HttpException::class);
        $this->proxy([])->forward($this->request('//169.254.169.254/'), $this->lease, $this->token, now()->addMinutes(5)->timestamp);
    }

    public function test_large_response_is_bounded(): void
    {
        config(['ont_remote.max_bytes' => 20]);
        $this->expectException(HttpException::class);
        $this->proxy([new Response(200, [], str_repeat('a', 21))])->forward($this->request(), $this->lease, $this->token, now()->addMinutes(5)->timestamp);
    }

    public function test_unsafe_or_shared_session_configuration_fails_closed(): void
    {
        config(['session.domain' => '.vizbill.test']);
        $this->expectException(HttpException::class);
        OntRemoteProxyAccess::origin();
    }
}
