<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\LoginRecorder;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\CustomerSelfResource;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\CustomerLogin;
use App\Modules\Customer\Support\Rules;
use App\Modules\Notification\Services\OtpService;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Notification\Services\SmsSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * কাস্টমার পোর্টাল লগিন (`/login`) — কাস্টমার আইডি + পাসওয়ার্ড (নিজে না বদলালে মোবাইল নম্বর), অথবা মোবাইলে আসা কোড (OTP; SMS প্রোভাইডার বসানো থাকলে)।
 * ওয়েব পোর্টাল সেশনে থাকে; মোবাইল অ্যাপ `device_name` পাঠিয়ে Bearer টোকেন নেয়।
 */
class CustomerAuthController extends Controller
{
    use ApiResponse;

    private const INVALID = 'কাস্টমার আইডি বা পাসওয়ার্ড সঠিক নয়';

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:64'],
        ], [
            'login.required' => 'কাস্টমার আইডি দিন',
            'password.required' => 'পাসওয়ার্ড দিন',
        ]);

        $login = trim($data['login']);
        $customer = CustomerLogin::find($login);
        if (! $customer && SmsService::normalize($login)) { // নম্বরটা আমাদের কারও কি না তা জানানো হয় না
            return $this->fail('মোবাইল নম্বর নয়, কাস্টমার আইডি দিন (যেমন 000123)। আইডি বিলে ও SMS এ লেখা থাকে।', 422, ['login' => ['কাস্টমার আইডি দিন']]);
        }

        // একই পাসওয়ার্ড (যেমন কারও মোবাইল নম্বর) একের পর এক আইডিতে চেষ্টা: যে IP থেকেই আসুক, ঘণ্টায় ৩০ বারের পর বন্ধ
        $guess = 'portal-guess:'.hash('sha256', Rules::mobile($data['password']) ?: $data['password']);
        if (RateLimiter::tooManyAttempts($guess, 30)) {
            return $this->fail('অনেকবার চেষ্টা করা হয়েছে, কিছুক্ষণ পর আবার চেষ্টা করুন', 429);
        }
        if (! $customer || ! $customer->portalPasswordIs($data['password'])) {
            RateLimiter::hit($guess, 3600);
            AuditLogger::log('customer_login_failed', $customer, [], ['login' => $login], null);
            LoginRecorder::record($request, 'portal', 'failed', null, $customer);

            return $this->fail(self::INVALID, 422, ['login' => [self::INVALID]]);
        }

        if (! $customer->canUsePortal()) {
            AuditLogger::log('customer_login_denied', $customer, [], [], null);
            LoginRecorder::record($request, 'portal', 'denied', null, $customer);

            return $this->fail('এই অ্যাকাউন্টের পোর্টাল অ্যাক্সেস বন্ধ। অফিসে যোগাযোগ করুন।', 403);
        }

        return $this->complete($request, $customer, (bool) ($data['remember'] ?? false), $data['device_name'] ?? null);
    }

    /** লগিন পেজ জানতে চায় OTP দেখাবে কি না */
    public function options(): JsonResponse
    {
        return $this->ok(['otp' => SmsSettings::live()]);
    }

    /** কোড পাঠানো: আইডি বা মোবাইল (মোবাইলে একাধিক অ্যাকাউন্ট থাকলে আইডি লাগে) */
    public function sendOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:50']], ['login.required' => 'কাস্টমার আইডি বা মোবাইল নম্বর দিন']);
        if (! SmsSettings::live()) {
            return $this->fail('এখন কোড দিয়ে লগিন চালু নেই, পাসওয়ার্ড দিয়ে ঢুকুন', 409);
        }
        $customer = $this->otpCustomer($data['login']);
        if ($customer instanceof JsonResponse) {
            return $customer;
        }
        $otp->send($customer->mobile, 'login', $customer, $request->ip());

        return $this->ok(['to' => OtpService::mask($customer->mobile)], 'কোড পাঠানো হয়েছে: '.OtpService::mask($customer->mobile));
    }

    public function otpLogin(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:50'],
            'code' => ['required', 'digits:6'],
            'remember' => ['sometimes', 'boolean'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:64'],
        ], ['code.required' => 'কোড দিন', 'code.digits' => '৬ অঙ্কের কোড দিন']);
        $customer = $this->otpCustomer($data['login']);
        if ($customer instanceof JsonResponse) {
            return $customer;
        }
        if (! $otp->verify($customer->mobile, 'login', $data['code'])) {
            LoginRecorder::record($request, 'portal', 'failed', null, $customer);

            return $this->fail('কোড সঠিক নয় বা মেয়াদ শেষ', 422, ['code' => ['কোড সঠিক নয় বা মেয়াদ শেষ']]);
        }

        return $this->complete($request, $customer, (bool) ($data['remember'] ?? false), $data['device_name'] ?? null);
    }

    /** OTP এর জন্য কাস্টমার খোঁজা; না মিললে এরর রেসপন্স */
    private function otpCustomer(string $login): Customer|JsonResponse
    {
        $login = trim($login);
        $customer = Customer::where('code', $login)->first();
        if (! $customer && ($mobile = SmsService::normalize($login))) {
            $local = substr($mobile, 2);
            $matches = Customer::whereIn('mobile', [$local, $mobile, '+'.$mobile])->limit(2)->get();
            if ($matches->count() > 1) {
                return $this->fail('এই মোবাইলে একাধিক অ্যাকাউন্ট আছে। কাস্টমার আইডি দিন।', 422, ['login' => ['এই মোবাইলে একাধিক অ্যাকাউন্ট আছে। কাস্টমার আইডি দিন।']]);
            }
            $customer = $matches->first();
        }
        if (! $customer || ! $customer->canUsePortal() || ! $customer->mobile) {
            return $this->fail('এই আইডি/মোবাইলে পোর্টাল অ্যাকাউন্ট পাওয়া যায়নি', 422, ['login' => ['এই আইডি/মোবাইলে পোর্টাল অ্যাকাউন্ট পাওয়া যায়নি']]);
        }

        return $customer;
    }

    private function complete(Request $request, Customer $customer, bool $remember, ?string $device): JsonResponse
    {
        if ($device === null) {
            Auth::guard('customer')->login($customer, $remember);
            $request->session()->regenerate();
            $request->session()->put(Customer::SESSION_KEY, $customer->sessionMark());
        }

        $customer->forceFill(['portal_last_login_at' => now()])->saveQuietly();
        AuditLogger::log('customer_login', $customer, [], [], null);
        LoginRecorder::record($request, 'portal', 'success', null, $customer);

        if ($device === null) {
            return $this->ok(new CustomerSelfResource($customer), 'লগিন সফল');
        }

        $customer->tokens()->where('name', $device)->delete(); // এক ফোনে একটাই টোকেন
        $token = $customer->createToken($device, ['portal'])->plainTextToken;

        return $this->ok((new CustomerSelfResource($customer))->resolve($request) + ['token' => $token], 'লগিন সফল');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok(new CustomerSelfResource(Auth::guard('customer')->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        AuditLogger::log('customer_logout', Auth::guard('customer')->user(), [], [], null);

        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete(); // অ্যাপ: শুধু এই ফোনের টোকেন
        } else {
            Auth::guard('customer')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->ok(null, 'লগআউট হয়েছে');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $customer = Auth::guard('customer')->user();
        $data = $request->validate([
            // নিজের পাসওয়ার্ড না থাকলে (এখন মোবাইল নম্বরই পাসওয়ার্ড) বর্তমান পাসওয়ার্ড লাগে না
            'current_password' => [$customer->portal_password === null ? 'nullable' : 'required', 'string'],
            'password' => ['required', 'confirmed', Password::min(6)],
        ], [
            'current_password.required' => 'বর্তমান পাসওয়ার্ড দিন',
            'password.required' => 'নতুন পাসওয়ার্ড দিন',
            'password.confirmed' => 'দুইবার একই পাসওয়ার্ড দিন',
            'password.min' => 'পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে',
        ]);

        if ($customer->portal_password !== null && ! Hash::check((string) $data['current_password'], $customer->portal_password)) {
            return $this->fail('বর্তমান পাসওয়ার্ড সঠিক নয়', 422, ['current_password' => ['বর্তমান পাসওয়ার্ড সঠিক নয়']]);
        }

        $customer->setPortalPassword($data['password'])->save();
        if ($request->hasSession()) {
            $request->session()->put(Customer::SESSION_KEY, $customer->sessionMark()); // ওয়েবে এই ব্রাউজারের লগিন থাকে; অ্যাপের সব টোকেন বাতিল
        }

        return $this->ok(null, 'পাসওয়ার্ড পরিবর্তন হয়েছে');
    }
}
