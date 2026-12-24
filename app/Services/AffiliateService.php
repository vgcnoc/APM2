<?php

namespace App\Services;

use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\AffiliateWithdrawal;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AffiliateService
{
    private const MONTHLY_COMMISSION_START_DATE = '2026-09-28';
    private const OPERATIONAL_FEE_START_DATE = '2026-10-01';

    /**
     * Komisi bulanan dan upline/downline (5.000, 2.000, 1.000) berlaku bagi booking baru sejak
     * 28 September 2026, SERTA pelanggan migrasi yang aktivasi mulai 1 Oktober 2026.
     */
    public static function isMonthlyCommissionEligible(Customer $customer): bool
    {
        if ($customer->isPureReseller()) {
            return false;
        }
        return self::isEligibleFrom($customer, self::MONTHLY_COMMISSION_START_DATE);
    }

    /**
     * Fee booking (Rp 35.000), survey (Rp 15.000), dan pemasangan (Rp 35.000)
     * berlaku bagi seluruh pelanggan (termasuk hasil migrasi) yang terdaftar/aktif mulai 1 Oktober 2026.
     */
    public static function isOperationalFeeEligible(Customer $customer): bool
    {
        if ($customer->isPureReseller()) {
            return false;
        }

        $refDate = $customer->activation_date ?: ($customer->registration_date ?: $customer->created_at);

        return $refDate && Carbon::parse($refDate)->startOfDay()->greaterThanOrEqualTo(
            Carbon::parse(self::OPERATIONAL_FEE_START_DATE)->startOfDay()
        );
    }

    private static function isEligibleFrom(Customer $customer, string $startDate): bool
    {
        $date = $customer->activation_date ?: ($customer->registration_date ?: $customer->created_at);
        if (!$date) {
            return false;
        }

        $dateCarbon = Carbon::parse($date)->startOfDay();
        $startCarbon = Carbon::parse($startDate)->startOfDay();

        // Pelanggan sebelum rentang program tidak berhak atas komisi
        if ($dateCarbon->lessThan($startCarbon)) {
            return false;
        }

        // Jika pelanggan migrasi lama (aktivasi sebelum 1 Oktober 2026), selalu dikecualikan.
        // Pelanggan yang aktivasi mulai 1 Oktober 2026 (termasuk hasil migrasi / impor CSV) tetap BERHAK atas komisi.
        if ($customer->is_migrated && $dateCarbon->lessThan(Carbon::parse('2026-10-01')->startOfDay())) {
            return false;
        }

        return true;
    }

    public static function canAccessPortal(?User $user): bool
    {
        if (!$user || !$user->is_active) {
            return false;
        }

        return in_array(strtolower(trim((string) $user->role)), ['sales', 'affiliate', 'admin', 'super admin', 'superadmin', 'super-admin'], true)
            || self::isResellerPartner($user)
            || self::isCustomerPartner($user)
            || self::isInternalEmployee($user)
            || $user->employee()->exists()
            || $user->hasAnyRole(['sales', 'affiliate', 'admin', 'super admin'])
            || $user->can('menu_affiliate_portal')
            || $user->can('menu_marketing_affiliates');
    }

    /**
     * Cek apakah user merupakan Pelanggan aktif yang berhak melakukan booking affiliate dari Portal Pelanggan.
     */
    public static function isCustomerPartner(?User $user): bool
    {
        if (!$user || !$user->is_active) {
            return false;
        }

        if (self::isInternalEmployee($user)) {
            return false;
        }

        if (AffiliateProfile::where('user_id', $user->id)->where('status', '!=', 'active')->exists()) {
            return false;
        }

        $hasCol = Customer::hasPortalAffiliateColumn();

        $hasActiveCustomer = Customer::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->whereNotIn(DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
            ->when($hasCol, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('portal_affiliate_enabled')->orWhere('portal_affiliate_enabled', true)))
            ->exists();

        if ($hasActiveCustomer) {
            return true;
        }

        // Jika terikat user_id tetapi semua pelanggan berstatus terminated/canceled/affiliate OFF, tolak akses
        if (Customer::withoutGlobalScopes()->where('user_id', $user->id)->exists()) {
            return false;
        }

        $role = strtolower(trim((string) $user->role));
        $isCustomerRole = in_array($role, ['customer', 'pelanggan'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['customer', 'pelanggan']));

        if (!$isCustomerRole) {
            return false;
        }

        if (!empty($user->email)) {
            return Customer::withoutGlobalScopes()
                ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $user->email))])
                ->whereNotIn(DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                ->when($hasCol, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('portal_affiliate_enabled')->orWhere('portal_affiliate_enabled', true)))
                ->exists();
        }

        return false;
    }

    /**
     * Cek apakah user merupakan mitra Reseller / Biller aktif yang berhak melakukan booking affiliate.
     */
    public static function isResellerPartner(?User $user): bool
    {
        if (!$user || !$user->is_active) {
            return false;
        }

        $reseller = \App\Models\Reseller::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->first();

        if (!$reseller) {
            $customer = \App\Models\Customer::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->first(['id']);
            if ($customer) {
                $reseller = \App\Models\Reseller::withoutGlobalScopes()
                    ->where('customer_id', $customer->id)
                    ->first();
            }
        }

        if ($reseller) {
            return (bool) ($reseller->is_active && $reseller->status !== 'pending');
        }

        $role = strtolower(trim((string) $user->role));

        return in_array($role, ['reseller', 'biller'], true)
            || $user->hasAnyRole(['reseller', 'biller']);
    }

    /**
     * Cek apakah user termasuk akun mitra luar yang tunduk pada aturan booking Portal Afiliasi.
     */
    public static function isAffiliateAccount(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $userRole = strtolower(trim((string) $user->role));
        $internalStaffRoles = [
            'admin', 'super admin', 'superadmin', 'super-admin',
            'cs', 'admin cs', 'admin/cs', 'admin / cs', 'manager', 'noc', 'kepala teknisi', 'teknisi', 'teknisi-2', 'maintenance', 'dispatcher', 'finance', 'hrd', 'collector', 'kolektor', 'kolektor & sales',
        ];
        $isInternalStaff = in_array($userRole, $internalStaffRoles, true)
            || (method_exists($user, 'hasRole') && $user->hasRole('admin'));

        if ($isInternalStaff) {
            return false;
        }

        return in_array($userRole, ['affiliate', 'reseller', 'biller'], true)
            || $user->hasAnyRole(['affiliate', 'reseller', 'biller'])
            || self::isResellerPartner($user)
            || self::isCustomerPartner($user);
    }

    /**
     * Sinkronkan status AffiliateProfile & cache RBAC berdasarkan flag portal_affiliate_enabled pelanggan.
     */
    public static function syncCustomerPortalAffiliate(Customer $customer): void
    {
        if (!$customer->user_id) {
            return;
        }

        $user = User::find($customer->user_id);
        if (!$user) {
            return;
        }

        $roleLower = strtolower(trim((string) $user->role));
        if (
            self::isInternalEmployee($user)
            || self::isResellerPartner($user)
            || in_array($roleLower, ['sales', 'affiliate'], true)
        ) {
            return;
        }

        $hasCol = Customer::hasPortalAffiliateColumn();
        if ($hasCol) {
            $enabled = Customer::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->whereNotIn(DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                ->where(fn ($q) => $q->whereNull('portal_affiliate_enabled')->orWhere('portal_affiliate_enabled', true))
                ->exists();
        } else {
            $enabled = $customer->isPortalAffiliateEnabled();
        }

        $profile = AffiliateProfile::where('user_id', $user->id)->first();
        if ($enabled) {
            $autoUplineId = self::resolveAutoUplineUserId($user);
            if ($profile) {
                $updates = [];
                if (($profile->status ?? 'active') !== 'active') {
                    $updates['status'] = 'active';
                }
                if (!$profile->upline_id && $autoUplineId && !self::wouldCreateUplineCycle($user->id, $autoUplineId)) {
                    $updates['upline_id'] = $autoUplineId;
                }
                if (!empty($updates)) {
                    $profile->update($updates);
                }
            }
        } elseif ($profile && ($profile->status ?? 'active') !== 'suspended') {
            $profile->update(['status' => 'suspended']);
        }

        try {
            \Illuminate\Support\Facades\Cache::increment('inertia_rbac_ver');
        } catch (\Throwable $e) {
        }
    }

    /**
     * Sinkronkan upline affiliate milik Reseller/Biller mengikuti Master Biller sponsornya (parent_id).
     */
    public static function syncResellerAffiliateUpline(
        \App\Models\Reseller $reseller,
        ?int $previousMasterUserId = null,
        bool $createIfMissing = false,
        ?string $defaultStatus = null
    ): ?AffiliateProfile {
        $reseller->loadMissing(['user', 'customer.user', 'master.user', 'master.customer']);
        $user = $reseller->user ?: $reseller->customer?->user;
        if (!$user) {
            return null;
        }

        $newMasterUserId = null;
        if (!empty($reseller->parent_id)) {
            $master = $reseller->master ?: \App\Models\Reseller::withoutGlobalScopes()->with(['user', 'customer'])->find($reseller->parent_id);
            $candidate = (int) ($master?->user_id ?: ($master?->customer?->user_id ?: 0));
            if ($candidate > 0 && !self::wouldCreateUplineCycle($user->id, $candidate) && User::whereKey($candidate)->exists()) {
                $newMasterUserId = $candidate;
            }
        }

        $profile = AffiliateProfile::where('user_id', $user->id)->first();
        if (!$profile) {
            if (!$createIfMissing) {
                return null;
            }
            $profile = self::ensureAffiliateProfile($user, $newMasterUserId);
            if ($defaultStatus && in_array($defaultStatus, ['active', 'suspended'], true) && $profile->status !== $defaultStatus) {
                $profile->update(['status' => $defaultStatus]);
            }
            return $profile;
        }

        $updates = [];
        if ($newMasterUserId) {
            if (!$profile->upline_id || ($previousMasterUserId && (int) $profile->upline_id === $previousMasterUserId)) {
                $updates['upline_id'] = $newMasterUserId;
            }
        } elseif ($previousMasterUserId && (int) $profile->upline_id === $previousMasterUserId) {
            $updates['upline_id'] = self::resolveAutoUplineUserId($user);
        }

        if ($defaultStatus && in_array($defaultStatus, ['active', 'suspended'], true) && $profile->status !== $defaultStatus) {
            $updates['status'] = $defaultStatus;
        }

        if (!empty($updates)) {
            $profile->update($updates);
        }

        return $profile;
    }

    public static function usesAffiliatePortal(Request $request): bool
    {
        $user = $request->user();
        if (!$user) {
            return false;
        }
        $portal = $request->session()->get('login_portal');
        if ($portal === 'affiliate') {
            return true;
        }
        $role = strtolower(trim((string) $user->role));
        if ($role === 'affiliate') {
            return true;
        }
        // Karyawan dengan role 'sales' yang login melalui portal staf tetap dapat mengakses panel staf
        if ($role === 'sales' && $portal !== 'staff') {
            return true;
        }
        return false;
    }

    /**
     * Ambil pengaturan komisi sales & afiliasi bertingkat.
     */
    public static function getSettings(?int $companyId = null): array
    {
        return [
            'affiliate_commission_booking' => (float) Setting::forCompany($companyId, 'affiliate_commission_booking', 35000),
            'affiliate_commission_monthly' => (float) Setting::forCompany($companyId, 'affiliate_commission_monthly', 5000),
            'affiliate_commission_upline_1' => (float) Setting::forCompany($companyId, 'affiliate_commission_upline_1', 2000),
            'affiliate_commission_upline_2' => (float) Setting::forCompany($companyId, 'affiliate_commission_upline_2', 1000),
            'affiliate_min_withdraw' => (float) Setting::forCompany($companyId, 'affiliate_min_withdraw', 50000),
            'affiliate_auto_approve' => Setting::forCompany($companyId, 'affiliate_auto_approve', '1') === '1',
            'affiliate_contract_min_months' => (int) Setting::forCompany($companyId, 'affiliate_contract_min_months', 4),
            'affiliate_payout_day' => (int) Setting::forCompany($companyId, 'affiliate_payout_day', 15),
            'invoice_issue_date' => (int) Setting::forCompany($companyId, 'invoice_issue_date', 1),
            'isolate_day' => (int) Setting::forCompany($companyId, 'isolate_day', 12),
            'billing_cycle' => Setting::forCompany($companyId, 'billing_cycle', 'calendar'),
            'billing_type' => Setting::forCompany($companyId, 'billing_type', 'pascabayar'),
        ];
    }

    /**
     * Simpan pengaturan komisi sales & afiliasi per perusahaan.
     */
    public static function saveSettings(array $data, ?int $companyId = null): void
    {
        $numericKeys = [
            'affiliate_commission_booking',
            'affiliate_commission_monthly',
            'affiliate_commission_upline_1',
            'affiliate_commission_upline_2',
            'affiliate_min_withdraw',
            'affiliate_contract_min_months',
            'affiliate_payout_day',
        ];
        foreach ($numericKeys as $key) {
            if (isset($data[$key])) {
                Setting::setForCompany($companyId, $key, (string) $data[$key]);
            }
        }
        if (isset($data['affiliate_auto_approve'])) {
            Setting::setForCompany($companyId, 'affiliate_auto_approve', !empty($data['affiliate_auto_approve']) ? '1' : '0');
        }
        Setting::clearCache();
    }

    /**
     * Dapatkan tanggal jatuh tempo insentif komisi affiliate bulanan/upline karyawan.
     */
    public static function getEmployeeAffiliateIncentiveDate(): Carbon
    {
        return now();
    }

    /**
     * Generate Kode Referral Unik.
     */
    public static function generateReferralCode(?string $name = null): string
    {
        $prefix = 'AFF';
        if ($name) {
            $cleaned = strtoupper(preg_replace('/[^A-Za-z]/', '', $name));
            if (strlen($cleaned) >= 3) {
                $prefix = substr($cleaned, 0, 4);
            }
        }

        do {
            $code = $prefix . '-' . strtoupper(Str::random(5));
        } while (AffiliateProfile::where('referral_code', $code)->exists());

        return $code;
    }

    /**
     * Cek apakah menetapkan candidateUplineId sebagai upline dari targetUserId akan memicu siklus memutar (cycle).
     */
    public static function wouldCreateUplineCycle(int $targetUserId, int $candidateUplineId): bool
    {
        if ($targetUserId <= 0 || $candidateUplineId <= 0 || $targetUserId === $candidateUplineId) {
            return true;
        }

        $visited = [$targetUserId => true];
        $currentId = $candidateUplineId;
        for ($hop = 0; $hop < 15; $hop++) {
            if (isset($visited[$currentId])) {
                return true;
            }
            $visited[$currentId] = true;
            $nextId = AffiliateProfile::where('user_id', $currentId)->value('upline_id');
            if (!$nextId) {
                return false;
            }
            $currentId = (int) $nextId;
        }

        return true;
    }

    /**
     * Resolusi upline otomatis bagi user:
     * 1) Jika Reseller/Biller berada di bawah Master Biller (resellers.parent_id) -> Master Biller menjadi upline.
     * 2) Jika Pelanggan aktif di Portal Pelanggan -> Sales/Affiliate perekrut (customers.sales_id / referral_code) menjadi upline.
     */
    public static function resolveAutoUplineUserId(User $user): ?int
    {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('resellers')) {
                $resellerQuery = \App\Models\Reseller::withoutGlobalScopes()
                    ->where('user_id', $user->id);

                if (\Illuminate\Support\Facades\Schema::hasTable('customers')) {
                    $custIds = Customer::withoutGlobalScopes()->where('user_id', $user->id)->pluck('id');
                    if ($custIds->isNotEmpty()) {
                        $resellerQuery->orWhereIn('customer_id', $custIds->all());
                    }
                }

                $reseller = $resellerQuery->orderByRaw('CASE WHEN parent_id IS NOT NULL THEN 0 ELSE 1 END, id ASC')->first();
                if ($reseller && !empty($reseller->parent_id)) {
                    $master = \App\Models\Reseller::withoutGlobalScopes()
                        ->with('customer:id,user_id')
                        ->find($reseller->parent_id);
                    $masterUserId = (int) ($master?->user_id ?: ($master?->customer?->user_id ?: 0));
                    if (
                        $masterUserId > 0
                        && !self::wouldCreateUplineCycle($user->id, $masterUserId)
                        && User::whereKey($masterUserId)->exists()
                    ) {
                        return $masterUserId;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        if (self::isInternalEmployee($user)) {
            return null;
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('customers')) {
                $customerRows = Customer::withoutGlobalScopes()
                    ->where('user_id', $user->id)
                    ->whereNotIn(DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                    ->orderByRaw('CASE WHEN sales_id IS NOT NULL THEN 0 ELSE 1 END, id ASC')
                    ->get(['id', 'sales_id', 'referral_code']);

                foreach ($customerRows as $cust) {
                    if (!empty($cust->sales_id)) {
                        $salesId = (int) $cust->sales_id;
                        if (
                            $salesId > 0
                            && !self::wouldCreateUplineCycle($user->id, $salesId)
                            && User::whereKey($salesId)->exists()
                        ) {
                            return $salesId;
                        }
                    }

                    $refCode = strtoupper(trim((string) ($cust->referral_code ?? '')));
                    if ($refCode !== '') {
                        $refUserId = (int) AffiliateProfile::whereRaw('UPPER(TRIM(referral_code)) = ?', [$refCode])->value('user_id');
                        if (
                            $refUserId > 0
                            && !self::wouldCreateUplineCycle($user->id, $refUserId)
                            && User::whereKey($refUserId)->exists()
                        ) {
                            return $refUserId;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    /**
     * Buat atau pastikan profil afiliasi untuk seorang user.
     */
    public static function ensureAffiliateProfile(User $user, ?int $uplineId = null, array $bankDetails = []): AffiliateProfile
    {
        $profile = AffiliateProfile::where('user_id', $user->id)->first();
        if ($profile) {
            if ($uplineId && !$profile->upline_id && !self::wouldCreateUplineCycle($user->id, (int) $uplineId)) {
                $profile->update(['upline_id' => (int) $uplineId]);
            }
            return $profile;
        }

        $resolvedUplineId = $uplineId ?: self::resolveAutoUplineUserId($user);
        if ($resolvedUplineId && self::wouldCreateUplineCycle($user->id, (int) $resolvedUplineId)) {
            $resolvedUplineId = null;
        }

        return AffiliateProfile::create([
            'user_id' => $user->id,
            'referral_code' => self::generateReferralCode($user->name),
            'upline_id' => $resolvedUplineId ?: null,
            'whatsapp' => $bankDetails['whatsapp'] ?? $user->phone,
            'address' => $bankDetails['address'] ?? null,
            'bank_name' => $bankDetails['bank_name'] ?? null,
            'bank_account_number' => $bankDetails['bank_account_number'] ?? null,
            'bank_account_holder' => $bankDetails['bank_account_holder'] ?? $user->name,
            'balance' => 0,
            'total_earned' => 0,
            'total_withdrawn' => 0,
            'status' => 'active',
        ]);
    }

    /**
     * Cek apakah user adalah Karyawan Internal (Internal Employee).
     * Jika ya, komisi masuk ke Insentif Slip Gaji (Payroll), bukan ke dompet afiliasi.
     */
    public static function isInternalEmployee(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $role = strtolower(trim((string) $user->role));
        // Role khusus pihak luar (Mitra Afiliasi, Reseller, Biller, Pelanggan, Mitra)
        if (in_array($role, ['affiliate', 'reseller', 'biller', 'customer', 'pelanggan', 'mitra', 'affiliator'], true) || $user->hasAnyRole(['affiliate', 'reseller', 'biller', 'customer', 'pelanggan', 'mitra', 'affiliator'])) {
            return false;
        }

        // Terdaftar di master employee (tabel employees) - bebas global scope agar lintas portal tetap akurat
        if (
            (!empty($user->email) && \App\Models\Employee::withoutGlobalScopes()->where('email', $user->email)->exists())
            || (method_exists($user, 'employee') && $user->employee()->withoutGlobalScopes()->exists())
        ) {
            return true;
        }

        // Memiliki gaji pokok / riwayat payroll
        if ((float) $user->base_salary > 0 || $user->payrolls()->exists()) {
            return true;
        }

        // Role sales: hanya dianggap internal jika memiliki gaji pokok atau terdaftar di employee (sudah dicek di atas)
        if ($role === 'sales' || $user->hasRole('sales')) {
            return false;
        }

        // Role internal operasional / kantor (termasuk seluruh divisi karyawan Pusat & Mitra)
        $internalRoles = [
            'admin', 'super admin', 'superadmin', 'super-admin', 'owner mitra',
            'teknisi', 'teknisi-2', 'teknisi tim serbu', 'tim serbu',
            'noc', 'cs', 'admin cs', 'admin/cs', 'admin / cs',
            'dispatcher', 'auditor', 'aktivator', 'staff', 'karyawan', 'operator',
            'maintenance', 'kepala teknisi', 'manager', 'management',
            'finance', 'keuangan', 'hrd', 'hrd & finance',
            'collector', 'kolektor', 'kolektor & sales',
        ];
        if (in_array($role, $internalRoles, true) || $user->hasAnyRole($internalRoles)) {
            return true;
        }

        return false;
    }

    /**
     * Tentukan company_id yang akurat milik sponsor (Reseller/Biller/Master Biller, Pelanggan, atau Karyawan/Affiliate).
     */
    public static function resolveSponsorCompanyId(User $sponsor): int
    {
        $reseller = \App\Models\Reseller::withoutGlobalScopes()
            ->where('user_id', $sponsor->id)
            ->first(['id', 'company_id', 'customer_id']);

        if ($reseller && !empty($reseller->company_id)) {
            return (int) $reseller->company_id;
        }

        $customer = \App\Models\Customer::withoutGlobalScopes()
            ->where('user_id', $sponsor->id)
            ->first(['id', 'company_id']);

        if (!$customer && $reseller && $reseller->customer_id) {
            $customer = \App\Models\Customer::withoutGlobalScopes()
                ->find($reseller->customer_id, ['id', 'company_id']);
        }

        if ($customer && !empty($customer->company_id)) {
            return (int) $customer->company_id;
        }

        if (method_exists($sponsor, 'isSuperAdmin') && $sponsor->isSuperAdmin()) {
            $switched = session('active_company_id');
            if ($switched && $switched !== 'all' && is_numeric($switched)) {
                return (int) $switched;
            }
        }

        return (int) ($sponsor->company_id ?: 1);
    }

    /**
     * Ringkasan cepat tim Downline Affiliate (Level 1 & Level 2) untuk kartu ringkasan di Portal Reseller/Biller & Portal Pelanggan.
     */
    public static function getQuickDownlinesSummary(User $sponsor, ?int $companyId = null): array
    {
        $resolvedCompanyId = $companyId ?: self::resolveSponsorCompanyId($sponsor);
        $settings = self::getSettings($resolvedCompanyId);
        $upline1Rate = (float) ($settings['affiliate_commission_upline_1'] ?? 2000);
        $upline2Rate = (float) ($settings['affiliate_commission_upline_2'] ?? 1000);

        $l1Profiles = AffiliateProfile::where('upline_id', $sponsor->id)
            ->where('user_id', '!=', $sponsor->id)
            ->whereHas('user')
            ->with('user:id,name,email,phone,is_active')
            ->withCount([
                'eligibleCustomers as active_customers_count',
            ])
            ->latest('id')
            ->get();

        $l1UserIds = $l1Profiles->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
        $l2Count = 0;
        if (!empty($l1UserIds)) {
            $l2Count = AffiliateProfile::whereIn('upline_id', $l1UserIds)
                ->where('user_id', '!=', $sponsor->id)
                ->whereNotIn('user_id', $l1UserIds)
                ->whereHas('user')
                ->count();
        }

        $recentDownlines = $l1Profiles->take(5)->map(function (AffiliateProfile $dl) {
            return [
                'id' => $dl->id,
                'user_id' => $dl->user_id,
                'name' => $dl->user?->name ?? 'Mitra Affiliate',
                'email' => $dl->user?->email ?? '-',
                'whatsapp' => $dl->whatsapp ?: ($dl->user?->phone ?: '-'),
                'referral_code' => $dl->referral_code,
                'active_customers' => (int) ($dl->active_customers_count ?? 0),
                'status' => $dl->status ?? 'active',
                'joined_at' => $dl->created_at ? $dl->created_at->translatedFormat('d M Y') : '-',
            ];
        })->values()->all();

        return [
            'downlines_l1_count' => $l1Profiles->count(),
            'downlines_l2_count' => $l2Count,
            'total_downlines' => $l1Profiles->count() + $l2Count,
            'upline_1_rate' => $upline1Rate,
            'upline_2_rate' => $upline2Rate,
            'recent_downlines' => $recentDownlines,
        ];
    }

    /**
     * Daftarkan akun Downline Affiliate baru secara mandiri (langsung aktif) di bawah sponsor yang sedang login
     * (mendukung Reseller, Biller, Reseller+Biller, Master Biller, Portal Pelanggan, Karyawan, maupun Mitra Affiliate).
     */
    public static function registerDownlineForSponsor(User $sponsor, array $validated): array
    {
        $sponsorProfile = self::ensureAffiliateProfile($sponsor);
        if (($sponsorProfile->status ?? 'active') !== 'active') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'name' => 'Profil affiliate Anda sedang ditangguhkan sehingga belum dapat mendaftarkan downline baru.',
            ]);
        }

        $targetCompanyId = self::resolveSponsorCompanyId($sponsor);
        $sponsorCustomer = \App\Models\Customer::withoutGlobalScopes()
            ->where('user_id', $sponsor->id)
            ->first(['id', 'area_id']);

        $candidateAreaId = !empty($validated['area_id'])
            ? (int) $validated['area_id']
            : (int) ($sponsor->area_id ?: ($sponsorCustomer?->area_id ?: 0));

        $resolvedAreaId = null;
        if ($candidateAreaId > 0) {
            $areaExists = \App\Models\Area::withoutGlobalScopes()
                ->where('id', $candidateAreaId)
                ->where(function ($q) use ($targetCompanyId) {
                    $q->where('company_id', $targetCompanyId);
                    if ($targetCompanyId === 1) {
                        $q->orWhereNull('company_id');
                    }
                })
                ->exists();
            if ($areaExists) {
                $resolvedAreaId = $candidateAreaId;
            }
        }

        $cleanName = trim((string) $validated['name']);
        $cleanEmail = strtolower(trim((string) $validated['email']));
        $cleanPhone = User::sanitizePhone($validated['phone'] ?? null, 20) ?: trim((string) $validated['phone']);
        $cleanAddress = !empty($validated['address']) ? trim((string) $validated['address']) : null;
        $bankName = !empty($validated['bank_name']) ? trim((string) $validated['bank_name']) : null;
        $bankNumber = ($bankName && !empty($validated['bank_account_number'])) ? trim((string) $validated['bank_account_number']) : null;
        $bankHolder = $bankName
            ? (!empty($validated['bank_account_holder']) ? trim((string) $validated['bank_account_holder']) : $cleanName)
            : null;

        $downlineUser = null;
        $downlineProfile = null;

        DB::transaction(function () use (
            $sponsor,
            $sponsorProfile,
            $targetCompanyId,
            $resolvedAreaId,
            $cleanName,
            $cleanEmail,
            $cleanPhone,
            $cleanAddress,
            $bankName,
            $bankNumber,
            $bankHolder,
            $validated,
            &$downlineUser,
            &$downlineProfile
        ) {
            $lockedSponsorProfile = AffiliateProfile::where('id', $sponsorProfile->id)->lockForUpdate()->first();
            if (!$lockedSponsorProfile || ($lockedSponsorProfile->status ?? 'active') !== 'active') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'name' => 'Profil affiliate sponsor tidak aktif.',
                ]);
            }

            $downlineUser = User::create([
                'company_id' => $targetCompanyId,
                'name' => $cleanName,
                'email' => $cleanEmail,
                'phone' => $cleanPhone,
                'password' => $validated['password'],
                'role' => 'affiliate',
                'area_id' => $resolvedAreaId,
                'address' => $cleanAddress,
                'bank_name' => $bankName,
                'bank_account_number' => $bankNumber,
                'bank_account_holder' => $bankHolder,
                'is_active' => true,
            ]);

            try {
                $role = \App\Models\Role::firstOrCreate([
                    'company_id' => $targetCompanyId,
                    'name' => 'affiliate',
                    'guard_name' => 'web',
                ]);
                $downlineUser->assignRole($role);
            } catch (\Throwable $e) {}

            $downlineProfile = self::ensureAffiliateProfile($downlineUser, $sponsor->id, [
                'whatsapp' => $cleanPhone,
                'address' => $cleanAddress,
                'bank_name' => $bankName,
                'bank_account_number' => $bankNumber,
                'bank_account_holder' => $bankHolder,
            ]);

            try {
                \App\Models\AuditLog::createLog(
                    'Register Affiliate Downline',
                    $downlineProfile,
                    null,
                    'active',
                    "Sponsor {$sponsor->name} ({$lockedSponsorProfile->referral_code}) mendaftarkan Downline Affiliate mandiri: {$downlineUser->name} ({$downlineUser->email} / {$downlineProfile->referral_code}) [Langsung Aktif]"
                );
            } catch (\Throwable $e) {}
        });

        $settings = self::getSettings($targetCompanyId);

        return [
            'id' => $downlineProfile->id,
            'user_id' => $downlineUser->id,
            'name' => $downlineUser->name,
            'email' => $downlineUser->email,
            'plain_password' => $validated['password'],
            'phone' => $downlineUser->phone,
            'referral_code' => $downlineProfile->referral_code,
            'sponsor_name' => $sponsor->name,
            'sponsor_code' => $sponsorProfile->referral_code,
            'bank_summary' => ($bankName && $bankNumber) ? "{$bankName} • {$bankNumber} a.n. {$bankHolder}" : null,
            'booking_commission_rate' => (float) ($settings['affiliate_commission_booking'] ?? 35000),
            'monthly_commission_rate' => (float) ($settings['affiliate_commission_monthly'] ?? 5000),
            'upline_1_rate' => (float) ($settings['affiliate_commission_upline_1'] ?? 2000),
            'upline_2_rate' => (float) ($settings['affiliate_commission_upline_2'] ?? 1000),
            'login_url' => \App\Support\CompanyDomain::urlForCompany($targetCompanyId ? (int) $targetCompanyId : null, '/login?portal=affiliate'),
            'register_affiliate_url' => \App\Support\CompanyDomain::urlForCompany($targetCompanyId ? (int) $targetCompanyId : null, '/register-affiliate?ref=' . urlencode((string) $downlineProfile->referral_code)),
        ];
    }

    /**
     * Catat Komisi Booking (Sekali Bayar) saat pelanggan baru booking/registrasi/aktif.
     * Khusus karyawan: Masuk ke Insentif Payroll (Status Pending).
     * Mitra Luar: Masuk ke Saldo Dompet Afiliasi (Balance bertambah).
     */
    public static function recordBookingCommission(Customer $customer, ?float $overrideAmount = null, string $employeePayoutMode = 'payroll'): ?AffiliateCommission
    {
        if ((\App\Models\Customer::$isMigrating && \App\Models\Customer::$migrationBypassCommission) || !self::isOperationalFeeEligible($customer)) {
            return null;
        }

        // Aturan: Hanya boleh dibentuk SETELAH AKTIVASI
        if ($customer->status !== 'active') {
            return null;
        }

        if (!$customer->sales_id) {
            return null;
        }

        $user = User::find($customer->sales_id);
        if (!$user) {
            return null;
        }

        $isEmployee = self::isInternalEmployee($user);

        // Cek apakah komisi booking sudah pernah dicatat di tabel AffiliateCommission
        $alreadyRecorded = AffiliateCommission::where('affiliate_id', $customer->sales_id)
            ->where('customer_id', $customer->id)
            ->where('type', 'booking')
            ->exists();

        if ($alreadyRecorded) {
            return null;
        }

        if ($overrideAmount !== null) {
            $amount = (float) $overrideAmount;
        } else {
            $settings = self::getSettings($customer->company_id ?: ($user->company_id ?: null));
            $amount = (float) $settings['affiliate_commission_booking'];

            // Jika karyawan memiliki custom fee booking di user atau MasterFee
            if ($isEmployee) {
                if ($user->booking_fee > 0) {
                    $amount = (float) $user->booking_fee;
                } else {
                    $masterBooking = \App\Models\MasterFee::getFeeNominal('Fee Booking', 0);
                    if ($masterBooking > 0) {
                        $amount = (float) $masterBooking;
                    }
                }
            }
        }

        if ($amount <= 0) {
            return null;
        }

        $affiliate = self::ensureAffiliateProfile($user);
        $isImmediateEmployee = $isEmployee && $employeePayoutMode === 'immediate';

        return DB::transaction(function () use ($affiliate, $user, $customer, $amount, $isEmployee, $isImmediateEmployee) {
            $codeLabel = ($customer->customer_code && !preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/i', $customer->customer_code))
                ? " ({$customer->customer_code})"
                : '';

            if ($isEmployee) {
                // ── KARYAWAN: Masuk ke Antrian Payroll ('pending') atau Antrian Siap Cair Finance ('ready_to_disburse') ──
                $alreadyInIncentive = \App\Models\Incentive::where('reference_id', 'booking_cust_' . $customer->id)->exists();
                if (!$alreadyInIncentive) {
                    $incData = [
                        'user_id' => $user->id,
                        'amount' => $amount,
                        'type' => 'auto',
                        'description' => "Fee Booking Pelanggan: {$customer->name}{$codeLabel}",
                        'reference_id' => 'booking_cust_' . $customer->id,
                        'incentive_date' => now(),
                        'status' => $isImmediateEmployee ? 'ready_to_disburse' : 'pending',
                    ];
                    if (\Illuminate\Support\Facades\Schema::hasColumn('incentives', 'payout_mode')) {
                        $incData['payout_mode'] = $isImmediateEmployee ? 'immediate' : 'payroll';
                    }
                    \App\Models\Incentive::create($incData);
                }

                // Catat di AffiliateCommission untuk riwayat audit log & perhitungan total komisi (dompet saldo aktif tidak ditambah)
                $commission = AffiliateCommission::create([
                    'affiliate_id' => $user->id,
                    'customer_id' => $customer->id,
                    'source_user_id' => $user->id,
                    'type' => 'booking',
                    'tier_level' => 0,
                    'amount' => $amount,
                    'description' => "Fee Booking Pelanggan: {$customer->name}{$codeLabel} " . ($isImmediateEmployee ? '[Siap Cair - Validasi Finance]' : '[Masuk Insentif Payroll]'),
                    'status' => 'payroll',
                    'paid_at' => null,
                ]);

                $affiliate->increment('total_earned', $amount);

                return $commission;
            } else {
                // ── MITRA LUAR: Masuk ke Dompet Afiliasi (Balance bertambah) ──
                $commission = AffiliateCommission::create([
                    'affiliate_id' => $customer->sales_id,
                    'customer_id' => $customer->id,
                    'source_user_id' => $customer->sales_id,
                    'type' => 'booking',
                    'tier_level' => 0,
                    'amount' => $amount,
                    'description' => "Komisi Booking Pelanggan Baru: {$customer->name}{$codeLabel}",
                    'status' => 'approved',
                    'paid_at' => now(),
                ]);

                $affiliate->increment('balance', $amount);
                $affiliate->increment('total_earned', $amount);

                return $commission;
            }
        });
    }

    /**
     * Otomatis Potong (Clawback) Fee Booking, Fee Survey, dan Komisi Pasif jika pelanggan berhenti di bawah batas minimal kontrak (default: 4 bulan).
     * Khusus karyawan: Otomatis masuk ke Deductions (Potongan Slip Gaji Payroll).
     * Mitra Luar: Otomatis dipotong dari Saldo Dompet Afiliasi.
     */
    public static function handleEarlyTerminationPenalty(Customer $customer, ?string $cancelDate = null): ?array
    {
        $hasBookingOrSurveyComm = AffiliateCommission::where('customer_id', $customer->id)
            ->whereIn('type', ['booking', 'survey', 'monthly_direct'])
            ->exists();

        // Pelanggan yang belum pernah aktif (tidak memiliki activation_date) dan belum pernah dibentuk komisinya tidak dikenakan pinalti
        if (!$customer->activation_date && !$hasBookingOrSurveyComm) {
            return null;
        }

        if (!self::isOperationalFeeEligible($customer) && !$hasBookingOrSurveyComm) {
            return null;
        }
        // 1. Hitung masa aktif pelanggan
        $startDate = $customer->activation_date 
            ? \Carbon\Carbon::parse($customer->activation_date) 
            : ($customer->registration_date ? \Carbon\Carbon::parse($customer->registration_date) : ($customer->created_at ? \Carbon\Carbon::parse($customer->created_at) : null));

        if (!$startDate) {
            return null;
        }

        $endDate = $cancelDate ? \Carbon\Carbon::parse($cancelDate) : now();

        $diffInDays = (int) $startDate->diffInDays($endDate);
        $diffInMonths = (int) $startDate->diffInMonths($endDate);

        $settings = self::getSettings($customer->company_id ?: null);
        $minContractMonths = (int) ($settings['affiliate_contract_min_months'] ?? 4);

        // Jika masa aktif >= batas bulan kontrak, maka bebas pinalti
        if ($diffInMonths >= $minContractMonths) {
            return null;
        }

        $remainingDays = $diffInDays % 30;
        $durationStr = $diffInMonths > 0 
            ? "{$diffInMonths} bulan {$remainingDays} hari" 
            : "{$diffInDays} hari";

        $codeLabel = ($customer->customer_code && !preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/i', $customer->customer_code))
            ? " ({$customer->customer_code})"
            : '';

        $bookingPenalty = null;
        $surveyPenalty = null;
        $monthlyPenalty = null;

        DB::transaction(function () use (
            $customer, $settings, $minContractMonths, $durationStr, $codeLabel,
            &$bookingPenalty, &$surveyPenalty, &$monthlyPenalty
        ) {
            // ── A. POTONGAN FEE BOOKING (SALES / PEMBUAT BOOKING) ──
            if ($customer->sales_id) {
                $user = User::find($customer->sales_id);
                if ($user) {
                    $isEmployee = self::isInternalEmployee($user);

                    $alreadyClawedBack = AffiliateCommission::where('affiliate_id', $customer->sales_id)
                        ->where('customer_id', $customer->id)
                        ->where('type', 'clawback_booking')
                        ->exists();

                    $alreadyDeducted = $isEmployee
                        ? \App\Models\Deduction::where('reference_id', 'clawback_booking_cust_' . $customer->id)->exists()
                        : false;

                    if (!$alreadyClawedBack && !$alreadyDeducted) {
                        $affiliate = self::ensureAffiliateProfile($user);

                        $bookingComm = AffiliateCommission::where('affiliate_id', $customer->sales_id)
                            ->where('customer_id', $customer->id)
                            ->where('type', 'booking')
                            ->first();

                        $penaltyAmount = $bookingComm ? (float) $bookingComm->amount : (float) $settings['affiliate_commission_booking'];

                        if ($isEmployee && (!$bookingComm || $penaltyAmount <= 0)) {
                            if ($user->booking_fee > 0) {
                                $penaltyAmount = (float) $user->booking_fee;
                            } else {
                                $masterBooking = \App\Models\MasterFee::getFeeNominal('Fee Booking', 0);
                                if ($masterBooking > 0) {
                                    $penaltyAmount = (float) $masterBooking;
                                }
                            }
                        }

                        if ($penaltyAmount > 0) {
                            if ($isEmployee) {
                                \App\Models\Deduction::create([
                                    'user_id' => $user->id,
                                    'amount' => $penaltyAmount,
                                    'type' => 'auto',
                                    'description' => "Pinalti Stop Dini < {$minContractMonths} Bln: Pemotongan Fee Booking {$customer->name}{$codeLabel} - Masa aktif: {$durationStr}",
                                    'reference_id' => 'clawback_booking_cust_' . $customer->id,
                                    'deduction_date' => now(),
                                    'status' => 'pending',
                                ]);

                                $commission = AffiliateCommission::create([
                                    'affiliate_id' => $user->id,
                                    'customer_id' => $customer->id,
                                    'source_user_id' => $user->id,
                                    'type' => 'clawback_booking',
                                    'tier_level' => 0,
                                    'amount' => -$penaltyAmount,
                                    'description' => "Pinalti Stop Dini < {$minContractMonths} Bln: Pemotongan Fee Booking [Dipotong dari Slip Gaji Payroll] {$customer->name}{$codeLabel} - Masa aktif: {$durationStr}",
                                    'status' => 'payroll',
                                    'paid_at' => null,
                                ]);

                                $bookingPenalty = [
                                    'target' => 'payroll',
                                    'amount' => $penaltyAmount,
                                    'name' => $user->name,
                                    'is_employee' => true,
                                    'commission' => $commission,
                                ];
                            } else {
                                $commission = AffiliateCommission::create([
                                    'affiliate_id' => $affiliate->user_id,
                                    'customer_id' => $customer->id,
                                    'source_user_id' => $affiliate->user_id,
                                    'type' => 'clawback_booking',
                                    'tier_level' => 0,
                                    'amount' => -$penaltyAmount,
                                    'description' => "Pinalti Otomatis: Pemotongan Fee Booking pelanggan {$customer->name} ({$customer->customer_code}) berhenti sebelum {$minContractMonths} bulan (Masa aktif: {$durationStr})",
                                    'status' => 'approved',
                                    'paid_at' => now(),
                                ]);

                                $affiliate->decrement('balance', $penaltyAmount);
                                $affiliate->decrement('total_earned', $penaltyAmount);

                                $bookingPenalty = [
                                    'target' => 'wallet',
                                    'amount' => $penaltyAmount,
                                    'name' => $affiliate->user?->name ?? 'Sales',
                                    'is_employee' => false,
                                    'commission' => $commission,
                                ];
                            }
                        }
                    }
                }
            }

            // ── B. POTONGAN FEE SURVEY (TEKNISI / SURVEYOR) ──
            $survey = $customer->surveys()->whereNotNull('surveyor_id')->latest()->first();
            $surveyorId = $survey?->surveyor_id;
            if (!$surveyorId) {
                $surveySchedule = $customer->technicianSchedules()
                    ->where('type', 'survey')
                    ->whereNotNull('technician_id')
                    ->latest()
                    ->first();
                $surveyorId = $surveySchedule?->technician_id;
            }

            if ($surveyorId) {
                $surveyor = User::find($surveyorId);
                if ($surveyor) {
                    $alreadyClawedBackSurvey = AffiliateCommission::where('affiliate_id', $surveyor->id)
                        ->where('customer_id', $customer->id)
                        ->where('type', 'clawback_survey')
                        ->exists();

                    $alreadyDeductedSurvey = \App\Models\Deduction::where('reference_id', 'clawback_survey_cust_' . $customer->id)->exists();

                    if (!$alreadyClawedBackSurvey && !$alreadyDeductedSurvey) {
                        // Cari nominal Fee Survey (default dari MasterFee)
                        $surveyPenaltyAmount = \App\Models\MasterFee::getFeeNominal('Fee Survey', 15000);

                        $recordedIncentive = \App\Models\Incentive::where('user_id', $surveyor->id)
                            ->where('type', 'auto')
                            ->where('description', 'like', '%Fee Survey%')
                            ->where(function($q) use ($customer) {
                                $q->where('description', 'like', "%{$customer->name}%")
                                  ->orWhere('description', 'like', "%{$customer->customer_code}%");
                            })
                            ->first();

                        if ($recordedIncentive && (float)$recordedIncentive->amount > 0) {
                            $surveyPenaltyAmount = (float)$recordedIncentive->amount;
                        }

                        if ($surveyPenaltyAmount > 0) {
                            $isSurveyorEmployee = self::isInternalEmployee($surveyor);

                            if ($isSurveyorEmployee) {
                                \App\Models\Deduction::create([
                                    'user_id' => $surveyor->id,
                                    'amount' => $surveyPenaltyAmount,
                                    'type' => 'auto',
                                    'description' => "Pinalti Stop Dini < {$minContractMonths} Bln: Pemotongan Fee Survey {$customer->name}{$codeLabel} - Masa aktif: {$durationStr}",
                                    'reference_id' => 'clawback_survey_cust_' . $customer->id,
                                    'deduction_date' => now(),
                                    'status' => 'pending',
                                ]);

                                $surveyComm = AffiliateCommission::create([
                                    'affiliate_id' => $surveyor->id,
                                    'customer_id' => $customer->id,
                                    'source_user_id' => $surveyor->id,
                                    'type' => 'clawback_survey',
                                    'tier_level' => 0,
                                    'amount' => -$surveyPenaltyAmount,
                                    'description' => "Pinalti Stop Dini < {$minContractMonths} Bln: Pemotongan Fee Survey [Dipotong dari Slip Gaji Payroll] {$customer->name}{$codeLabel} - Masa aktif: {$durationStr}",
                                    'status' => 'payroll',
                                    'paid_at' => null,
                                ]);

                                $surveyPenalty = [
                                    'target' => 'payroll',
                                    'amount' => $surveyPenaltyAmount,
                                    'name' => $surveyor->name,
                                    'is_employee' => true,
                                    'commission' => $surveyComm,
                                ];
                            } else {
                                $affiliateSurveyor = self::ensureAffiliateProfile($surveyor);
                                $surveyComm = AffiliateCommission::create([
                                    'affiliate_id' => $surveyor->id,
                                    'customer_id' => $customer->id,
                                    'source_user_id' => $surveyor->id,
                                    'type' => 'clawback_survey',
                                    'tier_level' => 0,
                                    'amount' => -$surveyPenaltyAmount,
                                    'description' => "Pinalti Otomatis: Pemotongan Fee Survey pelanggan {$customer->name} ({$customer->customer_code}) berhenti sebelum {$minContractMonths} bulan (Masa aktif: {$durationStr})",
                                    'status' => 'approved',
                                    'paid_at' => now(),
                                ]);

                                $affiliateSurveyor->decrement('balance', $surveyPenaltyAmount);
                                $affiliateSurveyor->decrement('total_earned', $surveyPenaltyAmount);

                                $surveyPenalty = [
                                    'target' => 'wallet',
                                    'amount' => $surveyPenaltyAmount,
                                    'name' => $surveyor->name,
                                    'is_employee' => false,
                                    'commission' => $surveyComm,
                                ];
                            }
                        }
                    }
                }
            }

            // ── C. POTONGAN KOMISI PASIF BULANAN (SALES / AFILIASI) ──
            if ($customer->sales_id) {
                $user = User::find($customer->sales_id);
                if ($user) {
                    $isEmployee = self::isInternalEmployee($user);

                    $alreadyClawedBackMonthly = AffiliateCommission::where('affiliate_id', $customer->sales_id)
                        ->where('customer_id', $customer->id)
                        ->where('type', 'clawback_monthly')
                        ->exists();

                    $alreadyDeductedMonthly = $isEmployee
                        ? \App\Models\Deduction::where('reference_id', 'clawback_monthly_cust_' . $customer->id)->exists()
                        : false;

                    if (!$alreadyClawedBackMonthly && !$alreadyDeductedMonthly) {
                        // Total komisi pasif bulanan yang telah terbentuk untuk pelanggan ini
                        $monthlyComms = AffiliateCommission::where('affiliate_id', $customer->sales_id)
                            ->where('customer_id', $customer->id)
                            ->where('type', 'monthly_direct')
                            ->whereIn('status', ['approved', 'paid', 'payroll'])
                            ->get();

                        $monthlyPenaltyAmount = (float) $monthlyComms->sum('amount');

                        if ($isEmployee && $monthlyPenaltyAmount <= 0) {
                            $monthlyIncentives = \App\Models\Incentive::where('user_id', $user->id)
                                ->where('type', 'auto')
                                ->where('description', 'like', '%Komisi Pasif Bulanan%')
                                ->where(function($q) use ($customer) {
                                    $q->where('description', 'like', "%{$customer->name}%")
                                      ->orWhere('description', 'like', "%{$customer->customer_code}%");
                                })
                                ->get();
                            $monthlyPenaltyAmount = (float) $monthlyIncentives->sum('amount');
                        }

                        if ($monthlyPenaltyAmount > 0) {
                            if ($isEmployee) {
                                \App\Models\Deduction::create([
                                    'user_id' => $user->id,
                                    'amount' => $monthlyPenaltyAmount,
                                    'type' => 'auto',
                                    'description' => "Pinalti Stop Dini < {$minContractMonths} Bln: Pemotongan Komisi Pasif Bulanan {$customer->name}{$codeLabel} - Masa aktif: {$durationStr}",
                                    'reference_id' => 'clawback_monthly_cust_' . $customer->id,
                                    'deduction_date' => now(),
                                    'status' => 'pending',
                                ]);

                                $monthlyComm = AffiliateCommission::create([
                                    'affiliate_id' => $user->id,
                                    'customer_id' => $customer->id,
                                    'source_user_id' => $user->id,
                                    'type' => 'clawback_monthly',
                                    'tier_level' => 0,
                                    'amount' => -$monthlyPenaltyAmount,
                                    'description' => "Pinalti Stop Dini < {$minContractMonths} Bln: Pemotongan Komisi Pasif Bulanan [Dipotong dari Slip Gaji Payroll] {$customer->name}{$codeLabel} - Masa aktif: {$durationStr}",
                                    'status' => 'payroll',
                                    'paid_at' => null,
                                ]);

                                $monthlyPenalty = [
                                    'target' => 'payroll',
                                    'amount' => $monthlyPenaltyAmount,
                                    'name' => $user->name,
                                    'is_employee' => true,
                                    'commission' => $monthlyComm,
                                ];
                            } else {
                                $affiliate = self::ensureAffiliateProfile($user);
                                $monthlyComm = AffiliateCommission::create([
                                    'affiliate_id' => $affiliate->user_id,
                                    'customer_id' => $customer->id,
                                    'source_user_id' => $affiliate->user_id,
                                    'type' => 'clawback_monthly',
                                    'tier_level' => 0,
                                    'amount' => -$monthlyPenaltyAmount,
                                    'description' => "Pinalti Otomatis: Pemotongan Komisi Pasif Bulanan pelanggan {$customer->name} ({$customer->customer_code}) berhenti sebelum {$minContractMonths} bulan (Masa aktif: {$durationStr})",
                                    'status' => 'approved',
                                    'paid_at' => now(),
                                ]);

                                $affiliate->decrement('balance', $monthlyPenaltyAmount);
                                $affiliate->decrement('total_earned', $monthlyPenaltyAmount);

                                $monthlyPenalty = [
                                    'target' => 'wallet',
                                    'amount' => $monthlyPenaltyAmount,
                                    'name' => $affiliate->user?->name ?? 'Sales',
                                    'is_employee' => false,
                                    'commission' => $monthlyComm,
                                ];
                            }
                        }
                    }
                }
            }
        });

        if (!$bookingPenalty && !$surveyPenalty && !$monthlyPenalty) {
            return null;
        }

        return [
            'penalty_applied' => true,
            'booking_penalty' => $bookingPenalty,
            'survey_penalty' => $surveyPenalty,
            'monthly_penalty' => $monthlyPenalty,
            'duration' => $durationStr,
            'amount' => ($bookingPenalty['amount'] ?? 0) + ($surveyPenalty['amount'] ?? 0) + ($monthlyPenalty['amount'] ?? 0),
            'is_employee' => ($bookingPenalty['is_employee'] ?? false) || ($surveyPenalty['is_employee'] ?? false) || ($monthlyPenalty['is_employee'] ?? false),
            'affiliate_name' => $bookingPenalty['name'] ?? ($surveyPenalty['name'] ?? ($monthlyPenalty['name'] ?? '')),
            'commission' => $bookingPenalty['commission'] ?? ($surveyPenalty['commission'] ?? ($monthlyPenalty['commission'] ?? null)),
        ];
    }

    /**
     * Catat Komisi Bulanan (Multi-Tier) saat invoice pelanggan berhasil dibayar/lunas.
     * Khusus karyawan: Otomatis masuk ke Insentif Slip Gaji (Payroll).
     * Mitra Luar: Otomatis masuk ke Dompet Afiliasi (Balance bertambah).
     */
    public static function recordMonthlyCommission(Invoice $invoice): array
    {
        if (\App\Models\Customer::$isMigrating) {
            return [];
        }

        $customer = $invoice->customer;
        if (!$customer || !$customer->sales_id || !self::isMonthlyCommissionEligible($customer)) {
            return [];
        }

        // Cek apakah komisi invoice ini sudah pernah dicatat
        $alreadyRecorded = AffiliateCommission::where('invoice_id', $invoice->id)->exists();
        if ($alreadyRecorded) {
            return [];
        }

        $directUser = User::find($customer->sales_id);
        if (!$directUser) {
            return [];
        }

        $directAffiliate = self::ensureAffiliateProfile($directUser);
        if ($directAffiliate->status !== 'active') {
            return [];
        }

        $settings = self::getSettings($customer->company_id ?: ($invoice->company_id ?: null));
        $commissions = [];

        DB::transaction(function () use ($invoice, $customer, $directUser, $directAffiliate, $settings, &$commissions) {
            // ── Tier 0: Direct Sales Commission ──
            $directAmount = (float) $settings['affiliate_commission_monthly'];
            if ($directAmount > 0) {
                $isDirectEmployee = self::isInternalEmployee($directUser);

                if ($isDirectEmployee) {
                    \App\Models\Incentive::create([
                        'user_id' => $directUser->id,
                        'amount' => $directAmount,
                        'type' => 'auto',
                        'description' => "Komisi Pasif Bulanan Invoice #{$invoice->invoice_number} ({$customer->name})",
                        'reference_id' => "aff_monthly_inv_{$invoice->id}",
                        'incentive_date' => self::getEmployeeAffiliateIncentiveDate(),
                        'status' => 'pending',
                    ]);

                    $commDirect = AffiliateCommission::create([
                        'affiliate_id' => $directUser->id,
                        'customer_id' => $customer->id,
                        'invoice_id' => $invoice->id,
                        'source_user_id' => $directUser->id,
                        'type' => 'monthly_direct',
                        'tier_level' => 0,
                        'amount' => $directAmount,
                        'description' => "Komisi Bulanan Invoice #{$invoice->invoice_number} ({$customer->name}) [Masuk Insentif Payroll]",
                        'status' => 'payroll',
                        'paid_at' => null,
                    ]);

                    $directAffiliate->increment('total_earned', $directAmount);
                } else {
                    $commDirect = AffiliateCommission::create([
                        'affiliate_id' => $directAffiliate->user_id,
                        'customer_id' => $customer->id,
                        'invoice_id' => $invoice->id,
                        'source_user_id' => $directAffiliate->user_id,
                        'type' => 'monthly_direct',
                        'tier_level' => 0,
                        'amount' => $directAmount,
                        'description' => "Komisi Bulanan Invoice #{$invoice->invoice_number} ({$customer->name})",
                        'status' => 'approved',
                        'paid_at' => now(),
                    ]);

                    $directAffiliate->increment('balance', $directAmount);
                    $directAffiliate->increment('total_earned', $directAmount);
                }

                $commissions[] = $commDirect;
            }

            // ── Tier 1: Upline Level 1 (Downline 1) ──
            if ($directAffiliate->upline_id) {
                $upline1User = User::find($directAffiliate->upline_id);
                if ($upline1User) {
                    $upline1 = self::ensureAffiliateProfile($upline1User);
                    $upline1Amount = (float) $settings['affiliate_commission_upline_1'];

                    if ($upline1->status === 'active' && $upline1Amount > 0) {
                        $isUpline1Employee = self::isInternalEmployee($upline1User);

                        if ($isUpline1Employee) {
                            \App\Models\Incentive::create([
                                'user_id' => $upline1User->id,
                                'amount' => $upline1Amount,
                                'type' => 'auto',
                                'description' => "Komisi Downline Level 1 dari Mitra {$directUser->name} (Inv #{$invoice->invoice_number})",
                                'reference_id' => "aff_upline_1_inv_{$invoice->id}",
                                'incentive_date' => self::getEmployeeAffiliateIncentiveDate(),
                                'status' => 'pending',
                            ]);

                            $commUpline1 = AffiliateCommission::create([
                                'affiliate_id' => $upline1User->id,
                                'customer_id' => $customer->id,
                                'invoice_id' => $invoice->id,
                                'source_user_id' => $directUser->id,
                                'type' => 'upline_tier_1',
                                'tier_level' => 1,
                                'amount' => $upline1Amount,
                                'description' => "Komisi Upline Level 1 dari Mitra {$directUser->name} (Inv #{$invoice->invoice_number}) [Masuk Insentif Payroll]",
                                'status' => 'payroll',
                                'paid_at' => null,
                            ]);

                            $upline1->increment('total_earned', $upline1Amount);
                        } else {
                            $commUpline1 = AffiliateCommission::create([
                                'affiliate_id' => $upline1->user_id,
                                'customer_id' => $customer->id,
                                'invoice_id' => $invoice->id,
                                'source_user_id' => $directUser->id,
                                'type' => 'upline_tier_1',
                                'tier_level' => 1,
                                'amount' => $upline1Amount,
                                'description' => "Komisi Upline Level 1 dari Mitra {$directUser->name} (Inv #{$invoice->invoice_number})",
                                'status' => 'approved',
                                'paid_at' => now(),
                            ]);

                            $upline1->increment('balance', $upline1Amount);
                            $upline1->increment('total_earned', $upline1Amount);
                        }

                        $commissions[] = $commUpline1;

                        // ── Tier 2: Upline Level 2 (Downline 2) ──
                        if ($upline1->upline_id) {
                            $upline2User = User::find($upline1->upline_id);
                            if ($upline2User) {
                                $upline2 = self::ensureAffiliateProfile($upline2User);
                                $upline2Amount = (float) $settings['affiliate_commission_upline_2'];

                                if ($upline2->status === 'active' && $upline2Amount > 0) {
                                    $isUpline2Employee = self::isInternalEmployee($upline2User);

                                    if ($isUpline2Employee) {
                                        \App\Models\Incentive::create([
                                            'user_id' => $upline2User->id,
                                            'amount' => $upline2Amount,
                                            'type' => 'auto',
                                            'description' => "Komisi Downline Level 2 dari Mitra {$directUser->name} (Inv #{$invoice->invoice_number})",
                                            'reference_id' => "aff_upline_2_inv_{$invoice->id}",
                                            'incentive_date' => self::getEmployeeAffiliateIncentiveDate(),
                                            'status' => 'pending',
                                        ]);

                                        $commUpline2 = AffiliateCommission::create([
                                            'affiliate_id' => $upline2User->id,
                                            'customer_id' => $customer->id,
                                            'invoice_id' => $invoice->id,
                                            'source_user_id' => $directUser->id,
                                            'type' => 'upline_tier_2',
                                            'tier_level' => 2,
                                            'amount' => $upline2Amount,
                                            'description' => "Komisi Upline Level 2 dari Mitra {$directUser->name} (Inv #{$invoice->invoice_number}) [Masuk Insentif Payroll]",
                                            'status' => 'payroll',
                                            'paid_at' => null,
                                        ]);

                                        $upline2->increment('total_earned', $upline2Amount);
                                    } else {
                                        $commUpline2 = AffiliateCommission::create([
                                            'affiliate_id' => $upline2->user_id,
                                            'customer_id' => $customer->id,
                                            'invoice_id' => $invoice->id,
                                            'source_user_id' => $directUser->id,
                                            'type' => 'upline_tier_2',
                                            'tier_level' => 2,
                                            'amount' => $upline2Amount,
                                            'description' => "Komisi Upline Level 2 dari Mitra {$directUser->name} (Inv #{$invoice->invoice_number})",
                                            'status' => 'approved',
                                            'paid_at' => now(),
                                        ]);

                                        $upline2->increment('balance', $upline2Amount);
                                        $upline2->increment('total_earned', $upline2Amount);
                                    }

                                    $commissions[] = $commUpline2;
                                }
                            }
                        }
                    }
                }
            }
        });

        return $commissions;
    }

    /**
     * Ambil daftar pelanggan yang dibooking oleh akun affiliate ini.
     * Jika $overdueOnly = true (default untuk validasi pencairan & alert penagihan),
     * HANYA mengambil pelanggan yang tagihannya SUDAH LEWAT JATUH TEMPO (due_date <= now()).
     * Tagihan prorata atau tagihan berjalan yang belum waktunya bayar (due_date > now()) TIDAK dianggap sebagai tunggakan.
     */
    public static function getUnpaidCustomersForAffiliate(User $user, bool $overdueOnly = true)
    {
        $todayEnd = now()->endOfDay();

        return Customer::where('sales_id', $user->id)
            ->notPureReseller()
            ->whereHas('invoices', function ($q) use ($overdueOnly, $todayEnd) {
                $q->whereIn('status', ['unpaid', 'partial', 'overdue'])
                  ->where('is_reseller_balance', false)
                  ->where(function ($mq) {
                      $mq->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                  });
                if ($overdueOnly) {
                    $q->whereNotNull('due_date')->where('due_date', '<=', $todayEnd);
                }
            })
            ->with(['package', 'invoices' => function ($q) use ($overdueOnly, $todayEnd) {
                $q->whereIn('status', ['unpaid', 'partial', 'overdue'])
                  ->where('is_reseller_balance', false)
                  ->where(function ($mq) {
                      $mq->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                  });
                if ($overdueOnly) {
                    $q->whereNotNull('due_date')->where('due_date', '<=', $todayEnd);
                }
                $q->orderBy('due_date', 'asc');
            }])
            ->get()
            ->map(function ($cust) use ($user, $todayEnd) {
                $unpaidInvoices = $cust->invoices;
                $totalUnpaid = (float) $unpaidInvoices->sum(function ($inv) {
                    return $inv->remaining ?: $inv->amount;
                });
                $earliestInvoice = $unpaidInvoices->first();
                $periodLabel = $earliestInvoice ? $earliestInvoice->period_label : '-';

                $today = now();
                $isIssued = $earliestInvoice && $earliestInvoice->issued_date && $earliestInvoice->issued_date->startOfDay()->lte($today);
                $isBeforeIssueDate = $earliestInvoice && $earliestInvoice->issued_date && $earliestInvoice->issued_date->startOfDay()->isFuture();
                $isOverdue = $earliestInvoice && $earliestInvoice->due_date && $earliestInvoice->due_date->endOfDay()->isPast();
                $isProrata = $unpaidInvoices->contains(function ($inv) {
                    return (bool) $inv->is_prorata 
                        || strtolower($inv->billing_type ?? '') === 'prorata' 
                        || str_contains(strtolower($inv->notes ?? ''), 'prorata');
                }) || strtolower($cust->billing_type ?? '') === 'prorata';

                $custPhone = preg_replace('/[^0-9]/', '', (string) ($cust->phone ?? ''));
                if (str_starts_with($custPhone, '0')) {
                    $custPhone = '62' . substr($custPhone, 1);
                } elseif (str_starts_with($custPhone, '8')) {
                    $custPhone = '62' . $custPhone;
                }

                // Pesan WA Bantu Tagih HANYA jika tagihan sudah resmi terbit (isIssued)
                $waUrl = null;
                $canBantuTagih = $unpaidInvoices->isNotEmpty() && $isIssued && !empty($custPhone);
                if ($canBantuTagih) {
                    $dueDateStr = $earliestInvoice?->due_date ? $earliestInvoice->due_date->format('d M Y') : '12 ' . now()->format('M Y');
                    if ($isOverdue) {
                        $msg = "Halo Kak {$cust->name}, saya {$user->name} dari tim layanan internet WiFi. "
                            . "Sekadar menginfokan bahwa tagihan internet periode {$periodLabel} sebesar Rp " . number_format($totalUnpaid, 0, ',', '.') . " saat ini telah melewati batas jatuh tempo ({$dueDateStr}). "
                            . "Mohon dibantu pelunasannya ya Kak agar koneksi internet tetap aktif dan lancar tanpa kendala. Terima kasih banyak 🙏";
                    } else {
                        $msg = "Halo Kak {$cust->name}, saya {$user->name} dari tim layanan internet WiFi. "
                            . "Sekadar mengingatkan untuk tagihan internet periode {$periodLabel} sebesar Rp " . number_format($totalUnpaid, 0, ',', '.') . ", batas jatuh tempo pembayarannya adalah tanggal {$dueDateStr}. "
                            . "Mohon dapat dibantu penyelesaiannya ya Kak agar koneksi internet tetap aktif dan lancar. Terima kasih banyak 🙏";
                    }
                    $waUrl = "https://wa.me/{$custPhone}?text=" . urlencode($msg);
                }

                return [
                    'id' => $cust->id,
                    'customer_code' => $cust->customer_code,
                    'name' => $cust->name,
                    'phone' => $cust->phone,
                    'clean_phone' => $custPhone,
                    'package_name' => $cust->package?->name ?? 'Internet Rumah',
                    'unpaid_invoices_count' => $unpaidInvoices->count(),
                    'total_unpaid_amount' => (float) $totalUnpaid,
                    'period_label' => $periodLabel,
                    'issued_date' => $earliestInvoice?->issued_date?->format('d M Y') ?? '-',
                    'due_date' => $earliestInvoice?->due_date?->format('d M Y') ?? '-',
                    'is_overdue' => $isOverdue,
                    'is_prorata' => $isProrata,
                    'is_issued' => $isIssued,
                    'is_before_issue_date' => $isBeforeIssueDate,
                    'is_not_due_yet' => !$isOverdue,
                    'can_bantu_tagih' => $canBantuTagih,
                    'wa_reminder_url' => $waUrl,
                ];
            });
    }

    /**
     * Ajukan penarikan saldo komisi afiliasi.
     * Khusus fee affiliate orang luar dicairkan per tanggal 15.
     * Jika pelanggan yang dibooking belum bayar (melewati tanggal jatuh tempo), fee tidak dapat dicairkan.
     */
    public static function requestWithdrawal(User $user, float $amount, ?string $notes = null): AffiliateWithdrawal
    {
        if (self::isInternalEmployee($user)) {
            throw new \Exception("Sebagai karyawan internal, seluruh fee booking dan komisi pasif Anda otomatis dicairkan melalui Slip Gaji (Insentif Payroll) setiap bulan.");
        }

        $profile = AffiliateProfile::where('user_id', $user->id)->firstOrFail();
        if (($profile->status ?? 'active') !== 'active') {
            throw new \Exception('Akun afiliasi Anda sedang tidak aktif atau ditangguhkan sehingga tidak dapat melakukan penarikan dana.');
        }

        $settings = self::getSettings($user->company_id ?: null);
        $payoutDay = max(1, min(31, (int) ($settings['affiliate_payout_day'] ?? 15)));
        $minWithdraw = $settings['affiliate_min_withdraw'];

        // 1. Validasi Jadwal Pencairan (Khusus Mitra Luar per tanggal 15)
        $currentDay = (int) now()->format('j');
        $effectivePayoutDay = min($payoutDay, (int) now()->daysInMonth);
        if ($currentDay < $effectivePayoutDay) {
            $nextDate = now()->copy()->day($effectivePayoutDay)->format('d M Y');
            throw new \Exception("Khusus fee affiliate orang luar dicairkan per tanggal {$payoutDay} setiap bulannya. Pencairan dana berikutnya dibuka pada tanggal {$nextDate}.");
        }

        // 2. Validasi Pelanggan Lewat Jatuh Tempo (HANYA overdue yang menahan pencairan!)
        $overdueCustomers = self::getUnpaidCustomersForAffiliate($user, true);
        if ($overdueCustomers->isNotEmpty()) {
            $count = $overdueCustomers->count();
            $names = $overdueCustomers->take(3)->pluck('name')->implode(', ');
            if ($count > 3) {
                $names .= ' dan ' . ($count - 3) . ' pelanggan lainnya';
            }
            throw new \Exception("Fee komisi tidak dapat dicairkan karena terdapat {$count} pelanggan yang Anda booking telah melewati batas jatuh tempo dan belum membayar tagihan ({$names}). Tolong dibantu melakukan penagihan ke pelanggan tersebut terlebih dahulu agar komisi Anda dapat dicairkan.");
        }

        if ($amount < $minWithdraw) {
            throw new \Exception("Minimal penarikan komisi adalah Rp " . number_format($minWithdraw, 0, ',', '.'));
        }

        if (empty($profile->bank_name) || empty($profile->bank_account_number)) {
            throw new \Exception("Harap lengkapi informasi rekening bank / e-wallet di profil Anda terlebih dahulu.");
        }

        return DB::transaction(function () use ($user, $amount, $notes) {
            $lockedProfile = AffiliateProfile::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            if (($lockedProfile->status ?? 'active') !== 'active') {
                throw new \Exception('Akun afiliasi Anda sedang tidak aktif atau ditangguhkan.');
            }

            if ($amount > (float) $lockedProfile->balance) {
                throw new \Exception("Saldo komisi Anda tidak mencukupi (Tersedia: Rp " . number_format((float) $lockedProfile->balance, 0, ',', '.') . ")");
            }

            $withdrawal = AffiliateWithdrawal::create([
                'affiliate_id' => $lockedProfile->user_id,
                'amount' => $amount,
                'fee' => 0,
                'net_amount' => $amount,
                'bank_name' => $lockedProfile->bank_name,
                'bank_account_number' => $lockedProfile->bank_account_number,
                'bank_account_holder' => $lockedProfile->bank_account_holder ?: $lockedProfile->user->name,
                'status' => 'pending',
                'reference_no' => 'WD-' . strtoupper(Str::random(8)),
                'notes' => $notes,
            ]);

            // Potong saldo sementara secara atomik di bawah lockForUpdate
            $lockedProfile->decrement('balance', $amount);

            return $withdrawal;
        });
    }

    /**
     * Konfirmasi pencairan dana oleh Admin.
     */
    public static function approveWithdrawal(AffiliateWithdrawal $withdrawal, User $admin, ?string $receiptProof = null, ?string $referenceNo = null): void
    {
        // Cek apakah mitra memiliki pelanggan bookingan yang belum bayar & sudah jatuh tempo
        $affiliateUser = User::find($withdrawal->affiliate_id);
        if ($affiliateUser) {
            $overdue = self::getUnpaidCustomersForAffiliate($affiliateUser, true);
            if ($overdue->isNotEmpty() && !request()->boolean('force_approve')) {
                $count = $overdue->count();
                $names = $overdue->take(2)->pluck('name')->implode(', ');
                throw new \Exception("Pencairan dana tertahan karena terdapat {$count} pelanggan bookingan mitra ini yang telah melewati batas jatuh tempo dan belum melunasi tagihan ({$names}). Mitra diminta membantu penagihan ke pelanggan terlebih dahulu.");
            }
        }

        DB::transaction(function () use ($withdrawal, $admin, $receiptProof, $referenceNo) {
            $locked = AffiliateWithdrawal::where('id', $withdrawal->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new \Exception("Permintaan penarikan ini sudah diproses sebelumnya.");
            }

            $locked->update([
                'status' => 'approved',
                'receipt_proof' => $receiptProof ?? $locked->receipt_proof,
                'reference_no' => $referenceNo ?? $locked->reference_no,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            $profile = AffiliateProfile::where('user_id', $locked->affiliate_id)->lockForUpdate()->first();
            if ($profile) {
                $profile->increment('total_withdrawn', $locked->amount);
            }
        });
    }

    /**
     * Tolak pencairan dana oleh Admin (kembalikan saldo secara atomik tanpa duplikasi).
     */
    public static function rejectWithdrawal(AffiliateWithdrawal $withdrawal, User $admin, string $reason = ''): void
    {
        DB::transaction(function () use ($withdrawal, $admin, $reason) {
            $locked = AffiliateWithdrawal::where('id', $withdrawal->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new \Exception("Permintaan penarikan ini sudah diproses sebelumnya.");
            }

            $locked->update([
                'status' => 'rejected',
                'notes' => $locked->notes ? $locked->notes . "\nAlasan Penolakan: " . $reason : "Alasan Penolakan: " . $reason,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            // Kembalikan saldo ke affiliate di bawah lockForUpdate
            $profile = AffiliateProfile::where('user_id', $locked->affiliate_id)->lockForUpdate()->first();
            if ($profile) {
                $profile->increment('balance', $locked->amount);
            }
        });
    }

    /**
     * Filter query pelanggan berdasarkan sumber booking: 'affiliate' atau 'internal'.
     */
    public static function applyActivationSourceFilter($query, ?string $source): void
    {
        $source = strtolower(trim((string) $source));
        if (!in_array($source, ['affiliate', 'internal'], true)) {
            return;
        }

        $partnerRoles = ['affiliate', 'affiliator', 'reseller', 'biller', 'customer', 'pelanggan', 'mitra'];

        $affiliatePredicate = function ($q) use ($partnerRoles) {
            $q->whereRaw("TRIM(COALESCE(customers.referral_code, '')) != ''")
                ->orWhereExists(function ($sub) use ($partnerRoles) {
                    $sub->select(DB::raw(1))
                        ->from('users')
                        ->whereColumn('users.id', 'customers.sales_id')
                        ->where(function ($uq) use ($partnerRoles) {
                            $uq->whereIn(DB::raw("LOWER(TRIM(COALESCE(users.role, '')))"), $partnerRoles)
                                ->orWhereExists(function ($rq) use ($partnerRoles) {
                                    $rq->select(DB::raw(1))
                                        ->from('model_has_roles')
                                        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                                        ->whereColumn('model_has_roles.model_id', 'users.id')
                                        ->where('model_has_roles.model_type', User::class)
                                        ->whereIn(DB::raw("LOWER(TRIM(roles.name))"), $partnerRoles);
                                })
                                ->orWhere(function ($sq) {
                                    $sq->whereRaw("LOWER(TRIM(COALESCE(users.role, ''))) = 'sales'")
                                        ->whereRaw("COALESCE(users.base_salary, 0) <= 0")
                                        ->whereNotExists(function ($eq) {
                                            $eq->select(DB::raw(1))
                                                ->from('employees')
                                                ->whereRaw("LOWER(TRIM(COALESCE(employees.email, ''))) = LOWER(TRIM(COALESCE(users.email, ''))) AND COALESCE(users.email, '') != ''");
                                        })
                                        ->whereNotExists(function ($pq) {
                                            $pq->select(DB::raw(1))
                                                ->from('payrolls')
                                                ->whereColumn('payrolls.user_id', 'users.id');
                                        });
                                });
                        });
                });
        };

        if ($source === 'affiliate') {
            $query->where($affiliatePredicate);
        } else {
            $query->whereNot($affiliatePredicate);
        }
    }

    /**
     * Lampirkan metadata keterangan booking Affiliate ke setiap model Customer (tanpa N+1 query).
     */
    public static function attachActivationAffiliateMetadata(iterable $customers, ?int $defaultCompanyId = null): void
    {
        $items = collect($customers);
        if ($items->isEmpty()) {
            return;
        }

        $customerIds = $items->pluck('id')->filter()->values()->all();
        $salesIds = $items->pluck('sales_id')->filter()->unique()->values()->all();
        $referralCodes = $items->pluck('referral_code')
            ->filter(fn ($code) => trim((string) $code) !== '')
            ->map(fn ($code) => trim((string) $code))
            ->unique()
            ->values()
            ->all();

        $profilesByCode = collect();
        if (!empty($referralCodes)) {
            $profilesByCode = AffiliateProfile::whereIn('referral_code', $referralCodes)
                ->with(['upline:id,name,role'])
                ->get()
                ->keyBy(fn ($p) => trim((string) $p->referral_code));
        }

        $allUserIds = collect($salesIds)
            ->merge($profilesByCode->pluck('user_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $usersById = collect();
        $profilesByUserId = collect();
        if (!empty($allUserIds)) {
            $usersById = User::withoutGlobalScopes()
                ->whereIn('id', $allUserIds)
                ->with(['employee', 'roles', 'reseller:id,user_id,tier'])
                ->get(['id', 'name', 'role', 'email', 'booking_fee', 'base_salary', 'company_id'])
                ->keyBy('id');

            $profilesByUserId = AffiliateProfile::whereIn('user_id', $allUserIds)
                ->with(['upline:id,name,role'])
                ->get()
                ->keyBy('user_id');
        }

        $recordedBookingCommissions = !empty($customerIds)
            ? AffiliateCommission::whereIn('customer_id', $customerIds)
                ->where('type', 'booking')
                ->orderByDesc('id')
                ->get()
                ->unique('customer_id')
                ->keyBy('customer_id')
            : collect();

        $settingsCache = [];
        $companyCache = [];
        $empCache = [];
        $masterBookingFee = (float) \App\Models\MasterFee::getFeeNominal('Fee Booking', 35000);

        foreach ($items as $customer) {
            $refCode = trim((string) ($customer->referral_code ?? ''));
            $hasReferralCode = $refCode !== '';
            $profileByCode = $hasReferralCode ? $profilesByCode->get($refCode) : null;

            $targetUserId = $customer->sales_id ?: $profileByCode?->user_id;
            $salesUser = $targetUserId ? $usersById->get($targetUserId) : null;

            if ($salesUser && (!$customer->relationLoaded('sales') || !$customer->sales)) {
                $customer->setRelation('sales', $salesUser);
            }

            $profile = $profileByCode ?: ($salesUser ? $profilesByUserId->get($salesUser->id) : null);

            if ($salesUser) {
                if (!array_key_exists($salesUser->id, $empCache)) {
                    $empCache[$salesUser->id] = self::isInternalEmployee($salesUser);
                }
                $isEmployee = $empCache[$salesUser->id];
            } else {
                $isEmployee = false;
            }

            $isAffiliatePartner = $salesUser && !$isEmployee;
            $isAffiliateBooking = $hasReferralCode || $isAffiliatePartner;

            $companyId = (int) ($customer->company_id ?: ($salesUser?->company_id ?: ($defaultCompanyId ?: 1)));
            if (!array_key_exists($companyId, $companyCache)) {
                $companyCache[$companyId] = \App\Models\Company::findSafe($companyId);
            }
            if (!array_key_exists($companyId, $settingsCache)) {
                $settingsCache[$companyId] = self::getSettings($companyId);
            }

            $custCompany = $companyCache[$companyId];
            $settings = $settingsCache[$companyId];
            $feeBookingEnabled = !$custCompany || $custCompany->hasFeature('fee_booking_enabled');

            $rawRole = $salesUser ? strtolower(trim((string) $salesUser->role)) : ($profile ? 'affiliate' : null);
            $referrerRoleLabel = self::resolveActivationReferrerRoleLabel($salesUser, $rawRole, $isEmployee);

            $isPureReseller = $customer->isPureReseller();
            $bookingCommissionRate = 0.0;
            if ($feeBookingEnabled && !$isPureReseller && $salesUser) {
                if ($isEmployee) {
                    $bookingCommissionRate = ((float) $salesUser->booking_fee > 0)
                        ? (float) $salesUser->booking_fee
                        : $masterBookingFee;
                } else {
                    $bookingCommissionRate = (float) ($settings['affiliate_commission_booking'] ?? 35000);
                }
            }

            if ($isPureReseller || in_array($customer->service_status, ['gratis', 'free_home'], true)) {
                $commissionDestination = 'none';
            } elseif ($isEmployee) {
                $commissionDestination = 'payroll';
            } else {
                $commissionDestination = 'wallet';
            }

            $recorded = $recordedBookingCommissions->get($customer->id);

            $customer->setAttribute('affiliate_info', [
                'is_affiliate_booking' => $isAffiliateBooking,
                'referral_code' => $hasReferralCode ? $refCode : ($profile?->referral_code ?: null),
                'via_portal_code' => $hasReferralCode,
                'referrer_id' => $salesUser?->id ?: $profile?->user_id,
                'referrer_name' => $salesUser?->name,
                'referrer_role' => $rawRole,
                'referrer_role_label' => $referrerRoleLabel,
                'is_internal_employee' => $isEmployee,
                'commission_destination' => $commissionDestination,
                'commission_destination_label' => match ($commissionDestination) {
                    'wallet' => 'Saldo Dompet Afiliasi',
                    'payroll' => 'Insentif Payroll Karyawan',
                    default => 'Tanpa Komisi (Gratis / Reseller Voucher)',
                },
                'fee_booking_enabled' => $feeBookingEnabled,
                'booking_commission_rate' => $bookingCommissionRate,
                'monthly_commission_rate' => (float) ($settings['affiliate_commission_monthly'] ?? 5000),
                'upline_name' => $profile?->upline?->name,
                'upline_1_rate' => $profile?->upline_id ? (float) ($settings['affiliate_commission_upline_1'] ?? 0) : 0,
                'is_operational_fee_eligible' => self::isOperationalFeeEligible($customer),
                'is_monthly_commission_eligible' => self::isMonthlyCommissionEligible($customer),
                'recorded_commission' => $recorded ? [
                    'id' => $recorded->id,
                    'amount' => (float) $recorded->amount,
                    'status' => $recorded->status,
                    'paid_at' => $recorded->paid_at ? Carbon::parse($recorded->paid_at)->toIso8601String() : null,
                ] : null,
            ]);
        }
    }

    private static function resolveActivationReferrerRoleLabel(?User $salesUser, ?string $rawRole, bool $isEmployee): string
    {
        if ($isEmployee) {
            return 'Karyawan (Portal Affiliate)';
        }

        if ($rawRole === 'reseller') {
            $tier = strtolower(trim((string) ($salesUser?->reseller?->tier ?? '')));
            return $tier === 'master' ? 'Master Reseller (Affiliate)' : 'Reseller (Affiliate)';
        }

        return match ($rawRole) {
            'affiliate', 'affiliator' => 'Mitra Afiliasi',
            'biller' => 'Loket Biller (Affiliate)',
            'customer', 'pelanggan' => 'Pelanggan (Affiliate)',
            'sales' => 'Sales Luar (Affiliate)',
            'mitra' => 'Mitra (Affiliate)',
            default => 'Mitra Afiliasi',
        };
    }
}
