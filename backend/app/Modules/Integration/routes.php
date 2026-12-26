<?php

use App\Modules\Integration\Http\Controllers\ApiClientController;
use App\Modules\Integration\Http\Controllers\ExtController;
use Illuminate\Support\Facades\Route;

Route::middleware(['panel:studio', 'can:settings.manage'])->prefix('studio/api-clients')->group(function () {
    Route::get('/', [ApiClientController::class, 'index']);
    Route::post('/', [ApiClientController::class, 'store'])->middleware('throttle:sensitive');
    Route::put('{client}', [ApiClientController::class, 'update'])->whereNumber('client');
    Route::post('{client}/rotate', [ApiClientController::class, 'rotate'])->whereNumber('client')->middleware('throttle:sensitive');
    Route::delete('{client}', [ApiClientController::class, 'destroy'])->whereNumber('client');
});

// বাইরের সফটওয়্যার (Bearer টোকেন); তালিকা: Support/ApiCatalog
Route::prefix('ext')->middleware('throttle:ext')->group(function () {
    Route::get('me', [ExtController::class, 'me'])->middleware('api.client');
    Route::get('packages', [ExtController::class, 'packages'])->middleware('api.client:packages.read');
    Route::get('customers', [ExtController::class, 'customers'])->middleware('api.client:customers.read');
    Route::get('customers/{code}', [ExtController::class, 'customer'])->middleware('api.client:customers.read');
    Route::get('customers/{code}/invoices', [ExtController::class, 'invoices'])->middleware('api.client:billing.read');
    Route::get('payments', [ExtController::class, 'payments'])->middleware('api.client:billing.read');
    Route::post('connection-requests', [ExtController::class, 'connectionRequest'])->middleware('api.client:requests.create');
});
