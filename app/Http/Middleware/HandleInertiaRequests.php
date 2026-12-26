<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => function () use ($request) {
                $user = $request->user();
                if (!$user) {
                    return ['user' => null];
                }

                $loginPortal = $request->session()->get('login_portal');
                $rbacVer = Cache::get('inertia_rbac_ver', 1);
                $updatedTs = $user->updated_at ? $user->updated_at->timestamp : 0;
                $cacheKey = "inertia_auth_u{$user->id}_t{$updatedTs}_v{$rbacVer}_p" . ($loginPortal ?: 'std');

                $cachedMeta = Cache::remember($cacheKey, 600, function () use ($user, $loginPortal) {
                    $roleLower = strtolower(trim((string) $user->role));
                    $resellerRec = \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
                    $hasActiveReseller = (bool) ($resellerRec && $resellerRec->is_active && $resellerRec->status !== 'pending');

                    $customerData = null;
                    if (
                        in_array($roleLower, ['customer', 'pelanggan'], true)
                        || $loginPortal === 'customer'
                        || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['customer', 'pelanggan']))
                    ) {
                        $customer = \App\Models\Customer::withoutGlobalScopes()
                            ->where('user_id', $user->id)
                            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                            ->first(['id', 'is_reseller', 'package_id']);
                        if (!$customer && $resellerRec && $resellerRec->customer_id) {
                            $customer = \App\Models\Customer::withoutGlobalScopes()
                                ->where('id', $resellerRec->customer_id)
                                ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                                ->first(['id', 'is_reseller', 'package_id']);
                        }
                        if ($customer) {
                            $customerData = [
                                'is_reseller' => (bool) ($customer->is_reseller || $hasActiveReseller),
                                'has_package' => !empty($customer->package_id),
                            ];
                        }
                    } elseif (
                        in_array($roleLower, ['reseller', 'biller'], true)
                        || $loginPortal === 'reseller'
                        || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
                    ) {
                        $customer = \App\Models\Customer::withoutGlobalScopes()
                            ->where(function ($q) use ($user, $resellerRec) {
                                $q->where('user_id', $user->id);
                                if ($resellerRec && $resellerRec->customer_id) {
                                    $q->orWhere('id', $resellerRec->customer_id);
                                }
                            })
                            ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                            ->first(['id', 'is_reseller', 'package_id']);
                        if ($resellerRec || $customer) {
                            $customerData = [
                                'is_reseller' => (bool) ($hasActiveReseller || ($customer && $customer->is_reseller)),
                                'has_package' => (bool) ($customer && !empty($customer->package_id)),
                            ];
                        }
                    }

                    $resellerFeatures = null;
                    $resellerObj = \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
                    if (!$resellerObj) {
                        $cust = \App\Models\Customer::withoutGlobalScopes()->where('user_id', $user->id)->first(['id']);
                        if ($cust) {
                            $resellerObj = \App\Models\Reseller::withoutGlobalScopes()->where('customer_id', $cust->id)->first();
                        }
                    }
                    if ($resellerObj) {
                        $resellerCompanyId = $resellerObj->company_id ?: ($user->company_id ?: null);
                        $partnerType = \App\Support\ResellerDepositPolicy::resolvePartnerType($resellerObj);
                        $resellerFeatures = [
                            'can_sell_vouchers' => (bool) $resellerObj->canSellVouchers(),
                            'can_pay_bills' => (bool) $resellerObj->canPayBills(),
                            'tier' => $resellerObj->tier,
                            'partner_type' => $partnerType,
                            'partner_label' => \App\Support\ResellerDepositPolicy::getLabel($partnerType, $resellerCompanyId),
                            'min_deposit' => \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($resellerObj, $resellerCompanyId),
                            'master_deposit_meta' => \App\Support\ResellerDepositPolicy::getMasterBillerDepositMeta($resellerObj, $resellerCompanyId),
                            'is_active' => (bool) ($resellerObj->is_active && $resellerObj->status !== 'pending'),
                        ];
                    }

                    $userCompany = \App\Models\Company::forUser($user);
                    $affiliatesAllowed = !$userCompany
                        || $userCompany->is_holding
                        || ($userCompany->isOperational() && $userCompany->hasModule('affiliates'));

                    return [
                        'roles' => $user->getRoleNames()->values()->toArray(),
                        'permissions' => $user->getAllPermissions()->pluck('name')->values()->toArray(),
                        'accessible_areas' => $user->getAccessibleAreaIds(),
                        'is_affiliate' => $affiliatesAllowed && (bool) (
                            $user->role === 'sales'
                            || $user->role === 'affiliate'
                            || \App\Models\AffiliateProfile::where('user_id', $user->id)->where('status', 'active')->exists()
                            || \App\Services\AffiliateService::canAccessPortal($user)
                        ),
                        'customer' => $customerData,
                        'reseller_features' => $resellerFeatures,
                    ];
                });

                $homeCompanyId = $user->company_id ? (int) $user->company_id : 1;
                $homeCompany = \App\Models\Company::findSafe($homeCompanyId);
                $isHomeHolding = $homeCompanyId === 1 || ($homeCompany && $homeCompany->is_holding);
                $roleStr = strtolower(trim((string) $user->role));
                $isHoldingSuperAdmin = $isHomeHolding && (
                    in_array($roleStr, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
                    || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                    || in_array('admin', array_map('strtolower', $cachedMeta['roles'] ?? []), true)
                );

                $isOwnerMitra = !$isHomeHolding && method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra();

                return [
                    'user' => [
                        'id' => $user->id,
                        'company_id' => $homeCompanyId,
                        'is_holding_super_admin' => $isHoldingSuperAdmin,
                        'is_owner_mitra' => $isOwnerMitra,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                        'login_portal' => $loginPortal,
                        'affiliate_portal' => \App\Services\AffiliateService::usesAffiliatePortal($request),
                        'roles' => $cachedMeta['roles'],
                        'permissions' => $cachedMeta['permissions'],
                        'area_id' => $user->area_id,
                        'accessible_areas' => $cachedMeta['accessible_areas'],
                        'is_on_duty' => (bool) $user->is_on_duty,
                        'is_affiliate' => $cachedMeta['is_affiliate'],
                        'customer' => $cachedMeta['customer'],
                        'reseller_features' => $cachedMeta['reseller_features'],
                        'is_gps_enabled' => (bool) $user->is_gps_enabled,
                        'last_location_name' => $user->last_location_name,
                        'last_location_accuracy' => $user->last_location_accuracy,
                    ],
                ];
            },
            'officers' => function () use ($request) {
                $user = $request->user();
                if (!$user || \App\Services\AffiliateService::usesAffiliatePortal($request)) {
                    return [];
                }
                $loginPortal = (string) $request->session()->get('login_portal', '');
                $roleLower = strtolower(trim((string) $user->role));
                $portalRoles = ['customer', 'pelanggan', 'reseller', 'affiliate', 'biller'];
                if (
                    in_array($loginPortal, ['customer', 'reseller', 'affiliate'], true)
                    || in_array($roleLower, $portalRoles, true)
                    || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($portalRoles) && !$user->isAdmin())
                ) {
                    return [];
                }
                $switchId = session('active_company_id');
                $companyScope = ($switchId && $switchId !== 'all') ? (int) $switchId : (int) ($user->company_id ?: 1);
                return Cache::remember("inertia_on_duty_officers_c{$companyScope}", 45, function () use ($companyScope) {
                    return \App\Models\User::where('is_on_duty', true)
                        ->where(function ($q) use ($companyScope) {
                            $q->where('company_id', $companyScope);
                            if ($companyScope === 1) {
                                $q->orWhereNull('company_id');
                            }
                        })
                        ->get(['id', 'name', 'phone', 'role'])
                        ->toArray();
                });
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                'billerReceipt' => fn () => $request->session()->get('billerReceipt'),
                'isolated_customer' => fn () => $request->session()->get('isolated_customer'),
                'client_account_created' => fn () => $request->session()->get('client_account_created'),
                'created_downline' => fn () => $request->session()->get('created_downline'),
                'created_affiliate_downline' => fn () => $request->session()->get('created_affiliate_downline'),
            ],
            'dataMasking' => fn () => \App\Services\DataPrivacyMaskingService::getMaskingInfoForUser($request->user()),
            'billingSettings' => function () {
                $company = \App\Models\Company::resolveActiveCompany();
                $get = fn (string $key, $default = null) => $company ? $company->getSetting($key, $default) : \App\Models\Setting::get($key, $default);
                $isolateDayRaw = $get('isolate_day');
                $isolateDay = $isolateDayRaw !== null && $isolateDayRaw !== '' ? (int) $isolateDayRaw : null;
                $isolateModeRaw = (string) $get('isolate_mode', '');
                $isolateMode = in_array($isolateModeRaw, ['fixed_date', 'due_days'], true)
                    ? $isolateModeRaw
                    : ($isolateDay !== null ? 'fixed_date' : 'due_days');

                return [
                    'billing_cycle' => $get('billing_cycle', 'anniversary'),
                    'billing_type' => $get('billing_type', 'prabayar'),
                    'prorata_formula' => $get('prorata_formula', 'exact_days'),
                    'prorata_first_month' => $get('prorata_first_month', '1') === '1',
                    'invoice_issue_date' => (int) $get('invoice_issue_date', '1'),
                    'isolate_mode' => $isolateMode,
                    'isolate_days' => (int) $get('isolate_days', '3'),
                    'isolate_day' => $isolateDayRaw,
                    'isolate_time' => $get('isolate_time', '00:00'),
                    'tax_ppn' => (float) $get('tax_ppn', '0'),
                    'tax_bhp' => (float) $get('tax_bhp', '0'),
                    'tax_uso' => (float) $get('tax_uso', '0'),
                ];
            },
            'active_company_id' => fn () => session('active_company_id') ?: 'all',
            'current_company' => function () use ($request) {
                if ($c = \App\Support\CompanyDomain::company($request)) {
                    // No host-dependent URLs in the shared cross-host cache.
                    $public = [
                        'id' => $c->id, 'name' => $c->name, 'code' => $c->code,
                        'brand_name' => $c->brand_name,
                        'logo_url' => $c->logo_url ? asset('storage/'.$c->logo_url) : null,
                        'is_holding' => false,
                    ];
                    if (!$request->user()) return $public;
                    return $public + [
                        'phone' => $c->phone, 'email' => $c->email, 'address' => $c->address,
                        'mitra_type' => $c->resolveMitraType(), 'mitra_type_label' => $c->getMitraTypeLabel(),
                        'allowed_modules' => $c->allowed_modules, 'features' => $c->getFeatures(),
                        'pg_mode' => $c->getPgMode(), 'bank_mode' => $c->getBankMode(),
                    ];
                }
                $user = $request->user();
                if (!$user) return null;
                $switchId = session('active_company_id');
                $targetId = ($switchId && $switchId !== 'all') ? (int) $switchId : ($user->company_id ?: 'holding');
                return Cache::remember("inertia_company_{$targetId}", 300, function () use ($switchId, $user) {
                    if ($switchId && $switchId !== 'all') {
                        $c = \App\Models\Company::find($switchId);
                    } else {
                        $c = $user->company ?: \App\Models\Company::holding();
                    }
                    return $c ? [
                        'id' => $c->id,
                        'name' => $c->name,
                        'code' => $c->code,
                        'brand_name' => $c->brand_name,
                        'phone' => $c->phone,
                        'email' => $c->email,
                        'address' => $c->address,
                        'logo_url' => $c->logo_url ? asset('storage/' . $c->logo_url) : null,
                        'is_holding' => (bool) $c->is_holding,
                        'mitra_type' => $c->resolveMitraType(),
                        'mitra_type_label' => $c->getMitraTypeLabel(),
                        'allowed_modules' => $c->allowed_modules,
                        'features' => $c->getFeatures(),
                        'pg_mode' => $c->getPgMode(),
                        'bank_mode' => $c->getBankMode(),
                    ] : null;
                });
            },
            'all_companies' => function () use ($request) {
                if (\App\Support\CompanyDomain::id($request) !== null) return [];
                $user = $request->user();
                if ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                    return Cache::remember('inertia_all_active_companies', 300, function () {
                        return \App\Models\Company::where('status', 'active')
                            ->orderBy('id', 'asc')
                            ->get(['id', 'name', 'code', 'brand_name', 'is_holding'])
                            ->toArray();
                    });
                }
                return [];
            },
            'app_logo' => function () {
                if ($c = \App\Support\CompanyDomain::company()) return $c->logo_url ? asset('storage/'.$c->logo_url) : null;
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding && $c->logo_url) {
                    return asset('storage/' . $c->logo_url);
                }
                return \App\Models\Setting::get('app_logo') ? asset('storage/' . \App\Models\Setting::get('app_logo')) : null;
            },
            'app_logo_scale' => function () {
                $c = \App\Support\CompanyDomain::company() ?: \App\Models\Company::resolveActiveCompany();
                $raw = ($c && !$c->is_holding)
                    ? $c->getSetting('app_logo_scale', 100)
                    : \App\Models\Setting::get('app_logo_scale', 100);
                return max(50, min(200, (int) ($raw ?: 100)));
            },
            'app_logo_position' => function () {
                $c = \App\Support\CompanyDomain::company() ?: \App\Models\Company::resolveActiveCompany();
                $pos = ($c && !$c->is_holding)
                    ? $c->getSetting('app_logo_position', 'center')
                    : \App\Models\Setting::get('app_logo_position', 'center');
                return in_array($pos, ['left', 'center', 'right'], true) ? $pos : 'center';
            },
            'app_favicon' => function () {
                if ($c = \App\Support\CompanyDomain::company()) return $c->favicon_url ? asset('storage/'.$c->favicon_url) : null;
                return \App\Models\Setting::get('app_favicon') ? asset('storage/'.\App\Models\Setting::get('app_favicon')) : null;
            },
            'company_logo' => function () {
                if ($c = \App\Support\CompanyDomain::company()) return $c->logo_url ? asset('storage/'.$c->logo_url) : null;
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding && $c->logo_url) {
                    return asset('storage/' . $c->logo_url);
                }
                return \App\Models\Setting::get('company_logo') ? asset('storage/' . \App\Models\Setting::get('company_logo')) : null;
            },
            'app_name' => function () {
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding) {
                    return $c->brand_name ?: $c->name;
                }
                return \App\Models\Setting::get('app_name', 'ISP Manager');
            },
            'company_name' => function () {
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding) {
                    return $c->name;
                }
                return \App\Models\Setting::get('company_name');
            },
            'company_address' => function () {
                if ($c = \App\Support\CompanyDomain::company()) return $c->address;
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding && $c->address) {
                    return $c->address;
                }
                return \App\Models\Setting::get('company_address');
            },
            'company_phone' => function () {
                if ($c = \App\Support\CompanyDomain::company()) return $c->phone;
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding && $c->phone) {
                    return $c->phone;
                }
                return \App\Models\Setting::get('company_phone');
            },
            'company_email' => function () {
                if ($c = \App\Support\CompanyDomain::company()) return $c->email;
                $c = \App\Models\Company::resolveActiveCompany();
                if ($c && !$c->is_holding && $c->email) {
                    return $c->email;
                }
                return \App\Models\Setting::get('company_email');
            },
            'company_website' => fn () => \App\Support\CompanyDomain::company()?->website ?? (\App\Support\CompanyDomain::id() === null ? \App\Models\Setting::get('company_website') : null),
            'company_portal_origins' => fn () => \App\Support\CompanyDomain::portalOriginMap($request),
            'app_theme' => fn () => \App\Http\Controllers\SettingController::resolveAppTheme(),
        ];
    }
}
