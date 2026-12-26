<?php

namespace App\Modules\Cms\Support;

use Illuminate\Support\Str;

/** Markdown → নিরাপদ HTML। লেখার ভেতরে দেওয়া HTML শুধু লেখা হিসেবে দেখায়, javascript: লিংক চলে না। */
final class Markdown
{
    /** আপলোড করা ছবি লেখায় `cms:নাম.jpg` হিসেবে থাকে, তাই সাইটের ঠিকানা বদলালেও ছবি ভাঙে না */
    public static function html(?string $text): string
    {
        $text = preg_replace_callback('/\]\(cms:([A-Za-z0-9]+\.(?:jpg|png|webp))/', fn ($m) => ']('.self::image($m[1]), (string) $text);

        return Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
    }

    public static function plain(?string $text, int $limit = 160): string
    {
        $plain = html_entity_decode(strip_tags(self::html($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $plain)), $limit, '…');
    }

    public static function image(?string $file): ?string
    {
        return $file ? url("/api/v1/public/site/images/{$file}") : null;
    }
}
