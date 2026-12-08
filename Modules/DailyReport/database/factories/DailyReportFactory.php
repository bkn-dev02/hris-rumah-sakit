<?php

namespace Modules\DailyReport\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\DailyReport\Models\DailyReport;
use Modules\Schedule\Database\Factories\ScheduleFactory;

class DailyReportFactory extends Factory
{
    protected $model = DailyReport::class;

    public function definition(): array
    {
        return [
            'schedule_id' => ScheduleFactory::new(),
            'title' => fake()->sentence(3),
            'submitted_at' => now(),
        ];
    }
}
