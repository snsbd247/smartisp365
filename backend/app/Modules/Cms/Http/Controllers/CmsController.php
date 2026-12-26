<?php

namespace App\Modules\Cms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\ContactMessage;
use App\Modules\Cms\Support\Markdown;
use App\Modules\Cms\Support\SiteContent;
use App\Modules\Cms\Support\SiteSettings;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Studio → ওয়েবসাইট: পাতা, নোটিশ/ব্লগ, ব্যানার, FAQ, বার্তা ও সেটিংস */
class CmsController extends Controller
{
    use ApiResponse;

    private const IMAGE = ['nullable', 'string', 'regex:/^[A-Za-z0-9]+\.(jpg|png|webp)$/'];

    public function index(): JsonResponse
    {
        return $this->ok([
            'banners' => CmsBanner::orderBy('sort')->orderBy('id')->get()->map(fn ($b) => $b->toArray() + ['image_url' => Markdown::image($b->image)]),
            'faqs' => CmsFaq::orderBy('sort')->orderBy('id')->get(),
            'settings' => array_diff_key(SiteSettings::all(), ['content' => 1]),
            'content' => (object) SiteContent::all(), 'schema' => SiteContent::SCHEMA, 'icons' => SiteContent::ICONS,
            'new_messages' => ContactMessage::where('status', 'new')->count(),
        ]);
    }

    // ── পাতা ও পোস্ট ─────────────────────────

    public function pages(Request $request): JsonResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(CmsPage::TYPES)]])['type'];

        return $this->paged(CmsPage::where('type', $type)->when($type === 'page', fn ($q) => $q->orderBy('sort')->orderBy('id'), fn ($q) => $q->orderByDesc('published_at')->orderByDesc('id'))
            ->paginate($this->perPage($request), ['id', 'type', 'slug', 'title', 'in_menu', 'sort', 'status', 'published_at', 'updated_at'])
            ->through(fn (CmsPage $p) => $p->toArray() + ['path' => $p->path()]));
    }

    public function showPage(CmsPage $page): JsonResponse
    {
        return $this->ok($page->toArray() + ['image_url' => Markdown::image($page->image)]);
    }

    public function storePage(Request $request): JsonResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(CmsPage::TYPES)]])['type'];
        $page = CmsPage::create($this->pageData($request, new CmsPage(['type' => $type])) + ['type' => $type, 'created_by' => $request->user()->id]);

        return $this->ok(['id' => $page->id], 'সংরক্ষণ হয়েছে', status: 201);
    }

    public function updatePage(Request $request, CmsPage $page): JsonResponse
    {
        $old = $page->image;
        $page->update($this->pageData($request, $page));
        $this->dropImage($old, $page->image);

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    public function destroyPage(CmsPage $page): JsonResponse
    {
        $page->delete();
        $this->dropImage($page->image);

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    public function preview(Request $request): JsonResponse
    {
        return $this->ok(['html' => Markdown::html($request->validate(['body' => ['nullable', 'string', 'max:100000']])['body'] ?? '')]);
    }

    private function pageData(Request $request, CmsPage $page): array
    {
        // ঠিকানা না দিলে শিরোনাম থেকে; বাংলা শিরোনামেও বাংলা ঠিকানা হয়
        $request->merge(['slug' => self::slug($request->input('slug') ?: $request->input('title'))]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:120', Rule::unique('cms_pages')->where('type', $page->type)->ignore($page->id)],
            'excerpt' => ['nullable', 'string', 'max:300'], 'body' => ['nullable', 'string', 'max:100000'], 'image' => self::IMAGE,
            'seo_title' => ['nullable', 'string', 'max:200'], 'seo_description' => ['nullable', 'string', 'max:300'],
            'in_menu' => ['boolean'], 'sort' => ['integer', 'between:0,999'],
            'status' => ['required', 'in:draft,published'], 'published_at' => ['nullable', 'date'],
        ], ['title.required' => 'শিরোনাম লিখুন', 'slug.required' => 'ঠিকানা লিখুন', 'slug.unique' => 'এই ঠিকানা আগে ব্যবহার হয়েছে, অন্যটা দিন']);
        if ($data['status'] === 'published') {
            $data['published_at'] = $data['published_at'] ?? $page->published_at ?? now();
        }

        return $data;
    }

    private static function slug(?string $text): string
    {
        return mb_substr(trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', mb_strtolower((string) $text)), '-'), 0, 120);
    }

    // ── ব্যানার ও FAQ ─────────────────────────

    public function saveBanner(Request $request, ?CmsBanner $banner = null): JsonResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:150'], 'subtitle' => ['nullable', 'string', 'max:250'],
            'image' => ['required', ...array_slice(self::IMAGE, 1)], 'link_url' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/(?!/))#'],
            'sort' => ['integer', 'between:0,999'], 'is_active' => ['boolean'],
        ], ['image.required' => 'ছবি দিন', 'link_url.regex' => 'লিংক https:// বা / দিয়ে শুরু হবে']);
        $old = $banner?->image;
        $banner = $banner ? tap($banner)->update($data) : CmsBanner::create($data);
        $this->dropImage($old, $banner->image);

        return $this->ok(['id' => $banner->id], 'সংরক্ষণ হয়েছে');
    }

    public function destroyBanner(CmsBanner $banner): JsonResponse
    {
        $banner->delete();
        $this->dropImage($banner->image);

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    public function saveFaq(Request $request, ?CmsFaq $faq = null): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:300'], 'answer' => ['required', 'string', 'max:3000'],
            'sort' => ['integer', 'between:0,999'], 'is_active' => ['boolean'],
        ], ['question.required' => 'প্রশ্ন লিখুন', 'answer.required' => 'উত্তর লিখুন']);
        $faq = $faq ? tap($faq)->update($data) : CmsFaq::create($data);

        return $this->ok(['id' => $faq->id], 'সংরক্ষণ হয়েছে');
    }

    public function destroyFaq(CmsFaq $faq): JsonResponse
    {
        $faq->delete();

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    // ── ছবি, বার্তা, সেটিংস ─────────────────────────

    public function storeImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072']], ['image.*' => 'ছবি (JPG, PNG, WebP) দিন, সর্বোচ্চ ৩ MB']);
        $file = $request->file('image');
        $name = Str::random(24).'.'.(['image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? 'jpg');
        $file->storeAs('cms', $name, 'local');

        return $this->ok(['image' => $name, 'url' => Markdown::image($name)], status: 201);
    }

    public function messages(Request $request): JsonResponse
    {
        $status = $request->validate(['filter.status' => ['nullable', 'in:new,done']])['filter']['status'] ?? null;

        return $this->paged(ContactMessage::with('handler:id,name')->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate($this->perPage($request))
            ->through(fn (ContactMessage $m) => $m->only(['id', 'name', 'mobile', 'email', 'message', 'status']) + [
                'created_at' => $m->created_at->toIso8601String(), 'handled_at' => $m->handled_at?->toIso8601String(), 'handler' => $m->handler?->name,
            ]));
    }

    public function handleMessage(Request $request, ContactMessage $message): JsonResponse
    {
        $done = $request->validate(['done' => ['required', 'boolean']])['done'];
        $message->update($done ? ['status' => 'done', 'handled_by' => $request->user()->id, 'handled_at' => now()] : ['status' => 'new', 'handled_by' => null, 'handled_at' => null]);

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'seo_title' => ['nullable', 'string', 'max:120'], 'seo_description' => ['nullable', 'string', 'max:300'],
            'google_verification' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{10,100}$/'], 'contact_form' => ['boolean'], 'coverage_note' => ['nullable', 'string', 'max:500'],
            'coverage_spots' => ['array', 'max:200'], 'coverage_spots.*.name' => ['required', 'string', 'max:100'],
            'coverage_spots.*.lat' => ['required', 'numeric', 'between:-90,90'], 'coverage_spots.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'coverage_spots.*.radius' => ['required', 'integer', 'between:50,20000'],
        ], ['google_verification.regex' => 'শুধু কোডটা দিন, পুরো ট্যাগ নয়', 'coverage_spots.*.name.required' => 'জায়গার নাম লিখুন']);
        $old = array_intersect_key(SiteSettings::all(), $data);
        Setting::withoutEvents(function () use ($data) {
            foreach ($data as $key => $value) {
                Setting::put(SiteSettings::GROUP, $key, $value);
            }
        });
        AuditLogger::log('settings_updated', null, ['group' => SiteSettings::GROUP] + $old, ['group' => SiteSettings::GROUP] + $data);

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    /** ওয়েবসাইটের একটা অংশের লেখা, এক ভাষায়। শুধু ডিফল্ট থেকে আলাদা ঘরগুলো আসে; বাকি সব ডিফল্টে ফেরে */
    public function updateContent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lang' => ['required', Rule::in(SiteContent::LANGS)], 'section' => ['required', Rule::in(array_keys(SiteContent::SCHEMA))], 'values' => ['present', 'array'],
        ]);
        ['lang' => $lang, 'section' => $section] = $data;
        $values = SiteContent::clean($section, $request->input('values'));
        $old = $new = SiteContent::all();
        unset($new[$lang][$section]);
        if ($values) {
            $new[$lang][$section] = $values;
        }
        Setting::withoutEvents(fn () => Setting::put(SiteSettings::GROUP, 'content', $new));
        foreach (array_diff(SiteContent::images($old), SiteContent::images($new)) as $image) {
            $this->dropImage($image);
        }
        AuditLogger::log('settings_updated', null, ['group' => SiteSettings::GROUP, 'content' => "{$lang}.{$section}", 'values' => $old[$lang][$section] ?? null],
            ['group' => SiteSettings::GROUP, 'content' => "{$lang}.{$section}", 'values' => $values ?: null]);

        return $this->ok((object) $new, 'সংরক্ষণ হয়েছে');
    }

    /** ছবি বদলালে বা মুছলে পুরনো ফাইল সরানো */
    private function dropImage(?string $old, ?string $new = null): void
    {
        if ($old && $old !== $new) {
            Storage::disk('local')->delete("cms/{$old}");
        }
    }
}
