<?php

namespace Modules\Master\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Master\Models\Shift;

class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SH-###')),
            'name' => fake()->unique()->word(),
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'effective_date' => '2026-01-01',
            'end_date' => null,
            'is_active' => true,
        ];
    }
}
