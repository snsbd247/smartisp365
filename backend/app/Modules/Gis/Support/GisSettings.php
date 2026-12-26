<?php

namespace App\Modules\Gis\Support;

use App\Modules\Core\Models\Setting;

/** ম্যাপের সেটিংস (settings group `gis`) */
final class GisSettings
{
    public const GROUP = 'gis';

    public const DEFAULTS = [
        'tile_url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', // অন্য ম্যাপ কিনলে তার ঠিকানা (key সহ)
        'tile_attribution' => '© OpenStreetMap contributors',
        'lat' => 23.8103,   // খালি ম্যাপ কোথায় খুলবে (ডিফল্ট ঢাকা)
        'lng' => 90.4125,
        'zoom' => 12,
        'tx_power' => 3.0,  // PON থেকে বের হওয়া আলো (dBm); হিসাব করা সিগন্যালের জন্য
        'fiber_loss' => 0.35, // প্রতি কিলোমিটারে ক্ষয় (dB)
        'splice_loss' => 0.1, // প্রতি জোড়ায় ক্ষয় (dB)
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }
}
