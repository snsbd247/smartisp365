<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Payment;
use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\ContactMessage;
use App\Modules\Cms\Services\Seo;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Integration\Models\ApiClient;
use App\Modules\Integration\Support\ApiCatalog;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Notification\Services\OfficeMail;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ধাপ ১৪: ওয়েবসাইট CMS, SEO, যোগাযোগ, API টোকেন, ইমেইল, মালিকের ড্যাশবোর্ড */
class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    private const CMS = '/api/v1/studio/cms';

    private const SHELL = '<!doctype html><html><head><title>x</title></head><body><div id="root"></div></body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function login(string $role = 'admin', array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_pages_are_published_rendered_safely_and_scheduled(): void
    {
        $this->login();
        $body = "## শর্ত\n\n<script>alert(1)</script>\n\n**মোটা** [খারাপ](javascript:alert(1)) ![ছবি](cms:abc.jpg)";
        $id = $this->postJson(self::CMS.'/pages', ['type' => 'page', 'title' => 'সেবার শর্তাবলি', 'body' => $body, 'status' => 'published', 'in_menu' => true])->assertCreated()->json('data.id');
        $page = CmsPage::findOrFail($id);
        $this->assertSame('সেবার-শর্তাবলি', $page->slug);
        $this->postJson(self::CMS.'/pages', ['type' => 'page', 'title' => 'সেবার শর্তাবলি', 'status' => 'draft'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson(self::CMS.'/pages', ['type' => 'post', 'title' => 'ঈদ অফার', 'status' => 'published', 'published_at' => now()->addDay()->toDateTimeString()])->assertCreated();
        $this->postJson(self::CMS.'/pages', ['type' => 'post', 'title' => 'খসড়া', 'status' => 'draft'])->assertCreated();

        $this->guest();
        $this->getJson('/api/v1/public/site')->assertOk()->assertJsonPath('data.menu.0.title', 'সেবার শর্তাবলি')->assertJsonCount(0, 'data.posts');
        $html = $this->getJson('/api/v1/public/site/page/'.rawurlencode($page->slug))->assertOk()->json('data.html');
        $this->assertStringContainsString('<strong>মোটা</strong>', $html);
        $this->assertStringContainsString('/api/v1/public/site/images/abc.jpg', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->getJson('/api/v1/public/site/post/খসড়া')->assertNotFound();
        $this->travel(2)->days();
        $this->getJson('/api/v1/public/site/posts')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'ঈদ অফার');
    }

    public function test_images_banners_faq_settings_and_permissions(): void
    {
        Storage::fake('local');
        $this->login();
        $upload = fn () => $this->postJson(self::CMS.'/images', ['image' => UploadedFile::fake()->image('a.png', 40, 20)])->assertCreated()->json('data.image');
        $first = $upload();
        $second = $upload();
        $id = $this->postJson(self::CMS.'/banners', ['image' => $first, 'title' => 'অফার', 'link_url' => '/apply'])->assertOk()->json('data.id');
        $this->postJson(self::CMS.'/banners', ['image' => $first, 'link_url' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->postJson(self::CMS.'/banners', ['image' => '../../.env'])->assertUnprocessable();
        $this->get("/api/v1/public/site/images/{$first}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->putJson(self::CMS."/banners/{$id}", ['image' => $second])->assertOk();
        Storage::disk('local')->assertMissing("cms/{$first}")->assertExists("cms/{$second}");
        $this->postJson(self::CMS.'/images', ['image' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertUnprocessable();
        $this->postJson(self::CMS.'/faqs', ['question' => 'লাইন কত দিনে?', 'answer' => '২ দিনে'])->assertOk();
        $this->putJson(self::CMS.'/settings', ['seo_title' => 'দ্রুত নেট', 'coverage_spots' => [['name' => 'মিরপুর', 'lat' => 23.8, 'lng' => 90.36, 'radius' => 800]]])->assertOk();
        $this->getJson('/api/v1/public/site')->assertJsonPath('data.seo_title', 'দ্রুত নেট')->assertJsonPath('data.faqs.0.answer', '২ দিনে')->assertJsonCount(1, 'data.banners');
        $this->getJson('/api/v1/public/site/coverage')->assertOk()->assertJsonPath('data.spots.0.radius', 800);
        $this->assertTrue(AuditLog::where('auditable_type', (new CmsBanner)->getMorphClass())->exists());

        $this->login('support');
        $this->getJson(self::CMS)->assertForbidden();
        $this->postJson(self::CMS.'/faqs', ['question' => 'ক', 'answer' => 'খ'])->assertForbidden();
    }

    public function test_contact_form_notifies_the_office_and_ignores_bots(): void
    {
        $admin = $this->login();
        $this->guest();
        $send = fn (array $x = []) => $this->postJson('/api/v1/public/contact', $x + ['name' => 'করিম', 'mobile' => '+8801711111111', 'message' => 'লাইন লাগবে']);
        $send()->assertCreated();
        $send()->assertCreated(); // দুবার চাপ
        $send(['website' => 'http://spam', 'message' => 'x'])->assertCreated();
        $send(['mobile' => '123'])->assertUnprocessable();
        $this->assertSame(1, ContactMessage::count());
        $this->assertSame('01711111111', ContactMessage::first()->mobile);
        $this->assertSame(1, $admin->notifications()->count());

        $this->actingAs($admin, 'web');
        $this->putJson(self::CMS.'/messages/'.ContactMessage::first()->id, ['done' => true])->assertOk();
        $this->getJson(self::CMS.'/messages?filter[status]=done')->assertJsonPath('data.0.handler', $admin->name);
        $this->putJson(self::CMS.'/settings', ['contact_form' => false])->assertOk();
        $send(['message' => 'আরেকটা'])->assertConflict();
    }

    public function test_seo_is_injected_on_the_server(): void
    {
        Setting::put('company', 'name', 'Test <ISP>');
        Package::create(['name' => 'Home 20', 'code' => 'H20', 'connection_type' => 'pppoe', 'download_kbps' => 20480, 'upload_kbps' => 20480, 'price' => 800, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active', 'is_public' => true]);
        CmsPage::create(['type' => 'post', 'slug' => 'offer', 'title' => 'অফার </script>', 'body' => 'নতুন **অফার**', 'status' => 'published', 'published_at' => now()->subHour()]);
        $seo = app(Seo::class);

        [$html, $status] = $seo->render(self::SHELL, '/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Test &lt;ISP&gt;</title>', $html);
        $this->assertStringContainsString('Home 20', $html);
        $this->assertStringContainsString('InternetServiceProvider', $html);
        [$html, $status] = $seo->render(self::SHELL, 'blog/offer');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('নতুন অফার', $html);
        $this->assertStringContainsString('\u003C/script\u003E', $html);
        $this->assertSame(404, $seo->render(self::SHELL, 'blog/none')[1]);
        $this->assertSame(404, $seo->render(self::SHELL, 'wp-login.php')[1]);
        $this->assertSame(200, $seo->render(self::SHELL, 'pay/result')[1]);
        [$html, $status] = $seo->render(self::SHELL, 'studio/anything');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('noindex', $html);

        $this->get('/robots.txt')->assertOk()->assertSee('/sitemap.xml')->assertSee('Disallow: /studio');
        $this->get('/sitemap.xml')->assertOk()->assertSee('/blog/offer', false);
    }

    public function test_api_tokens_have_abilities_ip_limit_expiry_and_rotation(): void
    {
        $branch = Branch::create(['code' => 'HQ', 'name' => 'HQ']);
        $customer = Customer::create(['code' => 'C001', 'branch_id' => $branch->id, 'name' => 'রহিম', 'mobile' => '01711111111', 'status' => 'active', 'nid_number' => '1234567890']);
        Payment::create(['receipt_no' => 'R1', 'customer_id' => $customer->id, 'amount' => 500, 'method' => 'cash', 'status' => 'verified', 'paid_at' => now()]);
        $this->login('admin');
        $api = '/api/v1/studio/api-clients';
        $token = $this->postJson($api, ['name' => 'ERP', 'abilities' => ['customers.read', 'requests.create']])->assertCreated()->json('data.token');
        $client = ApiClient::firstOrFail();
        $this->assertStringNotContainsString($token, $this->getJson($api)->assertOk()->getContent());
        $this->assertStringNotContainsString($client->token_hash, json_encode(AuditLog::all()));

        $this->guest();
        $call = fn (string $path, ?string $t = null) => $this->withHeader('Authorization', 'Bearer '.($t ?? $token))->getJson("/api/v1/ext{$path}");
        $call('/me')->assertOk()->assertJsonPath('data.name', 'ERP');
        $body = $call('/customers?search=1711111111')->assertOk()->assertJsonPath('meta.total', 1)->getContent();
        $this->assertStringNotContainsString('1234567890', $body);
        $call('/customers/C001')->assertOk()->assertJsonPath('data.name', 'রহিম');
        $call('/customers/NOPE')->assertNotFound();
        $call('/payments')->assertForbidden();
        $call('/me', 'isp_wrong')->assertUnauthorized();
        $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/ext/connection-requests', ['name' => 'নতুন', 'mobile' => '01811111111', 'address' => 'ঢাকা'])->assertCreated()->assertJsonPath('data.duplicate', false);

        $client->refresh()->update(['abilities' => ['billing.read'], 'allowed_ips' => ['10.0.0.0/8']]);
        $call('/payments')->assertForbidden();
        $client->update(['allowed_ips' => ['127.0.0.1']]);
        $call('/payments')->assertOk()->assertJsonPath('data.0.receipt_no', 'R1');
        $client->update(['expires_on' => today()->subDay()]);
        $call('/me')->assertUnauthorized();
        $client->update(['expires_on' => null]);

        $this->login('admin');
        $new = $this->postJson("{$api}/{$client->id}/rotate")->assertOk()->json('data.token');
        $call('/me')->assertUnauthorized();
        $call('/me', $new)->assertOk();

        $this->login('admin', ['branch_id' => $branch->id]); // এক ব্রাঞ্চের ইউজার সব ব্রাঞ্চের টোকেন বানাতে পারে না
        $this->postJson($api, ['name' => 'X', 'abilities' => ['customers.read']])->assertForbidden();
        $this->login('manager');
        $this->getJson($api)->assertForbidden();
    }

    public function test_api_docs_match_the_routes(): void
    {
        $routes = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/ext/'))
            ->map(fn ($r) => $r->methods()[0].' '.substr($r->uri(), 10).' '.(explode(':', collect($r->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'api.client')))[1] ?? ''))->sort()->values();
        $docs = collect(ApiCatalog::ENDPOINTS)->map(fn ($e) => "{$e['method']} {$e['path']} {$e['ability']}")->sort()->values();
        $this->assertSame($docs->all(), $routes->all());
    }

    public function test_mail_settings_keep_the_password_secret_and_send_alerts(): void
    {
        $this->login();
        $data = ['enabled' => true, 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none', 'username' => 'u', 'password' => 'top-secret', 'from_address' => 'a@example.com', 'alert_to' => ['b@example.com']];
        $this->putJson('/api/v1/studio/mail', $data)->assertOk();
        $this->assertStringNotContainsString('top-secret', $this->getJson('/api/v1/studio/mail')->assertJsonPath('data.has_password', true)->getContent());
        $this->assertStringNotContainsString('top-secret', json_encode(AuditLog::all()));
        // পাসওয়ার্ড ছাড়া অন্য সার্ভারে পাঠানো যায় না
        $this->putJson('/api/v1/studio/mail', ['host' => 'evil.example.com', 'password' => null] + $data)->assertUnprocessable();
        $this->postJson('/api/v1/studio/mail/test', ['to' => 'c@example.com'])->assertUnprocessable(); // এই পোর্টে সার্ভার নেই

        $this->mock(OfficeMail::class, function ($m) {
            $m->shouldReceive('configured')->andReturn(true);
            $m->shouldReceive('toOffice')->once()->andReturn(true);
        });
        $alerts = app(AlertCenter::class);
        $alert = $alerts->raise('t', 'test', 'critical', 'ডিস্ক পূর্ণ');
        $alerts->flush();
        $this->assertNotNull($alert->fresh()->notified_at);
    }

    public function test_executive_dashboard_counts_growth_and_respects_permissions(): void
    {
        $branch = Branch::create(['code' => 'HQ', 'name' => 'HQ']);
        $make = fn (string $code, string $joined, ?string $left = null) => Customer::create(['code' => $code, 'branch_id' => $branch->id, 'name' => $code, 'mobile' => '01711111111',
            'status' => $left ? 'left' : 'active', 'connection_date' => $joined, 'left_at' => $left]);
        $this->travelTo('2026-12-20 12:00:00');
        $make('A', '2025-01-01');
        $b = $make('B', '2026-12-01');
        $make('C', '2026-10-05', '2026-12-10');
        Payment::create(['receipt_no' => 'R1', 'customer_id' => $b->id, 'amount' => 700, 'method' => 'cash', 'status' => 'verified', 'paid_at' => '2026-12-05 10:00']);

        $this->login('admin');
        $data = $this->getJson('/api/v1/studio/reports/executive')->assertOk()->json('data');
        $this->assertCount(12, $data['months']);
        $dec = $data['months'][11];
        $this->assertSame(['2026-12', 2, 1, 1, 50], [$dec['month'], $dec['customers'], $dec['new'], $dec['left'], (int) $dec['churn']]);
        $this->assertSame(700, (int) $dec['collected']);
        $this->assertArrayHasKey('profit', $dec);
        $this->assertSame([2, 1], [$data['months'][10]['customers'], $data['months'][8]['customers']]); // নভেম্বর, সেপ্টেম্বর

        $this->login('admin', ['branch_id' => $branch->id]);
        $this->assertArrayNotHasKey('profit', $this->getJson('/api/v1/studio/reports/executive')->assertOk()->json('data.months.0'));
        $this->login('support');
        $this->getJson('/api/v1/studio/reports/executive')->assertForbidden();
    }

    public function test_every_site_text_is_edited_from_studio_per_language(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('cms/old1.jpg', 'x');
        $this->login();
        $put = fn (string $section, array $values, string $lang = 'bn') => $this->putJson(self::CMS.'/content', compact('lang', 'section', 'values'));

        $put('hero', ['title' => 'মিরপুরের নেট', 'image' => 'old1.jpg', 'badge' => '', 'hack' => 'x'])->assertOk()->assertJsonPath('data.bn.hero', ['badge' => '', 'title' => 'মিরপুরের নেট', 'image' => 'old1.jpg']);
        $put('hero', ['title' => 'Mirpur net'], 'en')->assertOk();
        $put('reviews', ['items' => [['name' => 'রহিম', 'text' => 'ভালো', 'stars' => 9]]])->assertOk();
        $put('heads', ['packages_title' => 'আমাদের প্যাকেজ'])->assertOk();
        $this->getJson('/api/v1/public/site')->assertJsonPath('data.content.bn.hero.title', 'মিরপুরের নেট')->assertJsonPath('data.content.en.hero.title', 'Mirpur net')
            ->assertJsonPath('data.content.bn.reviews.items.0', ['name' => 'রহিম', 'role' => '', 'text' => 'ভালো', 'stars' => 5]);
        [$html, $status] = app(Seo::class)->render(self::SHELL, 'packages');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>আমাদের প্যাকেজ | ', $html);
        $this->assertStringContainsString('/about</loc>', app(Seo::class)->sitemap());

        // ভুল লিংক, রং, ছবি ও অজানা অংশ
        $put('hero', ['link' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors('link');
        $put('hero', ['link' => '//evil.test'])->assertStatus(422);
        $put('theme', ['primary' => 'red;}'])->assertStatus(422);
        $put('hero', ['image' => '../../.env'])->assertStatus(422);
        $put('nothing', [])->assertStatus(422);

        // শুরুর লেখায় ফেরালে অংশটা ও আপলোড করা ছবি মুছে যায়, অন্য ভাষা থাকে
        $put('hero', [])->assertOk()->assertJsonMissingPath('data.bn.hero')->assertJsonPath('data.en.hero.title', 'Mirpur net');
        Storage::disk('local')->assertMissing('cms/old1.jpg');

        $this->login('support');
        $put('hero', ['title' => 'x'])->assertForbidden();
    }

    public function test_package_cards_and_media_servers_reach_the_site_only_when_chosen(): void
    {
        $this->login();
        $this->postJson('/api/v1/studio/packages', ['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000, 'price' => 800, 'validity' => 1, 'validity_unit' => 'month',
            'is_public' => true, 'is_popular' => true, 'show_on_home' => false, 'features' => ['BDIX আনলিমিটেড']])->assertCreated();
        foreach (['FTP' => true, 'গোপন' => false] as $name => $site) {
            $this->postJson('/api/v1/studio/media-servers', ['name' => $name, 'url' => 'http://10.0.0.5', 'type' => 'ftp', 'on_website' => $site])->assertSuccessful();
        }
        $this->guest();
        $this->getJson('/api/v1/public/connection-options')->assertJsonPath('data.packages.0.features', ['BDIX আনলিমিটেড'])->assertJsonPath('data.packages.0.is_popular', true)->assertJsonPath('data.packages.0.show_on_home', false);
        $this->getJson('/api/v1/public/site')->assertJsonCount(1, 'data.servers')->assertJsonPath('data.servers.0.name', 'FTP');
    }
}
