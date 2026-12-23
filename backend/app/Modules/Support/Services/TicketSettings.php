<?php

namespace App\Modules\Support\Services;

use App\Modules\Core\Models\Setting;

/** টিকেটের নিয়ম (Studio → সেটিংস → টিকেট ও SLA) */
final class TicketSettings
{
    public const GROUP = 'tickets';

    public const DEFAULTS = [
        'sla_urgent' => 2,     // ঘণ্টা — অগ্রাধিকার অনুযায়ী কত সময়ের মধ্যে সমাধান (ধরনে আলাদা সময় থাকলে সেটা)
        'sla_high' => 6,
        'sla_medium' => 24,
        'sla_low' => 72,
        'auto_close_days' => 3, // "সমাধান হয়েছে" এর কত দিন পর নিজে বন্ধ; 0 = বন্ধ হবে না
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
