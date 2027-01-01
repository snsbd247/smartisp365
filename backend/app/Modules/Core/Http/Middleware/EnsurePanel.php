<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * `panel:studio|staff|reseller|customer` — লগিন করা ইউজার এই প্যানেলের কি না যাচাই করে।
 * লগিন না থাকলে 401, অন্য প্যানেলের ইউজার হলে 403।
 * Studio তে যাদের 2FA বাধ্যতামূলক কিন্তু চালু নেই, তারা শুধু `studio/auth/*` (me, লগআউট,
 * পাসওয়ার্ড, 2FA সেটআপ) পায়; বাকি সব 403 + code `two_factor_setup_required`।
 */
class EnsurePanel
{
    public function handle(Request $request, Closure $next, string $panel): Response
    {
        if ($panel === Panel::CUSTOMER) {
            return $this->customer($request, $next);
        }

        $user = Auth::guard('web')->user();
        if (! $user) {
            return $this->deny('লগিন প্রয়োজন', 401);
        }
        if (! $user->isActive()) {
            Auth::guard('web')->logout();

            return $this->deny('অ্যাকাউন্টটি নিষ্ক্রিয়', 403);
        }
        if ($user->panel() !== $panel) {
            return $this->deny('এই অ্যাকাউন্ট দিয়ে এখানে প্রবেশ করা যাবে না', 403);
        }
        if ($panel === Panel::RESELLER && ! $user->reseller?->isActive()) {
            return $this->deny('রিসেলার অ্যাকাউন্টটি সক্রিয় নয়', 403);
        }
        if ($panel === Panel::STUDIO && $user->needsTwoFactorSetup() && ! $request->is('api/v1/studio/auth/*')) {
            return response()->json([
                'success' => false,
                'code' => 'two_factor_setup_required',
                'message' => 'আপনার রোলের জন্য 2FA বাধ্যতামূলক। আগে 2FA চালু করুন।',
            ], 403);
        }
        Auth::shouldUse('web');

        return $next($request);
    }

    /** ওয়েব পোর্টাল সেশন দিয়ে, মোবাইল অ্যাপ Sanctum টোকেন দিয়ে ঢোকে */
    private function customer(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('customer')->user();
        $viaSession = $customer !== null;
        if (! $viaSession) {
            $customer = Auth::guard('sanctum')->user();
            if (! $customer instanceof Customer || ! $customer->tokenCan('portal')) {
                return $this->deny('লগিন প্রয়োজন', 401);
            }
        }
        if (! $customer->canUsePortal()) {
            if ($viaSession) {
                Auth::guard('customer')->logout();
            }

            return $this->deny('এই অ্যাকাউন্টের পোর্টাল অ্যাক্সেস বন্ধ', 403);
        }
        // পাসওয়ার্ড বদলালে (নিজে বা অফিস) অন্য ফোন ও ব্রাউজারের লগিন আর চলে না; টোকেন মুছে যায় (Customer::booted)
        if ($viaSession && $request->hasSession()) {
            if (! hash_equals($request->session()->get(Customer::SESSION_KEY) ?? $customer->sessionMark(), $customer->sessionMark())) {
                Auth::guard('customer')->logout();
                $request->session()->invalidate();

                return $this->deny('পাসওয়ার্ড বদলানো হয়েছে, আবার লগিন করুন', 401);
            }
            $request->session()->put(Customer::SESSION_KEY, $customer->sessionMark());
        }
        if (! $viaSession) {
            Auth::guard('customer')->setUser($customer); // কন্ট্রোলার যেন দুই পথেই একই কাস্টমার পায় (সেশনে কিছু লেখা হয় না)
        }
        Auth::shouldUse('customer');

        return $next($request);
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
