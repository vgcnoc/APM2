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
     * Daftar izin khusus Holding (Pusat) yang tidak boleh diberikan ke role Mitra operasional.
     */
    public const HOLDING_ONLY_PERMISSIONS = [
        'menu_data_migration',
        'data_migration_template_download',
        'data_migration_dry_run',
        'data_migration_execute',
        'menu_data_masking',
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
        $perms = [];

        if (in_array($normalized, ['admin', 'super admin', 'superadmin', 'super-admin'], true)) {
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
            $perms = array_values(array_diff($perms, self::HOLDING_ONLY_PERMISSIONS));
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

        $presetKeys = array_map(
            fn ($k) => strtolower(trim((string) $k)),
            array_keys(PermissionRegistry::getDefaultRolePresets())
        );
        $allRoleNames = array_values(array_unique(array_filter(array_merge(array_keys($holdingMap), $presetKeys))));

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

        // Sanitasi: pastikan seluruh role milik Mitra bersih dari izin khusus Holding
        if (self::isMitraCompany($companyId)) {
            $mitraRoleIds = Role::where('company_id', $companyId)->pluck('id');
            if ($mitraRoleIds->isNotEmpty()) {
                $deleted = DB::table('role_has_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                    ->whereIn('role_has_permissions.role_id', $mitraRoleIds)
                    ->whereIn('permissions.name', self::HOLDING_ONLY_PERMISSIONS)
                    ->delete();
                if ($deleted > 0) {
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
