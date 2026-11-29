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
     * 1. Buat tabel employee_mutations untuk SK Mutasi Pegawai, Pemindahan Area/Wilayah, dan Perubahan Gaji.
     * 2. Daftarkan permissions Surat Mutasi Pegawai dan centang HANYA pada role 'hrd & finance' (serta admin).
     */
    public function up(): void
    {
        if (!Schema::hasTable('employee_mutations')) {
            Schema::create('employee_mutations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->nullable()->default(1)->index();
                $table->string('mutation_number', 100)->unique();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->nullable()->index();

                // Jenis Mutasi: area, salary, position, combined
                $table->string('mutation_type', 40)->default('combined')->index();
                $table->date('letter_date')->index();
                $table->date('effective_date')->index();

                // Snapshot Kondisi Sebelumnya (Lama)
                $table->unsignedBigInteger('old_area_id')->nullable();
                $table->string('old_area_name')->nullable();
                $table->json('old_allowed_areas')->nullable();
                $table->string('old_position')->nullable();
                $table->string('old_employee_type', 60)->nullable();
                $table->decimal('old_base_salary', 15, 2)->default(0);

                // Kondisi Baru (Setelah Mutasi)
                $table->unsignedBigInteger('new_area_id')->nullable();
                $table->string('new_area_name')->nullable();
                $table->json('new_allowed_areas')->nullable();
                $table->string('new_position')->nullable();
                $table->string('new_employee_type', 60)->nullable();
                $table->decimal('new_base_salary', 15, 2)->default(0);
                $table->decimal('salary_diff', 15, 2)->default(0);

                // Pertimbangan & Catatan SK
                $table->string('reason')->nullable();
                $table->text('considerations')->nullable();
                $table->text('decisions_notes')->nullable();

                // Status & Otorisasi
                $table->string('status', 30)->default('applied')->index(); // applied, cancelled
                $table->boolean('sync_to_employee')->default(true);
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->string('approver_name')->nullable();
                $table->string('approver_title')->nullable();
                $table->longText('approver_signature')->nullable();
                $table->timestamp('approver_signed_at')->nullable();
                $table->longText('employee_signature')->nullable();
                $table->timestamp('employee_signed_at')->nullable();

                $table->timestamps();
            });
        }

        // 2. Daftarkan 8 permissions Surat Mutasi Pegawai
        $mutationPermissions = [
            'menu_hr_mutations',
            'hr_mutations_card_stats',
            'hr_mutations_filter',
            'hr_mutations_create',
            'hr_mutations_edit',
            'hr_mutations_print',
            'hr_mutations_sign',
            'hr_mutations_delete',
        ];

        foreach ($mutationPermissions as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
        }

        // 3. Centang hak akses HANYA untuk role 'hrd & finance' (serta superadmin 'admin')
        $allRoles = Role::where('guard_name', 'web')->get();
        foreach ($allRoles as $role) {
            $roleLower = strtolower(trim($role->name));
            if (in_array($roleLower, ['hrd & finance', 'admin'], true)) {
                $role->givePermissionTo($mutationPermissions);
            } else {
                $role->revokePermissionTo($mutationPermissions);
            }
        }

        // 4. Reset cache Spatie Permission & Inertia RBAC version
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Cache::forget('spatie.permission.cache');
        Cache::put('inertia_rbac_ver', time(), 86400);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_mutations');
    }
};
