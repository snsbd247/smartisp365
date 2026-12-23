<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Services\OtpService;
use App\Modules\Notification\Services\SmsSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** KYC: কাস্টমারের মোবাইল যাচাই — কোড কাস্টমারের ফোনে যায়, কাস্টমার স্টাফকে বলে */
class MobileVerifyController extends Controller
{
    use ApiResponse;

    public function __construct(private OtpService $otp) {}

    public function send(Request $request, Customer $customer): JsonResponse
    {
        if (! $customer->mobile) {
            return $this->fail('কাস্টমারের মোবাইল নম্বর নেই', 422);
        }
        if (! SmsSettings::live()) {
            return $this->fail('SMS প্রোভাইডার বসানো নেই (টেস্ট মোড) — আগে সেটিংস → SMS ঠিক করুন', 409);
        }
        $this->otp->send($customer->mobile, 'verify', $customer, $request->ip());

        return $this->ok(['to' => OtpService::mask($customer->mobile)], 'কোড পাঠানো হয়েছে: '.OtpService::mask($customer->mobile));
    }

    public function verify(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.required' => 'কোড দিন', 'code.digits' => '৬ অঙ্কের কোড দিন']);
        if (! $customer->mobile || ! $this->otp->verify($customer->mobile, 'verify', $data['code'])) {
            return $this->fail('কোড সঠিক নয় বা মেয়াদ শেষ', 422, ['code' => ['কোড সঠিক নয় বা মেয়াদ শেষ']]);
        }
        $customer->forceFill(['mobile_verified_at' => now()])->save();
        AuditLogger::log('mobile_verified', $customer, [], ['mobile' => $customer->mobile]);

        return $this->ok(['mobile_verified_at' => $customer->mobile_verified_at->toIso8601String()], 'মোবাইল যাচাই হয়েছে');
    }
}
