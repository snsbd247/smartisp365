<?php

namespace App\Modules\Customer\Support;

use Illuminate\Http\Request;

/** কাস্টমার ফর্ম ও Excel ইমপোর্টে একই নিয়ম */
final class Rules
{
    public const MOBILE = 'regex:/^01[3-9]\d{8}$/';
    public const NID = 'regex:/^(\d{10}|\d{13}|\d{17})$/';
    public const MAC = 'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/';
    public const USERNAME = 'regex:/^[A-Za-z0-9._@-]+$/';

    /** +8801…, 8801…, 01… আর Excel এ শূন্য হারানো 1… → 01XXXXXXXXX */
    public static function mobile(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        $digits = preg_replace('/^88(?=01)/', '', $digits);
        if (strlen($digits) === 10 && $digits[0] === '1') {
            $digits = '0'.$digits;
        }

        return $digits === '' ? null : $digits;
    }

    public static function mac(mixed $value): ?string
    {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $value));

        return $hex === '' ? null : (strlen($hex) === 12 ? implode(':', str_split($hex, 2)) : (string) $value);
    }

    public static function normalize(Request $request): void
    {
        foreach (['mobile', 'alt_mobile'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => self::mobile($request->input($field))]);
            }
        }
        if ($request->filled('nid_number')) {
            $request->merge(['nid_number' => preg_replace('/\D/', '', (string) $request->input('nid_number'))]);
        }
    }
}
