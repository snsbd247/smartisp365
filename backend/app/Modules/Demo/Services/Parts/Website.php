<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\ContactMessage;
use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Models\Customer;
use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Integration\Models\ApiClient;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsBatch;
use App\Modules\Notification\Services\BulkSms;
use App\Modules\Portal\Models\MediaServer;
use App\Modules\Portal\Models\PortalNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** ওয়েবসাইটের পাতা, ব্লগ, ব্যানার, FAQ, বার্তা; পোর্টালের নোটিশ ও FTP; বাল্ক SMS; বাইরের অ্যাপের API */
final class Website
{
    private const POSTS = [
        ['নতুন এলাকায় সংযোগ শুরু', 'new-area', 'গেন্ডা ও মজিদপুরে এখন আমাদের ফাইবার ইন্টারনেট পাওয়া যাচ্ছে।', "গেন্ডা ও মজিদপুর এলাকায় আমাদের **ফাইবার সংযোগ** চালু হয়েছে।\n\n- সংযোগ ফি ৫০০ টাকা\n- ২৪ ঘণ্টার মধ্যে লাইন\n- রাউটার চাইলে ভাড়ায় নেওয়া যায়\n\nআবেদন করতে ওয়েবসাইটের \"সংযোগ নিন\" বোতামে চাপুন।", 'NEW AREA', [13, 148, 136], [15, 23, 42]],
        ['WiFi এর স্পিড বাড়ানোর ৫টি উপায়', 'wifi-tips', 'রাউটার কোথায় রাখবেন, কোন ব্যান্ড ব্যবহার করবেন।', "১. রাউটার ঘরের মাঝামাঝি, উঁচু জায়গায় রাখুন।\n\n২. কাছের ডিভাইসে **5GHz** ব্যবহার করুন।\n\n৩. মাইক্রোওয়েভ বা ফ্রিজের পাশে রাখবেন না।\n\n৪. মাসে একবার রাউটার রিস্টার্ট দিন।\n\n৫. পাসওয়ার্ড শক্ত রাখুন, যাতে অন্য কেউ ব্যবহার না করে।", 'WIFI TIPS', [37, 99, 235], [76, 29, 149]],
        ['অনলাইনে বিল দেওয়ার নিয়ম', 'online-bill', 'কাস্টমার আইডি দিয়ে এক মিনিটে বিল দিন।', "ওয়েবসাইটের **বিল দিন** পাতায় গিয়ে কাস্টমার আইডি বা মোবাইল নম্বর লিখুন, বিল দেখে পেমেন্ট করুন।\n\nটাকা জমা হলে লাইন সাথে সাথে চালু হয়।", 'PAY ONLINE', [190, 24, 93], [88, 28, 135]],
    ];

    private const FAQS = [
        ['সংযোগ নিতে কত সময় লাগে?', 'আবেদনের পর সাধারণত ২৪ থেকে ৪৮ ঘণ্টার মধ্যে লাইন চালু হয়।'], ['সংযোগ ফি কত?', 'সংযোগ ফি ৫০০ টাকা। দূরত্ব বেশি হলে ক্যাবলের খরচ আলাদা।'], ['বিল কীভাবে দেব?', 'bKash, Nagad, ব্যাংক অথবা আমাদের কালেক্টরের কাছে নগদ দিতে পারেন।'],
        ['প্যাকেজ বদলাতে পারব?', 'হ্যাঁ। পোর্টাল থেকে অথবা হটলাইনে ফোন করে প্যাকেজ বদলানো যায়।'], ['লাইন না থাকলে কী করব?', 'রাউটার একবার বন্ধ করে চালু করুন। ঠিক না হলে পোর্টাল থেকে অভিযোগ দিন বা হটলাইনে ফোন করুন।'], ['বাসা বদলালে লাইন নেওয়া যাবে?', 'আমাদের কভারেজের ভেতরে হলে যাবে। কয়েক দিন আগে জানাবেন।'],
    ];

    public function __construct(private DemoWorld $w, private BulkSms $sms) {}

    public function build(): void
    {
        $w = $this->w;
        $w->on($w->start->copy()->setTime(9, 15), fn () => $this->company());
        foreach (self::POSTS as $i => $post) {
            $w->on($w->now->copy()->subDays(40 - $i * 17)->setTime(11, 0), fn () => $this->post($i, $post));
        }
        $w->on($w->start->copy()->addDays(1)->setTime(12, 0), fn () => $this->site());
        foreach ([[21, 'রেজাউল করিম', 'আমার এলাকায় (নামাবাজার) কি লাইন আছে? ৩০ Mbps নিতে চাই।', true], [2, 'সুলতানা রাজিয়া', 'অফিসের জন্য ডেডিকেটেড লাইনের দাম জানতে চাই।', false], [0, 'মাসুদ পারভেজ', 'মাসের মাঝখানে লাইন নিলে বিল কীভাবে হবে?', false]] as $i => [$ago, $name, $text, $done]) {
            $w->on($w->now->copy()->subDays($ago)->subHours(3), fn () => ContactMessage::create(['name' => $name, 'mobile' => $w->mobile(650 + $i), 'message' => $text, 'status' => $done ? 'done' : 'new', 'ip' => '203.0.113.'.(20 + $i),
                'handled_by' => $done ? $w->users['support']->id : null, 'handled_at' => $done ? now()->addHours(2) : null]));
        }
        $w->on($w->now->copy()->subDays(18)->setTime(16, 0), fn () => $this->bulk('প্রিয় {name}, আগামীকাল রাত ২টা থেকে ৩টা রক্ষণাবেক্ষণের জন্য লাইন বন্ধ থাকতে পারে। {company}', ['branch_id' => $w->things['branch.1']->id]));
        $w->on($w->now->copy()->subDays(6)->setTime(16, 0), fn () => $this->bulk('প্রিয় {name}, আপনার বকেয়া {due} টাকা। লাইন চালু রাখতে বিল দিন। আইডি {code}। {company}', ['status' => 'suspended']));
    }

    /** খালি থাকলেই শুধু; মালিকের লেখা কোম্পানির তথ্য বদলায় না */
    private function company(): void
    {
        $have = Setting::group('company');
        foreach (['phone' => $this->w->mobile(900), 'hotline' => $this->w->mobile(901), 'email' => 'info@example.com', 'address' => 'বাজার রোড, সাভার, ঢাকা (ডেমো)', 'bin' => '000123456-0101'] as $key => $value) {
            empty($have[$key]) && $this->w->setting('company', $key, $value);
        }
    }

    private function post(int $i, array $post): void
    {
        [$title, $slug, $excerpt, $body, $text, $from, $to] = $post;
        CmsPage::create(['type' => 'post', 'slug' => "demo-{$slug}", 'title' => $title, 'excerpt' => $excerpt, 'body' => $body, 'image' => $this->w->image($text, $from, $to, 1200, 630), 'status' => 'published', 'published_at' => now(), 'created_by' => $this->w->admin->id]);
    }

    private function site(): void
    {
        $w = $this->w;
        CmsPage::create(['type' => 'page', 'slug' => 'demo-terms', 'title' => 'ব্যবহারের শর্ত', 'excerpt' => 'সংযোগ ও বিলের সাধারণ নিয়ম', 'body' => "## বিল\n\nমাসের বিল মেয়াদ শেষের আগে দিতে হবে।\n\n## সংযোগ\n\nলাইন অন্য কাউকে ভাড়া দেওয়া যাবে না।", 'in_menu' => true, 'sort' => 1, 'status' => 'published', 'published_at' => now(), 'created_by' => $w->admin->id]);
        CmsPage::create(['type' => 'page', 'slug' => 'demo-privacy', 'title' => 'গোপনীয়তা', 'body' => 'আপনার তথ্য শুধু সংযোগ ও বিলের কাজে লাগে।', 'status' => 'draft', 'created_by' => $w->admin->id]);
        foreach (self::FAQS as $i => [$question, $answer]) {
            CmsFaq::create(['question' => $question, 'answer' => $answer, 'sort' => $i, 'is_active' => true]);
        }
        foreach ([['ফাইবারের গতিতে ইন্টারনেট', 'মাসে মাত্র ৫০০ টাকা থেকে শুরু', 'FIBER INTERNET', [15, 118, 110], [15, 23, 42]], ['নতুন সংযোগে রাউটার ভাড়ায়', 'মাসে ৫০ টাকায় রাউটার, জামানত ফেরতযোগ্য', 'NEW CONNECTION', [29, 78, 216], [67, 56, 202]]] as $i => [$title, $subtitle, $text, $from, $to]) {
            CmsBanner::create(['title' => $title, 'subtitle' => $subtitle, 'image' => $w->image($text, $from, $to, 1600, 600), 'link_url' => $i ? '/connection' : '/packages', 'sort' => $i, 'is_active' => true]);
        }
        $spots = [];
        foreach (DB::table('zones')->whereIn('branch_id', [$w->things['branch.0']->id, $w->things['branch.1']->id])->orderBy('id')->get() as $i => $zone) {
            $center = $zone->branch_id === $w->things['branch.0']->id ? $w->things['branch.0'] : $w->things['branch.1'];
            $spots[] = ['name' => $zone->name, 'lat' => round($center->lat + ($i % 3 - 1) * 0.006, 5), 'lng' => round($center->lng + ($i % 2 ? 0.006 : -0.005), 5), 'radius' => 700];
        }
        $w->setting('website', 'coverage_spots', $spots);
        self::reviews(fn (array $content) => $w->setting('website', 'content', $content));

        foreach ([['মুভি সার্ভার', 'http://10.10.10.10', 'movie', 'বাংলা, হিন্দি ও ইংরেজি মুভি'], ['FTP সার্ভার', 'ftp://10.10.10.11', 'ftp', 'সফটওয়্যার ও গেম'], ['লাইভ টিভি', 'http://10.10.10.12', 'live_tv', '১০০+ চ্যানেল']] as $i => [$name, $url, $type, $note]) {
            MediaServer::create(['name' => $name, 'url' => $url, 'type' => $type, 'note' => $note, 'sort' => $i, 'is_active' => true, 'on_website' => true]);
        }
        PortalNotice::create(['title' => 'বিল দেওয়ার নতুন মাধ্যম', 'body' => 'এখন পোর্টাল থেকেই bKash ও Nagad এ বিল দেওয়া যায়।', 'type' => 'notice', 'panel' => 'both', 'is_active' => true, 'created_by' => $w->admin->id]);
        PortalNotice::create(['title' => 'মেয়াদ শেষের আগে বিল দিন, লাইন চালু রাখুন', 'type' => 'marquee', 'panel' => 'portal', 'is_active' => true, 'created_by' => $w->admin->id]);
        PortalNotice::create(['title' => 'আশুলিয়ায় রাতের কাজ', 'body' => 'আগের একটা নোটিশ, এখন আর দেখায় না।', 'type' => 'notice', 'panel' => 'portal', 'branch_id' => $w->things['branch.1']->id, 'starts_at' => now(), 'ends_at' => now()->addDays(3), 'is_active' => true, 'created_by' => $w->admin->id]);

        ApiClient::create(['name' => 'মোবাইল অ্যাপ (ডেমো)', 'token_hash' => hash('sha256', Str::random(60)), 'token_hint' => 'demo', 'abilities' => ['packages.read', 'requests.create'], 'is_active' => false, 'created_by' => $w->admin->id]);
    }

    /** মতামতের অংশ দেখতে কেমন, শুধু সেটা বোঝাতে; বানানো প্রশংসা নয়। মালিকের দেওয়া মতামত থাকলে বদলায় না */
    public static function reviews(callable $save): void
    {
        $content = Setting::group('website')['content'] ?? [] ?: [];
        if (! empty($content['bn']['reviews']['items'])) {
            return;
        }
        $content['bn']['reviews']['items'] = array_map(fn ($n) => ['name' => "গ্রাহকের নাম {$n}", 'role' => 'নমুনা', 'text' => 'এখানে আপনার গ্রাহকের আসল মতামত বসবে।', 'stars' => 5], ['১', '২', '৩']);
        $save($content);
    }

    private function bulk(string $body, array $filters): void
    {
        $customers = Customer::withoutGlobalScopes()->where('status', '!=', 'left')->where($filters);
        if ((clone $customers)->exists()) {
            $this->sms->toCustomers($customers, $body, $filters, $this->w->admin->id);
        }
    }

    /** সব SMS "পাঠানো হয়েছে" হিসেবে; আসলে কোথাও যায়নি (provider = demo) */
    public static function settleSms(int $after): void
    {
        $logs = fn () => NotificationLog::where('id', '>', $after)->where('status', 'queued');
        $logs()->whereRaw('id % 41 = 0')->update(['status' => 'failed', 'provider' => 'demo', 'error' => 'নম্বর বন্ধ (ডেমো)']);
        $logs()->update(['status' => 'sent', 'provider' => 'demo', 'sent_at' => DB::raw('created_at')]);
        foreach (SmsBatch::where('status', 'queued')->get() as $batch) {
            $failed = NotificationLog::where('batch_id', $batch->id)->where('status', 'failed')->count();
            $batch->update(['status' => 'done', 'sent' => $batch->total - $failed, 'failed' => $failed, 'finished_at' => $batch->created_at->copy()->addMinutes(2)]);
        }
    }
}
