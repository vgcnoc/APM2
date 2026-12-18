<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DualRoleEmployeeAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['teknisi', 'maintenance', 'customer', 'reseller', 'toko', 'demo'] as $r) {
            Role::create(['company_id' => 1, 'name' => $r, 'guard_name' => 'web']);
        }
    }

    public function test_active_employee_with_dual_customer_or_reseller_role_is_included_in_for_assignment(): void
    {
        $riski = User::create([
            'company_id' => 1,
            'name' => 'Riski Maulana',
            'email' => 'riski@gmail.com',
            'phone' => '082249728854',
            'password' => bcrypt('secret'),
            'role' => 'teknisi',
            'is_active' => true,
        ]);
        $riski->assignRole(['teknisi', 'customer']);
        Employee::create([
            'company_id' => 1,
            'name' => 'Riski Maulana',
            'email' => 'riski@gmail.com',
            'phone' => '082249728854',
            'position' => 'Teknisi',
            'status' => 'active',
        ]);

        $sandi = User::create([
            'company_id' => 1,
            'name' => 'Sandi Permana Majid',
            'email' => 'sandi@gmail.com',
            'phone' => '081111111111',
            'password' => bcrypt('secret'),
            'role' => 'maintenance',
            'is_active' => true,
        ]);
        $sandi->assignRole(['maintenance', 'customer']);
        Employee::create([
            'company_id' => 1,
            'name' => 'Sandi Permana Majid',
            'email' => 'sandi@gmail.com',
            'phone' => '081111111111',
            'position' => 'Maintenance',
            'status' => 'active',
        ]);

        // Pure customer (must remain excluded even if a matching employee row exists)
        $pureCustomer = User::create([
            'company_id' => 1,
            'name' => 'Pelanggan Biasa',
            'email' => 'pelanggan@gmail.com',
            'password' => bcrypt('secret'),
            'role' => null,
            'is_active' => true,
        ]);
        $pureCustomer->assignRole(['customer']);
        Employee::create([
            'company_id' => 1,
            'name' => 'Pelanggan Biasa',
            'email' => 'pelanggan@gmail.com',
            'position' => 'Customer',
            'status' => 'active',
        ]);

        // Resigned dual-role employee (must remain excluded)
        $resigned = User::create([
            'company_id' => 1,
            'name' => 'Eks Teknisi',
            'email' => 'eks@gmail.com',
            'password' => bcrypt('secret'),
            'role' => 'teknisi',
            'is_active' => true,
        ]);
        $resigned->assignRole(['teknisi', 'customer']);
        Employee::create([
            'company_id' => 1,
            'name' => 'Eks Teknisi',
            'email' => 'eks@gmail.com',
            'position' => 'Teknisi',
            'status' => 'resigned',
        ]);

        // Demo account (must remain excluded)
        $demo = User::create([
            'company_id' => 1,
            'name' => 'Demo',
            'email' => 'demo@gmail.com',
            'password' => bcrypt('secret'),
            'role' => 'demo',
            'is_active' => true,
        ]);
        $demo->assignRole(['demo']);
        Employee::create([
            'company_id' => 1,
            'name' => 'Demo',
            'email' => 'demo@gmail.com',
            'position' => 'Demo',
            'status' => 'active',
        ]);

        $assignedIds = User::forAssignment()->pluck('id')->all();

        $this->assertContains($riski->id, $assignedIds);
        $this->assertContains($sandi->id, $assignedIds);
        $this->assertNotContains($pureCustomer->id, $assignedIds);
        $this->assertNotContains($resigned->id, $assignedIds);
        $this->assertNotContains($demo->id, $assignedIds);

        // PGK jadwal technician filter query should include Riski and Sandi
        $pgkTechNames = User::forAssignment()->where(function ($query) {
            $query->whereHas('roles', function ($q) {
                $q->whereIn('name', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
                  ->orWhere('name', 'like', '%teknisi%')
                  ->orWhere('name', 'like', '%serbu%');
            })
            ->orWhereIn('role', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
            ->orWhere('role', 'like', '%teknisi%')
            ->orWhere('role', 'like', '%serbu%');
        })->orderBy('name')->pluck('name')->all();

        $this->assertSame(['Riski Maulana', 'Sandi Permana Majid'], $pgkTechNames);
    }
}
