<?php

namespace App\Http\Controllers\Radius;

use App\Http\Controllers\Controller;
use App\Services\OntRemoteHttpProxy;
use App\Services\OntRemoteProxyAccess;
use App\Services\OntRemoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class OntRemoteProxyController extends Controller
{
    public function connect(Request $request, int $nas, OntRemoteProxyAccess $access): Response
    {
        return redirect()->away($access->mint($request, $nas))->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function exchange(Request $request, OntRemoteProxyAccess $access): Response
    {
        return $this->safe(function () use ($request, $access) {
            $this->host($request);
            [$token, $grant] = $access->exchange((string) $request->query('ticket', ''));
            $response = new Response('<!doctype html><meta charset="utf-8"><title>Remote ONT</title><p>Membuka ONT melalui VPS… <a href="/">Lanjutkan</a></p><script>location.replace("/");</script>');
            foreach (array_keys($request->cookies->all()) as $name) {
                if ($name !== OntRemoteProxyAccess::COOKIE) $response->headers->setCookie(Cookie::create($name)->withPath('/')->withSecure(true)->withExpires(1));
            }
            $response->headers->setCookie(Cookie::create(OntRemoteProxyAccess::COOKIE, $token)->withPath('/')->withSecure(true)->withHttpOnly(true)->withSameSite('strict')->withExpires($grant['expires_at']));
            return $response;
        }, true);
    }

    public function proxy(Request $request, OntRemoteProxyAccess $access, OntRemoteService $remote, OntRemoteHttpProxy $http): Response
    {
        return $this->safe(function () use ($request, $access, $remote, $http) {
            $this->host($request);
            abort_if(str_starts_with($request->getPathInfo(), '/_vizbill/'), 404);
            $token = (string) $request->cookies->get(OntRemoteProxyAccess::COOKIE, '');
            $grant = $access->resolve($token);
            return $remote->withProxyLease((int) $grant['nas_id'], (int) $grant['user_id'], $grant['lease_fingerprint'],
                fn ($lease) => $http->forward($request, $lease, $token, $grant['expires_at']));
        });
    }

    private function host(Request $request): void
    {
        $origin = OntRemoteProxyAccess::origin();
        abort_unless($request->isSecure() && $request->getSchemeAndHttpHost() === $origin, 404);
    }

    private function safe(callable $work, bool $handoff = false): Response
    {
        $forced = app()->bound('forced_company_id') ? app('forced_company_id') : null;
        $guard = Auth::guard('web');
        $previousUser = $guard->hasUser() ? $guard->user() : null;
        try { $response = $work(); }
        catch (\Throwable $error) {
            $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 502;
            // Never expose/debug/log upstream request bodies, device cookies or credentials.
            $response = new Response('Remote ONT belum tersedia ('.$status.'). Buka kembali melalui akun VIZBILL atau gunakan Tutup Remote sebelum mencoba lagi.', $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
        } finally {
            if ($previousUser !== null) $guard->setUser($previousUser);
            else $guard->forgetUser();
            if ($forced !== null) app()->instance('forced_company_id', $forced);
            else app()->forgetInstance('forced_company_id');
        }
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        // no-referrer makes ordinary HTML form POSTs send Origin:null, which our
        // origin check correctly refuses. Preserve the origin for device forms,
        // while still hiding referrers cross-origin. The ticket handoff MUST keep
        // no-referrer so its one-use URL never reaches the device as Referer.
        $response->headers->set('Referrer-Policy', $handoff ? 'no-referrer' : 'same-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'; worker-src 'none'; upgrade-insecure-requests");
        return $response;
    }
}
