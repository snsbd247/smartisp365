<?php

use App\Modules\Customer\Http\Controllers\CustomerAuthController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Customer\Http\Controllers\CustomerFileController;
use App\Modules\Customer\Http\Controllers\DocumentController;
use App\Modules\Customer\Http\Controllers\ServiceController;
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

// Studio → কাস্টমার
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:customers.view')->group(function () {
        Route::get('customers', [CustomerController::class, 'index']);
        Route::get('customers/options', [CustomerController::class, 'options']);
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer');
    });
    Route::middleware('can:customers.manage')->group(function () {
        Route::post('customers', [CustomerController::class, 'store']);
        Route::get('customers/export', [CustomerFileController::class, 'export']);
        Route::get('customers/import/template', [CustomerFileController::class, 'template']);
        Route::put('customers/{customer}', [CustomerController::class, 'update']);
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy']);
        Route::put('customers/{customer}/status', [CustomerController::class, 'status']);
        Route::put('customers/{customer}/portal', [CustomerController::class, 'portal']);

        Route::post('customers/{customer}/services', [ServiceController::class, 'store']);
        Route::put('services/{service}', [ServiceController::class, 'update']);
        Route::delete('services/{service}', [ServiceController::class, 'destroy']);
        Route::put('services/{service}/status', [ServiceController::class, 'status']);
        Route::get('services/{service}/password', [ServiceController::class, 'password']);
    });
    // বকেয়াও তৈরি হয়, তাই দুটো অনুমতিই লাগে
    Route::post('customers/import', [CustomerFileController::class, 'import'])->middleware(['can:customers.manage', 'can:billing.manage']);
    Route::middleware('can:billing.manage')->group(function () {
        Route::put('services/{service}/expiry', [ServiceController::class, 'expiry']);
        Route::post('services/{service}/invoice', [ServiceController::class, 'invoice']);
    });

    Route::middleware('can:kyc.view')->group(function () {
        Route::get('customers/{customer}/nid', [CustomerController::class, 'nid']);
        Route::get('documents/{document}', [DocumentController::class, 'show']);
    });
    Route::middleware('can:kyc.manage')->group(function () {
        Route::put('customers/{customer}/kyc', [CustomerController::class, 'kyc']);
        Route::post('customers/{customer}/documents', [DocumentController::class, 'store']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
    });
});
