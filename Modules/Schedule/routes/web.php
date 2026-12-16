<?php

use Illuminate\Support\Facades\Route;
use Modules\Schedule\Http\Controllers\Web\IjinController;
use Modules\Schedule\Http\Controllers\Web\ShiftSwapController;
use Modules\Schedule\Http\Controllers\Web\ScheduleController;
use Modules\Schedule\Http\Controllers\Web\SpCandidateController;
use Modules\Schedule\Http\Controllers\Web\SpLetterController;
use Modules\Schedule\Http\Controllers\Web\MonthlyGridController;

Route::prefix('schedule')->name('schedule.')->middleware(['auth'])->group(function () {
    Route::get('/', [ScheduleController::class, 'index'])
        ->name('index')
        ->middleware('permission:schedule.view');

    Route::post('/', [ScheduleController::class, 'store'])
        ->name('store')
        ->middleware('permission:schedule.manage');

    Route::prefix('sp-candidates')->name('sp-candidates.')->group(function () {
        Route::get('/', [SpCandidateController::class, 'index'])
            ->name('index')
            ->middleware('permission:sp-candidates.view');

        Route::get('/manual/create', [SpLetterController::class, 'createManual'])
            ->name('manual.create')
            ->middleware('permission:sp-letters.issue');

        Route::post('/manual', [SpLetterController::class, 'storeManual'])
            ->name('manual.store')
            ->middleware('permission:sp-letters.issue');

        Route::get('/{spCandidate}', [SpCandidateController::class, 'show'])
            ->name('show')
            ->middleware('permission:sp-candidates.view');

        Route::post('/{spCandidate}/confirm', [SpCandidateController::class, 'confirm'])
            ->name('confirm')
            ->middleware('permission:sp-candidates.confirm');

        Route::post('/{spCandidate}/decide', [SpCandidateController::class, 'decide'])
            ->name('decide')
            ->middleware('permission:sp-letters.issue');

        Route::post('/{spCandidate}/issue', [SpLetterController::class, 'store'])
            ->name('issue')
            ->middleware('permission:sp-letters.issue');
    });

    Route::prefix('monthly-grid')->name('monthly-grid.')->group(function () {
        Route::get('/personal', [MonthlyGridController::class, 'personal'])
            ->name('personal');
        Route::get('/', [MonthlyGridController::class, 'index'])
            ->name('index')
            ->middleware('permission:schedule.view');
    });

    Route::prefix('ijin')->name('ijin.')->group(function () {
        Route::get('/', [IjinController::class, 'index'])->name('index');
        Route::get('/options', [IjinController::class, 'options'])->name('options');
        Route::post('/', [IjinController::class, 'submit'])->name('submit');
        Route::post('/notifications/read', [IjinController::class, 'markNotificationsRead'])->name('notifications.read');
        Route::post('/{ijinRequest}/approve', [IjinController::class, 'approve'])->name('approve');
        Route::post('/{ijinRequest}/reject', [IjinController::class, 'reject'])->name('reject');
    });

    Route::prefix('tukar-shift')->name('tukar-shift.')->group(function () {
        Route::get('/', [ShiftSwapController::class, 'index'])->name('index');
        Route::post('/reminder/snooze', [ShiftSwapController::class, 'snoozeReminder'])->name('reminder.snooze');
        Route::post('/{shiftSwapRequest}/approve', [ShiftSwapController::class, 'approve'])->name('approve');
        Route::post('/{shiftSwapRequest}/reject', [ShiftSwapController::class, 'reject'])->name('reject');
    });
});
