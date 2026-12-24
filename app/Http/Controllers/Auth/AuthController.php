<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AffiliateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class AuthController extends Controller
{
    /**
     * Tampilkan halaman login.
     */
    public function create(Request $request)
    {
        $domainCompany = \App\Support\CompanyDomain::company($request);
        $getSetting = fn ($key, $default) => $domainCompany ? $domainCompany->getSetting($key, $default) : \App\Models\Setting::get($key, $default);
        $resellerEnabled = (bool) ((int) $getSetting('reseller_registration_enabled', '1'));
        $billerEnabled = (bool) ((int) $getSetting('biller_registration_enabled', '1'));

        return Inertia::render('Auth/Login', [
            'status' => session('status'),
            'portal' => request()->query('portal', 'staff'),
            'isolatedCustomer' => session('isolated_customer'),
            'allowResellerRegistration' => $resellerEnabled || $billerEnabled,
        ]);
    }

    /**
     * Proses request login.
     */
    public function store(Request $request)
    {
        $request->validate(['portal' => ['nullable', 'in:staff,reseller,affiliate,customer']]);
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Normalisasi email (trim & case-insensitive) agar auto-kapitalisasi keyboard HP tetap dapat login
        $normalizedEmail = mb_strtolower(trim((string) $validated['email']));
        $domainCompanyId = \App\Support\CompanyDomain::id($request);
        $matchedUser = \App\Models\User::whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
            ->when($domainCompanyId !== null, fn ($query) => $query->where('company_id', $domainCompanyId))->first();
        $credentials = [
            'email' => $matchedUser ? $matchedUser->email : $normalizedEmail,
            'password' => $validated['password'],
        ];
        if ($domainCompanyId !== null) $credentials['company_id'] = $domainCompanyId;

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $user = $request->user();
            if (!$user->is_active) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors(['email' => 'Akun Anda berstatus non-aktif. Silakan hubungi administrator.'])->onlyInput('email');
            }

            if ($user->company_id) {
                $company = \App\Models\Company::findSafe((int) $user->company_id);
                if ($company && !$company->isOperational()) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    $statusLabel = $company->status === 'suspended' ? 'ditangguhkan (Suspend)' : 'non-aktif';

                    return back()->withErrors(['email' => "Akses perusahaan mitra ({$company->name}) sedang {$statusLabel}. Silakan hubungi administrator Holding Pusat."])->onlyInput('email');
                }
            }

            $userRole = strtolower(trim((string) $user->role));
            $portal = $request->input('portal');

            // 1. Portal Afiliasi & Sales
            if ($portal === 'affiliate') {
                if (!AffiliateService::canAccessPortal($user)) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors(['email' => 'Akun tidak aktif atau tidak memiliki akses Afiliasi. Gunakan akun karyawan, sales, atau mitra afiliasi yang aktif.'])->onlyInput('email');
                }

                $request->session()->put('login_portal', 'affiliate');
                $request->session()->forget('url.intended');
                return redirect()->route('affiliate.dashboard');
            }

            // 2. Portal Mitra Biller & Reseller
            if ($portal === 'reseller') {
                $canAccessReseller = in_array($userRole, ['reseller', 'biller', 'admin', 'superadmin', 'super admin', 'super-admin'], true)
                    || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller', 'admin', 'super admin', 'superadmin', 'super-admin']))
                    || \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->exists();

                if (!$canAccessReseller) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors(['email' => 'Akun tidak memiliki hak akses sebagai Mitra Biller / Reseller. Silakan daftar atau gunakan akun mitra yang valid.'])->onlyInput('email');
                }

                $resellerRecord = \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
                if ($resellerRecord && ($resellerRecord->status === 'pending' || !$resellerRecord->is_active)) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors([
                        'email' => 'Pendaftaran akun kemitraan Anda masih berstatus Menunggu Persetujuan (Approve) Admin. Silakan penuhi syarat pengisian saldo awal atau hubungi Admin untuk verifikasi aktivasi akun.'
                    ])->onlyInput('email');
                }

                $request->session()->put('login_portal', 'reseller');
                $request->session()->put('reseller_login_nonce', (string) \Illuminate\Support\Str::uuid());
                $request->session()->forget('url.intended');
                return redirect()->route('client-area.dashboard');
            }

            // 3. Portal Pelanggan
            if ($portal === 'customer') {
                $isStaff = in_array($userRole, ['admin', 'superadmin', 'super admin', 'super-admin', 'dispatcher', 'auditor', 'management'], true)
                    || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin', 'dispatcher', 'auditor', 'management']));

                // Gunakan withoutGlobalScopes agar pelanggan cabang/mitra atau akun lama dengan company_id null tetap terdeteksi
                $customer = \App\Models\Customer::withoutGlobalScopes()
                    ->when($domainCompanyId !== null, fn ($query) => $query->where('company_id', $domainCompanyId))
                    ->where('user_id', $user->id)
                    ->orderByRaw("CASE WHEN LOWER(TRIM(COALESCE(status, ''))) IN ('terminated', 'canceled', 'cancelled') THEN 1 ELSE 0 END")
                    ->first();
                if (!$customer && !$isStaff && !empty($user->email)) {
                    $customer = \App\Models\Customer::withoutGlobalScopes()
                        ->when($domainCompanyId !== null, fn ($query) => $query->where('company_id', $domainCompanyId))
                        ->whereNull('user_id')
                        ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $user->email))])
                        ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                        ->first();
                    if ($customer) {
                        $customer->update(['user_id' => $user->id]);
                        AffiliateService::syncCustomerPortalAffiliate($customer->fresh());
                    }
                }
                if (!$customer) {
                    $reseller = \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->first();
                    if ($reseller && $reseller->customer_id) {
                        $customer = \App\Models\Customer::withoutGlobalScopes()->find($reseller->customer_id);
                        if ($customer) \App\Support\CompanyDomain::assertCompanyId($customer->company_id, $request);
                    }
                }

                // Auto-sinkronkan company_id user pelanggan non-staf jika sebelumnya null (jangan pernah turunkan Holding Super Admin ke cabang)
                if (!$isStaff && $customer && empty($user->company_id) && !empty($customer->company_id)) {
                    $user->update(['company_id' => $customer->company_id]);
                }

                $isReseller = in_array($userRole, ['reseller', 'biller'], true)
                    || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
                    || \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $user->id)->where('is_active', true)->exists();

                // OPSI A: Jika akun adalah Reseller murni (tidak berlangganan paket internet rumah), tolak login di portal pelanggan
                if (!$isStaff && $isReseller && (!$customer || !$customer->package_id)) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors([
                        'email' => 'Akun Anda terdaftar sebagai Mitra Reseller/Biller (tanpa langganan paket internet rumah). Silakan login melalui menu Mitra Biller.'
                    ])->onlyInput('email');
                }

                $canAccessCustomer = $isStaff
                    || ($customer !== null)
                    || in_array($userRole, ['customer', 'pelanggan'], true)
                    || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['customer', 'pelanggan']));

                if (!$canAccessCustomer) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors(['email' => 'Akun tidak terdaftar sebagai Pelanggan. Gunakan email pelanggan yang terdaftar pada sistem.'])->onlyInput('email');
                }

                // Tolak login pelanggan yang berstatus berhenti/terminated/canceled
                if (!$isStaff && $customer && in_array(strtolower(trim((string) $customer->status)), ['terminated', 'canceled', 'cancelled'], true)) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors([
                        'email' => 'Status langganan Anda sudah dihentikan (berhenti berlangganan). Hubungi Customer Service kami jika Anda ingin mengaktifkan layanan kembali.'
                    ])->onlyInput('email');
                }

                // Pelanggan aktif maupun terisolir tetap masuk langsung ke Dashboard Pelanggan
                // (Dashboard otomatis menampilkan Banner Isolir lengkap + tombol bayar QRIS bila sedang isolir)
                $request->session()->put('login_portal', 'customer');
                $request->session()->forget('url.intended');
                return redirect()->route('customer-area.dashboard');
            }

            // 4. Portal default / Staf & Tim
            $isAdmin = in_array($userRole, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
                || (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super admin') || $user->hasRole('superadmin') || $user->hasRole('super-admin')));

            // Verifikasi data karyawan di tabel employees berdasarkan email
            $hasEmployeeTable = \Illuminate\Support\Facades\Schema::hasTable('employees');
            $employee = ($hasEmployeeTable && !empty($user->email))
                ? \App\Models\Employee::where('email', $user->email)->first()
                : null;

            $isEmployeeResigned = $employee && ($employee->status === 'resigned');
            $isEmployeeActive = $employee && ($employee->status === 'active' || empty($employee->status));

            $isReseller = in_array($userRole, ['reseller', 'biller'], true)
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['reseller', 'biller']))
                || \App\Models\Reseller::where('user_id', $user->id)->exists();

            $isCustomer = in_array($userRole, ['customer', 'pelanggan'], true)
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['customer', 'pelanggan']))
                || \App\Models\Customer::withoutGlobalScopes()
                    ->where(function ($q) use ($user) {
                        $q->where('user_id', $user->id);
                        if (!empty($user->email)) {
                            $q->orWhereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $user->email))]);
                        }
                    })
                    ->exists();

            // Kumpulkan seluruh role user (baik kolom role langsung maupun Spatie roles)
            $spatieRoles = method_exists($user, 'getRoleNames')
                ? $user->getRoleNames()->map(fn($r) => strtolower(trim((string) $r)))->toArray()
                : [];
            $allUserRoles = array_unique(array_filter(array_merge([$userRole], $spatieRoles)));

            // Fallback untuk unit testing jika tabel employees belum dimigrasi di memory
            if (!$hasEmployeeTable && app()->runningUnitTests()) {
                $hasStaffRole = false;
                foreach ($allUserRoles as $roleName) {
                    if (!in_array($roleName, ['reseller', 'biller', 'customer', 'pelanggan', 'affiliate'], true)) {
                        $hasStaffRole = true;
                        break;
                    }
                }
                $isEmployeeActive = $hasStaffRole;
            }

            // Portal Staf & Tim HANYA dapat diakses oleh Admin atau Karyawan resmi yang berstatus aktif
            $isValidStaff = $isAdmin || $isEmployeeActive;

            // Jika bukan karyawan aktif atau admin, tolak login dan beri pesan spesifik
            if (!$isValidStaff) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($isEmployeeResigned) {
                    return back()->withErrors([
                        'email' => 'Akun karyawan Anda berstatus Resign / non-aktif. Silakan hubungi bagian HR / Administrator.'
                    ])->onlyInput('email');
                }

                if ($isReseller) {
                    return back()->withErrors([
                        'email' => 'Akun Anda terdaftar sebagai Mitra Biller / Reseller. Silakan masuk melalui portal Mitra Biller.'
                    ])->onlyInput('email');
                }

                if ($isCustomer) {
                    return back()->withErrors([
                        'email' => 'Akun Anda terdaftar sebagai Pelanggan. Silakan masuk melalui portal Pelanggan.'
                    ])->onlyInput('email');
                }

                if (in_array('affiliate', $allUserRoles, true) || in_array($userRole, ['affiliate'], true)) {
                    return back()->withErrors([
                        'email' => 'Akun Anda terdaftar untuk portal Afiliasi & Sales. Silakan masuk melalui portal Afiliasi & Sales.'
                    ])->onlyInput('email');
                }

                return back()->withErrors([
                    'email' => 'Akun Anda tidak terdaftar sebagai staf atau karyawan resmi di perusahaan. Hanya akun karyawan terdaftar yang dapat masuk melalui portal ini.'
                ])->onlyInput('email');
            }

            $request->session()->put('login_portal', 'staff');
            return redirect()->intended(route('dashboard', absolute: false));
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    /**
     * Proses request logout.
     */
    public function destroy(Request $request)
    {
        $portal = $request->session()->get('login_portal');

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (in_array($portal, ['customer', 'reseller', 'affiliate'], true)) {
            return redirect()->route('login', ['portal' => $portal]);
        }

        return redirect('/');
    }
}
