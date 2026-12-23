<?php

namespace App\Modules\Field\Services;

use App\Modules\Core\Models\Setting;

/** আবেদন ও মাঠের কাজের সেটিংস (settings group `field`) */
final class FieldSettings
{
    public const GROUP = 'field';

    public const DEFAULTS = [
        'website_form' => true,    // ওয়েবসাইটে আবেদনের ফর্ম
        'otp' => true,             // কাজ শেষে কাস্টমারের OTP (SMS চালু থাকলে)
        'photo_required' => false, // অন্তত একটা ছবি ছাড়া কাজ শেষ করা যাবে না
        'checkin_radius' => 200,   // ঠিকানা থেকে এত মিটারের বেশি দূরে check-in করলে চিহ্নিত
        'resolve_ticket' => true,  // মেরামত শেষ হলে টিকেটও "সমাধান হয়েছে"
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
