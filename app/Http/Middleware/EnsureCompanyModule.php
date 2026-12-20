<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyModule
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();
        if ($user) {
            $company = Company::forUser($user);
            if ($denial = Company::resolveAccessDenialMessage($user, $company, $module)) {
                if ($request->wantsJson()) {
                    return response()->json(['message' => $denial], 403);
                }

                abort(403, $denial);
            }
        }

        return $next($request);
    }
}

