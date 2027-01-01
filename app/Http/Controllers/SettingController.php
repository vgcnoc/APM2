<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    public const VALID_THEMES = [
        'midnight-cobalt',
        'arctic-clean',
        'azure-ocean',
        'ivory-executive',
        'emerald-breeze',
        'lavender-mist',
        'royal-violet',
        'slate-platinum',
    ];

    public const LEGACY_REMOVED_DARK_THEMES = [
        'obsidian-cyber',
        'matrix-noc',
        'royal-purple',
        'carbon-amber',
        'stealth-crimson',
    ];

    public const DEFAULT_THEME = 'arctic-clean';

    public static function resolveAppTheme(): string
    {
        $saved = (string) Setting::get('app_theme', self::DEFAULT_THEME);
        if (in_array($saved, self::LEGACY_REMOVED_DARK_THEMES, true)) {
            return 'midnight-cobalt';
        }
        return in_array($saved, self::VALID_THEMES, true) ? $saved : self::DEFAULT_THEME;
    }

    /**
     * Redirect pintar untuk 1 menu Master Data menuju tab pertama yang sesuai hak akses user.
     * Tidak mengubah/membypass middleware RBAC masing-masing route tujuan.
     */
    public function masterDataRedirect(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $primaryRole = strtolower(trim((string) ($user->role ?? '')));
        $roleNames = method_exists($user, 'getRoleNames')
            ? $user->getRoleNames()->map(fn ($r) => strtolower(trim((string) $r)))->toArray()
            : [];
        $isAdmin = in_array($primaryRole, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || !empty(array_intersect($roleNames, ['admin', 'super admin', 'superadmin', 'super-admin']));

        $perms = method_exists($user, 'getAllPermissions')
            ? $user->getAllPermissions()->pluck('name')->toArray()
            : [];

        $hasAnyPerm = function (array $required) use ($isAdmin, $perms): bool {
            if ($isAdmin) return true;
            foreach ($required as $p) {
                if (in_array($p, $perms, true)) return true;
            }
            return false;
        };

        $switchId = session('active_company_id');
        if ($switchId && $switchId !== 'all') {
            $company = \App\Models\Company::find($switchId);
        } else {
            $company = $user->company ?: \App\Models\Company::holding();
        }
        $hasVouchersModule = !$company || $company->is_holding || $company->hasModule('vouchers');

        $tabs = [
            ['url' => '/internet-packages', 'perms' => ['menu_internet_packages']],
            ['url' => '/vouchers/profiles', 'perms' => ['menu_vouchers_profiles'], 'module_ok' => $hasVouchersModule],
            ['url' => '/settings/areas', 'perms' => ['menu_settings_areas']],
            ['url' => '/settings/income-categories', 'perms' => ['menu_income_categories', 'menu_settings_areas', 'menu_financial_reports', 'menu_reseller_reports']],
            ['url' => '/settings/expense-categories', 'perms' => ['menu_expense_categories', 'menu_settings_areas', 'menu_financial_reports', 'menu_reseller_reports']],
            ['url' => '/positions', 'perms' => ['menu_hr_positions']],
            ['url' => '/shifts', 'perms' => ['menu_shifts']],
            ['url' => '/settings/master-fees', 'perms' => ['menu_master_fees']],
            ['url' => '/settings/payroll-categories', 'perms' => ['menu_payroll_categories']],
        ];

        foreach ($tabs as $tab) {
            if (array_key_exists('module_ok', $tab) && !$tab['module_ok']) {
                continue;
            }
            if ($hasAnyPerm($tab['perms'])) {
                return redirect($tab['url']);
            }
        }

        abort(403, 'Anda tidak memiliki akses ke menu Master Data.');
    }

    protected function authorizeSuperAdmin(string $message = 'Hanya Super Admin Holding yang dapat mengakses pengaturan ini.'): void
    {
        $user = auth()->user();
        if (!$user || !$user->isSuperAdmin()) {
            abort(403, $message);
        }
    }

    /**
     * Izinkan Super Admin Holding (di perusahaan mana pun saat switch) atau Admin/staf berizin pada perusahaan aktif.
     */
    protected function authorizeSettingPermission(string $permission, ?string $module, string $message): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, $message);
        }
        if ($user->isSuperAdmin()) {
            return;
        }
        $company = $user->company;
        if ($module !== null && $company && !$company->is_holding && !$company->hasModule($module)) {
            abort(403, "Akses modul '{$module}' belum diaktifkan oleh Administrator Holding untuk perusahaan Anda.");
        }
        if ($user->hasRole('admin') || $user->can($permission)) {
            return;
        }
        abort(403, $message);
    }

    public function branding()
    {
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $activeCompany = \App\Models\Company::find($activeCompanyId);
        $isBranch = $activeCompany && !$activeCompany->is_holding;

        $appLogo = Setting::get('app_logo');
        $appFavicon = Setting::get('app_favicon');
        $companyLogo = $isBranch ? ($activeCompany->logo_url ?? null) : Setting::get('company_logo');
        $logoScaleRaw = $isBranch
            ? $activeCompany->getSetting('app_logo_scale', 100)
            : Setting::get('app_logo_scale', 100);
        $logoPositionRaw = $isBranch
            ? $activeCompany->getSetting('app_logo_position', 'center')
            : Setting::get('app_logo_position', 'center');

        return Inertia::render('Settings/Branding', [
            'current_app_logo' => $appLogo ? asset('storage/' . $appLogo) : null,
            'current_app_favicon' => $appFavicon ? asset('storage/' . $appFavicon) : null,
            'current_company_logo' => $companyLogo ? asset('storage/' . $companyLogo) : null,
            'current_app_name' => $isBranch ? ($activeCompany->brand_name ?: $activeCompany->name) : Setting::get('app_name', ''),
            'app_logo_scale' => max(50, min(200, (int) ($logoScaleRaw ?: 100))),
            'app_logo_position' => in_array($logoPositionRaw, ['left', 'center', 'right'], true) ? $logoPositionRaw : 'center',
            'company_name' => $isBranch ? ($activeCompany->brand_name ?: $activeCompany->name) : Setting::get('company_name', ''),
            'company_address' => $isBranch ? ($activeCompany->address ?? '') : Setting::get('company_address', ''),
            'company_phone' => $isBranch ? ($activeCompany->phone ?? '') : Setting::get('company_phone', ''),
            'company_email' => $isBranch ? ($activeCompany->email ?? '') : Setting::get('company_email', ''),
            'company_website' => $isBranch ? ($activeCompany->website ?? '') : Setting::get('company_website', ''),
            'hotspot_dns_name' => Setting::get('hotspot_dns_name', ''),
            'default_theme' => self::resolveAppTheme(),
        ]);
    }

    public const VALID_INVOICE_TEMPLATES = [
        'executive_indigo',
        'emerald_fintech',
        'obsidian_gold',
        'royal_violet',
        'ocean_corporate',
        'nordic_minimal',
        'warm_ivory',
        'thermal_pro',
    ];

    public const DEFAULT_INVOICE_TEMPLATE = 'executive_indigo';

    public static function resolveInvoiceTemplate(?string $raw = null): string
    {
        $val = $raw ?: (string) Setting::forActiveCompany('invoice_template', self::DEFAULT_INVOICE_TEMPLATE);
        if (in_array($val, self::VALID_INVOICE_TEMPLATES, true)) {
            return $val;
        }
        if ($val === 'thermal') {
            return 'thermal_pro';
        }
        return self::DEFAULT_INVOICE_TEMPLATE;
    }

    public function billing()
    {
        $this->authorizeSettingPermission(
            'menu_settings_billing',
            'billing',
            'Anda tidak memiliki hak akses ke pengaturan Billing & Payment Gateway.'
        );
        $schedule = app(\App\Services\BillingIsolationSchedule::class);
        $scheduleSettings = $schedule->settings();

        return Inertia::render('Settings/Billing', [
            'billing_cycle' => Setting::forActiveCompany('billing_cycle', 'anniversary'),
            'billing_type' => Setting::forActiveCompany('billing_type', 'prabayar'),
            'prorata_formula' => Setting::forActiveCompany('prorata_formula', 'exact_days'),
            'prorata_first_month' => Setting::forActiveCompany('prorata_first_month', '1') === '1',
            'invoice_issue_date' => Setting::forActiveCompany('invoice_issue_date', '1'),
            'isolate_mode' => $scheduleSettings['isolate_mode'],
            'isolate_days' => (string) $scheduleSettings['isolate_days'],
            'isolate_day' => $schedule->displayDay($scheduleSettings),
            'isolate_time' => $scheduleSettings['isolate_time'],
            'billing_timezone' => config('billing.timezone', 'Asia/Jakarta'),
            'payment_banks' => json_decode((string) (Setting::ownForActiveCompany('payment_banks', '[]') ?: '[]'), true) ?: [],
            'pg_provider' => Setting::ownForActiveCompany('pg_provider', 'none') ?: 'none',
            'pg_environment' => Setting::ownForActiveCompany('pg_environment', 'sandbox') ?: 'sandbox',
            'pg_merchant_id' => Setting::ownForActiveCompany('pg_merchant_id', '') ?: '',
            'pg_api_key' => Setting::ownForActiveCompany('pg_api_key', '') ?: '',
            'pg_private_key' => Setting::ownForActiveCompany('pg_private_key', '') ?: '',
            'pg_callback_token' => Setting::ownForActiveCompany('pg_callback_token', '') ?: '',
            'hotspot_portal_enabled' => Setting::forActiveCompany('hotspot_portal_enabled', '1') === '1',
            'hotspot_portal_title' => Setting::forActiveCompany('hotspot_portal_title', 'Beli Voucher WiFi Hotspot'),
            'hotspot_fee_qris_percent' => Setting::forActiveCompany('hotspot_fee_qris_percent', '0.7'),
            'hotspot_fee_va_fixed' => Setting::forActiveCompany('hotspot_fee_va_fixed', '3500'),
            'hotspot_fee_retail_fixed' => Setting::forActiveCompany('hotspot_fee_retail_fixed', '5000'),
            'hotspot_login_template' => \App\Services\MikrotikHotspotTemplateService::resolveTemplateName(),
            'tax_ppn' => Setting::forActiveCompany('tax_ppn', '0'),
            'tax_bhp' => Setting::forActiveCompany('tax_bhp', '0'),
            'tax_uso' => Setting::forActiveCompany('tax_uso', '0'),
            'invoice_template' => self::resolveInvoiceTemplate(),
        ]);
    }

    public function payroll()
    {
        $this->authorizeSettingPermission(
            'menu_settings_payroll',
            'payroll',
            'Pengaturan gaji & disbursement hanya dapat diakses oleh admin/staf yang berwenang.'
        );
        $attendancePolicy = \App\Services\AttendanceCalculatorService::resolveCompanyAttendancePolicy();

        return Inertia::render('Settings/Payroll', [
            'payroll_cutoff_date' => Setting::forActiveCompany('payroll_cutoff_date', '1'),
            'payroll_payment_date' => Setting::forActiveCompany('payroll_payment_date', Setting::forActiveCompany('payroll_disbursement_date', '13')),
            'payroll_components' => json_decode((string) (Setting::forActiveCompany('payroll_components', '["insentif", "potongan"]') ?: '["insentif", "potongan"]'), true) ?: [],
            'payroll_note' => Setting::forActiveCompany('payroll_note', ''),
            'payroll_incentive_mode' => Setting::forActiveCompany('payroll_incentive_mode', 'Bulanan (sekali sebulan)'),
            'has_attendance_module' => $attendancePolicy['has_attendance_module'],
            'attendance_auto_deduction_enabled' => $attendancePolicy['auto_deduction_enabled'],
            'work_schedule_mode' => $attendancePolicy['work_schedule_mode'],
            'active_disbursement_provider' => Setting::ownForActiveCompany('active_disbursement_provider', 'none') ?: 'none',
            // Flip for Business (Big Flip)
            'flip_disbursement_enabled' => Setting::ownForActiveCompany('flip_disbursement_enabled', '0') === '1',
            'flip_secret_key' => Setting::ownForActiveCompany('flip_secret_key', '') ?: '',
            'flip_validation_token' => Setting::ownForActiveCompany('flip_validation_token', '') ?: '',
            'flip_environment' => Setting::ownForActiveCompany('flip_environment', 'sandbox') ?: 'sandbox',
            'flip_auto_disburse_on_approve' => Setting::ownForActiveCompany('flip_auto_disburse_on_approve', '0') === '1',
            // Xendit
            'xendit_disbursement_enabled' => Setting::ownForActiveCompany('xendit_disbursement_enabled', '0') === '1',
            'xendit_secret_key' => Setting::ownForActiveCompany('xendit_secret_key', '') ?: '',
            'xendit_webhook_token' => Setting::ownForActiveCompany('xendit_webhook_token', '') ?: '',
            'xendit_auto_disburse_on_approve' => Setting::ownForActiveCompany('xendit_auto_disburse_on_approve', '0') === '1',
            // Duitku Disbursement
            'duitku_disbursement_enabled' => Setting::ownForActiveCompany('duitku_disbursement_enabled', '0') === '1',
            'duitku_merchant_code' => Setting::ownForActiveCompany('duitku_merchant_code', Setting::ownForActiveCompany('duitku_merchant_id', '')) ?: '',
            'duitku_api_key' => Setting::ownForActiveCompany('duitku_disbursement_api_key', Setting::ownForActiveCompany('duitku_api_key', '')) ?: '',
            'duitku_environment' => Setting::ownForActiveCompany('duitku_disbursement_environment', Setting::ownForActiveCompany('duitku_environment', 'sandbox')) ?: 'sandbox',
            'duitku_auto_disburse_on_approve' => Setting::ownForActiveCompany('duitku_auto_disburse_on_approve', '0') === '1',
        ]);
    }

    public function updatePayroll(Request $request)
    {
        $this->authorizeSettingPermission(
            'menu_settings_payroll',
            'payroll',
            'Pengaturan gaji & disbursement hanya dapat diubah oleh admin/staf yang berwenang.'
        );
        $request->validate([
            'payroll_cutoff_date' => 'required|integer|min:1|max:28',
            'payroll_payment_date' => 'required|integer|min:1|max:28',
            'payroll_components' => 'nullable|array',
            'payroll_note' => 'nullable|string',
            'payroll_incentive_mode' => 'required|string',
            'attendance_auto_deduction_enabled' => 'nullable|boolean',
            'work_schedule_mode' => 'nullable|string|in:strict_shift,flexible',
            'active_disbursement_provider' => 'nullable|string|in:none,flip,xendit,duitku',
            // Flip
            'flip_disbursement_enabled' => 'nullable|boolean',
            'flip_secret_key' => 'nullable|string',
            'flip_validation_token' => 'nullable|string',
            'flip_environment' => 'nullable|string|in:sandbox,production',
            'flip_auto_disburse_on_approve' => 'nullable|boolean',
            // Xendit
            'xendit_disbursement_enabled' => 'nullable|boolean',
            'xendit_secret_key' => 'nullable|string',
            'xendit_webhook_token' => 'nullable|string',
            'xendit_auto_disburse_on_approve' => 'nullable|boolean',
            // Duitku
            'duitku_disbursement_enabled' => 'nullable|boolean',
            'duitku_merchant_code' => 'nullable|string',
            'duitku_api_key' => 'nullable|string',
            'duitku_environment' => 'nullable|string|in:sandbox,production',
            'duitku_auto_disburse_on_approve' => 'nullable|boolean',
        ]);

        Setting::setForActiveCompany('payroll_cutoff_date', $request->payroll_cutoff_date);
        Setting::setForActiveCompany('payroll_payment_date', $request->payroll_payment_date);
        Setting::setForActiveCompany('payroll_disbursement_date', $request->payroll_payment_date);
        Setting::setForActiveCompany('payroll_components', json_encode($request->payroll_components ?? []));
        Setting::setForActiveCompany('payroll_note', $request->payroll_note ?? '');
        Setting::setForActiveCompany('payroll_incentive_mode', $request->payroll_incentive_mode);

        if ($request->has('attendance_auto_deduction_enabled')) {
            Setting::setForActiveCompany('attendance_auto_deduction_enabled', $request->boolean('attendance_auto_deduction_enabled') ? '1' : '0');
        }
        if ($request->filled('work_schedule_mode')) {
            Setting::setForActiveCompany('work_schedule_mode', $request->work_schedule_mode);
        }
        if ($request->hasAny(['attendance_auto_deduction_enabled', 'work_schedule_mode'])) {
            \App\Services\AttendanceCalculatorService::syncMonthlyToPayroll(\Carbon\Carbon::now('Asia/Jakarta')->format('Y-m'));
        }

        $activeProvider = $request->input('active_disbursement_provider', 'none');
        $flipEnabled = $request->boolean('flip_disbursement_enabled');
        $xenditEnabled = $request->boolean('xendit_disbursement_enabled');
        $duitkuEnabled = $request->boolean('duitku_disbursement_enabled');

        // Sinkronisasi otomatis: Jika provider dipilih sebagai aktif, pastikan modulnya aktif
        if ($activeProvider === 'flip') {
            $flipEnabled = true;
        } elseif ($activeProvider === 'xendit') {
            $xenditEnabled = true;
        } elseif ($activeProvider === 'duitku') {
            $duitkuEnabled = true;
        }

        // Jika salah satu modul diaktifkan sedangkan provider masih 'none', jadikan provider tersebut aktif
        if ($flipEnabled && $activeProvider === 'none') {
            $activeProvider = 'flip';
        } elseif ($xenditEnabled && $activeProvider === 'none') {
            $activeProvider = 'xendit';
        } elseif ($duitkuEnabled && $activeProvider === 'none') {
            $activeProvider = 'duitku';
        }

        Setting::setForActiveCompany('active_disbursement_provider', $activeProvider);
        Setting::setForActiveCompany('flip_disbursement_enabled', $flipEnabled ? '1' : '0');
        Setting::setForActiveCompany('xendit_disbursement_enabled', $xenditEnabled ? '1' : '0');
        Setting::setForActiveCompany('duitku_disbursement_enabled', $duitkuEnabled ? '1' : '0');

        // Flip Settings
        if ($request->has('flip_secret_key')) {
            Setting::setForActiveCompany('flip_secret_key', $request->flip_secret_key ?? '');
        }
        if ($request->has('flip_validation_token')) {
            Setting::setForActiveCompany('flip_validation_token', $request->flip_validation_token ?? '');
        }
        if ($request->has('flip_environment')) {
            Setting::setForActiveCompany('flip_environment', $request->flip_environment ?? 'sandbox');
        }
        if ($request->has('flip_auto_disburse_on_approve')) {
            Setting::setForActiveCompany('flip_auto_disburse_on_approve', $request->boolean('flip_auto_disburse_on_approve') ? '1' : '0');
        }

        // Xendit Settings
        if ($request->has('xendit_secret_key')) {
            Setting::setForActiveCompany('xendit_secret_key', $request->xendit_secret_key ?? '');
        }
        if ($request->has('xendit_webhook_token')) {
            Setting::setForActiveCompany('xendit_webhook_token', $request->xendit_webhook_token ?? '');
        }
        if ($request->has('xendit_auto_disburse_on_approve')) {
            Setting::setForActiveCompany('xendit_auto_disburse_on_approve', $request->boolean('xendit_auto_disburse_on_approve') ? '1' : '0');
        }

        // Duitku Settings
        if ($request->has('duitku_merchant_code')) {
            Setting::setForActiveCompany('duitku_merchant_code', $request->duitku_merchant_code ?? '');
        }
        if ($request->has('duitku_api_key')) {
            Setting::setForActiveCompany('duitku_disbursement_api_key', $request->duitku_api_key ?? '');
        }
        if ($request->has('duitku_environment')) {
            Setting::setForActiveCompany('duitku_disbursement_environment', $request->duitku_environment ?? 'sandbox');
        }
        if ($request->has('duitku_auto_disburse_on_approve')) {
            Setting::setForActiveCompany('duitku_auto_disburse_on_approve', $request->boolean('duitku_auto_disburse_on_approve') ? '1' : '0');
        }

        return redirect()->back()->with('success', 'Pengaturan sistem gaji & auto transfer disbursement berhasil diperbarui.');
    }

    public function testXendit(Request $request)
    {
        $this->authorizeSettingPermission('menu_settings_payroll', 'payroll', 'Anda tidak memiliki hak akses menguji koneksi Xendit.');
        $apiKey = $request->input('api_key') ?: Setting::ownForActiveCompany('xendit_secret_key');
        $service = new \App\Services\XenditDisbursementService();
        $result = $service->testConnection($apiKey);
        return response()->json($result);
    }

    public function testFlip(Request $request)
    {
        $this->authorizeSettingPermission('menu_settings_payroll', 'payroll', 'Anda tidak memiliki hak akses menguji koneksi Flip.');
        $secretKey = $request->input('secret_key') ?: Setting::ownForActiveCompany('flip_secret_key');
        $environment = $request->input('environment') ?: Setting::ownForActiveCompany('flip_environment', 'sandbox');
        $service = new \App\Services\FlipDisbursementService();
        $result = $service->testConnection($secretKey, $environment);
        return response()->json($result);
    }

    public function testDuitku(Request $request)
    {
        $this->authorizeSettingPermission('menu_settings_payroll', 'payroll', 'Anda tidak memiliki hak akses menguji koneksi Duitku.');
        $merchantCode = $request->input('merchant_code') ?: Setting::ownForActiveCompany('duitku_merchant_code', Setting::ownForActiveCompany('duitku_merchant_id'));
        $apiKey = $request->input('api_key') ?: Setting::ownForActiveCompany('duitku_disbursement_api_key', Setting::ownForActiveCompany('duitku_api_key'));
        $environment = $request->input('environment') ?: Setting::ownForActiveCompany('duitku_disbursement_environment', Setting::ownForActiveCompany('duitku_environment', 'sandbox'));
        $service = new \App\Services\DuitkuDisbursementService();
        $result = $service->testConnection($merchantCode, $apiKey, $environment);
        return response()->json($result);
    }

    public function attendance()
    {
        $this->authorizeSettingPermission(
            'menu_settings_attendance',
            'attendance',
            'Pengaturan absensi & penalti hanya dapat diakses oleh admin/staf yang berwenang.'
        );
        return Inertia::render('Settings/Attendance', [
            'settings' => [
                'attendance_late_enabled' => Setting::forActiveCompany('attendance_late_enabled', '1') === '1',
                'attendance_late_amount' => (int) Setting::forActiveCompany('attendance_late_amount', 10000),
                'attendance_late_mode' => Setting::forActiveCompany('attendance_late_mode', 'Per Kejadian'),
                'attendance_late_tolerance' => (int) Setting::forActiveCompany('attendance_late_tolerance', 10),

                'attendance_missing_out_enabled' => Setting::forActiveCompany('attendance_missing_out_enabled', '1') === '1',
                'attendance_missing_out_amount' => (int) Setting::forActiveCompany('attendance_missing_out_amount', 10000),

                'attendance_early_leave_enabled' => Setting::forActiveCompany('attendance_early_leave_enabled', '1') === '1',
                'attendance_early_leave_amount' => (int) Setting::forActiveCompany('attendance_early_leave_amount', 10000),
                'attendance_early_leave_tolerance' => (int) Setting::forActiveCompany('attendance_early_leave_tolerance', 0),

                'attendance_sick_no_cert_enabled' => Setting::forActiveCompany('attendance_sick_no_cert_enabled', '1') === '1',
                'attendance_sick_no_cert_amount' => (int) Setting::forActiveCompany('attendance_sick_no_cert_amount', 20000),

                'attendance_permit_enabled' => Setting::forActiveCompany('attendance_permit_enabled', '1') === '1',
                'attendance_permit_amount' => (int) Setting::forActiveCompany('attendance_permit_amount', 25000),

                'attendance_alpha_enabled' => Setting::forActiveCompany('attendance_alpha_enabled', '1') === '1',
                'attendance_alpha_amount' => (int) Setting::forActiveCompany('attendance_alpha_amount', 35000),

                'attendance_cron_enabled' => Setting::forActiveCompany('attendance_cron_enabled', '1') === '1',
                'attendance_cron_hour' => (int) Setting::forActiveCompany('attendance_cron_hour', 23),
                'attendance_cron_minute' => (int) Setting::forActiveCompany('attendance_cron_minute', 30),

                // REWARD ABSEN TERBAIK
                'attendance_reward_enabled' => Setting::forActiveCompany('attendance_reward_enabled', '1') === '1',
                'attendance_reward_branch_enabled' => Setting::forActiveCompany('attendance_reward_branch_enabled', '1') === '1',
                'attendance_reward_global_enabled' => Setting::forActiveCompany('attendance_reward_global_enabled', '1') === '1',
                'attendance_reward_branch_1' => (int) Setting::forActiveCompany('attendance_reward_branch_1', 200000),
                'attendance_reward_branch_2' => (int) Setting::forActiveCompany('attendance_reward_branch_2', 150000),
                'attendance_reward_branch_3' => (int) Setting::forActiveCompany('attendance_reward_branch_3', 100000),
                'attendance_reward_global_1' => (int) Setting::forActiveCompany('attendance_reward_global_1', 200000),
                'attendance_reward_global_2' => (int) Setting::forActiveCompany('attendance_reward_global_2', 150000),
                'attendance_reward_global_3' => (int) Setting::forActiveCompany('attendance_reward_global_3', 100000),
                'attendance_reward_note' => Setting::forActiveCompany('attendance_reward_note', 'Reward diberikan setiap akhir bulan bersama gaji'),

                // REWARD ABSEN MAINTENANCE
                'attendance_reward_maintenance_enabled' => Setting::forActiveCompany('attendance_reward_maintenance_enabled', '1') === '1',
                'attendance_reward_maint_1' => (int) Setting::forActiveCompany('attendance_reward_maint_1', 200000),
                'attendance_reward_maint_2' => (int) Setting::forActiveCompany('attendance_reward_maint_2', 150000),
                'attendance_reward_maint_3' => (int) Setting::forActiveCompany('attendance_reward_maint_3', 100000),

                // REWARD TIM KHUSUS
                'attendance_reward_special_team_enabled' => Setting::forActiveCompany('attendance_reward_special_team_enabled', '1') === '1',
                'attendance_reward_special_1' => (int) Setting::forActiveCompany('attendance_reward_special_1', 200000),
                'attendance_reward_special_2' => (int) Setting::forActiveCompany('attendance_reward_special_2', 150000),
                'attendance_reward_special_3' => (int) Setting::forActiveCompany('attendance_reward_special_3', 100000),

                // AUTO GENERATE REWARD CRON
                'attendance_reward_auto_generate_enabled' => Setting::forActiveCompany('attendance_reward_auto_generate_enabled', '1') === '1',
                'attendance_reward_auto_date' => (int) Setting::forActiveCompany('attendance_reward_auto_date', 1),
                'attendance_reward_auto_hour' => (int) Setting::forActiveCompany('attendance_reward_auto_hour', 0),
                'attendance_reward_auto_minute' => (int) Setting::forActiveCompany('attendance_reward_auto_minute', 6),

                // =======================================================
                // PERATURAN SEMUA JENIS ABSEN & BATAS TERAKHIR PULANG
                // =======================================================
                // Batas Terakhir Absen Pulang
                'attendance_checkout_deadline_mode' => Setting::forActiveCompany('attendance_checkout_deadline_mode', 'shift_relative'),
                'attendance_checkout_deadline_time' => Setting::forActiveCompany('attendance_checkout_deadline_time', '23:30'),
                'attendance_checkout_deadline_hours' => (int) Setting::forActiveCompany('attendance_checkout_deadline_hours', 4),
                'attendance_checkout_min_work_hours' => (int) Setting::forActiveCompany('attendance_checkout_min_work_hours', 4),
                'attendance_checkout_early_tolerance' => (int) Setting::forActiveCompany('attendance_checkout_early_tolerance', Setting::forActiveCompany('attendance_early_leave_tolerance', 15)),
                'attendance_checkout_auto_lock' => Setting::forActiveCompany('attendance_checkout_auto_lock', '1') === '1',

                // Aturan Presensi Reguler (Staf & Karyawan Shift / WFO)
                'attendance_clock_in_early_limit_enabled' => Setting::forActiveCompany('attendance_clock_in_early_limit_enabled', '1') === '1',
                'attendance_clock_in_early_limit_minutes' => (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60),
                'attendance_clock_out_early_restriction_enabled' => Setting::forActiveCompany('attendance_clock_out_early_restriction_enabled', '1') === '1',
                'attendance_clock_out_early_tolerance_minutes' => (int) Setting::forActiveCompany('attendance_clock_out_early_tolerance_minutes', 0),
                'attendance_regular_require_photo' => Setting::forActiveCompany('attendance_regular_require_photo', '1') === '1',
                'attendance_regular_require_gps' => Setting::forActiveCompany('attendance_regular_require_gps', '1') === '1',
                'attendance_regular_strict_radius' => Setting::forActiveCompany('attendance_regular_strict_radius', '1') === '1',
                'attendance_regular_default_radius' => (int) Setting::forActiveCompany('attendance_regular_default_radius', 200),
                'attendance_regular_restrict_employee_area' => Setting::forActiveCompany('attendance_regular_restrict_employee_area', '1') === '1',
                'attendance_regular_allow_any_area' => Setting::forActiveCompany('attendance_regular_allow_any_area', '0') === '1',
                'attendance_regular_allow_wfh' => Setting::forActiveCompany('attendance_regular_allow_wfh', '0') === '1',
                'attendance_regular_allow_field' => Setting::forActiveCompany('attendance_regular_allow_field', '1') === '1',
                'attendance_regular_allow_overtime' => Setting::forActiveCompany('attendance_regular_allow_overtime', '1') === '1',

                // Aturan Presensi Tim Khusus (Mobile / Proyek / Lapangan)
                'attendance_special_default_start' => Setting::forActiveCompany('attendance_special_default_start', '08:30'),
                'attendance_special_default_end' => Setting::forActiveCompany('attendance_special_default_end', '18:00'),
                'attendance_special_default_tolerance' => (int) Setting::forActiveCompany('attendance_special_default_tolerance', 15),
                'attendance_special_deadline_time' => Setting::forActiveCompany('attendance_special_deadline_time', '23:30'),
                'attendance_special_without_radius' => Setting::forActiveCompany('attendance_special_without_radius', '1') === '1',
                'attendance_special_late_deduction' => (int) Setting::forActiveCompany('attendance_special_late_deduction', 10000),
                'attendance_special_missing_out_deduction' => (int) Setting::forActiveCompany('attendance_special_missing_out_deduction', 10000),
                'attendance_special_alpha_deduction' => (int) Setting::forActiveCompany('attendance_special_alpha_deduction', 35000),

                // Aturan Presensi Tugas Luar (Field Duties / Teknisi)
                'attendance_field_default_mode' => Setting::forActiveCompany('attendance_field_default_mode', 'replace_both'),
                'attendance_field_require_photo' => Setting::forActiveCompany('attendance_field_require_photo', '1') === '1',
                'attendance_field_require_gps' => Setting::forActiveCompany('attendance_field_require_gps', '1') === '1',
                'attendance_field_auto_sync' => Setting::forActiveCompany('attendance_field_auto_sync', '1') === '1',
                'attendance_field_deadline_time' => Setting::forActiveCompany('attendance_field_deadline_time', '22:00'),
            ]
        ]);
    }

    public function updateAttendance(Request $request)
    {
        $this->authorizeSettingPermission(
            'menu_settings_attendance',
            'attendance',
            'Pengaturan absensi & penalti hanya dapat diubah oleh admin/staf yang berwenang.'
        );
        $request->validate([
            'attendance_late_enabled' => 'nullable|boolean',
            'attendance_late_amount' => 'required|numeric|min:0',
            'attendance_late_mode' => 'required|string',
            'attendance_late_tolerance' => 'required|integer|min:0',

            'attendance_missing_out_enabled' => 'nullable|boolean',
            'attendance_missing_out_amount' => 'required|numeric|min:0',

            'attendance_early_leave_enabled' => 'nullable|boolean',
            'attendance_early_leave_amount' => 'required|numeric|min:0',
            'attendance_early_leave_tolerance' => 'required|integer|min:0',

            'attendance_sick_no_cert_enabled' => 'nullable|boolean',
            'attendance_sick_no_cert_amount' => 'required|numeric|min:0',

            'attendance_permit_enabled' => 'nullable|boolean',
            'attendance_permit_amount' => 'required|numeric|min:0',

            'attendance_alpha_enabled' => 'nullable|boolean',
            'attendance_alpha_amount' => 'required|numeric|min:0',

            'attendance_cron_enabled' => 'nullable|boolean',
            'attendance_cron_hour' => 'required|integer|min:0|max:23',
            'attendance_cron_minute' => 'required|integer|min:0|max:59',

            // Reward Cabang & Global
            'attendance_reward_enabled' => 'nullable|boolean',
            'attendance_reward_branch_enabled' => 'nullable|boolean',
            'attendance_reward_global_enabled' => 'nullable|boolean',
            'attendance_reward_branch_1' => 'nullable|numeric|min:0',
            'attendance_reward_branch_2' => 'nullable|numeric|min:0',
            'attendance_reward_branch_3' => 'nullable|numeric|min:0',
            'attendance_reward_global_1' => 'nullable|numeric|min:0',
            'attendance_reward_global_2' => 'nullable|numeric|min:0',
            'attendance_reward_global_3' => 'nullable|numeric|min:0',
            'attendance_reward_note' => 'nullable|string',

            // Reward Maintenance
            'attendance_reward_maintenance_enabled' => 'nullable|boolean',
            'attendance_reward_maint_1' => 'nullable|numeric|min:0',
            'attendance_reward_maint_2' => 'nullable|numeric|min:0',
            'attendance_reward_maint_3' => 'nullable|numeric|min:0',

            // Reward Tim Khusus
            'attendance_reward_special_team_enabled' => 'nullable|boolean',
            'attendance_reward_special_1' => 'nullable|numeric|min:0',
            'attendance_reward_special_2' => 'nullable|numeric|min:0',
            'attendance_reward_special_3' => 'nullable|numeric|min:0',

            // Auto Generate Reward
            'attendance_reward_auto_generate_enabled' => 'nullable|boolean',
            'attendance_reward_auto_date' => 'nullable|integer|min:1|max:28',
            'attendance_reward_auto_hour' => 'nullable|integer|min:0|max:23',
            'attendance_reward_auto_minute' => 'nullable|integer|min:0|max:59',

            // Peraturan Jam Pulang & Semua Jenis Absen
            'attendance_checkout_deadline_mode' => 'nullable|string|in:before_cron,shift_relative,fixed_time',
            'attendance_checkout_deadline_time' => 'nullable|string',
            'attendance_checkout_deadline_hours' => 'nullable|integer|min:1|max:12',
            'attendance_checkout_min_work_hours' => 'nullable|integer|min:0|max:12',
            'attendance_checkout_early_tolerance' => 'nullable|integer|min:0|max:120',
            'attendance_checkout_auto_lock' => 'nullable|boolean',

            'attendance_regular_require_photo' => 'nullable|boolean',
            'attendance_clock_in_early_limit_enabled' => 'nullable|boolean',
            'attendance_clock_in_early_limit_minutes' => 'nullable|integer|min:1|max:300',
            'attendance_clock_out_early_restriction_enabled' => 'nullable|boolean',
            'attendance_clock_out_early_tolerance_minutes' => 'nullable|integer|min:0|max:180',
            'attendance_regular_require_gps' => 'nullable|boolean',
            'attendance_regular_strict_radius' => 'nullable|boolean',
            'attendance_regular_default_radius' => 'nullable|integer|min:10|max:5000',
            'attendance_regular_restrict_employee_area' => 'nullable|boolean',
            'attendance_regular_allow_any_area' => 'nullable|boolean',
            'attendance_regular_allow_wfh' => 'nullable|boolean',
            'attendance_regular_allow_field' => 'nullable|boolean',
            'attendance_regular_allow_overtime' => 'nullable|boolean',

            'attendance_special_default_start' => 'nullable|string',
            'attendance_special_default_end' => 'nullable|string',
            'attendance_special_default_tolerance' => 'nullable|integer|min:0',
            'attendance_special_deadline_time' => 'nullable|string',
            'attendance_special_without_radius' => 'nullable|boolean',
            'attendance_special_late_deduction' => 'nullable|numeric|min:0',
            'attendance_special_missing_out_deduction' => 'nullable|numeric|min:0',
            'attendance_special_alpha_deduction' => 'nullable|numeric|min:0',

            'attendance_field_default_mode' => 'nullable|string|in:replace_both,replace_in,replace_out',
            'attendance_field_require_photo' => 'nullable|boolean',
            'attendance_field_require_gps' => 'nullable|boolean',
            'attendance_field_auto_sync' => 'nullable|boolean',
            'attendance_field_deadline_time' => 'nullable|string',
        ]);

        Setting::setForActiveCompany('attendance_late_enabled', $request->boolean('attendance_late_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_late_amount', $request->attendance_late_amount);
        Setting::setForActiveCompany('attendance_late_mode', $request->attendance_late_mode);
        Setting::setForActiveCompany('attendance_late_tolerance', $request->attendance_late_tolerance);

        Setting::setForActiveCompany('attendance_missing_out_enabled', $request->boolean('attendance_missing_out_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_missing_out_amount', $request->attendance_missing_out_amount);

        Setting::setForActiveCompany('attendance_early_leave_enabled', $request->boolean('attendance_early_leave_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_early_leave_amount', $request->attendance_early_leave_amount);
        Setting::setForActiveCompany('attendance_early_leave_tolerance', $request->attendance_early_leave_tolerance);

        Setting::setForActiveCompany('attendance_sick_no_cert_enabled', $request->boolean('attendance_sick_no_cert_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_sick_no_cert_amount', $request->attendance_sick_no_cert_amount);

        Setting::setForActiveCompany('attendance_permit_enabled', $request->boolean('attendance_permit_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_permit_amount', $request->attendance_permit_amount);

        Setting::setForActiveCompany('attendance_alpha_enabled', $request->boolean('attendance_alpha_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_alpha_amount', $request->attendance_alpha_amount);

        Setting::setForActiveCompany('attendance_cron_enabled', $request->boolean('attendance_cron_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_cron_hour', $request->attendance_cron_hour);
        Setting::setForActiveCompany('attendance_cron_minute', $request->attendance_cron_minute);

        // Save Reward Settings
        Setting::setForActiveCompany('attendance_reward_enabled', $request->boolean('attendance_reward_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_reward_branch_enabled', $request->boolean('attendance_reward_branch_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_reward_global_enabled', $request->boolean('attendance_reward_global_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_reward_branch_1', is_numeric($request->attendance_reward_branch_1) ? (float) $request->attendance_reward_branch_1 : 200000);
        Setting::setForActiveCompany('attendance_reward_branch_2', is_numeric($request->attendance_reward_branch_2) ? (float) $request->attendance_reward_branch_2 : 150000);
        Setting::setForActiveCompany('attendance_reward_branch_3', is_numeric($request->attendance_reward_branch_3) ? (float) $request->attendance_reward_branch_3 : 100000);
        Setting::setForActiveCompany('attendance_reward_global_1', is_numeric($request->attendance_reward_global_1) ? (float) $request->attendance_reward_global_1 : 200000);
        Setting::setForActiveCompany('attendance_reward_global_2', is_numeric($request->attendance_reward_global_2) ? (float) $request->attendance_reward_global_2 : 150000);
        Setting::setForActiveCompany('attendance_reward_global_3', is_numeric($request->attendance_reward_global_3) ? (float) $request->attendance_reward_global_3 : 100000);
        Setting::setForActiveCompany('attendance_reward_note', $request->attendance_reward_note ?? '');

        // Save Maintenance & Tim Khusus Settings
        Setting::setForActiveCompany('attendance_reward_maintenance_enabled', $request->boolean('attendance_reward_maintenance_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_reward_maint_1', is_numeric($request->attendance_reward_maint_1) ? (float) $request->attendance_reward_maint_1 : 200000);
        Setting::setForActiveCompany('attendance_reward_maint_2', is_numeric($request->attendance_reward_maint_2) ? (float) $request->attendance_reward_maint_2 : 150000);
        Setting::setForActiveCompany('attendance_reward_maint_3', is_numeric($request->attendance_reward_maint_3) ? (float) $request->attendance_reward_maint_3 : 100000);

        Setting::setForActiveCompany('attendance_reward_special_team_enabled', $request->boolean('attendance_reward_special_team_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_reward_special_1', is_numeric($request->attendance_reward_special_1) ? (float) $request->attendance_reward_special_1 : 200000);
        Setting::setForActiveCompany('attendance_reward_special_2', is_numeric($request->attendance_reward_special_2) ? (float) $request->attendance_reward_special_2 : 150000);
        Setting::setForActiveCompany('attendance_reward_special_3', is_numeric($request->attendance_reward_special_3) ? (float) $request->attendance_reward_special_3 : 100000);

        // Save Auto Generate Reward Settings
        Setting::setForActiveCompany('attendance_reward_auto_generate_enabled', $request->boolean('attendance_reward_auto_generate_enabled') ? '1' : '0');
        Setting::setForActiveCompany('attendance_reward_auto_date', $request->filled('attendance_reward_auto_date') ? (int) $request->attendance_reward_auto_date : 1);
        Setting::setForActiveCompany('attendance_reward_auto_hour', $request->filled('attendance_reward_auto_hour') ? (int) $request->attendance_reward_auto_hour : 0);
        Setting::setForActiveCompany('attendance_reward_auto_minute', $request->filled('attendance_reward_auto_minute') ? (int) $request->attendance_reward_auto_minute : 6);

        // Save Peraturan Jam Pulang & Semua Jenis Absen
        if ($request->has('attendance_checkout_deadline_mode')) {
            Setting::setForActiveCompany('attendance_checkout_deadline_mode', $request->attendance_checkout_deadline_mode);
        }
        if ($request->has('attendance_checkout_deadline_time')) {
            Setting::setForActiveCompany('attendance_checkout_deadline_time', $request->attendance_checkout_deadline_time ?: '23:30');
        }
        if ($request->has('attendance_checkout_deadline_hours')) {
            Setting::setForActiveCompany('attendance_checkout_deadline_hours', (int) $request->attendance_checkout_deadline_hours);
        }
        if ($request->has('attendance_checkout_min_work_hours')) {
            Setting::setForActiveCompany('attendance_checkout_min_work_hours', (int) $request->attendance_checkout_min_work_hours);
        }
        if ($request->has('attendance_checkout_early_tolerance')) {
            $syncedEarlyTol = (int) $request->attendance_checkout_early_tolerance;
            Setting::setForActiveCompany('attendance_checkout_early_tolerance', $syncedEarlyTol);
            Setting::setForActiveCompany('attendance_early_leave_tolerance', $syncedEarlyTol);
        }
        Setting::setForActiveCompany('attendance_checkout_auto_lock', $request->boolean('attendance_checkout_auto_lock') ? '1' : '0');

        Setting::setForActiveCompany('attendance_regular_require_photo', $request->boolean('attendance_regular_require_photo') ? '1' : '0');
        Setting::setForActiveCompany('attendance_clock_in_early_limit_enabled', $request->boolean('attendance_clock_in_early_limit_enabled') ? '1' : '0');
        if ($request->has('attendance_clock_in_early_limit_minutes')) {
            Setting::setForActiveCompany('attendance_clock_in_early_limit_minutes', max(1, (int) $request->attendance_clock_in_early_limit_minutes));
        }
        Setting::setForActiveCompany('attendance_clock_out_early_restriction_enabled', $request->boolean('attendance_clock_out_early_restriction_enabled') ? '1' : '0');
        if ($request->has('attendance_clock_out_early_tolerance_minutes')) {
            Setting::setForActiveCompany('attendance_clock_out_early_tolerance_minutes', max(0, (int) $request->attendance_clock_out_early_tolerance_minutes));
        }
        Setting::setForActiveCompany('attendance_regular_require_gps', $request->boolean('attendance_regular_require_gps') ? '1' : '0');
        Setting::setForActiveCompany('attendance_regular_strict_radius', $request->boolean('attendance_regular_strict_radius') ? '1' : '0');
        if ($request->has('attendance_regular_default_radius')) {
            Setting::setForActiveCompany('attendance_regular_default_radius', (int) $request->attendance_regular_default_radius);
        }
        Setting::setForActiveCompany('attendance_regular_restrict_employee_area', $request->boolean('attendance_regular_restrict_employee_area') ? '1' : '0');
        Setting::setForActiveCompany('attendance_regular_allow_any_area', $request->boolean('attendance_regular_allow_any_area') ? '1' : '0');
        Setting::setForActiveCompany('attendance_regular_allow_wfh', $request->boolean('attendance_regular_allow_wfh') ? '1' : '0');
        Setting::setForActiveCompany('attendance_regular_allow_field', $request->boolean('attendance_regular_allow_field') ? '1' : '0');
        Setting::setForActiveCompany('attendance_regular_allow_overtime', $request->boolean('attendance_regular_allow_overtime') ? '1' : '0');

        if ($request->has('attendance_special_default_start')) {
            Setting::setForActiveCompany('attendance_special_default_start', $request->attendance_special_default_start ?: '08:30');
        }
        if ($request->has('attendance_special_default_end')) {
            Setting::setForActiveCompany('attendance_special_default_end', $request->attendance_special_default_end ?: '18:00');
        }
        if ($request->has('attendance_special_default_tolerance')) {
            Setting::setForActiveCompany('attendance_special_default_tolerance', (int) $request->attendance_special_default_tolerance);
        }
        if ($request->has('attendance_special_deadline_time')) {
            Setting::setForActiveCompany('attendance_special_deadline_time', $request->attendance_special_deadline_time ?: '23:30');
        }
        Setting::setForActiveCompany('attendance_special_without_radius', $request->boolean('attendance_special_without_radius') ? '1' : '0');
        if ($request->has('attendance_special_late_deduction')) {
            Setting::setForActiveCompany('attendance_special_late_deduction', (float) $request->attendance_special_late_deduction);
        }
        if ($request->has('attendance_special_missing_out_deduction')) {
            Setting::setForActiveCompany('attendance_special_missing_out_deduction', (float) $request->attendance_special_missing_out_deduction);
        }
        if ($request->has('attendance_special_alpha_deduction')) {
            Setting::setForActiveCompany('attendance_special_alpha_deduction', (float) $request->attendance_special_alpha_deduction);
        }

        if ($request->has('attendance_field_default_mode')) {
            Setting::setForActiveCompany('attendance_field_default_mode', $request->attendance_field_default_mode ?: 'replace_both');
        }
        Setting::setForActiveCompany('attendance_field_require_photo', $request->boolean('attendance_field_require_photo') ? '1' : '0');
        Setting::setForActiveCompany('attendance_field_require_gps', $request->boolean('attendance_field_require_gps') ? '1' : '0');
        Setting::setForActiveCompany('attendance_field_auto_sync', $request->boolean('attendance_field_auto_sync') ? '1' : '0');
        if ($request->has('attendance_field_deadline_time')) {
            Setting::setForActiveCompany('attendance_field_deadline_time', $request->attendance_field_deadline_time ?: '22:00');
        }

        return redirect()->back()->with('success', 'Pengaturan absensi & reward terbaik berhasil diperbarui.');
    }

    public function updateBilling(Request $request)
    {
        // 1. Format isolate_time agar aman dari format detik browser (e.g. 23:59:00 -> 23:59)
        if ($request->has('isolate_time') && is_string($request->isolate_time)) {
            $time = trim($request->isolate_time);
            if (preg_match('/^(\d{1,2}:\d{2})(:\d{2})?$/', $time, $matches)) {
                $parts = explode(':', $matches[1]);
                $formattedTime = sprintf('%02d:%02d', (int)$parts[0], (int)$parts[1]);
                $request->merge(['isolate_time' => $formattedTime]);
            }
        }

        // 2. Bersihkan payment_banks dari baris kosong agar tidak memicu error validasi saat simpan section lain
        if ($request->has('payment_banks') && is_array($request->payment_banks)) {
            $isSavingBanks = ($request->input('_section') === 'Rekening Bank');
            $filteredBanks = array_values(array_filter($request->payment_banks, function ($b) use ($isSavingBanks) {
                if (!is_array($b)) return false;
                $name = trim($b['bank_name'] ?? '');
                $accName = trim($b['account_name'] ?? '');
                $accNum = trim($b['account_number'] ?? '');
                if ($isSavingBanks) {
                    return ($name !== '' || $accName !== '' || $accNum !== '');
                }
                return ($name !== '' && $accName !== '' && $accNum !== '');
            }));
            $request->merge(['payment_banks' => $filteredBanks]);
        }

        // 3. Normalisasi nilai pajak jika kosong atau null
        if ($request->has('tax_ppn') && ($request->tax_ppn === null || $request->tax_ppn === '')) {
            $request->merge(['tax_ppn' => 0]);
        }
        if ($request->has('tax_bhp') && ($request->tax_bhp === null || $request->tax_bhp === '')) {
            $request->merge(['tax_bhp' => 0]);
        }
        if ($request->has('tax_uso') && ($request->tax_uso === null || $request->tax_uso === '')) {
            $request->merge(['tax_uso' => 0]);
        }

        $request->validate([
            'billing_cycle' => 'sometimes|required|in:anniversary,calendar',
            'billing_type' => 'sometimes|required|in:prabayar,pascabayar',
            'prorata_formula' => 'nullable|in:exact_days,fixed_30,mid_month',
            'prorata_first_month' => 'nullable|boolean',
            'invoice_issue_date' => 'nullable|integer|min:1|max:28',
            'isolate_mode' => 'sometimes|required|in:fixed_date,due_days',
            'isolate_days' => 'nullable|integer|min:0|max:90',
            'isolate_day' => 'nullable|integer|min:1|max:31',
            'isolate_time' => 'sometimes|required|date_format:H:i',
            'payment_banks' => 'nullable|array',
            'payment_banks.*.bank_name' => 'required|string',
            'payment_banks.*.account_name' => 'required|string',
            'payment_banks.*.account_number' => 'required|string',
            'pg_provider' => 'nullable|string',
            'pg_environment' => 'nullable|string',
            'pg_merchant_id' => 'nullable|string',
            'pg_api_key' => 'nullable|string',
            'pg_private_key' => 'nullable|string',
            'pg_callback_token' => 'nullable|string',
            'hotspot_portal_enabled' => 'nullable|boolean',
            'hotspot_portal_title' => 'nullable|string|max:120',
            'hotspot_fee_qris_percent' => 'nullable|numeric|min:0|max:20',
            'hotspot_fee_va_fixed' => 'nullable|numeric|min:0|max:100000',
            'hotspot_fee_retail_fixed' => 'nullable|numeric|min:0|max:100000',
            'hotspot_login_template' => ['nullable', 'string', 'in:' . implode(',', \App\Services\MikrotikHotspotTemplateService::VALID_TEMPLATES)],
            'tax_ppn' => 'nullable|numeric|min:0|max:100',
            'tax_bhp' => 'nullable|numeric|min:0|max:100',
            'tax_uso' => 'nullable|numeric|min:0|max:100',
            'invoice_template' => ['nullable', 'string', 'in:' . implode(',', self::VALID_INVOICE_TEMPLATES)],
        ]);

        $this->authorizeSettingPermission(
            'menu_settings_billing',
            'billing',
            'Anda tidak memiliki hak akses untuk mengubah konfigurasi billing.'
        );
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $activeCompany = \App\Models\Company::findSafe($activeCompanyId);
        $isBranch = $activeCompany && !$activeCompany->is_holding;

        if ($request->has('billing_cycle')) {
            Setting::setForActiveCompany('billing_cycle', $request->billing_cycle);
        }
        if ($request->has('billing_type')) {
            $newBillingType = $request->billing_type;
            Setting::setForActiveCompany('billing_type', $newBillingType);
            \App\Models\Customer::query()->update(['billing_type' => $newBillingType]);
        }
        if ($request->has('prorata_formula')) {
            Setting::setForActiveCompany('prorata_formula', $request->prorata_formula);
        }
        if ($request->has('prorata_first_month')) {
            Setting::setForActiveCompany('prorata_first_month', $request->boolean('prorata_first_month') ? '1' : '0');
        }
        if ($request->filled('invoice_issue_date')) {
            Setting::setForActiveCompany('invoice_issue_date', $request->invoice_issue_date);
        }
        if ($request->filled('isolate_mode')) {
            Setting::setForActiveCompany('isolate_mode', $request->isolate_mode);
        }
        if ($request->has('isolate_days') && $request->isolate_days !== null && $request->isolate_days !== '') {
            Setting::setForActiveCompany('isolate_days', $request->isolate_days);
        }
        if ($request->has('isolate_time') && $request->isolate_time !== null && $request->isolate_time !== '') {
            Setting::setForActiveCompany('isolate_time', $request->isolate_time);
        }
        if ($request->filled('isolate_day')) {
            Setting::setForActiveCompany('isolate_day', $request->isolate_day);
        }

        // Prabayar + Kalender Serentak tidak menggunakan mode H+Hari (due_days)
        $effectiveBillingType = (string) Setting::forActiveCompany('billing_type', 'prabayar');
        $effectiveBillingCycle = (string) Setting::forActiveCompany('billing_cycle', 'anniversary');
        $effectiveIsolateMode = (string) Setting::forActiveCompany('isolate_mode', '');
        $coercedPrabayarKalender = false;
        if ($effectiveBillingType === 'prabayar' && $effectiveBillingCycle === 'calendar' && $effectiveIsolateMode === 'due_days') {
            Setting::setForActiveCompany('isolate_mode', 'fixed_date');
            if (!Setting::forActiveCompany('isolate_day', null)) {
                Setting::setForActiveCompany('isolate_day', '12');
            }
            $coercedPrabayarKalender = true;
        }

        if ($coercedPrabayarKalender || $request->hasAny(['isolate_mode', 'isolate_day', 'isolate_time', 'isolate_days'])) {
            app(\App\Services\BillingIsolationSchedule::class)->refreshOutstanding();
        }
        if ($request->has('invoice_template')) {
            Setting::setForActiveCompany('invoice_template', $request->invoice_template);
        }
        
        if ($request->has('tax_ppn')) {
            Setting::setForActiveCompany('tax_ppn', $request->tax_ppn ?? 0);
        }
        if ($request->has('tax_bhp')) {
            Setting::setForActiveCompany('tax_bhp', $request->tax_bhp ?? 0);
        }
        if ($request->has('tax_uso')) {
            Setting::setForActiveCompany('tax_uso', $request->tax_uso ?? 0);
        }

        if ($request->has('payment_banks')) {
            $banksList = $request->payment_banks ?? [];
            Setting::setForActiveCompany('payment_banks', json_encode($banksList));
            if ($isBranch && !empty($banksList)) {
                $activeCompany->setSetting('bank_mode', 'custom');
            }
        }
        if ($request->has('pg_provider')) {
            $pgProv = $request->pg_provider ?? 'none';
            Setting::setForActiveCompany('pg_provider', $pgProv);
            if ($isBranch) {
                $activeCompany->setSetting('pg_mode', ($pgProv !== '' && $pgProv !== 'none') ? 'custom' : 'disabled');
            }
        }
        if ($request->has('pg_environment')) {
            Setting::setForActiveCompany('pg_environment', $request->pg_environment ?? 'sandbox');
        }
        if ($request->has('pg_merchant_id')) {
            Setting::setForActiveCompany('pg_merchant_id', $request->pg_merchant_id ?? '');
        }
        if ($request->has('pg_api_key')) {
            Setting::setForActiveCompany('pg_api_key', $request->pg_api_key ?? '');
        }
        if ($request->has('pg_private_key')) {
            Setting::setForActiveCompany('pg_private_key', $request->pg_private_key ?? '');
        }
        if ($request->has('pg_callback_token')) {
            Setting::setForActiveCompany('pg_callback_token', $request->pg_callback_token ?? '');
        }
        if ($isBranch) {
            \Illuminate\Support\Facades\Cache::forget("inertia_company_{$activeCompany->id}");
        }
        if ($request->has('hotspot_portal_enabled')) {
            Setting::setForActiveCompany('hotspot_portal_enabled', $request->boolean('hotspot_portal_enabled') ? '1' : '0');
        }
        if ($request->has('hotspot_portal_title')) {
            Setting::setForActiveCompany('hotspot_portal_title', trim((string) ($request->hotspot_portal_title ?: 'Beli Voucher WiFi Hotspot')));
        }
        if ($request->has('hotspot_fee_qris_percent')) {
            Setting::setForActiveCompany('hotspot_fee_qris_percent', (string) ($request->hotspot_fee_qris_percent ?? '0.7'));
        }
        if ($request->has('hotspot_fee_va_fixed')) {
            Setting::setForActiveCompany('hotspot_fee_va_fixed', (string) ($request->hotspot_fee_va_fixed ?? '3500'));
        }
        if ($request->has('hotspot_fee_retail_fixed')) {
            Setting::setForActiveCompany('hotspot_fee_retail_fixed', (string) ($request->hotspot_fee_retail_fixed ?? '5000'));
        }
        if ($request->has('hotspot_login_template')) {
            Setting::setForActiveCompany('hotspot_login_template', \App\Services\MikrotikHotspotTemplateService::resolveTemplateName($request->hotspot_login_template));
        }

        $section = $request->input('_section');
        $message = $section ? "Pengaturan {$section} berhasil disimpan." : 'Pengaturan billing berhasil diperbarui.';

        return redirect()->back()->with('success', $message);
    }

    public function previewHotspotTemplate(Request $request, \App\Services\MikrotikHotspotTemplateService $tplService)
    {
        $template = \App\Services\MikrotikHotspotTemplateService::resolveTemplateName($request->query('template'));
        $page = \App\Services\MikrotikHotspotTemplateService::resolvePreviewPage($request->query('page'));
        $html = $tplService->renderPreviewPageHtml(
            $page,
            \App\Models\Role::resolveActiveCompanyId(),
            $request->getSchemeAndHttpHost(),
            $template
        );

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    public function downloadHotspotTemplate(Request $request, \App\Services\MikrotikHotspotTemplateService $tplService)
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $origin = $request->getSchemeAndHttpHost();
        $template = \App\Services\MikrotikHotspotTemplateService::resolveTemplateName($request->query('template'));

        if ($request->query('file') === 'login') {
            $html = $tplService->renderLoginHtml($companyId, false, $origin, $template, true);
            return response($html, 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="login.html"',
            ]);
        }

        $files = $tplService->buildPackageFiles($companyId, false, $origin, $template, false);
        $zipBinary = $tplService->buildZipArchive($files);

        return response($zipBinary, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="mikrotik-hotspot-' . $template . '.zip"',
            'Content-Length' => (string) strlen($zipBinary),
        ]);
    }

    public function previewInvoiceTemplate(Request $request)
    {
        $template = self::resolveInvoiceTemplate($request->query('template'));

        $activeCompany = \App\Models\Company::resolveActiveCompany();
        $isBranch = $activeCompany && !$activeCompany->is_holding;

        $dummyCustomer = (object) [
            'name' => 'Budi Santoso',
            'customer_code' => 'CUST-0089',
            'address' => 'Jl. Merdeka No. 45, RT 02/RW 04, Kel. Sukamaju',
            'phone' => '0812-3456-7890',
            'area' => 'BC 1 - Sirnajaya',
            'tax_ppn' => Setting::forActiveCompany('tax_ppn', '0'),
            'package' => (object) [
                'name' => 'Home Ultra 50 Mbps',
                'speed_mbps' => 50,
                'price' => 250000,
            ],
        ];

        $dummyInvoice = (object) [
            'id' => 9999,
            'invoice_number' => 'INV/' . date('Ym') . '/0089',
            'issued_date' => now(),
            'due_date' => app(\App\Services\BillingIsolationSchedule::class)->forIssueDate(now())->setTimezone(config('billing.timezone', 'Asia/Jakarta')),
            'promise_date' => null,
            'status' => $request->query('status', 'unpaid'),
            'billing_type' => 'reguler',
            'is_prorata' => false,
            'notes' => 'Layanan Internet Fiber Optik Unlimited 24/7',
            'amount' => 250000,
            'total_paid' => $request->query('status') === 'paid' ? 250000 : 0,
            'remaining' => $request->query('status') === 'paid' ? 0 : 250000,
            'period_label' => now()->translatedFormat('F Y'),
            'created_at' => now(),
            'customer' => $dummyCustomer,
            'payments' => collect([]),
        ];

        $company = [
            'name' => $isBranch ? ($activeCompany->brand_name ?: $activeCompany->name) : Setting::get('company_name', config('app.name', 'ISP Management')),
            'address' => $isBranch ? ($activeCompany->address ?: '-') : Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
            'phone' => $isBranch ? ($activeCompany->phone ?: '-') : Setting::get('company_phone', '0811-2233-4455'),
            'email' => $isBranch ? ($activeCompany->email ?: '-') : Setting::get('company_email', 'billing@ispmanagement.id'),
            'website' => $isBranch ? ($activeCompany->website ?: '') : Setting::get('company_website', 'www.ispmanagement.id'),
            'logo' => $isBranch ? ($activeCompany->logo_url ?? null) : Setting::get('company_logo', null),
        ];

        $banks = json_decode(Setting::get('payment_banks', '[]'), true) ?: [
            [
                'bank_name' => 'BCA',
                'account_name' => 'PT ISP NETWORK INDONESIA',
                'account_number' => '8830123456',
            ],
            [
                'bank_name' => 'Mandiri',
                'account_name' => 'PT ISP NETWORK INDONESIA',
                'account_number' => '1370009876543',
            ]
        ];

        $isPreview = true;

        return view('print.invoice', [
            'invoice' => $dummyInvoice,
            'company' => $company,
            'banks' => $banks,
            'template' => $template,
            'isPreview' => $isPreview,
        ]);
    }

    public function updateBranding(Request $request)
    {
        \Log::info('updateBranding payload:', $request->all());
        \Log::info('hasFile app_logo:', [$request->hasFile('app_logo')]);
        
        $request->validate([
            'app_name' => 'nullable|string|max:255',
            'app_logo' => 'nullable|image|max:2048',
            'remove_app_logo' => 'nullable|boolean',
            'app_favicon' => 'nullable|mimes:jpeg,png,jpg,gif,svg,ico|max:1024',
            'remove_app_favicon' => 'nullable|boolean',
            'company_logo' => 'nullable|image|max:2048',
            'remove_company_logo' => 'nullable|boolean',
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string',
            'company_phone' => 'nullable|string|max:50',
            'company_email' => 'nullable|email|max:255',
            'company_website' => 'nullable|string|max:255',
            'hotspot_dns_name' => 'nullable|string|max:255',
            'app_theme' => ['nullable', 'string', 'in:' . implode(',', self::VALID_THEMES)],
            'app_logo_scale' => 'nullable|integer|min:50|max:200',
            'app_logo_position' => 'nullable|string|in:left,center,right',
        ]);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $activeCompany = \App\Models\Company::find($activeCompanyId);
        $isBranch = $activeCompany && !$activeCompany->is_holding;

        if ($isBranch) {
            // Cabang/Mitra hanya memperbarui profil perusahaannya sendiri (jangan menimpa setting global Holding)
            $branchUpdate = [];
            if ($request->has('company_name')) {
                $compName = trim((string) ($request->company_name ?? ''));
                if ($compName !== '') {
                    $branchUpdate['name'] = $compName;
                    $branchUpdate['brand_name'] = $compName;
                }
            }
            if ($request->has('company_address')) $branchUpdate['address'] = $request->company_address ?? '';
            if ($request->has('company_phone')) $branchUpdate['phone'] = $request->company_phone ?? '';
            if ($request->has('company_email')) $branchUpdate['email'] = $request->company_email ?? '';
            if ($request->has('company_website')) $branchUpdate['website'] = $request->company_website ?? '';
            if ($request->boolean('remove_company_logo')) {
                $oldLogo = $activeCompany->logo_url;
                if ($oldLogo && Storage::disk('public')->exists($oldLogo)) {
                    Storage::disk('public')->delete($oldLogo);
                }
                $branchUpdate['logo_url'] = null;
            } elseif ($request->hasFile('company_logo')) {
                $oldLogo = $activeCompany->logo_url;
                if ($oldLogo && Storage::disk('public')->exists($oldLogo)) {
                    Storage::disk('public')->delete($oldLogo);
                }
                $branchUpdate['logo_url'] = $request->file('company_logo')->store('logos', 'public');
            }
            if (!empty($branchUpdate)) {
                $activeCompany->update($branchUpdate);
                \Illuminate\Support\Facades\Cache::forget("inertia_company_{$activeCompany->id}");
                \Illuminate\Support\Facades\Cache::forget('inertia_all_active_companies');
            }
            if ($request->filled('app_logo_scale')) {
                $activeCompany->setSetting('app_logo_scale', max(50, min(200, (int) $request->input('app_logo_scale'))));
            }
            if ($request->filled('app_logo_position')) {
                $activeCompany->setSetting('app_logo_position', $request->input('app_logo_position'));
            }
        } else {
            if ($request->filled('app_theme')) {
                Setting::set('app_theme', $request->input('app_theme'));
            }
            if ($request->filled('app_logo_scale')) {
                Setting::set('app_logo_scale', max(50, min(200, (int) $request->input('app_logo_scale'))));
            }
            if ($request->filled('app_logo_position')) {
                Setting::set('app_logo_position', $request->input('app_logo_position'));
            }
            if ($request->has('app_name')) Setting::set('app_name', $request->app_name ?? '');
            if ($request->has('company_name')) Setting::set('company_name', $request->company_name ?? '');
            if ($request->has('company_address')) Setting::set('company_address', $request->company_address ?? '');
            if ($request->has('company_phone')) Setting::set('company_phone', $request->company_phone ?? '');
            if ($request->has('company_email')) Setting::set('company_email', $request->company_email ?? '');
            if ($request->has('company_website')) Setting::set('company_website', $request->company_website ?? '');
            if ($request->has('hotspot_dns_name')) Setting::set('hotspot_dns_name', trim((string) ($request->hotspot_dns_name ?? '')));

            // Handle App Logo
            if ($request->boolean('remove_app_logo')) {
                $oldLogo = Setting::get('app_logo');
                if ($oldLogo && Storage::disk('public')->exists($oldLogo)) {
                    Storage::disk('public')->delete($oldLogo);
                }
                Setting::set('app_logo', null);
            } elseif ($request->hasFile('app_logo')) {
                $oldLogo = Setting::get('app_logo');
                if ($oldLogo && Storage::disk('public')->exists($oldLogo)) {
                    Storage::disk('public')->delete($oldLogo);
                }
                $path = $request->file('app_logo')->store('logos', 'public');
                Setting::set('app_logo', $path);
            }

            // Handle App Favicon
            if ($request->boolean('remove_app_favicon')) {
                $oldFavicon = Setting::get('app_favicon');
                if ($oldFavicon && Storage::disk('public')->exists($oldFavicon)) {
                    Storage::disk('public')->delete($oldFavicon);
                }
                Setting::set('app_favicon', null);
            } elseif ($request->hasFile('app_favicon')) {
                $oldFavicon = Setting::get('app_favicon');
                if ($oldFavicon && Storage::disk('public')->exists($oldFavicon)) {
                    Storage::disk('public')->delete($oldFavicon);
                }
                $favPath = $request->file('app_favicon')->store('logos', 'public');
                Setting::set('app_favicon', $favPath);
            }

            // Handle Company Logo
            if ($request->boolean('remove_company_logo')) {
                $oldCompLogo = Setting::get('company_logo');
                if ($oldCompLogo && Storage::disk('public')->exists($oldCompLogo)) {
                    Storage::disk('public')->delete($oldCompLogo);
                }
                Setting::set('company_logo', null);
            } elseif ($request->hasFile('company_logo')) {
                $oldCompLogo = Setting::get('company_logo');
                if ($oldCompLogo && Storage::disk('public')->exists($oldCompLogo)) {
                    Storage::disk('public')->delete($oldCompLogo);
                }
                $compPath = $request->file('company_logo')->store('logos', 'public');
                Setting::set('company_logo', $compPath);
            }

            // Sinkronkan identitas perusahaan pusat (Holding)
            $holding = $activeCompany ?: \App\Models\Company::holding();
            if ($holding) {
                $compName = trim((string) Setting::get('company_name', $holding->name));
                $holding->update([
                    'name' => $compName ?: $holding->name,
                    'brand_name' => $compName ?: $holding->brand_name,
                    'address' => Setting::get('company_address', $holding->address),
                    'phone' => Setting::get('company_phone', $holding->phone),
                    'email' => Setting::get('company_email', $holding->email),
                    'website' => Setting::get('company_website', $holding->website),
                    'logo_url' => Setting::get('company_logo', $holding->logo_url),
                ]);
                \Illuminate\Support\Facades\Cache::forget("inertia_company_{$holding->id}");
                \Illuminate\Support\Facades\Cache::forget('company_holding_record');
                \Illuminate\Support\Facades\Cache::forget('inertia_company_holding');
                \Illuminate\Support\Facades\Cache::forget('inertia_all_active_companies');
            }
        }

        if (($request->ajax() || $request->wantsJson()) && !$request->header('X-Inertia')) {
            $appLogo = Setting::get('app_logo');
            $appFavicon = Setting::get('app_favicon');
            $compLogo = Setting::get('company_logo');
            return response()->json([
                'success' => true,
                'message' => 'Branding berhasil diperbarui.',
                'app_logo' => $appLogo ? asset('storage/' . $appLogo) : null,
                'app_favicon' => $appFavicon ? asset('storage/' . $appFavicon) : null,
                'company_logo' => $compLogo ? asset('storage/' . $compLogo) : null,
                'app_theme' => self::resolveAppTheme(),
            ]);
        }

        if ($request->filled('app_theme') && !$request->has('app_name') && !$request->has('company_name')) {
            return redirect()->back()->with('success', 'Tema default perusahaan berhasil diperbarui.');
        }

        return redirect()->back()->with('success', 'Branding dan logo profil berhasil diperbarui.');
    }

    public function apiTest(Request $request)
    {
        $this->authorizeSuperAdmin('Hanya Super Admin Holding yang dapat menguji koneksi API eksternal.');
        $settings = json_decode(file_exists(storage_path('app/settings.json')) ? file_get_contents(storage_path('app/settings.json')) : '{}', true);
        if (empty($settings['app_lk_url'])) {
            return response()->json(['status' => 'error', 'message' => 'URL App-LK belum dikonfigurasi.']);
        }
        try {
            $response = \Illuminate\Support\Facades\Http::withToken($settings['app_lk_token'] ?? '')
                ->timeout(15)
                ->get(rtrim($settings['app_lk_url'], '/') . '/api/ping');
            if ($response->successful()) {
                return response()->json(['status' => 'success', 'message' => 'Koneksi berhasil! app-LK merespons dengan baik.']);
            }
            return response()->json(['status' => 'error', 'message' => 'Koneksi gagal. HTTP Status: ' . $response->status()]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
    }

    public function apiSync(Request $request)
    {
        $this->authorizeSuperAdmin('Hanya Super Admin Holding yang dapat melakukan sinkronisasi API eksternal.');
        $settings = json_decode(file_exists(storage_path('app/settings.json')) ? file_get_contents(storage_path('app/settings.json')) : '{}', true);
        if (empty($settings['app_lk_url'])) {
            return response()->json(['status' => 'error', 'message' => 'URL App-LK belum dikonfigurasi.']);
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withToken($settings['app_lk_token'] ?? '')
                ->timeout(15)
                ->get(rtrim($settings['app_lk_url'], '/') . '/api/customers');
                
            if ($response->successful()) {
                $customers = $response->json();
                
                if (isset($customers['data']) && is_array($customers['data'])) {
                    $customers = $customers['data'];
                }

                if (!is_array($customers)) {
                    return response()->json(['status' => 'error', 'message' => 'Format balasan dari app-LK tidak valid.']);
                }

                $syncedCount = 0;
                foreach ($customers as $cust) {
                    if (empty($cust['name']) || empty($cust['phone'])) continue;

                    $existing = \App\Models\Customer::where('phone', $cust['phone'])->first();
                    
                    if (!$existing) {
                        $paketName = $cust['paket'] ?? null;
                        $packageId = null;
                        if ($paketName) {
                            $pkg = \App\Models\InternetPackage::where('name', $paketName)->first();
                            if ($pkg) $packageId = $pkg->id;
                        }
                        
                        $salesId = $cust['sales_id'] ?? null;
                        if ($salesId) {
                            $user = \App\Models\User::forCurrentCompany()->find($salesId);
                            if (!$user) $salesId = null;
                        }

                        $notes = "Sinkronisasi dari App-LK:\nPaket: " . ($paketName ?? '-') . "\nSales ID: " . ($cust['sales_id'] ?? '-');

                        \App\Models\Customer::create([
                            'name' => $cust['name'],
                            'phone' => $cust['phone'],
                            'address' => $cust['address'] ?? '-',
                            'email' => $cust['email'] ?? null,
                            'status' => 'booking',
                            'area' => $cust['area'] ?? $cust['wilayah'] ?? $cust['region'] ?? null,
                            'package_id' => $packageId,
                            'sales_id' => $salesId,
                            'notes' => $notes,
                            'registration_date' => !empty($cust['register_date'])
                                ? \Carbon\Carbon::parse($cust['register_date'])->toDateString()
                                : (!empty($cust['registration_date']) 
                                    ? \Carbon\Carbon::parse($cust['registration_date'])->toDateString() 
                                    : (!empty($cust['created_at']) ? \Carbon\Carbon::parse($cust['created_at'])->toDateString() : null)),
                        ]);
                        $syncedCount++;
                    }
                }

                return response()->json(['status' => 'success', 'message' => "Berhasil menarik dan mendaftarkan $syncedCount pelanggan baru dari app-LK."]);
            }
            return response()->json(['status' => 'error', 'message' => 'Sinkronisasi gagal. HTTP Status: ' . $response->status()]);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
    }
}
