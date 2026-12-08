<?php

use Illuminate\Support\Facades\Route;
use Modules\DailyReport\Http\Controllers\Api\DailyReportController;

Route::prefix('v1')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::prefix('daily-reports')->group(function () {
            Route::get('/', [DailyReportController::class, 'index']);
            Route::post('/', [DailyReportController::class, 'store']);
            Route::get('/{id}', [DailyReportController::class, 'show']);
        });
    });
