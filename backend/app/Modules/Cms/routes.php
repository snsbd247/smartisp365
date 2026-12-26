<?php

use App\Modules\Cms\Http\Controllers\CmsController;
use App\Modules\Cms\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::middleware('panel:studio')->prefix('studio/cms')->group(function () {
    Route::middleware('can:cms.view')->group(function () {
        Route::get('/', [CmsController::class, 'index']);
        Route::get('pages', [CmsController::class, 'pages']);
        Route::get('pages/{page}', [CmsController::class, 'showPage'])->whereNumber('page');
        Route::get('messages', [CmsController::class, 'messages']);
    });
    Route::middleware('can:cms.manage')->group(function () {
        Route::post('pages', [CmsController::class, 'storePage']);
        Route::put('pages/{page}', [CmsController::class, 'updatePage'])->whereNumber('page');
        Route::delete('pages/{page}', [CmsController::class, 'destroyPage'])->whereNumber('page');
        Route::post('preview', [CmsController::class, 'preview']);
        Route::post('images', [CmsController::class, 'storeImage']);
        Route::post('banners', [CmsController::class, 'saveBanner']);
        Route::put('banners/{banner}', [CmsController::class, 'saveBanner'])->whereNumber('banner');
        Route::delete('banners/{banner}', [CmsController::class, 'destroyBanner'])->whereNumber('banner');
        Route::post('faqs', [CmsController::class, 'saveFaq']);
        Route::put('faqs/{faq}', [CmsController::class, 'saveFaq'])->whereNumber('faq');
        Route::delete('faqs/{faq}', [CmsController::class, 'destroyFaq'])->whereNumber('faq');
        Route::put('messages/{message}', [CmsController::class, 'handleMessage'])->whereNumber('message');
        Route::put('settings', [CmsController::class, 'updateSettings']);
        Route::put('content', [CmsController::class, 'updateContent']);
    });
});

// ওয়েবসাইট (লগিন ছাড়া)
Route::prefix('public')->group(function () {
    Route::get('site/images/{file}', [SiteController::class, 'image'])->where('file', '[A-Za-z0-9]+\.(jpg|png|webp)');
    Route::middleware('throttle:public')->group(function () {
        Route::get('site', [SiteController::class, 'site']);
        Route::get('site/coverage', [SiteController::class, 'coverage']);
        Route::get('site/posts', [SiteController::class, 'posts']);
        Route::get('site/{type}/{slug}', [SiteController::class, 'page'])->whereIn('type', ['page', 'post']);
        Route::post('contact', [SiteController::class, 'contact'])->middleware('throttle:sensitive');
    });
});
