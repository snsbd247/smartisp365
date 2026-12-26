<?php

use App\Modules\Core\Http\Controllers\Auth\TwoFactorController;
use App\Modules\Core\Http\Controllers\Auth\UserAuthController;
use App\Modules\Core\Http\Controllers\Studio\ApprovalController;
use App\Modules\Core\Http\Controllers\Studio\AuditLogController;
use App\Modules\Core\Http\Controllers\Studio\CompanyController;
use App\Modules\Core\Http\Controllers\Studio\ListExportController;
use App\Modules\Core\Http\Controllers\Studio\LocationController;
use App\Modules\Core\Http\Controllers\Studio\RoleController;
use App\Modules\Core\Http\Controllers\Studio\SecurityController;
use App\Modules\Core\Http\Controllers\Studio\ToggleController;
use App\Modules\Core\Http\Controllers\Studio\TrashController;
use App\Modules\Core\Http\Controllers\Studio\UserController;
use App\Modules\Core\Support\Panel;
use Illuminate\Support\Facades\Route;

// /api/v1/{studio|staff|reseller}/auth/... (architecture.md §৫)
foreach (Panel::USER_PANELS as $panel) {
    Route::prefix("{$panel}/auth")->group(function () use ($panel) {
        Route::post('login', [UserAuthController::class, 'login'])
            ->defaults('panel', $panel)->middleware('throttle:login');

        Route::middleware("panel:{$panel}")->group(function () use ($panel) {
            Route::get('me', [UserAuthController::class, 'me'])->defaults('panel', $panel);
            Route::post('logout', [UserAuthController::class, 'logout'])->defaults('panel', $panel);
            Route::put('password', [UserAuthController::class, 'changePassword'])
                ->defaults('panel', $panel)->middleware('throttle:sensitive');
        });
    });
}

// Studio: 2FA লগিন ধাপ ও 2FA চালু/বন্ধ
Route::post('studio/auth/two-factor', [UserAuthController::class, 'twoFactorChallenge'])
    ->defaults('panel', Panel::STUDIO)->middleware('throttle:login');

Route::middleware('panel:studio')->prefix('studio/auth/two-factor')->group(function () {
    Route::post('setup', [TwoFactorController::class, 'setup']);
    Route::post('confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:sensitive');
    Route::delete('/', [TwoFactorController::class, 'disable'])->middleware('throttle:sensitive');
});

// কোম্পানির নাম, যোগাযোগ ও লোগো — ওয়েবসাইট ও লগিন পেজের জন্য, লগিন ছাড়াই
Route::get('public/company', [CompanyController::class, 'publicShow']);
Route::get('public/company/logo', [CompanyController::class, 'publicLogo']);

// Studio → সেটিংস (অনুমতির তালিকা: Support/Permissions.php)
Route::middleware('panel:studio')->prefix('studio')->group(function () {
    Route::get('settings/company', [CompanyController::class, 'show'])->middleware('can:settings.view');
    Route::get('customer-form', [CompanyController::class, 'customerForm'])->middleware('can:customers.view');
    Route::middleware('can:settings.manage')->group(function () {
        Route::put('settings/company', [CompanyController::class, 'update']);
        Route::post('settings/company/logo', [CompanyController::class, 'storeLogo']);
        Route::delete('settings/company/logo', [CompanyController::class, 'destroyLogo']);
    });

    Route::put('toggle/{type}/{id}', ToggleController::class)->whereNumber('id'); // তালিকার চালু/বন্ধ; অনুমতি ভেতরে

    Route::post('list-export', ListExportController::class)->middleware('throttle:30,1'); // তালিকার Excel

    // রিসাইকেল বিন: কোন ধরন দেখা যাবে তা ভেতরে (Trash::TYPES)
    Route::get('trash', [TrashController::class, 'index']);
    Route::post('trash/{id}/restore', [TrashController::class, 'restore'])->whereNumber('id');
    Route::delete('trash/{id}', [TrashController::class, 'destroy'])->whereNumber('id');

    Route::get('locations', [LocationController::class, 'index'])->middleware('can:branches.view');
    Route::middleware('can:branches.manage')->group(function () {
        Route::post('branches', [LocationController::class, 'storeBranch']);
        Route::put('branches/{branch}', [LocationController::class, 'updateBranch']);
        Route::delete('branches/{branch}', [LocationController::class, 'destroyBranch']);
        Route::post('zones', [LocationController::class, 'storeZone']);
        Route::put('zones/{zone}', [LocationController::class, 'updateZone']);
        Route::delete('zones/{zone}', [LocationController::class, 'destroyZone']);
        Route::post('areas', [LocationController::class, 'storeArea']);
        Route::put('areas/{area}', [LocationController::class, 'updateArea']);
        Route::delete('areas/{area}', [LocationController::class, 'destroyArea']);
    });

    Route::middleware('can:users.view')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::get('users/options', [UserController::class, 'options']);
        Route::get('roles', [RoleController::class, 'index']);
        Route::get('sessions', [SecurityController::class, 'sessions']); // এখন অনলাইন
    });
    Route::middleware('can:users.manage')->group(function () {
        Route::post('users', [UserController::class, 'store']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::put('users/{user}/status', [UserController::class, 'status']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);
        Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->middleware('throttle:sensitive');
        Route::delete('users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->middleware('throttle:sensitive');
        Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions']);
        Route::delete('users/{user}/sessions', [SecurityController::class, 'forceLogout'])->middleware('throttle:sensitive');
    });

    Route::middleware('can:audit.view')->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('audit-logs/options', [AuditLogController::class, 'options']);
        Route::get('login-activities', [SecurityController::class, 'logins']);
    });
    Route::get('my-logins', [SecurityController::class, 'mine']); // নিজের সাম্প্রতিক লগিন

    // অনুমোদন: কে দেখবে ও সিদ্ধান্ত দেবে তা ধরন অনুযায়ী (ApprovalService::TYPES)
    Route::get('approvals', [ApprovalController::class, 'index']);
    Route::get('approvals/count', [ApprovalController::class, 'count']);
    Route::post('approvals/{approval}/approve', [ApprovalController::class, 'approve']);
    Route::post('approvals/{approval}/reject', [ApprovalController::class, 'reject']);
    Route::post('approvals/{approval}/cancel', [ApprovalController::class, 'cancel']);
});
