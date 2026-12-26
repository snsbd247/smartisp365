<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RadiusServer;
use App\Modules\Network\Services\RadiusStore;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeRouter;
use Tests\TestCase;

/** ফেজ ৩ এর বাকি: FreeRADIUS (ইউজার লেখা, সেশন তোলা, ফিরিয়ে আনা) ও IP–MAC binding */
class RadiusTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const HOST = '10.0.0.1';

    private FakeRouter $fake;

    private Branch $branch;

    private Package $package;

    private bool $alive = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        config(['services.radius.secret' => 'status-secret']);
        $this->fake = new FakeRouter;
        $this->app->instance(RouterConnector::class, $this->fake);
        $this->mock(RadiusServer::class, function ($mock) {
            $mock->shouldReceive('installed')->andReturnUsing(fn () => (bool) config('services.radius.secret'));
            $mock->shouldReceive('alive')->andReturnUsing(fn () => $this->alive);
        });
        foreach ([self::HOST, '10.0.0.2'] as $host) {
            $this->fake->put($host, '/ppp/profile', ['name' => 'default', 'local-address' => '10.10.0.1', 'remote-address' => 'pool1']);
            $this->fake->put($host, '/system/resource', ['version' => '7.16', 'uptime' => '1d2h']);
        }
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->package = $this->package('Home 20', 'pppoe');
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
    }

    private function package(string $name, string $type, array $extra = []): Package
    {
        return Package::create($extra + ['name' => $name, 'connection_type' => $type, 'download_kbps' => 20000, 'upload_kbps' => 10000, 'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
    }

    private function router(string $auth = 'radius', string $host = self::HOST): Router
    {
        return Router::create(['name' => "R {$host}", 'host' => $host, 'username' => 'api', 'password' => 'secret', 'mode' => 'control', 'auth' => $auth])->refresh();
    }

    /** সেটআপ স্ক্রিপ্ট চালানোর পরের অবস্থা */
    private function scriptRun(string $host = self::HOST): void
    {
        $this->fake->put($host, '/radius', ['service' => 'ppp,hotspot', 'address' => '10.0.0.9', 'disabled' => 'false']);
        $this->fake->put($host, '/ppp/aaa', ['use-radius' => 'true']);
        $this->fake->put($host, '/ip/hotspot/profile', ['name' => 'hsprof1', 'use-radius' => 'true']);
    }

    private function service(array $fields = [], ?Package $package = null, string $mobile = '01711000001'): CustomerService
    {
        $id = $this->postJson(self::API.'/customers', ['name' => 'করিম', 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');
        $service = $this->postJson(self::API."/customers/{$id}/services", $fields + ['package_id' => ($package ?? $this->package)->id, 'username' => 'karim', 'password' => 'password',
            'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated()->json('data.id');

        return CustomerService::findOrFail($service);
    }

    private function active(string $name, string $host = self::HOST): void
    {
        $this->fake->put($host, '/ppp/active', ['name' => $name, 'address' => '10.10.0.5', 'uptime' => '1h', 'session-id' => '81']);
    }

    private function check(string $name): array
    {
        return DB::table('radcheck')->where('username', $name)->pluck('value', 'attribute')->all();
    }

    private function reply(string $name): array
    {
        return DB::table('radreply')->where('username', $name)->pluck('value', 'attribute')->all();
    }

    public function test_pppoe_user_lives_in_radius_and_follows_billing_status(): void
    {
        $this->router();
        $service = $this->service(['ip_address' => '10.10.0.50']);
        $this->assertSame('failed', $service->refresh()->sync_status, 'স্ক্রিপ্ট না চালালে লেখা হয় না');
        $this->assertStringContainsString('RADIUS চালু নয়', $service->sync_error);

        $this->scriptRun();
        $this->active('karim');
        $this->postJson(self::API."/services/{$service->id}/resync")->assertOk();
        $this->assertSame('synced', $service->refresh()->sync_status, (string) $service->sync_error);
        $this->assertSame(['NT-Password' => '0x8846F7EAEE8FB117AD06BDD830B7586C'], $this->check('karim'), 'খোলা পাসওয়ার্ড রাখা হয় না');
        $this->assertSame('10000k/20000k', $this->reply('karim')['Mikrotik-Rate-Limit']);
        $this->assertSame('10.10.0.50', $this->reply('karim')['Framed-IP-Address']);
        $this->assertNull($this->fake->find(self::HOST, '/ppp/secret', 'name', 'karim'));
        $this->assertNotNull($this->fake->find(self::HOST, '/ppp/active', 'name', 'karim'), 'প্রথমবার চালু লাইন কাটা হয় না');

        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->assertSame('Reject', $this->check('karim')['Auth-Type']);
        $this->assertNull($this->fake->find(self::HOST, '/ppp/active', 'name', 'karim'), 'লাইন কাটা');

        $settings = $this->getJson(self::API.'/network/settings')->assertJsonPath('data.radius_installed', true)->json('data');
        $this->putJson(self::API.'/network/settings', ['suspend_mode' => 'redirect'] + $settings)->assertOk();
        $this->assertArrayNotHasKey('Auth-Type', $this->check('karim'));
        $this->assertSame(['sisp-unpaid', '512k/512k'], [$this->reply('karim')['Mikrotik-Address-List'], $this->reply('karim')['Mikrotik-Rate-Limit']]);

        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'active'])->assertOk();
        $this->assertArrayNotHasKey('Mikrotik-Address-List', $this->reply('karim'));
        $service->refresh()->delete();
        $this->assertSame([[], []], [$this->check('karim'), $this->reply('karim')]);
    }

    public function test_switching_auth_moves_users_both_ways_and_needs_a_live_server(): void
    {
        $router = $this->router('local');
        $service = $this->service();
        $this->assertNotNull($this->fake->find(self::HOST, '/ppp/secret', 'name', 'karim'));
        $this->scriptRun();
        $this->active('karim');
        $body = $router->only(['name', 'host', 'api_port', 'use_ssl', 'username']);

        config(['services.radius.secret' => null]);
        $this->putJson(self::API."/network/routers/{$router->id}", $body + ['auth' => 'radius'])->assertUnprocessable()->assertJsonValidationErrors('auth');
        config(['services.radius.secret' => 'status-secret']);

        $this->alive = false;
        $res = $this->putJson(self::API."/network/routers/{$router->id}", $body + ['auth' => 'radius'])->assertOk();
        $this->assertStringNotContainsString('radius_secret', $res->content());
        $this->assertSame('failed', $service->refresh()->sync_status);
        $this->assertNotNull($this->fake->find(self::HOST, '/ppp/secret', 'name', 'karim'), 'সার্ভার বন্ধ, রাউটারের ইউজার থাকে');
        $this->alive = true;
        $this->postJson(self::API."/network/routers/{$router->id}/retry")->assertOk();
        $this->assertSame('synced', $service->refresh()->sync_status);
        $this->assertNull($this->fake->find(self::HOST, '/ppp/secret', 'name', 'karim'));
        $this->assertNotNull($this->fake->find(self::HOST, '/ppp/active', 'name', 'karim'));

        $secret = $router->refresh()->radius_secret;
        $this->assertSame($secret, DB::table('nas')->where('nasname', self::HOST)->value('secret'));
        $this->assertNotSame($secret, DB::table('routers')->value('radius_secret'), 'encrypted');
        $this->assertStringNotContainsString($secret, AuditLog::all()->toJson());
        $script = collect($this->getJson(self::API."/network/routers/{$router->id}/scripts")->assertOk()->json('data'))->firstWhere('key', 'radius');
        $this->assertStringContainsString("secret=\"{$secret}\" src-address=10.0.0.1", $script['text']);
        $this->getJson(self::API."/network/routers/{$router->id}/audit")->assertOk()->assertJsonPath('data.rows', []);

        $this->putJson(self::API."/network/routers/{$router->id}", $body + ['auth' => 'local'])->assertOk();
        $this->assertSame('password', $this->fake->find(self::HOST, '/ppp/secret', 'name', 'karim')['password']);
        $this->assertSame([], $this->check('karim'));
        $this->assertSame(0, DB::table('nas')->count());
    }

    public function test_moving_and_renaming_keeps_only_current_rows(): void
    {
        $first = $this->router();
        $second = $this->router('radius', '10.0.0.2');
        $this->scriptRun();
        $this->scriptRun('10.0.0.2');
        $service = $this->service(['router_id' => $first->id]);
        $this->assertNotEmpty($this->check('karim'));
        $this->active('karim');

        $service->refresh()->update(['router_id' => $second->id]);
        $this->assertNotEmpty($this->check('karim'), 'নতুন রাউটারেও একই নাম');
        $this->assertNull($this->fake->find(self::HOST, '/ppp/active', 'name', 'karim'), 'পুরোনো রাউটারের লাইন কাটা');
        $service->refresh()->update(['username' => 'karim2']);
        $this->assertSame([], $this->check('karim'));
        $this->assertNotEmpty($this->check('karim2'));

        $this->deleteJson(self::API."/network/routers/{$second->id}")->assertOk();
        $this->assertSame([], $this->check('karim2'));
    }

    public function test_hotspot_voucher_and_mac_lock(): void
    {
        Setting::put('network', 'mac_lock', true);
        $router = $this->router();
        $this->scriptRun();
        $this->service(['username' => 'hot1', 'mac_address' => 'aa-bb-cc-dd-ee-ff'], $this->package('Hot', 'hotspot'));
        $this->assertSame(['Cleartext-Password' => 'password', 'Calling-Station-Id' => 'AA:BB:CC:DD:EE:FF'], $this->check('hot1'));

        $package = $this->package('Day', 'hotspot', ['validity_unit' => 'day', 'data_limit_mb' => 5120]);
        $this->postJson(self::API.'/network/voucher-batches', ['package_id' => $package->id, 'router_id' => $router->id, 'quantity' => 1])->assertCreated();
        $voucher = HotspotVoucher::firstOrFail();
        $this->assertSame($voucher->code, $this->check($voucher->code)['Cleartext-Password']);
        $reply = $this->reply($voucher->code);
        $this->assertSame(['86400', '1073741824', '1'], [$reply['Session-Timeout'], $reply['Mikrotik-Total-Limit'], $reply['Mikrotik-Total-Limit-Gigawords']]);
        $voucher->update(['status' => 'expired', 'sync_status' => 'pending']);
        app(RouterPoller::class)->poll($router->refresh());
        $this->assertSame([], $this->check($voucher->code));
    }

    public function test_accounting_becomes_sessions_and_server_down_raises_alert(): void
    {
        $router = $this->router();
        $this->scriptRun();
        $service = $this->service();
        $row = ['acctsessionid' => 's1', 'acctuniqueid' => 'u1', 'username' => 'karim', 'nasipaddress' => self::HOST, 'framedprotocol' => 'PPP', 'framedipaddress' => '10.10.0.7',
            'callingstationid' => 'aa:bb:cc:00:11:22', 'acctstarttime' => '2026-12-10 09:58:10'];
        DB::table('radacct')->insert($row);
        $this->artisan('radius:sync')->assertSuccessful();
        $session = NetworkSession::sole();
        $this->assertSame([$service->id, '10.10.0.7', 'AA:BB:CC:00:11:22', '09:58:10'], [$session->customer_service_id, $session->ip, $session->mac, $session->started_at->format('H:i:s')]);
        $this->assertTrue($service->refresh()->is_online);

        DB::table('radacct')->update(['acctstoptime' => '2026-12-10 09:59:40', 'acctinputoctets' => 100, 'acctoutputoctets' => 900]);
        // এক মিনিটের মধ্যে ঢুকে বেরিয়ে যাওয়াও ধরা পড়ে; অচেনা রাউটারের সারি নয়
        DB::table('radacct')->insert([['acctuniqueid' => 'u2', 'acctstarttime' => '2026-12-10 09:59:50', 'acctstoptime' => '2026-12-10 09:59:55', 'framedipaddress' => '10.10.0.8'] + $row,
            ['acctuniqueid' => 'u3', 'nasipaddress' => '9.9.9.9', 'acctstoptime' => null] + $row]);
        $this->artisan('radius:sync')->assertSuccessful();
        $this->artisan('radius:sync')->assertSuccessful();
        $this->assertSame(['09:59:40', '09:59:55'], NetworkSession::orderBy('id')->get()->map(fn ($s) => $s->ended_at?->format('H:i:s'))->all());
        $this->assertEquals([100, 900], [$session->refresh()->bytes_up, $session->bytes_down]);
        $this->assertFalse($service->refresh()->is_online);

        DB::table('radpostauth')->insert(['username' => 'karim', 'reply' => 'Access-Reject', 'authdate' => now()]);
        $this->assertNotNull($this->getJson(self::API."/services/{$service->id}/network")->assertOk()->json('data.rejected_at'));

        $this->alive = false;
        $this->artisan('radius:sync')->assertSuccessful();
        $this->assertTrue(Alert::where('type', 'radius_down')->whereNull('resolved_at')->exists());
        $router->update(['auth' => 'local']);
        $this->artisan('radius:sync')->assertSuccessful();
        $this->assertFalse(Alert::where('type', 'radius_down')->whereNull('resolved_at')->exists());
    }

    public function test_status_packet_matches_rfc5997(): void
    {
        // RFC 5997 §6.1 এর উদাহরণ
        $packet = RadiusServer::statusPacket('xyzzy5461', 0xDA, hex2bin('8a54f4686fb394c52866e302185d0623'));
        $this->assertSame('0cda00268a54f4686fb394c52866e302185d062350125a665e2e1e8411f3e243822097c84fa3', bin2hex($packet));
        $this->assertSame('8846F7EAEE8FB117AD06BDD830B7586C', RadiusStore::nt('password'));
    }

    public function test_static_ip_is_bound_to_mac_and_online_needs_traffic(): void
    {
        $router = $this->router('local');
        $service = $this->service(['username' => null, 'ip_address' => '172.16.1.10', 'mac_address' => 'aa-bb-cc-dd-ee-ff'], $this->package('Static', 'static'));
        $this->assertNull($this->fake->find(self::HOST, '/ip/arp', 'address', '172.16.1.10'), 'সেটিংস বন্ধ');

        $settings = $this->getJson(self::API.'/network/settings')->json('data');
        $this->putJson(self::API.'/network/settings', ['arp_lock' => true] + $settings)->assertOk();
        $this->assertStringContainsString('LAN interface', $service->refresh()->sync_error);
        $this->fake->put(self::HOST, '/ip/arp', ['address' => '172.16.1.10', 'mac-address' => '00:00:00:00:00:01', 'interface' => 'bridge1', 'dynamic' => 'true', 'complete' => 'true']);
        $this->postJson(self::API."/services/{$service->id}/resync")->assertOk();
        $rows = $this->fake->data[self::HOST]['/ip/arp'];
        $this->assertCount(1, $rows);
        $this->assertSame(['AA:BB:CC:DD:EE:FF', 'bridge1', "sisp:{$service->id}"], [$rows[0]['mac-address'], $rows[0]['interface'], $rows[0]['comment']]);

        // বাঁধা সারি সবসময় complete, তাই ডাটা চললে তবেই অনলাইন
        $this->fake->data[self::HOST]['/ip/arp'][0]['complete'] = 'true';
        $this->fake->data[self::HOST]['/queue/simple'][0]['bytes'] = '0/0';
        app(RouterPoller::class)->poll($router->refresh());
        $this->assertFalse($service->refresh()->is_online);
        $this->fake->data[self::HOST]['/queue/simple'][0]['bytes'] = '500/700';
        app(RouterPoller::class)->poll($router->refresh());
        $this->assertTrue($service->refresh()->is_online);
        $this->travel(6)->minutes();
        app(RouterPoller::class)->poll($router->refresh());
        $this->assertFalse($service->refresh()->is_online);

        $this->putJson(self::API.'/network/settings', ['arp_lock' => false] + $settings)->assertOk();
        $this->assertSame([], $this->fake->data[self::HOST]['/ip/arp']);
    }
}
