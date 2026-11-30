<?php

namespace Tests\Unit;

use App\Models\Area;
use App\Models\Employee;
use PHPUnit\Framework\TestCase;

class EmployeeAttendanceAreaTest extends TestCase
{
    public function test_loaded_single_area_is_reused_for_attendance_label(): void
    {
        $employee = (new Employee())->forceFill(['area_id' => 7]);
        $employee->setRelation('area', (new Area())->forceFill(['id' => 7, 'name' => 'BC 3']));

        $this->assertSame('BC 3', $employee->allowed_attendance_areas_text);
    }

    public function test_employee_without_attendance_area_remains_unrestricted(): void
    {
        $employee = new Employee();

        $this->assertSame('Bebas Semua Area', $employee->allowed_attendance_areas_text);
    }
}
