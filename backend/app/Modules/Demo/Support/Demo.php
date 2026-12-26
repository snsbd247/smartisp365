<?php

namespace App\Modules\Demo\Support;

use App\Modules\Core\Models\Setting;

/**
 * ডেমো তথ্য চেনার নিয়ম (architecture.md §৭ "ডেমো তথ্য")।
 * ডেমো রাউটার, OLT ও switch এর IP সবসময় 192.0.2.x (RFC 5737: উদাহরণের জন্য রাখা, আসল নেটওয়ার্কে থাকে না); মোবাইল 01300000xxx।
 * এগুলোতে কখনো আসল সংযোগ বা SMS যায় না।
 */
final class Demo
{
    public const GROUP = 'demo';

    public const NET = '192.0.2.';

    public const MOBILE = '01300000';

    /** demo:seed এর তালিকা; ডেমো তথ্য না থাকলে null */
    public static function manifest(): ?array
    {
        return Setting::get(self::GROUP, 'manifest');
    }

    public static function device(?string $host): bool
    {
        return str_starts_with((string) $host, self::NET);
    }

    /** ডেমো তথ্য থাকা অবস্থায় এই নম্বরে আসল SMS যায় না (01 বা 8801 দুভাবেই লেখা চলে) */
    public static function mobile(?string $number): bool
    {
        $digits = preg_replace('/^88/', '', (string) preg_replace('/\D/', '', (string) $number));

        return str_starts_with($digits, self::MOBILE) && self::manifest() !== null;
    }
}
