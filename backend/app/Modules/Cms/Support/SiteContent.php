<?php

namespace App\Modules\Cms\Support;

use Illuminate\Validation\ValidationException;

/**
 * ওয়েবসাইটের সব লেখা, ছবি, বোতাম ও রং (settings `website.content`): [ভাষা => [অংশ => [ঘর => মান]]]।
 * এখানে শুধু বদলানো ঘরগুলো থাকে; বাকিগুলোর শুরুর লেখা frontend এর components/site/defaults.js এ।
 * খালি লেখা ('') মানে ইচ্ছা করে লুকানো। নতুন ঘর যোগ করতে: এখানে, defaults.js এ আর i18n এর `cms.f` এ।
 */
final class SiteContent
{
    public const LANGS = ['bn', 'en'];

    /** ঘরের ধরন: line (এক লাইন), area (কয়েক লাইন), link, image, color, bool, icon, stars; অ্যারে = তালিকা */
    public const SCHEMA = [
        'theme' => ['primary' => 'color', 'dark' => 'color'],
        'top' => ['show' => 'bool', 'status' => 'line'],
        'menu' => ['home' => 'line', 'packages' => 'line', 'about' => 'line', 'contact' => 'line', 'ftp' => 'line', 'tv' => 'line', 'payments' => 'line',
            'pay' => 'line', 'pay_link' => 'link', 'login' => 'line', 'coverage' => 'line', 'blog' => 'line', 'faq' => 'line'],
        'hero' => ['badge' => 'line', 'title' => 'line', 'text' => 'area', 'button' => 'line', 'link' => 'link', 'button2' => 'line', 'link2' => 'link', 'image' => 'image'],
        'banners' => ['show' => 'bool'],
        'stats' => ['show' => 'bool', 'items' => ['value' => 'line', 'label' => 'line']],
        'features' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'items' => ['icon' => 'icon', 'title' => 'line', 'text' => 'area']],
        'why' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'points' => ['title' => 'line'], 'button' => 'line', 'link' => 'link',
            'image' => 'image', 'badge_value' => 'line', 'badge_label' => 'line', 'card_title' => 'line', 'card_text' => 'line'],
        'packages' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'features' => ['title' => 'line'], 'popular' => 'line', 'button' => 'line', 'all' => 'line'],
        'payment' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'methods' => ['title' => 'line', 'color' => 'color'], 'button' => 'line',
            'card_title' => 'line', 'card_text' => 'area', 'card_note' => 'line'],
        'help' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'button' => 'line', 'link' => 'link', 'hotline' => 'line', 'note' => 'line', 'image' => 'image'],
        'reviews' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'items' => ['name' => 'line', 'role' => 'line', 'text' => 'area', 'stars' => 'stars']],
        'news' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'all' => 'line'],
        'faqs' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area'],
        'about' => ['eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'button' => 'line', 'link' => 'link', 'image' => 'image', 'values' => ['icon' => 'icon', 'title' => 'line', 'text' => 'area']],
        'steps' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'items' => ['title' => 'line', 'text' => 'area']],
        'pay_steps' => ['show' => 'bool', 'eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'items' => ['title' => 'line', 'text' => 'area']],
        'contact' => ['eyebrow' => 'line', 'title' => 'line', 'text' => 'area', 'hours' => 'line', 'form_title' => 'line', 'form_text' => 'area'],
        'heads' => ['image' => 'image', 'packages_title' => 'line', 'packages_text' => 'area', 'about_title' => 'line', 'about_text' => 'area', 'coverage_title' => 'line', 'coverage_text' => 'area',
            'contact_title' => 'line', 'contact_text' => 'area', 'apply_title' => 'line', 'apply_text' => 'area', 'pay_title' => 'line', 'pay_text' => 'area',
            'blog_title' => 'line', 'blog_text' => 'area', 'faq_title' => 'line', 'faq_text' => 'area'],
        'cta' => ['show' => 'bool', 'title' => 'line', 'text' => 'area', 'button' => 'line', 'link' => 'link'],
        'footer' => ['text' => 'area', 'links_title' => 'line', 'services_title' => 'line', 'services' => ['title' => 'line', 'link' => 'link'],
            'contact_title' => 'line', 'contact_text' => 'area', 'button' => 'line', 'link' => 'link', 'rights' => 'line', 'slogan' => 'line'],
    ];

    public const ICONS = ['fiber', 'support', 'shield', 'wifi', 'pay', 'speed', 'global', 'home', 'team', 'tv', 'target', 'heart', 'rise'];

    private const MAX_ROWS = 12;

    public static function all(): array
    {
        return SiteSettings::all()['content'] ?: [];
    }

    /** একটা লেখা: আগে বাংলা, না থাকলে null (SEO এর জন্য) */
    public static function text(string $section, string $field): ?string
    {
        return (self::all()['bn'][$section][$field] ?? null) ?: null;
    }

    /** একটা অংশ যাচাই; অজানা ঘর বাদ। শুধু যে ঘর পাঠানো হয়েছে সেগুলোই থাকে */
    public static function clean(string $section, array $input): array
    {
        $out = [];
        foreach (self::SCHEMA[$section] as $field => $type) {
            if (! array_key_exists($field, $input)) {
                continue;
            }
            if (! is_array($type)) {
                $out[$field] = self::value($type, $input[$field], $field);

                continue;
            }
            $input[$field] ??= []; // খালি মান middleware এ null হয়ে আসে
            if (! is_array($input[$field]) || count($input[$field]) > self::MAX_ROWS) {
                self::fail($field, 'তালিকায় সর্বোচ্চ '.self::MAX_ROWS.'টা দেওয়া যায়');
            }
            $out[$field] = [];
            foreach (array_values($input[$field]) as $i => $row) {
                $clean = [];
                foreach ($type as $key => $rowType) {
                    $clean[$key] = self::value($rowType, is_array($row) ? ($row[$key] ?? null) : null, "{$field}.{$i}.{$key}");
                }
                $out[$field][] = $clean;
            }
        }

        return $out;
    }

    /** @return string[] সব ভাষার সব ছবির ফাইল */
    public static function images(array $content): array
    {
        $found = [];
        foreach ($content as $sections) {
            foreach ($sections as $name => $fields) {
                foreach (self::SCHEMA[$name] ?? [] as $field => $type) {
                    if ($type === 'image' && ! empty($fields[$field])) {
                        $found[] = $fields[$field];
                    }
                }
            }
        }

        return array_values(array_unique($found));
    }

    private static function value(string $type, mixed $value, string $field): mixed
    {
        if ($type === 'bool') {
            return filter_var($value, FILTER_VALIDATE_BOOL);
        }
        if ($type === 'stars') {
            return max(1, min(5, is_numeric($value) ? (int) $value : 5));
        }
        if ($value !== null && ! is_string($value) && ! is_numeric($value)) {
            self::fail($field, 'লেখা দিন');
        }
        $value = trim((string) $value);

        return match (true) {
            $value === '' => '',
            mb_strlen($value) > ($type === 'area' ? 2000 : 300) => self::fail($field, 'লেখা বেশি বড়'),
            $type === 'link' && ! preg_match('#^(https?://|/(?!/)|tel:|mailto:)\S*$#i', $value) => self::fail($field, 'লিংক https:// বা / দিয়ে শুরু হবে'),
            $type === 'image' && ! preg_match('/^[A-Za-z0-9]+\.(jpg|png|webp)$/', $value) => self::fail($field, 'ছবি ঠিক নেই, আবার দিন'),
            $type === 'color' && ! preg_match('/^#[0-9A-Fa-f]{6}$/', $value) => self::fail($field, 'রং #RRGGBB হিসেবে দিন'),
            $type === 'icon' && ! in_array($value, self::ICONS, true) => self::fail($field, 'আইকন বাছুন'),
            default => $value,
        };
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
