<?php

use Illuminate\Support\Facades\Route;
use Modules\Schedule\Http\Controllers\Api\IjinController;
use Modules\Schedule\Http\Controllers\Api\ScheduleController;
use Modules\Schedule\Http\Controllers\Api\ShiftSwapController;
use Modules\Schedule\Http\Controllers\Api\SpLetterController;

Route::prefix('v1')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::prefix('schedule')->group(function () {
            Route::get('/me', [ScheduleController::class, 'myMonth']);

            Route::prefix('ijin')->group(function () {
                Route::get('/', [IjinController::class, 'index']);
                Route::get('/options', [IjinController::class, 'options']);
                Route::post('/', [IjinController::class, 'store']);
                Route::get('/{id}', [IjinController::class, 'show']);
            });

            Route::prefix('tukar-shift')->group(function () {
                Route::get('/options', [ShiftSwapController::class, 'options']);
                Route::get('/candidates', [ShiftSwapController::class, 'candidates']);
                Route::get('/replacement-options', [ShiftSwapController::class, 'replacementOptions']);
                Route::get('/unread-count', [ShiftSwapController::class, 'unreadCount']);
                Route::get('/notifications', [ShiftSwapController::class, 'notifications']);
                Route::post('/notifications/mark-all-read', [ShiftSwapController::class, 'markAllNotificationsRead']);
                Route::get('/', [ShiftSwapController::class, 'index']);
                Route::post('/', [ShiftSwapController::class, 'store']);
                Route::get('/{id}', [ShiftSwapController::class, 'show']);
                Route::post('/{id}/accept', [ShiftSwapController::class, 'accept']);
                Route::post('/{id}/reject', [ShiftSwapController::class, 'reject']);
                Route::post('/{id}/cancel', [ShiftSwapController::class, 'cancel']);
            });
        });

        Route::prefix('sp-letters')->group(function () {
            Route::get('/', [SpLetterController::class, 'index']);
            Route::get('/unread-count', [SpLetterController::class, 'unreadCount']);
            Route::get('/{spLetter}', [SpLetterController::class, 'show']);
        });
    });
