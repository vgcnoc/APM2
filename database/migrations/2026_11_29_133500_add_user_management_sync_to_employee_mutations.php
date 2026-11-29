<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 1. Tambahkan kolom perubahan Role & Status Akun Manajemen User pada tabel employee_mutations.
     * 2. Centang hak akses Perubahan Manajemen User & Surat Mutasi HANYA untuk role 'hrd & finance' (serta admin).
     */
    public function up(): void
    {
        if (Schema::hasTable('employee_mutations')) {
            Schema::table('employee_mutations', function (Blueprint $table) {
                if (!Schema::hasColumn('employee_mutations', 'old_user_role')) {
                    $table->string('old_user_role', 60)->nullable()->after('old_employee_type');
                }
                if (!Schema::hasColumn('employee_mutations', 'new_user_role')) {
                    $table->string('new_user_role', 60)->nullable()->after('new_employee_type');
                }
                if (!Schema::hasColumn('employee_mutations', 'old_user_is_active')) {
                    $table->boolean('old_user_is_active')->default(true)->after('old_user_role');
                }
                if (!Schema::hasColumn('employee_mutations', 'new_user_is_active')) {
                    $table->boolean('new_user_is_active')->default(true)->after('new_user_role');
                }
            });
        }

        $permissionsToSync = [
            'menu_hr_mutations',
            'hr_mutations_card_stats',
            'hr_mutations_filter',
            'hr_mutations_create',
            'hr_mutations_edit',
            'hr_mutations_print',
            'hr_mutations_sign',
            'hr_mutations_delete',
            'hr_mutations_sync_user',
            'menu_users',
            'users_card_stats',
            'users_filter_role',
            'users_create',
            'users_edit',
            'users_delete',
            'users_assign_role',
        ];

        foreach ($permissionsToSync as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
        }

        // Centang hak akses HANYA untuk role 'hrd & finance' (serta superadmin 'admin')
        $allRoles = Role::where('guard_name', 'web')->get();
        foreach ($allRoles as $role) {
            $roleLower = strtolower(trim($role->name));
            if (in_array($roleLower, ['hrd & finance', 'admin'], true)) {
                $role->givePermissionTo($permissionsToSync);
            } else {
                $role->revokePermissionTo($permissionsToSync);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Cache::forget('spatie.permission.cache');
        Cache::put('inertia_rbac_ver', time(), 86400);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('employee_mutations')) {
            Schema::table('employee_mutations', function (Blueprint $table) {
                $cols = array_filter(
                    ['old_user_role', 'new_user_role', 'old_user_is_active', 'new_user_is_active'],
                    fn($c) => Schema::hasColumn('employee_mutations', $c)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
