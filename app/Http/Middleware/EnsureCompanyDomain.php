<?php

namespace App\Http\Middleware;

use App\Support\CompanyDomain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $companyId = CompanyDomain::id($request);
        if ($companyId === null) return $next($request);

        $user = $request->user();
        abort_if($user && (!$user->is_active || (int) $user->company_id !== $companyId), 403, 'Akun ini tidak memiliki akses ke domain mitra tersebut.');
        abort_if($request->is('settings/companies/switch/*'), 403, 'Domain mitra tidak dapat dialihkan ke perusahaan lain.');
        if ($request->hasSession()) {
            $request->session()->put('active_company_id', $companyId);
            $intended = $request->session()->get('url.intended');
            if (is_string($intended) && ($host = parse_url($intended, PHP_URL_HOST)) && strtolower($host) !== strtolower($request->getHost())) {
                $request->session()->forget('url.intended');
            }
        }
        return $next($request);
    }
}
