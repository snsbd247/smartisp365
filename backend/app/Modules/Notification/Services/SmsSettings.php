<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Notification\Services\Sms\BulkSmsBdGateway;
use App\Modules\Notification\Services\Sms\CustomGateway;
use App\Modules\Notification\Services\Sms\LogGateway;
use App\Modules\Notification\Services\Sms\SmsGateway;
use App\Modules\Notification\Services\Sms\SmsNetBdGateway;
use App\Modules\Notification\Services\Sms\WhatsAppGateway;
use Illuminate\Support\Str;

/** SMS প্রোভাইডার ও অটো SMS এর সেটিং (settings group `sms`; api_key এনক্রিপ্টেড) */
final class SmsSettings
{
    public const GROUP = 'sms';

    /** log = টেস্ট মোড: কিছু পাঠায় না, শুধু লগে "টেস্ট" হিসেবে থাকে */
    public const DRIVERS = ['log', 'bulksmsbd', 'smsnetbd', 'custom', 'whatsapp'];

    public const DEFAULTS = [
        'driver' => 'log',
        'sender_id' => '',
        'custom_url' => '',       // custom: {api_key} {sender} {to} {message} বসানো URL
        'custom_method' => 'GET', // GET / POST (POST এ URL এর query অংশ form হিসেবে যায়)
        'custom_success' => '',   // উত্তরে এই লেখা থাকলে সফল (খালি = HTTP 200 হলেই)
        'whatsapp_phone_id' => '',   // whatsapp: WhatsApp Business নম্বরের ID
        'whatsapp_template' => '',   // approved টেমপ্লেটের নাম (খালি = সাধারণ text, ২৪ ঘণ্টার ভিতরে)
        'whatsapp_lang' => 'bn',     // টেমপ্লেটের ভাষার কোড
        'expiry_reminder_days' => '7,3,1', // মেয়াদ শেষের কত দিন আগে রিমাইন্ডার (কমা দিয়ে একাধিক); 0 বা খালি = বন্ধ
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** রিমাইন্ডারের দিনগুলো, বড় থেকে ছোট — "7,3,1" → [7,3,1]; বন্ধ হলে খালি */
    public static function reminderOffsets(): array
    {
        $days = [];
        foreach (explode(',', (string) self::get('expiry_reminder_days')) as $part) {
            $n = (int) trim($part);
            if ($n >= 1 && $n <= 15) {
                $days[] = $n;
            }
        }
        $days = array_values(array_unique($days));
        rsort($days);

        return $days;
    }

    /** প্রোভাইডারের ডেলিভারি রিপোর্ট আসার গোপন টোকেন (webhook URL এ বসে); প্রথমবার নিজেই তৈরি হয় */
    public static function dlrToken(): string
    {
        $token = (string) Setting::get(self::GROUP, 'dlr_token');
        if ($token === '') {
            $token = Str::random(40);
            Setting::put(self::GROUP, 'dlr_token', $token);
        }

        return $token;
    }

    public static function apiKey(): ?string
    {
        return Setting::get(self::GROUP, 'api_key');
    }

    /** আসল প্রোভাইডার বসানো আছে কি না (টেস্ট মোডে false) */
    public static function live(): bool
    {
        return self::get('driver') !== 'log';
    }

    public static function gateway(): SmsGateway
    {
        $settings = self::all();
        $key = (string) self::apiKey();

        return match ($settings['driver']) {
            'bulksmsbd' => new BulkSmsBdGateway($key, $settings['sender_id']),
            'smsnetbd' => new SmsNetBdGateway($key, $settings['sender_id']),
            'custom' => new CustomGateway($key, $settings['sender_id'], $settings['custom_url'], $settings['custom_method'], $settings['custom_success']),
            'whatsapp' => new WhatsAppGateway($key, $settings['sender_id'], $settings['whatsapp_phone_id'], $settings['whatsapp_template'], $settings['whatsapp_lang'] ?: 'bn'),
            default => new LogGateway,
        };
    }
}
