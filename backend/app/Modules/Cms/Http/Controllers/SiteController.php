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
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Support\Rules;
use App\Modules\Gis\Support\GisSettings;
use App\Modules\Notification\Services\Notify;
use App\Modules\Notification\Services\OfficeMail;
use App\Modules\Portal\Models\MediaServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** ওয়েবসাইটের প্রকাশ্য অংশ (লগিন ছাড়া) */
class SiteController extends Controller
{
    use ApiResponse;

    /** হেডার, মেনু ও হোম পেজের সব একবারে */
    public function site(): JsonResponse
    {
        $settings = SiteSettings::all();

        return $this->ok([
            'content' => (object) SiteContent::all(), 'seo_title' => $settings['seo_title'], 'contact_form' => (bool) $settings['contact_form'],
            'menu' => CmsPage::live('page')->where('in_menu', true)->orderBy('sort')->orderBy('id')->get(['slug', 'title']),
            'servers' => MediaServer::where('is_active', true)->where('on_website', true)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'url', 'type']),
            'banners' => CmsBanner::where('is_active', true)->orderBy('sort')->orderBy('id')->get()
                ->map(fn (CmsBanner $b) => $b->only(['id', 'title', 'subtitle', 'link_url']) + ['image' => Markdown::image($b->image)]),
            'faqs' => CmsFaq::where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'question', 'answer']),
            'posts' => CmsPage::live('post')->latest('published_at')->latest('id')->limit(3)->get()->map($this->card(...)),
        ]);
    }

    public function posts(Request $request): JsonResponse
    {
        return $this->paged(CmsPage::live('post')->latest('published_at')->latest('id')->paginate(min(24, $this->perPage($request)))->through($this->card(...)));
    }

    public function page(string $type, string $slug): JsonResponse
    {
        $page = CmsPage::live($type)->where('slug', $slug)->firstOrFail();

        return $this->ok($this->card($page) + ['has_excerpt' => (bool) $page->excerpt, 'html' => Markdown::html($page->body)]);
    }

    /** কভারেজ: "ওয়েবসাইটে দেখাবে" চালু এলাকা, আর ম্যাপের বৃত্ত */
    public function coverage(): JsonResponse
    {
        $settings = SiteSettings::all();
        $areas = Area::where('is_coverage', true)->where('status', 'active')->orderBy('name')->get(['id', 'zone_id', 'name'])->groupBy('zone_id');

        return $this->ok([
            'note' => $settings['coverage_note'],
            'zones' => Zone::where('status', 'active')->whereIn('id', $areas->keys())->orderBy('name')->get(['id', 'name'])
                ->map(fn (Zone $z) => ['id' => $z->id, 'name' => $z->name, 'areas' => $areas[$z->id]->pluck('name')]),
            'spots' => $settings['coverage_spots'],
            'map' => Arr::only(GisSettings::all(), ['tile_url', 'tile_attribution', 'lat', 'lng', 'zoom']),
        ]);
    }

    public function contact(Request $request, OfficeMail $mail): JsonResponse
    {
        abort_unless(SiteSettings::all()['contact_form'], 409, 'বার্তা পাঠানো এখন বন্ধ, হটলাইনে যোগাযোগ করুন');
        $done = 'বার্তা পাঠানো হয়েছে, আমরা যোগাযোগ করব';
        if ($request->filled('website')) { // মানুষ এই ঘর দেখে না, বট পূরণ করে
            return $this->ok(null, $done, status: 201);
        }
        Rules::normalize($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'mobile' => ['required', 'string', Rules::MOBILE],
            'email' => ['nullable', 'email', 'max:150'], 'message' => ['required', 'string', 'max:2000'],
        ], ['name.required' => 'নাম লিখুন', 'mobile.*' => 'সঠিক মোবাইল নম্বর দিন', 'message.required' => 'বার্তা লিখুন']);

        // পাঠান বোতামে দুবার চাপ
        if (ContactMessage::where('mobile', $data['mobile'])->where('message', $data['message'])->where('created_at', '>', now()->subHour())->exists()) {
            return $this->ok(null, $done, status: 201);
        }
        ContactMessage::create($data + ['ip' => $request->ip()]);
        $users = User::with(['roles.permissions', 'permissions'])->where('status', 'active')->get()
            ->filter(fn (User $u) => $u->panel() === Panel::STUDIO && $u->can('cms.manage'));
        Notify::users($users, 'contact_message', "ওয়েবসাইট থেকে বার্তা: {$data['name']}", mb_substr("{$data['mobile']}: {$data['message']}", 0, 300), '/studio/cms?tab=messages');
        $mail->queueToOffice('ওয়েবসাইট থেকে বার্তা', "নাম: {$data['name']}\nমোবাইল: {$data['mobile']}\nইমেইল: ".($data['email'] ?? '—')."\n\n{$data['message']}");

        return $this->ok(null, $done, status: 201);
    }

    public function image(string $file): Response
    {
        abort_unless(Storage::disk('local')->exists("cms/{$file}"), 404);

        return Storage::disk('local')->response("cms/{$file}", null, [
            'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function card(CmsPage $p): array
    {
        return $p->only(['id', 'slug', 'title']) + [
            'excerpt' => $p->excerpt ?: Markdown::plain($p->body), 'image' => Markdown::image($p->image),
            'seo_title' => $p->seo_title, 'published_at' => $p->published_at->toIso8601String(),
        ];
    }
}
