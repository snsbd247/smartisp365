<?php

namespace App\Modules\Accounts\Support;

use App\Modules\Core\Models\Setting;

/**
 * মূসক (VAT) অংশ চালু আছে কি না তার একটাই জায়গা: সেটিংস → কোম্পানি তে BIN দেওয়া থাকলেই
 * মূসক-৬.১, ৬.২, ৬.৩ ও ৯.১ চলে। BIN না থাকলে চালান হয় না, মেনুতেও আসে না।
 */
final class Mushak
{
    public const NEEDS_BIN = 'মূসক ফরম ব্যবহার করতে কোম্পানির BIN লাগে। আগে সেটিংস → কোম্পানি তে BIN দিন।';

    public static function bin(): ?string
    {
        $bin = trim((string) Setting::get('company', 'bin'));

        return $bin === '' ? null : $bin;
    }

    public static function enabled(): bool
    {
        return self::bin() !== null;
    }

    /** চালানের উপরের অংশ: বিক্রেতার নাম, ঠিকানা, BIN ও স্বাক্ষরকারী */
    public static function seller(): array
    {
        $company = Setting::group('company');

        return ['name' => $company['name'] ?? null, 'address' => $company['address'] ?? null, 'bin' => self::bin(),
            'signatory' => AccountSettings::get('vat_signatory'), 'signatory_title' => AccountSettings::get('vat_signatory_title')];
    }
}
