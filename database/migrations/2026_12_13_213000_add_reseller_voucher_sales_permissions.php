<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $newPermissions = [
            'menu_reseller_voucher_sales',
            'reseller_voucher_sales_export',
        ];

        foreach ($newPermissions as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
        }

        // Sementara tampilkan di akun HRD & Finance (semua company) + Admin / Super Admin.
        // Role lain dapat diaktifkan kapan saja oleh Super Admin di Pengaturan Role & Akses.
        $targetRoles = Role::where('guard_name', 'web')
            ->where(function ($q) {
                $q->whereRaw('LOWER(name) = ?', ['hrd & finance'])
                  ->orWhereRaw('LOWER(name) = ?', ['admin'])
                  ->orWhereRaw('LOWER(name) = ?', ['super admin'])
                  ->orWhereRaw('LOWER(name) = ?', ['superadmin']);
            })
            ->get();

        foreach ($targetRoles as $role) {
            $role->givePermissionTo($newPermissions);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        // No-op agar tidak mencabut konfigurasi role kustom yang sudah diatur admin
    }
};
