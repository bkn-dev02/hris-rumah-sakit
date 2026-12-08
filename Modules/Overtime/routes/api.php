<?php

use Illuminate\Support\Facades\Route;
use Modules\Overtime\Http\Controllers\Api\OvertimeController;

Route::prefix('v1/overtime')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get('/', [OvertimeController::class, 'index']);
        Route::post('/', [OvertimeController::class, 'store']);
        Route::get('/{id}', [OvertimeController::class, 'show'])->whereNumber('id');
    });
