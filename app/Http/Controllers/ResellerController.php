<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Reseller;
use App\Models\Setting;
use App\Services\WhatsAppGatewayService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class ResellerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Reseller::with([
            'customer.areaModel', 
            'customer.package', 
            'customer.user', 
            'user',
            'master.customer',
            'master.user',
            'downlines.customer',
            'downlines.user',
        ])
        ->withCount('downlines');

        if ($request->filled('tier') && in_array($request->tier, ['master', 'regular'])) {
            $query->where('tier', $request->tier);
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if ($request->filled('balance_filter')) {
            if ($request->balance_filter === 'positive') {
                $query->where('balance', '>', 0);
            } elseif ($request->balance_filter === 'zero') {
                $query->where('balance', '<=', 0);
            }
        }

        if ($request->filled('area_id')) {
            $areaId = $request->area_id;
            $query->where(function ($aq) use ($areaId) {
                $aq->whereHas('customer', function ($cq) use ($areaId) {
                    $cq->where('area_id', $areaId);
                })->orWhereHas('user', function ($uq) use ($areaId) {
                    $uq->where('area_id', $areaId);
                });
            });
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $cleanPhone = preg_replace('/\D/', '', $search);
            $query->where(function($q) use ($search, $cleanPhone) {
                $q->where('referral_code', 'like', "%{$search}%")
                  ->orWhere('outlet_name', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($cq) use ($search, $cleanPhone) {
                      $cq->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->when(!empty($cleanPhone), function($pq) use ($cleanPhone) {
                            $pq->orWhere('phone', 'like', "%{$cleanPhone}%");
                        });
                  })
                  ->orWhereHas('user', function($uq) use ($search, $cleanPhone) {
                      $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->when(!empty($cleanPhone), function($pq) use ($cleanPhone) {
                            $pq->orWhere('phone', 'like', "%{$cleanPhone}%");
                        });
                  });
            });
        }

        $resellers = $query->latest('resellers.id')->paginate(15)->withQueryString();

        $stats = [
            'total' => Reseller::count(),
            'master' => Reseller::where('tier', 'master')->count(),
            'regular' => Reseller::where('tier', 'regular')->count(),
            'active' => Reseller::where('is_active', true)->count(),
            'inactive' => Reseller::where('is_active', false)->count(),
            'total_balance' => (float) Reseller::sum('balance'),
        ];

        $masterOptions = Reseller::where('tier', 'master')
            ->with(['customer', 'user'])
            ->get()
            ->map(function ($m) {
                return [
                    'id' => $m->id,
                    'name' => $m->customer?->name ?: ($m->user?->name ?: ('Master #' . $m->id)),
                    'referral_code' => $m->referral_code,
                ];
            });

        $areas = \App\Models\Area::orderBy('name')->get(['id', 'name']);
        $voucherProfiles = \App\Models\VoucherProfile::resellerSellable()
            ->orderBy('price', 'asc')
            ->get(['id', 'name', 'duration', 'price']);

        $resellerSettings = [
            'reseller_feature_vouchers_enabled' => (bool) ((int) Setting::forActiveCompany('reseller_feature_vouchers_enabled', '0')),
            'reseller_feature_billing_enabled' => (bool) ((int) Setting::forActiveCompany('reseller_feature_billing_enabled', '1')),
            'reseller_min_deposit' => \App\Support\ResellerDepositPolicy::getResellerMinDeposit(),
            'biller_regular_min_deposit' => \App\Support\ResellerDepositPolicy::getBillerRegularMinDeposit(),
            'biller_reseller_min_deposit' => \App\Support\ResellerDepositPolicy::getBillerResellerMinDeposit(),
            'biller_min_deposit' => \App\Support\ResellerDepositPolicy::getMasterBillerMinDeposit(),
            'master_biller_repeat_min_deposit' => \App\Support\ResellerDepositPolicy::getMasterBillerRepeatMinDeposit(),
        ];

        $authUser = auth()->user();
        $canCreateReseller = !$authUser
            || $authUser->isAdmin()
            || $authUser->can('resellers_create')
            || $authUser->can('resellers_edit')
            || $authUser->can('resellers_balance_approve');

        return Inertia::render('Resellers/Index', [
            'resellers' => $resellers,
            'stats' => $stats,
            'masterOptions' => $masterOptions,
            'areas' => $areas,
            'voucherProfiles' => $voucherProfiles,
            'resellerSettings' => $resellerSettings,
            'canCreateReseller' => $canCreateReseller,
            'partnerTypes' => \App\Support\ResellerDepositPolicy::getAllTypesConfig(),
            'filters' => $request->only(['search', 'tier', 'status', 'balance_filter', 'area_id']),
            'portalConfig' => [
                'login_url' => \App\Support\CompanyDomain::urlForCompany(
                    \App\Models\Company::resolveActiveCompany()?->id ?? (auth()->user()?->company_id ?: null),
                    '/login?portal=reseller'
                ),
                'company_name' => ($activeBrand = \App\Support\CompanyDomain::companyBrandProfile())['name'],
                'company_phone' => $activeBrand['phone'],
            ],
        ]);
    }

    /**
     * Buat akun mitra Reseller / Master Biller baru langsung dari menu Data Reseller.
     */
    public function store(Request $request)
    {
        return app(\App\Http\Controllers\ResellerSettingController::class)->storeUser($request);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Reseller $reseller)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('resellers_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data kemitraan reseller.');
        }

        $validated = $request->validate([
            'outlet_name' => 'nullable|string|max:120',
            'balance' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'tier' => 'nullable|in:regular,master',
            'parent_id' => 'nullable|exists:resellers,id',
            'override_fee' => 'nullable|numeric|min:0',
            'can_sell_vouchers' => 'nullable|boolean',
            'voucher_payment_scheme' => 'nullable|in:flexible,consignment',
            'can_pay_bills' => 'nullable|boolean',
            'notes' => 'nullable|string|max:255',
        ]);

        if (array_key_exists('balance', $validated) && $validated['balance'] !== null) {
            $requestedBalance = (float) $validated['balance'];
            $currentBalance = (float) $reseller->balance;
            if (abs($requestedBalance - $currentBalance) > 0.009) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'balance' => 'Saldo reseller dikunci dan tidak dapat diubah manual dari Edit Data Reseller. Gunakan menu Permintaan Isi Saldo (Tunai / Transfer / Kasbon) agar tercatat resmi di Laporan Keuangan & Penagihan Reseller.',
                ]);
            }
        }
        unset($validated['balance']);

        if (array_key_exists('outlet_name', $validated)) {
            $trimmedOutlet = trim((string) $validated['outlet_name']);
            $validated['outlet_name'] = $trimmedOutlet !== '' ? $trimmedOutlet : null;
        }

        if (isset($validated['parent_id']) && (int)$validated['parent_id'] === (int)$reseller->id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'parent_id' => 'Mitra tidak dapat memilih dirinya sendiri sebagai sponsor/master.'
            ]);
        }

        if (!empty($validated['parent_id'])) {
            $parentIsMaster = Reseller::where('id', $validated['parent_id'])->where('tier', 'master')->exists();
            if (!$parentIsMaster) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'parent_id' => 'Sponsor yang dipilih harus berstatus Master Biller.'
                ]);
            }
        }

        if (isset($validated['tier']) && $validated['tier'] === 'master') {
            $validated['parent_id'] = null;
            if (empty($reseller->referral_code)) {
                $validated['referral_code'] = Reseller::generateReferralCode();
            }
        }

        unset($validated['notes']);

        $previousMasterUserId = null;
        if ($reseller->parent_id) {
            $oldMaster = Reseller::withoutGlobalScopes()->with('customer:id,user_id')->find($reseller->parent_id);
            $previousMasterUserId = (int) ($oldMaster?->user_id ?: ($oldMaster?->customer?->user_id ?: 0)) ?: null;
        }

        DB::transaction(function () use ($reseller, $validated, $previousMasterUserId) {
            $lockedReseller = Reseller::where('id', $reseller->id)->lockForUpdate()->firstOrFail();
            $lockedReseller->update($validated);
            \App\Services\AffiliateService::syncResellerAffiliateUpline($lockedReseller->fresh(), $previousMasterUserId);
        });

        return redirect()->back()->with('success', 'Data kemitraan Reseller berhasil diperbarui.');
    }

    /**
     * Ubah status Tier Reseller (Regular <-> Master)
     */
    public function toggleTier(Reseller $reseller)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('resellers_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah tier reseller.');
        }

        $reseller->loadMissing(['customer', 'user']);
        $displayName = $reseller->outlet_name
            ?: ($reseller->customer?->name ?: ($reseller->user?->name ?: ('Reseller #' . $reseller->id)));

        if ($reseller->tier === 'master') {
            $masterUserId = (int) ($reseller->user_id ?: ($reseller->customer?->user_id ?: 0)) ?: null;
            $downlineResellers = Reseller::where('parent_id', $reseller->id)->get();
            $downlineCount = $downlineResellers->count();
            // Lepaskan loket binaan agar tidak menunjuk ke sponsor yang bukan Master lagi
            Reseller::where('parent_id', $reseller->id)->update(['parent_id' => null]);
            foreach ($downlineResellers as $dlRes) {
                \App\Services\AffiliateService::syncResellerAffiliateUpline($dlRes->fresh(), $masterUserId);
            }
            $reseller->update(['tier' => 'regular']);
            $extra = $downlineCount > 0 ? " {$downlineCount} loket binaan dilepas menjadi Mandiri (Tanpa Sponsor)." : '';
            return redirect()->back()->with('success', "Status mitra {$displayName} diubah menjadi Reseller Biasa.{$extra}");
        } else {
            $oldMasterUserId = null;
            if ($reseller->parent_id) {
                $oldMaster = Reseller::withoutGlobalScopes()->with('customer:id,user_id')->find($reseller->parent_id);
                $oldMasterUserId = (int) ($oldMaster?->user_id ?: ($oldMaster?->customer?->user_id ?: 0)) ?: null;
            }
            $reseller->update([
                'tier' => 'master',
                'parent_id' => null,
                'referral_code' => $reseller->referral_code ?: Reseller::generateReferralCode(),
            ]);
            \App\Services\AffiliateService::syncResellerAffiliateUpline($reseller->fresh(), $oldMasterUserId);
            return redirect()->back()->with('success', "Mitra {$displayName} berhasil dipromosikan menjadi Master Biller / Distributor! Kode Referral: {$reseller->referral_code}");
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Reseller $reseller)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('resellers_delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus / mencabut akses reseller.');
        }

        DB::beginTransaction();
        try {
            $name = $reseller->customer?->name ?? $reseller->user?->name ?? ('Reseller #' . $reseller->id);
            $reseller->delete(); // Otomatis memicu Reseller::deleting -> purgeConnectedData()

            DB::commit();
            return redirect()->back()->with('success', "Akses Reseller {$name} berhasil dicabut. Tagihan belum lunas dibersihkan; tagihan lunas tetap diarsipkan untuk laporan keuangan.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menghapus data reseller: ' . $e->getMessage());
        }
    }

    /**
     * Create login account for reseller
     */
    public function createAccount(Request $request, Reseller $reseller)
    {
        if (auth()->check() && !auth()->user()->isAdmin() && !auth()->user()->can('resellers_create') && !auth()->user()->can('resellers_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat akun login reseller.');
        }

        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6'
        ]);

        $email = trim(strtolower($validated['email']));
        $password = $validated['password'];

        $customer = $reseller->customer;
        $name = mb_substr(trim((string) ($customer?->name ?: ('Reseller ' . $reseller->id))), 0, 255);
        $phone = User::sanitizePhone($customer?->phone);

        $existingUser = User::where('email', $email)->first();

        if (!$existingUser && $customer && $customer->user_id) {
            $existingUser = User::find($customer->user_id);
        }

        try {
            DB::transaction(function () use ($customer, $reseller, $existingUser, $email, $password, $name, $phone) {
                $role = Role::firstOrCreate(['name' => 'reseller']);

                if ($existingUser) {
                    $protectedRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'finance', 'hrd', 'hrd & finance', 'manager', 'dispatcher', 'auditor', 'management'];
                    $existingRoleLower = strtolower(trim((string) $existingUser->role));
                    if (
                        $existingUser->id === 1
                        || in_array($existingRoleLower, $protectedRoles, true)
                        || (method_exists($existingUser, 'hasAnyRole') && $existingUser->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
                    ) {
                        throw new \Exception('Email tersebut milik akun Administrator / Staf internal yang dilindungi dan tidak dapat ditimpa dari menu Reseller.');
                    }

                    $otherReseller = Reseller::where('user_id', $existingUser->id)
                        ->where('id', '!=', $reseller->id)
                        ->first();

                    if ($otherReseller) {
                        throw new \Exception('Email ini sudah digunakan oleh akun reseller lain.');
                    }

                    if (method_exists($existingUser, 'hasRole') && !$existingUser->hasRole('reseller')) {
                        $existingUser->assignRole($role);
                    }

                    $updateUser = ['is_active' => true];
                    if (!empty($password)) {
                        $updateUser['password'] = Hash::make($password);
                    }
                    $existingUser->update($updateUser);

                    $reseller->update(['user_id' => $existingUser->id]);

                    if ($customer && !$customer->user_id) {
                        $customer->update(['user_id' => $existingUser->id]);
                    }
                    \App\Services\AffiliateService::syncResellerAffiliateUpline($reseller->fresh());
                } else {
                    $user = User::create([
                        'company_id' => (int) ($reseller->company_id ?: ($customer?->company_id ?: (auth()->user()?->company_id ?: 1))),
                        'name' => $name,
                        'email' => $email,
                        'password' => Hash::make($password),
                        'phone' => $phone,
                        'role' => 'reseller',
                        'is_active' => true,
                    ]);

                    $user->assignRole($role);

                    $reseller->update(['user_id' => $user->id]);

                    if ($customer && !$customer->user_id) {
                        $customer->update(['user_id' => $user->id]);
                    }
                    \App\Services\AffiliateService::syncResellerAffiliateUpline($reseller->fresh());
                }
            });

            return redirect()->back()->with('success', 'Akun login reseller berhasil dibuat/ditautkan.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal membuat akun: ' . $e->getMessage());
        }
    }

    /**
     * Update akun login reseller (password dan email)
     */
    public function resetPassword(Request $request, Reseller $reseller)
    {
        if ($request->filled('email')) {
            $request->merge(['email' => trim(strtolower((string) $request->input('email')))]);
        }

        $validated = $request->validate([
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($reseller->user_id)],
            'password' => 'nullable|string|min:6',
        ]);

        if (!$reseller->user_id || !$reseller->user) {
            return redirect()->back()->with('error', 'Reseller ini belum memiliki akun.');
        }

        $protectedRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'finance', 'hrd', 'hrd & finance', 'manager', 'dispatcher', 'auditor', 'management'];
        $existingRoleLower = strtolower(trim((string) $reseller->user->role));
        if (
            $reseller->user->id === 1
            || in_array($existingRoleLower, $protectedRoles, true)
            || (method_exists($reseller->user, 'hasAnyRole') && $reseller->user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
        ) {
            abort(403, 'Akun Administrator / Staf internal yang dilindungi tidak dapat diubah dari menu Reseller.');
        }

        $userUpdates = [];
        if (!empty($validated['password'])) {
            $userUpdates['password'] = Hash::make($validated['password']);
        }
        if (!empty($validated['email']) && $validated['email'] !== $reseller->user->email) {
            $userUpdates['email'] = $validated['email'];
        }
        if (!$reseller->user->is_active) {
            $userUpdates['is_active'] = true;
        }

        $changed = false;
        if (!empty($userUpdates)) {
            $reseller->user->update($userUpdates);
            $changed = true;
        }

        $role = Role::firstOrCreate(['name' => 'reseller']);
        if (method_exists($reseller->user, 'hasRole') && !$reseller->user->hasRole('reseller')) {
            $reseller->user->assignRole($role);
            $changed = true;
        }
        if (empty($reseller->user->role) || $reseller->user->role === 'customer') {
            $reseller->user->update(['role' => 'reseller']);
            $changed = true;
        }

        if ($changed) {
            return redirect()->back()->with('success', 'Data akun login reseller berhasil diubah.');
        }

        return redirect()->back()->with('info', 'Tidak ada perubahan pada akun login.');
    }

    /**
     * Normalisasi nomor HP/WhatsApp ke format internasional (default 62 untuk Indonesia).
     */
    public static function normalizeWaPhone(?string $phone): string
    {
        return CustomerController::normalizeWaPhone($phone);
    }

    /**
     * Format template pesan WhatsApp pemberitahuan akun login Portal Reseller / Mitra Biller.
     */
    public function formatResellerPortalWaMessage(
        Reseller $reseller,
        string $email,
        ?string $plainPassword = null
    ): string {
        $reseller->loadMissing(['customer', 'user']);

        $companyId = $reseller->company_id ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: null));
        $brand = \App\Support\CompanyDomain::companyBrandProfile($companyId ? (int) $companyId : null);
        $companyName = $brand['name'];
        $companyPhone = $brand['phone'];
        $loginUrl = \App\Support\CompanyDomain::urlForCompany($companyId ? (int) $companyId : null, '/login?portal=reseller');
        $greeting = WhatsAppGatewayService::getTimeGreeting();

        $resellerName = $reseller->customer?->name
            ?: ($reseller->user?->name ?: ('Mitra Reseller #' . $reseller->id));
        $outletName = trim((string) ($reseller->outlet_name ?? ''));
        $tierLabel = \App\Support\ResellerDepositPolicy::resolvePartnerLabel($reseller);

        $msg = "🔐 *INFORMASI AKUN PORTAL RESELLER*\n";
        $msg .= "🏢 *{$companyName}*\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "Selamat {$greeting} *{$resellerName}*,\n";
        $msg .= "Berikut informasi akun login Anda untuk mengakses *Portal Mitra Biller & Reseller* *{$companyName}*:\n\n";

        $msg .= "👤 *DETAIL LOGIN PORTAL:*\n";
        $msg .= "• Link Login: {$loginUrl}\n";
        $msg .= "• Portal: *Mitra Biller & Master*\n";
        $msg .= "• Email / Username: `{$email}`\n";
        if ($plainPassword !== null && $plainPassword !== '') {
            $msg .= "• Password: `{$plainPassword}`\n";
        } else {
            $msg .= "• Password: _Gunakan password akun Anda sebelumnya (hubungi admin jika lupa untuk reset password)_\n";
        }
        $msg .= "• Tingkatan Mitra: *{$tierLabel}*\n";
        if ($outletName !== '') {
            $msg .= "• Nama Loket: *{$outletName}*\n";
        }
        if ($reseller->isMaster() && !empty($reseller->referral_code)) {
            $msg .= "• Kode Referral Master: `{$reseller->referral_code}`\n";
        }

        $features = [];
        if ($reseller->canSellVouchers()) {
            $features[] = '✓ Generate & jual voucher hotspot instan';
        }
        if ($reseller->canPayBills()) {
            $features[] = '✓ Layani pembayaran tagihan internet pelanggan (Loket Biller)';
        }
        $features[] = '✓ Pantau saldo dompet, riwayat mutasi & pengajuan top up';
        if ($reseller->isMaster()) {
            $features[] = '✓ Kelola jaringan loket binaan & transfer saldo P2P';
        }

        $msg .= "\n📱 *Fasilitas di Portal Reseller:*\n";
        $msg .= implode("\n", $features) . "\n";

        $msg .= "\n📌 *Cara Masuk Portal:*\n";
        $msg .= "1. Klik link login di atas\n";
        $msg .= "2. Pilih menu *Mitra Biller & Master*\n";
        $msg .= "3. Masukkan Email & Password di atas lalu klik *Masuk sekarang*\n";

        $msg .= "\n━━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "🔒 *Keamanan Akun:* Simpan informasi login ini dengan baik dan jangan bagikan password kepada pihak lain.";
        if ($companyPhone !== '') {
            $msg .= "\n📞 Bantuan / Admin: *{$companyPhone}*";
        }

        return $msg;
    }

    /**
     * Kirim pemberitahuan akun login Portal Reseller via WhatsApp (Gateway Otomatis / WhatsApp Web Link),
     * termasuk opsi pintar buat akun otomatis, reset password baru, dan aktivasi akses kemitraan.
     */
    public function sendPortalCredentialsWa(Request $request, Reseller $reseller)
    {
        if ($request->filled('email')) {
            $request->merge(['email' => trim(strtolower((string) $request->input('email')))]);
        }

        $validated = $request->validate([
            'phone' => 'nullable|string|max:40',
            'mode' => 'required|in:send_only,reset_and_send,create_and_send',
            'delivery' => 'required|in:gateway,wa_link',
            'email' => 'nullable|email|max:255',
            'password' => 'nullable|string|min:6|max:100',
            'activate_reseller' => 'nullable|boolean',
            'custom_message' => 'nullable|string|max:4000',
        ], [
            'email.email' => 'Format alamat email login tidak valid.',
            'password.min' => 'Password minimal harus terdiri dari 6 karakter.',
        ]);

        $reseller->loadMissing(['customer', 'user']);

        $rawPhone = !empty($validated['phone'])
            ? $validated['phone']
            : ($reseller->customer?->phone ?: ($reseller->user?->phone ?: ''));
        $normalizedPhone = self::normalizeWaPhone($rawPhone);

        if ($normalizedPhone === '' || strlen($normalizedPhone) < 9 || strlen($normalizedPhone) > 15) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp reseller tidak valid atau belum diisi. Masukkan nomor WA aktif (contoh: 081234567890).',
            ], 422);
        }

        $mode = $validated['mode'];
        $delivery = $validated['delivery'];
        $activateReseller = $request->boolean('activate_reseller', false);
        $plainPasswordForMsg = null;
        $accountAction = 'none';
        $wasActivated = false;

        try {
            $finalEmail = DB::transaction(function () use (
                $reseller,
                $validated,
                $mode,
                $activateReseller,
                $normalizedPhone,
                &$plainPasswordForMsg,
                &$accountAction,
                &$wasActivated
            ) {
                $customer = $reseller->customer;
                $resellerName = mb_substr(trim((string) ($customer?->name ?: ($reseller->user?->name ?: ('Reseller ' . $reseller->id)))), 0, 255);
                $role = Role::firstOrCreate(['name' => 'reseller']);

                if ($mode === 'create_and_send') {
                    $email = trim(strtolower((string) ($validated['email'] ?? '')));
                    $password = (string) ($validated['password'] ?? '');

                    if ($email === '' || $password === '') {
                        throw new \InvalidArgumentException('Email login dan password baru (min. 6 karakter) wajib diisi untuk membuat akun portal.');
                    }

                    if ($reseller->user) {
                        $emailTaken = User::where('email', $email)
                            ->where('id', '!=', $reseller->user->id)
                            ->exists();
                        if ($emailTaken) {
                            throw new \InvalidArgumentException('Email ini sudah digunakan oleh akun pengguna lain.');
                        }

                        $reseller->user->update([
                            'email' => $email,
                            'password' => Hash::make($password),
                            'is_active' => true,
                            'phone' => User::sanitizePhone($reseller->user->phone) ?: User::sanitizePhone($normalizedPhone),
                        ]);

                        if (method_exists($reseller->user, 'hasRole') && !$reseller->user->hasRole('reseller')) {
                            $reseller->user->assignRole($role);
                        }
                        if (empty($reseller->user->role) || $reseller->user->role === 'customer') {
                            $reseller->user->update(['role' => 'reseller']);
                        }

                        $plainPasswordForMsg = $password;
                        $accountAction = 'reset';
                        $targetEmail = $email;
                    } else {
                        $existingUser = User::where('email', $email)->first();
                        if (!$existingUser && $customer && $customer->user_id) {
                            $existingUser = User::find($customer->user_id);
                        }

                        if ($existingUser) {
                            $protectedRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'finance', 'hrd', 'hrd & finance', 'manager', 'dispatcher', 'auditor', 'management'];
                            $existingRoleLower = strtolower(trim((string) $existingUser->role));
                            if (
                                $existingUser->id === 1
                                || in_array($existingRoleLower, $protectedRoles, true)
                                || (method_exists($existingUser, 'hasAnyRole') && $existingUser->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
                            ) {
                                throw new \InvalidArgumentException('Email tersebut milik akun Administrator / Staf internal yang dilindungi dan tidak dapat direset dari menu Reseller.');
                            }

                            $otherReseller = Reseller::where('user_id', $existingUser->id)
                                ->where('id', '!=', $reseller->id)
                                ->first();

                            if ($otherReseller) {
                                throw new \InvalidArgumentException('Email ini sudah digunakan oleh akun reseller lain.');
                            }

                            if ($existingUser->email !== $email) {
                                $emailTaken = User::where('email', $email)
                                    ->where('id', '!=', $existingUser->id)
                                    ->exists();
                                if ($emailTaken) {
                                    throw new \InvalidArgumentException('Email ini sudah digunakan oleh akun pengguna lain.');
                                }
                            }

                            if (method_exists($existingUser, 'hasRole') && !$existingUser->hasRole('reseller')) {
                                $existingUser->assignRole($role);
                            }

                            $updateUser = [
                                'email' => $email,
                                'password' => Hash::make($password),
                                'is_active' => true,
                            ];
                            if (empty($existingUser->phone)) {
                                $updateUser['phone'] = User::sanitizePhone($customer?->phone) ?: User::sanitizePhone($normalizedPhone);
                            }
                            if (empty($existingUser->role) || $existingUser->role === 'customer') {
                                $updateUser['role'] = 'reseller';
                            }
                            $existingUser->update($updateUser);

                            $reseller->update(['user_id' => $existingUser->id]);
                            if ($customer && !$customer->user_id) {
                                $customer->update(['user_id' => $existingUser->id]);
                            }
                        } else {
                            $user = User::create([
                                'company_id' => (int) ($reseller->company_id ?: ($customer?->company_id ?: (auth()->user()?->company_id ?: 1))),
                                'name' => $resellerName,
                                'email' => $email,
                                'password' => Hash::make($password),
                                'phone' => User::sanitizePhone($customer?->phone) ?: User::sanitizePhone($normalizedPhone),
                                'role' => 'reseller',
                                'is_active' => true,
                            ]);

                            $user->assignRole($role);
                            $reseller->update(['user_id' => $user->id]);

                            if ($customer && !$customer->user_id) {
                                $customer->update(['user_id' => $user->id]);
                            }
                        }

                        $plainPasswordForMsg = $password;
                        $accountAction = 'created';
                        $targetEmail = $email;
                    }
                } elseif ($mode === 'reset_and_send') {
                    if (!$reseller->user) {
                        throw new \InvalidArgumentException('Reseller ini belum memiliki akun login. Gunakan opsi Buat Akun Otomatis & Kirim.');
                    }

                    $protectedRoles = ['admin', 'superadmin', 'super admin', 'super-admin', 'noc', 'finance', 'hrd', 'hrd & finance', 'manager', 'dispatcher', 'auditor', 'management'];
                    $existingRoleLower = strtolower(trim((string) $reseller->user->role));
                    if (
                        $reseller->user->id === 1
                        || in_array($existingRoleLower, $protectedRoles, true)
                        || (method_exists($reseller->user, 'hasAnyRole') && $reseller->user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']))
                    ) {
                        throw new \InvalidArgumentException('Akun Administrator / Staf internal yang dilindungi tidak dapat di-reset dari menu Reseller.');
                    }

                    $password = (string) ($validated['password'] ?? '');
                    if ($password === '') {
                        throw new \InvalidArgumentException('Password baru (min. 6 karakter) wajib diisi untuk reset password.');
                    }

                    $email = !empty($validated['email'])
                        ? trim(strtolower((string) $validated['email']))
                        : $reseller->user->email;

                    if ($email !== $reseller->user->email) {
                        $emailTaken = User::where('email', $email)
                            ->where('id', '!=', $reseller->user->id)
                            ->exists();
                        if ($emailTaken) {
                            throw new \InvalidArgumentException('Email ini sudah digunakan oleh akun pengguna lain.');
                        }
                    }

                    $reseller->user->update([
                        'email' => $email,
                        'password' => Hash::make($password),
                        'is_active' => true,
                    ]);

                    if (method_exists($reseller->user, 'hasRole') && !$reseller->user->hasRole('reseller')) {
                        $reseller->user->assignRole($role);
                    }
                    if (empty($reseller->user->role) || $reseller->user->role === 'customer') {
                        $reseller->user->update(['role' => 'reseller']);
                    }

                    $plainPasswordForMsg = $password;
                    $accountAction = 'reset';
                    $targetEmail = $email;
                } else {
                    // send_only
                    if (!$reseller->user) {
                        throw new \InvalidArgumentException('Reseller ini belum memiliki akun login portal. Aktifkan pembuatan akun terlebih dahulu.');
                    }

                    if (!$reseller->user->is_active && $activateReseller) {
                        $reseller->user->update(['is_active' => true]);
                    }
                    if (method_exists($reseller->user, 'hasRole') && !$reseller->user->hasRole('reseller')) {
                        $reseller->user->assignRole($role);
                    }

                    $targetEmail = $reseller->user->email;
                }

                if ($activateReseller && (!$reseller->is_active || $reseller->status === 'pending')) {
                    $reseller->update([
                        'is_active' => true,
                        'status' => 'active',
                    ]);
                    $wasActivated = true;
                }

                return $targetEmail;
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('[ResellerController::sendPortalCredentialsWa] Account transaction error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses akun login reseller: ' . $e->getMessage(),
            ], 500);
        }

        $freshReseller = $reseller->fresh(['customer', 'user']);
        $targetCompanyId = $freshReseller->company_id ?: ($freshReseller->customer?->company_id ?: ($freshReseller->user?->company_id ?: null));
        $loginUrl = \App\Support\CompanyDomain::urlForCompany($targetCompanyId ? (int) $targetCompanyId : null, '/login?portal=reseller');

        $customMessage = trim((string) ($validated['custom_message'] ?? ''));
        if ($customMessage !== '') {
            $finalMessage = str_replace(
                ['{{email}}', '{{password}}', '{{login_url}}'],
                [$finalEmail, (string) ($plainPasswordForMsg ?? ''), $loginUrl],
                $customMessage
            );
        } else {
            $finalMessage = $this->formatResellerPortalWaMessage($freshReseller, $finalEmail, $plainPasswordForMsg);
        }

        $waUrl = 'https://api.whatsapp.com/send?phone=' . $normalizedPhone . '&text=' . rawurlencode($finalMessage);

        $auditSummaryParts = ["Kirim info akun portal ({$finalEmail}) ke WA {$normalizedPhone}"];
        if ($accountAction === 'created') {
            $auditSummaryParts[] = 'akun baru dibuat';
        } elseif ($accountAction === 'reset') {
            $auditSummaryParts[] = 'password direset';
        }
        if ($wasActivated) {
            $auditSummaryParts[] = 'akses kemitraan diaktifkan';
        }
        $auditSummaryParts[] = $delivery === 'gateway' ? 'via WA Gateway' : 'via link WhatsApp';
        $auditNote = implode(' • ', $auditSummaryParts);

        if ($delivery === 'gateway') {
            $sendRes = ['success' => false, 'message' => 'WhatsApp Gateway tidak merespons.'];
            try {
                $waService = app(WhatsAppGatewayService::class);
                $sendRes = $waService->sendMessage($normalizedPhone, $finalMessage);
            } catch (\Throwable $e) {
                Log::warning("[ResellerController::sendPortalCredentialsWa] WA Gateway exception for {$normalizedPhone}: " . $e->getMessage());
                $sendRes = [
                    'success' => false,
                    'message' => 'Koneksi ke WA Gateway gagal: ' . $e->getMessage(),
                ];
            }

            $gatewaySent = !empty($sendRes['success']);

            try {
                AuditLog::createLog(
                    'Kirim Akun Portal Reseller WA',
                    $freshReseller,
                    $freshReseller->is_active ? 'active' : 'inactive',
                    $freshReseller->is_active ? 'active' : 'inactive',
                    $auditNote . ($gatewaySent ? ' (Terkirim)' : ' (Gateway offline/gagal)')
                );
            } catch (\Throwable $e) {
                Log::warning('[ResellerController::sendPortalCredentialsWa] AuditLog error: ' . $e->getMessage());
            }

            if ($gatewaySent) {
                $msgText = "Informasi akun portal reseller berhasil dikirim via WhatsApp Gateway ke {$normalizedPhone}.";
                if ($accountAction === 'created') {
                    $msgText = "Akun portal dibuat & informasi login berhasil dikirim via WhatsApp Gateway ke {$normalizedPhone}.";
                } elseif ($accountAction === 'reset') {
                    $msgText = "Password diperbarui & informasi login berhasil dikirim via WhatsApp Gateway ke {$normalizedPhone}.";
                }

                return response()->json([
                    'success' => true,
                    'delivered_via' => 'gateway',
                    'gateway_offline' => false,
                    'message' => $msgText,
                    'phone' => $normalizedPhone,
                    'email' => $finalEmail,
                    'account_action' => $accountAction,
                    'activated' => $wasActivated,
                    'wa_url' => $waUrl,
                    'composed_message' => $finalMessage,
                    'reseller_is_active' => (bool) $freshReseller->is_active,
                    'has_account' => (bool) $freshReseller->user_id,
                ]);
            }

            $fallbackNotice = $accountAction !== 'none'
                ? 'Akun/password sudah tersimpan di sistem, namun WhatsApp Gateway sedang tidak terhubung. Klik "Buka WhatsApp Web/App" untuk langsung mengirim pesannya.'
                : ($sendRes['message'] ?? 'WhatsApp Gateway sedang tidak terhubung. Gunakan tombol "Buka WhatsApp Web/App" untuk mengirim secara manual.');

            return response()->json([
                'success' => false,
                'delivered_via' => 'gateway_failed',
                'gateway_offline' => true,
                'message' => $fallbackNotice,
                'gateway_error' => $sendRes['message'] ?? null,
                'phone' => $normalizedPhone,
                'email' => $finalEmail,
                'account_action' => $accountAction,
                'activated' => $wasActivated,
                'wa_url' => $waUrl,
                'composed_message' => $finalMessage,
                'reseller_is_active' => (bool) $freshReseller->is_active,
                'has_account' => (bool) $freshReseller->user_id,
            ]);
        }

        // Delivery via wa_link
        try {
            AuditLog::createLog(
                'Kirim Akun Portal Reseller WA',
                $freshReseller,
                $freshReseller->is_active ? 'active' : 'inactive',
                $freshReseller->is_active ? 'active' : 'inactive',
                $auditNote
            );
        } catch (\Throwable $e) {
            Log::warning('[ResellerController::sendPortalCredentialsWa] AuditLog error: ' . $e->getMessage());
        }

        $linkSuccessMsg = 'Pesan WhatsApp akun portal siap dikirim.';
        if ($accountAction === 'created') {
            $linkSuccessMsg = 'Akun portal reseller berhasil dibuat & pesan WhatsApp siap dikirim.';
        } elseif ($accountAction === 'reset') {
            $linkSuccessMsg = 'Password portal reseller berhasil direset & pesan WhatsApp siap dikirim.';
        }

        return response()->json([
            'success' => true,
            'delivered_via' => 'wa_link',
            'gateway_offline' => false,
            'message' => $linkSuccessMsg,
            'phone' => $normalizedPhone,
            'email' => $finalEmail,
            'account_action' => $accountAction,
            'activated' => $wasActivated,
            'wa_url' => $waUrl,
            'composed_message' => $finalMessage,
            'reseller_is_active' => (bool) $freshReseller->is_active,
            'has_account' => (bool) $freshReseller->user_id,
        ]);
    }
}
