<?php

namespace App\Providers;

use App\Modules\Accounts\Services\AutoPoster;
use App\Modules\Btrc\Services\Store\ClickHouseStore;
use App\Modules\Btrc\Services\Store\DatabaseStore;
use App\Modules\Btrc\Services\Store\LogStore;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\LoginRecorder;
use App\Modules\Core\Services\Trash;
use App\Modules\Core\Support\FieldNameValidator;
use App\Modules\Network\Services\RouterSync;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // BTRC লগ কোথায় থাকবে: MySQL বা ClickHouse (সেটিংস থেকে)
        $this->app->bind(LogStore::class, fn ($app) => $app->make(BtrcSettings::get('store') === 'clickhouse' ? ClickHouseStore::class : DatabaseStore::class));
    }

    public function boot(): void
    {
        // সুপার এডমিন সব অনুমতি পাবে
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole('super_admin') ? true : null);

        AutoPoster::listen(); // টাকা ও মালের লেনদেন থেকে জার্নাল (architecture.md §৭ ট)
        RouterSync::listen(); // কানেকশন বদলালে রাউটারে পাঠানো (architecture.md §৭ ঠ)
        Trash::listen(); // মোছা জিনিস রিসাইকেল বিনে

        // "money account id দিন" এর বদলে ঘরের নাম (lang/bn/validation.php), নাম না থাকলে "এই ঘর"
        Validator::resolver(fn (...$args) => new FieldNameValidator(...$args));

        $tooMany = fn () => response()->json([
            'success' => false,
            'message' => 'অনেকবার চেষ্টা করা হয়েছে, ১ মিনিট পর আবার চেষ্টা করুন',
        ], 429);

        // লগিন: প্রতি ইউজারনেম + IP তে মিনিটে ৫ বার, প্রতি IP তে মিনিটে ২০ বার (architecture.md §৫); আটকালে লগিন ইতিহাসে থাকে
        $loginTooMany = function (Request $request) use ($tooMany) {
            LoginRecorder::record($request, $request->route('panel') ?? 'portal', 'throttled');

            return $tooMany();
        };
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('login')).'|'.$request->ip())->response($loginTooMany),
            Limit::perMinute(20)->by('ip:'.$request->ip())->response($loginTooMany),
        ]);

        // পাসওয়ার্ড পরিবর্তন, 2FA ইত্যাদি
        // লগিন ছাড়া পাবলিক API (Quick Pay, পেমেন্টের ফল) ও SMS forwarder ফোন
        // ওয়েবসাইটের Quick Pay (একই NAT IP তে অনেক কাস্টমার থাকতে পারে); ফলাফলের পেজ কয়েক সেকেন্ড পরপর অবস্থা দেখে
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(60)->by('public|'.$request->ip())->response($tooMany));
        RateLimiter::for('pay-status', fn (Request $request) => Limit::perMinute(240)->by('pay-status|'.$request->ip())->response($tooMany));
        // Public IP ছাড়া রাউটার প্রতি ১০ সেকেন্ডে আসে, আর অনেক কোড জমলে পরপর কয়েকবার
        RateLimiter::for('router', fn (Request $request) => Limit::perMinute(240)->by('router|'.md5((string) json_encode($request->input('key'))).'|'.$request->ip())->response($tooMany));
        RateLimiter::for('device', fn (Request $request) => Limit::perMinute(120)->by('device|'.$request->ip())->response($tooMany));

        // বাইরের সফটওয়্যারের API
        RateLimiter::for('ext', fn (Request $request) => Limit::perMinute(120)->by('ext|'.$request->ip())->response($tooMany));

        // লাইভ গতির গ্রাফ: প্রতি ২–৩ সেকেন্ডে এক বিন্দু
        RateLimiter::for('live', fn (Request $request) => Limit::perMinute(90)->by('live|'.($request->user()?->getAuthIdentifier() ?? $request->ip()))->response($tooMany));

        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)
            ->by(($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip())->response($tooMany));
    }
}
