<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Inertia\Inertia;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public static array $holdingOnlyPermissions = \App\Services\MitraRoleDefaultsService::HOLDING_ONLY_PERMISSIONS;

    /**
     * Master list of all permissions grouped by module.
     * Categorized by 5 types: menu, card, tab, filter, button, feature.
     */
    public static function getPermissionRegistry(bool $isMitra = false, ?\App\Models\Company $company = null): array
    {
        $groups = \App\Support\PermissionRegistry::get();
        if ($isMitra) {
            $company ??= \App\Models\Company::find(\App\Models\Role::resolveActiveCompanyId());
            if ($company && !$company->is_holding) {
                return \App\Services\MitraRoleDefaultsService::filterGroupsForCompany($groups, $company);
            }

            $holdingOnlyGroups = ['Privasi & Target Omset'];
            $holdingOnlyPermissions = \App\Services\MitraRoleDefaultsService::STRICT_HOLDING_ONLY_PERMISSIONS;

            $groups = array_values(array_filter($groups, function ($group) use ($holdingOnlyGroups) {
                if (in_array($group['group'] ?? '', $holdingOnlyGroups, true)) {
                    return false;
                }
                if (($group['menu_parent'] ?? '') === 'menu_data_masking') {
                    return false;
                }
                return true;
            }));

            foreach ($groups as &$grp) {
                if (!empty($grp['permissions'])) {
                    $grp['permissions'] = array_values(array_filter($grp['permissions'], function ($p) use ($holdingOnlyPermissions) {
                        return !in_array($p['name'] ?? '', $holdingOnlyPermissions, true);
                    }));
                }
            }
            unset($grp);
        }
        return $groups;
    }

    /**
     * Ensure all permissions from registry exist in DB efficiently in bulk.
     */
    public function syncPermissionsToDb(): void
    {
        \App\Services\MitraRoleDefaultsService::syncMissingPermissions();
    }

    /**
     * Tandai role sebagai "sudah dikonfigurasi admin" agar tidak pernah ditimpa ulang
     * oleh permissions:sync / seeder saat deploy atau update menu.
     */
    private function markRoleCustomized(Role $role): void
    {
        try {
            $table = config('permission.table_names.roles', 'roles');
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'permissions_customized_at')) {
                \Illuminate\Support\Facades\DB::table($table)
                    ->where('id', $role->id)
                    ->update(['permissions_customized_at' => now()]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal menandai role customized: ' . $e->getMessage());
        }
    }

    /**
     * Pastikan hanya Super Admin Holding Pusat atau Owner / Full Mitra (role 'owner mitra')
     * yang dapat mengakses menu Role & Akses (Admin Mitra biasa & karyawan Mitra diblokir 403).
     */
    protected function ensureHoldingRoleManagementAccess(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        $homeCompanyId = (int) ($user->company_id ?: 1);
        $homeCompany = \App\Models\Company::findSafe($homeCompanyId);
        $isHomeHolding = $homeCompanyId === 1 || ($homeCompany && $homeCompany->is_holding);

        if ($isHomeHolding) {
            return;
        }

        if (method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra()) {
            return;
        }

        abort(403, 'Akses menu Role & Akses hanya diperuntukkan bagi Super Admin Holding Pusat atau Owner / Full Mitra.');
    }

    public function index(Request $request)
    {
        $this->ensureHoldingRoleManagementAccess();
        // Auto-sync permissions to DB dibatasi maks 1x per 5 menit agar buka menu Role & Akses cepat
        if (\Illuminate\Support\Facades\Cache::add('roles_sync_perms_lock_v1', 1, 300)) {
            $this->syncPermissionsToDb();
        }

        $cId = Role::resolveActiveCompanyId();
        $activeComp = \App\Models\Company::find($cId);
        $isMitra = $cId > 1 || ($activeComp && !$activeComp->is_holding);

        // Jika perusahaan aktif adalah Mitra (bukan Holding 1), pastikan seluruh role standar & izin default tersedia dan aman
        if ($isMitra) {
            \App\Services\MitraRoleDefaultsService::seedAllDefaultRolesForCompany($cId, false);
        }

        $roles = Role::forCurrentCompany()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(function ($role) use ($cId, $isMitra, $activeComp) {
                $perms = $role->permissions->pluck('name')->toArray();
                if ($isMitra) {
                    $perms = $activeComp
                        ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $perms, $role->name)
                        : (strtolower(trim((string) $role->name)) === \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE
                            ? array_values(array_diff($perms, ['menu_data_masking']))
                            : array_values(array_diff($perms, self::$holdingOnlyPermissions)));
                }
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'permissions' => $perms,
                    'users_count' => $role->users()->where(function ($uq) use ($cId) {
                        if ($cId === 1) {
                            $uq->where('users.company_id', 1)->orWhereNull('users.company_id');
                        } else {
                            $uq->where('users.company_id', $cId);
                        }
                    })->count(),
                ];
            });

        $rawPresets = \App\Support\PermissionRegistry::getDefaultRolePresets();
        $filteredPresets = $isMitra && $activeComp
            ? array_map(
                fn ($pList) => \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $pList),
                $rawPresets
            )
            : $rawPresets;

        return Inertia::render('Settings/Roles/Index', [
            'roles' => $roles,
            'permissionGroups' => $this->getPermissionRegistry($isMitra, $activeComp),
            'rolePresets' => $filteredPresets,
            'positions' => \App\Models\Position::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureHoldingRoleManagementAccess();
        $this->syncPermissionsToDb();
        $request->merge(['name' => strtolower(trim($request->name))]);
        $cId = Role::resolveActiveCompanyId();
        $activeComp = \App\Models\Company::find($cId);
        $isMitra = $cId > 1 || ($activeComp && !$activeComp->is_holding);

        $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')->where(function ($q) use ($cId) {
                    if ($cId === 1) {
                        $q->where(fn($sub) => $sub->where('company_id', 1)->orWhereNull('company_id'));
                    } else {
                        $q->where('company_id', $cId);
                    }
                }),
            ],
            'permissions' => 'array',
        ]);

        $role = Role::create([
            'company_id' => $cId,
            'name' => $request->name,
            'guard_name' => 'web',
        ]);

        if ($request->has('permissions') && is_array($request->permissions)) {
            $perms = $request->permissions;
            if ($isMitra) {
                $perms = $activeComp
                    ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $perms)
                    : array_values(array_diff($perms, self::$holdingOnlyPermissions));
            }
            $role->syncPermissions($perms);
        }
        $this->markRoleCustomized($role);

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        return redirect()->back()->with('success', "Role '{$role->name}' berhasil ditambahkan.");
    }

    public function update(Request $request, Role $role)
    {
        $this->ensureHoldingRoleManagementAccess();
        $this->syncPermissionsToDb();
        $request->merge(['name' => strtolower(trim($request->name))]);
        $cId = Role::resolveActiveCompanyId();
        $activeComp = \App\Models\Company::find($cId);
        $isMitra = $cId > 1 || ($activeComp && !$activeComp->is_holding);

        // Validasi kepemilikan role
        if ($cId === 1) {
            if ($role->company_id && $role->company_id !== 1) {
                abort(403, 'Role ini bukan milik Pusat.');
            }
        } else {
            if ($role->company_id !== $cId) {
                abort(403, 'Role ini bukan milik perusahaan Anda.');
            }
        }

        $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')->where(function ($q) use ($cId) {
                    if ($cId === 1) {
                        $q->where(fn($sub) => $sub->where('company_id', 1)->orWhereNull('company_id'));
                    } else {
                        $q->where('company_id', $cId);
                    }
                })->ignore($role->id),
            ],
            'permissions' => 'array',
        ]);

        if (in_array(strtolower($role->name), ['admin', \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE], true)) {
            $lockedName = strtolower($role->name);
            if ($request->name !== $lockedName) {
                return redirect()->back()->with('error', 'Nama role ' . ucwords($lockedName) . ' tidak dapat diubah.');
            }
            $allPerms = Permission::where('guard_name', 'web')->pluck('name')->toArray();
            if ($isMitra) {
                $allPerms = $activeComp
                    ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $allPerms, $lockedName)
                    : ($lockedName === \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE
                        ? array_values(array_diff($allPerms, \App\Services\MitraRoleDefaultsService::STRICT_HOLDING_ONLY_PERMISSIONS))
                        : array_values(array_diff($allPerms, self::$holdingOnlyPermissions)));
            }
            $role->syncPermissions($allPerms);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);
            return redirect()->back()->with('success', 'Role ' . ucwords($lockedName) . ' terkunci permanen dengan akses penuh sesuai preset.');
        }

        $oldRoleName = strtolower(trim((string) $role->name));
        $newRoleName = trim((string) $request->name);
        $role->update(['name' => $newRoleName]);

        if ($oldRoleName !== strtolower($newRoleName)) {
            $role->users()
                ->whereRaw('LOWER(TRIM(role)) = ?', [$oldRoleName])
                ->update(['role' => strtolower($newRoleName)]);
        }

        // PENTING: hanya sinkronkan izin jika payload benar-benar mengirim daftar izin.
        if ($request->exists('permissions') && is_array($request->input('permissions'))) {
            $perms = $request->input('permissions');
            if ($isMitra) {
                $perms = $activeComp
                    ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $perms)
                    : array_values(array_diff($perms, self::$holdingOnlyPermissions));
            }
            $role->syncPermissions($perms);
            $this->markRoleCustomized($role);
        }

        // Clear permission cache
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        return redirect()->back()->with('success', "Role '{$role->name}' berhasil diperbarui.");
    }

    public function clone(Request $request, Role $role)
    {
        $this->ensureHoldingRoleManagementAccess();
        $request->validate([
            'name' => 'required|string|max:100',
        ]);

        $targetName = strtolower(trim($request->name));
        $cId = Role::resolveActiveCompanyId();
        $activeComp = \App\Models\Company::find($cId);
        $isMitra = $cId > 1 || ($activeComp && !$activeComp->is_holding);

        $roleCompanyId = (int) ($role->company_id ?: 1);
        if ($roleCompanyId !== $cId) {
            abort(403, 'Anda tidak dapat menduplikasi role milik perusahaan lain.');
        }

        if ($targetName === strtolower($role->name)) {
            return redirect()->back()->with('error', "Nama role tujuan tidak boleh sama persis dengan role sumber.");
        }

        // Proteksi: Role Super Admin & Owner Mitra tidak boleh ditimpa
        if (in_array($targetName, ['admin', 'owner mitra', 'super admin', 'superadmin'], true)) {
            return redirect()->back()->with('error', "Role Admin / Owner Mitra tidak dapat ditimpa melalui duplikasi.");
        }

        // Jika sumber adalah Admin/Super Admin, pastikan menduplikasi seluruh 704 izin
        if (in_array(strtolower($role->name), ['admin', 'super admin', 'superadmin'], true)) {
            $sourcePermissions = \App\Support\PermissionRegistry::allNames();
        } else {
            $sourcePermissions = $role->permissions->pluck('name')->toArray();
        }

        if ($isMitra) {
            $sourcePermissions = $activeComp
                ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $sourcePermissions)
                : array_values(array_diff($sourcePermissions, self::$holdingOnlyPermissions));
        }

        $existingRole = Role::where(function ($q) use ($cId) {
            if ($cId === 1) {
                $q->where('company_id', 1)->orWhereNull('company_id');
            } else {
                $q->where('company_id', $cId);
            }
        })->where('name', $targetName)->first();

        if ($existingRole) {
            $existingRole->syncPermissions($sourcePermissions);
            $this->markRoleCustomized($existingRole);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

            return redirect()->back()->with('success', "Seluruh izin (" . count($sourcePermissions) . " izin) dari role '{$role->name}' berhasil disalin ke role '{$existingRole->name}'.");
        }

        $newRole = Role::create([
            'company_id' => $cId,
            'name' => $targetName,
            'guard_name' => 'web',
        ]);
        $newRole->syncPermissions($sourcePermissions);
        $this->markRoleCustomized($newRole);

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        return redirect()->back()->with('success', "Role baru '{$newRole->name}' berhasil dibuat dan seluruh izin dari '{$role->name}' berhasil diduplikasi.");
    }

    public function applyPreset(Request $request, Role $role)
    {
        $this->ensureHoldingRoleManagementAccess();
        $cId = Role::resolveActiveCompanyId();
        if ($cId === 1) {
            if ($role->company_id && $role->company_id !== 1) {
                abort(403, 'Role ini bukan milik Pusat.');
            }
        } else {
            if ($role->company_id !== $cId) {
                abort(403, 'Role ini bukan milik perusahaan Anda.');
            }
        }

        $presets = \App\Support\PermissionRegistry::getDefaultRolePresets();
        $presetKey = \App\Services\MitraRoleDefaultsService::resolvePresetKey(
            (string) $request->input('preset', $role->name),
            $presets
        ) ?? strtolower(trim((string) $request->input('preset', $role->name)));

        if (!isset($presets[$presetKey])) {
            return redirect()->back()->with('error', "Template preset untuk '{$presetKey}' tidak ditemukan.");
        }

        $activeComp = \App\Models\Company::find($cId);
        $isMitra = $cId > 1 || ($activeComp && !$activeComp->is_holding);

        $permissions = $presets[$presetKey];
        if (in_array(strtolower($role->name), ['admin', 'owner mitra', 'super admin', 'superadmin'], true)) {
            $allPerms = Permission::where('guard_name', 'web')->pluck('name')->toArray();
            if ($isMitra) {
                $allPerms = $activeComp
                    ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $allPerms, $role->name)
                    : (strtolower($role->name) === \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE
                        ? array_values(array_diff($allPerms, \App\Services\MitraRoleDefaultsService::STRICT_HOLDING_ONLY_PERMISSIONS))
                        : array_values(array_diff($allPerms, self::$holdingOnlyPermissions)));
            }
            $role->syncPermissions($allPerms);
        } else {
            if ($isMitra) {
                $permissions = $activeComp
                    ? \App\Services\MitraRoleDefaultsService::filterPermissionsForCompany($activeComp, $permissions)
                    : array_values(array_diff($permissions, self::$holdingOnlyPermissions));
            }
            $role->syncPermissions($permissions);
            $this->markRoleCustomized($role);

            // Samakan teknisi-2 dengan teknisi secara otomatis jika di company yang sama
            if ($role->name === 'teknisi') {
                $t2 = Role::where(function ($q) use ($cId) {
                    if ($cId === 1) {
                        $q->where('company_id', 1)->orWhereNull('company_id');
                    } else {
                        $q->where('company_id', $cId);
                    }
                })->where('name', 'teknisi-2')->first();
                if ($t2) {
                    $t2->syncPermissions($permissions);
                    $this->markRoleCustomized($t2);
                }
            } elseif ($role->name === 'teknisi-2') {
                $t = Role::where(function ($q) use ($cId) {
                    if ($cId === 1) {
                        $q->where('company_id', 1)->orWhereNull('company_id');
                    } else {
                        $q->where('company_id', $cId);
                    }
                })->where('name', 'teknisi')->first();
                if ($t) {
                    $t->syncPermissions($permissions);
                    $this->markRoleCustomized($t);
                }
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        return redirect()->back()->with('success', "Template preset '{$presetKey}' berhasil diterapkan ke role '{$role->name}' (" . count($permissions) . " izin).");
    }

    public function destroy(Role $role)
    {
        $this->ensureHoldingRoleManagementAccess();
        $cId = Role::resolveActiveCompanyId();
        if ($cId === 1) {
            if ($role->company_id && $role->company_id !== 1) {
                abort(403, 'Role ini bukan milik Pusat.');
            }
        } else {
            if ($role->company_id !== $cId) {
                abort(403, 'Role ini bukan milik perusahaan Anda.');
            }
        }

        if (in_array(strtolower($role->name), ['admin', 'owner mitra', 'super admin', 'superadmin'], true)) {
            return redirect()->back()->with('error', 'Role Admin / Owner Mitra tidak dapat dihapus demi keamanan sistem.');
        }

        $usersInThisCompany = $role->users()->where(function ($uq) use ($cId) {
            if ($cId === 1) {
                $uq->where('users.company_id', 1)->orWhereNull('users.company_id');
            } else {
                $uq->where('users.company_id', $cId);
            }
        })->count();

        if ($usersInThisCompany > 0) {
            return redirect()->back()->with('error', "Role '{$role->name}' masih digunakan oleh {$usersInThisCompany} user di perusahaan ini. Pindahkan user terlebih dahulu.");
        }

        $role->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        return redirect()->back()->with('success', "Role berhasil dihapus.");
    }
}
