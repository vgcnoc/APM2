<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class OntRemoteHttpProxy
{
    public function __construct(private Client $client) {}

    public function forward(Request $request, array $lease, string $token, int $expiresAt): Response
    {
        $origin = OntRemoteProxyAccess::origin();
        abort_unless(in_array($request->method(), ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], true), 405);
        abort_if($request->headers->has('Upgrade') || $request->headers->has('Service-Worker'), 400);
        $site = $request->header('Sec-Fetch-Site');
        abort_unless($site === 'same-origin' || ($site === 'none' && in_array($request->method(), ['GET', 'HEAD'], true)), 403, 'Buka remote melalui halaman VIZBILL.');
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) abort_unless($request->header('Origin') === $origin, 403);
        $path = $request->getRequestUri();
        abort_unless(str_starts_with($path, '/') && !str_starts_with($path, '//') && !preg_match('/[\x00-\x20\x7F\\\\]/', $path), 400);
        $max = (int) config('ont_remote.max_bytes', 8388608);
        abort_if((int) $request->header('Content-Length', 0) > $max, 413);
        $body = $request->getContent();
        // PHP consumes multipart/form-data before Laravel; avoid silently sending an empty firmware upload.
        abort_if(str_starts_with(strtolower((string) $request->header('Content-Type')), 'multipart/form-data'), 415, 'Upload berkas belum didukung proxy. Gunakan jalur VPN admin.');
        abort_if(strlen($body) > $max, 413);
        $base = 'http://'.$lease['host'].':'.OntRemoteService::PORT;
        $upstream = $base.$path; // fixed numeric NAS host; never accept a browser-supplied target URL
        $headers = ['Accept-Encoding' => 'identity'];
        foreach (['Accept', 'Accept-Language', 'Content-Type', 'User-Agent', 'X-Requested-With'] as $header) {
            if ($request->headers->has($header)) $headers[$header] = $request->header($header);
        }
        if (str_starts_with((string) $request->header('Authorization'), 'Basic ')) $headers['Authorization'] = substr($request->header('Authorization'), 0, 4096);
        if ($request->headers->has('Origin')) $headers['Origin'] = $base;
        if (str_starts_with((string) $request->header('Referer'), $origin.'/')) $headers['Referer'] = $base.substr($request->header('Referer'), strlen($origin));
        $jarKey = 'ont:proxy:jar:'.hash('sha256', $token);
        $jar = new CookieJar(false, Cache::get($jarKey, []));
        // Only cookies issued by THIS ONT grant may be overridden by its JavaScript.
        // VIZBILL/remember/proxy cookies are never sent to the ONT.
        foreach ($jar->toArray() as $cookie) {
            if (!$cookie['HttpOnly'] && !$this->reservedCookie($cookie['Name']) && isset($request->cookies->all()[$cookie['Name']])) {
                $cookie['Value'] = (string) $request->cookies->get($cookie['Name']);
                $jar->setCookie(new SetCookie($cookie));
            }
        }
        try {
            $beforeCookies = $jar->toArray();
            $deadline = microtime(true) + 12;
            $reply = $this->client->request($request->method(), $upstream, [
                'headers' => $headers, 'body' => $body, 'cookies' => $jar,
                'allow_redirects' => false, 'http_errors' => false, 'proxy' => '',
                'connect_timeout' => 3, 'timeout' => 12, 'read_timeout' => 6,
                'stream' => true, 'decode_content' => true,
                'on_headers' => function ($response) use ($max) { if ((int) $response->getHeaderLine('Content-Length') > $max) throw new \RuntimeException('response_limit'); },
            ]);
            $content = '';
            while (!$reply->getBody()->eof()) {
                $content .= $reply->getBody()->read(65536);
                if (strlen($content) > $max || microtime(true) > $deadline) throw new \RuntimeException('response_limit');
            }
            $reply->getBody()->close();
        } catch (\Throwable) {
            // Do not log PSR requests: they may contain the ONT login password.
            abort(502, 'ONT belum merespons atau respons terlalu besar. Periksa sesi remote dan HTTP port 80.');
        }
        // Normalize device cookie domains to the fixed upstream NAS host, not an
        // arbitrary Domain attribute supplied by the ONT. Keep each grant isolated.
        $jar = new CookieJar(false, $beforeCookies);
        foreach ($reply->getHeader('Set-Cookie') as $raw) {
            $cookie = SetCookie::fromString($raw);
            if (!$cookie->getName() || $this->reservedCookie($cookie->getName())) continue;
            $cookie->setDomain($lease['host']);
            $cookie->setPath('/');
            $cookie->setSecure(false); // VPS -> router uses the existing private HTTP NAT.
            $jar->setCookie($cookie);
        }
        $safeCookies = array_values(array_filter($jar->toArray(), fn ($c) => !$this->reservedCookie($c['Name']) && $c['Domain'] === $lease['host']));
        abort_if(count($safeCookies) > 40, 502);
        Cache::put($jarKey, $safeCookies, max(1, $expiresAt - now()->timestamp));
        $type = $reply->getHeaderLine('Content-Type') ?: 'application/octet-stream';
        if (preg_match('#(?:text/|javascript|json|xml)#i', $type)) {
            foreach ([$base, 'http://'.$lease['ip'].':80', 'http://'.$lease['ip']] as $address) {
                $content = preg_replace('#'.preg_quote($address, '#').'(?=[/\s\x22\x27<>?\#]|$)#', $origin, $content);
            }
        }
        $response = new Response($content, $reply->getStatusCode(), ['Content-Type' => $type]);
        foreach (['Content-Disposition', 'WWW-Authenticate'] as $header) if ($reply->hasHeader($header)) $response->headers->set($header, $reply->getHeaderLine($header));
        if ($reply->hasHeader('Location')) {
            $location = UriResolver::resolve(new Uri($upstream), new Uri($reply->getHeaderLine('Location')));
            abort_unless($location->getScheme() === 'http' && in_array($location->getHost(), [$lease['host'], $lease['ip']], true)
                && in_array($location->getPort() ?? 80, [80, OntRemoteService::PORT], true) && $location->getUserInfo() === '', 502, 'Pengalihan ONT ke alamat lain diblokir.');
            $response->headers->set('Location', $origin.$location->getPath().($location->getQuery() !== '' ? '?'.$location->getQuery() : ''));
        }
        foreach ($reply->getHeader('Set-Cookie') as $raw) {
            try { $cookie = Cookie::fromString($raw); } catch (\Throwable) { continue; }
            if ($this->reservedCookie($cookie->getName())) continue;
            $expiry = $cookie->getExpiresTime();
            $response->headers->setCookie($cookie->withDomain(null)->withPath('/')->withSecure(true)->withSameSite('strict')->withExpires($expiry > 0 ? min($expiry, $expiresAt) : $expiresAt));
        }
        return $response;
    }

    private function reservedCookie(string $name): bool
    {
        return $name === OntRemoteProxyAccess::COOKIE || $name === config('session.cookie') || str_starts_with($name, 'remember_') || $name === 'XSRF-TOKEN';
    }
}
