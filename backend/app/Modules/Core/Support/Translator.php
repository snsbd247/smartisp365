<?php

namespace App\Modules\Core\Support;

/**
 * সার্ভারের নিজের লেখা দেখানোর সময় বেছে নেওয়া ভাষায় নেয় (architecture.md §৫ক)।
 * কোডে, ডাটাবেসে, SMS ও লগে লেখা বাংলাই থাকে; শুধু ব্রাউজারে যাওয়ার মুখে বদলায়।
 *
 * - en: lang/en/text.php এর বাক্য (মাঝের {0} সহ) ও lang/en/names.php এর নাম ইংরেজিতে
 * - bn: একই বাক্যগুলোর ভেতরের ইংরেজি শব্দ (SMS, Excel) ও সংখ্যা বাংলা অক্ষরে
 *
 * তালিকায় যে লেখা নেই (কাস্টমারের নাম, নোট, ঠিকানা) সেটা মানুষের লেখা — কোনো ভাষাতেই বদলায় না।
 */
final class Translator
{
    /** ৳ বাদে যেকোনো বাংলা অক্ষর; বাংলা সংখ্যাও ধরা */
    private const BENGALI = '/[\x{0980}-\x{09F2}\x{09F4}-\x{09FE}]/u';

    /** জোড়া দেওয়া লেখা ("মাসিক বিল · ৩ দিন ছাড়") এখানে ভেঙে আলাদা আলাদা মেলানো হয় */
    private const JOINTS = ["\n", ' · ', ' — ', ' | ', ' → ', '; ', '। ', ': ', ', ', ' + ', ' / '];

    /** যে ছাঁচে নিজের অক্ষর এর কম, সেটা মানুষের লেখার সাথেও মিলে যেতে পারে → ছোট মান ছাড়া মেলানো হয় না */
    private const LOOSE = 6;

    /** বাংলা অক্ষর নেই এমন সিস্টেমের লেখা ("bKash", "Chrome · Windows"); বাংলা পর্দায় এগুলোও বাংলায় */
    private const LATIN = ['bKash' => 'বিকাশ', 'Nagad' => 'নগদ', 'Rocket' => 'রকেট', 'Upay' => 'উপায়', 'SSLCommerz' => 'এসএসএলকমার্জ',
        'Chrome' => 'ক্রোম', 'Edge' => 'এজ', 'Firefox' => 'ফায়ারফক্স', 'Safari' => 'সাফারি', 'Opera' => 'অপেরা', 'Samsung Internet' => 'স্যামসাং ইন্টারনেট',
        'Windows' => 'উইন্ডোজ', 'Android' => 'অ্যান্ড্রয়েড', 'iOS' => 'আইওএস', 'Mac' => 'ম্যাক', 'Linux' => 'লিনাক্স'];

    /** যাচাইয়ের বার্তায় এগুলো সংখ্যাই */
    private const NUMBERS = ['min', 'max', 'n'];

    /** এগুলো শুধু তারিখ ("হোম ১০ Mbps (02-01-2027 থেকে 01-02-2027)"), তাই মানুষের লেখার সাথে গুলিয়ে যায় না */
    private const DATES = ['from', 'to'];

    /** এগুলো শুধু কাগজের নম্বর ("আলমগীর হোসেন এর জমা SET-2612-000032") */
    private const DOC_NUMBERS = ['docno'];

    /** @var array<string, string> */
    private array $exact = [];

    /** @var list<array{0: string, 1: string, 2: string, 3: int}> লম্বা আগে: [regex, বদলি, সবচেয়ে লম্বা টুকরো, নিজের অক্ষর] */
    private array $patterns = [];

    /** @var array<string, string> নাম: বাংলা → ইংরেজি */
    private array $names;

    /** @var array<string, string|null> */
    private array $memo = [];

    private function __construct(private readonly string $lang)
    {
        $this->names = require lang_path('en/names.php');
        foreach (require lang_path('en/text.php') as $bn => $en) {
            $to = $lang === 'en' ? $en : BanglaScript::text($bn);
            if (! preg_match('/\{\w+\}/', $bn)) {
                $this->exact[$bn] = $to;

                continue;
            }
            $parts = preg_split('/\{(\w+)\}/', $bn, -1, PREG_SPLIT_DELIM_CAPTURE);
            $regex = '';
            $literals = [];
            foreach ($parts as $i => $part) {
                if ($i % 2 === 0) {
                    $regex .= preg_quote($part, '/');
                    $literals[] = $part;
                } else {
                    $regex .= match (true) {
                        str_contains($regex, "(?<p$part>") => "\\k<p$part>",
                        in_array($part, self::NUMBERS, true) => "(?<p$part>[\\d০-৯.,]+)",
                        in_array($part, self::DOC_NUMBERS, true) => "(?<p$part>[A-Z]{2,4}-[\\d-]+)",
                        in_array($part, self::DATES, true) => "(?<p$part>[\\d০-৯\\/-]{8,10})",
                        default => "(?<p$part>.+?)",
                    };
                }
            }
            usort($literals, fn ($a, $b) => strlen($b) <=> strlen($a));
            $letters = preg_match_all('/[\p{L}\p{M}]/u', implode('', $literals));
            $this->patterns[] = ["/^$regex$/su", $to, $literals[0], $letters];
        }
        usort($this->patterns, fn ($a, $b) => $b[3] <=> $a[3]);
        foreach ($this->names as $bn => $en) {
            $this->exact[$bn] ??= $lang === 'en' ? $en : BanglaScript::text($bn);
        }
    }

    /** @var array<string, self> */
    private static array $made = [];

    public static function for(string $lang): self
    {
        return self::$made[$lang] ??= new self($lang);
    }

    public static function hasBengali(string $text): bool
    {
        return preg_match(self::BENGALI, $text) === 1;
    }

    /** বার্তা বা সিস্টেমের লেখা। চেনা না গেলে যেমন ছিল তেমনই। */
    public function text(string $text): string
    {
        return $this->find($text) ?? $this->latin($text);
    }

    private function latin(string $text): string
    {
        if ($this->lang === 'en' || strlen($text) > 60) {
            return $text;
        }
        $words = array_map(fn ($w) => self::LATIN[$w] ?? null, explode(' · ', $text));

        return in_array(null, $words, true) ? $text : implode(' · ', $words);
    }

    /** শুধু সফটওয়্যারের সাথে আসা নাম (হিসাবের খাত, টিকেটের ধরন); মানুষের দেওয়া নাম বদলায় না */
    public function name(string $name): string
    {
        return isset($this->names[$name]) ? $this->exact[$name] : $this->latin($name);
    }

    /** English এ ফর্মে দেখানো নাম সংরক্ষণের সময় আবার বাংলায় */
    public static function original(string $value): string
    {
        static $back = null;
        $back ??= array_flip(require lang_path('en/names.php'));

        return $back[$value] ?? $value;
    }

    private function find(string $text): ?string
    {
        if ($text === '' || strlen($text) > 4000 || ! self::hasBengali($text)) {
            return null;
        }
        if (! array_key_exists($text, $this->memo)) {
            $this->memo[$text] = null; // নিজের ভেতরে নিজেকে খুঁজে আটকে না যাওয়ার জন্য
            $this->memo[$text] = $this->lookup($text);
        }

        return $this->memo[$text];
    }

    private function lookup(string $text): ?string
    {
        if (isset($this->exact[$text])) {
            return $this->exact[$text];
        }
        $trimmed = trim($text);
        if ($trimmed !== $text) {
            $inner = $this->find($trimmed);

            return $inner === null ? null : str_replace($trimmed, $inner, $text);
        }
        // শুধু সংখ্যা/তারিখ
        if (! preg_match('/[\p{L}\p{M}]/u', $text)) {
            return $this->lang === 'en' ? BanglaScript::latinDigits($text) : BanglaScript::digits($text);
        }

        $whole = $this->fromPatterns($text);
        if ($whole !== null && $this->bengaliLeft($whole) === 0) {
            return $whole;
        }
        $pieces = $this->fromPieces($text);

        return $whole === null || ($pieces !== null && $this->bengaliLeft($pieces) < $this->bengaliLeft($whole)) ? $pieces : $whole;
    }

    /** English এ কতটা বাংলা রয়ে গেল; বাংলায় সব ছাঁচই সমান */
    private function bengaliLeft(string $text): int
    {
        return $this->lang === 'en' ? preg_match_all(self::BENGALI, $text) : 0;
    }

    /** একাধিক ছাঁচ মিললে যেটায় সবচেয়ে কম বাংলা থাকে ("{0}ের মাধ্যম…" এর চেয়ে "{attribute} সঠিক নয়") */
    private function fromPatterns(string $text): ?string
    {
        $best = null;
        $least = PHP_INT_MAX;
        foreach ($this->patterns as [$regex, $to, $literal, $letters]) {
            if (($literal !== '' && ! str_contains($text, $literal)) || ! preg_match($regex, $text, $m)) {
                continue;
            }
            $values = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            // "{attribute} দিন" (দাও) আর "৩ দিন" (সময়) এক না
            if (isset($values['pattribute']) && ! preg_match('/\p{L}/u', $values['pattribute'])) {
                continue;
            }
            // "{0} দিন" যেন মানুষের লেখা "ভাড়া দিতে দেরি ৩ দিন" কে না ধরে
            if ($letters < self::LOOSE && ! isset($values['pfrom']) && ! isset($values['pdocno']) && array_filter($values, fn ($v) => mb_strlen($v) > 24 || ($this->lang === 'en' && $this->find($v) === null && self::hasBengali($v)))) {
                continue;
            }

            $result = preg_replace_callback('/\{(\w+)\}/', fn ($p) => $this->value($values['p'.$p[1]] ?? $p[0]), $to);
            $left = $this->bengaliLeft($result);
            if ($left < $least) {
                [$best, $least] = [$result, $left];
            }
            if ($least === 0) {
                break;
            }
        }

        return $best;
    }

    /** মাঝখানে বসা মান: চেনা লেখা হলে অনুবাদ, না হলে শুধু সংখ্যা ("Drop cable 2 core" এর মতো নামে হাত পড়ে না) */
    private function value(string $value): string
    {
        $known = $this->exact[$value] ?? $this->find($value);
        if ($known !== null) {
            return $known;
        }
        if ($this->lang === 'en') {
            return self::hasBengali($value) && preg_match('/\p{L}/u', $value) ? $value : BanglaScript::latinDigits($value);
        }

        // "3 KB", "09:15 AM", "jpg, png" পুরোটা বাংলা করা গেলে তবেই; নামের আধা-আধি বদলায় না
        $script = BanglaScript::text($value);

        return preg_match('/[A-Za-z]/', $script) ? $value : $script;
    }

    /** অন্তত অর্ধেক বাংলা টুকরো চেনা হলে তবেই (না হলে সেটা মানুষের লেখা); বাকিগুলো (নাম, নম্বর) যেমন ছিল */
    private function fromPieces(string $text): ?string
    {
        foreach (self::JOINTS as $joint) {
            if (! str_contains($text, $joint)) {
                continue;
            }
            $pieces = explode($joint, $text);
            $found = array_map($this->find(...), $pieces);
            $known = count(array_filter($found, fn ($v) => $v !== null));
            if ($known && $known * 2 >= count(array_filter($pieces, self::hasBengali(...)))) {
                $glue = $this->lang === 'en' && $joint === '। ' ? '. ' : $joint;

                return implode($glue, array_map(fn ($v, $i) => $v ?? $this->value($pieces[$i]), $found, array_keys($found)));
            }
        }
        if (preg_match('/^(.+?) \((.+)\)$/su', $text, $m)) {
            [$a, $b] = [$this->find($m[1]), $this->find($m[2])];

            return $a === null && $b === null ? null : ($a ?? $m[1]).' ('.($b ?? $this->value($m[2])).')';
        }

        return null;
    }
}
