<?php

namespace Modules\Master\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Master\Models\Employee;
use Modules\Security\Models\User;

class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'slug' => 'employee-'.fake()->unique()->numberBetween(1, 999999),
            'employee_number' => strtoupper(fake()->unique()->bothify('EMP-####')),
            'gender' => fake()->randomElement(['male', 'female']),
            'place_of_birth' => 'Bandung',
            'hire_date' => '2020-01-01',
            'employment_status_id' => EmploymentStatusFactory::new(),
            'is_active' => true,
        ];
    }
}
