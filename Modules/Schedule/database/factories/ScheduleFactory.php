<?php

namespace Modules\Schedule\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Schedule\Models\Schedule;

class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    public function definition(): array
    {
        return [
            'employee_id' => EmployeeFactory::new(),
            'date' => now()->toDateString(),
            'type' => 'kerja',
            'shift_id' => ShiftFactory::new(),
            'created_by' => null,
        ];
    }
}
