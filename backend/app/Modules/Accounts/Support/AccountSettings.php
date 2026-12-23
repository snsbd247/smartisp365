<?php

namespace App\Modules\Accounts\Support;

use App\Modules\Core\Models\Setting;

final class AccountSettings
{
    public const GROUP = 'accounts';

    public const DEFAULTS = [
        'expense_approval_above' => 5000, // এর বেশি খরচে অনুমোদন লাগে (accounts.approve থাকলে লাগে না)
        'wallet_scope' => 'staff',        // কার নেওয়া নগদ তার হাতে থাকে: staff = স্টাফ অ্যাপ, all = অফিসের সবাইও
        'locked_until' => null,           // এই তারিখ পর্যন্ত হিসাব বন্ধ, আর বদলানো যায় না
        'dedicated_auto' => true,         // ডেডিকেটেড ক্লায়েন্টের মাসিক বিল ও ভেন্ডরের মাসিক বিল নিজে তৈরি
        'vat_signatory' => null,          // মূসক-৬.৩ এ স্বাক্ষরকারীর নাম
        'vat_signatory_title' => null,    // পদবি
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
