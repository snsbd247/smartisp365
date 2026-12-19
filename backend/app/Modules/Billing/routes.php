<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Billing\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::get('dashboard', DashboardController::class);

    Route::middleware('can:billing.view')->group(function () {
        Route::get('billing/invoices', [BillingController::class, 'invoices']);
        Route::get('billing/invoices/{invoice}', [BillingController::class, 'invoice']);
        Route::get('billing/payments', [BillingController::class, 'payments']);
        Route::get('billing/payments/{payment}', [BillingController::class, 'payment'])->whereNumber('payment');
        Route::get('billing/collectors', [BillingController::class, 'collectors']);
        Route::get('billing/settings', [BillingController::class, 'settings']);
        Route::get('customers/{customer}/ledger', [BillingController::class, 'ledger']);
    });
    Route::post('customers/{customer}/payments', [BillingController::class, 'storePayment'])->middleware('can:billing.collect');
    Route::middleware('can:billing.manage')->group(function () {
        Route::post('customers/{customer}/invoices', [BillingController::class, 'storeInvoice']);
        Route::post('billing/invoices/{invoice}/cancel', [BillingController::class, 'cancelInvoice']);
        Route::post('billing/invoices/{invoice}/discount', [BillingController::class, 'discountInvoice']);
        Route::post('billing/payments/{payment}/void', [BillingController::class, 'voidPayment']);
        Route::put('billing/settings', [BillingController::class, 'updateSettings']);
    });
});
