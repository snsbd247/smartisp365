<?php

namespace App\Modules\Cms\Services;

use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Support\Markdown;
use App\Modules\Cms\Support\SiteContent;
use App\Modules\Cms\Support\SiteSettings;
use App\Modules\Core\Models\Setting;
use App\Modules\Package\Models\Package;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SPA এর index.html এ সার্ভার থেকেই শিরোনাম, বর্ণনা, Open Graph, JSON-LD ও পড়ার লেখা বসায়,
 * যাতে Google, Facebook ও WhatsApp JavaScript ছাড়াই পেজ বুঝতে পারে। ওয়েবসাইটের বাইরের প্যানেল সার্চে আসে না (noindex)।
 */
final class Seo
{
    /** প্যানেল ও লগিন — SEO নেই */
    private const PRIVATE = '#^(studio|staff|reseller|account|login)(/|$)#';

    /** পাথ => [শিরোনাম, বর্ণনা] */
    private const PAGES = [
        'packages' => ['ইন্টারনেট প্যাকেজ', 'বাসা ও অফিসের ইন্টারনেট প্যাকেজ, স্পিড ও মাসিক দাম।'],
        'about' => ['আমাদের সম্পর্কে', 'আমাদের পরিচয়, লক্ষ্য ও সেবা।'],
        'apply' => ['নতুন কানেকশনের আবেদন', 'নতুন ইন্টারনেট কানেকশনের জন্য অনলাইনে আবেদন করুন।'],
        'coverage' => ['কভারেজ এলাকা', 'আপনার এলাকায় আমাদের ইন্টারনেট সংযোগ আছে কি না দেখুন।'],
        'pay' => ['অনলাইনে বিল দিন', 'কাস্টমার আইডি দিয়ে লগিন ছাড়াই ইন্টারনেট বিল পরিশোধ করুন।'],
        'faq' => ['সাধারণ প্রশ্ন', 'ইন্টারনেট সংযোগ, বিল ও সাপোর্ট নিয়ে সাধারণ প্রশ্নের উত্তর।'],
        'contact' => ['যোগাযোগ', 'অফিসের ঠিকানা, হটলাইন ও বার্তা পাঠানোর ফর্ম।'],
        'blog' => ['নোটিশ ও খবর', 'সর্বশেষ নোটিশ, অফার ও খবর।'],
    ];

    /** খোলা যায়, কিন্তু সার্চে আসার দরকার নেই */
    private const HIDDEN = ['pay/result', 'hotspot', 'unpaid']; // আর b/… (বিলের লিংক)

    /** @return array{0: string, 1: int} [HTML, HTTP status] */
    public function render(string $html, string $path): array
    {
        $path = trim($path, '/');
        try {
            if (preg_match(self::PRIVATE, $path)) {
                return [$this->inject($html, '<meta name="robots" content="noindex" />'), 200];
            }
            $page = $this->find($path);

            return [$this->inject($html, $page['head'], $page['title'], $page['content']), $page['status']];
        } catch (Throwable $e) { // ডাটাবেস বন্ধ থাকলেও সাইটের খোলস খোলে
            Log::warning('SEO তথ্য বসানো যায়নি: '.$e->getMessage());

            return [$html, 200];
        }
    }

    public function sitemap(): string
    {
        $rows = [['', null]];
        foreach (array_keys(self::PAGES) as $path) {
            $rows[] = [$path, null];
        }
        foreach (CmsPage::TYPES as $type) {
            foreach (CmsPage::live($type)->orderBy('id')->get(['type', 'slug', 'updated_at']) as $page) {
                $rows[] = [$this->encode($page->path()), $page->updated_at?->toAtomString()];
            }
        }
        $xml = implode('', array_map(fn ($r) => '<url><loc>'.e(url($r[0] ?: '/')).'</loc>'.($r[1] ? "<lastmod>{$r[1]}</lastmod>" : '').'</url>', $rows));

        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$xml.'</urlset>';
    }

    public function robots(): string
    {
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        $lines = ['User-agent: *'];
        foreach (['studio', 'staff', 'reseller', 'account', 'login', 'b/'] as $path) {
            $lines[] = "Disallow: {$base}/{$path}";
        }

        return implode("\n", [...$lines, '', 'Sitemap: '.url('/sitemap.xml'), '']);
    }

    private function find(string $path): array
    {
        $company = Setting::group('company');
        $site = SiteSettings::all();
        $name = ($company['name'] ?? null) ?: config('app.name');
        $status = 200;
        $extra = [];
        $image = null;
        $body = '';

        if ($path === '') {
            $title = $site['seo_title'] ?: $name.(($company['tagline'] ?? null) ? ' — '.$company['tagline'] : '');
            $description = $site['seo_description'] ?: (($company['tagline'] ?? null) ?: 'ফাইবার ইন্টারনেট সংযোগ, অনলাইনে বিল পরিশোধ ও ২৪/৭ সাপোর্ট।');
            $body = $this->packages();
            $extra[] = array_filter([
                '@context' => 'https://schema.org', '@type' => 'InternetServiceProvider', 'name' => $name, 'url' => url('/'),
                'telephone' => ($company['hotline'] ?? null) ?: ($company['phone'] ?? null), 'email' => $company['email'] ?? null, 'address' => $company['address'] ?? null,
                'logo' => ($company['logo_path'] ?? null) ? url('/api/v1/public/company/logo') : null,
                'sameAs' => ($company['facebook_url'] ?? null) ? [$company['facebook_url']] : null,
            ]);
        } elseif (preg_match('#^(page|blog)/([^/]+)$#', $path, $m) && ($page = CmsPage::live($m[1] === 'blog' ? 'post' : 'page')->where('slug', rawurldecode($m[2]))->first())) {
            $title = ($page->seo_title ?: $page->title)." | {$name}";
            $description = $page->seo_description ?: ($page->excerpt ?: Markdown::plain($page->body));
            $image = Markdown::image($page->image);
            $body = Markdown::html($page->body);
            $path = $this->encode($page->path());
            if ($page->type === 'post') {
                $extra[] = array_filter(['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $page->title, 'image' => $image,
                    'datePublished' => $page->published_at->toAtomString(), 'dateModified' => $page->updated_at->toAtomString(), 'publisher' => ['@type' => 'Organization', 'name' => $name]]);
            }
        } elseif (isset(self::PAGES[$path])) {
            [$title, $description] = self::PAGES[$path];
            $title = SiteContent::text('heads', "{$path}_title") ?? $title;
            $description = SiteContent::text('heads', "{$path}_text") ?? $description;
            if ($path === 'faq' && ($faqs = CmsFaq::where('is_active', true)->orderBy('sort')->get())->isNotEmpty()) {
                $extra[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faqs->map(fn ($f) => [
                    '@type' => 'Question', 'name' => $f->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->answer]])->all()];
                $body = $faqs->map(fn ($f) => '<h2>'.e($f->question).'</h2><p>'.nl2br(e($f->answer)).'</p>')->implode('');
            }
            if ($path === 'packages') {
                $body = $this->packages();
            } elseif ($path === 'about') {
                $body = '<p>'.nl2br(e(SiteContent::text('about', 'text') ?? '')).'</p>';
            }
            $title .= " | {$name}";
        } else {
            $title = $name;
            $description = null;
            $status = in_array($path, self::HIDDEN, true) || str_starts_with($path, 'b/') ? 200 : 404;
        }

        $url = url($path ?: '/');
        $meta = fn (string $key, string $prop, ?string $value) => $value ? "<meta {$key}=\"{$prop}\" content=\"".e($value).'" />' : '';
        $head = $description === null ? '<meta name="robots" content="noindex" />' : implode('', [
            $meta('name', 'description', $description), '<link rel="canonical" href="'.e($url).'" />',
            $meta('property', 'og:title', $title), $meta('property', 'og:description', $description), $meta('property', 'og:url', $url),
            $meta('property', 'og:site_name', $name), $meta('property', 'og:type', str_starts_with($path, 'blog/') ? 'article' : 'website'),
            $meta('property', 'og:image', $image), $meta('name', 'google-site-verification', $site['google_verification']),
            // JSON_HEX_TAG: লেখায় </script> থাকলেও ট্যাগ বন্ধ হয় না
            ...array_map(fn ($json) => '<script type="application/ld+json">'.json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).'</script>', $extra),
        ]);
        $links = collect(['' => 'হোম'] + array_map(fn ($p) => $p[0], self::PAGES))->map(fn ($label, $to) => '<a href="'.e(url($to ?: '/')).'">'.e($label).'</a>')->implode(' ');

        return ['head' => $head, 'title' => $title, 'status' => $status,
            'content' => $description === null ? '' : '<h1>'.e($title).'</h1><p>'.e($description)."</p>{$body}<nav>{$links}</nav>"];
    }

    private function packages(): string
    {
        $items = Package::where('status', 'active')->where('is_public', true)->orderBy('price')->limit(30)->get(['name', 'price'])
            ->map(fn ($p) => '<li>'.e($p->name).': ৳'.(float) $p->price.'</li>')->implode('');

        return $items ? "<h2>প্যাকেজ</h2><ul>{$items}</ul>" : '';
    }

    private function inject(string $html, string $head, ?string $title = null, string $content = ''): string
    {
        if ($title !== null) {
            $html = preg_replace_callback('#<title>.*?</title>#s', fn () => '<title>'.e($title).'</title>', $html, 1);
        }
        $html = str_replace('</head>', $head.'</head>', $html);

        return $content ? str_replace('<div id="root"></div>', '<div id="root"></div><noscript>'.$content.'</noscript>', $html) : $html;
    }

    private function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
