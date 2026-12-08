<?php

namespace Modules\Master\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Master\Models\Employee;
use Modules\Security\Models\User;

class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        $name = fake()->name();

        return [
            'user_id' => User::factory(),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999999),
            'employee_number' => strtoupper(fake()->unique()->bothify('EMP-####')),
            'name' => $name,
            'gender' => fake()->randomElement(['male', 'female']),
            'place_of_birth' => 'Bandung',
            'date_of_birth' => '1995-01-01',
            'hire_date' => '2020-01-01',
            'employment_status_id' => EmploymentStatusFactory::new(),
            'is_active' => true,
        ];
    }
}
