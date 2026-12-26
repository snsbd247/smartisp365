<?php

namespace App\Modules\Hrm\Support;

use App\Modules\Core\Models\Setting;

/** হাজিরা ও বেতনের নিয়ম (settings group `hrm`) */
final class HrmSettings
{
    public const GROUP = 'hrm';

    public const DEFAULTS = [
        'office_start' => '09:00',
        'office_end' => '18:00',
        'late_after' => 15,         // এত মিনিট পর পর্যন্ত এলে দেরি ধরা হয় না
        'weekly_off' => [5],        // 0 = রবি … 5 = শুক্র, 6 = শনি
        'gps_required' => true,     // ফোন থেকে হাজিরা দিতে লোকেশন লাগবে
        'gps_radius' => 0,          // অফিস থেকে এত মিটারের মধ্যে থাকতে হবে; 0 = যেকোনো জায়গা থেকে
        'deduct_absent' => false,   // হাজিরা না থাকলে বেতন কাটবে
        'late_days' => 0,           // এত দিন দেরি = ১ দিনের বেতন কাটা; 0 = কাটে না
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }
}
