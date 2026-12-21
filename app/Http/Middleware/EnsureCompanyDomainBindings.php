<?php

namespace App\Http\Middleware;

use App\Support\CompanyDomain;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyDomainBindings
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof Model && array_key_exists('company_id', $parameter->getAttributes())) {
                CompanyDomain::assertCompanyId($parameter->getAttribute('company_id'), $request);
            }
        }

        return $next($request);
    }
}
