<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VoucherProfile;
use App\Models\Reseller;
use App\Models\Setting;
use App\Models\AuditLog;
use App\Models\ResellerTransaction;
use App\Models\Area;
use App\Models\Customer;
use App\Support\ResellerDepositPolicy;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Inertia\Inertia;

class ResellerSettingController extends Controller
{
    /**
     * Teks default syarat dan ketentuan kemitraan pendaftaran mandiri
     */
    public static function getDefaultTerms(
        ?int $resellerMin = null,
        ?int $billerRegularMin = null,
        ?int $billerResellerMin = null,
        ?int $masterBillerMin = null,
        ?array $labels = null
    ): string {
        return ResellerDepositPolicy::getDefaultTerms($resellerMin, $billerRegularMin, $billerResellerMin, $masterBillerMin, $labels);
    }

    /**
     * Bangun daftar gabungan seluruh Mitra Reseller aktif (baik yang sudah punya akun login User maupun yang belum memiliki user_id).
     */
    private function buildUnifiedActiveResellers()
    {
        $activeResellers = Reseller::with([
            'user' => fn ($query) => $query->forCurrentCompany(),
            'user.voucherProfiles',
            'user.roles',
            'user.customer.areaModel',
            'user.customer.package',
            'customer.areaModel',
            'customer.package',
            'customer.user.voucherProfiles',
            'customer.user' => fn ($query) => $query->forCurrentCompany(),
            'customer.user.roles',
            'customer.user.customer.areaModel',
            'customer.user.customer.package',
        ])
        ->where('is_active', true)
        ->where('status', 'active')
        ->get();

        $allAllowedIds = $activeResellers
            ->flatMap(fn ($r) => (array) ($r->allowed_voucher_profile_ids ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
        $profileMap = $allAllowedIds->isNotEmpty()
            ? VoucherProfile::whereIn('id', $allAllowedIds)
                ->get(['id', 'name', 'duration', 'price'])
                ->keyBy('id')
            : collect();

        $rows = collect();
        $seenUserIds = [];

        foreach ($activeResellers as $r) {
            $linkedUser = $r->user ?: $r->customer?->user;
            $fallbackProfiles = collect((array) ($r->allowed_voucher_profile_ids ?? []))
                ->map(fn ($pid) => $profileMap->get((int) $pid))
                ->filter()
                ->map(fn ($p) => $p->toArray())
                ->values()
                ->all();

            if ($linkedUser && !in_array($linkedUser->id, $seenUserIds, true)) {
                $seenUserIds[] = $linkedUser->id;
                $row = $linkedUser->toArray();
                $row['reseller'] = $r->toArray();
                if (empty($row['voucher_profiles']) && !empty($fallbackProfiles)) {
                    $row['voucher_profiles'] = $fallbackProfiles;
                }
                if (empty($row['customer']) && $r->customer) {
                    $row['customer'] = $r->customer->toArray();
                }
                if (empty($row['phone']) && $r->customer?->phone) {
                    $row['phone'] = $r->customer->phone;
                }
                $row['is_unlinked_reseller'] = false;
                $row['reseller_record_id'] = $r->id;
                $rows->push($row);
            } else {
                $displayName = $r->outlet_name
                    ?: ($r->customer?->name ?: ('Mitra #' . $r->id));
                $rows->push([
                    'id' => 'reseller-' . $r->id,
                    'is_unlinked_reseller' => true,
                    'reseller_record_id' => $r->id,
                    'name' => $displayName,
                    'email' => $r->customer?->email ?: '',
                    'phone' => $r->customer?->phone ?: '',
                    'role' => 'reseller',
                    'is_active' => (bool) $r->is_active,
                    'created_at' => $r->created_at?->toISOString(),
                    'reseller' => $r->toArray(),
                    'customer' => $r->customer ? $r->customer->toArray() : null,
                    'voucher_profiles' => $fallbackProfiles,
                    'roles' => [],
                ]);
            }
        }

        // Sertakan pula akun User aktif yang berperan sebagai reseller / punya pembatasan voucher meski belum punya record Reseller
        $extraResellerUsers = User::forCurrentCompany()->with([
            'voucherProfiles',
            'reseller.customer.areaModel',
            'customer.areaModel',
            'customer.package',
            'roles',
        ])
        ->when(!empty($seenUserIds), fn ($q) => $q->whereNotIn('id', $seenUserIds))
        ->where('is_active', true)
        ->where(function ($q) {
            $q->where('role', 'reseller')
              ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'reseller'))
              ->orHas('voucherProfiles');
        })
        ->whereDoesntHave('reseller', function ($rq) {
            $rq->whereIn('status', ['pending', 'rejected', 'suspended'])
               ->orWhere('is_active', false);
        })
        ->whereDoesntHave('customer', function ($cq) {
            $cq->whereIn('status', ['booking', 'survey', 'installing']);
        })
        ->get();

        foreach ($extraResellerUsers as $u) {
            $row = $u->toArray();
            $row['is_unlinked_reseller'] = false;
            $row['reseller_record_id'] = $u->reseller?->id;
            $rows->push($row);
        }

        return $rows
            ->sortBy(fn ($item) => mb_strtolower((string) ($item['name'] ?? '')))
            ->values();
    }

    public function index(Request $request)
    {
        $roleFilter = $request->input('role', 'reseller');
        $search = trim($request->input('search', ''));
        $tab = $request->input('tab', 'settings'); // 'settings', 'pending', 'vouchers'

        $allActiveResellerRows = $this->buildUnifiedActiveResellers();
        $totalResellers = $allActiveResellerRows->count();
        $customAccessCount = $allActiveResellerRows->filter(fn ($row) => !empty($row['voucher_profiles']))->count();
        $fullAccessCount = max(0, $totalResellers - $customAccessCount);

        if ($roleFilter === 'reseller') {
            $filteredRows = $allActiveResellerRows;

            if (!empty($search)) {
                $needle = mb_strtolower($search);
                $filteredRows = $filteredRows->filter(function ($row) use ($needle) {
                    $haystacks = [
                        $row['name'] ?? '',
                        $row['email'] ?? '',
                        $row['phone'] ?? '',
                        $row['customer']['name'] ?? '',
                        $row['customer']['customer_code'] ?? '',
                        $row['reseller']['outlet_name'] ?? '',
                    ];

                    foreach ($haystacks as $value) {
                        if ($value !== '' && str_contains(mb_strtolower((string) $value), $needle)) {
                            return true;
                        }
                    }

                    return false;
                })->values();
            }

            $perPage = 15;
            $currentPage = max(1, (int) LengthAwarePaginator::resolveCurrentPage());
            $pageItems = $filteredRows->slice(($currentPage - 1) * $perPage, $perPage)->values();

            $users = new LengthAwarePaginator(
                $pageItems,
                $filteredRows->count(),
                $perPage,
                $currentPage,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
        } else {
            $query = User::forCurrentCompany()->with([
                'voucherProfiles',
                'reseller.customer.areaModel',
                'customer.areaModel',
                'customer.package',
                'roles'
            ]);

            if ($roleFilter === 'customer') {
                $query->where(function ($q) {
                    $q->where('role', 'customer')
                      ->orWhereHas('customer');
                })->where('role', '!=', 'reseller');
            } elseif ($roleFilter === 'staff') {
                $query->whereIn('role', ['admin', 'superadmin', 'cs', 'teknisi', 'teknisi-2', 'noc', 'karyawan', 'finance']);
            }

            // Pencarian nama, email, phone, atau customer code
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%")
                      ->orWhereHas('customer', function ($cq) use ($search) {
                          $cq->where('customer_code', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                      });
                });
            }

            $users = $query->orderBy('name', 'asc')->paginate(15)->withQueryString();
        }

        $voucherProfiles = VoucherProfile::resellerSellable()->orderBy('price', 'asc')->get();

        // Ambil data calon mitra yang mendaftar mandiri & berstatus pending approval
        $pendingResellers = Reseller::with([
            'customer.areaModel',
            'user' => fn ($query) => $query->forCurrentCompany(),
            'user.area',
            'master.customer',
            'master.user' => fn ($query) => $query->forCurrentCompany(),
        ])
            ->where(function ($q) {
                $q->where('status', 'pending')
                  ->orWhere(function ($sub) {
                      $sub->where('is_active', false)
                          ->whereNotIn('status', ['suspended', 'rejected']);
                  });
            })
            ->latest()
            ->get()
            ->map(function ($r) {
                $name = $r->customer?->name ?: $r->user?->name ?: ('Mitra #' . $r->id);
                $phone = $r->customer?->phone ?: $r->user?->phone ?: '';
                $cleanPhone = preg_replace('/[^0-9]/', '', (string)$phone);
                if (str_starts_with($cleanPhone, '0')) {
                    $cleanPhone = '62' . substr($cleanPhone, 1);
                } elseif (str_starts_with($cleanPhone, '8')) {
                    $cleanPhone = '62' . $cleanPhone;
                }

                $partnerType = ResellerDepositPolicy::resolvePartnerType($r);
                $resellerCid = $r->company_id ?: null;
                $minDeposit = ResellerDepositPolicy::getMinDepositForReseller($r, $resellerCid);
                $partnerLabel = ResellerDepositPolicy::getLabel($partnerType, $resellerCid);

                $masterName = $r->master
                    ? ($r->master->outlet_name ?: ($r->master->customer?->name ?: ($r->master->user?->name ?: ('Master #' . $r->master->id))))
                    : null;

                return [
                    'id' => $r->id,
                    'user_id' => $r->user_id,
                    'customer_id' => $r->customer_id,
                    'tier' => $r->tier,
                    'partner_type' => $partnerType,
                    'tier_label' => $partnerLabel,
                    'name' => $name,
                    'email' => $r->customer?->email ?: $r->user?->email ?: '-',
                    'phone' => $phone,
                    'clean_phone' => $cleanPhone,
                    'area' => $r->customer?->area ?: $r->customer?->areaModel?->name ?: $r->user?->area?->name ?: '-',
                    'address' => $r->customer?->address ?: $r->user?->address ?: '-',
                    'master_name' => $masterName,
                    'master_referral_code' => $r->master?->referral_code,
                    'created_at' => $r->created_at ? $r->created_at->format('d M Y H:i') : '-',
                    'status' => $r->status,
                    'is_active' => (bool) $r->is_active,
                    'balance' => (float) $r->balance,
                    'min_deposit' => $minDeposit,
                ];
            });

        $resellerMinDeposit = ResellerDepositPolicy::getResellerMinDeposit();
        $billerRegularMinDeposit = ResellerDepositPolicy::getBillerRegularMinDeposit();
        $billerResellerMinDeposit = ResellerDepositPolicy::getBillerResellerMinDeposit();
        $billerMinDeposit = ResellerDepositPolicy::getMasterBillerMinDeposit();
        $masterBillerRepeatMinDeposit = ResellerDepositPolicy::getMasterBillerRepeatMinDeposit();
        $partnerLabels = ResellerDepositPolicy::getAllLabels();
        $partnerTypes = ResellerDepositPolicy::getAllTypesConfig();
        $billerFeeMode = (string) Setting::forActiveCompany('biller_fee_mode', 'potong_paket');
        if (!in_array($billerFeeMode, ['potong_paket', 'tambah_admin'], true)) {
            $billerFeeMode = 'potong_paket';
        }
        $billerDefaultPackageFee = (int) Setting::forActiveCompany('biller_default_package_fee', 2500);
        $billerAdminFee = (int) Setting::forActiveCompany('biller_admin_fee', 2500);
        $masterTransferFeeConfig = ResellerDepositPolicy::getMasterTransferFeeConfig();

        $settings = [
            'reseller_registration_enabled' => (bool) ((int) Setting::forActiveCompany('reseller_registration_enabled', '1')),
            'biller_registration_enabled' => (bool) ((int) Setting::forActiveCompany('biller_registration_enabled', '1')),
            'reseller_feature_vouchers_enabled' => (bool) ((int) Setting::forActiveCompany('reseller_feature_vouchers_enabled', '0')),
            'reseller_feature_billing_enabled' => (bool) ((int) Setting::forActiveCompany('reseller_feature_billing_enabled', '1')),
            'reseller_min_deposit' => $resellerMinDeposit,
            'biller_regular_min_deposit' => $billerRegularMinDeposit,
            'biller_reseller_min_deposit' => $billerResellerMinDeposit,
            'biller_min_deposit' => $billerMinDeposit,
            'master_biller_repeat_min_deposit' => $masterBillerRepeatMinDeposit,
            'partner_label_reseller' => $partnerLabels[ResellerDepositPolicy::TYPE_RESELLER],
            'partner_label_biller' => $partnerLabels[ResellerDepositPolicy::TYPE_BILLER],
            'partner_label_biller_reseller' => $partnerLabels[ResellerDepositPolicy::TYPE_BILLER_RESELLER],
            'partner_label_master_biller' => $partnerLabels[ResellerDepositPolicy::TYPE_MASTER_BILLER],
            'biller_fee_mode' => $billerFeeMode,
            'biller_default_package_fee' => $billerDefaultPackageFee,
            'biller_admin_fee' => $billerAdminFee,
            'master_transfer_fee_enabled' => $masterTransferFeeConfig['enabled'],
            'master_transfer_fee_mode' => $masterTransferFeeConfig['mode'],
            'master_transfer_fee_percent' => $masterTransferFeeConfig['percent'],
            'master_transfer_fee_fixed' => $masterTransferFeeConfig['fixed'],
            'master_transfer_fee_max' => $masterTransferFeeConfig['max_fee'],
            'partner_benefit_banner_enabled' => (bool) ((int) Setting::forActiveCompany('partner_benefit_banner_enabled', '1')),
            'partner_benefit_banner_promo' => (string) Setting::forActiveCompany('partner_benefit_banner_promo', ''),
            'partner_voucher_policy_enabled' => (bool) ((int) Setting::forActiveCompany('partner_voucher_policy_enabled', '1')),
            'partner_voucher_policy_title' => (string) Setting::forActiveCompany('partner_voucher_policy_title', ResellerDepositPolicy::DEFAULT_VOUCHER_POLICY_TITLE),
            'partner_voucher_policy_body' => (string) Setting::forActiveCompany('partner_voucher_policy_body', ResellerDepositPolicy::getDefaultVoucherPolicyBody()),
            'reseller_registration_require_approval' => (bool) ((int) Setting::forActiveCompany('reseller_registration_require_approval', '1')),
            'reseller_registration_terms' => ResellerDepositPolicy::syncTermsWithDeposits(
                Setting::forActiveCompany('reseller_registration_terms', null),
                $resellerMinDeposit,
                $billerMinDeposit,
                $billerRegularMinDeposit,
                $billerResellerMinDeposit,
                $partnerLabels,
                $masterBillerRepeatMinDeposit
            ),
            'company_phone' => Setting::forActiveCompany('company_phone', '088976397034'),
        ];

        return Inertia::render('Settings/Reseller/Index', [
            'users' => $users,
            'voucherProfiles' => $voucherProfiles,
            'pendingResellers' => $pendingResellers,
            'settings' => $settings,
            'partnerTypes' => $partnerTypes,
            'benefitBanner' => ResellerDepositPolicy::getBenefitBannerConfig(),
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'stats' => [
                'total_resellers' => $totalResellers,
                'full_access_count' => $fullAccessCount,
                'custom_access_count' => $customAccessCount,
                'total_profiles' => $voucherProfiles->count(),
                'pending_count' => $pendingResellers->count(),
                'reseller_min_deposit' => $resellerMinDeposit,
                'biller_regular_min_deposit' => $billerRegularMinDeposit,
                'biller_reseller_min_deposit' => $billerResellerMinDeposit,
                'biller_min_deposit' => $billerMinDeposit,
                'master_biller_repeat_min_deposit' => $masterBillerRepeatMinDeposit,
            ],
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'tab' => $tab,
            ]
        ]);
    }

    /**
     * Simpan pengaturan pendaftaran mandiri Mitra Reseller & Biller.
     */
    public function saveRegistrationSettings(Request $request)
    {
        $actor = $request->user();
        if (!$actor) {
            abort(403, 'Akses ditolak.');
        }

        $isSuperAdmin = method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        $isAuthorizedAdmin = $isSuperAdmin
            || $actor->isAdmin()
            || $actor->can('menu_settings_resellers')
            || $actor->can('menu_settings_roles');
        if (!$isAuthorizedAdmin) {
            abort(403, 'Hanya Admin perusahaan yang berwenang yang dapat mengubah pengaturan Reseller & Biller.');
        }

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $targetCompany = \App\Models\Company::findSafe($activeCompanyId);
        if ($denial = \App\Models\Company::resolveAccessDenialMessage($actor, $targetCompany, 'resellers')) {
            abort(403, $denial);
        }

        $validated = $request->validate([
            'reseller_registration_enabled' => 'required|boolean',
            'biller_registration_enabled' => 'required|boolean',
            'reseller_feature_vouchers_enabled' => 'nullable|boolean',
            'reseller_feature_billing_enabled' => 'nullable|boolean',
            'reseller_min_deposit' => 'required|numeric|min:0',
            'biller_regular_min_deposit' => 'nullable|numeric|min:0',
            'biller_reseller_min_deposit' => 'nullable|numeric|min:0',
            'biller_min_deposit' => 'required|numeric|min:0',
            'master_biller_repeat_min_deposit' => 'nullable|numeric|min:0',
            'partner_label_reseller' => 'nullable|string|max:60',
            'partner_label_biller' => 'nullable|string|max:60',
            'partner_label_biller_reseller' => 'nullable|string|max:60',
            'partner_label_master_biller' => 'nullable|string|max:60',
            'biller_fee_mode' => 'nullable|in:potong_paket,tambah_admin',
            'biller_default_package_fee' => 'nullable|numeric|min:0|max:100000',
            'biller_admin_fee' => 'nullable|numeric|min:0|max:50000',
            'master_transfer_fee_enabled' => 'nullable|boolean',
            'master_transfer_fee_mode' => 'nullable|in:percent,fixed',
            'master_transfer_fee_percent' => 'nullable|numeric|min:0|max:50',
            'master_transfer_fee_fixed' => 'nullable|numeric|min:0|max:1000000',
            'master_transfer_fee_max' => 'nullable|numeric|min:0|max:10000000',
            'partner_benefit_banner_enabled' => 'nullable|boolean',
            'partner_benefit_banner_promo' => 'nullable|string|max:300',
            'partner_voucher_policy_enabled' => 'nullable|boolean',
            'partner_voucher_policy_title' => 'nullable|string|max:160',
            'partner_voucher_policy_body' => 'nullable|string|max:3000',
            'reseller_registration_require_approval' => 'required|boolean',
            'reseller_registration_terms' => 'nullable|string|max:5000',
        ]);

        $newResellerMin = max(0, (int) $validated['reseller_min_deposit']);
        $newBillerRegularMin = isset($validated['biller_regular_min_deposit'])
            ? max(0, (int) $validated['biller_regular_min_deposit'])
            : ResellerDepositPolicy::getBillerRegularMinDeposit();
        $newBillerResellerMin = isset($validated['biller_reseller_min_deposit'])
            ? max(0, (int) $validated['biller_reseller_min_deposit'])
            : ResellerDepositPolicy::getBillerResellerMinDeposit();
        $newBillerMin = max(0, (int) $validated['biller_min_deposit']);
        $newMasterBillerRepeatMin = isset($validated['master_biller_repeat_min_deposit'])
            ? max(0, (int) $validated['master_biller_repeat_min_deposit'])
            : ResellerDepositPolicy::getMasterBillerRepeatMinDeposit();

        $newLabels = [
            ResellerDepositPolicy::TYPE_RESELLER => trim((string) ($validated['partner_label_reseller'] ?? '')) ?: ResellerDepositPolicy::DEFAULT_LABEL_RESELLER,
            ResellerDepositPolicy::TYPE_BILLER => trim((string) ($validated['partner_label_biller'] ?? '')) ?: ResellerDepositPolicy::DEFAULT_LABEL_BILLER,
            ResellerDepositPolicy::TYPE_BILLER_RESELLER => trim((string) ($validated['partner_label_biller_reseller'] ?? '')) ?: ResellerDepositPolicy::DEFAULT_LABEL_BILLER_RESELLER,
            ResellerDepositPolicy::TYPE_MASTER_BILLER => trim((string) ($validated['partner_label_master_biller'] ?? '')) ?: ResellerDepositPolicy::DEFAULT_LABEL_MASTER_BILLER,
        ];

        $syncedTerms = ResellerDepositPolicy::syncTermsWithDeposits(
            $validated['reseller_registration_terms'] ?? null,
            $newResellerMin,
            $newBillerMin,
            $newBillerRegularMin,
            $newBillerResellerMin,
            $newLabels,
            $newMasterBillerRepeatMin
        );

        Setting::setForActiveCompany('reseller_registration_enabled', $validated['reseller_registration_enabled'] ? '1' : '0');
        Setting::setForActiveCompany('biller_registration_enabled', $validated['biller_registration_enabled'] ? '1' : '0');
        Setting::setForActiveCompany('reseller_feature_vouchers_enabled', $request->boolean('reseller_feature_vouchers_enabled', false) ? '1' : '0');
        Setting::setForActiveCompany('reseller_feature_billing_enabled', $request->boolean('reseller_feature_billing_enabled', true) ? '1' : '0');
        Setting::setForActiveCompany('reseller_min_deposit', (string) $newResellerMin);
        Setting::setForActiveCompany('biller_regular_min_deposit', (string) $newBillerRegularMin);
        Setting::setForActiveCompany('biller_reseller_min_deposit', (string) $newBillerResellerMin);
        Setting::setForActiveCompany('biller_min_deposit', (string) $newBillerMin);
        Setting::setForActiveCompany('master_reseller_min_deposit', (string) $newBillerMin); // sinkronkan master biller
        Setting::setForActiveCompany('master_biller_repeat_min_deposit', (string) $newMasterBillerRepeatMin);
        Setting::setForActiveCompany('partner_label_reseller', $newLabels[ResellerDepositPolicy::TYPE_RESELLER]);
        Setting::setForActiveCompany('partner_label_biller', $newLabels[ResellerDepositPolicy::TYPE_BILLER]);
        Setting::setForActiveCompany('partner_label_biller_reseller', $newLabels[ResellerDepositPolicy::TYPE_BILLER_RESELLER]);
        Setting::setForActiveCompany('partner_label_master_biller', $newLabels[ResellerDepositPolicy::TYPE_MASTER_BILLER]);
        Setting::setForActiveCompany('biller_fee_mode', $validated['biller_fee_mode'] ?? 'potong_paket');
        if (array_key_exists('biller_default_package_fee', $validated) && $validated['biller_default_package_fee'] !== null) {
            Setting::setForActiveCompany('biller_default_package_fee', (string) ((int) $validated['biller_default_package_fee']));
        }
        if (array_key_exists('biller_admin_fee', $validated) && $validated['biller_admin_fee'] !== null) {
            Setting::setForActiveCompany('biller_admin_fee', (string) ((int) $validated['biller_admin_fee']));
        }
        $masterFeeEnabled = $request->has('master_transfer_fee_enabled')
            ? $request->boolean('master_transfer_fee_enabled', true)
            : ResellerDepositPolicy::getMasterTransferFeeConfig()['enabled'];
        $masterFeeMode = (string) ($validated['master_transfer_fee_mode'] ?? ResellerDepositPolicy::getMasterTransferFeeConfig()['mode']);
        $masterFeePercent = array_key_exists('master_transfer_fee_percent', $validated) && $validated['master_transfer_fee_percent'] !== null
            ? round((float) $validated['master_transfer_fee_percent'], 2)
            : ResellerDepositPolicy::getMasterTransferFeeConfig()['percent'];
        $masterFeeFixed = array_key_exists('master_transfer_fee_fixed', $validated) && $validated['master_transfer_fee_fixed'] !== null
            ? (int) $validated['master_transfer_fee_fixed']
            : ResellerDepositPolicy::getMasterTransferFeeConfig()['fixed'];
        $masterFeeMax = array_key_exists('master_transfer_fee_max', $validated) && $validated['master_transfer_fee_max'] !== null
            ? (int) $validated['master_transfer_fee_max']
            : ResellerDepositPolicy::getMasterTransferFeeConfig()['max_fee'];

        Setting::setForActiveCompany('master_transfer_fee_enabled', $masterFeeEnabled ? '1' : '0');
        Setting::setForActiveCompany('master_transfer_fee_mode', $masterFeeMode);
        Setting::setForActiveCompany('master_transfer_fee_percent', (string) $masterFeePercent);
        Setting::setForActiveCompany('master_transfer_fee_fixed', (string) $masterFeeFixed);
        Setting::setForActiveCompany('master_transfer_fee_max', (string) $masterFeeMax);
        $bannerEnabled = $request->has('partner_benefit_banner_enabled')
            ? $request->boolean('partner_benefit_banner_enabled', true)
            : (bool) ((int) Setting::forActiveCompany('partner_benefit_banner_enabled', '1'));
        Setting::setForActiveCompany('partner_benefit_banner_enabled', $bannerEnabled ? '1' : '0');
        if ($request->has('partner_benefit_banner_promo')) {
            Setting::setForActiveCompany('partner_benefit_banner_promo', trim((string) ($validated['partner_benefit_banner_promo'] ?? '')));
        }
        $policyEnabled = $request->has('partner_voucher_policy_enabled')
            ? $request->boolean('partner_voucher_policy_enabled', true)
            : (bool) ((int) Setting::forActiveCompany('partner_voucher_policy_enabled', '1'));
        Setting::setForActiveCompany('partner_voucher_policy_enabled', $policyEnabled ? '1' : '0');
        if ($request->has('partner_voucher_policy_title')) {
            $pTitle = trim((string) ($validated['partner_voucher_policy_title'] ?? ''));
            Setting::setForActiveCompany('partner_voucher_policy_title', $pTitle !== '' ? $pTitle : ResellerDepositPolicy::DEFAULT_VOUCHER_POLICY_TITLE);
        }
        if ($request->has('partner_voucher_policy_body')) {
            $pBody = trim((string) ($validated['partner_voucher_policy_body'] ?? ''));
            Setting::setForActiveCompany('partner_voucher_policy_body', $pBody !== '' ? $pBody : ResellerDepositPolicy::getDefaultVoucherPolicyBody());
        }
        Setting::setForActiveCompany('reseller_registration_require_approval', $validated['reseller_registration_require_approval'] ? '1' : '0');
        Setting::setForActiveCompany('reseller_registration_terms', $syncedTerms);
        Setting::clearCache();
        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        // Catat Audit Log
        try {
            AuditLog::createLog(
                'Update Reseller Registration Settings',
                null,
                null,
                'settings',
                "Admin memperbarui konfigurasi 4 jenis mitra: {$newLabels[ResellerDepositPolicy::TYPE_RESELLER]} (Rp " . number_format($newResellerMin, 0, ',', '.') . "), {$newLabels[ResellerDepositPolicy::TYPE_BILLER]} (Rp " . number_format($newBillerRegularMin, 0, ',', '.') . "), {$newLabels[ResellerDepositPolicy::TYPE_BILLER_RESELLER]} (Rp " . number_format($newBillerResellerMin, 0, ',', '.') . "), {$newLabels[ResellerDepositPolicy::TYPE_MASTER_BILLER]} (awal Rp " . number_format($newBillerMin, 0, ',', '.') . ", selanjutnya Rp " . number_format($newMasterBillerRepeatMin, 0, ',', '.') . "), Approval: " . ($validated['reseller_registration_require_approval'] ? 'Wajib' : 'Otomatis')
            );
        } catch (\Throwable $e) {}

        return redirect()->back()->with('success', 'Pengaturan pendaftaran mandiri Reseller & Biller berhasil disimpan dengan sempurna.');
    }

    private function authorizePartnerManage(string $message = 'Anda tidak memiliki hak akses untuk mengelola pendaftaran mitra reseller.'): void
    {
        $user = auth()->user();
        if (!$user || $user->isAdmin()) {
            return;
        }
        if ($user->can('resellers_create') || $user->can('resellers_edit') || $user->can('resellers_balance_approve')) {
            return;
        }
        abort(403, $message);
    }

    /**
     * Setujui (Approve) pendaftaran mandiri Mitra Reseller / Biller.
     */
    public function approveReseller(Request $request, Reseller $reseller)
    {
        $this->authorizePartnerManage('Anda tidak memiliki hak akses untuk menyetujui pendaftaran mitra reseller.');

        $validated = $request->validate([
            'initial_balance' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $initialBalance = (float) ($validated['initial_balance'] ?? 0);
        $partnerName = $reseller->customer?->name ?: $reseller->user?->name ?: ('Mitra #' . $reseller->id);
        $partnerType = ResellerDepositPolicy::resolvePartnerType($reseller);
        $partnerLabel = ResellerDepositPolicy::getLabel($partnerType, $reseller->company_id ?: null);
        $minInitialDeposit = ResellerDepositPolicy::getMinDepositForType($partnerType, $reseller->company_id ?: null);

        if ($initialBalance > 0 && $minInitialDeposit > 0 && $initialBalance < $minInitialDeposit) {
            throw ValidationException::withMessages([
                'initial_balance' => "Saldo awal aktivasi {$partnerLabel} minimal Rp " . number_format($minInitialDeposit, 0, ',', '.') . " (atau isi 0 jika saldo diisi nanti via top-up).",
            ]);
        }

        DB::transaction(function () use ($reseller, $initialBalance, $validated, $partnerName) {
            $reseller->status = 'active';
            $reseller->is_active = true;

            if ($reseller->tier === 'master' && empty($reseller->referral_code)) {
                $reseller->referral_code = Reseller::generateReferralCode();
            }

            if ($initialBalance > 0) {
                $reseller->balance += $initialBalance;
            }

            if ($reseller->can_sell_vouchers === null) {
                $reseller->can_sell_vouchers = (bool) ((int) Setting::forCompany($reseller->company_id, 'reseller_feature_vouchers_enabled', '0'));
            }
            if ($reseller->can_pay_bills === null) {
                $reseller->can_pay_bills = (bool) ((int) Setting::forCompany($reseller->company_id, 'reseller_feature_billing_enabled', '1'));
            }

            $reseller->save();

            // Aktifkan User
            if ($reseller->user) {
                $reseller->user->is_active = true;
                $reseller->user->save();
                try {
                    $role = Role::firstOrCreate(['name' => 'reseller', 'guard_name' => 'web']);
                    $reseller->user->assignRole($role);
                } catch (\Throwable $e) {}
            }

            // Aktifkan Customer record
            if ($reseller->customer) {
                $reseller->customer->status = 'active';
                $reseller->customer->save();
            }

            \App\Services\AffiliateService::syncResellerAffiliateUpline($reseller->fresh(), null, !empty($reseller->parent_id), 'active');

            // Catat transaksi saldo jika ada saldo awal
            if ($initialBalance > 0) {
                ResellerTransaction::create([
                    'reseller_id' => $reseller->id,
                    'type' => 'credit',
                    'amount' => $initialBalance,
                    'description' => 'Saldo Modal Awal Aktivasi Kemitraan' . (!empty($validated['notes']) ? " ({$validated['notes']})" : ''),
                    'reference_id' => 'ACT-' . time(),
                ]);
            }

            // Audit Log
            try {
                AuditLog::createLog(
                    'Approve Reseller Self-Registration',
                    $reseller,
                    null,
                    'active',
                    "Admin menyetujui pendaftaran kemitraan {$reseller->tier}: {$partnerName}" . ($initialBalance > 0 ? " dengan saldo awal Rp " . number_format($initialBalance, 0, ',', '.') : '')
                );
            } catch (\Throwable $e) {}
        });

        return redirect()->back()->with('success', "Pendaftaran {$partnerName} berhasil disetujui! Akun mitra telah diaktifkan.");
    }

    /**
     * Tolak (Reject) permohonan pendaftaran mandiri Mitra.
     */
    public function rejectReseller(Request $request, Reseller $reseller)
    {
        $this->authorizePartnerManage('Anda tidak memiliki hak akses untuk menolak pendaftaran mitra reseller.');

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $partnerName = $reseller->customer?->name ?: $reseller->user?->name ?: ('Mitra #' . $reseller->id);
        $reason = $validated['reason'] ?? 'Tidak memenuhi syarat pengisian saldo awal atau verifikasi';

        DB::transaction(function () use ($reseller, $partnerName, $reason) {
            try {
                AuditLog::createLog(
                    'Reject Reseller Self-Registration',
                    $reseller,
                    null,
                    'rejected',
                    "Admin menolak pendaftaran kemitraan {$reseller->tier}: {$partnerName}. Alasan: {$reason}"
                );
            } catch (\Throwable $e) {}

            $user = $reseller->user;
            $customer = $reseller->customer;

            $reseller->purgeConnectedData();
            $reseller->delete();

            if ($customer) {
                $customer->delete();
            }

            if ($user && $user->id !== 1 && $user->email !== 'admin@isp.local') {
                $user->delete();
            }
        });

        return redirect()->back()->with('success', "Pendaftaran mitra {$partnerName} telah ditolak dan data dibersihkan.");
    }

    public function update(Request $request, User $user)
    {
        $actor = $request->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        if (!$isHoldingSuperAdmin) {
            $actorCompanyId = (int) ($actor?->company_id ?: 1);
            $targetCompanyId = (int) ($user->company_id ?: 1);
            if ($targetCompanyId !== $actorCompanyId) {
                abort(403, 'Anda tidak memiliki akses untuk mengubah akun reseller perusahaan lain.');
            }
        }

        $validated = $request->validate([
            'can_sell_vouchers' => 'nullable|boolean',
            'can_pay_bills' => 'nullable|boolean',
            'voucher_profile_ids' => 'nullable|array',
            'voucher_profile_ids.*' => 'exists:voucher_profiles,id'
        ]);

        $profileIds = array_values(array_unique(array_map('intval', $validated['voucher_profile_ids'] ?? [])));

        $reseller = $user->reseller ?: ($user->customer?->reseller);
        if ($reseller) {
            $canSellVouchers = $request->has('can_sell_vouchers') ? $request->boolean('can_sell_vouchers') : $reseller->can_sell_vouchers;
            $canPayBills = $request->has('can_pay_bills') ? $request->boolean('can_pay_bills') : $reseller->can_pay_bills;
            $reseller->update([
                'can_sell_vouchers' => $canSellVouchers,
                'can_pay_bills' => $canPayBills,
                'allowed_voucher_profile_ids' => $profileIds,
            ]);
        }

        $user->voucherProfiles()->sync($profileIds);

        if ($reseller && $reseller->isMaster()) {
            $reseller->syncDownlinesVoucherProfiles($profileIds);
        }

        $msgServices = [];
        if ($reseller) {
            if ($reseller->can_sell_vouchers && $reseller->can_pay_bills) {
                $msgServices[] = "Bisa Jual Voucher & Bayar Tagihan";
            } elseif ($reseller->can_pay_bills) {
                $msgServices[] = "Hanya Pembayaran Tagihan Internet";
            } elseif ($reseller->can_sell_vouchers) {
                $msgServices[] = "Hanya Jual Voucher";
            } else {
                $msgServices[] = "Layanan Ditutup Sementara";
            }
        }
        $serviceText = !empty($msgServices) ? " [" . implode(', ', $msgServices) . "]" : "";

        $msg = empty($profileIds)
            ? "Akses kemitraan {$user->name}{$serviceText} diset ke Semua Profil Voucher (Default)."
            : "Akses kemitraan {$user->name}{$serviceText} berhasil diperbarui dengan " . count($profileIds) . " profil voucher terpilih.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Buat akun Mitra Reseller baru secara langsung oleh Admin.
     */
    public function storeUser(Request $request)
    {
        $this->authorizePartnerManage('Anda tidak memiliki hak akses untuk membuat akun mitra reseller.');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'outlet_name' => 'nullable|string|max:120',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:6',
            'tier' => 'required|in:regular,master',
            'parent_id' => 'nullable|exists:resellers,id',
            'override_fee' => 'nullable|numeric|min:0',
            'can_sell_vouchers' => 'nullable|boolean',
            'voucher_payment_scheme' => 'nullable|in:flexible,consignment',
            'can_pay_bills' => 'nullable|boolean',
            'balance' => 'nullable|numeric|min:0',
            'defer_initial_deposit' => 'nullable|boolean',
            'area_id' => 'nullable|exists:areas,id',
            'voucher_profile_ids' => 'nullable|array',
            'voucher_profile_ids.*' => 'exists:voucher_profiles,id',
        ]);

        $deferInitialDeposit = $request->boolean('defer_initial_deposit');
        $initialBalance = $deferInitialDeposit ? 0.0 : (float) ($validated['balance'] ?? 0);
        $areaId = $validated['area_id'] ?? null;
        $area = $areaId ? Area::find($areaId) : null;
        $trimmedOutletName = trim((string) ($validated['outlet_name'] ?? ''));
        $voucherPaymentScheme = in_array(($validated['voucher_payment_scheme'] ?? 'flexible'), ['flexible', 'consignment'], true)
            ? ($validated['voucher_payment_scheme'] ?? 'flexible')
            : 'flexible';

        $actor = auth()->user();
        $activeCompanyId = session('active_company_id');
        if (!$activeCompanyId || $activeCompanyId === 'all') {
            $activeCompanyId = $actor?->company_id ?: 1;
        }
        $activeCompanyId = (int) $activeCompanyId;

        $parentId = null;
        if ($validated['tier'] !== 'master' && !empty($validated['parent_id'])) {
            $parentReseller = Reseller::withoutGlobalScopes()
                ->where('id', (int) $validated['parent_id'])
                ->where('tier', 'master')
                ->where('company_id', $activeCompanyId)
                ->first();
            if (!$parentReseller) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Sponsor yang dipilih harus berstatus Master Biller pada perusahaan aktif.',
                ]);
            }
            $parentId = $parentReseller->id;
        }

        $canSellVouchers = array_key_exists('can_sell_vouchers', $validated)
            ? (bool) $validated['can_sell_vouchers']
            : (bool) ((int) Setting::forCompany($activeCompanyId, 'reseller_feature_vouchers_enabled', '0'));
        $canPayBills = array_key_exists('can_pay_bills', $validated)
            ? (bool) $validated['can_pay_bills']
            : (bool) ((int) Setting::forCompany($activeCompanyId, 'reseller_feature_billing_enabled', '1'));

        $partnerType = ResellerDepositPolicy::resolveTypeFromFlags($validated['tier'], $canPayBills, $canSellVouchers);
        $partnerLabel = ResellerDepositPolicy::getLabel($partnerType, $activeCompanyId);
        $minInitialDeposit = ResellerDepositPolicy::getMinDepositForType($partnerType, $activeCompanyId);

        if ($validated['tier'] === 'master') {
            if (!$deferInitialDeposit && $minInitialDeposit > 0 && $initialBalance < $minInitialDeposit) {
                throw ValidationException::withMessages([
                    'balance' => "Saldo modal awal {$partnerLabel} minimal Rp " . number_format($minInitialDeposit, 0, ',', '.') . " (atau centang opsi 'Isi Saldo Menyusul').",
                ]);
            }
        } elseif ($initialBalance > 0 && $minInitialDeposit > 0 && $initialBalance < $minInitialDeposit) {
            throw ValidationException::withMessages([
                'balance' => "Saldo modal awal {$partnerLabel} minimal Rp " . number_format($minInitialDeposit, 0, ',', '.') . " (atau isi 0 jika saldo diisi nanti).",
            ]);
        }

        DB::transaction(function () use ($validated, $initialBalance, $area, $areaId, $activeCompanyId, $canSellVouchers, $canPayBills, $trimmedOutletName, $parentId, $voucherPaymentScheme) {
            // 1. Buat User Login Reseller
            $user = User::create([
                'company_id' => $activeCompanyId,
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => User::sanitizePhone($validated['phone'] ?? null),
                'password' => Hash::make($validated['password']),
                'role' => 'reseller',
                'area_id' => $areaId,
                'address' => 'Loket / Konter Mitra',
                'is_active' => true,
            ]);

            try {
                $role = Role::firstOrCreate(['name' => 'reseller', 'guard_name' => 'web']);
                $user->syncRoles([$role]);
            } catch (\Throwable $e) {}

            // 2. Buat Entitas Reseller (Murni Reseller, Tanpa Record Customer)
            $profileIds = array_values(array_unique(array_map('intval', $validated['voucher_profile_ids'] ?? [])));

            $reseller = Reseller::create([
                'company_id' => $activeCompanyId,
                'customer_id' => null, // Bebas dari tabel customers agar tidak masuk ke semua data pelanggan
                'user_id' => $user->id,
                'outlet_name' => $trimmedOutletName !== '' ? $trimmedOutletName : null,
                'balance' => $initialBalance,
                'is_active' => true,
                'tier' => $validated['tier'],
                'parent_id' => $parentId,
                'override_fee' => (isset($validated['override_fee']) && $validated['override_fee'] !== '') ? (float) $validated['override_fee'] : null,
                'can_sell_vouchers' => $canSellVouchers,
                'voucher_payment_scheme' => $voucherPaymentScheme,
                'can_pay_bills' => $canPayBills,
                'allowed_voucher_profile_ids' => $profileIds,
                'referral_code' => $validated['tier'] === 'master' ? Reseller::generateReferralCode() : null,
                'status' => 'active',
            ]);

            // 3. Sinkronkan upline afiliasi apabila ditautkan ke Master Biller
            try {
                \App\Services\AffiliateService::syncResellerAffiliateUpline($reseller->fresh(), null);
            } catch (\Throwable $e) {}

            // 4. Catat Transaksi Saldo Awal jika ada
            if ($initialBalance > 0) {
                ResellerTransaction::create([
                    'reseller_id' => $reseller->id,
                    'type' => 'credit',
                    'amount' => $initialBalance,
                    'description' => 'Saldo Modal Awal Registrasi Kemitraan',
                    'reference_id' => 'INIT-' . time(),
                ]);
            }

            // 5. Hubungkan Profil Voucher jika dipilih
            if (!empty($validated['voucher_profile_ids'])) {
                $user->voucherProfiles()->sync($validated['voucher_profile_ids']);
            }

            // 6. Audit Log
            try {
                AuditLog::createLog(
                    'Create Reseller Account',
                    $reseller,
                    null,
                    'active',
                    "Admin membuat akun mitra (" . strtoupper($validated['tier']) . "): {$user->name} ({$user->email})" . ($initialBalance > 0 ? " dengan saldo awal Rp " . number_format($initialBalance, 0, ',', '.') : '')
                );
            } catch (\Throwable $e) {}
        });

        return redirect()->back()->with('success', "Akun mitra Reseller '{$validated['name']}' berhasil dibuat dan langsung aktif.");
    }

    /**
     * Update data profil pengguna dan kemitraan reseller.
     */
    public function updateUser(Request $request, User $user)
    {
        $actor = auth()->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();

        // Isolasi Multi-Tenant: Admin Mitra hanya boleh mengelola user di company sendiri
        if (!$isHoldingSuperAdmin && (int) ($user->company_id ?: 1) !== (int) ($actor?->company_id ?: 1)) {
            abort(403, 'Anda tidak memiliki akses untuk mengubah pengguna perusahaan lain.');
        }

        // Lindungi Super Admin utama & akun staf/admin dari pengambilalihan via menu Pengaturan Reseller
        $targetRoleLower = strtolower(trim((string) $user->role));
        $targetIsPrivileged = ($user->id === 1 || $user->email === 'admin@isp.local')
            || in_array($targetRoleLower, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']));
        if ($targetIsPrivileged && !$isHoldingSuperAdmin) {
            abort(403, 'Akun Administrator utama dilindungi dan tidak dapat diubah dari halaman ini.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:6',
            'role' => 'required|string|max:50',
            'is_active' => 'boolean',
            'tier' => 'nullable|in:regular,master',
            'override_fee' => 'nullable|numeric|min:0',
            'can_sell_vouchers' => 'nullable|boolean',
            'can_pay_bills' => 'nullable|boolean',
            'balance' => 'nullable|numeric|min:0',
            'reseller_status' => 'nullable|in:active,pending,suspended',
        ]);

        $requestedRole = strtolower(trim($validated['role']));
        if (!$isHoldingSuperAdmin && in_array($requestedRole, ['admin', 'superadmin', 'super admin', 'super-admin'], true)) {
            abort(403, 'Anda tidak diizinkan menetapkan role Administrator dari menu ini.');
        }

        DB::transaction(function () use ($user, $validated, $request) {
            $user->name = trim($validated['name']);
            $user->email = strtolower(trim($validated['email']));
            if (array_key_exists('phone', $validated)) {
                $user->phone = $validated['phone'];
            }
            $user->role = strtolower(trim($validated['role']));
            $user->is_active = $request->boolean('is_active', true);

            if (!empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();

            // Sync Spatie Role
            try {
                Role::firstOrCreate(['name' => $user->role, 'guard_name' => 'web']);
                $user->syncRoles([$user->role]);
            } catch (\Throwable $e) {}

            // Handle Reseller Record
            $reseller = $user->reseller ?: ($user->customer?->reseller);

            if ($reseller) {
                $oldBalance = (float) $reseller->balance;
                if (array_key_exists('balance', $validated) && $validated['balance'] !== null && abs((float) $validated['balance'] - $oldBalance) > 0.009) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'balance' => 'Saldo reseller dikunci dan tidak dapat diubah manual dari Pengaturan Reseller. Gunakan menu Permintaan Isi Saldo (Tunai / Transfer / Kasbon) agar tercatat resmi di Pembukuan & Penagihan.',
                    ]);
                }

                $tier = $validated['tier'] ?? $reseller->tier;
                if ($tier === 'master' && empty($reseller->referral_code)) {
                    $reseller->referral_code = Reseller::generateReferralCode();
                }

                $reseller->tier = $tier;
                $reseller->status = $validated['reseller_status'] ?? ($reseller->status ?: 'active');
                $reseller->is_active = $user->is_active;
                if ($request->has('override_fee')) {
                    $reseller->override_fee = ($validated['override_fee'] !== null && $validated['override_fee'] !== '') ? (float) $validated['override_fee'] : null;
                }
                if ($request->has('can_sell_vouchers')) {
                    $reseller->can_sell_vouchers = $request->boolean('can_sell_vouchers');
                }
                if ($request->has('can_pay_bills')) {
                    $reseller->can_pay_bills = $request->boolean('can_pay_bills');
                }
                $reseller->save();
            } elseif ($user->role === 'reseller' || $request->boolean('create_reseller')) {
                // Buat data kemitraan reseller jika role diset ke reseller
                $tier = $validated['tier'] ?? 'regular';
                $balance = isset($validated['balance']) ? (float) $validated['balance'] : 0;

                $newReseller = Reseller::create([
                    'user_id' => $user->id,
                    'customer_id' => $user->customer?->id,
                    'tier' => $tier,
                    'override_fee' => (isset($validated['override_fee']) && $validated['override_fee'] !== '') ? (float) $validated['override_fee'] : null,
                    'balance' => $balance,
                    'is_active' => $user->is_active,
                    'status' => $validated['reseller_status'] ?? 'active',
                    'referral_code' => $tier === 'master' ? Reseller::generateReferralCode() : null,
                ]);

                if ($balance > 0) {
                    ResellerTransaction::create([
                        'reseller_id' => $newReseller->id,
                        'type' => 'credit',
                        'amount' => $balance,
                        'description' => 'Saldo Awal Mitra Reseller',
                        'reference_id' => 'INIT-' . time(),
                    ]);
                }
            }

            // Sync Customer name & phone jika akun terhubung ke data pelanggan
            if ($user->customer) {
                $user->customer->name = $user->name;
                $user->customer->email = $user->email;
                if (!empty($user->phone)) {
                    $user->customer->phone = $user->phone;
                }
                $user->customer->save();
            }

            // Audit Log
            try {
                AuditLog::createLog(
                    'Update User / Reseller Account',
                    $user,
                    null,
                    'updated',
                    "Admin memperbarui data pengguna: {$user->name} ({$user->email}, Role: {$user->role})"
                );
            } catch (\Throwable $e) {}
        });

        return redirect()->back()->with('success', "Data pengguna dan kemitraan '{$user->name}' berhasil diperbarui.");
    }

    /**
     * Hapus akun pengguna dan data kemitraan terkait secara bersih.
     */
    public function destroyUser(User $user)
    {
        $actor = auth()->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();

        // 1. Guard akun sendiri
        if (auth()->id() === $user->id) {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        // 2. Guard isolasi multi-tenant
        if (!$isHoldingSuperAdmin && (int) ($user->company_id ?: 1) !== (int) ($actor?->company_id ?: 1)) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus pengguna perusahaan lain.');
        }

        // 3. Guard akun super admin / admin sistem
        $targetRoleLower = strtolower(trim((string) $user->role));
        if (
            $user->id === 1
            || $user->email === 'admin@isp.local'
            || (!$isHoldingSuperAdmin && in_array($targetRoleLower, ['admin', 'superadmin', 'super admin', 'super-admin'], true))
        ) {
            return redirect()->back()->with('error', 'Akun Administrator sistem dilindungi dan tidak boleh dihapus.');
        }

        $userName = $user->name;
        $userEmail = $user->email;

        DB::transaction(function () use ($user, $userName, $userEmail) {
            // Hapus data reseller jika ada
            if ($user->reseller) {
                $user->reseller->purgeConnectedData();
                $user->reseller->delete();
            }

            if ($user->customer && $user->customer->reseller) {
                $user->customer->reseller->purgeConnectedData();
                $user->customer->reseller->delete();
            }

            // Detach voucher profiles
            $user->voucherProfiles()->detach();

            // Unlink customer agar pelanggan internet tidak terhapus
            if ($user->customer) {
                $user->customer->user_id = null;
                $user->customer->save();
            }

            // Audit log
            try {
                AuditLog::createLog(
                    'Delete User / Reseller Account',
                    null,
                    null,
                    'deleted',
                    "Admin menghapus akun pengguna {$userName} (ID: {$user->id}, Email: {$userEmail})"
                );
            } catch (\Throwable $e) {}

            $user->delete();
        });

        return redirect()->back()->with('success', "Akun '{$userName}' dan seluruh data kemitraan terkait berhasil dihapus bersih.");
    }

    /**
     * Atur hak akses layanan untuk data Reseller yang belum memiliki akun login (user_id = null).
     */
    public function updateResellerAccess(Request $request, Reseller $reseller)
    {
        $actor = auth()->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();

        if (!$isHoldingSuperAdmin && (int) ($reseller->company_id ?: 1) !== (int) ($actor?->company_id ?: 1)) {
            abort(403, 'Anda tidak memiliki akses untuk mengubah data mitra perusahaan lain.');
        }

        $validated = $request->validate([
            'can_sell_vouchers' => 'nullable|boolean',
            'can_pay_bills' => 'nullable|boolean',
            'voucher_profile_ids' => 'nullable|array',
            'voucher_profile_ids.*' => 'exists:voucher_profiles,id',
        ]);

        $canSellVouchers = $request->has('can_sell_vouchers') ? $request->boolean('can_sell_vouchers') : (bool) $reseller->can_sell_vouchers;
        $canPayBills = $request->has('can_pay_bills') ? $request->boolean('can_pay_bills') : (bool) $reseller->can_pay_bills;
        $profileIds = array_values(array_unique(array_map('intval', $validated['voucher_profile_ids'] ?? [])));

        $reseller->update([
            'can_sell_vouchers' => $canSellVouchers,
            'can_pay_bills' => $canPayBills,
            'allowed_voucher_profile_ids' => $profileIds,
        ]);

        $targetUser = $reseller->user ?: $reseller->customer?->user;
        if ($targetUser) {
            $targetUser->voucherProfiles()->sync($profileIds);
        }

        if ($reseller->isMaster()) {
            $reseller->syncDownlinesVoucherProfiles($profileIds);
        }

        $partnerName = $reseller->outlet_name ?: ($reseller->customer?->name ?: ('Mitra #' . $reseller->id));
        $profileNote = empty($profileIds)
            ? 'Semua Profil Voucher (Default)'
            : count($profileIds) . ' profil voucher terpilih';

        return redirect()->back()->with('success', "Hak akses layanan untuk mitra {$partnerName} ({$profileNote}) berhasil diperbarui.");
    }

    /**
     * Perbarui data kemitraan Reseller yang belum memiliki akun login (user_id = null),
     * dan otomatis buatkan akun login User jika Admin mengisi Email & Password.
     */
    public function updateResellerRecord(Request $request, Reseller $reseller)
    {
        $actor = auth()->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();

        if (!$isHoldingSuperAdmin && (int) ($reseller->company_id ?: 1) !== (int) ($actor?->company_id ?: 1)) {
            abort(403, 'Anda tidak memiliki akses untuk mengubah data mitra perusahaan lain.');
        }

        $wantsLoginCreation = $request->filled('password');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => $wantsLoginCreation
                ? ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')]
                : ['nullable', 'string', 'email', 'max:255'],
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:6',
            'is_active' => 'boolean',
            'tier' => 'nullable|in:regular,master',
            'override_fee' => 'nullable|numeric|min:0',
            'can_sell_vouchers' => 'nullable|boolean',
            'can_pay_bills' => 'nullable|boolean',
            'balance' => 'nullable|numeric|min:0',
            'reseller_status' => 'nullable|in:active,pending,suspended',
        ]);

        $createdLoginEmail = null;

        DB::transaction(function () use ($reseller, $validated, $request, $wantsLoginCreation, &$createdLoginEmail) {
            $oldBalance = (float) $reseller->balance;
            if (array_key_exists('balance', $validated) && $validated['balance'] !== null && abs((float) $validated['balance'] - $oldBalance) > 0.009) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'balance' => 'Saldo reseller dikunci dan tidak dapat diubah manual dari Pengaturan Reseller. Gunakan menu Permintaan Isi Saldo (Tunai / Transfer / Kasbon) agar tercatat resmi di Pembukuan & Penagihan.',
                ]);
            }

            $tier = $validated['tier'] ?? $reseller->tier;
            if ($tier === 'master' && empty($reseller->referral_code)) {
                $reseller->referral_code = Reseller::generateReferralCode();
            }

            $reseller->outlet_name = trim($validated['name']);
            $reseller->tier = $tier;
            $reseller->status = $validated['reseller_status'] ?? ($reseller->status ?: 'active');
            $reseller->is_active = $request->boolean('is_active', true);

            if ($request->has('override_fee')) {
                $reseller->override_fee = ($validated['override_fee'] !== null && $validated['override_fee'] !== '') ? (float) $validated['override_fee'] : null;
            }
            if ($request->has('can_sell_vouchers')) {
                $reseller->can_sell_vouchers = $request->boolean('can_sell_vouchers');
            }
            if ($request->has('can_pay_bills')) {
                $reseller->can_pay_bills = $request->boolean('can_pay_bills');
            }

            // Jika Admin mengisi password + email, buatkan akun login User dan tautkan langsung ke Reseller ini
            if ($wantsLoginCreation && !$reseller->user_id) {
                $user = User::create([
                    'company_id' => (int) ($reseller->company_id ?: (auth()->user()?->company_id ?: 1)),
                    'name' => trim($validated['name']),
                    'email' => strtolower(trim($validated['email'])),
                    'phone' => User::sanitizePhone($validated['phone'] ?? ($reseller->customer?->phone ?: null)),
                    'password' => Hash::make($validated['password']),
                    'role' => 'reseller',
                    'area_id' => $reseller->customer?->area_id,
                    'address' => $reseller->customer?->address ?: 'Loket / Konter Mitra',
                    'is_active' => $reseller->is_active,
                ]);

                try {
                    $role = Role::firstOrCreate(['name' => 'reseller', 'guard_name' => 'web']);
                    $user->syncRoles([$role]);
                } catch (\Throwable $e) {}

                $reseller->user_id = $user->id;
                $createdLoginEmail = $user->email;

                if ($reseller->customer && !$reseller->customer->user_id) {
                    $reseller->customer->user_id = $user->id;
                }
            }

            $reseller->save();

            // Sinkronkan kontak dasar pelanggan terkait bila ada
            if ($reseller->customer) {
                $reseller->customer->name = trim($validated['name']);
                if (!empty($validated['email'])) {
                    $reseller->customer->email = strtolower(trim($validated['email']));
                }
                if (array_key_exists('phone', $validated) && $validated['phone'] !== null && $validated['phone'] !== '') {
                    $reseller->customer->phone = $validated['phone'];
                }
                $reseller->customer->save();
            }

            try {
                AuditLog::createLog(
                    'Update Reseller Record',
                    $reseller,
                    null,
                    'updated',
                    "Admin memperbarui data mitra {$reseller->outlet_name} (Reseller #{$reseller->id})"
                        . ($createdLoginEmail ? " sekaligus membuat akun login {$createdLoginEmail}" : '')
                );
            } catch (\Throwable $e) {}
        });

        $partnerName = trim($validated['name']);
        $msg = $createdLoginEmail
            ? "Data mitra '{$partnerName}' berhasil diperbarui dan akun login ({$createdLoginEmail}) telah dibuat."
            : "Data kemitraan '{$partnerName}' berhasil diperbarui.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Hapus data kemitraan Reseller yang belum memiliki akun login (tanpa menghapus data Customer).
     */
    public function destroyResellerRecord(Reseller $reseller)
    {
        $actor = auth()->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();

        if (!$isHoldingSuperAdmin && (int) ($reseller->company_id ?: 1) !== (int) ($actor?->company_id ?: 1)) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus data mitra perusahaan lain.');
        }

        $partnerName = $reseller->outlet_name ?: ($reseller->customer?->name ?: ('Mitra #' . $reseller->id));

        DB::transaction(function () use ($reseller, $partnerName) {
            try {
                AuditLog::createLog(
                    'Delete Reseller Record',
                    null,
                    null,
                    'deleted',
                    "Admin menghapus data kemitraan reseller {$partnerName} (Reseller ID: {$reseller->id})"
                );
            } catch (\Throwable $e) {}

            $reseller->purgeConnectedData();
            $reseller->delete();
        });

        return redirect()->back()->with('success', "Data kemitraan '{$partnerName}' berhasil dihapus (data pelanggan internet tetap aman).");
    }
}
