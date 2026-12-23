<?php

namespace App\Http\Controllers;

use App\Models\InternetPackage;
use App\Models\Setting;
use App\Support\CompanyDomain;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PublicInternetPackageController extends Controller
{
    private const PPN_PERCENT = 11;

    private function priceIncludingPpn(int $price): int
    {
        // Public display only: do not write tax-inclusive prices back to master data.
        return $price + (int) round($price * self::PPN_PERCENT / 100);
    }

    public function index(Request $request)
    {
        // Never trust query parameters, a login session, or a workspace switch for a public catalog.
        $company = CompanyDomain::company($request);
        $companyId = $company ? (int) $company->id : 1;
        $packages = InternetPackage::withoutGlobalScopes()
            ->where(function ($query) use ($companyId) {
                $query->where('company_id', $companyId);
                if ($companyId === 1) {
                    $query->orWhereNull('company_id');
                }
            })
            ->where('is_active', true)->where('is_public', true)
            ->orderByRaw('CASE WHEN is_promo = 1 AND promo_price IS NOT NULL THEN promo_price ELSE price END ASC')
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'speed_mbps', 'price', 'is_promo', 'promo_price',
                'active_period', 'active_period_unit', 'shared_device'])
            ->map(fn (InternetPackage $package) => [
                'id' => $package->id,
                'name' => $package->name,
                'description' => $package->description,
                'speed_mbps' => $package->speed_mbps,
                'price' => $package->price,
                'current_price' => $package->current_price,
                'price_including_ppn' => $this->priceIncludingPpn((int) $package->price),
                'current_price_including_ppn' => $this->priceIncludingPpn($package->current_price),
                'is_promo' => $package->is_promo && $package->promo_price !== null,
                'active_period' => $package->active_period ?: 1,
                'active_period_unit' => $package->active_period_unit ?: 'Bulan',
                'shared_device' => $package->shared_device,
            ]);

        $phone = trim((string) ($company ? $company->phone : Setting::get('company_phone')));
        $number = preg_replace('/\D/', '', $phone);
        if (str_starts_with($number, '0')) {
            $number = '62'.substr($number, 1);
        }

        return Inertia::render('Public/InternetPackages', [
            'packages' => $packages,
            'ppnPercent' => self::PPN_PERCENT,
            'provider' => [
                'name' => $company ? ($company->brand_name ?: $company->name) : Setting::get('company_name', 'Layanan Internet'),
                'phone' => $phone,
                'whatsapp' => strlen($number) >= 8 && strlen($number) <= 15 ? 'https://wa.me/'.$number : null,
            ],
        ]);
    }
}
