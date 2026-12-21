<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\CompanyDomain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCompanyDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $hosts = config('company_domains.hosts', []);
        abort_unless(is_array($hosts), 503, 'Konfigurasi domain mitra tidak valid.');
        $code = $hosts[strtolower($request->getHost())] ?? null;
        if ($code === null) return $next($request);

        abort_unless(is_string($code) && preg_match('/^[A-Za-z0-9_-]+$/D', $code), 503, 'Pemetaan domain mitra tidak valid.');
        $company = Company::where('code', $code)->first();
        abort_unless($company && !$company->is_holding, 404);
        abort_unless($company->isOperational(), 403, 'Akses perusahaan mitra sedang nonaktif.');

        // Host-only cookies are required on BOTH the main and partner hosts.
        // Refuse a parent-domain setup rather than inheriting its remember cookie.
        abort_if((bool) config('session.domain'), 503, 'Domain mitra memerlukan sesi cookie per-host.');
        $previousForced = app()->bound('forced_company_id') ? app('forced_company_id') : null;
        $request->attributes->set(CompanyDomain::ATTRIBUTE, $company);
        app()->instance('forced_company_id', (int) $company->id);
        try {
            return $next($request);
        } finally {
            if ($previousForced !== null) app()->instance('forced_company_id', $previousForced);
            else app()->forgetInstance('forced_company_id');
            $request->attributes->remove(CompanyDomain::ATTRIBUTE);
        }
    }
}
