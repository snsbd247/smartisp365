<?php

use App\Modules\Customer\Http\Controllers\CustomerAuthController;
use Illuminate\Support\Facades\Route;

// /api/v1/customer/auth/... — কাস্টমার পোর্টাল (/login → /account)
Route::prefix('customer/auth')->group(function () {
    Route::post('login', [CustomerAuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('panel:customer')->group(function () {
        Route::get('me', [CustomerAuthController::class, 'me']);
        Route::post('logout', [CustomerAuthController::class, 'logout']);
        Route::put('password', [CustomerAuthController::class, 'changePassword'])->middleware('throttle:sensitive');
    });
});
