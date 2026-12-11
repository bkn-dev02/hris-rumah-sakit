<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Security\Http\Middleware\EnsureActiveAccount;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', EnsureActiveAccount::class]);
