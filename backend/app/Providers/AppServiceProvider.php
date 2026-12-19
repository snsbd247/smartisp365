<?php

namespace App\Providers;

use App\Modules\Core\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // সুপার এডমিন সব অনুমতি পাবে
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole('super_admin') ? true : null);

        $tooMany = fn () => response()->json([
            'success' => false,
            'message' => 'অনেকবার চেষ্টা করা হয়েছে, ১ মিনিট পর আবার চেষ্টা করুন',
        ], 429);

        // লগিন: প্রতি ইউজারনেম + IP তে মিনিটে ৫ বার, প্রতি IP তে মিনিটে ২০ বার (architecture.md §৫)
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('login')).'|'.$request->ip())->response($tooMany),
            Limit::perMinute(20)->by('ip:'.$request->ip())->response($tooMany),
        ]);

        // পাসওয়ার্ড পরিবর্তন, 2FA ইত্যাদি
        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)
            ->by(($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip())->response($tooMany));
    }
}
