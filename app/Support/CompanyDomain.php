<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Setting;
use Illuminate\Http\Request;

final class CompanyDomain
{
    public const ATTRIBUTE = 'vizbill_company_domain';

    /** @var array<int, ?Company> */
    private static array $companyCache = [];

    public static function clearCache(): void
    {
        self::$companyCache = [];
    }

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

    /**
     * Origin dasar (APP_URL / host utama aplikasi) ketika tidak menggunakan subdomain mitra.
     */
    public static function defaultOrigin(?Request $request = null): string
    {
        $configured = rtrim((string) config('app.url', ''), '/');
        $request ??= app()->bound('request') ? request() : null;

        if ($request && !app()->runningInConsole() && self::id($request) === null) {
            $reqHost = strtolower((string) $request->getHost());
            $hosts = config('company_domains.hosts', []);
            if ($reqHost !== '' && $reqHost !== 'localhost' && !array_key_exists($reqHost, is_array($hosts) ? $hosts : [])) {
                return rtrim($request->getSchemeAndHttpHost(), '/');
            }
        }

        if ($configured !== '') {
            return $configured;
        }

        return $request ? rtrim($request->getSchemeAndHttpHost(), '/') : rtrim(url('/'), '/');
    }

    /**
     * Resolusi origin (skema + subdomain/domain) otomatis untuk company tertentu
     * berdasarkan pemetaan COMPANY_DOMAINS pada config('company_domains.hosts').
     */
    public static function originForCompany(?int $companyId, ?Request $request = null): string
    {
        $company = $companyId ? self::findCompanyCached($companyId) : null;

        if ($company && !$company->is_holding) {
            $code = strtoupper(trim((string) $company->code));
            if ($code !== '') {
                $hosts = config('company_domains.hosts', []);
                if (is_array($hosts)) {
                    foreach ($hosts as $hostname => $mappedCode) {
                        if (is_string($hostname) && is_string($mappedCode) && strtoupper(trim($mappedCode)) === $code) {
                            $scheme = self::resolvePreferredScheme($request);
                            $cleanHost = strtolower(trim($hostname));
                            $cleanHost = preg_replace('#^https?://#i', '', $cleanHost);
                            $cleanHost = rtrim((string) $cleanHost, '/');
                            if ($cleanHost !== '') {
                                return "{$scheme}://{$cleanHost}";
                            }
                        }
                    }
                }
            }
        }

        return self::defaultOrigin($request);
    }

    /**
     * Bangun URL absolut path tertentu pada domain/subdomain milik company tujuan.
     */
    public static function urlForCompany(?int $companyId, string $path = '/', ?Request $request = null): string
    {
        $origin = rtrim(self::originForCompany($companyId, $request), '/');
        $cleanPath = ltrim($path, '/');

        return $cleanPath === '' ? $origin : "{$origin}/{$cleanPath}";
    }

    /**
     * Ambil identitas merek, kontak CS, bank pembayaran, dan origin portal milik company tujuan
     * untuk kebutuhan pesan WhatsApp pelanggan/mitra agar akurat lintas Holding & Subdomain Mitra.
     */
    public static function companyBrandProfile(?int $companyId = null, ?Request $request = null): array
    {
        $company = $companyId ? self::findCompanyCached($companyId) : (self::company($request) ?: Company::resolveActiveCompany() ?: Company::holding());
        $resolvedId = $company?->id ?? $companyId;
        $origin = self::originForCompany($resolvedId, $request);

        if ($company && !$company->is_holding) {
            $name = trim((string) ($company->brand_name ?: $company->name)) ?: 'Layanan Internet';
            $phone = trim((string) ($company->phone ?: Setting::get('company_phone', '')));
            $banks = $company->getEffectivePaymentBanks();
        } else {
            $fallbackName = (string) Setting::get('company_name', config('app.name', 'PT VIRUZS GLOBAL CONNECTION'));
            $name = trim((string) ($company?->brand_name ?: ($company?->name ?: $fallbackName))) ?: $fallbackName;
            $phone = trim((string) ($company?->phone ?: Setting::get('company_phone', '')));
            $banks = $company
                ? $company->getEffectivePaymentBanks()
                : (json_decode((string) Setting::get('payment_banks', '[]'), true) ?: []);
        }

        return [
            'company_id' => $resolvedId,
            'name' => $name,
            'phone' => $phone,
            'origin' => $origin,
            'banks' => is_array($banks) ? $banks : [],
        ];
    }

    /**
     * Peta ringan origin portal per company_id untuk kebutuhan komponen frontend Inertia/Vue.
     */
    public static function portalOriginMap(?Request $request = null): array
    {
        $default = self::defaultOrigin($request);
        $byCompany = [];
        $hosts = config('company_domains.hosts', []);

        if (is_array($hosts) && !empty($hosts)) {
            $scheme = self::resolvePreferredScheme($request);
            $codeToHost = [];
            foreach ($hosts as $hostname => $mappedCode) {
                if (is_string($hostname) && is_string($mappedCode)) {
                    $codeUpper = strtoupper(trim($mappedCode));
                    $cleanHost = rtrim((string) preg_replace('#^https?://#i', '', strtolower(trim($hostname))), '/');
                    if ($codeUpper !== '' && $cleanHost !== '' && !isset($codeToHost[$codeUpper])) {
                        $codeToHost[$codeUpper] = "{$scheme}://{$cleanHost}";
                    }
                }
            }

            if (!empty($codeToHost)) {
                try {
                    $companies = Company::withoutGlobalScopes()
                        ->where('is_holding', false)
                        ->get(['id', 'code']);
                    foreach ($companies as $c) {
                        $codeUpper = strtoupper(trim((string) $c->code));
                        if (isset($codeToHost[$codeUpper])) {
                            $byCompany[(string) $c->id] = $codeToHost[$codeUpper];
                        }
                    }
                } catch (\Throwable $e) {
                }
            }
        }

        return [
            'default' => $default,
            'by_company' => $byCompany,
        ];
    }

    private static function resolvePreferredScheme(?Request $request = null): string
    {
        $appScheme = parse_url((string) config('app.url', ''), PHP_URL_SCHEME);
        if (is_string($appScheme) && in_array(strtolower($appScheme), ['http', 'https'], true)) {
            return strtolower($appScheme);
        }

        $request ??= app()->bound('request') ? request() : null;
        if ($request) {
            return $request->getScheme() ?: 'https';
        }

        return 'https';
    }

    private static function findCompanyCached(int $companyId): ?Company
    {
        if (!array_key_exists($companyId, self::$companyCache)) {
            try {
                self::$companyCache[$companyId] = Company::withoutGlobalScopes()->find($companyId);
            } catch (\Throwable $e) {
                self::$companyCache[$companyId] = null;
            }
        }

        return self::$companyCache[$companyId];
    }
}
