<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Attendance\Contracts\Services\AttendanceServiceInterface;
use Modules\Schedule\Contracts\Services\ShiftSwapServiceInterface;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('schedule:check-compliance')->everyMinute();

Schedule::call(fn () => app(AttendanceServiceInterface::class)
    ->flagForgottenCheckouts(now()->toDateString()))
    ->everyMinute()
    ->name('attendance:flag-forgotten-checkouts')
    ->withoutOverlapping(5);

Schedule::call(fn () => app(AttendanceServiceInterface::class)
    ->flagAbsentEmployees(now()->toDateString(), null, '11:59'))
    ->dailyAt('11:59')
    ->name('attendance:flag-absent-1159')
    ->withoutOverlapping(5);

Schedule::call(fn () => app(AttendanceServiceInterface::class)
    ->flagAbsentEmployees(now()->toDateString(), '11:59', '17:59'))
    ->dailyAt('17:59')
    ->name('attendance:flag-absent-1759')
    ->withoutOverlapping(5);

Schedule::call(fn () => app(AttendanceServiceInterface::class)
    ->flagAbsentEmployees(now()->toDateString(), '17:59', null))
    ->dailyAt('23:59')
    ->name('attendance:flag-absent-2359')
    ->withoutOverlapping(5);

Schedule::call(fn () => app(ShiftSwapServiceInterface::class)->expirePendingPeer())
    ->dailyAt('00:01')
    ->name('shift-swap:expire-pending')
    ->withoutOverlapping(5);
