<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\LoginRecorder;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\CustomerSelfResource;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/** কাস্টমার পোর্টাল লগিন (`/login`) — কাস্টমার আইডি বা মোবাইল + পাসওয়ার্ড। OTP লগিন ফেজ ৫ এ (SMS gateway লাগবে)। */
class CustomerAuthController extends Controller
{
    use ApiResponse;

    private const INVALID = 'কাস্টমার আইডি/মোবাইল বা পাসওয়ার্ড সঠিক নয়';

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ], [
            'login.required' => 'কাস্টমার আইডি বা মোবাইল নম্বর দিন',
            'password.required' => 'পাসওয়ার্ড দিন',
        ]);

        $login = trim($data['login']);
        $customer = Customer::where('code', $login)->first();

        if (! $customer) {
            $byMobile = Customer::where('mobile', $login)->limit(2)->get();
            if ($byMobile->count() > 1) {
                return $this->fail('এই মোবাইলে একাধিক অ্যাকাউন্ট আছে। কাস্টমার আইডি দিয়ে লগিন করুন।', 422,
                    ['login' => ['এই মোবাইলে একাধিক অ্যাকাউন্ট আছে। কাস্টমার আইডি দিয়ে লগিন করুন।']]);
            }
            $customer = $byMobile->first();
        }

        if (! $customer || ! $customer->portal_password || ! Hash::check($data['password'], $customer->portal_password)) {
            AuditLogger::log('customer_login_failed', $customer, [], ['login' => $login], null);
            LoginRecorder::record($request, 'portal', 'failed', null, $customer);

            return $this->fail(self::INVALID, 422, ['login' => [self::INVALID]]);
        }

        if (! $customer->canUsePortal()) {
            AuditLogger::log('customer_login_denied', $customer, [], [], null);
            LoginRecorder::record($request, 'portal', 'denied', null, $customer);

            return $this->fail('এই অ্যাকাউন্টের পোর্টাল অ্যাক্সেস বন্ধ। অফিসে যোগাযোগ করুন।', 403);
        }

        Auth::guard('customer')->login($customer, (bool) ($data['remember'] ?? false));
        $request->session()->regenerate();

        $customer->forceFill(['portal_last_login_at' => now()])->saveQuietly();
        AuditLogger::log('customer_login', $customer, [], [], null);
        LoginRecorder::record($request, 'portal', 'success', null, $customer);

        return $this->ok(new CustomerSelfResource($customer), 'লগিন সফল');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok(new CustomerSelfResource(Auth::guard('customer')->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        AuditLogger::log('customer_logout', Auth::guard('customer')->user(), [], [], null);

        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->ok(null, 'লগআউট হয়েছে');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(6)],
        ], [
            'current_password.required' => 'বর্তমান পাসওয়ার্ড দিন',
            'password.required' => 'নতুন পাসওয়ার্ড দিন',
            'password.confirmed' => 'দুইবার একই পাসওয়ার্ড দিন',
            'password.min' => 'পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে',
        ]);

        $customer = Auth::guard('customer')->user();
        if (! Hash::check($data['current_password'], $customer->portal_password)) {
            return $this->fail('বর্তমান পাসওয়ার্ড সঠিক নয়', 422, ['current_password' => ['বর্তমান পাসওয়ার্ড সঠিক নয়']]);
        }

        $customer->forceFill(['portal_password' => $data['password']])->save();

        return $this->ok(null, 'পাসওয়ার্ড পরিবর্তন হয়েছে');
    }
}
