<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\AffiliateService;
use Closure;
use Illuminate\Http\Request;

class EnsureAffiliatePortalAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($denial = Company::resolveAccessDenialMessage($user, Company::forUser($user), 'affiliates')) {
            abort(403, $denial);
        }

        abort_unless(AffiliateService::canAccessPortal($user), 403, 'Akun Anda tidak memiliki akses Portal Afiliasi.');

        return $next($request);
    }
}
