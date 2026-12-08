<?php

use Illuminate\Support\Facades\Route;
use Modules\Salary\Http\Controllers\Api\SalaryController;

Route::prefix('v1/salaries')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get('/', [SalaryController::class, 'show']);
        Route::get('/{id}', [SalaryController::class, 'showById'])->whereNumber('id');
    });
