<?php

namespace App\Modules\Notification\Services;

use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\OtpCode;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * মোবাইলে ৬ অঙ্কের কোড (architecture.md §১১): একই নম্বরে ১ মিনিটে ১টা, দিনে সর্বোচ্চ ১০টা; ৫ মিনিট চলে, ৫ বার ভুল হলে বাতিল।
 * কোড কোথাও খোলা অবস্থায় থাকে না — ডাটাবেসে HMAC, SMS লগে "******"।
 */
class OtpService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const PER_DAY = 10;

    public function __construct(private SmsService $sms) {}

    /** কোড পাঠায়; SMS না গেলে 503 */
    public function send(string $mobile, string $purpose, ?Customer $customer = null, ?string $ip = null): void
    {
        $number = SmsService::normalize($mobile) ?? throw ValidationException::withMessages(['mobile' => 'মোবাইল নম্বর সঠিক নয়']);
        $last = OtpCode::where('mobile', $number)->where('purpose', $purpose)->latest('id')->first();
        if ($last && $last->created_at->gt(now()->subMinute())) {
            $wait = 60 - (int) $last->created_at->diffInSeconds(now());
            throw new HttpException(429, "একটু পরে আবার চেষ্টা করুন ({$wait} সেকেন্ড)");
        }
        if (OtpCode::where('mobile', $number)->where('created_at', '>=', today())->count() >= self::PER_DAY) {
            throw new HttpException(429, 'আজ এই নম্বরে অনেকবার কোড পাঠানো হয়েছে, কাল আবার চেষ্টা করুন');
        }
        $code = (string) random_int(100000, 999999);
        $template = SmsService::template('otp')?->body ?? '{company}: আপনার যাচাই কোড {otp}। ৫ মিনিট পর্যন্ত চলবে, কাউকে বলবেন না।';
        $body = SmsService::fill($template, ['otp' => $code]);
        if (! str_contains($body, $code)) {
            $body .= " কোড: {$code}"; // টেমপ্লেটে {otp} মুছে ফেললেও কোড যাবে
        }

        OtpCode::where('mobile', $number)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]); // আগেরগুলো বাতিল
        OtpCode::create([
            'mobile' => $number, 'purpose' => $purpose, 'customer_id' => $customer?->id, 'code_hash' => $this->hash($number, $code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES), 'ip' => $ip,
        ]);
        $log = $this->sms->send($number, $body, [
            'customer_id' => $customer?->id, 'template_key' => 'otp', 'log_body' => str_replace($code, '******', $body),
        ], now: true);
        if (! $log || $log->status === 'failed') {
            throw new HttpException(503, 'কোড পাঠানো যায়নি, একটু পরে আবার চেষ্টা করুন');
        }
    }

    /** সঠিক হলে কোডটা ব্যবহৃত হয়ে যায় */
    public function verify(string $mobile, string $purpose, string $code): bool
    {
        $number = SmsService::normalize($mobile);
        $otp = $number ? OtpCode::where('mobile', $number)->where('purpose', $purpose)->whereNull('used_at')->latest('id')->first() : null;
        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= self::MAX_ATTEMPTS) {
            return false;
        }
        if (! hash_equals($otp->code_hash, $this->hash($number, trim($code)))) {
            $otp->increment('attempts');

            return false;
        }
        $otp->update(['used_at' => now()]);

        return true;
    }

    /** মোবাইল নম্বর ঢেকে দেখানো: 01*****678 */
    public static function mask(string $mobile): string
    {
        $local = substr((string) SmsService::normalize($mobile), 2) ?: $mobile;

        return substr($local, 0, 2).str_repeat('*', max(0, strlen($local) - 5)).substr($local, -3);
    }

    private function hash(string $number, string $code): string
    {
        return hash_hmac('sha256', $number.'|'.$code, (string) config('app.key'));
    }
}
