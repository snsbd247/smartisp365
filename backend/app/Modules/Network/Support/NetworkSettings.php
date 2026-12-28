<?php

namespace App\Modules\Network\Support;

use App\Modules\Core\Models\Setting;

/** সেটিংস → নেটওয়ার্ক (settings group `network`) */
final class NetworkSettings
{
    public const GROUP = 'network';

    public const DEFAULTS = [
        'poll_minutes' => 2,          // কত মিনিট পরপর রাউটার থেকে অনলাইন তালিকা
        'usage_minutes' => 5,         // কত মিনিট পরপর ডাটা ব্যবহারের কাউন্টার
        'suspend_mode' => 'disable',  // disable = লাইন বন্ধ; redirect = কানেক্ট হবে, শুধু "বিল বকেয়া" পেজ
        'mac_lock' => false,          // কানেকশনে MAC দেওয়া থাকলে শুধু ওই ডিভাইস থেকে লগিন
        'arp_lock' => false,          // Static কানেকশনে IP ও MAC রাউটারের ARP তালিকায় বেঁধে রাখা
        'default_router_id' => null,  // নতুন কানেকশনে রাউটার না বাছলে
        'voucher_online' => false,    // ওয়েবসাইটে Hotspot ভাউচার বিক্রি
        'voucher_router_id' => null,  // লিংকে রাউটার না থাকলে ভাউচার কোন রাউটারের
        'server_address' => null,     // রাউটার থেকে এই সার্ভারের ঠিকানা (স্ক্রিপ্ট ও লগিন পেজে), যেমন 103.154.48.25
        'graph_minute_days' => 3,     // ইন্টারফেস গ্রাফ: ১ মিনিটের তথ্য কত দিন
        'graph_five_days' => 45,      // ৫ মিনিটের তথ্য কত দিন
        'graph_hour_days' => 730,     // ১ ঘণ্টার তথ্য কত দিন
    ];

    /** রাউটারে আমাদের বানানো জিনিসের নাম এগুলো দিয়ে শুরু */
    public const UNPAID = 'sisp-unpaid';

    public const BLOCKED = 'sisp-blocked';

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }
}
