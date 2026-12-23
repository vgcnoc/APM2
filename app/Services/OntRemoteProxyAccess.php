<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Radius\Nas;
use App\Models\User;
use App\Support\CompanyDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class OntRemoteProxyAccess
{
    public const COOKIE = '__Host-vizbill_ont_proxy';

    public static function origin(): string
    {
        abort_unless(config('ont_remote.proxy_enabled') && config('radius.ont_remote_enabled'), 503, 'Proxy ONT belum diaktifkan.');
        $origin = rtrim((string) config('ont_remote.proxy_origin'), '/');
        $url = parse_url($origin);
        abort_unless(is_array($url) && ($url['scheme'] ?? '') === 'https' && !empty($url['host'])
            && !filter_var($url['host'], FILTER_VALIDATE_IP) && preg_match('/^[a-z0-9.-]+$/D', $url['host'])
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment'])
            && empty($url['path']) && (!isset($url['port']) || $url['port'] === 443), 503, 'Origin HTTPS proxy tidak valid.');
        $mainHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        abort_if($url['host'] === $mainHost || array_key_exists($url['host'], (array) config('company_domains.hosts', [])), 503, 'Proxy harus menggunakan origin terpisah dari aplikasi.');
        abort_if((bool) config('session.domain') || in_array(config('session.driver'), ['cookie', 'array', 'null'], true), 503, 'Proxy memerlukan cookie login per-host dan penyimpanan sesi server.');
        return 'https://'.$url['host'];
    }

    public function mint(Request $request, int $nasId): string
    {
        $origin = self::origin();
        abort_if($request->getHost() === parse_url($origin, PHP_URL_HOST), 403);
        $user = $request->user();
        abort_unless(OntRemoteService::permitted($user), 403);
        $nas = Nas::forCurrentCompany()->findOrFail($nasId);
        CompanyDomain::assertCompanyId($nas->company_id ?: 1, $request);
        $lease = app(OntRemoteService::class)->proxyLease($nasId, (int) $user->id);
        $ticket = Str::random(64);
        $grant = [
            'user_id' => (int) $user->id, 'company_id' => (int) ($nas->company_id ?: 1),
            'login_company_id' => (int) ($user->company_id ?: 1),
            'login_session_id' => $request->session()->getId(),
            'password_fingerprint' => hash('sha256', (string) $user->getAuthPassword()),
            'nas_id' => $nasId, 'lease_fingerprint' => OntRemoteService::proxyFingerprint($lease),
            'expires_at' => \Carbon\Carbon::parse($lease['opened_at'])->addSeconds(300)->timestamp,
        ];
        abort_unless((int) $request->session()->get(Auth::guard('web')->getName()) === (int) $user->id, 401);
        Cache::put($this->ticketKey($ticket), $grant, 30);
        return $origin.'/_vizbill/connect?ticket='.$ticket;
    }

    /** Single-use handoff: never put the main login cookie/session ID in a URL. */
    public function exchange(string $ticket): array
    {
        self::origin();
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/D', $ticket), 403);
        $key = $this->ticketKey($ticket);
        $lock = Cache::lock($key.':lock', 10);
        abort_unless($lock->get(), 403);
        try {
            $grant = Cache::pull($key);
            abort_unless(is_array($grant), 403, 'Tautan remote sudah digunakan atau kedaluwarsa. Buka kembali dari VIZBILL.');
            $this->authenticate($grant);
            $token = Str::random(64);
            Cache::put($this->grantKey($token), $grant, max(1, $grant['expires_at'] - now()->timestamp));
            return [$token, $grant];
        } finally { $lock->release(); }
    }

    public function resolve(string $token): array
    {
        self::origin();
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/D', $token), 401, 'Buka remote melalui akun VIZBILL.');
        $grant = Cache::get($this->grantKey($token));
        abort_unless(is_array($grant), 401, 'Sesi remote berakhir. Buka kembali dari VIZBILL.');
        $this->authenticate($grant);
        return $grant;
    }

    protected function authenticate(array $grant): void
    {
        abort_unless(($grant['expires_at'] ?? 0) > now()->timestamp, 410);
        // Read the original server session without renewing it or trusting proxy-host cookies.
        $store = clone app('session')->driver();
        $store->flush();
        $store->setId($grant['login_session_id']);
        $store->start();
        abort_unless((int) $store->get(Auth::guard('web')->getName()) === (int) $grant['user_id'], 401, 'Login VIZBILL sudah berakhir.');
        $user = User::withoutGlobalScopes()->find($grant['user_id']);
        abort_unless($user && ($user->is_active === null || (bool) $user->is_active) && (int) ($user->company_id ?: 1) === (int) $grant['login_company_id']
            && hash_equals($grant['password_fingerprint'], hash('sha256', (string) $user->getAuthPassword())) && OntRemoteService::permitted($user), 403);
        $company = Company::find($grant['company_id']);
        abort_unless($company && ($company->is_holding || $company->isOperational()), 403);
        abort_unless($user->isSuperAdmin() || (int) ($user->company_id ?: 1) === (int) $grant['company_id'], 403);
        abort_if(Company::resolveAccessDenialMessage($user, $company, 'network|customers|vouchers|network_data|dashboard_realtime') !== null, 403);
        $activeCompany = $store->get('active_company_id');
        abort_if($activeCompany && $activeCompany !== 'all' && (int) $activeCompany !== (int) $grant['company_id'], 403);
        Auth::guard('web')->setUser($user);
        app()->instance('forced_company_id', (int) $grant['company_id']);
        $lease = app(OntRemoteService::class)->proxyLease((int) $grant['nas_id'], (int) $user->id);
        abort_unless(hash_equals($grant['lease_fingerprint'], OntRemoteService::proxyFingerprint($lease)), 410);
    }

    private function ticketKey(string $token): string { return 'ont:proxy:ticket:'.hash('sha256', $token); }
    private function grantKey(string $token): string { return 'ont:proxy:grant:'.hash('sha256', $token); }
}
