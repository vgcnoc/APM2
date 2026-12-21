<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Http\Request;

final class CompanyDomain
{
    public const ATTRIBUTE = 'vizbill_company_domain';

    public static function company(?Request $request = null): ?Company
    {
        $request ??= app()->bound('request') ? request() : null;
        $company = $request?->attributes->get(self::ATTRIBUTE);
        return $company instanceof Company ? $company : null;
    }

    public static function id(?Request $request = null): ?int
    {
        $company = self::company($request);
        return $company ? (int) $company->id : null;
    }

    public static function assertCompanyId($companyId, ?Request $request = null): void
    {
        $domainId = self::id($request);
        abort_if($domainId !== null && (int) $companyId !== $domainId, 404);
    }
}
