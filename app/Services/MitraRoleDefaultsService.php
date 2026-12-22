<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class MitraRoleDefaultsService
{
    /**
     * Daftar izin khusus Holding (Pusat) yang tidak boleh diberikan ke role Mitra (termasuk Admin Mitra) secara mutlak.
     * Mencakup: Manajemen Mitra, Role & Akses, Data Migration Center, dan Data Masking.
     */
    public const STRICT_HOLDING_ONLY_PERMISSIONS = [
        'menu_data_masking',
        'menu_settings_roles',
        'settings_roles_create',
        'settings_roles_edit',
        'settings_roles_delete',
        'settings_roles_clone',
        'menu_data_migration',
        'data_migration_template_download',
        'data_migration_dry_run',
        'data_migration_execute',
        'menu_mitra_monitoring',
        'mitra_monitoring_port_scan',
    ];

    /**
     * Daftar izin khusus Holding (Pusat).
     */
    public const HOLDING_ONLY_PERMISSIONS = [
        'menu_data_migration',
        'data_migration_template_download',
        'data_migration_dry_run',
        'data_migration_execute',
        'menu_data_masking',
        'menu_settings_roles',
        'settings_roles_create',
        'settings_roles_edit',
        'settings_roles_delete',
        'settings_roles_clone',
        'menu_mitra_monitoring',
        'mitra_monitoring_port_scan',
    ];

    /**
     * Role portal eksternal yang tidak boleh dicocokkan lewat substring ke preset staf internal.
     */
    private const PORTAL_ROLE_KEYS = ['customer', 'pelanggan', 'reseller', 'biller', 'affiliate'];

    /**
     * Alias jabatan/role umum yang dipetakan ke kunci preset canonical.
     */
    private const ROLE_ALIASES = [
        'admin/cs' => 'admin cs',
        'admin / cs' => 'admin cs',
        'staff administrasi' => 'cs',
        'administrasi' => 'cs',
        'customer care' => 'cs',
        'karyawan' => 'cs',
        'kolektor' => 'collector',
        'penagihan' => 'collector',
        'infrastruktur' => 'teknisi',
        'keuangan' => 'finance',
        'akunting' => 'finance',
        'kasir' => 'finance',
    ];

    /**
     * Nama role Owner / Full Mitra (akses penuh sesuai Preset Profil Operasional termasuk Profil Mitra, Role & Akses, Data Migration).
     */
    public const OWNER_MITRA_ROLE = 'owner mitra';

    /**
     * Daftar 7 role standar resmi untuk akun Mitra (Owner Mitra + Admin Mitra + 5 Divisi Inti).
     */
    public const MITRA_CORE_ROLES = [
        'owner mitra',
        'admin',
        'admin cs',
        'collector',
        'teknisi',
        'noc',
        'finance',
    ];

    /**
     * Daftar 5 divisi/jabatan standar untuk operasional ISP Mitra.
     */
    public const DEFAULT_CORE_POSITIONS = [
        [
            'name' => 'Admin / CS',
            'department' => 'Administrasi & Layanan',
            'description' => 'Administrasi pelanggan, pendaftaran PSB, komplain, dan layanan pelanggan',
            'role' => 'admin cs',
        ],
        [
            'name' => 'Collector',
            'department' => 'Penagihan & Lapangan',
            'description' => 'Penagihan tagihan pelanggan lapangan, setoran kasir, dan tindak lanjut tunggakan',
            'role' => 'collector',
        ],
        [
            'name' => 'Teknisi',
            'department' => 'Operasional Lapangan',
            'description' => 'Survey jalur, instalasi ONT/ODP, perbaikan gangguan, dan penarikan perangkat',
            'role' => 'teknisi',
        ],
        [
            'name' => 'NOC',
            'department' => 'Jaringan & Monitoring',
            'description' => 'Monitoring jaringan OLT/ODC/ODP/ONT, MikroTik/RADIUS, audit teknis, dan aktivasi',
            'role' => 'noc',
        ],
        [
            'name' => 'Finance',
            'department' => 'Keuangan',
            'description' => 'Pengelolaan kas, validasi setoran kolektor, invoice, laporan keuangan, dan penggajian',
            'role' => 'finance',
        ],
    ];

    /**
     * Pastikan seluruh nama permission di PermissionRegistry sudah terdaftar di tabel permissions.
     */
    public static function syncMissingPermissions(): void
    {
        $permTable = config('permission.table_names.permissions', 'permissions');
        if (!Schema::hasTable($permTable)) {
            return;
        }

        $allNames = PermissionRegistry::allNames();
        $existing = Permission::where('guard_name', 'web')->pluck('name')->all();
        $missing = array_values(array_diff($allNames, $existing));

        if (!empty($missing)) {
            $now = now();
            $records = array_map(fn (string $name) => [
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ], $missing);
            foreach (array_chunk($records, 200) as $chunk) {
                Permission::insert($chunk);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Cache::put('inertia_rbac_ver', time(), 86400);
        }
    }

    /**
     * Ambil record Company terbaru beserta pengaturan fiturnya (tanpa cache stale).
     */
    public static function resolveCompany(int $companyId): ?Company
    {
        if ($companyId <= 0) {
            return null;
        }
        return Company::find($companyId);
    }

    /**
     * Periksa apakah sebuah permission selaras dengan modul & saklar fitur (Preset Profil Operasional) perusahaan.
     * Parameter opsional $roleName membedakan izin khusus 'owner mitra' (Full Mitra) vs 'admin' (Admin Mitra biasa).
     */
    public static function isPermissionAllowedForCompany(?Company $company, string $permName, ?string $roleName = null): bool
    {
        if (!$company || $company->is_holding || (int) $company->id === 1) {
            return true;
        }

        // Privasi & Target Omset (Data Masking) & Monitor Koneksi Mitra mutlak khusus Holding Pusat (termasuk tidak untuk Owner Mitra)
        if (in_array($permName, ['menu_data_masking', 'menu_mitra_monitoring', 'mitra_monitoring_port_scan'], true)) {
            return false;
        }

        $isOwnerMitraRole = strtolower(trim((string) $roleName)) === self::OWNER_MITRA_ROLE;

        // Data Migration Center: hanya untuk Holding Pusat atau role 'owner mitra' (bila modul data_migration aktif)
        if ($permName === 'menu_data_migration' || str_starts_with($permName, 'data_migration_')) {
            return $isOwnerMitraRole && $company->hasModule('data_migration');
        }

        // Role & Akses + Manajemen Mitra: hanya untuk Holding Pusat atau role 'owner mitra'
        if (
            $permName === 'menu_settings_roles'
            || str_starts_with($permName, 'settings_roles_')
            || $permName === 'menu_company_profile'
            || $permName === 'menu_settings_companies'
            || str_starts_with($permName, 'settings_companies_')
        ) {
            return $isOwnerMitraRole;
        }

        if (in_array($permName, self::STRICT_HOLDING_ONLY_PERMISSIONS, true)) {
            return false;
        }

        // Dashboard Realtime & Card terkait modul/fitur
        if ($permName === 'menu_dashboard_realtime' || $permName === 'dashboard_card_realtime' || str_starts_with($permName, 'dashboard_realtime_')) {
            return $company->hasModule('dashboard_realtime');
        }
        if ($permName === 'dashboard_card_infra') {
            return $company->hasModule('network') || $company->hasModule('network_data') || $company->hasModule('radar_tikor');
        }
        if ($permName === 'dashboard_card_tickets') {
            return $company->hasModule('tickets') && $company->hasFeature('dashboard_tickets_enabled');
        }
        if ($permName === 'dashboard_card_revenue') {
            return $company->hasModule('billing') && $company->hasFeature('dashboard_finance_enabled');
        }

        // Pelanggan & PSB
        if (
            $permName === 'menu_customers_survey'
            || str_starts_with($permName, 'customers_survey_')
            || $permName === 'customers_booking_request_survey'
        ) {
            return $company->hasModule('customers') && $company->hasFeature('psb_survey_required');
        }
        if (
            $permName === 'menu_customers_installed'
            || str_starts_with($permName, 'customers_installed_')
        ) {
            return $company->hasModule('customers')
                && ($company->hasFeature('psb_install_enabled') || $company->hasFeature('psb_survey_required'));
        }
        if (str_starts_with($permName, 'menu_customers_') || str_starts_with($permName, 'customers_')) {
            return $company->hasModule('customers');
        }
        if (
            $permName === 'menu_monitoring_pelanggan'
            || str_starts_with($permName, 'monitoring_pelanggan_')
            || $permName === 'menu_monitoring_area'
            || str_starts_with($permName, 'monitoring_area_')
        ) {
            return $company->hasModule('customers') || $company->hasModule('billing');
        }
        if ($permName === 'menu_internet_packages' || str_starts_with($permName, 'internet_packages_')) {
            return $company->hasModule('customers') || $company->hasModule('vouchers');
        }

        // Billing & Keuangan
        if (
            $permName === 'menu_invoices'
            || str_starts_with($permName, 'invoices_')
            || $permName === 'menu_customer_billing'
            || str_starts_with($permName, 'customer_billing_')
            || $permName === 'menu_customer_settlements'
            || str_starts_with($permName, 'customer_settlements_')
            || $permName === 'menu_project_invoices'
            || str_starts_with($permName, 'project_invoices_')
            || $permName === 'menu_financial_reports'
            || str_starts_with($permName, 'financial_reports_')
            || $permName === 'menu_profit_sharing'
            || str_starts_with($permName, 'profit_sharing_')
            || $permName === 'menu_settings_billing'
            || $permName === 'menu_income_categories'
            || str_starts_with($permName, 'income_categories_')
            || $permName === 'menu_expense_categories'
            || str_starts_with($permName, 'expense_categories_')
        ) {
            return $company->hasModule('billing');
        }

        // Tiket Operasional & Komplain
        if ($permName === 'menu_cbp' || str_starts_with($permName, 'menu_cbp_') || str_starts_with($permName, 'cbp_')) {
            return $company->hasModule('tickets') && $company->hasFeature('cbp_dismantle_enabled');
        }
        if (in_array($permName, ['pgk_btn_request_material', 'pgj_btn_request_material'], true)) {
            return $company->hasModule('tickets') && $company->hasModule('materials');
        }
        if ($permName === 'menu_network_maintenance' || str_starts_with($permName, 'network_maintenance_')) {
            return $company->hasModule('tickets') || $company->hasModule('network') || $company->hasModule('network_data');
        }
        if (
            $permName === 'menu_pgk' || str_starts_with($permName, 'menu_pgk_') || str_starts_with($permName, 'pgk_')
            || $permName === 'menu_pgj' || str_starts_with($permName, 'menu_pgj_') || str_starts_with($permName, 'pgj_')
            || $permName === 'menu_pgs' || str_starts_with($permName, 'menu_pgs_') || str_starts_with($permName, 'pgs_')
            || $permName === 'menu_monitoring_teknisi' || str_starts_with($permName, 'monitoring_teknisi_')
            || $permName === 'menu_operational_progress' || str_starts_with($permName, 'operational_progress_')
            || $permName === 'menu_chronic_monitoring' || str_starts_with($permName, 'chronic_monitoring_')
            || str_starts_with($permName, 'chronic_socialization_')
        ) {
            return $company->hasModule('tickets');
        }

        // Jaringan, OSP/FTTH & MikroTik/RADIUS
        if ($permName === 'menu_network_radar') {
            return $company->hasModule('radar_tikor') || $company->hasModule('network');
        }
        if (
            $permName === 'menu_infrastructure_work_orders'
            || $permName === 'menu_rollout_progress'
            || str_starts_with($permName, 'infra_wo_')
            || str_starts_with($permName, 'infrastructure_work_orders_')
            || $permName === 'menu_ftth' || str_starts_with($permName, 'ftth_')
        ) {
            return $company->hasModule('network');
        }
        if (
            $permName === 'menu_network_map' || str_starts_with($permName, 'network_map_')
            || $permName === 'menu_network_topology'
            || $permName === 'menu_network_olt' || str_starts_with($permName, 'network_olt_')
            || $permName === 'menu_network_odc' || str_starts_with($permName, 'network_odc_')
            || $permName === 'menu_network_odp' || str_starts_with($permName, 'network_odp_')
            || $permName === 'menu_network_ont' || str_starts_with($permName, 'network_ont_')
            || $permName === 'menu_network_find_onu'
            || $permName === 'menu_network_capacity' || str_starts_with($permName, 'network_capacity_')
            || $permName === 'menu_network_data' || $permName === 'menu_network_data_terminated' || str_starts_with($permName, 'network_data_')
        ) {
            return $company->hasModule('network') || $company->hasModule('network_data') || $company->hasModule('radar_tikor');
        }
        if ($permName === 'menu_routers' || str_starts_with($permName, 'routers_') || str_starts_with($permName, 'menu_radius_') || str_starts_with($permName, 'radius_')) {
            return $company->hasModule('network')
                || $company->hasModule('customers')
                || $company->hasModule('vouchers')
                || $company->hasModule('network_data')
                || $company->hasModule('dashboard_realtime');
        }

        // Gudang & Material
        if (
            $permName === 'menu_materials' || str_starts_with($permName, 'materials_')
            || $permName === 'menu_warehouse_stocks' || str_starts_with($permName, 'warehouse_stocks_')
            || $permName === 'menu_products' || str_starts_with($permName, 'products_')
            || $permName === 'menu_purchase_orders' || str_starts_with($permName, 'purchase_orders_')
            || $permName === 'menu_material_transactions' || str_starts_with($permName, 'material_transactions_')
            || $permName === 'menu_material_handovers' || str_starts_with($permName, 'material_handover_')
            || $permName === 'menu_material_mutations' || str_starts_with($permName, 'material_mutations_')
        ) {
            return $company->hasModule('materials');
        }

        // Presensi & GPS
        if ($permName === 'attendance_tab_best' || str_starts_with($permName, 'attendance_best_') || str_starts_with($permName, 'attendances_best_')) {
            return $company->hasModule('attendance') && $company->hasModule('best_attendance');
        }
        if (
            $permName === 'menu_attendances'
            || str_starts_with($permName, 'attendance_')
            || str_starts_with($permName, 'attendances_')
            || $permName === 'menu_attendance_reports'
            || $permName === 'menu_attendance_leaves'
            || $permName === 'menu_employee_locations'
            || str_starts_with($permName, 'employee_locations_')
            || $permName === 'menu_shifts'
            || str_starts_with($permName, 'shifts_')
            || $permName === 'menu_work_schedules'
            || str_starts_with($permName, 'work_schedules_')
            || $permName === 'menu_settings_attendance'
        ) {
            return $company->hasModule('attendance');
        }

        // Payroll, Insentif, Target Market, Master Fee
        if ($permName === 'menu_target_market' || str_starts_with($permName, 'target_market_') || $permName === 'payroll_tab_target') {
            return $company->hasModule('payroll') && $company->hasModule('target_market');
        }
        if (in_array($permName, ['menu_master_fees', 'payroll_tab_master_fees', 'master_fees_manage'], true)) {
            return $company->hasModule('payroll')
                || $company->hasFeature('fee_booking_enabled')
                || $company->hasFeature('fee_survey_enabled')
                || $company->hasFeature('fee_installation_enabled');
        }
        if (
            $permName === 'menu_payroll'
            || str_starts_with($permName, 'payroll_')
            || $permName === 'menu_incentives_deductions'
            || str_starts_with($permName, 'incentives_')
            || $permName === 'menu_payroll_categories'
            || $permName === 'menu_settings_payroll'
        ) {
            return $company->hasModule('payroll');
        }

        // Voucher & Reseller
        if ($permName === 'menu_vouchers' || str_starts_with($permName, 'menu_vouchers_') || str_starts_with($permName, 'vouchers_') || str_starts_with($permName, 'voucher_')) {
            return $company->hasModule('vouchers');
        }
        if (
            $permName === 'menu_resellers'
            || str_starts_with($permName, 'menu_reseller_')
            || str_starts_with($permName, 'resellers_')
            || str_starts_with($permName, 'reseller_')
            || $permName === 'menu_settings_resellers'
        ) {
            return $company->hasModule('resellers');
        }

        // Marketing & Afiliasi
        if ($permName === 'menu_marketing_affiliates' || str_starts_with($permName, 'menu_affiliate_') || str_starts_with($permName, 'affiliate_') || str_starts_with($permName, 'marketing_affiliates_')) {
            return $company->hasModule('affiliates');
        }

        // WhatsApp Blast
        if ($permName === 'menu_whatsapp_blast' || str_starts_with($permName, 'whatsapp_')) {
            return $company->hasModule('customers') || $company->hasModule('billing') || $company->hasModule('tickets') || $company->hasModule('vouchers');
        }

        return true;
    }

    /**
     * Saring daftar permission sesuai modul & preset fitur perusahaan target.
     */
    public static function filterPermissionsForCompany(?Company $company, array $perms, ?string $roleName = null): array
    {
        $perms = array_values(array_unique(array_filter(array_map('strval', $perms))));
        if (!$company || $company->is_holding || (int) $company->id === 1) {
            return $perms;
        }

        return array_values(array_filter(
            $perms,
            fn (string $permName) => self::isPermissionAllowedForCompany($company, $permName, $roleName)
        ));
    }

    /**
     * Saring grup permission UI (halaman Role & Akses) mengikuti modul & Preset Profil Operasional perusahaan.
     */
    public static function filterGroupsForCompany(array $groups, ?Company $company): array
    {
        if (!$company || $company->is_holding || (int) $company->id === 1) {
            return array_values($groups);
        }

        $filtered = [];
        foreach ($groups as $group) {
            $groupName = (string) ($group['group'] ?? '');
            $menuParent = (string) ($group['menu_parent'] ?? '');

            if ($groupName === 'Privasi & Target Omset' || $menuParent === 'menu_data_masking') {
                continue;
            }
            if (($groupName === 'Data Migration Center' || $menuParent === 'menu_data_migration') && !$company->hasModule('data_migration')) {
                continue;
            }

            $perms = array_values(array_filter(
                $group['permissions'] ?? [],
                fn (array $p) => self::isPermissionAllowedForCompany($company, (string) ($p['name'] ?? ''))
            ));

            if (empty($perms)) {
                continue;
            }

            $group['permissions'] = $perms;
            $filtered[] = $group;
        }

        return $filtered;
    }

    /**
     * Tentukan apakah sebuah company_id berstatus Mitra operasional (non-Holding).
     */
    public static function isMitraCompany(int $companyId): bool
    {
        if ($companyId > 1) {
            return true;
        }
        $company = Company::findSafe($companyId);
        return (bool) ($company && !$company->is_holding);
    }

    /**
     * Cocokkan nama role ke kunci preset standar di PermissionRegistry::getDefaultRolePresets().
     */
    public static function resolvePresetKey(string $roleName, ?array $presets = null): ?string
    {
        $key = strtolower(trim($roleName));
        if ($key === '') {
            return null;
        }

        $presets ??= PermissionRegistry::getDefaultRolePresets();
        if (isset($presets[$key])) {
            return $key;
        }

        if (in_array($key, self::PORTAL_ROLE_KEYS, true)) {
            return isset($presets[$key]) ? $key : null;
        }

        if (isset(self::ROLE_ALIASES[$key]) && isset($presets[self::ROLE_ALIASES[$key]])) {
            return self::ROLE_ALIASES[$key];
        }

        // Prioritaskan kecocokan substring kunci terpanjang lebih dulu (mis. "kepala teknisi" sebelum "teknisi")
        $keys = array_keys($presets);
        usort($keys, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($keys as $presetKey) {
            if (in_array($presetKey, self::PORTAL_ROLE_KEYS, true)) {
                continue;
            }
            if (str_contains($key, $presetKey) || str_contains($presetKey, $key)) {
                return $presetKey;
            }
        }

        return null;
    }

    /**
     * Selesaikan daftar permission default untuk sebuah role pada perusahaan target.
     *
     * Urutan prioritas:
     * 1. Untuk role 'admin' / 'super admin': seluruh izin sistem (disaring holdingOnly jika Mitra).
     * 2. Template role Holding di DB (company_id = 1 / null) jika sudah ada & berisi izin.
     * 3. Preset standar dari PermissionRegistry::getDefaultRolePresets().
     */
    public static function resolveDefaultPermissionsForRole(
        string $roleName,
        int $companyId,
        array $holdingRolesMap = []
    ): array {
        $normalized = strtolower(trim($roleName));
        if ($normalized === '') {
            return [];
        }

        $isMitra = self::isMitraCompany($companyId);
        $company = self::resolveCompany($companyId);
        $perms = [];

        if (in_array($normalized, ['owner mitra', 'admin', 'super admin', 'superadmin', 'super-admin'], true)) {
            $perms = PermissionRegistry::allNames();
        } else {
            $holdingRole = $holdingRolesMap[$normalized] ?? Role::where(function ($q) {
                $q->where('company_id', 1)->orWhereNull('company_id');
            })->where('name', $normalized)->where('guard_name', 'web')->with('permissions')->first();

            if ($holdingRole && $holdingRole->permissions->isNotEmpty()) {
                $perms = $holdingRole->permissions->pluck('name')->all();
            } else {
                // Khusus gabungan umum seperti 'hrd & finance'
                if ($normalized === 'hrd & finance') {
                    $presets = PermissionRegistry::getDefaultRolePresets();
                    $perms = array_values(array_unique(array_merge(
                        $presets['hrd'] ?? [],
                        $presets['finance'] ?? []
                    )));
                } else {
                    $presets = PermissionRegistry::getDefaultRolePresets();
                    $presetKey = self::resolvePresetKey($normalized, $presets);
                    if ($presetKey && isset($presets[$presetKey])) {
                        $perms = $presets[$presetKey];
                    }
                }
            }
        }

        if ($isMitra && !empty($perms)) {
            $perms = $company
                ? self::filterPermissionsForCompany($company, $perms, $normalized)
                : ($normalized === self::OWNER_MITRA_ROLE
                    ? array_values(array_diff($perms, ['menu_data_masking']))
                    : array_values(array_diff($perms, self::HOLDING_ONLY_PERMISSIONS)));
        }

        return array_values(array_unique($perms));
    }

    /**
     * Ambil atau buat role untuk company target lengkap dengan izin default-nya.
     *
     * Jika $backfillIfEmptyUncustomized = true dan role sudah ada tetapi masih 0 izin
     * serta belum dikunci admin (permissions_customized_at = null), izin default akan diisi otomatis.
     */
    public static function findOrProvisionRole(
        int $companyId,
        string $roleName,
        bool $backfillIfEmptyUncustomized = true
    ): Role {
        $normalized = strtolower(trim($roleName)) ?: 'cs';

        $permTable = config('permission.table_names.permissions', 'permissions');
        $pivotTable = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $hasPermissionTables = Schema::hasTable($permTable) && Schema::hasTable($pivotTable);

        if ($hasPermissionTables) {
            self::syncMissingPermissions();
        }

        $role = Role::where(function ($q) use ($companyId) {
            if ($companyId === 1) {
                $q->where('company_id', 1)->orWhereNull('company_id');
            } else {
                $q->where('company_id', $companyId);
            }
        })->whereRaw('LOWER(TRIM(name)) = ?', [$normalized])->where('guard_name', 'web')->first();

        $shouldSeed = false;
        if (!$role) {
            $role = Role::create([
                'company_id' => $companyId,
                'name' => $normalized,
                'guard_name' => 'web',
            ]);
            $shouldSeed = $hasPermissionTables;
        } elseif ($hasPermissionTables && $backfillIfEmptyUncustomized) {
            $hasLockCol = Schema::hasColumn(config('permission.table_names.roles', 'roles'), 'permissions_customized_at');
            $isCustomized = $hasLockCol && !empty($role->permissions_customized_at);
            if (!$isCustomized && DB::table($pivotTable)->where('role_id', $role->id)->count() === 0) {
                $shouldSeed = true;
            }
        }

        if ($shouldSeed && $hasPermissionTables) {
            $defaultPerms = self::resolveDefaultPermissionsForRole($normalized, $companyId);
            if (!empty($defaultPerms)) {
                $permIds = Permission::where('guard_name', 'web')
                    ->whereIn('name', $defaultPerms)
                    ->pluck('id')
                    ->all();
                if (!empty($permIds)) {
                    DB::table($pivotTable)->where('role_id', $role->id)->delete();
                    $rows = array_map(fn ($pid) => [
                        'permission_id' => (int) $pid,
                        'role_id' => $role->id,
                    ], array_values(array_unique($permIds)));
                    foreach (array_chunk($rows, 500) as $chunk) {
                        DB::table($pivotTable)->insert($chunk);
                    }
                    app(PermissionRegistrar::class)->forgetCachedPermissions();
                    Cache::put('inertia_rbac_ver', time(), 86400);
                }
            }
        }

        return $role;
    }

    /**
     * Pastikan seluruh role standar (admin + role karyawan/operasional) tersedia dan memiliki
     * izin default yang aman untuk perusahaan Mitra terkait.
     */
    public static function seedAllDefaultRolesForCompany(int $companyId, bool $backfillEmptyUncustomized = false): void
    {
        if ($companyId <= 1 && !self::isMitraCompany($companyId)) {
            return;
        }

        $permTable = config('permission.table_names.permissions', 'permissions');
        $pivotTable = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        if (!Schema::hasTable($permTable) || !Schema::hasTable($pivotTable)) {
            return;
        }

        self::syncMissingPermissions();

        $holdingRoles = Role::where(function ($q) {
            $q->where('company_id', 1)->orWhereNull('company_id');
        })->with('permissions')->get();

        $holdingMap = [];
        foreach ($holdingRoles as $hr) {
            $holdingMap[strtolower(trim($hr->name))] = $hr;
        }

        $allRoleNames = self::MITRA_CORE_ROLES;

        $existingRoles = Role::where('company_id', $companyId)
            ->where('guard_name', 'web')
            ->with('permissions')
            ->get()
            ->keyBy(fn ($r) => strtolower(trim($r->name)));

        $validAllPerms = Permission::where('guard_name', 'web')->pluck('id', 'name')->all();
        $hasLockCol = Schema::hasColumn(config('permission.table_names.roles', 'roles'), 'permissions_customized_at');
        $pivotTable = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $changed = false;
        $pivotRows = [];

        foreach ($allRoleNames as $roleName) {
            if (in_array($roleName, ['super admin', 'superadmin', 'super-admin'], true)) {
                continue;
            }

            $existing = $existingRoles->get($roleName);
            $isCustomized = $existing && $hasLockCol && !empty($existing->permissions_customized_at);

            if ($existing && (!$backfillEmptyUncustomized || $isCustomized || $existing->permissions->isNotEmpty())) {
                continue;
            }

            $targetRole = $existing ?: Role::create([
                'company_id' => $companyId,
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $resolved = self::resolveDefaultPermissionsForRole($roleName, $companyId, $holdingMap);
            $permIds = [];
            foreach ($resolved as $pName) {
                if (isset($validAllPerms[$pName])) {
                    $permIds[] = (int) $validAllPerms[$pName];
                }
            }
            $permIds = array_values(array_unique($permIds));

            if ($existing) {
                DB::table($pivotTable)->where('role_id', $targetRole->id)->delete();
            }
            foreach ($permIds as $pId) {
                $pivotRows[] = [
                    'permission_id' => $pId,
                    'role_id' => $targetRole->id,
                ];
            }
            $changed = true;
        }

        if (!empty($pivotRows)) {
            foreach (array_chunk($pivotRows, 500) as $chunk) {
                DB::table($pivotTable)->insert($chunk);
            }
        }

        // Sanitasi: pastikan seluruh role milik Mitra hanya berisi izin yang aktif di Preset Profil Operasional Mitra
        $company = self::resolveCompany($companyId);
        if (self::isMitraCompany($companyId)) {
            $mitraRoles = Role::where('company_id', $companyId)->with('permissions')->get();
            foreach ($mitraRoles as $mr) {
                $disallowedIds = [];
                foreach ($mr->permissions as $p) {
                    $allowed = $company
                        ? self::isPermissionAllowedForCompany($company, $p->name, $mr->name)
                        : (strtolower(trim((string) $mr->name)) === self::OWNER_MITRA_ROLE
                            ? $p->name !== 'menu_data_masking'
                            : !in_array($p->name, self::HOLDING_ONLY_PERMISSIONS, true));
                    if (!$allowed) {
                        $disallowedIds[] = $p->id;
                    }
                }
                if (!empty($disallowedIds)) {
                    DB::table($pivotTable)
                        ->where('role_id', $mr->id)
                        ->whereIn('permission_id', $disallowedIds)
                        ->delete();
                    $changed = true;
                }
            }

            if (self::pruneUnusedHoldingClonedRolesForCompany($companyId)) {
                $changed = true;
            }
        }

        if ($changed) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Cache::put('inertia_rbac_ver', time(), 86400);
        }
    }

    /**
     * Bersihkan role kloningan Holding yang tidak terpakai pada perusahaan Mitra:
     * hanya menghapus role non-inti yang belum dikustomisasi manual oleh admin,
     * belum memiliki user, dan tidak cocok dengan nama jabatan karyawan Mitra tersebut.
     */
    public static function pruneUnusedHoldingClonedRolesForCompany(int $companyId): bool
    {
        if (!self::isMitraCompany($companyId)) {
            return false;
        }

        $rolesTable = config('permission.table_names.roles', 'roles');
        $pivotTable = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $modelRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        if (!Schema::hasTable($rolesTable)) {
            return false;
        }

        $hasLockCol = Schema::hasColumn($rolesTable, 'permissions_customized_at');

        $usedByUsersLower = Schema::hasTable('users')
            ? DB::table('users')
                ->where('company_id', $companyId)
                ->whereNotNull('role')
                ->pluck('role')
                ->map(fn ($r) => strtolower(trim((string) $r)))
                ->filter()
                ->unique()
                ->all()
            : [];

        $usedByModelRolesIds = Schema::hasTable($modelRolesTable)
            ? DB::table($modelRolesTable)
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all()
            : [];

        $positionNamesLower = Schema::hasTable('positions')
            ? DB::table('positions')
                ->where('company_id', $companyId)
                ->pluck('name')
                ->map(fn ($p) => strtolower(trim((string) $p)))
                ->filter()
                ->unique()
                ->all()
            : [];

        $mitraRoles = Role::where('company_id', $companyId)
            ->where('guard_name', 'web')
            ->get();

        $pruned = false;
        foreach ($mitraRoles as $role) {
            $nameLower = strtolower(trim((string) $role->name));
            if (in_array($nameLower, self::MITRA_CORE_ROLES, true)) {
                continue;
            }
            if ($hasLockCol && !empty($role->permissions_customized_at)) {
                continue;
            }
            if (in_array($nameLower, $usedByUsersLower, true)) {
                continue;
            }
            if (in_array((int) $role->id, $usedByModelRolesIds, true)) {
                continue;
            }
            if (in_array($nameLower, $positionNamesLower, true)) {
                continue;
            }

            if (Schema::hasTable($pivotTable)) {
                DB::table($pivotTable)->where('role_id', $role->id)->delete();
            }
            $role->delete();
            $pruned = true;
        }

        return $pruned;
    }

    /**
     * Selaraskan seluruh role karyawan Mitra mengikuti Preset Profil Operasional (allowed_modules & features) saat ini.
     * Role yang belum dikustomisasi manual oleh admin diperbarui penuh sesuai modul/fitur baru;
     * role yang sudah dikustomisasi tetap dijaga pilihannya, hanya izin modul yang dinonaktifkan yang dibersihkan.
     */
    public static function syncRolesToCompanyOperationalPreset(int $companyId): void
    {
        if ($companyId <= 1 && !self::isMitraCompany($companyId)) {
            return;
        }

        $permTable = config('permission.table_names.permissions', 'permissions');
        $pivotTable = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        if (!Schema::hasTable($permTable) || !Schema::hasTable($pivotTable) || !Schema::hasTable(config('permission.table_names.roles', 'roles'))) {
            return;
        }

        self::syncMissingPermissions();
        self::seedAllDefaultRolesForCompany($companyId, false);

        $company = self::resolveCompany($companyId);
        if (!$company || $company->is_holding) {
            return;
        }

        $holdingRoles = Role::where(function ($q) {
            $q->where('company_id', 1)->orWhereNull('company_id');
        })->with('permissions')->get();

        $holdingMap = [];
        foreach ($holdingRoles as $hr) {
            $holdingMap[strtolower(trim($hr->name))] = $hr;
        }

        $validAllPerms = Permission::where('guard_name', 'web')->pluck('id', 'name')->all();
        $hasLockCol = Schema::hasColumn(config('permission.table_names.roles', 'roles'), 'permissions_customized_at');

        $mitraRoles = Role::where('company_id', $companyId)
            ->where('guard_name', 'web')
            ->with('permissions')
            ->get();

        $changed = false;
        foreach ($mitraRoles as $role) {
            $roleName = strtolower(trim($role->name));
            $isCustomized = $hasLockCol && !empty($role->permissions_customized_at);

            if (!$isCustomized) {
                $resolved = self::resolveDefaultPermissionsForRole($roleName, $companyId, $holdingMap);
                $wantIds = [];
                foreach ($resolved as $pName) {
                    if (isset($validAllPerms[$pName])) {
                        $wantIds[] = (int) $validAllPerms[$pName];
                    }
                }
                $wantIds = array_values(array_unique($wantIds));
                $currentIds = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                sort($wantIds);
                sort($currentIds);

                if ($wantIds !== $currentIds) {
                    DB::table($pivotTable)->where('role_id', $role->id)->delete();
                    if (!empty($wantIds)) {
                        $rows = array_map(fn ($pid) => ['permission_id' => $pid, 'role_id' => $role->id], $wantIds);
                        foreach (array_chunk($rows, 500) as $chunk) {
                            DB::table($pivotTable)->insert($chunk);
                        }
                    }
                    $changed = true;
                }
            } else {
                $disallowedIds = [];
                foreach ($role->permissions as $p) {
                    if (!self::isPermissionAllowedForCompany($company, $p->name, $roleName)) {
                        $disallowedIds[] = (int) $p->id;
                    }
                }
                if (!empty($disallowedIds)) {
                    DB::table($pivotTable)
                        ->where('role_id', $role->id)
                        ->whereIn('permission_id', $disallowedIds)
                        ->delete();
                    $changed = true;
                }
            }
        }

        if ($changed) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Cache::put('inertia_rbac_ver', time(), 86400);
        }
    }

    /**
     * Pastikan 5 divisi/jabatan standar (Admin / CS, Collector, Teknisi, NOC, Finance) beserta
     * role & izin default-nya tersedia pada tabel positions dan roles perusahaan target.
     */
    public static function seedDefaultPositionsForCompany(int $companyId): void
    {
        if (Schema::hasTable('positions')) {
            $existingLower = \App\Models\Position::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->pluck('name')
                ->map(fn ($n) => strtolower(trim((string) $n)))
                ->all();

            foreach (self::DEFAULT_CORE_POSITIONS as $pos) {
                $targetLower = strtolower(trim($pos['name']));
                if (!in_array($targetLower, $existingLower, true)) {
                    \App\Models\Position::withoutGlobalScopes()->create([
                        'company_id' => $companyId,
                        'name' => $pos['name'],
                        'department' => $pos['department'],
                        'description' => $pos['description'],
                    ]);
                    $existingLower[] = $targetLower;
                }
            }
        }

        if (Schema::hasTable(config('permission.table_names.roles', 'roles'))) {
            foreach (self::DEFAULT_CORE_POSITIONS as $pos) {
                self::findOrProvisionRole($companyId, $pos['role'], true);
            }
        }
    }
}
