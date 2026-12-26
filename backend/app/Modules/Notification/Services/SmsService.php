<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Demo\Support\Demo;
use App\Modules\Notification\Jobs\SendSms;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsTemplate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SMS পাঠানোর এক জায়গা: লগে লেখা (queued) → queue (`notifications`) → প্রোভাইডার → sent / failed / test।
 * OTP এর মতো জরুরি SMS সাথে সাথে ($now)।
 */
class SmsService
{
    /** বাংলাদেশের মোবাইল নম্বর → 8801XXXXXXXXX; সঠিক না হলে null */
    public static function normalize(?string $number): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $number);
        if (preg_match('/^(?:88)?(01[3-9]\d{8})$/', $digits, $m)) {
            return '88'.$m[1];
        }

        return null;
    }

    /** কয় ভাগে যাবে: ইংরেজি ১৬০ (একাধিক হলে ১৫৩), বাংলা/ইউনিকোড ৭০ (একাধিক হলে ৬৭) অক্ষরে এক ভাগ */
    public static function parts(string $body): int
    {
        $length = mb_strlen($body);
        if ($length === 0) {
            return 1;
        }
        $unicode = (bool) preg_match('/[^\x{000A}\x{000D}\x{0020}-\x{007E}£¥èéùìòÇØøÅå_ÆæßÉ¡ÄÖÑÜ§¿äöñüà€]/u', $body);
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];

        return min(255, $length <= $single ? 1 : (int) ceil($length / $multi));
    }

    /** টেমপ্লেটের {চলক} বসানো; অজানা {চলক} যেমন আছে তেমন থাকে */
    public static function fill(string $body, array $vars): string
    {
        $vars += self::companyVars();
        $pairs = [];
        foreach ($vars as $key => $value) {
            $pairs['{'.$key.'}'] = (string) $value;
        }

        return trim(strtr($body, $pairs));
    }

    /** @return array{company: string, hotline: string} */
    public static function companyVars(): array
    {
        $company = Setting::group('company');

        return [
            'company' => (string) ($company['name'] ?? config('app.name')),
            'hotline' => (string) ($company['hotline'] ?? $company['phone'] ?? ''),
        ];
    }

    /** চালু অটো টেমপ্লেট (বন্ধ বা না থাকলে null) */
    public static function template(string $key): ?SmsTemplate
    {
        return SmsTemplate::where('key', $key)->where('is_active', true)->first();
    }

    /**
     * meta এর log_body = লগে যা থাকবে (যেমন OTP এর কোড ঢাকা)
     *
     * @param  array{customer_id?: int, batch_id?: int, template_key?: string, created_by?: int, log_body?: string}  $meta
     */
    public function send(string $to, string $body, array $meta = [], bool $now = false): ?NotificationLog
    {
        $number = self::normalize($to);
        if (! $number || trim($body) === '') {
            return null;
        }
        $log = NotificationLog::create([
            'channel' => 'sms', 'to' => $number, 'body' => $meta['log_body'] ?? $body, 'parts' => self::parts($body), 'status' => 'queued',
            'customer_id' => $meta['customer_id'] ?? null, 'batch_id' => $meta['batch_id'] ?? null,
            'template_key' => $meta['template_key'] ?? null, 'created_by' => $meta['created_by'] ?? Auth::guard('web')->id(),
        ]);
        if ($now) {
            $this->deliver($log, $body);
        } else {
            SendSms::dispatch($log->id); // database queue: লগের সাথে একই transaction এ জমা হয়
        }

        return $log;
    }

    /** প্রোভাইডারে পাঠানো (job থেকে, বা $now হলে সাথে সাথে)। $body না দিলে লগের লেখা */
    public function deliver(NotificationLog $log, ?string $body = null): NotificationLog
    {
        if ($log->status !== 'queued') {
            return $log;
        }
        if (Demo::mobile($log->to)) {
            $log->update(['status' => 'test', 'provider' => 'demo', 'sent_at' => now()]);

            return $log;
        }
        $gateway = SmsSettings::gateway();
        try {
            $result = $gateway->send($log->to, $body ?? $log->body);
        } catch (Throwable $e) {
            Log::warning('SMS পাঠাতে সমস্যা: '.$e::class);
            $result = Sms\SmsResult::fail('পাঠাতে সমস্যা ('.class_basename($e).')');
        }
        $log->update([
            'status' => $result->test ? 'test' : ($result->ok ? 'sent' : 'failed'),
            'provider' => $gateway->name(),
            'provider_message_id' => $result->messageId ?: null,
            'error' => $result->error,
            'sent_at' => $result->ok ? now() : null,
        ]);

        return $log;
    }
}
