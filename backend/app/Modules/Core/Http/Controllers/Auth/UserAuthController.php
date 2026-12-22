<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Resources\UserResource;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\LoginRecorder;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use PragmaRX\Google2FA\Google2FA;

/**
 * Studio (/studio), Staff (/staff), Reseller (/reseller) প্যানেলের লগিন।
 * রাউটের `panel` ডিফল্ট থেকে কোন প্যানেল বোঝা যায় (Modules/Core/routes.php)।
 */
class UserAuthController extends Controller
{
    use ApiResponse;

    private const TWO_FACTOR_SESSION = 'auth.two_factor_pending';
    private const TWO_FACTOR_TTL = 300; // সেকেন্ড

    public function login(Request $request): JsonResponse
    {
        $panel = $request->route('panel');
        $data = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ], [
            'login.required' => 'মোবাইল নম্বর বা ইমেইল দিন',
            'password.required' => 'পাসওয়ার্ড দিন',
        ]);

        $login = trim($data['login']);
        $user = User::with('roles', 'reseller')
            ->where(fn ($q) => $q->where('mobile', $login)->orWhere('email', $login))
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            AuditLogger::log('login_failed', $user, [], ['panel' => $panel, 'login' => $login], $user?->id);
            LoginRecorder::record($request, $panel, 'failed', $user);

            return $this->fail('মোবাইল/ইমেইল বা পাসওয়ার্ড সঠিক নয়', 422, ['login' => ['মোবাইল/ইমেইল বা পাসওয়ার্ড সঠিক নয়']]);
        }

        if ($error = $this->panelError($user, $panel)) {
            AuditLogger::log('login_denied', $user, [], ['panel' => $panel, 'reason' => $error], $user->id);
            LoginRecorder::record($request, $panel, 'denied', $user);

            return $this->fail($error, 403);
        }

        $remember = (bool) ($data['remember'] ?? false);

        if ($panel === Panel::STUDIO && $user->two_factor_enabled) {
            $request->session()->put(self::TWO_FACTOR_SESSION, [
                'user_id' => $user->id,
                'panel' => $panel,
                'remember' => $remember,
                'expires_at' => now()->addSeconds(self::TWO_FACTOR_TTL)->timestamp,
            ]);

            return $this->ok(['two_factor_required' => true], 'Authenticator অ্যাপের ৬ সংখ্যার কোড দিন');
        }

        return $this->completeLogin($request, $user, $panel, $remember);
    }

    public function twoFactorChallenge(Request $request, Google2FA $google2fa): JsonResponse
    {
        $panel = $request->route('panel');
        $data = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => '৬ সংখ্যার কোড দিন',
            'code.digits' => 'কোডটি ৬ সংখ্যার হতে হবে',
        ]);

        $pending = $request->session()->get(self::TWO_FACTOR_SESSION);
        if (! $pending || $pending['panel'] !== $panel || $pending['expires_at'] < now()->timestamp) {
            $request->session()->forget(self::TWO_FACTOR_SESSION);

            return $this->fail('সময় শেষ হয়ে গেছে, আবার লগিন করুন', 419);
        }

        $user = User::with('roles', 'reseller')->find($pending['user_id']);
        if (! $user || ! $user->two_factor_secret || ! $google2fa->verifyKey($user->two_factor_secret, $data['code'], 1)) {
            AuditLogger::log('two_factor_failed', $user, [], ['panel' => $panel], $user?->id);
            LoginRecorder::record($request, $panel, 'two_factor_failed', $user);

            return $this->fail('কোডটি সঠিক নয়', 422, ['code' => ['কোডটি সঠিক নয়']]);
        }

        $request->session()->forget(self::TWO_FACTOR_SESSION);

        return $this->completeLogin($request, $user, $panel, $pending['remember']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'branch', 'reseller');

        return $this->ok(new UserResource($user));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        AuditLogger::log('logout', $user, [], ['panel' => $request->route('panel')], $user?->id);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->ok(null, 'লগআউট হয়েছে');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.required' => 'বর্তমান পাসওয়ার্ড দিন',
            'password.required' => 'নতুন পাসওয়ার্ড দিন',
            'password.confirmed' => 'দুইবার একই পাসওয়ার্ড দিন',
            'password.min' => 'পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে',
            'password.letters' => 'পাসওয়ার্ডে অন্তত একটি অক্ষর থাকতে হবে',
            'password.numbers' => 'পাসওয়ার্ডে অন্তত একটি সংখ্যা থাকতে হবে',
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            return $this->fail('বর্তমান পাসওয়ার্ড সঠিক নয়', 422, ['current_password' => ['বর্তমান পাসওয়ার্ড সঠিক নয়']]);
        }

        $user->forceFill(['password' => $data['password']])->save();
        AuditLogger::log('password_changed', $user, [], [], $user->id);

        return $this->ok(null, 'পাসওয়ার্ড পরিবর্তন হয়েছে');
    }

    /** প্যানেলে ঢোকার যোগ্যতা যাচাই; সমস্যা থাকলে বার্তা, না থাকলে null */
    private function panelError(User $user, string $panel): ?string
    {
        if (! $user->isActive()) {
            return 'অ্যাকাউন্টটি নিষ্ক্রিয়। এডমিনের সাথে যোগাযোগ করুন।';
        }
        if ($user->panel() !== $panel) {
            return 'এই অ্যাকাউন্ট দিয়ে এখানে লগিন করা যাবে না';
        }
        if ($panel === Panel::RESELLER && ! $user->reseller?->isActive()) {
            return 'রিসেলার অ্যাকাউন্টটি সক্রিয় নয়। এডমিনের সাথে যোগাযোগ করুন।';
        }

        return null;
    }

    private function completeLogin(Request $request, User $user, string $panel, bool $remember): JsonResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->saveQuietly();
        AuditLogger::log('login', $user, [], ['panel' => $panel], $user->id);
        LoginRecorder::record($request, $panel, 'success', $user);

        $user->load('roles', 'branch', 'reseller');

        return $this->ok(new UserResource($user), 'লগিন সফল');
    }
}
