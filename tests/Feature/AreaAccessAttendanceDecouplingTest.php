<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\UserController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AreaAccessAttendanceDecouplingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');

        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('special_team_members');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('users');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('companies');

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_holding')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->default(1);
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('role')->default('cs');
            $table->string('job_position')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->json('accessible_areas')->nullable();
            $table->decimal('base_salary', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->default(1);
            $table->string('name');
            $table->string('iak_number')->nullable();
            $table->string('position')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->json('allowed_attendance_areas')->nullable();
            $table->boolean('attendance_required')->default(true);
            $table->date('join_date')->nullable();
            $table->date('resign_date')->nullable();
            $table->string('employee_type')->nullable();
            $table->decimal('base_salary', 15, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->text('address')->nullable();
            $table->string('photo')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Company::create(['id' => 1, 'name' => 'Pusat', 'is_holding' => true]);
        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'BC 2']);
        Area::create(['id' => 2, 'company_id' => 1, 'name' => 'BC 1']);
        Area::create(['id' => 3, 'company_id' => 1, 'name' => 'BC 3']);

        $admin = User::create([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@isp.local',
            'password' => bcrypt('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin);
        session(['active_company_id' => 1]);
    }

    public function test_updating_user_accessible_areas_does_not_change_employee_attendance_areas(): void
    {
        $user = User::create([
            'company_id' => 1,
            'name' => 'Herli Robiansyah',
            'email' => 'herli@gmail.com',
            'password' => bcrypt('password123'),
            'role' => 'koordinator wilayah',
            'area_id' => 2,
            'accessible_areas' => [],
            'is_active' => true,
        ]);

        $emp = Employee::create([
            'company_id' => 1,
            'name' => 'Herli Robiansyah',
            'email' => 'herli@gmail.com',
            'position' => 'Koordinator Wilayah',
            'area_id' => 2,
            'allowed_attendance_areas' => [2],
            'status' => 'active',
        ]);

        $controller = new UserController();
        $request = Request::create("/users/{$user->id}/update", 'POST', [
            'name' => 'Herli Robiansyah',
            'email' => 'herli@gmail.com',
            'role' => 'koordinator wilayah',
            'area_id' => null, // Global data view
            'accessible_areas' => [1, 2, 3],
            'is_active' => true,
        ]);

        $controller->update($request, $user->id);

        $user->refresh();
        $emp->refresh();

        $this->assertNull($user->area_id);
        $this->assertEquals([1, 2, 3], $user->accessible_areas);

        // Employee placement and attendance lock MUST remain strictly untouched
        $this->assertSame(2, (int) $emp->area_id);
        $this->assertEquals([2], $emp->allowed_attendance_areas);
        $this->assertEquals([2], $emp->getAllowedAttendanceAreaIds());
    }

    public function test_updating_employee_attendance_areas_does_not_overwrite_user_accessible_areas(): void
    {
        $user = User::create([
            'company_id' => 1,
            'name' => 'Herli Robiansyah',
            'email' => 'herli@gmail.com',
            'password' => bcrypt('password123'),
            'role' => 'koordinator wilayah',
            'area_id' => 2,
            'accessible_areas' => [1, 3],
            'is_active' => true,
        ]);

        $emp = Employee::create([
            'company_id' => 1,
            'name' => 'Herli Robiansyah',
            'email' => 'herli@gmail.com',
            'position' => 'Koordinator Wilayah',
            'area_id' => 2,
            'allowed_attendance_areas' => [2],
            'status' => 'active',
        ]);

        $controller = new EmployeeController();
        $request = Request::create("/employees/{$emp->id}", 'PUT', [
            'name' => 'Herli Robiansyah',
            'email' => 'herli@gmail.com',
            'position' => 'Koordinator Wilayah',
            'area_id' => 2,
            'allowed_attendance_areas' => [2, 1],
            'attendance_required' => true,
            'base_salary' => 3000000,
        ]);

        $controller->update($request, $emp);

        $user->refresh();
        $emp->refresh();

        // Employee attendance lock updated
        $this->assertEquals([2, 1], $emp->allowed_attendance_areas);
        // User multi-area data access MUST remain untouched
        $this->assertSame(2, (int) $user->area_id);
        $this->assertEquals([1, 3], $user->accessible_areas);
    }

    public function test_creating_user_with_multi_area_does_not_grant_multi_area_attendance_to_employee(): void
    {
        $controller = new UserController();
        $request = Request::create('/users', 'POST', [
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'password' => 'password123',
            'role' => 'koordinator wilayah',
            'area_id' => 2,
            'accessible_areas' => [1, 2, 3],
            'is_active' => true,
        ]);

        $controller->store($request);

        $user = User::where('email', 'budi@gmail.com')->firstOrFail();
        $emp = Employee::where('email', 'budi@gmail.com')->firstOrFail();

        $this->assertEquals([1, 2, 3], $user->accessible_areas);
        $this->assertSame(2, (int) $emp->area_id);
        $this->assertEquals([2], $emp->allowed_attendance_areas);
    }

    public function test_creating_employee_with_multi_attendance_areas_does_not_grant_multi_area_data_access_to_user(): void
    {
        $controller = new EmployeeController();
        $request = Request::create('/employees', 'POST', [
            'name' => 'Siti Aminah',
            'email' => 'siti@gmail.com',
            'position' => 'CS',
            'area_id' => 2,
            'allowed_attendance_areas' => [1, 2, 3],
            'attendance_required' => true,
            'base_salary' => 2000000,
        ]);

        $controller->store($request);

        $user = User::where('email', 'siti@gmail.com')->firstOrFail();
        $emp = Employee::where('email', 'siti@gmail.com')->firstOrFail();

        $this->assertEquals([1, 2, 3], $emp->allowed_attendance_areas);
        $this->assertSame(2, (int) $user->area_id);
        $this->assertEquals([], $user->accessible_areas);
    }
}
