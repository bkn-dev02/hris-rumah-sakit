<?php

use Illuminate\Support\Facades\Route;
use Modules\Overtime\Http\Controllers\Web\OvertimeController;

Route::middleware(['auth'])
    ->prefix('admin/overtime')
    ->name('overtime.')
    ->group(function () {
        Route::get('/', [OvertimeController::class, 'index'])
            ->name('index')
            ->middleware('permission:overtime.view');
        Route::get('/export', [OvertimeController::class, 'export'])
            ->name('export')
            ->middleware('permission:overtime.view');
        Route::get('/{overtimeRequest}', [OvertimeController::class, 'show'])
            ->name('show')
            ->middleware('permission:overtime.view');
        Route::post('/{overtimeRequest}/approve', [OvertimeController::class, 'approve'])
            ->name('approve')
            ->middleware('permission:overtime.approve');
        Route::post('/{overtimeRequest}/reject', [OvertimeController::class, 'reject'])
            ->name('reject')
            ->middleware('permission:overtime.approve');
    });
