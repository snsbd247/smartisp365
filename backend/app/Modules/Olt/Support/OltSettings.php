<?php

namespace App\Modules\Olt\Support;

use App\Modules\Core\Models\Setting;

/** OLT, ONU ও switch এর সেটিংস (settings group `olt`) */
final class OltSettings
{
    public const GROUP = 'olt';

    public const DEFAULTS = [
        'device_minutes' => 5,   // ডিভাইস চালু কি না, পোর্ট ও ট্রাফিক
        'onu_minutes' => 15,     // ONU এর অবস্থা ও সিগন্যাল
        'signal_good' => -25.0,  // এর চেয়ে ভালো = সবুজ
        'signal_bad' => -27.0,   // এর চেয়ে খারাপ = লাল; মাঝে হলুদ
        'mass_down' => 5,        // এক PON পোর্টে একসাথে এতগুলো বন্ধ হলে অ্যালার্ট
        'signal_alert' => true,  // খারাপ সিগন্যালের ONU থাকলে OLT প্রতি একটা অ্যালার্ট
        'history_days' => 90,    // সিগন্যালের ইতিহাস কত দিন
        'traps' => false,        // ডিভাইস খবর (SNMP Trap) পাঠালে সাথে সাথে পড়া (devices:traps)
        'trap_port' => 1162,     // ১৬২ এ শুনতে root লাগে
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** good / weak / bad; মান না থাকলে null */
    public static function level(?float $rx): ?string
    {
        $s = self::all();

        return match (true) {
            $rx === null => null,
            $rx > $s['signal_good'] => 'good',
            $rx >= $s['signal_bad'] => 'weak',
            default => 'bad',
        };
    }

    /** সিগন্যালের বাংলা নাম: ভালো / দুর্বল / খারাপ; rx না থাকলে null */
    public static function levelLabel(?float $rx): ?string
    {
        return match (self::level($rx)) {
            'good' => 'ভালো',
            'weak' => 'দুর্বল',
            'bad' => 'খারাপ',
            default => null,
        };
    }
}
