<?php

namespace App\Modules\Core\Support;

/**
 * বাংলা পর্দার জন্য ইংরেজি শব্দ ও সংখ্যা বাংলা অক্ষরে: "Excel এ ৩ KB" → "এক্সেল এ ৩ কেবি"।
 * শব্দের তালিকা lang/bn/words.php; পরিচয় (IP, MAC, মোবাইল, ইনভয়েস নম্বর) বদলায় না।
 */
final class BanglaScript
{
    private const LATIN = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    private const BANGLA = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function text(string $text): string
    {
        static $words = null;
        $words ??= require lang_path('bn/words.php');
        // {0} এর জায়গা, লিংক ও ইমেইল বাদ; বাকি ইংরেজি শব্দ তালিকা থেকে (লম্বাটা আগে)
        static $regex = null;
        if ($regex === null) {
            $keys = array_keys($words);
            usort($keys, fn ($a, $b) => strlen($b) <=> strlen($a));
            $regex = '~\{\w+\}|https?://\S*|\S+@\S+|(?<!\S)/[A-Za-z][\w/-]*|(?<![A-Za-z0-9_])(?:'.implode('|', array_map(fn ($k) => preg_quote($k, '~'), $keys)).')(?![A-Za-z0-9_])~u';
        }

        $text = preg_replace_callback($regex, fn ($m) => isset($words[$m[0]]) ? $words[$m[0]]."\x01" : $m[0], $text);
        // "SMS এর" → "এসএমএসের"
        $text = preg_replace_callback('/(\X)\x01 (এর|এ)(?!\p{Bengali})/u', fn ($m) => $m[1].self::suffix($m[1], $m[2] === 'এর'), $text);

        return self::digits(str_replace("\x01", '', $text));
    }

    private static function suffix(string $end, bool $of): string
    {
        if (str_ends_with($end, 'ই') || str_ends_with($end, 'ং')) {
            return $of ? 'য়ের' : 'তে'; // ওয়াইফাইয়ের, পিংয়ের
        }
        $consonant = preg_match('/[\x{0995}-\x{09B9}\x{09CE}\x{09DC}-\x{09DF}\x{09BC}]$/u', $end);

        return $of ? ($consonant ? 'ের' : 'র') : ($consonant ? 'ে' : 'তে');
    }

    /** সংখ্যা, টাকা, তারিখ, সময়; ইংরেজি অক্ষরের সাথে লাগানো বা পরিচয় নম্বর হলে না */
    public static function digits(string $text): string
    {
        $text = preg_replace_callback('/\b(\d{1,2}:\d{2}) ?([AP]M)\b/', fn ($m) => self::period((int) date('G', strtotime($m[0]))).' '.$m[1], $text);

        return preg_replace_callback('~\{\w+\}|https?://\S*|[A-Za-z0-9_.:/#@+-]*[0-9][A-Za-z0-9_.,:/#@%+-]*~', function ($m) {
            $token = $m[0];
            $bare = rtrim($token, '.,:%');
            if (preg_match('/[A-Za-z_@#{]/', $bare) || preg_match('/^\+?\d{8,}$/', $bare) || preg_match('/^\d+\.\d+\.\d+/', $bare) || preg_match('/^0\d{4}/', $bare)) {
                return $token;
            }

            return str_replace(self::LATIN, self::BANGLA, $token);
        }, $text);
    }

    /** ঘণ্টা (০–২৩) → "সকাল"; frontend/src/utils/bangla.js এর সাথে একই ভাগ */
    private static function period(int $hour): string
    {
        return match (true) {
            $hour < 4 => 'রাত',
            $hour < 6 => 'ভোর',
            $hour < 12 => 'সকাল',
            $hour < 15 => 'দুপুর',
            $hour < 18 => 'বিকাল',
            $hour < 20 => 'সন্ধ্যা',
            default => 'রাত',
        };
    }

    public static function latinDigits(string $text): string
    {
        return str_replace(self::BANGLA, self::LATIN, $text);
    }
}
