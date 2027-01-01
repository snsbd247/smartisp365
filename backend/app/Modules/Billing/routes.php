<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Billing\Http\Controllers\BillLinkController;
use App\Modules\Billing\Http\Controllers\CouponController;
use App\Modules\Billing\Http\Controllers\DashboardController;
use App\Modules\Billing\Http\Controllers\StaffController;
use App\Modules\Billing\Http\Controllers\StatementController;
use Illuminate\Support\Facades\Route;

// লগিন ছাড়া বিল বা রসিদ দেখা (WhatsApp/SMS এ পাঠানো লিংক)
Route::get('public/bills/{token}', [BillLinkController::class, 'show'])->middleware('throttle:public');

Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::get('dashboard', DashboardController::class);

    Route::middleware('can:billing.view')->group(function () {
        Route::get('billing/invoices', [BillingController::class, 'invoices']);
        Route::get('billing/invoices/{invoice}', [BillingController::class, 'invoice'])->whereNumber('invoice');
        Route::get('billing/invoices/{invoice}/challan', [BillingController::class, 'challan'])->whereNumber('invoice'); // মূসক-৬.৩
        Route::get('billing/payments', [BillingController::class, 'payments']);
        Route::get('billing/payments/{payment}', [BillingController::class, 'payment'])->whereNumber('payment');
        Route::get('billing/collectors', [BillingController::class, 'collectors']);
        Route::get('billing/settings', [BillingController::class, 'settings']);
        Route::post('billing/share/{type}/{id}', [BillLinkController::class, 'share'])->whereIn('type', ['invoice', 'payment'])->whereNumber('id')->middleware('throttle:300,1');
        Route::get('customers/{customer}/ledger', [BillingController::class, 'ledger']);
        Route::get('customers/{customer}/statement', [StatementController::class, 'show']);
        Route::get('customers/{customer}/statement/export', [StatementController::class, 'export']);
    });
    Route::post('customers/{customer}/payments', [BillingController::class, 'storePayment'])->middleware('can:billing.collect');
    Route::middleware('can:billing.manage')->group(function () {
        Route::post('customers/{customer}/invoices', [BillingController::class, 'storeInvoice']);
        Route::post('billing/invoices/{invoice}/challan', [BillingController::class, 'issueChallan'])->whereNumber('invoice');
        Route::post('billing/invoices/{invoice}/cancel', [BillingController::class, 'cancelInvoice']);
        Route::post('billing/invoices/{invoice}/waive', [BillingController::class, 'waiveInvoice']);
        Route::post('billing/payments/{payment}/void', [BillingController::class, 'voidPayment']);
        Route::put('billing/settings', [BillingController::class, 'updateSettings']);

        // কুপন: ছাড়ের কোড তৈরি ও কাস্টমারের বিলে বসানো
        Route::get('coupons', [CouponController::class, 'index']);
        Route::post('coupons', [CouponController::class, 'store']);
        Route::put('coupons/{coupon}', [CouponController::class, 'update'])->whereNumber('coupon');
        Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])->whereNumber('coupon');
        Route::post('customers/{customer}/coupon', [CouponController::class, 'redeem'])->whereNumber('customer');
    });
});

// স্টাফ প্যানেল (মোবাইল): কাস্টমার খোঁজা ও বিল নেওয়া; ডাটা নিজের ব্রাঞ্চে (BranchScope)
Route::middleware('panel:staff')->prefix('staff')->group(function () {
    Route::get('customers', [StaffController::class, 'customers']);
    Route::get('customers/{customer}', [StaffController::class, 'customer'])->whereNumber('customer');
    Route::post('customers/{customer}/payments', [StaffController::class, 'storePayment'])->whereNumber('customer');
    Route::get('payments', [StaffController::class, 'payments']);
    Route::get('payments/{payment}', [StaffController::class, 'payment'])->whereNumber('payment');
});
