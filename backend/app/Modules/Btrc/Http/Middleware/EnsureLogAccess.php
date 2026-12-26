<?php

namespace App\Modules\Btrc\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * `btrc`: লগ পুরো কোম্পানির, তাই এক ব্রাঞ্চ বা জোনের ইউজার পায় না।
 * `btrc:unlock`: সাথে গত কয়েক মিনিটে আবার 2FA কোড দেওয়া লাগবে; না হলে 423, UI তখন কোড চায়।
 */
class EnsureLogAccess
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();
        if ($user->branch_id || $user->locationScope()) {
            return response()->json(['success' => false, 'message' => 'BTRC লগ শুধু সব ব্রাঞ্চের ইউজার দেখতে পারেন'], 403);
        }
        if ($mode === 'unlock' && ! Cache::has(self::key($request))) {
            return response()->json(['success' => false, 'message' => 'লগ খুঁজতে আবার 2FA কোড দিন', 'errors' => ['unlock' => [$user->two_factor_enabled ? 'code' : 'setup']]], 423);
        }

        return $next($request);
    }

    public static function key(Request $request): string
    {
        return 'btrc.unlock.'.$request->user()->id.'.'.hash('sha256', $request->hasSession() ? $request->session()->getId() : (string) $request->ip());
    }
}
