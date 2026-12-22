<?php

use Illuminate\Support\Facades\Route;
use Modules\Security\Http\Controllers\Api\AuthController;
use Modules\Security\Http\Controllers\Api\NotificationController;
use Modules\Security\Http\Controllers\Api\ProfileController;
use Modules\Security\Http\Controllers\Api\RegistrationController;
use Modules\Security\Http\Middleware\EnsureActiveAccount;

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [RegistrationController::class, 'store']);

    Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::prefix('profile')->controller(ProfileController::class)->group(function () {
            Route::get('/', 'show');
            Route::put('/', 'update');
            Route::put('/password', 'updatePassword');
        });

        Route::prefix('notifications')->controller(NotificationController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/unread-count', 'unreadCount');
            Route::post('/read-all', 'markAllRead');
            Route::post('/{notification}/read', 'markRead');
            Route::delete('/{notification}', 'destroy');
            Route::delete('/', 'destroyAll');
        });
    });
});
