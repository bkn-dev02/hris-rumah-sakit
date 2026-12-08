<?php

namespace Modules\Master\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Master\Models\EmploymentStatus;

class EmploymentStatusFactory extends Factory
{
    protected $model = EmploymentStatus::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'code' => fake()->unique()->bothify('ES-###'),
            'is_active' => true,
        ];
    }
}
