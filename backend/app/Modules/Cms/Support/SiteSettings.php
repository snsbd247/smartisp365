<?php

namespace App\Modules\Cms\Support;

use App\Modules\Core\Models\Setting;

/** ওয়েবসাইটের সেটিংস (settings group `website`) */
final class SiteSettings
{
    public const GROUP = 'website';

    public const DEFAULTS = [
        'content' => [],             // সব পাতার লেখা ও ছবি (SiteContent)
        'seo_title' => null,         // হোম পেজের শিরোনাম; খালি = কোম্পানির নাম
        'seo_description' => null,
        'google_verification' => null,
        'contact_form' => true,
        'coverage_note' => null,
        'coverage_spots' => [],      // [{name, lat, lng, radius (মিটার)}] — কভারেজ ম্যাপের বৃত্ত
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }
}
