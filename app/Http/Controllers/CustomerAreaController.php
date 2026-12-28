<?php

namespace App\Http\Controllers;

use App\Models\AffiliateCommission;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAgreement;
use App\Models\Invoice;
use App\Models\Ont;
use App\Models\Payment;
use App\Models\Radius\RadAcct;
use App\Models\Radius\RadCheck;
use App\Models\Reseller;
use App\Models\Setting;
use App\Models\SubscriptionTermsTemplate;
use App\Models\Voucher;
use App\Services\AffiliateService;
use App\Services\RadiusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class CustomerAreaController extends Controller
{
    private function isTerminatedCustomer(?Customer $customer): bool
    {
        if (!$customer) {
            return false;
        }
        return in_array(strtolower(trim((string) $customer->status)), ['terminated', 'canceled', 'cancelled'], true);
    }

    private function hasActiveResellerRecord($user, ?Customer $customer = null): bool
    {
        if (!$user) {
            return false;
        }

        return Reseller::withoutGlobalScopes()
            ->where(function ($q) use ($user, $customer) {
                $q->where('user_id', $user->id);
                if ($customer) {
                    $q->orWhere('customer_id', $customer->id);
                }
            })
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'pending');
            })
            ->exists();
    }

    /**
     * Dapatkan profil customer yang tertaut dengan user login.
     */
    private function getCustomer()
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        $isStaff = $this->isStaffUser($user);

        // 1. Query langsung via user_id (withoutGlobalScopes agar pelanggan cabang/mitra dengan company_id berbeda tidak tersembunyi)
        $customer = Customer::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN LOWER(TRIM(COALESCE(status, ''))) IN ('terminated', 'canceled', 'cancelled') THEN 1 ELSE 0 END")
            ->first();
        if ($customer) {
            if (!$isStaff && empty($user->company_id) && !empty($customer->company_id)) {
                $user->update(['company_id' => $customer->company_id]);
            }
            return $customer;
        }

        // 2. Fallback matching via email HANYA jika record pelanggan aktif belum tertaut ke user manapun (jangan jalankan untuk akun staf)
        if (!$isStaff && !empty($user->email)) {
            $customer = Customer::withoutGlobalScopes()
                ->whereNull('user_id')
                ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $user->email))])
                ->whereNotIn(DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                ->first();
            if ($customer) {
                // Auto-link user_id agar request berikutnya instan
                $customer->update(['user_id' => $user->id]);
                if (empty($user->company_id) && !empty($customer->company_id)) {
                    $user->update(['company_id' => $customer->company_id]);
                }
                return $customer;
            }
        }

        // 3. Cek jika terhubung via Akun Reseller
        $reseller = Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
        if ($reseller && $reseller->customer_id) {
            return Customer::withoutGlobalScopes()->find($reseller->customer_id);
        }

        return null;
    }

    /**
     * Periksa apakah user memiliki peran staf/admin
     */
    private function isStaffUser($user): bool
    {
        if (!$user) return false;
        $staffRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'dispatcher', 'auditor', 'management'];
        if (in_array(strtolower($user->role ?? ''), $staffRoles)) {
            return true;
        }
        if (method_exists($user, 'hasRole') && $user->hasRole($staffRoles)) {
            return true;
        }
        return false;
    }

    /**
     * Whitelist field pelanggan yang aman dikirim ke Portal Pelanggan
     * (menghindari kebocoran catatan internal admin, koordinat GPS, foto KTP, dan kredensial PPPoE/ONT).
     */
    private function formatCustomerForPortal(Customer $customer, bool $includeCredentials = true): array
    {
        $isIsolated = $customer->isCurrentlyIsolated();
        $ont = $customer->ont;
        $ontLabel = $ont ? trim(implode(' ', array_filter([$ont->brand ?? null, $ont->model ?? null]))) : '';

        return [
            'id' => $customer->id,
            'customer_code' => $customer->customer_code,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'status' => $customer->status,
            'service_status' => $customer->service_status,
            'billing_isolated_at' => $customer->billing_isolated_at,
            'billing_type' => $customer->billing_type,
            'activation_date' => $customer->activation_date,
            'base_amount' => $customer->base_amount,
            'area' => $customer->area,
            'is_isolated' => $isIsolated,
            'area_model' => $customer->areaModel ? [
                'id' => $customer->areaModel->id,
                'name' => $customer->areaModel->name,
            ] : null,
            'package' => $customer->package ? [
                'id' => $customer->package->id,
                'name' => $customer->package->name,
                'speed' => $customer->package->speed,
                'price' => $customer->package->price,
                'description' => $customer->package->description,
            ] : null,
            'ont' => $ont ? [
                'id' => $ont->id,
                'sn' => $ont->serial_number ?: ($ont->sn ?? null),
                'serial_number' => $ont->serial_number ?: null,
                'brand' => $ont->brand ?: null,
                'model' => $ont->model ?: null,
                'merk_type' => $ontLabel !== '' ? $ontLabel : ($ont->merk_type ?? null),
                'wifi_ssid' => $ont->wifi_ssid,
                'wifi_password' => $includeCredentials ? $ont->wifi_password : null,
                'free_hotspot' => (bool) $ont->free_hotspot,
                'status' => $ont->status,
            ] : null,
        ];
    }

    /**
     * Serialisasi invoice pelanggan secara konsisten (termasuk sisa tagihan, total dibayar, dan detail pembayaran terakhir).
     */
    private function formatInvoiceForPortal(Invoice $inv): array
    {
        $verifiedPayments = $inv->payments->where('status', 'verified')->sortByDesc('payment_date')->values();
        $pendingPayments = $inv->payments->where('status', 'pending')->sortByDesc('id')->values();
        $paidAmount = (int) round($verifiedPayments->sum('amount'));
        $pendingAmount = (int) round($pendingPayments->sum('amount'));
        $remaining = (int) max(0, round($inv->amount - $paidAmount));
        $latestPayment = $verifiedPayments->first();
        $latestPending = $pendingPayments->first();

        return [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'period_month' => $inv->period_month,
            'period_year' => $inv->period_year,
            'period_label' => $inv->period_label ?: 'Tagihan Internet Bulanan',
            'amount' => (int) $inv->amount,
            'paid_amount' => $paidAmount,
            'pending_amount' => $pendingAmount,
            'remaining' => $remaining,
            'due_date' => $inv->due_date ? $inv->due_date->toDateString() : null,
            'issued_date' => $inv->issued_date ? $inv->issued_date->toDateString() : null,
            'status' => $inv->status,
            'payment_channel' => $inv->payment_channel,
            'payment_ref' => $inv->payment_ref,
            'notes' => $inv->notes,
            'latest_payment' => $latestPayment ? [
                'id' => $latestPayment->id,
                'amount' => (int) round($latestPayment->amount),
                'method' => $latestPayment->payment_method,
                'channel' => $latestPayment->payment_channel,
                'payment_date' => $latestPayment->payment_date ? \Carbon\Carbon::parse($latestPayment->payment_date)->translatedFormat('d M Y') : null,
                'reference' => $latestPayment->reference_number ?? $inv->payment_ref,
                'proof_url' => $latestPayment->proof_url,
            ] : null,
            'latest_pending' => $latestPending ? [
                'id' => $latestPending->id,
                'amount' => (int) round($latestPending->amount),
                'channel' => $latestPending->payment_channel,
                'payment_date' => $latestPending->payment_date ? \Carbon\Carbon::parse($latestPending->payment_date)->translatedFormat('d M Y') : null,
                'reference' => $latestPending->reference_number,
                'notes' => $latestPending->notes,
                'proof_url' => $latestPending->proof_url,
                'submitted_at' => $latestPending->created_at ? $latestPending->created_at->translatedFormat('d M Y H:i') : null,
            ] : null,
        ];
    }

    public function dashboard(RadiusService $radius)
    {
        $user = auth()->user();
        $ownCustomer = $this->getCustomer();
        $customer = $ownCustomer;

        // OPSI A: Jika user adalah Mitra Reseller murni (tanpa paket langganan internet rumah), alihkan ke portal reseller
        $hasActiveResellerRecord = $this->hasActiveResellerRecord($user, $customer);
        $roleLower = strtolower(trim((string) ($user->role ?? '')));
        $isReseller = (in_array($roleLower, ['reseller', 'biller'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
            || $hasActiveResellerRecord);
        if (!$this->isStaffUser($user) && $isReseller && (!$customer || !$customer->package_id)) {
            return redirect()->route('client-area.dashboard');
        }

        if (!$this->isStaffUser($user) && $this->isTerminatedCustomer($customer)) {
            abort(403, 'Status langganan Anda sudah dihentikan (berhenti berlangganan). Hubungi Customer Service kami jika Anda ingin mengaktifkan layanan kembali.');
        }

        if (!$customer) {
            if ($this->isStaffUser($user)) {
                $customer = Customer::with(['package', 'ont', 'areaModel'])->first();
            }
            if (!$customer) {
                // Mencegah redirect loop tak berujung jika user adalah pelanggan tanpa data customer
                return Inertia::render('CustomerArea/NoCustomer', [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                ]);
            }
        }

        // Ambil seluruh invoice tertunggak beserta payments agar sisa tagihan & total tunggakan akurat
        $unpaidCollection = Invoice::withoutGlobalScopes()
            ->with(['payments' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn (Invoice $inv) => $this->formatInvoiceForPortal($inv))
            ->filter(fn (array $inv) => $inv['remaining'] > 0)
            ->values();

        // Tagihan utama yang ditampilkan di Dashboard adalah tunggakan paling mendesak (jatuh tempo paling awal)
        $latestInvoice = $unpaidCollection->first();
        $totalUnpaidAmount = (int) $unpaidCollection->sum('remaining');
        $unpaidCount = $unpaidCollection->count();

        // Load relasi paket, ONT, dan area pelanggan tanpa terhalang global scope company
        $customer->load([
            'package' => fn ($q) => $q->withoutGlobalScopes(),
            'ont' => fn ($q) => $q->withoutGlobalScopes(),
            'areaModel' => fn ($q) => $q->withoutGlobalScopes(),
        ]);

        $isReseller = ($user->role === 'reseller')
            || (method_exists($user, 'hasRole') && $user->hasRole('reseller'))
            || $hasActiveResellerRecord;

        $isIsolated = $customer->isCurrentlyIsolated();
        $isolationData = $isIsolated ? \App\Http\Controllers\CustomerIsolationController::getCustomerIsolationData($customer, $user->id) : null;

        $custCompany = ($customer->company_id ? \App\Models\Company::findSafe((int) $customer->company_id) : null) ?: \App\Models\Company::forUser($user);
        if ($denial = \App\Models\Company::resolveAccessDenialMessage($user, $custCompany, 'customer_portal')) {
            abort(403, $denial);
        }
        $paymentBanks = \App\Http\Controllers\CustomerIsolationController::resolveOfficialBanks($custCompany);

        $hotspotAccount = $this->buildHotspotAccountProp($customer, $ownCustomer !== null, $isIsolated, $radius);
        $affiliateSummary = $this->buildCustomerAffiliateSummary($user, $customer, $ownCustomer !== null);

        return Inertia::render('CustomerArea/Dashboard', [
            'customer' => $this->formatCustomerForPortal($customer, $ownCustomer !== null),
            'latestInvoice' => $latestInvoice,
            'unpaidInvoices' => $unpaidCollection,
            'totalUnpaidAmount' => $totalUnpaidAmount,
            'unpaidCount' => $unpaidCount,
            'paymentBanks' => $paymentBanks,
            'isReseller' => $isReseller,
            'isIsolated' => $isIsolated,
            'isolationData' => $isolationData,
            'hotspotAccount' => $hotspotAccount,
            'affiliateSummary' => $affiliateSummary,
        ]);
    }

    /**
     * Siapkan ringkasan Program Mitra Affiliate & Booking Pelanggan untuk akun pelanggan aktif.
     */
    private function buildCustomerAffiliateSummary($user, Customer $customer, bool $isOwnCustomer): ?array
    {
        if (!$user || !$isOwnCustomer || $this->isStaffUser($user) || $this->isTerminatedCustomer($customer) || !$customer->isPortalAffiliateEnabled()) {
            return null;
        }

        $custCompany = ($customer->company_id ? \App\Models\Company::findSafe((int) $customer->company_id) : null) ?: \App\Models\Company::forUser($user);
        if ($custCompany && !$custCompany->is_holding) {
            if (!$custCompany->hasModule('affiliates') || !$custCompany->hasFeature('affiliate_customer_booking_enabled')) {
                return null;
            }
        }

        if (!AffiliateService::isCustomerPartner($user)) {
            return null;
        }

        $affiliateProfile = AffiliateService::ensureAffiliateProfile($user);
        if ($affiliateProfile->wasRecentlyCreated) {
            try {
                Cache::increment('inertia_rbac_ver');
            } catch (\Throwable $e) {}
        }

        $affiliateSettings = AffiliateService::getSettings($custCompany?->id ?: ($user->company_id ?: null));

        $bookedCustomers = Customer::withoutGlobalScopes()
            ->where('sales_id', $user->id)
            ->with(['package' => fn ($q) => $q->withoutGlobalScopes()])
            ->latest('registration_date')
            ->latest('id')
            ->get(['id', 'customer_code', 'name', 'status', 'package_id', 'registration_date', 'activation_date', 'is_reseller', 'created_at']);

        $bookedCount = $bookedCustomers->count();
        $activeCount = $bookedCustomers->filter(function ($c) {
            return $c->status === 'active' && !$c->isPureReseller();
        })->count();

        $totalEarned = (float) AffiliateCommission::where('affiliate_id', $user->id)
            ->whereIn('status', ['pending', 'approved', 'paid'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('clawback_booking', 'clawback_survey', 'clawback_monthly') THEN -ABS(amount) ELSE amount END), 0) AS total")
            ->value('total');

        $statusLabelMap = [
            'booking' => 'Antrean Booking',
            'survey' => 'Proses Survey',
            'approved_survey' => 'Siap Pasang',
            'installed' => 'Terpasang',
            'active' => 'Aktif',
            'suspended' => 'Terisolir',
            'terminated' => 'Berhenti',
            'canceled' => 'Dibatalkan',
        ];

        $recentBookings = $bookedCustomers->take(5)->map(function ($c) use ($statusLabelMap) {
            $st = strtolower((string) ($c->status ?? 'booking'));
            $regDate = $c->registration_date ?: $c->created_at;
            return [
                'id' => $c->id,
                'customer_code' => $c->customer_code,
                'name' => $c->name,
                'package_name' => $c->package?->name ?? 'Paket Internet',
                'status' => $st,
                'status_label' => $statusLabelMap[$st] ?? ucfirst($st),
                'date_label' => $regDate ? \Carbon\Carbon::parse($regDate)->translatedFormat('d M Y') : '-',
            ];
        })->values()->all();

        $overdueCount = AffiliateService::getUnpaidCustomersForAffiliate($user, true)->count();
        $downlineStats = AffiliateService::getQuickDownlinesSummary($user, $custCompany?->id ?: ($user->company_id ?: null));
        $uplineProfile = $affiliateProfile->upline_id
            ? \App\Models\AffiliateProfile::with('user:id,name')->where('user_id', $affiliateProfile->upline_id)->first()
            : null;
        $uplineUser = $uplineProfile?->user ?: ($affiliateProfile->upline_id ? \App\Models\User::find($affiliateProfile->upline_id, ['id', 'name']) : null);

        return [
            'status' => $affiliateProfile->status ?? 'active',
            'is_profile_active' => ($affiliateProfile->status ?? 'active') === 'active',
            'referral_code' => $affiliateProfile->referral_code,
            'register_affiliate_url' => url('/register-affiliate?ref=' . urlencode((string) $affiliateProfile->referral_code)),
            'upline_name' => $uplineUser?->name,
            'upline_referral_code' => $uplineProfile?->referral_code,
            'balance' => (float) $affiliateProfile->balance,
            'total_earned' => $totalEarned,
            'booked_count' => $bookedCount,
            'active_count' => $activeCount,
            'overdue_count' => $overdueCount,
            'has_bank_info' => !empty($affiliateProfile->bank_name) && !empty($affiliateProfile->bank_account_number),
            'booking_commission_rate' => (float) ($affiliateSettings['affiliate_commission_booking'] ?? 35000),
            'monthly_commission_rate' => (float) ($affiliateSettings['affiliate_commission_monthly'] ?? 5000),
            'upline_1_rate' => (float) ($affiliateSettings['affiliate_commission_upline_1'] ?? 2000),
            'upline_2_rate' => (float) ($affiliateSettings['affiliate_commission_upline_2'] ?? 1000),
            'min_withdraw' => (float) ($affiliateSettings['affiliate_min_withdraw'] ?? 50000),
            'payout_day' => (int) ($affiliateSettings['affiliate_payout_day'] ?? 15),
            'downlines_l1_count' => $downlineStats['downlines_l1_count'],
            'downlines_l2_count' => $downlineStats['downlines_l2_count'],
            'total_downlines' => $downlineStats['total_downlines'],
            'recent_downlines' => $downlineStats['recent_downlines'],
            'recent_bookings' => $recentBookings,
        ];
    }

    /**
     * Tentukan tipe akun Hotspot yang boleh dikelola pelanggan di Portal:
     * - 'hotspot_package' : Paket Hotspot / Member berlangganan
     * - 'free_hotspot'    : Add-on Gratis 1 User Hotspot pada pelanggan PPPoE (HANYA ubah hotspot_user & hotspot_password)
     * - null              : Tidak berhak (PPPoE murni tanpa free_hotspot)
     */
    private function resolvePortalHotspotType(Customer $customer, ?Ont $ont, RadiusService $radius): ?string
    {
        if ($radius->isHotspotPackageCustomer($customer, $ont)) {
            return 'hotspot_package';
        }

        if ($ont && (bool) $ont->free_hotspot) {
            return 'free_hotspot';
        }

        return null;
    }

    /**
     * Siapkan data akun Hotspot untuk ditampilkan di Portal Pelanggan
     * (mendukung paket Hotspot/Member maupun Gratis 1 User Hotspot; PPPoE user/pass tidak pernah diekspos/diubah).
     */
    private function buildHotspotAccountProp(Customer $customer, bool $isOwnCustomer, bool $isIsolated, RadiusService $radius): ?array
    {
        $ont = $customer->ont;
        $accountType = $this->resolvePortalHotspotType($customer, $ont, $radius);
        if ($accountType === null) {
            return null;
        }

        $isHotspotPackage = $accountType === 'hotspot_package';

        // Untuk free_hotspot: HANYA baca hotspot_user & hotspot_password (JANGAN pernah fallback ke pppoe_user/pppoe_password!)
        $isConflicting = false;
        if ($isHotspotPackage) {
            $currentUser = trim((string) ($ont?->hotspot_user ?: $ont?->pppoe_user ?: ''));
            $currentPass = (string) ($ont?->hotspot_password ?: $ont?->pppoe_password ?: '');
        } else {
            $rawHsUser = trim((string) ($ont?->hotspot_user ?? ''));
            $rawPppoeUser = trim((string) ($ont?->pppoe_user ?? ''));
            $isConflicting = $rawHsUser !== '' && $rawPppoeUser !== '' && strcasecmp($rawHsUser, $rawPppoeUser) === 0;
            $currentUser = $isConflicting ? '' : $rawHsUser;
            $currentPass = $isConflicting ? '' : (string) ($ont?->hotspot_password ?? '');
        }

        $onlineSessions = [];
        if ($currentUser !== '' && $radius->enabled()) {
            try {
                $lookup = $isHotspotPackage
                    ? array_values(array_unique(array_filter([
                        mb_strtolower($currentUser),
                        mb_strtolower(trim((string) ($ont?->pppoe_user ?? ''))),
                        mb_strtolower(trim((string) ($ont?->hotspot_user ?? ''))),
                    ])))
                    : [mb_strtolower($currentUser)];

                $placeholders = implode(',', array_fill(0, count($lookup), '?'));
                $onlineSessions = RadAcct::online()
                    ->fresh()
                    ->whereRaw("LOWER(TRIM(username)) IN ({$placeholders})", $lookup)
                    ->orderByDesc('acctstarttime')
                    ->get(['radacctid', 'username', 'framedipaddress', 'callingstationid', 'acctstarttime'])
                    ->map(fn ($s) => [
                        'ip' => $s->framedipaddress ?: '-',
                        'mac' => $s->callingstationid ?: '-',
                        'started_at' => $s->acctstarttime ? (string) $s->acctstarttime : null,
                    ])
                    ->values()
                    ->all();
            } catch (\Throwable $e) {
                $onlineSessions = [];
            }
        }

        $disabledReason = null;
        if (!$isOwnCustomer) {
            $disabledReason = 'Mode pratinjau staf: hanya pemilik akun pelanggan yang dapat mengubah username & password hotspot.';
        } elseif (!$ont) {
            $disabledReason = 'Akun Hotspot Anda belum teraktivasi oleh admin.';
        } elseif ($customer->connection_disabled) {
            $disabledReason = 'Koneksi Anda sedang dinonaktifkan sementara oleh admin. Hubungi support untuk bantuan.';
        } elseif (!in_array($customer->status, ['active', 'suspended'], true)) {
            $disabledReason = 'Perubahan akun hotspot hanya tersedia saat status langganan Anda sudah aktif.';
        }

        $sharedDevice = $isHotspotPackage
            ? max(1, (int) ($customer->package?->shared_device ?? 1))
            : 1;

        return [
            'eligible' => true,
            'account_type' => $accountType,
            'can_edit' => $disabledReason === null,
            'disabled_reason' => $disabledReason,
            'needs_reset' => $isConflicting,
            'username' => $currentUser,
            'password' => $isOwnCustomer ? $currentPass : null,
            'shared_device' => $sharedDevice,
            'online_count' => count($onlineSessions),
            'online_sessions' => $onlineSessions,
            'is_isolated' => $isIsolated,
        ];
    }

    /**
     * Validasi anti-duplikasi yang aman privasi untuk portal pelanggan
     * (tidak membocorkan nama/kode pelanggan lain, dan untuk free_hotspot melarang sama dengan pppoe_user sendiri).
     */
    private function findSelfServiceUsernameConflict(string $username, Ont $ont, Customer $customer, RadiusService $radius, bool $isHotspotPackage): ?string
    {
        $trimmed = trim($username);
        $lower = mb_strtolower($trimmed);

        // 0. Khusus PPPoE + Gratis 1 User Hotspot: DILARANG sama dengan pppoe_user milik sendiri!
        if (!$isHotspotPackage) {
            $ownPppoe = trim((string) ($ont->pppoe_user ?? ''));
            if ($ownPppoe !== '' && strcasecmp($trimmed, $ownPppoe) === 0) {
                return "Username Hotspot '{$trimmed}' tidak boleh sama dengan akun koneksi utama Anda. Silakan pilih username yang berbeda.";
            }
        }

        // 1. Cek bentrok dengan ONT / pelanggan lain (baik PPPoE maupun Hotspot)
        $dupOnt = Ont::withoutGlobalScopes()
            ->where('id', '!=', $ont->id)
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(pppoe_user)) = ?', [$lower])
                  ->orWhereRaw('LOWER(TRIM(hotspot_user)) = ?', [$lower]);
            })
            ->exists();

        if ($dupOnt) {
            return "Username '{$trimmed}' sudah digunakan oleh pengguna lain. Silakan pilih username yang berbeda.";
        }

        // 2. Cek bentrok dengan Voucher lain
        $dupVoucher = Voucher::withoutGlobalScopes()
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(username)) = ?', [$lower])
                  ->orWhereRaw('LOWER(TRIM(code)) = ?', [$lower]);
            })
            ->where(function ($q) use ($customer) {
                $q->whereNull('customer_id')
                  ->orWhere('customer_id', '!=', $customer->id);
            })
            ->exists();

        if ($dupVoucher) {
            return "Username '{$trimmed}' sudah digunakan oleh akun/voucher lain. Silakan pilih username yang berbeda.";
        }

        // 3. Cek bentrok langsung di VizBillRadius radcheck (kecuali username hotspot lama milik ONT ini sendiri)
        if ($radius->enabled()) {
            try {
                $ownUsers = $isHotspotPackage
                    ? array_values(array_unique(array_map('mb_strtolower', array_filter([
                        trim((string) ($ont->pppoe_user ?? '')),
                        trim((string) ($ont->hotspot_user ?? '')),
                    ]))))
                    : array_values(array_unique(array_map('mb_strtolower', array_filter([
                        trim((string) ($ont->hotspot_user ?? '')),
                    ]))));

                if (!in_array($lower, $ownUsers, true)) {
                    $existsInRad = RadCheck::whereRaw('LOWER(TRIM(username)) = ?', [$lower])->exists();
                    if ($existsInRad) {
                        return "Username '{$trimmed}' sudah terdaftar di sistem jaringan. Silakan pilih username yang berbeda.";
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[CustomerArea] Gagal cek radcheck untuk username '{$trimmed}': " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Endpoint real-time cek ketersediaan username Hotspot di Portal Pelanggan.
     */
    public function checkHotspotUsername(Request $request, RadiusService $radius): JsonResponse
    {
        $customer = $this->getCustomer();
        if (!$customer) {
            return response()->json(['available' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 403);
        }

        $customer->load([
            'package' => fn ($q) => $q->withoutGlobalScopes(),
            'ont' => fn ($q) => $q->withoutGlobalScopes(),
        ]);
        $accountType = $this->resolvePortalHotspotType($customer, $customer->ont, $radius);
        if (!$customer->ont || $accountType === null) {
            return response()->json(['available' => false, 'message' => 'Fitur ini khusus untuk akun Hotspot / Member atau Gratis 1 User Hotspot.'], 403);
        }

        $isHotspotPackage = $accountType === 'hotspot_package';
        $username = trim((string) $request->query('username', $request->input('username', '')));
        $currentUser = $isHotspotPackage
            ? trim((string) ($customer->ont->hotspot_user ?: $customer->ont->pppoe_user ?: ''))
            : trim((string) ($customer->ont->hotspot_user ?? ''));

        if ($username === '') {
            return response()->json(['available' => false, 'message' => 'Username tidak boleh kosong.']);
        }

        if (mb_strlen($username) < 4 || mb_strlen($username) > 64) {
            return response()->json(['available' => false, 'message' => 'Username harus terdiri dari 4 hingga 64 karakter.']);
        }

        if (preg_match('/[\x00-\x1F\x7F"\'\\\\]/', $username)) {
            return response()->json(['available' => false, 'message' => 'Username mengandung karakter yang tidak diizinkan.']);
        }

        if ($username !== $currentUser && !preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
            return response()->json([
                'available' => false,
                'message' => 'Username hanya boleh huruf, angka, titik (.), garis bawah (_), strip (-), atau @ tanpa spasi.',
            ]);
        }

        if ($currentUser !== '' && strcasecmp($username, $currentUser) === 0) {
            // Untuk free_hotspot, pastikan currentUser tidak sedang bentrok dengan pppoe_user
            if (!$isHotspotPackage && $customer->ont->pppoe_user && strcasecmp($username, trim((string) $customer->ont->pppoe_user)) === 0) {
                return response()->json([
                    'available' => false,
                    'message' => "Username Hotspot '{$username}' tidak boleh sama dengan akun koneksi utama Anda. Silakan pilih username yang berbeda.",
                ]);
            }

            return response()->json([
                'available' => true,
                'is_current' => true,
                'message' => 'Menggunakan username aktif Anda saat ini.',
            ]);
        }

        $conflict = $this->findSelfServiceUsernameConflict($username, $customer->ont, $customer, $radius, $isHotspotPackage);
        if ($conflict) {
            return response()->json(['available' => false, 'message' => $conflict]);
        }

        return response()->json([
            'available' => true,
            'is_current' => false,
            'message' => 'Username tersedia dan dapat digunakan.',
        ]);
    }

    /**
     * Ubah Username & Password Hotspot secara mandiri dari Portal Pelanggan
     * (HANYA mengubah hotspot_user & hotspot_password — tidak pernah mengubah pppoe_user / pppoe_password pelanggan PPPoE),
     * sinkronkan ke VizBillRadius, dan auto-kick semua sesi Hotspot online (CoA + RouterOS API + hapus cookie).
     */
    public function updateHotspotCredentials(Request $request, RadiusService $radius): JsonResponse
    {
        $customer = $this->getCustomer();
        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terhubung ke profil pelanggan.',
            ], 403);
        }

        $customer->load([
            'package' => fn ($q) => $q->withoutGlobalScopes(),
            'ont' => fn ($q) => $q->withoutGlobalScopes(),
        ]);
        $ont = $customer->ont;
        $accountType = $this->resolvePortalHotspotType($customer, $ont, $radius);

        if ($accountType === null) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur ubah username & password mandiri hanya tersedia untuk akun Hotspot / Member atau Gratis 1 User Hotspot (bukan PPPoE).',
            ], 403);
        }

        if (!$ont) {
            return response()->json([
                'success' => false,
                'message' => 'Data akun Hotspot Anda belum teraktivasi. Silakan hubungi admin.',
            ], 422);
        }

        if ($customer->connection_disabled) {
            return response()->json([
                'success' => false,
                'message' => 'Koneksi Anda sedang dinonaktifkan oleh admin sehingga akun tidak dapat diubah saat ini.',
            ], 403);
        }

        if (!in_array($customer->status, ['active', 'suspended'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Status langganan Anda belum aktif.',
            ], 403);
        }

        $isHotspotPackage = $accountType === 'hotspot_package';
        $rawUser = trim((string) $request->input('hotspot_user', ''));
        $rawPass = (string) $request->input('hotspot_password', '');
        $currentUserPre = $isHotspotPackage
            ? trim((string) ($ont->hotspot_user ?: $ont->pppoe_user ?: ''))
            : trim((string) ($ont->hotspot_user ?? ''));

        $errors = [];
        if ($rawUser === '') {
            $errors['hotspot_user'] = ['Username Hotspot wajib diisi.'];
        } elseif (mb_strlen($rawUser) < 4 || mb_strlen($rawUser) > 64) {
            $errors['hotspot_user'] = ['Username harus terdiri dari 4 hingga 64 karakter.'];
        } elseif (preg_match('/[\x00-\x1F\x7F"\'\\\\]/', $rawUser)) {
            $errors['hotspot_user'] = ['Username mengandung karakter yang tidak diizinkan.'];
        } elseif ($rawUser !== $currentUserPre && !preg_match('/^[A-Za-z0-9._@-]+$/', $rawUser)) {
            $errors['hotspot_user'] = ['Username hanya boleh huruf, angka, titik (.), garis bawah (_), strip (-), atau @ tanpa spasi.'];
        }

        if ($rawPass === '') {
            $errors['hotspot_password'] = ['Password Hotspot wajib diisi.'];
        } elseif (strlen($rawPass) < 4 || strlen($rawPass) > 64) {
            $errors['hotspot_password'] = ['Password harus terdiri dari 4 hingga 64 karakter.'];
        } elseif (!preg_match('/^[\x21-\x7E]+$/', $rawPass) || preg_match('/["\'\\\\]/', $rawPass)) {
            $errors['hotspot_password'] = ['Password hanya boleh menggunakan huruf, angka, dan simbol standar tanpa spasi atau tanda kutip.'];
        }

        if (!empty($errors)) {
            return response()->json([
                'success' => false,
                'message' => collect($errors)->flatten()->first(),
                'errors' => $errors,
            ], 422);
        }

        $lock = Cache::lock('customer:hotspot-cred:' . $customer->id, 20);
        if (!$lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan perubahan sedang diproses. Mohon tunggu beberapa detik.',
            ], 429);
        }

        $oldSnapshot = null;
        $oldHotspotUsernames = [];
        $lockedOntId = $ont->id;

        try {
            $txResult = DB::transaction(function () use ($lockedOntId, $customer, $rawUser, $rawPass, $radius, $isHotspotPackage, $accountType) {
                $lockedCustomer = Customer::withoutGlobalScopes()->where('id', $customer->id)->lockForUpdate()->first();
                if (!$lockedCustomer || $lockedCustomer->connection_disabled || !in_array($lockedCustomer->status, ['active', 'suspended'], true)) {
                    return ['error' => 'Status layanan Anda saat ini tidak mengizinkan perubahan kredensial.', 'status' => 403];
                }

                $lockedOnt = Ont::withoutGlobalScopes()->where('id', $lockedOntId)->lockForUpdate()->first();
                if (!$lockedOnt || (int) $lockedOnt->customer_id !== (int) $lockedCustomer->id) {
                    return ['error' => 'Data akun Hotspot tidak ditemukan.', 'status' => 422];
                }

                $curUser = $isHotspotPackage
                    ? trim((string) ($lockedOnt->hotspot_user ?: $lockedOnt->pppoe_user ?: ''))
                    : trim((string) ($lockedOnt->hotspot_user ?? ''));
                $curPass = $isHotspotPackage
                    ? (string) ($lockedOnt->hotspot_password ?: $lockedOnt->pppoe_password ?: '')
                    : (string) ($lockedOnt->hotspot_password ?? '');

                if ($rawUser === $curUser && $rawPass === $curPass) {
                    return [
                        'error' => 'Username dan password baru sama dengan yang sedang Anda gunakan.',
                        'status' => 422,
                    ];
                }

                $conflict = $this->findSelfServiceUsernameConflict($rawUser, $lockedOnt, $customer, $radius, $isHotspotPackage);
                if ($conflict) {
                    return [
                        'error' => $conflict,
                        'field' => 'hotspot_user',
                        'status' => 422,
                    ];
                }

                if ($isHotspotPackage) {
                    $oldSnapshot = [
                        'pppoe_user' => $lockedOnt->pppoe_user,
                        'pppoe_password' => $lockedOnt->pppoe_password,
                        'hotspot_user' => $lockedOnt->hotspot_user,
                        'hotspot_password' => $lockedOnt->hotspot_password,
                    ];

                    $oldUsers = array_values(array_unique(array_filter([
                        trim((string) ($lockedOnt->pppoe_user ?? '')),
                        trim((string) ($lockedOnt->hotspot_user ?? '')),
                    ])));

                    // Paket Hotspot/Member: simpan ke hotspot_user & hotspot_password (dan selaraskan kolom legacy)
                    $lockedOnt->hotspot_user = $rawUser;
                    $lockedOnt->hotspot_password = $rawPass;
                    $lockedOnt->pppoe_user = $rawUser;
                    $lockedOnt->pppoe_password = $rawPass;
                } else {
                    // PPPoE + Gratis 1 User Hotspot: DILARANG menyentuh pppoe_user & pppoe_password!
                    $oldSnapshot = [
                        'hotspot_user' => $lockedOnt->hotspot_user,
                        'hotspot_password' => $lockedOnt->hotspot_password,
                    ];

                    $ownPppoe = trim((string) ($lockedOnt->pppoe_user ?? ''));
                    $oldHs = trim((string) ($lockedOnt->hotspot_user ?? ''));
                    $oldUsers = ($oldHs !== '' && ($ownPppoe === '' || strcasecmp($oldHs, $ownPppoe) !== 0))
                        ? [$oldHs]
                        : [];

                    $lockedOnt->hotspot_user = $rawUser;
                    $lockedOnt->hotspot_password = $rawPass;
                    if (empty($lockedOnt->hotspot_vlan_id)) {
                        $lockedOnt->hotspot_vlan_id = $lockedOnt->resolveHotspotVlanId();
                    }
                }

                $lockedOnt->saveQuietly();

                try {
                    $label = $isHotspotPackage ? 'Hotspot/Member' : 'Gratis 1 User Hotspot';
                    AuditLog::createLog(
                        "Pelanggan Ubah Kredensial {$label}",
                        'CustomerHotspotCredential',
                        ['account_type' => $accountType, 'username' => $curUser],
                        ['account_type' => $accountType, 'username' => $rawUser, 'password_changed' => $rawPass !== $curPass],
                        "Pelanggan {$customer->name} ({$customer->customer_code}) mengubah kredensial {$label} secara mandiri di portal pelanggan."
                    );
                } catch (\Throwable $e) {
                    Log::warning('[CustomerArea] AuditLog error: ' . $e->getMessage());
                }

                return [
                    'ok' => true,
                    'old_snapshot' => $oldSnapshot,
                    'old_usernames' => $oldUsers,
                    'own_pppoe_user' => $isHotspotPackage ? '' : trim((string) ($lockedOnt->pppoe_user ?? '')),
                ];
            });

            if (empty($txResult['ok'])) {
                $payload = [
                    'success' => false,
                    'message' => $txResult['error'] ?? 'Gagal memperbarui kredensial.',
                ];
                if (!empty($txResult['field'])) {
                    $payload['errors'] = [$txResult['field'] => [$txResult['error']]];
                }
                return response()->json($payload, $txResult['status'] ?? 422);
            }

            $oldSnapshot = $txResult['old_snapshot'];
            $oldHotspotUsernames = $txResult['old_usernames'];
            $ownPppoeUser = (string) ($txResult['own_pppoe_user'] ?? '');

            $freshCustomer = Customer::withoutGlobalScopes()
                ->with(['package'])
                ->find($customer->id);
            $freshOnt = Ont::withoutGlobalScopes()->find($lockedOntId);
            if ($freshCustomer && $freshOnt) {
                $freshCustomer->setRelation('ont', $freshOnt);
            }

            // Sinkronkan akun baru ke VizBillRadius terlebih dahulu agar rollback tidak pernah meninggalkan pelanggan tanpa kredensial
            if ($radius->enabled() && $freshCustomer) {
                try {
                    $radius->syncCustomer($freshCustomer);
                    // Untuk free_hotspot: ignoreOntId = null agar pppoe_user milik sendiri maupun ONT lain tidak pernah dihapus!
                    $ignoreOntForPppoeCheck = $isHotspotPackage ? $lockedOntId : null;
                    foreach ($oldHotspotUsernames as $oldUser) {
                        if (strcasecmp($oldUser, $rawUser) !== 0 && !$radius->isActiveCustomerPppoeUsername($oldUser, $ignoreOntForPppoeCheck)) {
                            $radius->removeUser($oldUser);
                        }
                    }
                } catch (\Throwable $e) {
                    // Rollback ONT & resync kredensial lama agar database aplikasi & RADIUS tidak pernah tidak sinkron
                    Log::error("[CustomerArea] Gagal sinkron RADIUS customer #{$customer->id}, rollback ONT: " . $e->getMessage());
                    if ($oldSnapshot) {
                        Ont::withoutGlobalScopes()->where('id', $lockedOntId)->update($oldSnapshot);
                        try {
                            $rollbackOnt = Ont::withoutGlobalScopes()->find($lockedOntId);
                            if ($rollbackOnt) {
                                $freshCustomer->setRelation('ont', $rollbackOnt);
                                $radius->syncCustomer($freshCustomer);
                            }
                        } catch (\Throwable $ignored) {}
                    }
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal menyinkronkan akun ke server RADIUS. Perubahan dibatalkan, silakan coba lagi.',
                    ], 500);
                }
            }

            // Jadwalkan auto-kick seluruh sesi Hotspot online setelah response HTTP terkirim ke browser
            // Khusus free_hotspot: JANGAN kick sesi PPPoE dan pastikan ownPppoeUser tidak pernah masuk daftar kick!
            $kickUsernames = array_values(array_unique(array_filter(
                array_merge($oldHotspotUsernames, [$rawUser]),
                static fn ($u) => $u !== '' && ($ownPppoeUser === '' || strcasecmp($u, $ownPppoeUser) !== 0)
            )));

            if ($freshCustomer && !empty($kickUsernames)) {
                $includePpp = $isHotspotPackage;
                app()->terminating(function () use ($freshCustomer, $kickUsernames, $includePpp) {
                    try {
                        if (function_exists('fastcgi_finish_request')) {
                            usleep(250000);
                        }
                        app(RadiusService::class)->forceDisconnectUsernames($freshCustomer, $kickUsernames, true, $includePpp);
                    } catch (\Throwable $e) {
                        Log::warning("[CustomerArea] Auto-kick terminating error customer #{$freshCustomer->id}: " . $e->getMessage());
                    }
                });
            }

            $successMessage = $isHotspotPackage
                ? 'Username & password Hotspot berhasil diperbarui! Semua sesi online sebelumnya otomatis diputus — silakan login ulang menggunakan akun baru Anda.'
                : 'Username & password Gratis 1 User Hotspot berhasil diperbarui! Sesi Hotspot sebelumnya otomatis diputus (koneksi PPPoE rumah Anda tetap aman tidak terganggu).';

            return response()->json([
                'success' => true,
                'message' => $successMessage,
                'username' => $rawUser,
                'password' => $rawPass,
                'online_count' => 0,
                'online_sessions' => [],
            ]);
        } finally {
            $lock->release();
        }
    }

    public function billing()
    {
        $user = auth()->user();
        $ownCustomer = $this->getCustomer();
        $customer = $ownCustomer;

        // OPSI A: Jika user adalah Mitra Reseller murni (tanpa paket langganan internet rumah), alihkan ke billing reseller
        $hasActiveResellerRecord = $this->hasActiveResellerRecord($user, $customer);
        $roleLower = strtolower(trim((string) ($user->role ?? '')));
        $isReseller = (in_array($roleLower, ['reseller', 'biller'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
            || $hasActiveResellerRecord);
        if (!$this->isStaffUser($user) && $isReseller && (!$customer || !$customer->package_id)) {
            return redirect()->route('client-area.billing');
        }

        if (!$this->isStaffUser($user) && $this->isTerminatedCustomer($customer)) {
            abort(403, 'Status langganan Anda sudah dihentikan (berhenti berlangganan).');
        }

        if (!$customer) {
            if ($this->isStaffUser($user)) {
                $customer = Customer::with(['package' => fn ($q) => $q->withoutGlobalScopes()])->first();
            }
            if (!$customer) {
                return Inertia::render('CustomerArea/NoCustomer', [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                ]);
            }
        }

        // Pastikan relasi paket & area selalu dimuat untuk pelanggan yang login
        $custCompany = ($customer->company_id ? \App\Models\Company::findSafe((int) $customer->company_id) : null) ?: \App\Models\Company::forUser($user);
        if ($denial = \App\Models\Company::resolveAccessDenialMessage($user, $custCompany, 'customer_portal')) {
            abort(403, $denial);
        }
        $customer->load([
            'package' => fn ($q) => $q->withoutGlobalScopes(),
            'areaModel' => fn ($q) => $q->withoutGlobalScopes(),
        ]);

        $statusFilter = request()->string('status', 'all')->toString();
        if (!in_array($statusFilter, ['all', 'unpaid', 'paid'], true)) {
            $statusFilter = 'all';
        }

        $baseQuery = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled');

        // Hitung ringkasan akurat dari SELURUH tagihan pelanggan (bukan hanya 10 baris di halaman pagination aktif)
        $allUnpaid = (clone $baseQuery)
            ->with(['payments' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->get()
            ->map(fn (Invoice $inv) => $this->formatInvoiceForPortal($inv))
            ->filter(fn (array $inv) => $inv['remaining'] > 0)
            ->values();

        $paidCount = (clone $baseQuery)->where('status', 'paid')->count();
        $totalCount = (clone $baseQuery)->count();

        $listQuery = (clone $baseQuery)->with(['payments' => fn ($q) => $q->withoutGlobalScopes()]);
        if ($statusFilter === 'unpaid') {
            $listQuery->whereIn('status', ['unpaid', 'overdue', 'partial']);
        } elseif ($statusFilter === 'paid') {
            $listQuery->where('status', 'paid');
        }

        $invoices = $listQuery
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Invoice $inv) => $this->formatInvoiceForPortal($inv));

        $isReseller = in_array($roleLower, ['reseller', 'biller'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
            || $hasActiveResellerRecord;

        $isIsolated = $customer->isCurrentlyIsolated();
        $isolationData = $isIsolated ? \App\Http\Controllers\CustomerIsolationController::getCustomerIsolationData($customer, $user->id) : null;

        $custCompany = ($customer->company_id ? \App\Models\Company::findSafe((int) $customer->company_id) : null) ?: \App\Models\Company::forUser($user);
        if ($denial = \App\Models\Company::resolveAccessDenialMessage($user, $custCompany, 'customer_portal')) {
            abort(403, $denial);
        }
        $paymentBanks = \App\Http\Controllers\CustomerIsolationController::resolveOfficialBanks($custCompany);

        return Inertia::render('CustomerArea/Billing', [
            'customer' => $this->formatCustomerForPortal($customer, $ownCustomer !== null),
            'invoices' => $invoices,
            'unpaidInvoices' => $allUnpaid,
            'billingSummary' => [
                'total_unpaid' => (int) $allUnpaid->sum('remaining'),
                'unpaid_count' => $allUnpaid->count(),
                'paid_count' => $paidCount,
                'total_count' => $totalCount,
            ],
            'filters' => [
                'status' => $statusFilter,
            ],
            'paymentBanks' => $paymentBanks,
            'isReseller' => $isReseller,
            'isIsolated' => $isIsolated,
            'isolationData' => $isolationData,
        ]);
    }

    /**
     * Cetak / Download PDF Invoice & Kwitansi resmi menggunakan template VizBill
     * (khusus invoice milik pelanggan yang sedang login — anti-IDOR).
     */
    public function printInvoice(Request $request, int $invoice)
    {
        $user = auth()->user();
        $customer = $this->getCustomer();

        if (!$this->isStaffUser($user) && $this->isTerminatedCustomer($customer)) {
            abort(403, 'Status langganan Anda sudah dihentikan (berhenti berlangganan).');
        }

        if (!$customer && $this->isStaffUser($user)) {
            $customer = Customer::first();
        }

        if (!$customer) {
            abort(403, 'Akun Anda tidak terhubung ke profil pelanggan.');
        }

        $inv = Invoice::withoutGlobalScopes()
            ->where('id', $invoice)
            ->where('customer_id', $customer->id)
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->first();

        if (!$inv) {
            abort(403, 'Anda tidak memiliki akses untuk mencetak invoice ini.');
        }

        // Pelanggan selalu menggunakan template invoice resmi yang ditetapkan di Pengaturan VizBill
        $request->query->remove('template');

        return app(InvoiceController::class)->print($inv, $request);
    }

    /**
     * Pelanggan mengunggah bukti transfer manual (Bank / E-Wallet) untuk diverifikasi Admin.
     * Pembayaran dicatat berstatus 'pending' (collected_by = null) dan otomatis tampil di menu
     * Validasi Pelunasan Pelanggan (/customer-settlements) agar Admin dapat meninjau bukti & memvalidasi.
     */
    public function storeTransferProof(Request $request)
    {
        $user = auth()->user();
        $customer = $this->getCustomer();

        if (!$customer || $this->isTerminatedCustomer($customer)) {
            return back()->with('error', 'Akun Anda tidak terhubung ke profil pelanggan aktif.');
        }
        if ($cutiBlockMsg = app(\App\Services\CutiBillingService::class)->paymentBlockMessage($customer)) {
            return back()->with('error', $cutiBlockMsg);
        }

        $validated = $request->validate([
            'invoice_id' => ['required', 'integer'],
            'bank_destination' => ['required', 'string', 'max:150'],
            'sender_name' => ['required', 'string', 'min:2', 'max:100'],
            'amount' => ['required', 'numeric', 'min:1'],
            'transfer_date' => ['required', 'date', 'before_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:250'],
            'proof_image' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:5120'],
        ], [
            'invoice_id.required' => 'Pilih tagihan (invoice) yang dibayarkan.',
            'bank_destination.required' => 'Pilih rekening bank / e-wallet tujuan transfer.',
            'sender_name.required' => 'Nama pengirim / pemilik rekening asal wajib diisi.',
            'amount.required' => 'Nominal transfer wajib diisi.',
            'amount.min' => 'Nominal transfer tidak valid.',
            'transfer_date.required' => 'Tanggal transfer wajib diisi.',
            'transfer_date.before_or_equal' => 'Tanggal transfer tidak boleh melebihi hari ini.',
            'proof_image.required' => 'Foto atau file bukti transfer wajib diunggah.',
            'proof_image.mimes' => 'Format bukti transfer harus JPG, PNG, WEBP, atau PDF.',
            'proof_image.max' => 'Ukuran file bukti transfer maksimal 5 MB.',
        ]);

        $lock = Cache::lock('customer:transfer-proof:' . (int) $validated['invoice_id'], 15);
        if (!$lock->get()) {
            return back()->with('error', 'Pengajuan bukti transfer untuk tagihan ini sedang diproses. Mohon tunggu sebentar.');
        }

        $proofPath = null;
        try {
            $senderName = trim((string) $validated['sender_name']);
            $extraNote = trim((string) ($validated['notes'] ?? ''));
            $bankDestFull = trim((string) $validated['bank_destination']);
            $bankDestChannel = mb_substr($bankDestFull, 0, 150);
            $transferAmount = (int) round((float) $validated['amount']);

            $formattedNotes = "Transfer Mandiri Pelanggan | Tujuan: {$bankDestFull} | Pengirim: {$senderName}";
            if ($extraNote !== '') {
                $formattedNotes .= " | Catatan: {$extraNote}";
            }

            $txOutcome = DB::transaction(function () use ($request, $validated, $customer, $transferAmount, $bankDestChannel, $formattedNotes, &$proofPath) {
                $invoice = Invoice::withoutGlobalScopes()
                    ->with(['payments' => fn ($q) => $q->withoutGlobalScopes()])
                    ->where('id', (int) $validated['invoice_id'])
                    ->where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->where('invoice_number', 'not like', 'INV-MIG-%')
                    ->lockForUpdate()
                    ->first();

                if (!$invoice) {
                    return ['flash_type' => 'error', 'flash_msg' => 'Tagihan tidak ditemukan atau bukan milik akun Anda.'];
                }
                if ($invoice->status === 'paid') {
                    return ['flash_type' => 'info', 'flash_msg' => "Tagihan {$invoice->invoice_number} sudah berstatus LUNAS."];
                }
                if ($invoice->status === 'cancelled') {
                    return ['flash_type' => 'error', 'flash_msg' => "Tagihan {$invoice->invoice_number} telah dibatalkan."];
                }

                $verifiedPaid = (int) round($invoice->payments->where('status', 'verified')->sum('amount'));
                $pendingPaid = (int) round($invoice->payments->where('status', 'pending')->sum('amount'));
                $remaining = max(0, (int) round($invoice->amount - $verifiedPaid));
                $availableToSubmit = max(0, $remaining - $pendingPaid);

                if ($remaining <= 0) {
                    return ['flash_type' => 'info', 'flash_msg' => "Tagihan {$invoice->invoice_number} tidak memiliki sisa pembayaran."];
                }
                if ($availableToSubmit <= 0) {
                    return ['flash_type' => 'info', 'flash_msg' => "Bukti transfer untuk tagihan {$invoice->invoice_number} sudah terkirim dan sedang menunggu verifikasi Admin."];
                }

                $minAllowed = min(1000, $availableToSubmit);
                if ($transferAmount < $minAllowed) {
                    return ['error_field' => 'amount', 'error_msg' => 'Nominal transfer minimal Rp ' . number_format($minAllowed, 0, ',', '.') . '.'];
                }
                if ($transferAmount > $availableToSubmit) {
                    return ['error_field' => 'amount', 'error_msg' => 'Nominal transfer melebihi sisa tagihan yang belum diajukan (maks. Rp ' . number_format($availableToSubmit, 0, ',', '.') . ').'];
                }

                $proofPath = $request->file('proof_image')->store('payment_proofs', 'public');

                $payment = Payment::create([
                    'company_id' => $invoice->company_id ?: $customer->company_id,
                    'invoice_id' => $invoice->id,
                    'customer_id' => $customer->id,
                    'amount' => $transferAmount,
                    'payment_method' => 'transfer',
                    'payment_channel' => $bankDestChannel,
                    'payment_date' => $validated['transfer_date'],
                    'reference_number' => !empty($validated['reference_number']) ? trim((string) $validated['reference_number']) : null,
                    'notes' => $formattedNotes,
                    'proof_image' => $proofPath,
                    'status' => 'pending',
                    'collected_by' => null,
                ]);

                return ['ok' => true, 'invoice' => $invoice, 'payment' => $payment];
            });

            if (empty($txOutcome['ok'])) {
                if (!empty($txOutcome['error_field'])) {
                    return back()->withErrors([$txOutcome['error_field'] => $txOutcome['error_msg']])->withInput();
                }
                return back()->with($txOutcome['flash_type'], $txOutcome['flash_msg']);
            }

            $invoice = $txOutcome['invoice'];
            $payment = $txOutcome['payment'];

            try {
                AuditLog::create([
                    'user_id' => $user?->id,
                    'user_name' => $customer->name,
                    'role' => $user?->role ?? 'customer',
                    'action' => 'upload_transfer_proof',
                    'entity_type' => 'Payment',
                    'entity_id' => $payment->id,
                    'notes' => "Pelanggan {$customer->customer_code} mengunggah bukti transfer manual Rp " . number_format($transferAmount, 0, ',', '.') . " untuk {$invoice->invoice_number} ke {$bankDestFull}.",
                    'ip_address' => $request->ip(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('[CustomerArea] AuditLog error on storeTransferProof: ' . $e->getMessage());
            }

            return back()->with('success', "Bukti transfer untuk tagihan {$invoice->invoice_number} (Rp " . number_format($transferAmount, 0, ',', '.') . ") berhasil diunggah dan sedang menunggu verifikasi Admin.");
        } catch (\Throwable $e) {
            if ($proofPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($proofPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($proofPath);
            }
            Log::error('[CustomerArea] storeTransferProof failed: ' . $e->getMessage());
            return back()->with('error', 'Gagal menyimpan bukti transfer. Silakan coba beberapa saat lagi.');
        } finally {
            $lock->release();
        }
    }

    /**
     * Download video tutorial lengkap Portal Pelanggan (Area Pelanggan).
     */
    public function downloadTutorial()
    {
        $path = public_path('tutorials/tutorial-portal-pelanggan-vizbill.mp4');
        abort_unless(file_exists($path), 404, 'File video tutorial belum tersedia.');

        return response()->download(
            $path,
            'Tutorial-Lengkap-Portal-Pelanggan-VizBill.mp4',
            ['Content-Type' => 'video/mp4']
        );
    }

    /**
     * Download video tutorial khusus cara booking pelanggan baru dari Portal Pelanggan.
     */
    public function downloadBookingTutorial()
    {
        $path = public_path('tutorials/tutorial-booking-portal-pelanggan-vizbill.mp4');
        abort_unless(file_exists($path), 404, 'File video tutorial booking belum tersedia.');

        return response()->download(
            $path,
            'Tutorial-Cara-Booking-Portal-Pelanggan-VizBill.mp4',
            ['Content-Type' => 'video/mp4']
        );
    }

    /**
     * Ambil Syarat & Ketentuan Berlangganan resmi untuk ditampilkan di Portal Pelanggan
     * (sudah dirender dengan data aktual pelanggan & disanitasi ketat agar bebas XSS).
     */
    public function subscriptionTerms(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['message' => 'Silakan login terlebih dahulu.'], 401);
        }

        $customer = $this->getCustomer();
        if ($customer) {
            $customer->loadMissing(['package', 'areaModel', 'sales']);
        }

        $companyId = $customer?->company_id ?: ($user->company_id ?: null);
        $company = $companyId ? Company::findSafe((int) $companyId) : null;
        $isMitra = $company && !$company->is_holding;

        $companyName = $isMitra
            ? ($company->brand_name ?: $company->name)
            : Setting::get('company_name', config('app.name', 'PT VIRUZS GLOBAL CONNECTION'));
        $companyAddress = ($isMitra && !empty($company->address))
            ? $company->address
            : Setting::forCompany($companyId, 'company_address', Setting::get('company_address', '-'));
        $companyPhone = ($isMitra && !empty($company->phone))
            ? $company->phone
            : Setting::forCompany($companyId, 'company_phone', Setting::get('company_phone', '-'));
        $companyEmail = ($isMitra && !empty($company->email))
            ? $company->email
            : Setting::forCompany($companyId, 'company_email', Setting::get('company_email', '-'));

        $template = SubscriptionTermsTemplate::where('type', 'general')->where('is_active', true)->first()
            ?? SubscriptionTermsTemplate::where('is_active', true)->first()
            ?? SubscriptionTermsTemplate::first();

        $fallbackUsed = false;
        if (!$template) {
            $fallbackUsed = true;
            $template = new SubscriptionTermsTemplate([
                'title' => 'SURAT PERJANJIAN BERLANGGANAN INTERNET ' . strtoupper($companyName) . ' DENGAN PELANGGAN',
                'type' => 'general',
                'content' => SubscriptionTermsTemplate::defaultContent(),
                'is_active' => true,
            ]);
        }

        if ($customer) {
            $rawRendered = $template->renderContent($customer, $customer->sales ?? null);
        } else {
            // Fallback aman jika staf/admin membuka preview portal pelanggan tanpa akun customer tertaut
            $clientAreaUrl = rtrim((string) (Setting::get('client_area_url') ?: config('app.url', url('/'))), '/');
            $rawRendered = strtr((string) $template->content, [
                '{nama_pelanggan}' => $user->name ?? 'Pelanggan',
                '{nomor_layanan}' => '-',
                '{id_pelanggan}' => '-',
                '{nik_ktp}' => '-',
                '{nik}' => '-',
                '{telepon}' => $user->phone ?? '-',
                '{email}' => $user->email ?? '-',
                '{alamat}' => '-',
                '{area}' => '-',
                '{paket}' => 'Paket Layanan Internet',
                '{kecepatan}' => '-',
                '{tarif}' => '-',
                '{biaya_pasang}' => '-',
                '{biaya_registrasi}' => '-',
                '{client_area_url}' => $clientAreaUrl,
                '{link_aplikasi}' => $clientAreaUrl,
                '{url_aplikasi}' => $clientAreaUrl,
                '{app_url}' => $clientAreaUrl,
                '{tanggal}' => now()->translatedFormat('d F Y'),
                '{perusahaan}' => $companyName,
                '{petugas}' => 'Tim Layanan Pelanggan',
                '{alamat_perusahaan}' => $companyAddress,
                '{telepon_perusahaan}' => $companyPhone,
                '{email_perusahaan}' => $companyEmail,
                '{web_perusahaan}' => Setting::forCompany($companyId, 'company_website', Setting::get('company_website', 'viruzs.co.id')),
                '{website_perusahaan}' => Setting::forCompany($companyId, 'company_website', Setting::get('company_website', 'viruzs.co.id')),
            ]);
        }

        $sanitizedContent = SubscriptionTermsTemplate::sanitizeHtml($rawRendered);

        // Ringkasan tarif pelanggan (termasuk PPN jika berlaku)
        $customerSummary = null;
        $agreementPayload = null;
        if ($customer) {
            $basePrice = (float) ($customer->base_amount ?: ($customer->package?->price ?? 0));
            $globalTaxPpn = (float) Setting::forCompany($customer->company_id ?: null, 'tax_ppn', '0');
            $taxPpn = (float) ($customer->tax_ppn ?? $globalTaxPpn);
            $priceWithTax = $basePrice;
            if ($taxPpn > 0 && !in_array($customer->service_status, ['gratis', 'free_home'], true)) {
                $raw = $basePrice * (1 + ($taxPpn / 100));
                $rounded = (int) round($raw);
                $priceWithTax = (abs($rounded - round($rounded / 50) * 50) <= 1)
                    ? (int) (round($rounded / 50) * 50)
                    : $rounded;
            }

            $customerSummary = [
                'name' => $customer->name,
                'customer_code' => $customer->customer_code ?: '-',
                'package_name' => $customer->package?->name ?? 'Paket Layanan',
                'package_speed' => $customer->package?->speed_mbps
                    ? ($customer->package->speed_mbps . ' Mbps')
                    : ($customer->package?->speed ?? '-'),
                'monthly_fee' => $priceWithTax,
                'monthly_fee_formatted' => 'Rp ' . number_format($priceWithTax, 0, ',', '.'),
                'area' => $customer->areaModel?->name ?? $customer->area ?? '-',
                'activation_date' => $customer->activation_date
                    ? \Carbon\Carbon::parse($customer->activation_date)->translatedFormat('d M Y')
                    : null,
            ];

            $latestAgreement = CustomerAgreement::where('customer_id', $customer->id)
                ->latest('customer_signed_at')
                ->latest('id')
                ->first();

            if ($latestAgreement) {
                $stageLabel = match ($latestAgreement->stage) {
                    'booking' => 'Tahap Booking',
                    'survey' => 'Tahap Survey',
                    'installation' => 'Tahap Instalasi',
                    default => 'Perjanjian Berlangganan',
                };

                $signedSnapshot = !empty($latestAgreement->content_snapshot)
                    ? SubscriptionTermsTemplate::sanitizeHtml($latestAgreement->content_snapshot)
                    : null;

                $agreementPayload = [
                    'id' => $latestAgreement->id,
                    'agreement_number' => $latestAgreement->agreement_number,
                    'title' => $latestAgreement->title,
                    'stage' => $latestAgreement->stage,
                    'stage_label' => $stageLabel,
                    'status' => $latestAgreement->status ?: 'signed',
                    'customer_name' => $latestAgreement->customer_name,
                    'employee_name' => $latestAgreement->employee_name,
                    'signed_at' => $latestAgreement->customer_signed_at?->toIso8601String(),
                    'signed_at_formatted' => $latestAgreement->customer_signed_at
                        ? $latestAgreement->customer_signed_at->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB'
                        : null,
                    'has_signature' => !empty($latestAgreement->customer_signature),
                    'content_snapshot_html' => $signedSnapshot,
                    'print_url' => route('agreements.print', $latestAgreement->id),
                ];
            }
        }

        // Daftar heading pasal/bagian untuk quick-jump di UI
        $sections = [];
        if ($sanitizedContent !== '' && preg_match_all('/<h[1-4][^>]*>(.*?)<\/h[1-4]>/is', $sanitizedContent, $matches)) {
            foreach ($matches[1] as $idx => $headingHtml) {
                $label = trim(html_entity_decode(strip_tags($headingHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($label !== '') {
                    $sections[] = [
                        'index' => $idx,
                        'label' => $label,
                    ];
                }
            }
        }

        return response()->json([
            'title' => $template->title ?: 'Syarat & Ketentuan Berlangganan',
            'content_html' => $sanitizedContent,
            'sections' => $sections,
            'updated_at_formatted' => $template->updated_at
                ? $template->updated_at->timezone('Asia/Jakarta')->translatedFormat('d M Y')
                : now()->translatedFormat('d M Y'),
            'fallback_used' => $fallbackUsed,
            'company' => [
                'name' => $companyName,
                'address' => $companyAddress,
                'phone' => $companyPhone,
                'email' => $companyEmail,
            ],
            'customer' => $customerSummary,
            'agreement' => $agreementPayload,
        ]);
    }
}
