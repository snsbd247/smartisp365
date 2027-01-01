<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Models\RouterInterface;
use App\Modules\Network\Models\RouterTrafficSample;
use App\Modules\Network\Services\HotspotPages;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterUnreachable;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Network\Services\RouterSetup;
use App\Modules\Network\Services\VoucherService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ধাপ ১৬: Hotspot লগিন পেজ, MikroTik কমান্ড ফাইল, আর Public IP ছাড়া রাউটার নিজে ভাউচার আনা */
class RouterPullTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/network/routers';

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->actingAs(User::factory()->create()->assignRole('super_admin'), 'web');
        $this->package = Package::create(['name' => 'WiFi 1 দিন', 'connection_type' => 'hotspot', 'download_kbps' => 5000, 'upload_kbps' => 3000, 'price' => 20,
            'validity' => 1, 'validity_unit' => 'day', 'data_limit_mb' => 1024, 'status' => 'active']);
    }

    private function pullRouter(): Router
    {
        $id = $this->postJson(self::API, ['name' => 'দোকান WiFi', 'link' => 'pull'])->assertCreated()->assertJsonPath('data.mode', 'control')->assertJsonPath('data.host', null)->json('data.id');

        return Router::findOrFail($id);
    }

    private function pull(Router $router, array $data = []): string
    {
        return $this->post('/api/v1/router/pull', ['key' => $router->pullKey()] + $data)->assertOk()->getContent();
    }

    private function vouchers(Router $router, int $count)
    {
        return app(VoucherService::class)->generate(['package_id' => $this->package->id, 'router_id' => $router->id, 'quantity' => $count, 'prefix' => ''], null)->id
            ? HotspotVoucher::where('router_id', $router->id)->orderBy('id')->get() : null;
    }

    public function test_router_without_public_ip_pulls_vouchers_and_reports(): void
    {
        $router = $this->pullRouter();
        $this->assertStringNotContainsString($router->pullKey(), $this->getJson(self::API)->assertOk()->getContent().json_encode(AuditLog::all()).DB::table('routers')->value('pull_key'));
        $vouchers = $this->vouchers($router, 25);

        $this->post('/api/v1/router/pull', ['key' => 'wrong'])->assertForbidden();
        $this->post('/api/v1/router/pull')->assertForbidden();

        // ২০টা করে; ack এলে তবেই "রাউটারে আছে"
        $first = $vouchers[0];
        $lines = explode("\n", trim($this->pull($router)));
        $this->assertCount(20, $lines);
        $this->assertSame("a|{$first->id}|{$first->code}|sisp-{$this->package->id}|3000k/5000k|1d|1073741824|-", $lines[0]);
        $ack = implode(',', array_map(fn ($l) => 'a'.explode('|', $l)[1], $lines));
        $this->assertCount(5, explode("\n", trim($this->pull($router, ['ack' => $ack]))));
        $rest = $vouchers->slice(20)->values();
        $this->assertSame('', $this->pull($router, ['ack' => "a{$rest[0]->id},a{$rest[1]->id},a{$rest[2]->id},a{$rest[3]->id},e{$rest[4]->id}"]));
        $this->assertSame(24, HotspotVoucher::where('sync_status', 'synced')->count());
        $this->assertStringContainsString('রাউটার নেয়নি', $rest[4]->refresh()->sync_error);

        // অন্য রাউটারের ভাউচারে ack চলে না
        $other = $this->vouchers($this->pullRouter(), 1)[0];
        $this->pull($router, ['ack' => "a{$other->id}"]);
        $this->assertSame('pending', $other->refresh()->sync_status);

        // খবর: প্রথম লগিন → মেয়াদ শুরু, অনলাইন; রাউটারের সময়ের দুই রকম লেখা
        $info = ['v' => '7.25.3 (stable)', 'b' => 'hEX', 'up' => '1d02:03:04', 'c' => '7', 'mf' => '100', 'mt' => '200', 'sn' => 'HX1', 'n' => 'SHOP', 'u' => 24];
        $this->pull($router, ['on' => "{$first->code},AA:BB:CC:00:00:01,10.5.50.20,00:30:00,1000,5000,*A1;"] + $info);
        $this->assertSame(['active', '2026-12-10 09:30:00', '2026-12-11 09:30:00', 'AA:BB:CC:00:00:01'],
            [$first->refresh()->status, $first->activated_at->toDateTimeString(), $first->expires_at->toDateTimeString(), $first->mac_address]);
        $router->refresh();
        $this->assertSame(['online', 1, '7.25.3 (stable)', 'SHOP', 'HX1', 7], [$router->status, $router->online_count, $router->ros_version, $router->identity, $router->serial, $router->cpu_load]);
        $session = NetworkSession::sole();
        $this->assertSame([1000, 5000, $first->id], [$session->bytes_up, $session->bytes_down, $session->hotspot_voucher_id]);

        // কেউ নেই (ফাঁকা "on") → সেশন শেষ; বড় তালিকা কয়েক ভাগে
        $this->pull($router, ['on' => ''] + $info);
        $this->assertNotNull($session->refresh()->ended_at);
        $this->pull($router, ['on' => "{$vouchers[1]->code},AA:BB:CC:00:00:02,10.5.50.21,5s,0,0,*A2;", 'more' => '1']);
        $this->pull($router, ['on' => "{$vouchers[2]->code},AA:BB:CC:00:00:03,10.5.50.22,5s,0,0,*A3;"] + $info);
        $this->assertSame(2, $router->refresh()->online_count);

        // মেয়াদ শেষ → মোছার সারি; মাঝখানের ভুল ack এ কিছু হয় না
        $this->travelTo('2026-12-11 09:31:00');
        $this->assertSame("d|{$first->id}|{$first->code}\n", $this->pull($router, ['on' => ''] + $info));
        $this->pull($router, ['ack' => "a{$first->id}"]);
        $this->assertSame(['expired', 'pending'], [$first->refresh()->status, $first->sync_status]);
        $this->assertSame('', $this->pull($router, ['ack' => "d{$first->id}"]));

        // রাউটার রিসেট হলে (কোড কম) সব চালু কোড আবার
        $this->assertCount(20, explode("\n", trim($this->pull($router, ['on' => '', 'u' => 0] + $info))));
        $this->assertSame(23, HotspotVoucher::where('router_id', $router->id)->where('sync_status', 'pending')->count());
    }

    public function test_pull_router_sends_interface_counters_for_graph(): void
    {
        $router = $this->pullRouter();
        $info = ['on' => '', 'v' => '6.49', 'u' => 0];
        // ভাঙা বা PPPoE এর সারি বাদ, বাকিগুলো জমা
        $this->pull($router, ['if' => 'ether1,ether,1000,2000,false,true;<pppoe-rahim>,pppoe-in,5,5,false,true;ether2,ether,x,1,false,true;br,bridge,10,20,true,false;'] + $info);
        $names = RouterInterface::where('router_id', $router->id)->orderBy('name')->get();
        $this->assertSame(['br', 'ether1'], $names->pluck('name')->all());
        $this->assertNull($names[1]->in_bps); // প্রথম পড়ায় গতি হয় না, শুধু কাউন্টার
        $this->assertSame([false, true], [$names[0]->enabled, $names[1]->running]);

        // এক মিনিট পরের কাউন্টার → গতি ও গ্রাফের সারি
        $this->travel(60)->seconds();
        $this->pull($router, ['if' => 'ether1,ether,8500,14000,false,true;'] + $info);
        $ether = RouterInterface::where('name', 'ether1')->sole();
        $this->assertSame([1000, 1600], [$ether->in_bps, $ether->out_bps]);
        $this->assertSame(1, RouterTrafficSample::where('router_interface_id', $ether->id)->where('step', 60)->count());

        $graph = $this->getJson(self::API."/{$router->id}/graph/{$ether->id}?from=2026-12-10T09:00:00&to=2026-12-10T11:00:00")->assertOk()->json('data');
        $this->assertSame(1000, collect($graph['points'])->firstWhere('in_avg', 1000)['in_avg']);
        $this->assertSame(1000, $this->getJson(self::API."/{$router->id}/graph-interfaces")->assertOk()->json('data.interfaces.1.in_bps'));

        // রাউটারের স্ক্রিপ্টে কাউন্টার পাঠানোর অংশ আছে
        $this->assertStringContainsString('&if=', RouterSetup::pullScript('http://x/api/v1/router/pull', 'k'));
    }

    public function test_silent_pull_router_goes_offline_and_server_never_connects(): void
    {
        $router = $this->pullRouter();
        $poller = app(RouterPoller::class);
        $this->assertFalse($poller->poll($router));
        $this->assertSame(['unknown', 0], [$router->refresh()->status, Alert::count()]); // এখনো বসানো হয়নি: অ্যালার্ট নয়

        $this->pull($router, ['on' => '', 'v' => '6.49']);
        $this->assertTrue($poller->poll($router->refresh()));
        $this->travel(5)->minutes();
        $poller->poll($router->refresh());
        $poller->poll($router->refresh());
        $this->assertSame('offline', $router->refresh()->status);
        $this->assertSame(1, Alert::where('type', 'router_offline')->count());
        $this->pull($router, ['on' => '', 'v' => '6.49']);
        $this->assertSame('online', $router->refresh()->status);

        $this->getJson(self::API."/{$router->id}/interfaces")->assertStatus(502);
        $this->expectException(RouterUnreachable::class);
        app(RouterConnector::class)->open($router);
    }

    public function test_setup_command_file_link_and_login_pages(): void
    {
        $router = $this->pullRouter();
        $url = self::API."/{$router->id}/hotspot-setup";
        $body = ['wan' => 'ether1', 'port' => 'ether5', 'network' => '10.5.50.0/24'];
        $this->postJson($url, ['port' => 'ether1'] + $body)->assertJsonValidationErrors('port');
        $this->postJson($url, ['wan' => 'x"; /user remove'] + $body)->assertJsonValidationErrors('wan');
        foreach (['8.8.8.0/24', '10.5.50.5/24', '10.5.50.0/8', '10.5.500.0/24', 'abc'] as $bad) {
            $this->postJson($url, ['network' => $bad] + $body)->assertJsonValidationErrors('network');
        }

        $data = $this->postJson($url, $body)->assertOk()->json('data');
        $this->assertSame($body, $router->refresh()->hotspot_setup);
        $this->assertStringContainsString('address=10.5.50.1/24', $data['install']);
        $this->assertStringContainsString('ranges=10.5.50.10-10.5.50.254', $data['install']);
        $this->assertStringContainsString('dst-host=localhost', $data['install']);
        $this->assertStringContainsString($router->pullKey(), $data['install']);
        // v6 এর Terminal এ "?" মানে সাহায্য, আর বাংলা ভাঙে
        $this->assertDoesNotMatchRegularExpression('/[^\x00-\x7F]|\?/', $data['command'].$data['install'].$data['remove']);
        $this->assertStringNotContainsString($router->pullKey(), $data['command'].json_encode(AuditLog::all()));

        // এক লাইনের লিংক: লগিন ছাড়া, এক ঘণ্টা
        preg_match('#/api/v1/router/setup/[A-Za-z0-9]{40}#', $data['command'], $m);
        $this->assertSame($data['install'], $this->get($m[0])->assertOk()->getContent());
        $this->get('/api/v1/router/setup/'.str_repeat('a', 40))->assertNotFound();
        $this->travel(61)->minutes();
        $this->get($m[0])->assertNotFound();

        // API দিয়ে চলা রাউটার: ইউজার ও পাসওয়ার্ড ফাইলে, বিশেষ অক্ষর এস্কেপ
        $api = Router::create(['name' => 'B', 'host' => '10.0.0.1', 'username' => 'smartisp', 'password' => 'a$b"c\\d']);
        $text = RouterSetup::install($api, 'http://10.9.9.9', $body);
        $this->assertStringContainsString('password="a\\$b\\"c\\\\d"', $text);
        $this->assertStringContainsString('address=10.9.9.9/32', $text);
        $this->assertStringNotContainsString('sisp-pull', $text);

        // লগিন পেজ: শুধু কোড; ফাইল রাউটার নিজে নামায়
        Setting::put('company', 'name', 'Test <Net>');
        $page = $this->get("/api/v1/router/hotspot/{$router->id}/login.html")->assertOk()->getContent();
        $this->assertStringContainsString('Test &lt;Net&gt;', $page);
        $this->assertStringContainsString('$(link-login-only)', $page);
        $this->assertStringNotContainsString('type="password"', $page);
        $this->assertStringNotContainsString('অনলাইনে কোড কিনুন', $page);
        $this->get("/api/v1/router/hotspot/{$router->id}/style.css")->assertNotFound();
        $this->get('/api/v1/router/hotspot/999/login.html')->assertNotFound();
        $this->assertSame([...HotspotPages::PAGES, 'errors.txt'], array_keys(HotspotPages::files($router, 'http://localhost')));
        foreach (HotspotPages::files($router, 'http://localhost') as $file => $text) {
            $this->assertDoesNotMatchRegularExpression('/\{(css|name|logo|hotline|shop)\}/', $text, $file);
        }

        $this->actingAs(User::factory()->create()->assignRole('support'), 'web');
        $this->postJson($url, $body)->assertForbidden();
    }
}
