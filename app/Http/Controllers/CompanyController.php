<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    /**
     * Resolusi konteks akses manajemen mitra:
     * - Super Admin Holding Pusat: akses penuh ke seluruh perusahaan mitra.
     * - Owner / Full Mitra (role 'owner mitra'): akses self-service profil & pengaturan perusahaannya sendiri.
     * - Admin Mitra biasa & karyawan Mitra: diblokir 403.
     */
    protected function resolveManagementContext(?User $user): array
    {
        if (!$user) {
            return ['allowed' => false, 'is_holding_super_admin' => false, 'company_id' => null];
        }

        $homeCompanyId = (int) ($user->company_id ?: 1);
        $homeCompany = Company::findSafe($homeCompanyId);
        $isHomeHolding = $homeCompanyId === 1 || ($homeCompany && $homeCompany->is_holding);

        $isSuperAdmin = method_exists($user, 'isSuperAdmin')
            ? $user->isSuperAdmin()
            : (in_array(strtolower((string) ($user->role ?? '')), ['super admin', 'superadmin', 'super-admin'], true)
                || ($isHomeHolding && ($user->role === 'admin' || (method_exists($user, 'hasRole') && $user->hasRole('admin')))));

        if ($isHomeHolding && $isSuperAdmin) {
            return ['allowed' => true, 'is_holding_super_admin' => true, 'company_id' => null];
        }

        if (!$isHomeHolding && $homeCompany && method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra()) {
            return [
                'allowed' => true,
                'is_holding_super_admin' => false,
                'company_id' => (int) $homeCompany->id,
            ];
        }

        return ['allowed' => false, 'is_holding_super_admin' => false, 'company_id' => null];
    }

    /**
     * Tampilkan daftar seluruh mitra (Holding) atau profil mandiri perusahaan mitra (Self-Service)
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $ctx = $this->resolveManagementContext($user);
        if (!$ctx['allowed']) {
            abort(403, 'Akses terbatas hanya untuk Super Admin Holding atau Admin Mitra berwenang.');
        }

        $isHoldingSuperAdmin = $ctx['is_holding_super_admin'];

        $companiesQuery = Company::withCount(['users', 'customers', 'invoices'])
            ->orderBy('id', 'asc');
        if (!$isHoldingSuperAdmin) {
            $companiesQuery->where('id', $ctx['company_id']);
        }

        $isolationSchedule = app(\App\Services\BillingIsolationSchedule::class);
        $companies = $companiesQuery->get()
            ->map(function ($c) use ($isolationSchedule) {
                $sched = $isolationSchedule->settings((int) $c->id);
                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'code' => $c->code,
                    'brand_name' => $c->brand_name,
                    'tagline' => $c->tagline,
                    'logo_url' => $c->logo_url ? asset('storage/' . $c->logo_url) : null,
                    'phone' => $c->phone,
                    'email' => $c->email,
                    'address' => $c->address,
                    'status' => $c->status,
                    'max_customers' => $c->max_customers,
                    'allowed_modules' => $c->allowed_modules ?: ['billing', 'customers', 'tickets', 'attendance'],
                    'is_holding' => (bool) $c->is_holding,
                    'mitra_type' => $c->resolveMitraType(),
                    'mitra_type_label' => $c->getMitraTypeLabel(),
                    'users_count' => $c->users_count,
                    'customers_count' => $c->customers_count,
                    'invoices_count' => $c->invoices_count,
                    'bank_mode' => $c->getBankMode(),
                    'payment_banks' => $c->is_holding
                        ? (json_decode((string) ($c->getOwnSetting('payment_banks') ?: \App\Models\Setting::get('payment_banks', '[]')), true) ?: [])
                        : (json_decode((string) ($c->getOwnSetting('payment_banks', '[]') ?: '[]'), true) ?: []),
                    'invoice_issue_date' => (int) ($sched['invoice_issue_date'] ?? $c->getSetting('invoice_issue_date', 1)),
                    'billing_cycle' => $c->getSetting('billing_cycle', 'anniversary'),
                    'billing_type' => $c->getSetting('billing_type', 'prabayar'),
                    'prorata_first_month' => (string) $c->getSetting('prorata_first_month', '1') === '1',
                    'prorata_formula' => $c->getSetting('prorata_formula', 'exact_days'),
                    'isolate_mode' => $sched['isolate_mode'],
                    'isolate_days' => (int) $sched['isolate_days'],
                    'isolate_day' => $isolationSchedule->displayDay($sched),
                    'isolate_time' => $sched['isolate_time'],
                    'tax_ppn' => (float) $c->getSetting('tax_ppn', 0),
                    'tax_bhp' => (float) $c->getSetting('tax_bhp', 0),
                    'tax_uso' => (float) $c->getSetting('tax_uso', 0),
                    'pg_mode' => $c->getPgMode(),
                    'pg_provider' => $c->getOwnSetting('pg_provider')
                        ?: ($c->getOwnSetting('midtrans_server_key') ? 'midtrans'
                            : ($c->getOwnSetting('tripay_api_key') ? 'tripay'
                                : ($c->is_holding ? \App\Models\Setting::get('pg_provider', 'none') : 'none'))),
                    'pg_environment' => $c->getOwnSetting('pg_environment')
                        ?: ($c->is_holding ? \App\Models\Setting::get('pg_environment', 'sandbox') : 'sandbox'),
                    'pg_merchant_id' => $c->getOwnSetting('pg_merchant_id')
                        ?: ($c->getOwnSetting('midtrans_merchant_id')
                            ?: ($c->getOwnSetting('tripay_merchant_code')
                                ?: ($c->is_holding ? \App\Models\Setting::get('pg_merchant_id', '') : ''))),
                    'pg_api_key' => $c->getOwnSetting('pg_api_key')
                        ?: ($c->getOwnSetting('midtrans_server_key')
                            ?: ($c->getOwnSetting('tripay_api_key')
                                ?: ($c->is_holding ? \App\Models\Setting::get('pg_api_key', '') : ''))),
                    'pg_private_key' => $c->getOwnSetting('pg_private_key')
                        ?: ($c->getOwnSetting('tripay_private_key')
                            ?: ($c->is_holding ? \App\Models\Setting::get('pg_private_key', '') : '')),
                    'pg_callback_token' => $c->getOwnSetting('pg_callback_token')
                        ?: ($c->is_holding ? \App\Models\Setting::get('pg_callback_token', '') : ''),
                    'midtrans_server_key' => $c->getOwnSetting('midtrans_server_key'),
                    'midtrans_merchant_id' => $c->getOwnSetting('midtrans_merchant_id'),
                    'features' => $c->getFeatures(),
                    'created_at' => $c->created_at ? $c->created_at->format('d M Y') : '-',
                ];
            });

        $myCompany = !$isHoldingSuperAdmin ? Company::findSafe((int) $ctx['company_id']) : null;

        return Inertia::render('Settings/Companies/Index', [
            'companies' => $companies,
            'is_holding_super_admin' => $isHoldingSuperAdmin,
            'can_self_manage_features' => $isHoldingSuperAdmin ? true : ($myCompany?->hasFeature('mitra_self_manage_features') ?? false),
            'active_company_id' => $isHoldingSuperAdmin ? session('active_company_id', 'all') : $ctx['company_id'],
            'available_modules' => [
                ['id' => 'customers', 'name' => 'Data Pelanggan & PSB', 'desc' => 'Manajemen pelanggan, survey, instalasi, dan aktivasi'],
                ['id' => 'billing', 'name' => 'Billing & Invoice Mandiri', 'desc' => 'Penerbitan tagihan, rekening bank mitra, dan konfirmasi lunas'],
                ['id' => 'tickets', 'name' => 'Tiket Operasional & Komplain', 'desc' => 'PGK (komplain), PGJ (gangguan jalur), PGS (sigap), CBP (cabut)'],
                ['id' => 'attendance', 'name' => 'Presensi & GPS Karyawan', 'desc' => 'Absensi harian, tracking GPS teknisi, dan izin/sakit'],
                ['id' => 'best_attendance', 'name' => 'Absen Terbaik & Leaderboard', 'desc' => 'Papan peringkat kedisiplinan, absen terburuk & reward juara karyawan'],
                ['id' => 'payroll', 'name' => 'Penggajian & Insentif Internal', 'desc' => 'Hitung gaji dan insentif karyawan mitra'],
                ['id' => 'target_market', 'name' => 'Target Market & Bonus Closing', 'desc' => 'Program target penjualan, kuota cabang & bonus closing sales/teknisi'],
                ['id' => 'materials', 'name' => 'Logistik & Stok Gudang Mitra', 'desc' => 'Pendataan stok modem, kabel, dan surat jalan material'],
                ['id' => 'vouchers', 'name' => 'Sistem Hotspot & Voucher', 'desc' => 'Generate dan cetak voucher hotspot WiFi'],
                ['id' => 'resellers', 'name' => 'Mitra Loket & Reseller Kasbon', 'desc' => 'Manajemen loket pembayaran tagihan agen mitra'],
                ['id' => 'affiliates', 'name' => 'Afiliasi, Sales & Komisi Mitra', 'desc' => 'Portal sales/afiliasi (/affiliate), booking komisi, jaringan multi-tier & pencairan saldo'],
                ['id' => 'customer_portal', 'name' => 'Portal Pelanggan Mandiri (/my)', 'desc' => 'Portal login pelanggan (/my) untuk cek tagihan, unggah bukti bayar, & kelola WiFi hotspot'],
                ['id' => 'network', 'name' => 'Topologi, GIS Map & Perangkat FTTH', 'desc' => 'Peta GIS, topologi, data OLT, ODC, ODP, ONT, dan rollout FTTH mitra'],
                ['id' => 'network_data', 'name' => 'Data Jaringan', 'desc' => 'Monitoring rekap Data Jaringan per area/ODP serta data cabut perangkat (independen tanpa wajib OSP FTTH penuh)'],
                ['id' => 'radar_tikor', 'name' => 'Radar Tikor (Koordinat & Rute)', 'desc' => 'Pemindaian titik koordinat (Tikor) pelanggan, pencarian ODP terdekat, & rute lapangan'],
                ['id' => 'dashboard_realtime', 'name' => 'Dashboard Realtime Monitoring', 'desc' => 'Monitoring live koneksi PPPoE, voucher, RADIUS & deteksi gangguan massal'],
                ['id' => 'data_migration', 'name' => 'Data Migration Center Mandiri', 'desc' => 'Impor massal CSV/Excel, 1-klik tarik MikroTik & migrasi FreeRADIUS mandiri'],
            ],
            'available_features' => Company::featureDefinitions(),
            'available_mitra_types' => collect(Company::MITRA_TYPES)
                ->map(fn (string $label, string $id) => ['id' => $id, 'name' => $label])
                ->values()
                ->all(),
            'available_pg_providers' => [
                ['id' => 'tripay', 'name' => 'Tripay (QRIS, VA Bank Lengkap, Retail)'],
                ['id' => 'midtrans', 'name' => 'Midtrans (Snap PopUp, QRIS, VA)'],
                ['id' => 'xendit', 'name' => 'Xendit (XenPayments, VA, QRIS, E-Wallet)'],
                ['id' => 'duitku', 'name' => 'Duitku (PopUp & Redirect, Semua Bank)'],
                ['id' => 'ipaymu', 'name' => 'iPaymu (Direct Payment ISP)'],
                ['id' => 'paydisini', 'name' => 'Paydisini (Fee Kompetitif MikroTik)'],
                ['id' => 'mayar', 'name' => 'Mayar (Invoice Modern & Link Instan)'],
                ['id' => 'simulator', 'name' => 'Sandbox Simulator Testing'],
            ],
            'company_presets' => [
                [
                    'id' => 'full_isp',
                    'name' => 'ISP Lengkap (Standar Pusat)',
                    'desc' => 'Semua modul & alur operasional penuh aktif (Absen, Survey/Pasang, Fee, Material, FTTH, Data Jaringan, Radar Tikor, CBP, Voucher, Reseller, Afiliasi, Portal Pelanggan, Migrasi)',
                    'allowed_modules' => ['customers', 'billing', 'tickets', 'attendance', 'best_attendance', 'payroll', 'target_market', 'materials', 'vouchers', 'resellers', 'affiliates', 'customer_portal', 'network', 'network_data', 'radar_tikor', 'dashboard_realtime', 'data_migration'],
                    'features' => array_fill_keys(Company::FEATURE_KEYS, true),
                    'pg_mode' => 'inherit_holding',
                    'bank_mode' => 'inherit_holding',
                ],
                [
                    'id' => 'network_radar_isp',
                    'name' => 'ISP + Data Jaringan & Radar Tikor',
                    'desc' => 'Pelanggan, Billing, Pasang Teknisi Sederhana (ODP/ONT/Foto), Komplain, Voucher, Reseller, Portal Pelanggan, Realtime, Data Jaringan & Radar Tikor. Tanpa Survey wajib, Absen, Payroll, Material, & Rollout OLT/ODP berat',
                    'allowed_modules' => ['customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal', 'network_data', 'radar_tikor', 'dashboard_realtime', 'data_migration'],
                    'features' => [
                        'psb_survey_required' => false,
                        'psb_install_enabled' => true,
                        'fee_booking_enabled' => false,
                        'fee_survey_enabled' => false,
                        'fee_installation_enabled' => false,
                        'material_tracking_enabled' => false,
                        'ftth_required' => false,
                        'cbp_dismantle_enabled' => false,
                        'network_data_enabled' => true,
                        'radar_tikor_enabled' => true,
                        'dashboard_finance_enabled' => true,
                        'dashboard_vouchers_enabled' => true,
                        'dashboard_tickets_enabled' => true,
                        'dashboard_ftth_enabled' => false,
                        'dashboard_attendance_enabled' => false,
                        'affiliate_customer_booking_enabled' => false,
                        'mitra_self_manage_features' => true,
                    ],
                    'pg_mode' => 'disabled',
                    'bank_mode' => 'custom',
                ],
                [
                    'id' => 'compact_isp',
                    'name' => 'Mitra ISP Ringkas',
                    'desc' => 'Fokus Pelanggan, Billing, Pasang Teknisi Sederhana, Komplain, Voucher, Portal Pelanggan, Realtime & Migrasi Mandiri. Tanpa Survey wajib, Data Jaringan, Radar Tikor, Afiliasi, Absen, Payroll, Material, & FTTH',
                    'allowed_modules' => ['customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal', 'dashboard_realtime', 'data_migration'],
                    'features' => [
                        'psb_survey_required' => false,
                        'psb_install_enabled' => true,
                        'fee_booking_enabled' => false,
                        'fee_survey_enabled' => false,
                        'fee_installation_enabled' => false,
                        'material_tracking_enabled' => false,
                        'ftth_required' => false,
                        'cbp_dismantle_enabled' => false,
                        'network_data_enabled' => false,
                        'radar_tikor_enabled' => false,
                        'dashboard_finance_enabled' => true,
                        'dashboard_vouchers_enabled' => true,
                        'dashboard_tickets_enabled' => true,
                        'dashboard_ftth_enabled' => false,
                        'dashboard_attendance_enabled' => false,
                        'affiliate_customer_booking_enabled' => false,
                        'mitra_self_manage_features' => true,
                    ],
                    'pg_mode' => 'disabled',
                    'bank_mode' => 'custom',
                ],
                [
                    'id' => 'rtrw_manual',
                    'name' => 'Mitra RT/RW Net Simpel',
                    'desc' => 'Booking, Pasang Teknisi Sederhana (atau langsung aktif), Portal Pelanggan, pembayaran manual/tunai tanpa Payment Gateway, tanpa Survey wajib, Afiliasi, Data Jaringan, Radar Tikor, Fee, Absen, FTTH & CBP',
                    'allowed_modules' => ['customers', 'billing', 'vouchers', 'customer_portal', 'data_migration'],
                    'features' => [
                        'psb_survey_required' => false,
                        'psb_install_enabled' => true,
                        'fee_booking_enabled' => false,
                        'fee_survey_enabled' => false,
                        'fee_installation_enabled' => false,
                        'material_tracking_enabled' => false,
                        'ftth_required' => false,
                        'cbp_dismantle_enabled' => false,
                        'network_data_enabled' => false,
                        'radar_tikor_enabled' => false,
                        'dashboard_finance_enabled' => true,
                        'dashboard_vouchers_enabled' => true,
                        'dashboard_tickets_enabled' => false,
                        'dashboard_ftth_enabled' => false,
                        'dashboard_attendance_enabled' => false,
                        'affiliate_customer_booking_enabled' => false,
                        'mitra_self_manage_features' => true,
                    ],
                    'pg_mode' => 'disabled',
                    'bank_mode' => 'custom',
                ],
            ],
        ]);
    }

    /**
     * Daftarkan Mitra Baru + Akun Admin Utama Mitra
     */
    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user || !method_exists($user, 'isSuperAdmin') || !$user->isSuperAdmin()) {
            abort(403, 'Akses terbatas hanya untuk Super Admin Holding.');
        }

        $this->sanitizeRequestFinancialFields($request);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:20|unique:companies,code|alpha_dash',
            'brand_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string',
            'max_customers' => 'nullable|integer|min:1',
            'mitra_type' => 'nullable|in:mitra_reseller,pop',
            'allowed_modules' => 'nullable|array',
            'admin_name' => 'required|string|max:100',
            'admin_email' => 'required|email|max:100|unique:users,email',
            'admin_password' => 'required|string|min:6',
            'bank_mode' => 'nullable|in:inherit_holding,custom,disabled',
            'payment_banks' => ['nullable', 'array', 'required_if:bank_mode,custom'],
            'payment_banks.*.bank_name' => 'required|string|max:80',
            'payment_banks.*.account_number' => 'required|string|max:80',
            'payment_banks.*.account_name' => 'required|string|max:120',
            'invoice_issue_date' => 'nullable|integer|min:1|max:28',
            'billing_cycle' => 'nullable|string|in:calendar,anniversary',
            'billing_type' => 'nullable|string|in:prabayar,pascabayar',
            'prorata_first_month' => 'nullable|boolean',
            'prorata_formula' => 'nullable|string|in:exact_days,fixed_30,mid_month',
            'isolate_mode' => 'nullable|string|in:due_days,fixed_date',
            'isolate_days' => 'nullable|integer|min:0|max:90',
            'isolate_day' => 'nullable|integer|min:1|max:31',
            'isolate_time' => 'nullable|date_format:H:i',
            'tax_ppn' => 'nullable|numeric|min:0|max:100',
            'tax_bhp' => 'nullable|numeric|min:0|max:100',
            'tax_uso' => 'nullable|numeric|min:0|max:100',
            'pg_mode' => 'nullable|in:disabled,inherit_holding,custom',
            'pg_provider' => 'required_if:pg_mode,custom|nullable|in:tripay,midtrans,xendit,duitku,ipaymu,paydisini,mayar,simulator',
            'pg_environment' => 'nullable|in:sandbox,production',
            'pg_merchant_id' => 'nullable|string|max:150',
            'pg_api_key' => 'required_if:pg_mode,custom|nullable|string|max:255',
            'pg_private_key' => 'nullable|string|max:255',
            'pg_callback_token' => 'nullable|string|max:255',
            'midtrans_server_key' => 'nullable|string',
            'midtrans_merchant_id' => 'nullable|string',
            'features' => 'nullable|array',
        ], [
            'payment_banks.required_if' => 'Jika memilih Rekening Bank Mandiri Mitra, wajib menambahkan minimal 1 rekening bank yang lengkap.',
            'payment_banks.*.bank_name.required' => 'Nama Bank pada daftar rekening wajib diisi.',
            'payment_banks.*.account_number.required' => 'Nomor Rekening wajib diisi.',
            'payment_banks.*.account_name.required' => 'Nama Pemilik Rekening wajib diisi.',
            'pg_provider.required_if' => 'Provider Payment Gateway wajib dipilih untuk mode Mandiri.',
            'pg_api_key.required_if' => 'API Key / Server Key wajib diisi untuk Payment Gateway Mandiri.',
        ]);

        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($validated) {
            $cleanBrand = trim((string) ($validated['brand_name'] ?? ''));
            $company = Company::create([
                'name' => trim($validated['name']),
                'code' => strtoupper(trim($validated['code'])),
                'brand_name' => $cleanBrand !== '' ? $cleanBrand : trim($validated['name']),
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'max_customers' => $validated['max_customers'] ?? null,
                'allowed_modules' => $validated['allowed_modules'] ?? ['billing', 'customers', 'tickets', 'attendance'],
                'status' => 'active',
                'is_holding' => false,
            ]);

            $this->persistMitraType($company, $validated['mitra_type'] ?? null);
            $this->persistCompanySettings($company, $validated);

            // Buat Akun Admin Utama untuk Mitra tersebut
            $adminUser = User::create([
                'company_id' => $company->id,
                'name' => trim($validated['admin_name']),
                'email' => strtolower(trim($validated['admin_email'])),
                'password' => Hash::make($validated['admin_password']),
                'role' => 'admin',
                'is_active' => true,
            ]);

            // Assign role admin ber-scope company mitra dan otomatis siapkan seluruh role karyawan default
            $adminRole = \App\Services\MitraRoleDefaultsService::findOrProvisionRole((int) $company->id, 'admin', true);
            if (method_exists($adminUser, 'assignRole')) {
                $adminUser->assignRole($adminRole);
            }
            \App\Services\MitraRoleDefaultsService::seedAllDefaultRolesForCompany((int) $company->id, true);
            \App\Services\MitraRoleDefaultsService::seedDefaultPositionsForCompany((int) $company->id);

            return [$company, $adminUser];
        });

        [$company, $adminUser] = $result;
        \Illuminate\Support\Facades\Cache::forget('inertia_all_active_companies');
        \Illuminate\Support\Facades\Cache::forget("inertia_company_{$company->id}");

        return redirect()->back()->with('success', "Mitra '{$company->name}' berhasil didaftarkan bersama akun Admin: {$adminUser->email}");
    }

    /**
     * Perbarui Profil & Pengaturan Mitra
     */
    public function update(Request $request, Company $company)
    {
        $user = $request->user();
        $ctx = $this->resolveManagementContext($user);
        if (!$ctx['allowed']) {
            abort(403, 'Akses terbatas hanya untuk Super Admin Holding atau Admin Mitra berwenang.');
        }

        $isHoldingSuperAdmin = $ctx['is_holding_super_admin'];
        if (!$isHoldingSuperAdmin && ((int) $company->id !== (int) $ctx['company_id'] || $company->is_holding)) {
            abort(403, 'Anda hanya dapat mengelola profil dan pengaturan perusahaan Anda sendiri.');
        }

        $this->sanitizeRequestFinancialFields($request);

        $rules = [
            'name' => 'required|string|max:100',
            'brand_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string',
            'bank_mode' => 'nullable|in:inherit_holding,custom,disabled',
            'payment_banks' => $company->is_holding ? 'nullable|array' : ['nullable', 'array', 'required_if:bank_mode,custom'],
            'payment_banks.*.bank_name' => 'required|string|max:80',
            'payment_banks.*.account_number' => 'required|string|max:80',
            'payment_banks.*.account_name' => 'required|string|max:120',
            'invoice_issue_date' => 'nullable|integer|min:1|max:28',
            'billing_cycle' => 'nullable|string|in:calendar,anniversary',
            'billing_type' => 'nullable|string|in:prabayar,pascabayar',
            'prorata_first_month' => 'nullable|boolean',
            'prorata_formula' => 'nullable|string|in:exact_days,fixed_30,mid_month',
            'isolate_mode' => 'nullable|string|in:due_days,fixed_date',
            'isolate_days' => 'nullable|integer|min:0|max:90',
            'isolate_day' => 'nullable|integer|min:1|max:31',
            'isolate_time' => 'nullable|date_format:H:i',
            'tax_ppn' => 'nullable|numeric|min:0|max:100',
            'tax_bhp' => 'nullable|numeric|min:0|max:100',
            'tax_uso' => 'nullable|numeric|min:0|max:100',
            'pg_mode' => 'nullable|in:disabled,inherit_holding,custom',
            'pg_provider' => $company->is_holding ? 'nullable|string|max:40' : 'required_if:pg_mode,custom|nullable|in:tripay,midtrans,xendit,duitku,ipaymu,paydisini,mayar,simulator',
            'pg_environment' => 'nullable|in:sandbox,production',
            'pg_merchant_id' => 'nullable|string|max:150',
            'pg_api_key' => $company->is_holding ? 'nullable|string|max:255' : 'required_if:pg_mode,custom|nullable|string|max:255',
            'pg_private_key' => 'nullable|string|max:255',
            'pg_callback_token' => 'nullable|string|max:255',
            'midtrans_server_key' => 'nullable|string',
            'midtrans_merchant_id' => 'nullable|string',
            'features' => 'nullable|array',
        ];

        if ($isHoldingSuperAdmin) {
            $rules['code'] = ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('companies', 'code')->ignore($company->id)];
            $rules['status'] = 'required|in:active,suspended,inactive';
            $rules['max_customers'] = 'nullable|integer|min:1';
            $rules['mitra_type'] = 'nullable|in:mitra_reseller,pop';
            $rules['allowed_modules'] = 'nullable|array';
        }

        $validated = $request->validate($rules, [
            'payment_banks.required_if' => 'Jika memilih Rekening Bank Mandiri Mitra, wajib menambahkan minimal 1 rekening bank yang lengkap.',
            'payment_banks.*.bank_name.required' => 'Nama Bank pada daftar rekening wajib diisi.',
            'payment_banks.*.account_number.required' => 'Nomor Rekening wajib diisi.',
            'payment_banks.*.account_name.required' => 'Nama Pemilik Rekening wajib diisi.',
            'pg_provider.required_if' => 'Provider Payment Gateway wajib dipilih untuk mode Mandiri.',
            'pg_api_key.required_if' => 'API Key / Server Key wajib diisi untuk Payment Gateway Mandiri.',
        ]);

        $cleanBrand = trim((string) ($validated['brand_name'] ?? ''));
        $resolvedBrand = $cleanBrand !== '' ? $cleanBrand : trim($validated['name']);

        if ($isHoldingSuperAdmin) {
            $company->update([
                'name' => trim($validated['name']),
                'code' => strtoupper(trim($validated['code'])),
                'brand_name' => $resolvedBrand,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'status' => $company->is_holding ? 'active' : $validated['status'],
                'max_customers' => $validated['max_customers'] ?? null,
                'allowed_modules' => $company->is_holding ? null : ($validated['allowed_modules'] ?? []),
            ]);
            $this->persistMitraType($company, $company->is_holding ? null : ($validated['mitra_type'] ?? null));
        } else {
            // Admin Mitra hanya dapat memperbarui profil, kontak, rekening, PG & fitur operasional perusahaan sendiri.
            // Kode unik, status aktif/suspend, kuota pelanggan, dan hak modul berbayar tetap dikunci oleh Holding.
            $company->update([
                'name' => trim($validated['name']),
                'brand_name' => $resolvedBrand,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
            ]);

            if (!$company->hasFeature('mitra_self_manage_features')) {
                unset($validated['features']);
            } elseif (isset($validated['features']) && is_array($validated['features'])) {
                // Jangan pernah izinkan mitra mengubah saklar tata kelola Holding ini
                unset($validated['features']['mitra_self_manage_features']);
            }
        }

        $this->persistCompanySettings($company, $validated);

        if (!$company->is_holding && (int) $company->id !== 1) {
            \App\Services\MitraRoleDefaultsService::syncRolesToCompanyOperationalPreset((int) $company->id);
        }

        \Illuminate\Support\Facades\Cache::forget('inertia_all_active_companies');
        \Illuminate\Support\Facades\Cache::forget("inertia_company_{$company->id}");
        if ($company->is_holding || $company->id === 1) {
            \Illuminate\Support\Facades\Cache::forget('company_holding_record');
            \Illuminate\Support\Facades\Cache::forget('inertia_company_holding');
        }

        return redirect()->back()->with('success', "Data Mitra '{$company->name}' berhasil diperbarui.");
    }

    /**
     * Fitur Cerdas: Switch Company View khusus Super Admin Holding
     */
    public function switchCompany(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !method_exists($user, 'isSuperAdmin') || !$user->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin Holding yang dapat beralih tampilan perusahaan.');
        }

        if ($id === 'all' || (int) $id === 0) {
            session()->forget('active_company_id');
            return redirect()->back()->with('success', 'Beralih ke tampilan Holding (Konsolidasi Seluruh Data).');
        }

        $company = Company::findOrFail((int) $id);
        session(['active_company_id' => $company->id]);

        return redirect()->back()->with('success', "Tampilan sekarang disaring khusus untuk Mitra: '{$company->name}'");
    }

    /**
     * Hapus Mitra (Non-holding saja)
     */
    public function destroy(Request $request, Company $company)
    {
        $user = $request->user();
        if (!$user || !method_exists($user, 'isSuperAdmin') || !$user->isSuperAdmin()) {
            abort(403, 'Akses terbatas hanya untuk Super Admin Holding.');
        }

        if ($company->is_holding || $company->id === 1) {
            return redirect()->back()->with('error', 'Perusahaan Pusat (Holding) tidak dapat dihapus.');
        }

        $name = $company->name;
        $companyId = $company->id;
        $company->delete();

        \Illuminate\Support\Facades\Cache::forget('inertia_all_active_companies');
        \Illuminate\Support\Facades\Cache::forget("inertia_company_{$companyId}");

        return redirect()->back()->with('success', "Mitra '{$name}' berhasil dinonaktifkan.");
    }

    /**
     * Simpan kategori mitra ('mitra_reseller' | 'pop' | null) dengan aman pada tabel companies atau fallback setting.
     */
    protected function persistMitraType(Company $company, ?string $mitraType): void
    {
        $normalized = $company->is_holding ? null : ($mitraType && array_key_exists($mitraType, Company::MITRA_TYPES) ? $mitraType : null);
        if (\Illuminate\Support\Facades\Schema::hasColumn('companies', 'mitra_type')) {
            $company->update(['mitra_type' => $normalized]);
        } else {
            $company->setSetting('mitra_type', $normalized ?? '');
        }
    }

    /**
     * Bersihkan baris rekening bank kosong & field kosong sebelum validasi agar tidak memblokir atau meninggalkan baris hantu.
     */
    protected function sanitizeRequestFinancialFields(Request $request): void
    {
        if ($request->has('isolate_time') && is_string($request->input('isolate_time'))) {
            $time = trim((string) $request->input('isolate_time'));
            if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $time, $m)) {
                $request->merge(['isolate_time' => str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2]]);
            }
        }
        foreach (['tax_ppn', 'tax_bhp', 'tax_uso'] as $taxKey) {
            if ($request->has($taxKey) && ($request->input($taxKey) === null || $request->input($taxKey) === '')) {
                $request->merge([$taxKey => 0]);
            }
        }

        if (is_array($request->input('payment_banks'))) {
            $cleanedBanks = [];
            foreach ($request->input('payment_banks') as $bank) {
                if (!is_array($bank)) {
                    continue;
                }
                $bankName = trim((string) ($bank['bank_name'] ?? ''));
                $accNum = trim((string) ($bank['account_number'] ?? ''));
                $accName = trim((string) ($bank['account_name'] ?? ''));
                if ($bankName === '' && $accNum === '' && $accName === '') {
                    continue;
                }
                $cleanedBanks[] = [
                    'bank_name' => $bankName,
                    'account_number' => $accNum,
                    'account_name' => $accName,
                ];
            }
            $request->merge(['payment_banks' => $cleanedBanks]);
        }
    }

    /**
     * Simpan pengaturan billing, bank, payment gateway, dan saklar fitur granular per mitra.
     */
    protected function persistCompanySettings(Company $company, array $validated): void
    {
        if (isset($validated['bank_mode'])) {
            $company->setSetting('bank_mode', $validated['bank_mode']);
            if ($validated['bank_mode'] !== 'custom' && !$company->is_holding) {
                $company->setSetting('payment_banks', '[]');
            }
        }
        if (array_key_exists('payment_banks', $validated) && ($company->is_holding || ($validated['bank_mode'] ?? $company->getBankMode()) === 'custom')) {
            $banksJson = json_encode(array_values($validated['payment_banks'] ?? []));
            $company->setSetting('payment_banks', $banksJson);
            if ($company->is_holding) {
                \App\Models\Setting::set('payment_banks', $banksJson);
            }
        }
        $saveDualSetting = function (string $key, string $val) use ($company) {
            $company->setSetting($key, $val);
            if ($company->is_holding) {
                \App\Models\Setting::set($key, $val);
            }
        };

        if (isset($validated['invoice_issue_date'])) {
            $saveDualSetting('invoice_issue_date', (string) $validated['invoice_issue_date']);
        }
        if (isset($validated['billing_cycle'])) {
            $saveDualSetting('billing_cycle', $validated['billing_cycle']);
        }
        if (isset($validated['billing_type'])) {
            $saveDualSetting('billing_type', $validated['billing_type']);
            if ($company->exists) {
                \App\Models\Customer::withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->update(['billing_type' => $validated['billing_type']]);
            }
        }
        if (array_key_exists('prorata_first_month', $validated)) {
            $saveDualSetting('prorata_first_month', !empty($validated['prorata_first_month']) ? '1' : '0');
        }
        if (isset($validated['prorata_formula'])) {
            $saveDualSetting('prorata_formula', $validated['prorata_formula']);
        }
        if (isset($validated['isolate_mode'])) {
            $saveDualSetting('isolate_mode', $validated['isolate_mode']);
        }
        if (isset($validated['isolate_days'])) {
            $saveDualSetting('isolate_days', (string) $validated['isolate_days']);
        }
        if (isset($validated['isolate_day'])) {
            $saveDualSetting('isolate_day', (string) $validated['isolate_day']);
        }
        if (isset($validated['isolate_time'])) {
            $saveDualSetting('isolate_time', (string) $validated['isolate_time']);
        }

        // Prabayar + Kalender Serentak tidak menggunakan mode H+Hari (due_days)
        $effectiveCompanyType = $validated['billing_type'] ?? $company->getSetting('billing_type', 'prabayar');
        $effectiveCompanyCycle = $validated['billing_cycle'] ?? $company->getSetting('billing_cycle', 'anniversary');
        $effectiveCompanyIsoMode = $validated['isolate_mode'] ?? $company->getSetting('isolate_mode', 'due_days');
        $coercedIso = false;
        if ($effectiveCompanyType === 'prabayar' && $effectiveCompanyCycle === 'calendar' && $effectiveCompanyIsoMode === 'due_days') {
            $saveDualSetting('isolate_mode', 'fixed_date');
            if (!$company->getSetting('isolate_day')) {
                $saveDualSetting('isolate_day', '12');
            }
            $coercedIso = true;
        }

        if (isset($validated['tax_ppn'])) {
            $saveDualSetting('tax_ppn', (string) $validated['tax_ppn']);
        }
        if (isset($validated['tax_bhp'])) {
            $saveDualSetting('tax_bhp', (string) $validated['tax_bhp']);
        }
        if (isset($validated['tax_uso'])) {
            $saveDualSetting('tax_uso', (string) $validated['tax_uso']);
        }

        if ($company->wasRecentlyCreated === false && ($coercedIso || isset($validated['isolate_mode']) || isset($validated['isolate_day']) || isset($validated['isolate_time']) || isset($validated['isolate_days']))) {
            app(\App\Services\BillingIsolationSchedule::class)->refreshOutstanding((int) $company->id);
        }

        if (!$company->is_holding) {
            if (isset($validated['pg_mode'])) {
                $company->setSetting('pg_mode', $validated['pg_mode']);
                if (in_array($validated['pg_mode'], ['disabled', 'inherit_holding'], true)) {
                    $company->setSetting('pg_provider', $validated['pg_mode'] === 'disabled' ? 'none' : '');
                    foreach ([
                        'pg_environment', 'pg_merchant_id', 'pg_api_key', 'pg_private_key', 'pg_callback_token',
                        'midtrans_server_key', 'midtrans_merchant_id',
                        'tripay_api_key', 'tripay_merchant_code', 'tripay_private_key',
                    ] as $pgKey) {
                        $company->setSetting($pgKey, '');
                    }
                }
            }

            if (($validated['pg_mode'] ?? null) === 'custom') {
                $provider = $validated['pg_provider'] ?? 'none';
                $company->setSetting('pg_provider', $provider);
                $company->setSetting('pg_environment', $validated['pg_environment'] ?? 'sandbox');
                $company->setSetting('pg_merchant_id', trim((string) ($validated['pg_merchant_id'] ?? '')));
                $company->setSetting('pg_api_key', trim((string) ($validated['pg_api_key'] ?? '')));
                $company->setSetting('pg_private_key', trim((string) ($validated['pg_private_key'] ?? '')));
                $company->setSetting('pg_callback_token', trim((string) ($validated['pg_callback_token'] ?? '')));

                if ($provider === 'midtrans') {
                    $company->setSetting('midtrans_server_key', trim((string) ($validated['pg_api_key'] ?? ($validated['midtrans_server_key'] ?? ''))));
                    $company->setSetting('midtrans_merchant_id', trim((string) ($validated['pg_merchant_id'] ?? ($validated['midtrans_merchant_id'] ?? ''))));
                    $company->setSetting('tripay_api_key', '');
                    $company->setSetting('tripay_merchant_code', '');
                    $company->setSetting('tripay_private_key', '');
                } elseif ($provider === 'tripay') {
                    $company->setSetting('tripay_api_key', trim((string) ($validated['pg_api_key'] ?? '')));
                    $company->setSetting('tripay_merchant_code', trim((string) ($validated['pg_merchant_id'] ?? '')));
                    $company->setSetting('tripay_private_key', trim((string) ($validated['pg_private_key'] ?? '')));
                    $company->setSetting('midtrans_server_key', '');
                    $company->setSetting('midtrans_merchant_id', '');
                } else {
                    $company->setSetting('midtrans_server_key', '');
                    $company->setSetting('midtrans_merchant_id', '');
                    $company->setSetting('tripay_api_key', '');
                    $company->setSetting('tripay_merchant_code', '');
                    $company->setSetting('tripay_private_key', '');
                }
            } elseif (array_key_exists('midtrans_server_key', $validated) || array_key_exists('midtrans_merchant_id', $validated)) {
                if (array_key_exists('midtrans_server_key', $validated)) {
                    $company->setSetting('midtrans_server_key', $validated['midtrans_server_key'] ?? '');
                }
                if (array_key_exists('midtrans_merchant_id', $validated)) {
                    $company->setSetting('midtrans_merchant_id', $validated['midtrans_merchant_id'] ?? '');
                }
            }
        }

        if (isset($validated['features']) && is_array($validated['features'])) {
            foreach (Company::FEATURE_KEYS as $fKey) {
                if (array_key_exists($fKey, $validated['features'])) {
                    $val = filter_var($validated['features'][$fKey], FILTER_VALIDATE_BOOLEAN);
                    $company->setSetting("feature_{$fKey}", $val ? '1' : '0');
                }
            }
        }
    }
}

