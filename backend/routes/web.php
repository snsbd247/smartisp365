<?php

use App\Modules\Cms\Services\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// সার্চ ইঞ্জিনের জন্য (public/robots.txt ফাইল নেই, এখান থেকেই যায়)
Route::get('/robots.txt', fn (Seo $seo) => response($seo->robots(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']));
Route::get('/sitemap.xml', fn (Seo $seo) => response($seo->sitemap(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']));

// কাস্টমার অ্যাপের গোপনীয়তা নীতি (Google Play এর জন্য পাবলিক পাতা)।
Route::view('/privacy', 'privacy')->name('privacy');

// React SPA।
// frontend/ এ `npm run build` করলে আউটপুট যায় backend/public/app এ।
// api/, sanctum/, up, app/ (স্ট্যাটিক ফাইল) বাদে সব পাথ SPA এর index.html পাবে,
// যাতে React Router নিজেই রাউটিং করতে পারে (যেমন /smartisp/billing/invoices)।
// ওয়েবসাইটের পাতায় সার্ভার থেকেই SEO তথ্য বসে; অজানা পাতায় 404।
Route::get('/{any?}', function (Request $request, Seo $seo) {
    $index = public_path('app/index.html');

    abort_unless(is_file($index), 503, 'Frontend build পাওয়া যায়নি। frontend/ ফোল্ডারে `npm run build` চালান।');
    [$html, $status] = $seo->render(file_get_contents($index), $request->path());

    return response($html, $status, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->where('any', '^(?!api/|sanctum/|up$|app/).*$');
