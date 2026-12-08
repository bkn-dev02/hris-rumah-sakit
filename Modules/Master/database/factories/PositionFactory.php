<?php

namespace Modules\Master\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Master\Models\Position;

class PositionFactory extends Factory
{
    protected $model = Position::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->jobTitle(),
            'code' => strtoupper(fake()->unique()->bothify('POS-###')),
            'level' => fake()->numberBetween(1, 5),
            'is_active' => true,
        ];
    }
}
