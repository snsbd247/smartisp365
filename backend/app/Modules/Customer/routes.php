<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Core\Http\Controllers\Studio\ListExportController;
use App\Modules\Customer\Http\Controllers\CustomerActivityController;
use App\Modules\Customer\Http\Controllers\CustomerAuthController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Customer\Http\Controllers\CustomerFileController;
use App\Modules\Customer\Http\Controllers\DocumentController;
use App\Modules\Customer\Http\Controllers\ReferralController;
use App\Modules\Customer\Http\Controllers\ResellerController;
use App\Modules\Customer\Http\Controllers\ResellerPanelController;
use App\Modules\Customer\Http\Controllers\ServiceBulkController;
use App\Modules\Customer\Http\Controllers\ServiceController;
use Illuminate\Support\Facades\Route;

// /api/v1/customer/auth/... — কাস্টমার পোর্টাল (/login → /account)
Route::prefix('customer/auth')->group(function () {
    Route::post('login', [CustomerAuthController::class, 'login'])->middleware('throttle:login');
    Route::get('options', [CustomerAuthController::class, 'options']);
    Route::post('otp', [CustomerAuthController::class, 'sendOtp'])->middleware('throttle:login');
    Route::post('otp/login', [CustomerAuthController::class, 'otpLogin'])->middleware('throttle:login');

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
        Route::get('customers/summary', [CustomerController::class, 'summary']);
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer');
        Route::get('customers/{customer}/activity', CustomerActivityController::class)->whereNumber('customer');
    });
    Route::middleware('can:customers.manage')->group(function () {
        Route::post('customers', [CustomerController::class, 'store']);
        Route::get('customers/export', [CustomerFileController::class, 'export']);
        Route::get('customers/import/template', [CustomerFileController::class, 'template']);
        Route::put('customers/{customer}', [CustomerController::class, 'update']);
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy']);
        Route::put('customers/{customer}/status', [CustomerController::class, 'status']);
        Route::put('customers/{customer}/portal', [CustomerController::class, 'portal']);
        Route::post('customers/{customer}/notes', [CustomerController::class, 'note']);

        Route::post('customers/{customer}/services', [ServiceController::class, 'store']);
        Route::put('services/{service}', [ServiceController::class, 'update']);
        Route::delete('services/{service}', [ServiceController::class, 'destroy']);
        Route::put('services/{service}/status', [ServiceController::class, 'status']);
        Route::get('services/{service}/password', [ServiceController::class, 'password']);
    });
    // বকেয়াও তৈরি হয়, তাই দুটো অনুমতিই লাগে
    Route::post('customers/import', [CustomerFileController::class, 'import'])->middleware(['can:customers.manage', 'can:billing.manage']);
    Route::middleware('can:billing.manage')->group(function () {
        Route::put('services/{service}/expiry', [ServiceController::class, 'expiry'])->whereNumber('service');
        Route::post('services/{service}/invoice', [ServiceController::class, 'invoice'])->whereNumber('service');
        Route::post('services/bulk/extend', [ServiceBulkController::class, 'extend']);
        Route::post('services/bulk/package', [ServiceBulkController::class, 'package'])->middleware('can:customers.manage');
    });
    // কাস্টমারের কথায় কয়েক দিন চালু রাখা; যারা বিল নেয় তারাই দিতে পারে
    Route::post('services/{service}/temp-extend', [ServiceController::class, 'tempExtend'])->whereNumber('service')->middleware('can:billing.collect');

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

// Studio → রেফারেল (কে কাকে এনেছে, পুরস্কার)
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::middleware('can:customers.view')->group(function () {
        Route::get('referrals', [ReferralController::class, 'index']);
        Route::get('customers/{customer}/referral', [ReferralController::class, 'show'])->whereNumber('customer');
    });
    Route::middleware('can:customers.manage')->group(function () {
        Route::post('customers/{customer}/referral', [ReferralController::class, 'attach'])->whereNumber('customer');
        Route::put('referral-settings', [ReferralController::class, 'settings']);
    });
});

// Studio → রিসেলার
Route::middleware('panel:studio')->prefix('studio/resellers')->group(function () {
    Route::middleware('can:resellers.view')->group(function () {
        Route::get('/', [ResellerController::class, 'index']);
        Route::get('{reseller}/transactions', [ResellerController::class, 'transactions']);
        Route::get('{reseller}/rates', [ResellerController::class, 'rates']);
    });
    Route::middleware('can:resellers.manage')->group(function () {
        Route::post('{reseller}/topup', [ResellerController::class, 'topUp']);
        Route::post('{reseller}/adjust', [ResellerController::class, 'adjust']);
        Route::put('{reseller}/rates', [ResellerController::class, 'updateRates']);
    });
});

// রিসেলার প্যানেল; ডাটা নিজের কাস্টমারে সীমাবদ্ধ (BranchScope)
Route::middleware('panel:reseller')->prefix('reseller')->group(function () {
    Route::post('list-export', ListExportController::class)->middleware('throttle:30,1');
    Route::get('dashboard', [ResellerPanelController::class, 'dashboard']);
    Route::get('customers', [ResellerPanelController::class, 'customers']);
    Route::get('customers/options', [ResellerPanelController::class, 'options']);
    Route::post('customers', [ResellerPanelController::class, 'store']);
    Route::get('customers/{customer}', [ResellerPanelController::class, 'customer'])->whereNumber('customer');
    Route::put('customers/{customer}', [ResellerPanelController::class, 'update']);
    Route::post('customers/{customer}/recharge', [ResellerPanelController::class, 'recharge']);
    Route::put('services/{service}', [ResellerPanelController::class, 'updateService']);
    Route::get('services/{service}/password', [ServiceController::class, 'password']);
    Route::get('transactions', [ResellerPanelController::class, 'transactions']);
    Route::get('commission', [ResellerPanelController::class, 'commission']);
    Route::get('billing/payments', [BillingController::class, 'payments']);
    Route::get('billing/payments/{payment}', [BillingController::class, 'payment']);
});
