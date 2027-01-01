<?php

use App\Modules\Accounts\Http\Controllers\AccountController;
use App\Modules\Accounts\Http\Controllers\CustomerSettlementController;
use App\Modules\Accounts\Http\Controllers\DedicatedController;
use App\Modules\Accounts\Http\Controllers\JournalController;
use App\Modules\Accounts\Http\Controllers\MushakController;
use App\Modules\Accounts\Http\Controllers\VendorBillController;
use App\Modules\Accounts\Http\Controllers\VoucherController;
use App\Modules\Accounts\Http\Controllers\WalletController;
use App\Modules\Accounts\Services\AccountReports;
use App\Modules\Inventory\Http\Controllers\PurchaseController;
use Illuminate\Support\Facades\Route;

// ধাপ ৭: অ্যাকাউন্টস (architecture.md §৫)
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::get('money-accounts', [AccountController::class, 'moneyOptions']); // পেমেন্ট ও বিক্রির ফর্মে; শুধু নাম

    Route::middleware('can:accounts.view')->prefix('accounts')->group(function () {
        Route::get('summary', [AccountController::class, 'summary']);
        Route::get('options', [AccountController::class, 'options']);
        Route::get('chart', [AccountController::class, 'chart']);
        Route::get('money/{money}/counts', [AccountController::class, 'counts'])->whereNumber('money');
        Route::get('settings', [AccountController::class, 'settings']);
        Route::get('vouchers', [VoucherController::class, 'index']);
        Route::get('vouchers/{voucher}', [VoucherController::class, 'show'])->whereNumber('voucher');
        Route::get('vouchers/{voucher}/attachment', [VoucherController::class, 'attachment'])->whereNumber('voucher');
        Route::get('wallets', [WalletController::class, 'index']);
        Route::get('wallets/{user}/statement', [WalletController::class, 'statement'])->whereNumber('user');
        Route::get('settlements', [WalletController::class, 'settlements']);
        Route::get('vendors', [PurchaseController::class, 'vendors']);
        Route::get('vendors/{vendor}/ledger', [PurchaseController::class, 'ledger'])->whereNumber('vendor');
        Route::get('vendor-bills', [VendorBillController::class, 'index']);
        Route::prefix('dedicated')->group(function () {
            Route::get('clients', [DedicatedController::class, 'clients']);
            Route::get('clients/{client}', [DedicatedController::class, 'show'])->whereNumber('client');
            Route::get('clients/{client}/statement', [DedicatedController::class, 'statement'])->whereNumber('client');
            Route::get('preview', [DedicatedController::class, 'preview']);
            Route::get('invoices/{invoice}', [DedicatedController::class, 'invoice'])->whereNumber('invoice');
            Route::get('invoices/{invoice}/challan', [DedicatedController::class, 'challanView'])->whereNumber('invoice'); // মূসক-৬.৩
        });
        Route::prefix('mushak')->group(function () { // মূসক ছক: ৬.২ বিক্রয়, ৬.১ ক্রয়, ৯.১ দাখিলপত্র
            Route::get('sales', [MushakController::class, 'sales']);
            Route::get('purchases', [MushakController::class, 'purchases']);
            Route::get('return', [MushakController::class, 'return']);
        });
        Route::get('journal', [JournalController::class, 'index']);
        Route::get('journal/{entry}', [JournalController::class, 'show'])->whereNumber('entry');
        Route::get('reports/{report}', [JournalController::class, 'report'])->whereIn('report', AccountReports::KEYS);
        Route::get('reports/{report}/export', [JournalController::class, 'export'])->whereIn('report', AccountReports::KEYS)->middleware('throttle:sensitive');
    });

    Route::middleware('can:accounts.manage')->prefix('accounts')->group(function () {
        Route::post('chart', [AccountController::class, 'storeAccount']);
        Route::put('chart/{account}', [AccountController::class, 'updateAccount'])->whereNumber('account');
        Route::delete('chart/{account}', [AccountController::class, 'destroyAccount'])->whereNumber('account');
        Route::post('money', [AccountController::class, 'storeMoney']);
        Route::put('money/{money}', [AccountController::class, 'updateMoney'])->whereNumber('money');
        Route::post('money/{money}/counts', [AccountController::class, 'storeCount'])->whereNumber('money');
        Route::post('vouchers', [VoucherController::class, 'store']);
        Route::post('vouchers/{voucher}/cancel', [VoucherController::class, 'cancel'])->whereNumber('voucher');
        Route::post('vouchers/{voucher}/attachment', [VoucherController::class, 'storeAttachment'])->whereNumber('voucher');
        Route::post('wallets/{user}/receive', [WalletController::class, 'receive'])->whereNumber('user');
        Route::post('settlements/{settlement}/approve', [WalletController::class, 'approve'])->whereNumber('settlement');
        Route::post('settlements/{settlement}/reject', [WalletController::class, 'reject'])->whereNumber('settlement');
        Route::post('vendors', [PurchaseController::class, 'storeVendor']);
        Route::put('vendors/{vendor}', [PurchaseController::class, 'updateVendor'])->whereNumber('vendor');
        Route::put('vendors/{vendor}/monthly', [VendorBillController::class, 'monthly'])->whereNumber('vendor');
        Route::post('vendors/{vendor}/payments', [PurchaseController::class, 'pay'])->whereNumber('vendor');
        Route::post('vendors/{vendor}/bills', [VendorBillController::class, 'store'])->whereNumber('vendor');
        Route::post('vendor-payments/{payment}/void', [PurchaseController::class, 'voidPayment'])->whereNumber('payment');
        Route::post('vendor-bills/{bill}/cancel', [VendorBillController::class, 'cancel'])->whereNumber('bill');
        Route::prefix('dedicated')->group(function () {
            Route::post('clients', [DedicatedController::class, 'store']);
            Route::put('clients/{client}', [DedicatedController::class, 'update'])->whereNumber('client');
            Route::post('clients/{client}/links', [DedicatedController::class, 'storeLink'])->whereNumber('client');
            Route::put('clients/{client}/links/{link}', [DedicatedController::class, 'updateLink'])->whereNumber(['client', 'link']);
            Route::delete('clients/{client}/links/{link}', [DedicatedController::class, 'destroyLink'])->whereNumber(['client', 'link']);
            Route::post('clients/{client}/invoices', [DedicatedController::class, 'storeInvoice'])->whereNumber('client');
            Route::post('clients/{client}/payments', [DedicatedController::class, 'pay'])->whereNumber('client');
            Route::post('generate', [DedicatedController::class, 'generate']);
            Route::post('invoices/{invoice}/cancel', [DedicatedController::class, 'cancelInvoice'])->whereNumber('invoice');
            Route::post('invoices/{invoice}/challan', [DedicatedController::class, 'challan'])->whereNumber('invoice');
            Route::post('payments/{payment}/void', [DedicatedController::class, 'voidPayment'])->whereNumber('payment');
        });
    });
    // অনুমোদনের সীমা ও হিসাব বন্ধের তারিখ: যে অনুমোদন দেয় সে-ই ঠিক করে
    Route::put('accounts/settings', [AccountController::class, 'updateSettings'])->middleware('can:accounts.approve');

    // কাস্টমার ছেড়ে গেলে শেষ হিসাব
    Route::get('customers/{customer}/settlement', [CustomerSettlementController::class, 'show'])->whereNumber('customer')->middleware('can:billing.view');
    Route::post('customers/{customer}/refund', [CustomerSettlementController::class, 'refund'])->whereNumber('customer')->middleware('can:accounts.manage');
});

// স্টাফ অ্যাপ: হাতের টাকা ও অফিসে জমা
Route::middleware('panel:staff')->prefix('staff/wallet')->group(function () {
    Route::get('/', [WalletController::class, 'mine']);
    Route::get('statement', [WalletController::class, 'myStatement']);
    Route::post('settlements', [WalletController::class, 'submit']);
    Route::post('settlements/{settlement}/cancel', [WalletController::class, 'withdraw'])->whereNumber('settlement');
});
