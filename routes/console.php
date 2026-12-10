<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Attendance\Contracts\Services\AttendanceServiceInterface;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('schedule:check-compliance')->everyMinute();

Schedule::call(fn () => app(AttendanceServiceInterface::class)
    ->flagForgottenCheckouts(now()->toDateString()))
    ->everyMinute()
    ->name('attendance:flag-forgotten-checkouts')
    ->withoutOverlapping(5);
