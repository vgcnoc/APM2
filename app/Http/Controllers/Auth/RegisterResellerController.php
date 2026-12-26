<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ResellerSettingController;
use App\Models\User;
use App\Models\Customer;
use App\Models\Reseller;
use App\Models\Area;
use App\Models\Setting;
use App\Models\AuditLog;
use App\Support\ResellerDepositPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use App\Models\Role;

class RegisterResellerController extends Controller
{
    /**
     * Tampilkan halaman pendaftaran mandiri calon Mitra Reseller & Biller.
     */
    public function create(Request $request)
    {
        // Jika sudah login, redirect reseller ke portalnya, namun izinkan admin untuk preview
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->role === 'reseller' || (method_exists($user, 'hasRole') && $user->hasRole('reseller'))) {
                return redirect()->route('client-area.dashboard');
            }
            if ($user->role === 'customer' || (method_exists($user, 'hasRole') && $user->hasRole('customer'))) {
                return redirect()->route('customer-area.dashboard');
            }
            // Admin & Super Admin diizinkan melihat / preview form
        }

        $areas = Area::orderBy('name')->get(['id', 'name']);
        $refCode = $request->query('ref', $request->query('sponsor', ''));

        $resellerEnabled = (bool) ((int) Setting::get('reseller_registration_enabled', '1'));
        $billerEnabled = (bool) ((int) Setting::get('biller_registration_enabled', '1'));
        $vouchersFeatureEnabled = (bool) ((int) Setting::get('reseller_feature_vouchers_enabled', '0'));
        $billingFeatureEnabled = (bool) ((int) Setting::get('reseller_feature_billing_enabled', '1'));
        $minDepositRegular = ResellerDepositPolicy::getResellerMinDeposit();
        $minDepositBillerRegular = ResellerDepositPolicy::getBillerRegularMinDeposit();
        $minDepositBillerReseller = ResellerDepositPolicy::getBillerResellerMinDeposit();
        $minDepositMaster = ResellerDepositPolicy::getMasterBillerMinDeposit();
        $minDepositMasterRepeat = ResellerDepositPolicy::getMasterBillerRepeatMinDeposit();
        $partnerTypes = ResellerDepositPolicy::getAllTypesConfig();
        $requireApproval = (bool) ((int) Setting::get('reseller_registration_require_approval', '1'));
        $termsText = ResellerDepositPolicy::syncTermsWithDeposits(
            Setting::get('reseller_registration_terms', null),
            $minDepositRegular,
            $minDepositMaster,
            $minDepositBillerRegular,
            $minDepositBillerReseller,
            null,
            $minDepositMasterRepeat
        );
        $companyPhone = Setting::get('company_phone', '088976397034');

        return Inertia::render('Auth/RegisterReseller', [
            'areas' => $areas,
            'defaultRefCode' => trim((string)$refCode),
            'resellerRegistrationEnabled' => $resellerEnabled,
            'billerRegistrationEnabled' => $billerEnabled,
            'featureVouchersEnabled' => $vouchersFeatureEnabled,
            'featureBillingEnabled' => $billingFeatureEnabled,
            'minDepositRegular' => $minDepositRegular,
            'minDepositMaster' => $minDepositMaster,
            'minDepositMasterRepeat' => $minDepositMasterRepeat,
            'partnerTypes' => $partnerTypes,
            'requireApproval' => $requireApproval,
            'termsText' => $termsText,
            'companyPhone' => $companyPhone,
        ]);
    }

    /**
     * Proses pendaftaran mandiri Mitra Reseller & Biller.
     */
    public function store(Request $request)
    {
        $resellerEnabled = (bool) ((int) Setting::get('reseller_registration_enabled', '1'));
        $billerEnabled = (bool) ((int) Setting::get('biller_registration_enabled', '1'));

        // Cek jika seluruh pendaftaran dinonaktifkan
        if (!$resellerEnabled && !$billerEnabled) {
            throw ValidationException::withMessages([
                'tier' => 'Pendaftaran mandiri Mitra Reseller & Biller saat ini sedang ditutup sementara oleh pihak manajemen.'
            ]);
        }

        $validated = $request->validate([
            'tier' => 'required|in:regular,master',
            'partner_type' => 'nullable|in:reseller,biller,biller_reseller,master_biller',
            'master_referral_code' => 'nullable|string|max:30',
            'name' => 'required|string|max:255',
            'store_name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:25',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
            'address' => 'required|string|max:500',
            'area_id' => 'nullable|exists:areas,id',
            'terms' => 'accepted',
        ], [
            'tier.required' => 'Pilih jenis kemitraan (Mitra Reseller atau Master Biller).',
            'name.required' => 'Nama lengkap wajib diisi.',
            'phone.required' => 'Nomor WhatsApp aktif wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan gunakan email lain atau langsung masuk ke login.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal terdiri dari 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'address.required' => 'Alamat atau lokasi usaha/konter wajib diisi.',
            'terms.accepted' => 'Anda wajib menyetujui syarat & ketentuan kemitraan untuk melanjutkan pendaftaran.',
        ]);

        // Tentukan kombinasi tier + izin fitur dari partner_type (jika dipilih) atau fallback ke setting global
        $globalVouchers = (bool) ((int) Setting::get('reseller_feature_vouchers_enabled', '0'));
        $globalBilling = (bool) ((int) Setting::get('reseller_feature_billing_enabled', '1'));
        $requestedPartnerType = $validated['partner_type'] ?? null;

        if ($requestedPartnerType === ResellerDepositPolicy::TYPE_MASTER_BILLER || $validated['tier'] === 'master') {
            $validated['tier'] = 'master';
            $resolvedPartnerType = ResellerDepositPolicy::TYPE_MASTER_BILLER;
            $canPayBills = true;
            $canSellVouchers = $globalVouchers;
        } elseif ($requestedPartnerType === ResellerDepositPolicy::TYPE_RESELLER) {
            $validated['tier'] = 'regular';
            $resolvedPartnerType = ResellerDepositPolicy::TYPE_RESELLER;
            $canPayBills = false;
            $canSellVouchers = true;
        } elseif ($requestedPartnerType === ResellerDepositPolicy::TYPE_BILLER) {
            $validated['tier'] = 'regular';
            $resolvedPartnerType = ResellerDepositPolicy::TYPE_BILLER;
            $canPayBills = true;
            $canSellVouchers = false;
        } elseif ($requestedPartnerType === ResellerDepositPolicy::TYPE_BILLER_RESELLER) {
            $validated['tier'] = 'regular';
            $resolvedPartnerType = ResellerDepositPolicy::TYPE_BILLER_RESELLER;
            $canPayBills = true;
            $canSellVouchers = true;
        } else {
            $canPayBills = $globalBilling;
            $canSellVouchers = $globalVouchers;
            $resolvedPartnerType = ResellerDepositPolicy::resolveTypeFromFlags($validated['tier'], $canPayBills, $canSellVouchers);
        }

        // Validasi tier aktif
        if ($validated['tier'] === 'regular' && !$resellerEnabled) {
            throw ValidationException::withMessages([
                'tier' => 'Pendaftaran mandiri Mitra Reseller & Loket saat ini sedang dinonaktifkan oleh Admin.'
            ]);
        }

        if ($validated['tier'] === 'master' && !$billerEnabled) {
            throw ValidationException::withMessages([
                'tier' => 'Pendaftaran mandiri ' . ResellerDepositPolicy::getLabel(ResellerDepositPolicy::TYPE_MASTER_BILLER) . ' saat ini sedang dinonaktifkan oleh Admin.'
            ]);
        }

        $requireApproval = (bool) ((int) Setting::get('reseller_registration_require_approval', '1'));

        // Cek Master Referral Code jika diisi (wajib valid & aktif agar calon binaan tidak diam-diam lepas jadi mandiri)
        $parentId = null;
        $inheritedProfileIds = [];
        $domainCompanyId = \App\Support\CompanyDomain::id($request);
        $targetCompanyId = $domainCompanyId ?? 1;
        if ($validated['tier'] === 'regular' && !empty(trim((string) ($validated['master_referral_code'] ?? '')))) {
            $cleanedCode = trim(strtoupper($validated['master_referral_code']));
            $masterReseller = Reseller::withoutGlobalScopes()
                ->with(['user', 'customer.user'])
                ->where('tier', 'master')
                ->where('referral_code', $cleanedCode)
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'pending');
                })
                ->first();

            if (!$masterReseller || ($domainCompanyId !== null && (int) $masterReseller->company_id !== $domainCompanyId)) {
                throw ValidationException::withMessages([
                    'master_referral_code' => "Kode referral Master '{$cleanedCode}' tidak ditemukan atau sudah tidak aktif. Periksa kembali kode dari sponsor Anda, atau kosongkan jika mendaftar mandiri.",
                ]);
            }

            $parentId = $masterReseller->id;
            $targetCompanyId = (int) ($masterReseller->company_id ?: 1);
            $inheritedProfileIds = $masterReseller->resolveRestrictedVoucherProfileIds();
        }

        $user = null;
        $reseller = null;

        DB::transaction(function () use ($validated, $parentId, $inheritedProfileIds, $targetCompanyId, $requireApproval, $canSellVouchers, $canPayBills, &$user, &$reseller) {
            $displayName = !empty($validated['store_name']) 
                ? "{$validated['name']} ({$validated['store_name']})" 
                : $validated['name'];

            $areaId = !empty($validated['area_id']) ? (int) $validated['area_id'] : null;
            if ($areaId && !Area::withoutGlobalScopes()->where('id', $areaId)->where('company_id', $targetCompanyId)->exists()) {
                $areaId = null;
            }

            // 1. Buat User Reseller
            $user = User::create([
                'company_id' => $targetCompanyId,
                'name' => $displayName,
                'email' => strtolower(trim($validated['email'])),
                'phone' => $validated['phone'],
                'password' => $validated['password'],
                'role' => 'reseller',
                'area_id' => $areaId,
                'address' => $validated['address'],
                'is_active' => !$requireApproval, // Jika require_approval true, user nonaktif hingga disetujui admin
            ]);

            // Assign Spatie Role jika ada
            try {
                $resellerRole = Role::firstOrCreate(['company_id' => $targetCompanyId, 'name' => 'reseller', 'guard_name' => 'web']);
                $user->assignRole($resellerRole);
            } catch (\Exception $e) {}

            // 2. Buat Dompet Saldo Reseller (Murni Mitra, Tanpa Record Pelanggan / Customer)
            $storeName = trim((string) ($validated['store_name'] ?? ''));
            $reseller = Reseller::create([
                'company_id' => $targetCompanyId,
                'customer_id' => null, // Bebas dari tabel customers agar tidak masuk siklus booking s/d aktivasi
                'user_id' => $user->id,
                'outlet_name' => $storeName !== '' ? $storeName : null,
                'balance' => 0,
                'is_active' => !$requireApproval,
                'tier' => $validated['tier'],
                'parent_id' => $parentId,
                'can_sell_vouchers' => $canSellVouchers,
                'can_pay_bills' => $canPayBills,
                'allowed_voucher_profile_ids' => $inheritedProfileIds,
                'referral_code' => $validated['tier'] === 'master' ? Reseller::generateReferralCode() : null,
                'status' => $requireApproval ? 'pending' : 'active',
            ]);

            if (!empty($inheritedProfileIds)) {
                $user->voucherProfiles()->sync($inheritedProfileIds);
            }

            if ($parentId) {
                $masterRes = Reseller::withoutGlobalScopes()->with('customer:id,user_id')->find($parentId);
                $masterUserId = (int) ($masterRes?->user_id ?: ($masterRes?->customer?->user_id ?: 0));
                if ($masterUserId > 0) {
                    \App\Services\AffiliateService::syncResellerAffiliateUpline(
                        $reseller,
                        null,
                        true,
                        $requireApproval ? 'suspended' : 'active'
                    );
                }
            }

            // 5. Catat Audit Log
            try {
                AuditLog::createLog(
                    'Register Reseller Self',
                    $reseller,
                    null,
                    $requireApproval ? 'pending' : 'active',
                    "Pendaftaran mandiri Mitra (" . strtoupper($validated['tier']) . "): {$displayName} ({$user->email})" 
                        . ($requireApproval ? " [Status: Menunggu Approve Admin]" : " [Status: Aktif]")
                        . ($parentId ? " [Downline Master ID #{$parentId}]" : "")
                );
            } catch (\Exception $e) {}
        });

        // 6. Alur respon berdasarkan kebijakan Persetujuan Admin
        $minDeposit = ResellerDepositPolicy::getMinDepositForType($resolvedPartnerType);
        $partnerLabel = ResellerDepositPolicy::getLabel($resolvedPartnerType);
        if ($requireApproval) {
            $cleanAdminPhone = preg_replace('/[^0-9]/', '', (string) Setting::get('company_phone', '088976397034'));
            if (str_starts_with($cleanAdminPhone, '0')) {
                $cleanAdminPhone = '62' . substr($cleanAdminPhone, 1);
            } elseif (str_starts_with($cleanAdminPhone, '8')) {
                $cleanAdminPhone = '62' . $cleanAdminPhone;
            }

            $displayName = !empty($validated['store_name']) 
                ? "{$validated['name']} ({$validated['store_name']})" 
                : $validated['name'];

            session()->flash('registered_mitra', [
                'name' => $validated['name'],
                'store_name' => $validated['store_name'] ?? '',
                'display_name' => $displayName,
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'tier' => $validated['tier'],
                'partner_type' => $resolvedPartnerType,
                'tier_label' => $partnerLabel,
                'min_deposit' => $minDeposit,
                'admin_phone' => $cleanAdminPhone,
            ]);

            return redirect()->route('register-reseller.success');
        }

        // Jika approval dinonaktifkan, langsung login otomatis
        Auth::login($user);
        $request->session()->regenerate();

        $formattedMinDeposit = number_format($minDeposit, 0, ',', '.');
        if ($reseller && $reseller->tier === 'master') {
            $msg = "Selamat bergabung sebagai {$partnerLabel}! Kode Referral Anda: {$reseller->referral_code}. Silakan isi saldo modal (min. Rp {$formattedMinDeposit}) untuk mulai mendistribusikan saldo dan melayani loket.";
        } else {
            $msg = "Selamat bergabung sebagai {$partnerLabel}! Silakan isi saldo modal (min. Rp {$formattedMinDeposit}) untuk mulai melayani transaksi.";
        }

        return redirect()->route('client-area.dashboard')->with('success', $msg);
    }

    /**
     * Halaman status sukses pendaftaran mandiri (menunggu approval admin)
     */
    public function success(Request $request)
    {
        $data = session('registered_mitra');

        $cleanAdminPhone = preg_replace('/[^0-9]/', '', (string) Setting::get('company_phone', '088976397034'));
        if (str_starts_with($cleanAdminPhone, '0')) {
            $cleanAdminPhone = '62' . substr($cleanAdminPhone, 1);
        } elseif (str_starts_with($cleanAdminPhone, '8')) {
            $cleanAdminPhone = '62' . $cleanAdminPhone;
        }

        return Inertia::render('Auth/RegisterResellerSuccess', [
            'registeredMitra' => $data,
            'companyPhone' => Setting::get('company_phone', '088976397034'),
            'adminWhatsapp' => $cleanAdminPhone,
            'resellerMinDeposit' => ResellerDepositPolicy::getResellerMinDeposit(),
            'billerMinDeposit' => ResellerDepositPolicy::getMasterBillerMinDeposit(),
            'partnerTypes' => ResellerDepositPolicy::getAllTypesConfig(),
        ]);
    }
}
