<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

/** Studio ইউজারের 2FA (TOTP — Google Authenticator / Microsoft Authenticator) চালু/বন্ধ */
class TwoFactorController extends Controller
{
    use ApiResponse;

    private const SETUP_SESSION = 'auth.two_factor_setup_secret';

    /** নতুন secret তৈরি (এখনো সংরক্ষিত নয়) — QR কোডের জন্য otpauth URL দেয় */
    public function setup(Request $request, Google2FA $google2fa): JsonResponse
    {
        $user = $request->user();
        if ($user->two_factor_enabled) {
            return $this->fail('2FA আগে থেকেই চালু আছে', 409);
        }

        $secret = $google2fa->generateSecretKey(32);
        $request->session()->put(self::SETUP_SESSION, $secret);

        $label = $user->email ?: ($user->mobile ?: (string) $user->id);
        $url = $google2fa->getQRCodeUrl(config('app.name'), $label, $secret);

        return $this->ok(['secret' => $secret, 'otpauth_url' => $url]);
    }

    /** অ্যাপে দেখানো কোড দিয়ে নিশ্চিত করলে 2FA চালু হবে */
    public function confirm(Request $request, Google2FA $google2fa): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => '৬ সংখ্যার কোড দিন',
            'code.digits' => 'কোডটি ৬ সংখ্যার হতে হবে',
        ]);

        $secret = $request->session()->get(self::SETUP_SESSION);
        if (! $secret) {
            return $this->fail('আগে QR কোড তৈরি করুন', 409);
        }
        if (! $google2fa->verifyKey($secret, $data['code'], 1)) {
            return $this->fail('কোডটি সঠিক নয়', 422, ['code' => ['কোডটি সঠিক নয়']]);
        }

        $user = $request->user();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled' => true])->saveQuietly();
        $request->session()->forget(self::SETUP_SESSION);
        AuditLogger::log('two_factor_enabled', $user, [], [], $user->id);

        return $this->ok(['two_factor_enabled' => true], '2FA চালু হয়েছে');
    }

    /** পাসওয়ার্ড দিয়ে 2FA বন্ধ (যাদের রোলে বাধ্যতামূলক, তারা পারে না) */
    public function disable(Request $request): JsonResponse
    {
        if ($request->user()->requiresTwoFactor()) {
            return $this->fail('আপনার রোলের জন্য 2FA বাধ্যতামূলক, তাই বন্ধ করা যাবে না', 409);
        }

        $data = $request->validate(['password' => ['required', 'string']], ['password.required' => 'পাসওয়ার্ড দিন']);

        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)) {
            return $this->fail('পাসওয়ার্ড সঠিক নয়', 422, ['password' => ['পাসওয়ার্ড সঠিক নয়']]);
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_enabled' => false])->saveQuietly();
        AuditLogger::log('two_factor_disabled', $user, [], [], $user->id);

        return $this->ok(['two_factor_enabled' => false], '2FA বন্ধ হয়েছে');
    }
}
