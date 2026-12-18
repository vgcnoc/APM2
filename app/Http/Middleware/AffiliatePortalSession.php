<?php

namespace App\Http\Middleware;

use App\Services\AffiliateService;
use Closure;
use Illuminate\Http\Request;

class AffiliatePortalSession
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user() || ! AffiliateService::usesAffiliatePortal($request)) {
            return $next($request);
        }

        if ($request->routeIs('affiliate.*', 'logout', 'profile.password.update', 'switch-portal.staff')) {
            return $next($request);
        }

        // Mitra reseller/biller aktif yang merangkap role sales/affiliate tetap diizinkan mengakses Client Area & Vouchers
        if (AffiliateService::isResellerPartner($request->user()) && $request->routeIs(
            'client-area.*',
            'vouchers.index',
            'vouchers.store',
            'vouchers.online',
            'vouchers.offline',
            'vouchers.expired',
            'vouchers.print',
            'vouchers.toggle-status',
            'vouchers.kick',
            'vouchers.renew',
            'vouchers.settle-kasbon',
            'vouchers.assign-buyer',
            'payment-gateway.*'
        )) {
            return $next($request);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect()->route('affiliate.dashboard');
        }

        abort(403, 'Sesi Afiliasi hanya dapat mengakses booking pribadi dan jaringan downline sendiri.');
    }
}
