<?php

namespace App\Modules\Package\Support;

use App\Modules\Core\Models\Setting;

final class UpsellSettings
{
    public const GROUP = 'upsell';

    public const DEFAULTS = [
        'enabled' => false,      // পোর্টালে আপগ্রেড অফার দেখানো
        'min_months' => 3,       // কমপক্ষে কত মাসের পুরোনো কানেকশন হলে অফার
        'max_offers' => 2,       // একটি লাইনে সর্বোচ্চ কয়টা প্যাকেজ দেখানো
        'allow_due' => false,    // বকেয়া থাকলেও অফার দেখানো
        'note' => '',            // অফারের সাথে নিজের লেখা (ঐচ্ছিক)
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
