<?php

namespace App\Modules\Billing\Support;

use App\Modules\Core\Models\Setting;

final class BillingSettings
{
    public const GROUP = 'billing';

    public const DEFAULTS = [
        'auto_invoice' => true,        // মেয়াদ শেষের আগে নিজে বিল তৈরি
        'invoice_days_before' => 5,    // মেয়াদ শেষের কত দিন আগে
        'auto_suspend' => true,        // মেয়াদ + grace শেষে বন্ধ
        'default_grace_days' => 0,     // নতুন কানেকশনে
        'first_due_days' => 7,         // নতুন কানেকশনের প্রথম বিল দেওয়ার সময়
        'renew_from' => 'payment',     // বন্ধ থাকার পর বিল দিলে মেয়াদ: payment = সেদিন থেকে, expiry = আগের মেয়াদের পর থেকে
        'vat_percent' => 0,            // বিলের সাথে যোগ হবে
        'vat_mode' => 'exclusive',     // exclusive = দামের উপর ভ্যাট যোগ, inclusive = দামের ভিতরেই ভ্যাট
        'waiver_approval_above' => 500, // একটা বিলে এর বেশি মওকুফে অনুমোদন লাগবে (billing.approve থাকলে লাগে না)
        'temp_extend_max_days' => 3,   // অস্থায়ী মেয়াদ সর্বোচ্চ কত দিন; 0 = বন্ধ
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
