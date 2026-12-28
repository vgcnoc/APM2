<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\VoucherProfile;
use App\Models\Voucher;
use App\Models\Router;
use App\Models\ResellerBalanceRequest;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\Setting;
use App\Models\AffiliateCommission;
use App\Models\Customer;
use App\Services\AffiliateService;
use Carbon\Carbon;
use Illuminate\Support\Str;

class ResellerClientController extends Controller
{
    /**
     * Dapatkan data reseller atau inisialisasi otomatis untuk admin / role reseller.
     */
    private function getOrCreateReseller($user)
    {
        if (!$user) return null;

        $reseller = \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
        if (!$reseller && $user->customer) {
            $reseller = \App\Models\Reseller::withoutGlobalScopes()->where('customer_id', $user->customer->id)->first();
        }
        if (!$reseller) {
            $userRole = strtolower(trim((string) $user->role));
            $isAdmin = in_array($userRole, ['admin', 'superadmin', 'super admin', 'super-admin'])
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));
            if ($isAdmin || $userRole === 'reseller' || $userRole === 'biller' || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))) {
                $reseller = \App\Models\Reseller::withoutGlobalScopes()->firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'company_id' => $user->company_id ?: 1,
                        'customer_id' => $user->customer?->id ?? null,
                        'balance' => 0,
                        'tier' => $isAdmin ? 'master' : 'regular',
                        'is_active' => true,
                    ]
                );
            }
        }
        if ($reseller && $reseller->isMaster() && empty($reseller->referral_code)) {
            $reseller->update(['referral_code' => Reseller::generateReferralCode()]);
        }
        return $reseller;
    }

    private function logoutInactiveReseller(Request $request)
    {
        \Illuminate\Support\Facades\Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login', ['portal' => 'reseller'])->withErrors([
            'email' => 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.',
        ]);
    }

    private function resolvePortalCompanyId(?Reseller $reseller, $user = null): int
    {
        return (int) ($reseller?->company_id ?: ($user?->company_id ?: \App\Models\Role::resolveActiveCompanyId()));
    }

    private function resolvePortalCompany(?Reseller $reseller, $user = null): ?\App\Models\Company
    {
        return \App\Models\Company::findSafe($this->resolvePortalCompanyId($reseller, $user));
    }

    private function resolveOverrideFee(Reseller $reseller): float
    {
        $companyId = $this->resolvePortalCompanyId($reseller);
        return $reseller->override_fee !== null
            ? (float) $reseller->override_fee
            : (float) Setting::forCompany($companyId, 'master_reseller_override_fee', 500);
    }

    /**
     * Ambil konfigurasi skema fee loket pembayaran bulanan.
     * Default 'potong_paket': fee reseller (mis. Rp 2.500) dipotong langsung dari harga paket,
     * sehingga pelanggan membayar tepat sesuai tagihan tanpa tambahan biaya admin.
     */
    private function resolveBillerFeeConfig(?int $companyId = null): array
    {
        $mode = (string) Setting::forCompany($companyId, 'biller_fee_mode', 'potong_paket');
        if (!in_array($mode, ['potong_paket', 'tambah_admin'], true)) {
            $mode = 'potong_paket';
        }

        $defaultPackageFee = max(0, (int) Setting::forCompany($companyId, 'biller_default_package_fee', 2500));
        $configuredAdminFee = max(0, (int) Setting::forCompany($companyId, 'biller_admin_fee', 2500));

        return [
            'mode' => $mode,
            'default_package_fee' => $defaultPackageFee,
            'effective_admin_fee' => $mode === 'potong_paket' ? 0 : $configuredAdminFee,
        ];
    }

    /**
     * Hitung fee reseller untuk satu tagihan paket bulanan (otomatis fallback ke default Rp 2.500
     * jika paket berbayar belum diisi fee_reseller, serta aman tidak melebihi sisa tagihan).
     */
    private function resolvePackageResellerFee(?Customer $customer, float $invoiceRemaining, array $feeConfig): float
    {
        if ($invoiceRemaining <= 0) {
            return 0.0;
        }

        $rawPkgFee = (float) ($customer?->package?->fee_reseller ?? 0);
        $fee = $rawPkgFee > 0 ? $rawPkgFee : (float) ($feeConfig['default_package_fee'] ?? 2500);

        return min($invoiceRemaining, max(0.0, $fee));
    }

    private function applyTopUpInvoiceFilter($query): void
    {
        $query->where(function ($q) {
            $q->where('notes', 'like', '%top up%')
              ->orWhere('notes', 'like', '%isi saldo%')
              ->orWhere('notes', 'like', '%pembelian saldo%');
        });
    }

    private function applyKasbonInvoiceFilter($query): void
    {
        $query->where(function ($q) {
            $q->where('notes', 'like', '%kasbon%')
              ->orWhere(function ($sub) {
                  $sub->where(function ($inner) {
                      $inner->whereNull('notes')
                            ->orWhere(function ($nonTopUp) {
                                $nonTopUp->where('notes', 'not like', '%top up%')
                                    ->where('notes', 'not like', '%isi saldo%')
                                    ->where('notes', 'not like', '%pembelian saldo%');
                            });
                  });
              });
        });
    }

    private function isStaffTargetUser(?\App\Models\User $targetUser): bool
    {
        if (!$targetUser) {
            return false;
        }
        $staffRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'teknisi', 'teknisi-2', 'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'hrd & finance', 'keuangan'];
        $role = strtolower(trim((string) ($targetUser->role ?? '')));
        return $targetUser->email === 'admin@isp.local'
            || in_array($role, $staffRoles, true)
            || (method_exists($targetUser, 'hasAnyRole') && $targetUser->hasAnyRole($staffRoles));
    }

    /**
     * Cek apakah akun kemitraan reseller aktif dan tidak dalam status pending.
     */
    private function isResellerActive(?Reseller $reseller): bool
    {
        if (!$reseller || !$reseller->is_active) {
            return false;
        }

        return !in_array(strtolower(trim((string) ($reseller->status ?? 'active'))), ['pending', 'rejected', 'suspended'], true);
    }

    /**
     * Dapatkan nama tampilan reseller yang akurat (model Reseller tidak memiliki kolom name).
     */
    private function resolveResellerDisplayName(Reseller $reseller, $user = null): string
    {
        $reseller->loadMissing(['customer', 'user']);
        return trim((string) ($reseller->outlet_name ?: ''))
            ?: ($reseller->customer?->name ?: ($reseller->user?->name ?: ($user?->name ?: ('Reseller #' . $reseller->id))));
    }

    /**
     * Query dasar downline aktif milik Master Biller (bebas akun admin / staff / pending).
     */
    private function getActiveDownlinesQuery(Reseller $reseller)
    {
        $staffRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'teknisi', 'teknisi-2', 'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'hrd & finance', 'keuangan'];
        return $reseller->downlines()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'pending');
            })
            ->where(function ($q) use ($staffRoles) {
                $q->whereDoesntHave('user')
                  ->orWhereHas('user', function ($u) use ($staffRoles) {
                      $u->where('is_active', true)
                        ->whereNotIn('email', ['admin@isp.local'])
                        ->where(function ($rq) use ($staffRoles) {
                            $rq->whereNull('role')->orWhereNotIn('role', $staffRoles);
                        });
                  });
            });
    }

    /**
     * Dapatkan daftar downline aktif milik Master Biller (bebas akun admin / staff).
     */
    private function getDownlinesData(Reseller $reseller): array
    {
        if (!$reseller->isMaster()) {
            return [];
        }

        return $this->getActiveDownlinesQuery($reseller)
            ->with(['customer', 'user.area'])
            ->get()
            ->map(function ($d) {
                $partnerType = \App\Support\ResellerDepositPolicy::resolvePartnerType($d);
                return [
                    'id' => $d->id,
                    'name' => $d->outlet_name ?: ($d->customer?->name ?: $d->user?->name),
                    'email' => $d->user?->email ?: ($d->customer?->email ?: '-'),
                    'phone' => $d->customer?->phone ?: $d->user?->phone,
                    'address' => $d->customer?->address ?: ($d->user?->address ?: '-'),
                    'area_name' => $d->user?->area?->name ?: '-',
                    'partner_type' => $partnerType,
                    'partner_label' => \App\Support\ResellerDepositPolicy::resolvePartnerLabel($d),
                    'can_sell_vouchers' => $d->canSellVouchers(),
                    'can_pay_bills' => $d->canPayBills(),
                    'balance' => (float) $d->balance,
                    'created_at' => $d->created_at ? $d->created_at->translatedFormat('d M Y') : '-',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Total saldo jaringan binaan yang 100% sinkron dengan daftar Loket Binaan Aktif.
     */
    private function getActiveDownlinesTotalBalance(Reseller $reseller): float
    {
        if (!$reseller->isMaster()) {
            return 0.0;
        }

        return (float) $this->getActiveDownlinesQuery($reseller)->sum('balance');
    }

    /**
     * Query faktur saldo (Top Up & Kasbon) milik reseller, mendukung mitra mandiri (tanpa customer_id) maupun reseller pelanggan.
     */
    private function getResellerOwnInvoicesQuery(Reseller $reseller)
    {
        return Invoice::with('payments')
            ->where('is_reseller_balance', true)
            ->where(function ($q) use ($reseller) {
                $q->where('reseller_id', $reseller->id);
                if ($reseller->customer_id) {
                    $q->orWhere('customer_id', $reseller->customer_id);
                }
            });
    }

    /**
     * Dapatkan saluran pembayaran aktif untuk modal Top Up Saldo Mandiri.
     */
    private function getTopUpPaymentChannels($user, ?int $companyId = null, int $amount = 50000): array
    {
        $targetCompanyId = $companyId ?: $user?->company_id;
        try {
            $channels = app(\App\Services\PaymentGatewayService::class)->getAvailableChannels($targetCompanyId, max(10000, $amount));
            if (!empty($channels)) {
                return array_values(array_map(fn ($ch) => [
                    'id' => $ch['code'],
                    'name' => $ch['name'],
                    'desc' => $ch['description'] ?? 'Pembayaran otomatis',
                    'fee' => isset($ch['fee']) ? (int) $ch['fee'] : null,
                    'group' => $ch['group'] ?? null,
                ], $channels));
            }
        } catch (\Throwable $e) {
            // Fallback ke daftar standar
        }

        return [
            ['id' => 'QRIS', 'name' => 'QRIS', 'desc' => 'GoPay, OVO, Dana, ShopeePay, BCA/BRI/Mandiri QR'],
            ['id' => 'BCAVA', 'name' => 'BCA Virtual Account', 'desc' => 'Transfer Otomatis Bank BCA'],
            ['id' => 'BRIVA', 'name' => 'BRI Virtual Account', 'desc' => 'Transfer Otomatis Bank BRI'],
            ['id' => 'BNIVA', 'name' => 'BNI Virtual Account', 'desc' => 'Transfer Otomatis Bank BNI'],
            ['id' => 'MANDIRIVA', 'name' => 'Mandiri Virtual Account', 'desc' => 'Transfer Otomatis Bank Mandiri'],
        ];
    }

    /**
     * Dapatkan daftar seluruh sub-reseller yang berhak menerima transfer saldo modal dari Master Biller.
     * Secara ketat mengecualikan akun Super Admin, Admin, dan Staf.
     */
    private function getAllResellersForTransfer(Reseller $reseller): array
    {
        if (!$reseller->isMaster()) {
            return [];
        }

        $staffRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'teknisi', 'teknisi-2', 'cs', 'finance', 'manager', 'dispatcher', 'auditor', 'management', 'hrd', 'hrd & finance', 'keuangan'];

        return Reseller::with(['customer', 'user'])
            ->where('id', '!=', $reseller->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'pending');
            })
            ->where(function ($q) {
                $q->whereNull('tier')->orWhere('tier', '!=', 'master');
            })
            ->where(function ($q) use ($staffRoles) {
                $q->whereDoesntHave('user')
                  ->orWhereHas('user', function ($u) use ($staffRoles) {
                      $u->where('is_active', true)
                        ->whereNotIn('email', ['admin@isp.local'])
                        ->where(function ($rq) use ($staffRoles) {
                            $rq->whereNull('role')->orWhereNotIn('role', $staffRoles);
                        });
                  });
            })
            ->where(function ($q) use ($reseller) {
                $q->where('parent_id', $reseller->id)->orWhereNull('parent_id');
            })
            ->get()
            ->reject(fn ($r) => $this->isStaffTargetUser($r->user))
            ->map(function ($r) use ($reseller) {
                $pType = \App\Support\ResellerDepositPolicy::resolvePartnerType($r);
                return [
                    'id' => $r->id,
                    'name' => $this->resolveResellerDisplayName($r),
                    'phone' => $r->customer?->phone ?: $r->user?->phone,
                    'balance' => (float) $r->balance,
                    'parent_id' => $r->parent_id,
                    'is_downline' => (int) $r->parent_id === (int) $reseller->id,
                    'partner_type' => $pType,
                    'partner_label' => \App\Support\ResellerDepositPolicy::getLabel($pType),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Display the reseller dashboard.
     */
    public function dashboard(Request $request)
    {
        $user = auth()->user();
        
        // Find or create reseller
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller) {
            if ($user->customer) {
                return redirect()->route('customer-area.dashboard');
            }
            return redirect()->route('dashboard')->with('error', 'Akun Anda tidak memiliki hak akses sebagai reseller.');
        }

        if (!$this->isResellerActive($reseller)) {
            return $this->logoutInactiveReseller($request);
        }

        // Sinkronkan status voucher yang masa aktifnya sudah habis agar tombol Perpanjang langsung tersedia
        VoucherController::checkAndExpireVouchers();

        $vouchers = Voucher::where('reseller_id', $reseller->id)
            ->with('profile')
            ->latest()
            ->paginate(10);

        // Tandai voucher yang sedang memiliki sesi aktif (online) di RADIUS agar reseller bisa langsung Kick jika nyangkut
        $pageUsernames = $vouchers->getCollection()
            ->flatMap(fn ($v) => array_filter([$v->username, $v->code]))
            ->unique()
            ->values()
            ->all();

        $onlineSet = [];
        if (!empty($pageUsernames)) {
            try {
                $activeRows = \App\Models\Radius\RadAcct::whereIn('username', $pageUsernames)
                    ->whereNull('acctstoptime')
                    ->pluck('username')
                    ->all();
                foreach ($activeRows as $u) {
                    $onlineSet[strtolower(trim((string) $u))] = true;
                }
            } catch (\Throwable $e) {
                $onlineSet = [];
            }
        }

        $vouchers->getCollection()->transform(function ($v) use ($onlineSet) {
            $uKey = strtolower(trim((string) ($v->username ?? '')));
            $cKey = strtolower(trim((string) ($v->code ?? '')));
            $v->is_online = isset($onlineSet[$uKey]) || isset($onlineSet[$cKey]);
            return $v;
        });

        $profiles = VoucherProfile::allowedForResellerUser($user);

        // Hitung Total Pemasukan & Margin hanya dari voucher yang BENAR-BENAR TERPAKAI/TERJUAL (status=used atau used_at terisi)
        // Gunakan snapshot sell_price & fee_reseller di tabel vouchers jika ada agar histori tidak berubah saat tarif profil diedit
        $soldVouchersBase = Voucher::where('vouchers.reseller_id', $reseller->id)
            ->where('vouchers.is_free', false)
            ->where(function ($q) {
                $q->where('vouchers.status', 'used')
                  ->orWhereNotNull('vouchers.used_at');
            })
            ->join('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id');

        $income = (float) (clone $soldVouchersBase)
            ->selectRaw('COALESCE(SUM(COALESCE(vouchers.sell_price, voucher_profiles.price)), 0) as total')
            ->value('total');

        $totalMargin = (float) (clone $soldVouchersBase)
            ->selectRaw('COALESCE(SUM(COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)), 0) as total')
            ->value('total');

        // Hitung jumlah voucher yang masih di stok (tersedia)
        $availableCount = Voucher::where('reseller_id', $reseller->id)
            ->where('status', 'available')
            ->count();

        $kasbonQuery = $this->getResellerOwnInvoicesQuery($reseller)
            ->whereIn('status', ['unpaid', 'partial', 'overdue']);
        $this->applyKasbonInvoiceFilter($kasbonQuery);
        $kasbonInvoices = $kasbonQuery->latest('due_date')->get();

        $totalUnpaidKasbon = (float) $kasbonInvoices->sum(function ($inv) {
            $verifiedPaid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0, $inv->amount - $verifiedPaid);
        });

        $unpaidKasbonInvoices = $kasbonInvoices->map(function ($inv) {
            $verifiedPaid = $inv->payments->where('status', 'verified')->sum('amount');
            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'issued_date' => $inv->issued_date ? Carbon::parse($inv->issued_date)->translatedFormat('d M Y') : '-',
                'due_date' => $inv->due_date ? Carbon::parse($inv->due_date)->translatedFormat('d M Y') : '-',
                'amount' => (float) $inv->amount,
                'remaining' => max(0, (float) ($inv->amount - $verifiedPaid)),
                'status' => $inv->status,
                'notes' => $inv->notes,
            ];
        })->values()->all();

        $resellerCompanyId = $this->resolvePortalCompanyId($reseller, $user);
        $portalCompany = $this->resolvePortalCompany($reseller, $user);
        $affiliatesAllowed = !$portalCompany || $portalCompany->is_holding || $portalCompany->hasModule('affiliates');
        $vouchersAllowed = !$portalCompany || $portalCompany->is_holding || $portalCompany->hasModule('vouchers');

        $affiliateSummary = null;
        if ($affiliatesAllowed && AffiliateService::canAccessPortal($user)) {
            $affiliateProfile = AffiliateService::ensureAffiliateProfile($user);
            $affiliateSettings = AffiliateService::getSettings($resellerCompanyId);
            $bookedCustomersCount = Customer::where('sales_id', $user->id)->count();
            $activeAffiliateCustomersCount = Customer::where('sales_id', $user->id)
                ->where('status', 'active')
                ->notPureReseller()
                ->count();
            $totalEarnedCommission = (float) AffiliateCommission::where('affiliate_id', $user->id)
                ->whereIn('status', ['pending', 'approved', 'paid', 'payroll'])
                ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('clawback_booking', 'clawback_survey', 'clawback_monthly') THEN -ABS(amount) ELSE amount END), 0) AS total")
                ->value('total');

            $downlineStats = AffiliateService::getQuickDownlinesSummary($user, $resellerCompanyId);
            $uplineProfile = $affiliateProfile->upline_id
                ? \App\Models\AffiliateProfile::with('user:id,name')->where('user_id', $affiliateProfile->upline_id)->first()
                : null;
            $uplineUser = $uplineProfile?->user ?: ($affiliateProfile->upline_id ? \App\Models\User::find($affiliateProfile->upline_id, ['id', 'name']) : null);

            $affiliateSummary = [
                'status' => $affiliateProfile->status ?? 'active',
                'is_profile_active' => ($affiliateProfile->status ?? 'active') === 'active',
                'referral_code' => $affiliateProfile->referral_code,
                'register_affiliate_url' => url('/register-affiliate?ref=' . urlencode((string) $affiliateProfile->referral_code)),
                'upline_name' => $uplineUser?->name,
                'upline_referral_code' => $uplineProfile?->referral_code,
                'balance' => (float) $affiliateProfile->balance,
                'total_earned' => $totalEarnedCommission,
                'booked_count' => $bookedCustomersCount,
                'active_count' => $activeAffiliateCustomersCount,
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
            ];
        }

        $resellerMinDeposit = \App\Support\ResellerDepositPolicy::getResellerMinDeposit($resellerCompanyId);
        $billerMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerMinDeposit($resellerCompanyId);
        $masterBillerRepeatMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerRepeatMinDeposit($resellerCompanyId);
        $masterDepositMeta = \App\Support\ResellerDepositPolicy::getMasterBillerDepositMeta($reseller, $resellerCompanyId);
        $partnerType = \App\Support\ResellerDepositPolicy::resolvePartnerType($reseller);
        $partnerLabel = \App\Support\ResellerDepositPolicy::getLabel($partnerType, $resellerCompanyId);
        $partnerTypes = \App\Support\ResellerDepositPolicy::getAllTypesConfig($resellerCompanyId);
        $minDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($reseller, $resellerCompanyId);
        $maxDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMax($reseller);
        $topupPresets = \App\Support\ResellerDepositPolicy::getPresetAmounts($reseller->isMaster(), $minDeposit, $maxDeposit);

        $masterTransferFeeConfig = \App\Support\ResellerDepositPolicy::getMasterTransferFeeConfig($resellerCompanyId);
        $benefitBanner = \App\Support\ResellerDepositPolicy::getBenefitBannerConfig($reseller, $resellerCompanyId);
        $voucherPolicyNotice = \App\Support\ResellerDepositPolicy::getVoucherPolicyNotice($resellerCompanyId);
        $loginNonce = (string) $request->session()->get('reseller_login_nonce', '');
        if ($loginNonce === '') {
            $loginNonce = (string) \Illuminate\Support\Str::uuid();
            $request->session()->put('reseller_login_nonce', $loginNonce);
        }
        $voucherPolicyNotice['login_nonce'] = $loginNonce;
        $officialCredential = \App\Support\ResellerDepositPolicy::buildOfficialCredential($reseller);
        $totalOverrideRoyalty = $reseller->isMaster()
            ? (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('reference_id', 'like', 'OVR-%')->sum('amount')
            : 0.0;
        $totalTransferFee = $reseller->isMaster()
            ? (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('reference_id', 'like', 'TRF-FEE-%')->sum('amount')
            : 0.0;

        $portalAreas = $reseller->isMaster()
            ? \App\Models\Area::withoutGlobalScopes()
                ->where(function ($q) use ($resellerCompanyId) {
                    $q->where('company_id', $resellerCompanyId);
                    if ($resellerCompanyId === 1) {
                        $q->orWhereNull('company_id');
                    }
                })
                ->orderBy('name')
                ->get(['id', 'name'])
            : [];

        return Inertia::render('ClientArea/Dashboard', [
            'reseller' => $reseller->load(['customer', 'user', 'master.customer', 'master.user']),
            'is_master' => $reseller->isMaster(),
            'partner_type' => $partnerType,
            'partner_label' => $partnerLabel,
            'partner_types' => $partnerTypes,
            'benefit_banner' => $benefitBanner,
            'voucher_policy_notice' => $voucherPolicyNotice,
            'official_credential' => $officialCredential,
            'can_sell_vouchers' => $reseller->canSellVouchers() && $vouchersAllowed,
            'can_pay_bills' => $reseller->canPayBills(),
            'vouchers_module_allowed' => $vouchersAllowed,
            'areas' => $portalAreas,
            'affiliate_summary' => $affiliateSummary,
            'downlines' => $this->getDownlinesData($reseller),
            'total_downlines_balance' => $this->getActiveDownlinesTotalBalance($reseller),
            'total_override_royalty' => $totalOverrideRoyalty,
            'total_transfer_fee' => $totalTransferFee,
            'master_transfer_fee_config' => $masterTransferFeeConfig,
            'min_deposit' => $minDeposit,
            'max_deposit' => $maxDeposit,
            'reseller_min_deposit' => $resellerMinDeposit,
            'biller_min_deposit' => $billerMinDeposit,
            'master_biller_repeat_min_deposit' => $masterBillerRepeatMinDeposit,
            'master_deposit_meta' => $masterDepositMeta,
            'topup_presets' => $topupPresets,
            'override_fee_amount' => $this->resolveOverrideFee($reseller),
            'all_resellers_for_transfer' => $this->getAllResellersForTransfer($reseller),
            'payment_channels' => $this->getTopUpPaymentChannels($user, $resellerCompanyId, $minDeposit),
            'vouchers' => $vouchers,
            'profiles' => $profiles,
            'income' => $income,
            'total_margin' => $totalMargin,
            'available_count' => $availableCount,
            'total_unpaid_kasbon' => $totalUnpaidKasbon,
            'unpaid_kasbon_invoices' => $unpaidKasbonInvoices,
        ]);
    }

    /**
     * Tampilkan halaman Tagihan & Kasbon untuk Reseller.
     */
    public function billing(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller) {
            if ($user->customer) {
                return redirect()->route('customer-area.billing');
            }
            return redirect()->route('dashboard')->with('error', 'Akun Anda tidak memiliki hak akses sebagai reseller.');
        }

        if (!$this->isResellerActive($reseller)) {
            return $this->logoutInactiveReseller($request);
        }

        $invoicesQuery = $this->getResellerOwnInvoicesQuery($reseller);

        if ($request->filled('type')) {
            if ($request->type === 'kasbon') {
                $this->applyKasbonInvoiceFilter($invoicesQuery);
            } elseif ($request->type === 'topup') {
                $this->applyTopUpInvoiceFilter($invoicesQuery);
            }
        }

        if ($request->filled('status')) {
            if ($request->status === 'unpaid') {
                $invoicesQuery->whereIn('status', ['unpaid', 'partial', 'overdue']);
            } elseif ($request->status === 'paid') {
                $invoicesQuery->where('status', 'paid');
            }
        }

        $invoices = $invoicesQuery->latest('id')->paginate(10, ['*'], 'page')->withQueryString();

        // Hitung total kasbon belum lunas (termasuk untuk mitra mandiri tanpa customer_id)
        $kasbonInvoicesQuery = $this->getResellerOwnInvoicesQuery($reseller)
            ->whereIn('status', ['unpaid', 'partial', 'overdue']);
        $this->applyKasbonInvoiceFilter($kasbonInvoicesQuery);
        $kasbonInvoices = $kasbonInvoicesQuery->get();

        $totalUnpaidKasbon = (float) $kasbonInvoices->sum(function ($inv) {
            $verifiedPaid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0, $inv->amount - $verifiedPaid);
        });

        // Riwayat Mutasi Saldo & Royalti (ResellerTransaction) untuk transparansi pembukuan mitra
        $txQuery = ResellerTransaction::where('reseller_id', $reseller->id)->latest('id');
        $txType = (string) $request->input('tx_type', '');
        if ($txType === 'credit') {
            $txQuery->where('type', 'credit');
        } elseif ($txType === 'debit') {
            $txQuery->where('type', 'debit');
        } elseif ($txType === 'royalty') {
            $txQuery->where(function ($q) {
                $q->where('reference_id', 'like', 'OVR-%')
                  ->orWhere('reference_id', 'like', 'TRF-FEE-%');
            });
        } elseif ($txType === 'transfer') {
            $txQuery->where('reference_id', 'like', 'TRF-%');
        }
        $transactions = $txQuery->paginate(15, ['*'], 'tx_page')->withQueryString();

        $totalRoyalty = (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('reference_id', 'like', 'OVR-%')->sum('amount');
        $totalTransferFee = (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('reference_id', 'like', 'TRF-FEE-%')->sum('amount');
        $txSummary = [
            'total_credit' => (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('type', 'credit')->sum('amount'),
            'total_debit' => (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('type', 'debit')->sum('amount'),
            'total_royalty' => $totalRoyalty,
            'total_transfer_fee' => $totalTransferFee,
            'total_master_bonus' => $totalRoyalty + $totalTransferFee,
            'total_count' => (int) ResellerTransaction::where('reseller_id', $reseller->id)->count(),
        ];

        $resellerCompanyId = $this->resolvePortalCompanyId($reseller, $user);
        $portalCompany = $this->resolvePortalCompany($reseller, $user);
        $vouchersAllowed = !$portalCompany || $portalCompany->is_holding || $portalCompany->hasModule('vouchers');
        $masterTransferFeeConfig = \App\Support\ResellerDepositPolicy::getMasterTransferFeeConfig($resellerCompanyId);

        $resellerMinDeposit = \App\Support\ResellerDepositPolicy::getResellerMinDeposit($resellerCompanyId);
        $billerMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerMinDeposit($resellerCompanyId);
        $masterBillerRepeatMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerRepeatMinDeposit($resellerCompanyId);
        $masterDepositMeta = \App\Support\ResellerDepositPolicy::getMasterBillerDepositMeta($reseller, $resellerCompanyId);
        $partnerType = \App\Support\ResellerDepositPolicy::resolvePartnerType($reseller);
        $partnerLabel = \App\Support\ResellerDepositPolicy::getLabel($partnerType, $resellerCompanyId);
        $partnerTypes = \App\Support\ResellerDepositPolicy::getAllTypesConfig($resellerCompanyId);
        $minDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($reseller, $resellerCompanyId);
        $maxDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMax($reseller);
        $topupPresets = \App\Support\ResellerDepositPolicy::getPresetAmounts($reseller->isMaster(), $minDeposit, $maxDeposit);

        return Inertia::render('ClientArea/Billing', [
            'reseller' => $reseller->load(['customer', 'user', 'master.customer', 'master.user']),
            'is_master' => $reseller->isMaster(),
            'partner_type' => $partnerType,
            'partner_label' => $partnerLabel,
            'partner_types' => $partnerTypes,
            'can_sell_vouchers' => $reseller->canSellVouchers() && $vouchersAllowed,
            'can_pay_bills' => $reseller->canPayBills(),
            'downlines' => $this->getDownlinesData($reseller),
            'total_downlines_balance' => $this->getActiveDownlinesTotalBalance($reseller),
            'total_override_royalty' => $reseller->isMaster() ? $txSummary['total_royalty'] : 0,
            'total_transfer_fee' => $reseller->isMaster() ? $txSummary['total_transfer_fee'] : 0,
            'master_transfer_fee_config' => $masterTransferFeeConfig,
            'min_deposit' => $minDeposit,
            'max_deposit' => $maxDeposit,
            'reseller_min_deposit' => $resellerMinDeposit,
            'biller_min_deposit' => $billerMinDeposit,
            'master_biller_repeat_min_deposit' => $masterBillerRepeatMinDeposit,
            'master_deposit_meta' => $masterDepositMeta,
            'topup_presets' => $topupPresets,
            'override_fee_amount' => $this->resolveOverrideFee($reseller),
            'all_resellers_for_transfer' => $this->getAllResellersForTransfer($reseller),
            'payment_channels' => $this->getTopUpPaymentChannels($user, $resellerCompanyId, $minDeposit),
            'invoices' => $invoices,
            'transactions' => $transactions,
            'tx_summary' => $txSummary,
            'total_unpaid_kasbon' => $totalUnpaidKasbon,
            'filters' => $request->only(['tab', 'type', 'status', 'tx_type']),
        ]);
    }

    /**
     * Generate vouchers for the reseller.
     */
    public function generateVouchers(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        
        if (!$reseller) {
            return redirect()->back()->with('error', 'Akun Anda tidak memiliki hak akses sebagai reseller.');
        }

        if (!$this->isResellerActive($reseller)) {
            return redirect()->back()->with('error', 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.');
        }

        if (!$reseller->canSellVouchers()) {
            return redirect()->back()->with('error', 'Layanan penjualan voucher hotspot belum dibuka untuk akun Anda.');
        }

        $portalCompany = $this->resolvePortalCompany($reseller, $user);
        if ($portalCompany && !$portalCompany->is_holding && !$portalCompany->hasModule('vouchers')) {
            return redirect()->back()->with('error', 'Modul Sistem Hotspot & Voucher belum diaktifkan untuk perusahaan Anda.');
        }

        $validated = $request->validate([
            'profile_id' => 'required|exists:voucher_profiles,id',
            'qty' => 'required|integer|min:1|max:100',
            'combination' => 'nullable|string|in:alphanumeric,alphanumeric_lower,alphanumeric_mixed,numeric,alpha,alpha_lower,clean_readable,clean_readable_lower,consonant_vowel,words_numeric',
        ]);

        $profile = VoucherProfile::where('is_customer_free', false)->findOrFail($validated['profile_id']);
        if ((float) $profile->price <= 0) {
            return redirect()->back()->withErrors([
                'error' => 'Paket voucher gratis tidak dapat di-generate melalui portal reseller.'
            ]);
        }
        
        // Validasi hak akses profil voucher reseller (pivot + fallback allowed_voucher_profile_ids)
        if (!VoucherProfile::isAllowedForResellerUser($user, (int) $profile->id)) {
            return redirect()->back()->withErrors([
                'error' => "Akun Anda tidak memiliki hak akses untuk menjual profil voucher '{$profile->name}'."
            ]);
        }
        
        // Logika Pemotongan Saldo Reseller (Harga Modal):
        // Harga Modal Reseller = Harga Jual - Fee/Margin Reseller
        // Contoh: Harga Jual Rp 3.000, Fee Rp 1.000 -> Modal Rp 2.000
        $sellPrice = (float) $profile->price;
        $margin = (float) ($profile->fee_reseller ?? 0);
        $costPerVoucher = max(0, $sellPrice - $margin);
        $totalCost = $costPerVoucher * $validated['qty'];
        $totalProfit = $margin * $validated['qty'];
        
        if ($reseller->balance < $totalCost) {
            return redirect()->back()->withErrors([
                'error' => 'Saldo Anda tidak mencukupi untuk generate ' . $validated['qty'] . ' voucher. Butuh saldo Rp ' . number_format($totalCost, 0, ',', '.') . ' (Modal Rp ' . number_format($costPerVoucher, 0, ',', '.') . '/voucher). Saldo Anda saat ini: Rp ' . number_format($reseller->balance, 0, ',', '.')
            ]);
        }

        $combination = $validated['combination'] ?? 'alphanumeric';
        
        $generateString = function($len, $comb) {
            switch ($comb) {
                case 'numeric':
                    $chars = '0123456789';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 10) + 1))), 0, $len);
                case 'alpha':
                    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 26) + 1))), 0, $len);
                case 'alpha_lower':
                    $chars = 'abcdefghijklmnopqrstuvwxyz';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 26) + 1))), 0, $len);
                case 'alphanumeric_lower':
                    $chars = '23456789abcdefghijklmnopqrstuvwxyz';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 34) + 1))), 0, $len);
                case 'alphanumeric_mixed':
                    $chars = '23456789abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 56) + 1))), 0, $len);
                case 'clean_readable':
                    $chars = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 31) + 1))), 0, $len);
                case 'clean_readable_lower':
                    $chars = '23456789abcdefghjkmnpqrstuvwxyz';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 31) + 1))), 0, $len);
                case 'words_numeric':
                    $words = ['KOPI', 'CERIA', 'MAJU', 'SUKSES', 'KILAT', 'SUPER', 'MANTAP', 'HEBAT', 'BINTANG', 'PINTAR', 'BERKAH', 'JAYA', 'CEPAT', 'ASIK', 'NET', 'HOT', 'SPEED'];
                    $word = $words[array_rand($words)];
                    $numLen = max(2, $len - strlen($word));
                    if ($numLen < 2) {
                        $word = substr($word, 0, max(2, $len - 2));
                        $numLen = $len - strlen($word);
                    }
                    $num = '';
                    for ($k = 0; $k < $numLen; $k++) {
                        $num .= mt_rand(0, 9);
                    }
                    return substr($word . $num, 0, $len);
                case 'consonant_vowel':
                    $consonants = 'BCDFGHJKLMNPQRSTVWXYZ';
                    $vowels = 'AEU';
                    $res = '';
                    $numDigits = max(2, (int)floor($len / 3));
                    $charLen = max(2, $len - $numDigits);
                    for ($k = 0; $k < $charLen; $k++) {
                        $pool = ($k % 2 === 0) ? $consonants : $vowels;
                        $res .= $pool[mt_rand(0, strlen($pool) - 1)];
                    }
                    for ($k = 0; $k < $numDigits; $k++) {
                        $res .= mt_rand(0, 9);
                    }
                    return substr($res, 0, $len);
                case 'alphanumeric':
                default:
                    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
                    return substr(str_shuffle(str_repeat($chars, max(2, (int)ceil($len / 32) + 1))), 0, $len);
            }
        };

        $sessionCompanyId = session('active_company_id');
        $activeCompanyId = (int) (
            $reseller->company_id
            ?? $profile->company_id
            ?? $user->company_id
            ?? (($sessionCompanyId && $sessionCompanyId !== 'all') ? (int) $sessionCompanyId : 1)
        );
        $radiusService = app(\App\Services\RadiusService::class);

        $vouchers = [];
        $batchCodes = [];
        $now = now();
        for ($i = 0; $i < $validated['qty']; $i++) {
            $code = $generateString(6, $combination);
            if (!in_array($combination, ['alphanumeric_lower', 'alpha_lower', 'clean_readable_lower', 'alphanumeric_mixed'])) {
                $code = strtoupper($code);
            }

            $attempts = 0;
            while ((isset($batchCodes[$code]) || $radiusService->isUsernameTakenAcrossSystem($code)) && $attempts < 30) {
                $code = $generateString(6, $combination);
                if (!in_array($combination, ['alphanumeric_lower', 'alpha_lower', 'clean_readable_lower', 'alphanumeric_mixed'])) {
                    $code = strtoupper($code);
                }
                $attempts++;
            }
            if (isset($batchCodes[$code]) || $radiusService->isUsernameTakenAcrossSystem($code)) {
                return redirect()->back()->withErrors(['error' => 'Gagal menghasilkan kode voucher unik. Silakan coba lagi.']);
            }
            $batchCodes[$code] = true;

            $vouchers[] = [
                'company_id' => $activeCompanyId,
                'voucher_profile_id' => $profile->id,
                'sell_price' => $sellPrice,
                'fee_reseller' => $margin,
                'reseller_id' => $reseller->id,
                'code' => $code,
                'username' => $code,
                'password' => $code,
                'status' => 'available',
                'is_free' => false,
                'payment_method' => 'balance',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        try {
            \DB::transaction(function () use ($reseller, $totalCost, $costPerVoucher, $margin, $validated, $profile, $vouchers) {
                $lockedReseller = \App\Models\Reseller::withoutGlobalScopes()->lockForUpdate()->find($reseller->id);
                if ($lockedReseller->balance < $totalCost) {
                    throw new \Exception('Saldo Anda tidak mencukupi untuk generate ' . $validated['qty'] . ' voucher.');
                }

                $lockedReseller->balance -= $totalCost;
                $lockedReseller->save();

                \App\Models\ResellerTransaction::create([
                    'reseller_id' => $lockedReseller->id,
                    'type' => 'debit',
                    'amount' => $totalCost,
                    'description' => "Pembelian {$validated['qty']} Voucher {$profile->name} (Modal: Rp " . number_format($costPerVoucher, 0, ',', '.') . "/voucher, Margin: Rp " . number_format($margin, 0, ',', '.') . "/voucher)",
                    'reference_id' => 'VOUCHER-CLIENT-GEN',
                ]);

                foreach (array_chunk($vouchers, 100) as $chunk) {
                    Voucher::insert($chunk);
                }
            });
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => $e->getMessage()]);
        }

        // Sync ke VizBillRadius (gunakan withoutGlobalScopes agar aman lintas company_id)
        $createdVouchers = Voucher::withoutGlobalScopes()
            ->where('company_id', $activeCompanyId)
            ->whereIn('code', array_keys($batchCodes))
            ->get();
        try {
            $radiusService->ensureVoucherProfileGroupSynced($profile);
            $radiusService->syncVouchers($createdVouchers);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Radius sync error in client generator: " . $e->getMessage());
        }

        return redirect()->back()->with('success', $validated['qty'] . ' Voucher berhasil digenerate. Saldo terpotong Rp ' . number_format($totalCost, 0, ',', '.') . ' (Modal Rp ' . number_format($costPerVoucher, 0, ',', '.') . '/voucher, Estimasi Keuntungan Rp ' . number_format($totalProfit, 0, ',', '.') . ').');
    }

    /**
     * Tampilkan halaman Loket Pembayaran (Biller) Reseller.
     */
    public function biller(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller) {
            if ($user->customer) {
                return redirect()->route('customer-area.dashboard');
            }
            return redirect()->route('dashboard')->with('error', 'Akun Anda tidak memiliki hak akses sebagai reseller.');
        }

        if (!$this->isResellerActive($reseller)) {
            return $this->logoutInactiveReseller($request);
        }

        if (!$reseller->canPayBills()) {
            return redirect()->route('client-area.dashboard')->with('error', 'Layanan loket pembayaran tagihan internet belum dibuka untuk akun Anda.');
        }

        // Ambil riwayat pembayaran internet pelanggan yang diproses oleh reseller ini
        $recentPayments = \App\Models\Payment::with(['customer.package', 'customer.areaModel', 'invoice'])
            ->where('payment_method', 'reseller_balance')
            ->where('collected_by', $user->id)
            ->latest('payment_date')
            ->latest('id')
            ->paginate(10);

        // Hitung total transaksi loket yang sudah diproses oleh reseller ini
        $totalTransactionsAmount = (float) \App\Models\Payment::where('payment_method', 'reseller_balance')
            ->where('collected_by', $user->id)
            ->where('status', 'verified')
            ->sum('amount');

        $totalTransactionsCount = \App\Models\Payment::where('payment_method', 'reseller_balance')
            ->where('collected_by', $user->id)
            ->where('status', 'verified')
            ->count();

        $resellerCompanyId = $this->resolvePortalCompanyId($reseller, $user);
        $portalCompany = $this->resolvePortalCompany($reseller, $user);
        $vouchersAllowed = !$portalCompany || $portalCompany->is_holding || $portalCompany->hasModule('vouchers');
        $feeConfig = $this->resolveBillerFeeConfig($resellerCompanyId);

        // Hitung total keuntungan tunai / fee reseller yang didapatkan reseller dari loket internet
        $totalFeeProfit = (float) \App\Models\Payment::with('customer.package')
            ->where('payment_method', 'reseller_balance')
            ->where('collected_by', $user->id)
            ->where('status', 'verified')
            ->get()
            ->sum(function ($p) use ($feeConfig) {
                if (preg_match('/Fee:\s*Rp\s*([0-9\.]+)/i', (string) ($p->notes ?? ''), $m)) {
                    return (float) str_replace('.', '', $m[1]);
                }
                return $this->resolvePackageResellerFee($p->customer, (float) $p->amount, $feeConfig);
            });

        $resellerMinDeposit = \App\Support\ResellerDepositPolicy::getResellerMinDeposit($resellerCompanyId);
        $billerMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerMinDeposit($resellerCompanyId);
        $masterBillerRepeatMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerRepeatMinDeposit($resellerCompanyId);
        $masterDepositMeta = \App\Support\ResellerDepositPolicy::getMasterBillerDepositMeta($reseller, $resellerCompanyId);
        $partnerType = \App\Support\ResellerDepositPolicy::resolvePartnerType($reseller);
        $partnerLabel = \App\Support\ResellerDepositPolicy::getLabel($partnerType, $resellerCompanyId);
        $partnerTypes = \App\Support\ResellerDepositPolicy::getAllTypesConfig($resellerCompanyId);
        $minDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($reseller, $resellerCompanyId);
        $maxDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMax($reseller);
        $topupPresets = \App\Support\ResellerDepositPolicy::getPresetAmounts($reseller->isMaster(), $minDeposit, $maxDeposit);

        return Inertia::render('ClientArea/Biller', [
            'reseller' => $reseller->load(['customer', 'user', 'master.customer', 'master.user']),
            'is_master' => $reseller->isMaster(),
            'partner_type' => $partnerType,
            'partner_label' => $partnerLabel,
            'partner_types' => $partnerTypes,
            'can_sell_vouchers' => $reseller->canSellVouchers() && $vouchersAllowed,
            'can_pay_bills' => $reseller->canPayBills(),
            'downlines' => $this->getDownlinesData($reseller),
            'total_downlines_balance' => $this->getActiveDownlinesTotalBalance($reseller),
            'total_override_royalty' => $reseller->isMaster() ? (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('reference_id', 'like', 'OVR-%')->sum('amount') : 0,
            'total_transfer_fee' => $reseller->isMaster() ? (float) ResellerTransaction::where('reseller_id', $reseller->id)->where('reference_id', 'like', 'TRF-FEE-%')->sum('amount') : 0,
            'master_transfer_fee_config' => \App\Support\ResellerDepositPolicy::getMasterTransferFeeConfig($resellerCompanyId),
            'min_deposit' => $minDeposit,
            'max_deposit' => $maxDeposit,
            'reseller_min_deposit' => $resellerMinDeposit,
            'biller_min_deposit' => $billerMinDeposit,
            'master_biller_repeat_min_deposit' => $masterBillerRepeatMinDeposit,
            'master_deposit_meta' => $masterDepositMeta,
            'topup_presets' => $topupPresets,
            'biller_fee_mode' => $feeConfig['mode'],
            'biller_default_fee' => $feeConfig['default_package_fee'],
            'biller_admin_fee' => $feeConfig['effective_admin_fee'],
            'override_fee_amount' => $this->resolveOverrideFee($reseller),
            'all_resellers_for_transfer' => $this->getAllResellersForTransfer($reseller),
            'payment_channels' => $this->getTopUpPaymentChannels($user, $resellerCompanyId, $minDeposit),
            'recentPayments' => $recentPayments,
            'totalTransactionsAmount' => $totalTransactionsAmount,
            'totalTransactionsCount' => $totalTransactionsCount,
            'total_fee_profit' => $totalFeeProfit,
        ]);
    }

    /**
     * Cari pelanggan dan invoice internet tertunggak untuk loket pembayaran.
     */
    public function searchCustomer(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller || !$this->isResellerActive($reseller) || !$reseller->canPayBills()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses ke fitur pencarian loket pembayaran.',
                'customers' => [],
            ], 403);
        }

        $rawQ = $request->input('q', '');
        $query = is_scalar($rawQ) ? trim((string) $rawQ) : '';
        if (strlen($query) < 2) {
            return response()->json(['success' => true, 'customers' => []]);
        }

        $customers = \App\Models\Customer::with(['package', 'areaModel'])
            ->excludeTerminatedAndPencabutan()
            ->excludeActiveCuti()
            ->where(function ($q) use ($query) {
                $q->where('customer_code', 'like', "%{$query}%")
                  ->orWhere('name', 'like', "%{$query}%")
                  ->orWhere('phone', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get();

        $feeConfig = $this->resolveBillerFeeConfig();

        $result = $customers->map(function ($cust) use ($feeConfig) {
            $rawPkgFee = (float) ($cust->package?->fee_reseller ?? 0);
            $packageFee = $rawPkgFee > 0 ? $rawPkgFee : (float) $feeConfig['default_package_fee'];

            // Ambil invoice internet bulanan yang belum lunas (kecuali invoice migrasi)
            $unpaidInvoices = \App\Models\Invoice::with('payments')
                ->where('customer_id', $cust->id)
                ->where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->latest('due_date')
                ->get()
                ->map(function ($inv) use ($cust, $feeConfig) {
                    $verifiedPaid = $inv->payments->where('status', 'verified')->sum('amount');
                    $remaining = max(0, (float) ($inv->amount - $verifiedPaid));
                    $invFee = $this->resolvePackageResellerFee($cust, $remaining, $feeConfig);
                    $modalCost = max(0, $remaining - $invFee);
                    return [
                        'id' => $inv->id,
                        'invoice_number' => $inv->invoice_number,
                        'period_month' => $inv->period_month,
                        'period_year' => $inv->period_year,
                        'period_label' => $inv->period_label,
                        'issued_date' => $inv->issued_date ? Carbon::parse($inv->issued_date)->translatedFormat('d M Y') : '-',
                        'due_date' => $inv->due_date ? Carbon::parse($inv->due_date)->translatedFormat('d M Y') : '-',
                        'amount' => (float) $inv->amount,
                        'remaining' => $remaining,
                        'fee_reseller' => $invFee,
                        'modal_cost' => $modalCost,
                        'status' => $inv->status,
                        'notes' => $inv->notes,
                    ];
                })
                ->filter(fn($inv) => $inv['remaining'] > 0)
                ->values();

            $identityPhotoUrl = null;
            if ($cust->identity_photo) {
                $cleanPhoto = ltrim($cust->identity_photo, '/');
                $identityPhotoUrl = \Illuminate\Support\Str::startsWith($cleanPhoto, ['http://', 'https://'])
                    ? $cleanPhoto
                    : asset('storage/' . $cleanPhoto);
            }

            return [
                'id' => $cust->id,
                'customer_code' => $cust->customer_code,
                'name' => $cust->name,
                'phone' => $cust->phone,
                'address' => $cust->address,
                'area' => $cust->areaModel?->name ?? $cust->area ?? '-',
                'status' => $cust->status,
                'identity_photo_url' => $identityPhotoUrl,
                'package_name' => $cust->package?->name ?? 'Internet Rumah',
                'package_price' => (float) ($cust->package?->price ?? $cust->base_amount ?? 0),
                'package_fee_reseller' => $packageFee,
                'unpaid_invoices' => $unpaidInvoices,
                'total_unpaid' => (float) $unpaidInvoices->sum('remaining'),
            ];
        });

        return response()->json([
            'success' => true,
            'customers' => $result,
        ]);
    }

    /**
     * Bayar tagihan internet pelanggan menggunakan saldo modal reseller.
     */
    public function payCustomerInvoice(Request $request, Invoice $invoice)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller) {
            return back()->with('error', 'Akun Anda tidak memiliki hak akses sebagai reseller.');
        }

        if (!$this->isResellerActive($reseller)) {
            return back()->with('error', 'Akun kemitraan reseller Anda sedang nonaktif atau menunggu persetujuan admin.');
        }

        if (!$reseller->canPayBills()) {
            return back()->with('error', 'Layanan loket pembayaran tagihan internet belum dibuka untuk akun Anda.');
        }

        // Invoice harus berupa invoice internet pelanggan (bukan invoice reseller sendiri)
        if ($invoice->is_reseller_balance) {
            return back()->with('error', 'Invoice kasbon saldo tidak dapat dibayar melalui loket ini.');
        }

        if ($invoice->status === 'cancelled') {
            return back()->with('error', 'Tagihan yang sudah dibatalkan tidak dapat dibayar.');
        }

        if ($invoice->status === 'paid') {
            return back()->with('info', 'Tagihan ini sudah lunas sebelumnya.');
        }

        $customer = $invoice->customer;
        if (!$customer) {
            return back()->with('error', 'Data pelanggan untuk tagihan ini tidak ditemukan.');
        }
        if ($customer->isInPencabutanOrTerminated()) {
            return back()->with('error', 'Pelanggan sedang dalam status berhenti / progress pencabutan sehingga tagihan tidak dapat dibayar melalui loket.');
        }
        if ($cutiBlockMsg = app(\App\Services\CutiBillingService::class)->paymentBlockMessage($customer)) {
            return back()->with('error', $cutiBlockMsg);
        }
        $customer->loadMissing(['areaModel', 'package']);

        $resellerDisplayName = $this->resolveResellerDisplayName($reseller, $user);

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            // Lock invoice, customer & reseller secara atomik untuk mencegah race condition / double-payment / overdraft
            $lockedInvoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($lockedInvoice->is_reseller_balance) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Invoice kasbon saldo tidak dapat dibayar melalui loket ini.');
            }
            if (str_starts_with((string) $lockedInvoice->invoice_number, 'INV-MIG-')) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Invoice histori migrasi tidak dapat dibayar melalui loket.');
            }
            if ($lockedInvoice->status === 'cancelled') {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Tagihan yang sudah dibatalkan tidak dapat dibayar.');
            }
            if ($lockedInvoice->status === 'paid') {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('info', 'Tagihan ini sudah lunas sebelumnya.');
            }

            $customer = \App\Models\Customer::whereKey($lockedInvoice->customer_id)->lockForUpdate()->firstOrFail();
            if ($customer->isInPencabutanOrTerminated()) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Pelanggan sedang dalam status berhenti / progress pencabutan sehingga tagihan tidak dapat dibayar melalui loket.');
            }
            if ($cutiBlockMsg = app(\App\Services\CutiBillingService::class)->paymentBlockMessage($customer)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', $cutiBlockMsg);
            }
            $customer->loadMissing(['areaModel', 'package']);
            $wasIsolatedBefore = $customer->status === 'suspended'
                || !empty($customer->billing_isolated_at);

            $verifiedPaid = $lockedInvoice->payments()->where('status', 'verified')->sum('amount');
            $pendingPaid = (float) $lockedInvoice->payments()->where('status', 'pending')->sum('amount');
            $invoiceRemaining = max(0, (float) ($lockedInvoice->amount - $verifiedPaid));

            if ($invoiceRemaining <= 0) {
                $lockedInvoice->update(['status' => 'paid']);
                \Illuminate\Support\Facades\DB::commit();
                return back()->with('info', 'Tagihan ini sudah lunas.');
            }

            if ($pendingPaid > 0) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with(
                    'error',
                    "Tagihan {$lockedInvoice->invoice_number} sedang memiliki setoran menunggu validasi sebesar Rp "
                    . number_format($pendingPaid, 0, ',', '.')
                    . '. Harap hubungi Admin/Kasir terlebih dahulu agar tidak terjadi pembayaran ganda.'
                );
            }

            $feeConfig = $this->resolveBillerFeeConfig($this->resolvePortalCompanyId($reseller, $user));
            $feeReseller = $this->resolvePackageResellerFee($customer, $invoiceRemaining, $feeConfig);
            $costToDeduct = max(0, $invoiceRemaining - $feeReseller);

            $lockedReseller = Reseller::lockForUpdate()->findOrFail($reseller->id);
            if (!$this->isResellerActive($lockedReseller)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Akun kemitraan reseller Anda sedang nonaktif.');
            }

            if ((float) $lockedReseller->balance < $costToDeduct) {
                $kurang = $costToDeduct - (float) $lockedReseller->balance;
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Saldo dompet Anda tidak mencukupi! Butuh modal Rp ' . number_format($costToDeduct, 0, ',', '.') . ' (Tagihan Rp ' . number_format($invoiceRemaining, 0, ',', '.') . ' - Fee Reseller Rp ' . number_format($feeReseller, 0, ',', '.') . '). Saldo saat ini: Rp ' . number_format($lockedReseller->balance, 0, ',', '.') . '. Kurang Rp ' . number_format($kurang, 0, ',', '.') . '. Silakan isi saldo terlebih dahulu.');
            }

            // 1. Potong saldo modal reseller seharga modal (Tagihan - Fee Reseller)
            $lockedReseller->balance = (float) $lockedReseller->balance - $costToDeduct;
            $lockedReseller->save();

            $refNumber = 'LOKET-' . date('YmdHis') . '-' . $lockedReseller->id;

            // 2. Catat mutasi debet saldo reseller
            \App\Models\ResellerTransaction::create([
                'reseller_id' => $lockedReseller->id,
                'type' => 'debit',
                'amount' => $costToDeduct,
                'description' => "Bayar Tagihan Internet: {$customer->name} ({$customer->customer_code}) - Faktur: {$lockedInvoice->invoice_number} (Tagihan: Rp " . number_format($invoiceRemaining, 0, ',', '.') . ", Fee Mitra: Rp " . number_format($feeReseller, 0, ',', '.') . ", Modal Terpotong: Rp " . number_format($costToDeduct, 0, ',', '.') . ")",
                'reference_id' => $lockedInvoice->invoice_number,
            ]);

            // 3. Buat data pembayaran terverifikasi untuk invoice pelanggan dengan nominal penuh tagihan
            $payment = \App\Models\Payment::create([
                'invoice_id' => $lockedInvoice->id,
                'customer_id' => $customer->id,
                'amount' => $invoiceRemaining,
                'payment_method' => 'reseller_balance',
                'payment_channel' => 'SALDO_RESELLER',
                'payment_date' => Carbon::now(),
                'reference_number' => $refNumber,
                'status' => 'verified',
                'notes' => "Dibayar di Loket Mitra: {$resellerDisplayName} (User: {$user->name}) via Potong Saldo Modal [Tagihan: Rp " . number_format($invoiceRemaining, 0, ',', '.') . ", Modal: Rp " . number_format($costToDeduct, 0, ',', '.') . ", Fee: Rp " . number_format($feeReseller, 0, ',', '.') . "]",
                'collected_by' => $user->id,
            ]);

            // 4. Update status invoice menjadi lunas
            $lockedInvoice->update([
                'status' => 'paid',
                'payment_channel' => 'SALDO_RESELLER',
            ]);

            // 4b. Jika Reseller ini adalah Downline dari Master Reseller aktif (wajib tier = master), berikan Royalti Override Komisi
            if ($lockedReseller->parent_id) {
                $lockedMaster = Reseller::lockForUpdate()->find($lockedReseller->parent_id);
                if ($lockedMaster && $lockedMaster->isMaster() && $this->isResellerActive($lockedMaster)) {
                    $overrideFee = $this->resolveOverrideFee($lockedMaster);
                    if ($overrideFee > 0) {
                        $lockedMaster->increment('balance', $overrideFee);
                        ResellerTransaction::create([
                            'reseller_id' => $lockedMaster->id,
                            'type' => 'credit',
                            'amount' => $overrideFee,
                            'description' => "Royalti Transaksi Sub-Reseller ({$resellerDisplayName}): Bayar Tagihan Pelanggan {$customer->name} (Faktur: {$lockedInvoice->invoice_number})",
                            'reference_id' => 'OVR-' . $payment->id,
                        ]);
                    }
                }
            }

            // Payment::saved() sudah memanggil Payment::syncInvoiceStatus() -> BillingIsolationService::releaseAfterPayment($customer, deferSync: true).
            $freshCustomerState = $customer->fresh();
            $serviceReactivated = $wasIsolatedBefore && $freshCustomerState && $freshCustomerState->status === 'active';
            $hasOtherUnpaid = Invoice::where('customer_id', $customer->id)
                ->where('id', '!=', $lockedInvoice->id)
                ->where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->exists();

            \Illuminate\Support\Facades\DB::commit();

            // Reconcile koneksi & putus sesi isolir aktif di MikroTik setelah commit DB agar tidak menahan row lock
            if (class_exists(\App\Services\BillingIsolationService::class)) {
                try {
                    app(\App\Services\BillingIsolationService::class)->reconcile($customer->fresh());
                } catch (\Throwable $re) {
                    \Illuminate\Support\Facades\Log::warning('[Biller] BillingIsolation reconcile failed: ' . $re->getMessage());
                }
            }

            $receiptKtpUrl = null;
            if ($customer->identity_photo) {
                $cleanPhoto = ltrim($customer->identity_photo, '/');
                $receiptKtpUrl = \Illuminate\Support\Str::startsWith($cleanPhoto, ['http://', 'https://'])
                    ? $cleanPhoto
                    : asset('storage/' . $cleanPhoto);
            }

            $statusSuffix = $serviceReactivated
                ? ' Layanan internet langsung aktif kembali.'
                : ($wasIsolatedBefore && $hasOtherUnpaid
                    ? ' Catatan: Pelanggan masih memiliki tagihan lain yang belum lunas sehingga isolir dibuka otomatis setelah seluruh tunggakan lunas.'
                    : '');

            $billerAdminFee = $feeConfig['effective_admin_fee'];

            return back()->with([
                'success' => "Pembayaran tagihan {$customer->name} sebesar Rp " . number_format($invoiceRemaining, 0, ',', '.') . " BERHASIL! Saldo modal terpotong Rp " . number_format($costToDeduct, 0, ',', '.') . " (Fee Keuntungan Mitra: Rp " . number_format($feeReseller, 0, ',', '.') . ").{$statusSuffix}",
                'billerReceipt' => [
                    'payment_id' => $payment->id,
                    'reference_number' => $refNumber,
                    'payment_date' => Carbon::now()->translatedFormat('d F Y H:i:s'),
                    'reseller_name' => $resellerDisplayName,
                    'customer_code' => $customer->customer_code,
                    'customer_name' => $customer->name,
                    'customer_phone' => $customer->phone,
                    'customer_address' => $customer->address,
                    'customer_area' => $customer->areaModel?->name ?? $customer->area ?? '-',
                    'identity_photo_url' => $receiptKtpUrl,
                    'package_name' => $customer->package?->name ?? 'Internet Rumah',
                    'invoice_number' => $lockedInvoice->invoice_number,
                    'period' => $lockedInvoice->period_label,
                    'amount' => $invoiceRemaining,
                    'fee_reseller' => $feeReseller,
                    'modal_cost' => $costToDeduct,
                    'admin_fee' => $billerAdminFee,
                    'total_collected' => $invoiceRemaining + $billerAdminFee,
                    'remaining_balance' => (float) $lockedReseller->balance,
                ]
            ]);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            \Illuminate\Support\Facades\Log::error('[Biller] Payment failed: ' . $e->getMessage());
            return back()->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Transfer saldo modal dari Master Reseller ke Sub-Reseller / Downline.
     */
    public function transferBalance(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller || !$reseller->isMaster()) {
            return back()->with('error', 'Hanya Master Reseller / Distributor yang memiliki hak untuk mentransfer saldo ke loket binaan.');
        }

        if (!$this->isResellerActive($reseller)) {
            return back()->with('error', 'Akun kemitraan Master Reseller Anda sedang nonaktif.');
        }

        $validated = $request->validate([
            'target_reseller_id' => 'required|exists:resellers,id',
            'amount' => 'required|numeric|min:10000',
            'notes' => 'nullable|string|max:255',
        ], [
            'target_reseller_id.required' => 'Pilih Sub-Reseller tujuan transfer saldo.',
            'target_reseller_id.exists' => 'Sub-Reseller tujuan tidak valid.',
            'amount.required' => 'Nominal transfer saldo wajib diisi.',
            'amount.min' => 'Nominal transfer minimal Rp 10.000.',
        ]);

        $amount = (float) $validated['amount'];
        $targetId = (int) $validated['target_reseller_id'];

        if ($targetId === (int) $reseller->id) {
            return back()->with('error', 'Tidak dapat mentransfer saldo ke akun sendiri.');
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            // Lock kedua akun reseller secara deterministik berdasarkan urutan ID agar bebas deadlock & race condition
            $firstId = min((int) $reseller->id, $targetId);
            $secondId = max((int) $reseller->id, $targetId);
            $lockedRows = Reseller::withoutGlobalScopes()
                ->with(['customer', 'user'])
                ->whereIn('id', [$firstId, $secondId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedSender = $lockedRows->get((int) $reseller->id);
            $lockedTarget = $lockedRows->get($targetId);

            if (!$lockedSender || !$lockedTarget) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Data akun reseller pengirim atau tujuan tidak ditemukan.');
            }

            if (!$this->isResellerActive($lockedSender)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Akun kemitraan Master Reseller Anda sedang nonaktif.');
            }

            if (!$this->isResellerActive($lockedTarget)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Tidak dapat mentransfer saldo ke akun reseller yang berstatus nonaktif atau belum disetujui.');
            }

            if ($lockedTarget->isMaster()) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Tidak dapat mentransfer saldo P2P ke sesama Master Biller.');
            }

            $targetUser = $lockedTarget->user;
            if ($this->isStaffTargetUser($targetUser)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Tidak dapat mentransfer saldo ke akun Administrator atau Staf.');
            }

            if ($lockedTarget->parent_id && (int) $lockedTarget->parent_id !== (int) $lockedSender->id) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Sub-Reseller ini terdaftar di bawah naungan Master Reseller lain.');
            }

            if ((float) $lockedSender->balance < $amount) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('error', 'Saldo modal Anda tidak mencukupi! Saldo saat ini: Rp ' . number_format($lockedSender->balance, 0, ',', '.') . ', dibutuhkan Rp ' . number_format($amount, 0, ',', '.'));
            }

            // Hitung Fee Bonus Isi Saldo Master Biller (Subsidi Perusahaan — penerima terima utuh 100%, Master dapat bonus masuk saldo)
            $transferFeeConfig = \App\Support\ResellerDepositPolicy::getMasterTransferFeeConfig($this->resolvePortalCompanyId($lockedSender, $user));
            $transferFee = \App\Support\ResellerDepositPolicy::calculateMasterTransferFee($amount, $transferFeeConfig);

            // Catatan keamanan: JANGAN ubah $lockedTarget->parent_id secara diam-diam saat transfer P2P
            // (keterikatan sponsor/downline hanya ditetapkan saat pendaftaran kode referral atau oleh Admin).
            $lockedSender->balance = (float) $lockedSender->balance - $amount + $transferFee;
            $lockedSender->save();

            $lockedTarget->balance = (float) $lockedTarget->balance + $amount;
            $lockedTarget->save();

            $refSuffix = date('YmdHis') . '-' . $lockedSender->id . '-' . $lockedTarget->id;
            $ref = 'TRF-' . $refSuffix;
            $feeRef = 'TRF-FEE-' . $refSuffix;
            $targetName = $this->resolveResellerDisplayName($lockedTarget);
            $targetPartnerLabel = \App\Support\ResellerDepositPolicy::resolvePartnerLabel($lockedTarget);
            $masterName = $this->resolveResellerDisplayName($lockedSender, $user);
            $masterPartnerLabel = \App\Support\ResellerDepositPolicy::resolvePartnerLabel($lockedSender);
            $noteText = !empty($validated['notes']) ? " ({$validated['notes']})" : '';

            // 1. Debet Saldo Master (Nominal pokok transfer)
            ResellerTransaction::create([
                'reseller_id' => $lockedSender->id,
                'type' => 'debit',
                'amount' => $amount,
                'description' => "Transfer Saldo ke {$targetPartnerLabel}: {$targetName}{$noteText}",
                'reference_id' => $ref,
            ]);

            // 2. Kredit Saldo Penerima (Utuh 100%)
            ResellerTransaction::create([
                'reseller_id' => $lockedTarget->id,
                'type' => 'credit',
                'amount' => $amount,
                'description' => "Terima Saldo dari {$masterPartnerLabel}: {$masterName}{$noteText}",
                'reference_id' => $ref,
            ]);

            // 3. Kredit Fee Bonus Isi Saldo Master Biller (Subsidi Perusahaan) jika aktif & > 0
            if ($transferFee > 0) {
                $feeLabelStr = $transferFeeConfig['label'] ?? '';
                ResellerTransaction::create([
                    'reseller_id' => $lockedSender->id,
                    'type' => 'credit',
                    'amount' => $transferFee,
                    'description' => "Fee Bonus Isi Saldo ({$feeLabelStr}) ke {$targetPartnerLabel}: {$targetName}{$noteText}",
                    'reference_id' => $feeRef,
                ]);
            }

            \Illuminate\Support\Facades\DB::commit();

            $successMsg = "Transfer saldo modal sebesar Rp " . number_format($amount, 0, ',', '.') . " ke {$targetPartnerLabel} {$targetName} BERHASIL!";
            if ($transferFee > 0) {
                $successMsg .= " Anda otomatis mendapatkan Fee Bonus Isi Saldo Rp " . number_format($transferFee, 0, ',', '.') . " langsung masuk ke saldo dompet.";
            }

            return back()->with('success', $successMsg);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return back()->with('error', 'Gagal memproses transfer saldo: ' . $e->getMessage());
        }
    }

    /**
     * Daftarkan akun mitra binaan (Reseller Voucher, Reseller + Biller, atau Loket Biller)
     * secara mandiri langsung dari Dashboard Master Biller:
     * - Akun langsung aktif (tanpa menunggu persetujuan Admin)
     * - Profil voucher yang boleh dijual otomatis disamakan 100% dengan Master Biller
     * - Mendukung pengiriman saldo modal awal opsional (beserta Fee Bonus Isi Saldo Master)
     */
    public function registerDownline(Request $request)
    {
        $user = auth()->user();
        $master = $this->getOrCreateReseller($user);

        if (!$master || !$this->isResellerActive($master)) {
            return back()->with('error', 'Akun kemitraan Anda tidak aktif atau tidak ditemukan.');
        }

        if (!$master->isMaster()) {
            return back()->with('error', 'Fitur pendaftaran mitra binaan hanya tersedia bagi akun Master Biller.');
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'partner_type' => 'required|in:reseller,biller,biller_reseller',
            'name' => 'required|string|max:120',
            'store_name' => 'nullable|string|max:120',
            'phone' => 'required|string|min:8|max:25',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:6|max:100',
            'address' => 'required|string|max:500',
            'area_id' => 'nullable|integer',
            'initial_balance' => 'nullable|numeric|min:0|max:50000000',
        ], [
            'partner_type.required' => 'Pilih tipe mitra binaan yang ingin didaftarkan.',
            'partner_type.in' => 'Tipe mitra binaan tidak valid.',
            'name.required' => 'Nama lengkap pemilik konter/warung wajib diisi.',
            'phone.required' => 'Nomor WhatsApp aktif wajib diisi.',
            'phone.min' => 'Nomor WhatsApp minimal 8 digit.',
            'email.required' => 'Email login mitra binaan wajib diisi.',
            'email.email' => 'Format email login tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar di sistem. Gunakan alamat email lain.',
            'password.required' => 'Password login mitra binaan wajib diisi.',
            'password.min' => 'Password login minimal 6 karakter.',
            'address.required' => 'Alamat konter/warung wajib diisi.',
        ]);

        $companyId = $this->resolvePortalCompanyId($master, $user);
        $portalCompany = $this->resolvePortalCompany($master, $user);
        $vouchersAllowed = !$portalCompany || $portalCompany->is_holding || $portalCompany->hasModule('vouchers');

        $partnerType = $validated['partner_type'];
        $canSellVouchers = in_array($partnerType, ['reseller', 'biller_reseller'], true);
        $canPayBills = in_array($partnerType, ['biller', 'biller_reseller'], true);

        if ($canSellVouchers && !$vouchersAllowed) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'partner_type' => 'Modul Voucher Hotspot tidak diaktifkan pada perusahaan ini. Pilih tipe Loket Biller.',
            ]);
        }

        $initialBalance = round((float) ($validated['initial_balance'] ?? 0), 2);
        if ($initialBalance > 0 && $initialBalance < 10000) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'initial_balance' => 'Saldo modal awal minimal Rp 10.000 (atau isi 0 jika didaftarkan tanpa saldo awal).',
            ]);
        }

        $areaId = !empty($validated['area_id']) ? (int) $validated['area_id'] : null;
        if ($areaId) {
            $validArea = \App\Models\Area::withoutGlobalScopes()
                ->where('id', $areaId)
                ->where(function ($q) use ($companyId) {
                    $q->where('company_id', $companyId);
                    if ($companyId === 1) {
                        $q->orWhereNull('company_id');
                    }
                })
                ->exists();
            if (!$validArea) {
                $areaId = null;
            }
        }

        // Samakan profil voucher yang dijual 100% dengan Master Biller
        $inheritedProfileIds = $master->resolveRestrictedVoucherProfileIds($user);
        $masterAllowedProfiles = VoucherProfile::allowedForResellerUser($user);
        $inheritedProfilesLabel = empty($inheritedProfileIds)
            ? ('Semua Profil Voucher Master (' . $masterAllowedProfiles->count() . ' Paket)')
            : ($masterAllowedProfiles->count() . ' Paket Voucher Sesuai Master Biller');

        $newUser = null;
        $newReseller = null;
        $transferFee = 0.0;

        \Illuminate\Support\Facades\DB::transaction(function () use (
            $master,
            $user,
            $validated,
            $companyId,
            $areaId,
            $canSellVouchers,
            $canPayBills,
            $initialBalance,
            $inheritedProfileIds,
            &$newUser,
            &$newReseller,
            &$transferFee
        ) {
            $lockedMaster = Reseller::withoutGlobalScopes()
                ->with(['customer', 'user'])
                ->lockForUpdate()
                ->find($master->id);

            if (!$lockedMaster || !$this->isResellerActive($lockedMaster) || !$lockedMaster->isMaster()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'partner_type' => 'Akun Master Biller Anda tidak aktif atau tidak valid.',
                ]);
            }

            if ($initialBalance > 0 && (float) $lockedMaster->balance < $initialBalance) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'initial_balance' => 'Saldo modal Master Anda tidak mencukupi! Saldo tersedia: Rp '
                        . number_format((float) $lockedMaster->balance, 0, ',', '.')
                        . ', dibutuhkan Rp ' . number_format($initialBalance, 0, ',', '.'),
                ]);
            }

            $ownerName = trim($validated['name']);
            $storeName = trim((string) ($validated['store_name'] ?? ''));
            $displayName = $storeName !== '' ? "{$ownerName} ({$storeName})" : $ownerName;
            $cleanPhone = \App\Models\User::sanitizePhone($validated['phone'], 20) ?: trim($validated['phone']);

            $newUser = \App\Models\User::create([
                'company_id' => $companyId,
                'name' => $displayName,
                'email' => $validated['email'],
                'phone' => $cleanPhone,
                'password' => $validated['password'],
                'role' => 'reseller',
                'area_id' => $areaId,
                'address' => trim($validated['address']),
                'is_active' => true,
            ]);

            try {
                $resellerRole = \App\Models\Role::firstOrCreate([
                    'company_id' => $companyId,
                    'name' => 'reseller',
                    'guard_name' => 'web',
                ]);
                $newUser->assignRole($resellerRole);
            } catch (\Throwable $e) {}

            $newReseller = Reseller::create([
                'company_id' => $companyId,
                'customer_id' => null,
                'user_id' => $newUser->id,
                'outlet_name' => $storeName !== '' ? $storeName : $ownerName,
                'balance' => $initialBalance,
                'is_active' => true,
                'tier' => 'regular',
                'parent_id' => $lockedMaster->id,
                'can_sell_vouchers' => $canSellVouchers,
                'can_pay_bills' => $canPayBills,
                'allowed_voucher_profile_ids' => $inheritedProfileIds,
                'referral_code' => null,
                'status' => 'active',
            ]);

            $newUser->voucherProfiles()->sync($inheritedProfileIds);

            $masterUserId = (int) ($lockedMaster->user_id ?: ($lockedMaster->customer?->user_id ?: 0));
            AffiliateService::ensureAffiliateProfile($newUser, $masterUserId > 0 ? $masterUserId : null);

            if ($initialBalance > 0) {
                $transferFeeConfig = \App\Support\ResellerDepositPolicy::getMasterTransferFeeConfig($companyId);
                $transferFee = \App\Support\ResellerDepositPolicy::calculateMasterTransferFee($initialBalance, $transferFeeConfig);

                $lockedMaster->balance = (float) $lockedMaster->balance - $initialBalance + $transferFee;
                $lockedMaster->save();

                $refSuffix = date('YmdHis') . '-' . $lockedMaster->id . '-' . $newReseller->id;
                $ref = 'TRF-REG-' . $refSuffix;
                $feeRef = 'TRF-FEE-' . $refSuffix;
                $targetName = $this->resolveResellerDisplayName($newReseller);
                $targetPartnerLabel = \App\Support\ResellerDepositPolicy::resolvePartnerLabel($newReseller);
                $masterName = $this->resolveResellerDisplayName($lockedMaster, $user);
                $masterPartnerLabel = \App\Support\ResellerDepositPolicy::resolvePartnerLabel($lockedMaster);

                ResellerTransaction::create([
                    'company_id' => $companyId,
                    'reseller_id' => $lockedMaster->id,
                    'type' => 'debit',
                    'amount' => $initialBalance,
                    'description' => "Transfer Saldo Awal Registrasi ke {$targetPartnerLabel}: {$targetName}",
                    'reference_id' => $ref,
                ]);

                ResellerTransaction::create([
                    'company_id' => $companyId,
                    'reseller_id' => $newReseller->id,
                    'type' => 'credit',
                    'amount' => $initialBalance,
                    'description' => "Saldo Modal Awal Registrasi dari {$masterPartnerLabel}: {$masterName}",
                    'reference_id' => $ref,
                ]);

                if ($transferFee > 0) {
                    $feeLabelStr = $transferFeeConfig['label'] ?? '';
                    ResellerTransaction::create([
                        'company_id' => $companyId,
                        'reseller_id' => $lockedMaster->id,
                        'type' => 'credit',
                        'amount' => $transferFee,
                        'description' => "Fee Bonus Isi Saldo ({$feeLabelStr}) Registrasi {$targetPartnerLabel}: {$targetName}",
                        'reference_id' => $feeRef,
                    ]);
                }
            }

            try {
                \App\Models\AuditLog::createLog(
                    'Master Register Downline',
                    $newReseller,
                    null,
                    'active',
                    "Master Biller #{$lockedMaster->id} mendaftarkan mitra binaan ("
                        . \App\Support\ResellerDepositPolicy::resolvePartnerLabel($newReseller)
                        . "): {$displayName} ({$newUser->email}) [Status: Langsung Aktif]"
                        . ($initialBalance > 0 ? ' [Saldo Awal: Rp ' . number_format($initialBalance, 0, ',', '.') . ']' : '')
                );
            } catch (\Throwable $e) {}
        });

        $partnerLabel = \App\Support\ResellerDepositPolicy::resolvePartnerLabel($newReseller);
        $masterDisplayName = $this->resolveResellerDisplayName($master, $user);
        $companyName = $portalCompany?->name ?: Setting::get('company_name', 'VizBill');

        $successMsg = "Akun {$partnerLabel} '{$newReseller->outlet_name}' berhasil didaftarkan dan LANGSUNG AKTIF!";
        if ($initialBalance > 0) {
            $successMsg .= ' Saldo modal awal Rp ' . number_format($initialBalance, 0, ',', '.') . ' telah dikirim.';
            if ($transferFee > 0) {
                $successMsg .= ' Bonus Fee Isi Saldo +Rp ' . number_format($transferFee, 0, ',', '.') . ' masuk ke saldo Anda.';
            }
        }

        return back()
            ->with('success', $successMsg)
            ->with('created_downline', [
                'id' => $newReseller->id,
                'name' => trim($validated['name']),
                'store_name' => $newReseller->outlet_name,
                'email' => $newUser->email,
                'plain_password' => $validated['password'],
                'phone' => $newUser->phone,
                'partner_type' => $partnerType,
                'partner_label' => $partnerLabel,
                'initial_balance' => $initialBalance,
                'transfer_fee' => $transferFee,
                'inherited_profiles_label' => $inheritedProfilesLabel,
                'master_name' => $masterDisplayName,
                'company_name' => $companyName,
                'login_url' => url('/login'),
            ]);
    }

    /**
     * Simpan / perbarui Nama Konter / Outlet milik reseller untuk dicetak pada kartu voucher.
     */
    public function updateOutlet(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller || !$this->isResellerActive($reseller)) {
            return redirect()->back()->with('error', 'Akun reseller tidak ditemukan atau sedang nonaktif.');
        }

        $validated = $request->validate([
            'outlet_name' => 'nullable|string|max:120',
        ]);

        $trimmed = trim((string) ($validated['outlet_name'] ?? ''));
        $reseller->update([
            'outlet_name' => $trimmed !== '' ? $trimmed : null,
        ]);

        return redirect()->back()->with('success', $trimmed !== ''
            ? "Nama Konter / Outlet berhasil disimpan: {$trimmed}"
            : 'Nama Konter / Outlet dikosongkan (menggunakan nama akun).');
    }

    /**
     * Download video tutorial generate voucher untuk akun Reseller / Biller.
     */
    public function downloadVoucherTutorial()
    {
        $path = public_path('tutorials/tutorial-generate-voucher-reseller-vizbill.mp4');
        abort_unless(file_exists($path), 404, 'File video tutorial belum tersedia.');

        return response()->download(
            $path,
            'Tutorial-Lengkap-Reseller-Biller-VizBill.mp4',
            ['Content-Type' => 'video/mp4']
        );
    }

    /**
     * Cetak / Simpan PDF Surat Penunjukan Mitra Resmi (A4 Print-Ready).
     */
    public function printAppointmentLetter(Request $request)
    {
        $user = auth()->user();
        $reseller = $this->getOrCreateReseller($user);
        if (!$reseller || !$this->isResellerActive($reseller)) {
            return redirect()->route('client-area.dashboard')->with('error', 'Akun kemitraan Anda tidak aktif atau tidak ditemukan.');
        }

        $credential = \App\Support\ResellerDepositPolicy::buildOfficialCredential($reseller);

        return view('partner.appointment-letter', [
            'credential' => $credential,
        ]);
    }

    /**
     * Halaman publik verifikasi keaslian ID Card & Surat Penunjukan Mitra Resmi (via Scan QR Code).
     */
    public function verifyPartner(string $token)
    {
        $reseller = \App\Support\ResellerDepositPolicy::resolveFromVerifyToken($token);
        if (!$reseller) {
            return response()->view('partner.verify', [
                'valid' => false,
                'credential' => null,
            ], 404);
        }

        $credential = \App\Support\ResellerDepositPolicy::buildOfficialCredential($reseller);

        return view('partner.verify', [
            'valid' => true,
            'credential' => $credential,
        ]);
    }
}
