<?php

namespace Modules\Master\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Master\Models\EmployeePlacement;

class EmployeePlacementFactory extends Factory
{
    protected $model = EmployeePlacement::class;

    public function definition(): array
    {
        return [
            'employee_id' => EmployeeFactory::new(),
            'department_id' => DepartmentFactory::new(),
            'position_id' => PositionFactory::new(),
            'placement_type' => 'initial',
            'start_date' => '2020-01-01',
            'end_date' => null,
        ];
    }
}
