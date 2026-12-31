<?php

namespace App\Modules\Customer\Support;

use App\Modules\Core\Models\Setting;

final class ReferralSettings
{
    public const GROUP = 'referral';

    public const DEFAULTS = [
        'enabled' => false,       // রেফারেল চালু
        'reward_amount' => 0,     // যে এনেছে তার পরের বিলে কত ছাড়
        'reward_referred' => 0,   // যে এসেছে তার প্রথম বিলে কত ছাড়
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }
}
