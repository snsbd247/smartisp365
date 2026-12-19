<?php

use App\Modules\Core\Http\Controllers\Auth\TwoFactorController;
use App\Modules\Core\Http\Controllers\Auth\UserAuthController;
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
