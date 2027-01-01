<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\JournalEntry;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Http\Controllers\RouterController;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\IpAssignment;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\HotspotPages;
use App\Modules\Network\Services\LiveSpeed;
use App\Modules\Network\Services\RouterOs\ApiClient;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Services\RouterOs\RouterUnreachable;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Network\Services\RouterScripts;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Package\Models\Package;
use App\Modules\Payment\Services\GatewaySettings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Support\FakeRouter;
use Tests\TestCase;

/** ধাপ ৮: MikroTik — রাউটারে লেখা (PPPoE, Hotspot, DHCP, Static), অনলাইন ও ব্যবহার, audit, ভাউচার, API প্রোটোকল */
class NetworkTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const HOST = '10.0.0.1';

    private FakeRouter $fake;

    private Branch $branch;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->fake = new FakeRouter;
        $this->app->instance(RouterConnector::class, $this->fake);
        foreach ([self::HOST, '10.0.0.2'] as $host) {
            $this->fake->put($host, '/ppp/profile', ['name' => 'default', 'local-address' => '10.10.0.1', 'remote-address' => 'pool1', 'dns-server' => '']);
            $this->fake->put($host, '/system/resource', ['version' => '7.16', 'board-name' => 'CCR', 'cpu-load' => '7', 'free-memory' => '50', 'total-memory' => '200', 'uptime' => '1d2h']);
            $this->fake->put($host, '/system/identity', ['name' => 'CORE']);
        }
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->package = $this->package('Home 20', 'pppoe');
        $this->login('admin');
    }

    private function package(string $name, string $type, array $extra = []): Package
    {
        return Package::create($extra + ['name' => $name, 'connection_type' => $type, 'download_kbps' => 20000, 'upload_kbps' => 10000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
    }

    private function login(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function router(string $mode = 'control', string $host = self::HOST, array $extra = []): Router
    {
        return Router::create($extra + ['name' => "R {$host}", 'host' => $host, 'username' => 'api', 'password' => 'secret', 'mode' => $mode])->refresh();
    }

    private function service(array $fields = [], ?Package $package = null, string $mobile = '01711000001'): CustomerService
    {
        $id = $this->postJson(self::API.'/customers', ['name' => 'করিম', 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');
        $service = $this->postJson(self::API."/customers/{$id}/services", $fields + ['package_id' => ($package ?? $this->package)->id, 'username' => 'karim', 'password' => 'pw1',
            'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated()->json('data.id');

        return CustomerService::findOrFail($service);
    }

    private function secret(string $name = 'karim', string $host = self::HOST): ?array
    {
        return $this->fake->find($host, '/ppp/secret', 'name', $name);
    }

    private function active(string $name, string $session = '81', array $extra = []): void
    {
        $this->fake->put(self::HOST, '/ppp/active', $extra + ['name' => $name, 'address' => '10.10.0.5', 'caller-id' => 'AA:BB:CC:00:11:22', 'uptime' => '1h', 'session-id' => $session]);
    }

    private function poll(Router $router): bool
    {
        return app(RouterPoller::class)->poll($router->refresh());
    }

    // ── রাউটারে লেখা ─────────────────────────────────────

    public function test_pppoe_user_is_created_with_profile_and_follows_billing_status(): void
    {
        $router = $this->router();
        $service = $this->service()->refresh();
        $this->assertSame($router->id, $service->router_id, 'একটাই রাউটার থাকলে সেটাই বসে');
        $this->assertSame('synced', $service->sync_status);
        $code = $service->customer->code;
        $this->assertArrayIsEqualToArrayOnlyConsideringListOfKeys(['name' => 'karim', 'password' => 'pw1', 'service' => 'pppoe', 'profile' => "sisp-{$this->package->id}", 'disabled' => 'false',
            'comment' => "sisp:{$service->id} {$code}"], $this->secret(), ['name', 'password', 'service', 'profile', 'disabled', 'comment']);
        $profile = $this->fake->find(self::HOST, '/ppp/profile', 'name', "sisp-{$this->package->id}");
        $this->assertSame('10000k/20000k', $profile['rate-limit']); // আপলোড/ডাউনলোড
        $this->assertSame(['10.10.0.1', 'pool1'], [$profile['local-address'], $profile['remote-address']]);
        $this->assertArrayNotHasKey('dns-server', $profile);

        // বিল না দেওয়ায় বন্ধ → secret বন্ধ আর চলতি লাইন কাটা; বিল দিলে আবার চালু
        $this->active('karim');
        $this->travel(40)->days();
        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame('suspended', $service->refresh()->status);
        $this->assertSame('true', $this->secret()['disabled']);
        $this->assertSame([], $this->fake->data[self::HOST]['/ppp/active']);
        $customer = $service->customer;
        app(BillingService::class)->pay($customer, (float) $customer->refresh()->balance, 'cash', null, now());
        $this->assertSame('active', $service->refresh()->status);
        $this->assertSame('false', $this->secret()['disabled']);

        // একই অবস্থায় আবার পাঠালে কিছু লেখা হয় না
        $this->fake->writes = [];
        $this->postJson(self::API."/services/{$service->id}/resync")->assertOk();
        $this->assertSame([], $this->fake->writes);
        $this->assertSame('synced', $service->refresh()->sync_status);
    }

    public function test_rename_package_change_and_delete_reach_the_router(): void
    {
        $this->router();
        $service = $this->service();
        $fast = $this->package('Home 50', 'pppoe', ['download_kbps' => 50000, 'mikrotik_profile' => '50M']);
        $body = ['package_id' => $fast->id, 'username' => 'karim2'];
        $this->putJson(self::API."/services/{$service->id}", $body)->assertOk();
        $this->assertSame('failed', $service->refresh()->sync_status);
        $this->assertStringContainsString('"50M" প্রোফাইল নেই', $service->sync_error);

        $this->fake->put(self::HOST, '/ppp/profile', ['name' => '50M']);
        $this->postJson(self::API."/network/routers/{$service->router_id}/retry")->assertOk()->assertJsonPath('data.queued', 1);
        $this->assertSame('synced', $service->refresh()->sync_status);
        $this->assertSame('50M', $this->secret('karim2')['profile']);
        $this->assertNull($this->secret('karim'), 'পুরোনো নাম থেকে গেছে');

        // প্যাকেজের গতি বদলালে প্রোফাইল বদলায়
        $this->putJson(self::API."/services/{$service->id}", ['package_id' => $this->package->id, 'username' => 'karim2'])->assertOk();
        $this->package->update(['download_kbps' => 30000]);
        $this->assertSame('10000k/30000k', $this->fake->find(self::HOST, '/ppp/profile', 'name', "sisp-{$this->package->id}")['rate-limit']);

        $service->invoices()->update(['status' => 'paid']);
        $this->deleteJson(self::API."/services/{$service->id}")->assertOk();
        $this->assertSame([], $this->fake->data[self::HOST]['/ppp/secret']);
        $this->assertNull(DB::table('customer_services')->find($service->id)->sync_status);
    }

    public function test_moving_to_another_router_removes_from_the_old_one(): void
    {
        $first = $this->router();
        $second = $this->router('control', '10.0.0.2');
        $service = $this->service(['router_id' => $first->id]);
        $this->assertNotNull($this->secret());
        $this->fake->down = [self::HOST];
        $this->putJson(self::API."/services/{$service->id}", ['package_id' => $this->package->id, 'username' => 'karim', 'router_id' => $second->id])->assertOk();
        $this->assertSame('failed', $service->refresh()->sync_status);
        $this->assertNotNull($this->secret('karim', '10.0.0.2'));
        $this->fake->down = [];
        $this->postJson(self::API."/services/{$service->id}/resync")->assertOk();
        $this->assertNull($this->secret());
        $this->assertSame($second->id, $service->refresh()->router_state['router_id']);
    }

    public function test_monitor_mode_never_writes(): void
    {
        $router = $this->router('monitor');
        $service = $this->service();
        $this->active('karim');
        $this->poll($router);
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->assertSame('skipped', $service->refresh()->sync_status);
        $this->postJson(self::API."/services/{$service->id}/kick")->assertStatus(409);
        $this->postJson(self::API."/services/{$service->id}/resync")->assertStatus(409);
        $this->postJson(self::API."/network/routers/{$router->id}/audit", ['action' => 'push', 'service_ids' => [$service->id]])->assertStatus(409);
        $this->assertSame([], $this->fake->writes);

        // নিয়ন্ত্রণ চালু: sync_all ছাড়া কিছু পাঠায় না, দিলে সব পাঠায়
        $this->putJson(self::API."/network/routers/{$router->id}/mode", ['mode' => 'control'])->assertOk()->assertJsonPath('data.queued', 0);
        $this->assertSame([], $this->fake->writes);
        $this->putJson(self::API."/network/routers/{$router->id}/mode", ['mode' => 'control', 'sync_all' => true])->assertOk()->assertJsonPath('data.queued', 1);
        $this->assertSame('true', $this->secret()['disabled']);
    }

    public function test_router_down_keeps_change_pending_until_it_returns(): void
    {
        $router = $this->router();
        $service = $this->service();
        $this->fake->down = [self::HOST];
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->assertSame('pending', $service->refresh()->sync_status);
        $this->assertSame('false', $this->secret()['disabled']);

        $this->assertFalse($this->poll($router));
        $this->assertSame(0, Alert::where('type', 'router_offline')->count(), 'একবারে অ্যালার্ট নয়');
        $this->poll($router);
        $this->assertSame('offline', $router->refresh()->status);
        $this->assertSame(1, Alert::active()->where('type', 'router_offline')->count());

        $this->fake->down = [];
        $this->assertTrue($this->poll($router));
        $this->assertSame('online', $router->refresh()->status);
        $this->assertSame(0, Alert::active()->count());
        $this->assertSame('synced', $service->refresh()->sync_status);
        $this->assertSame('true', $this->secret()['disabled']);
    }

    public function test_redirect_mode_keeps_line_but_marks_unpaid(): void
    {
        $this->router();
        $service = $this->service();
        $this->putJson(self::API.'/network/settings', ['poll_minutes' => 2, 'usage_minutes' => 5, 'suspend_mode' => 'redirect', 'mac_lock' => false, 'voucher_online' => false, 'default_router_id' => null])->assertOk();
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->assertSame(['sisp-unpaid', 'false'], [$this->secret()['profile'], $this->secret()['disabled']]);
        $this->assertSame('sisp-unpaid', $this->fake->find(self::HOST, '/ppp/profile', 'name', 'sisp-unpaid')['address-list']);
        // কাস্টমার ছেড়ে গেলে পুরো বন্ধ
        $this->putJson(self::API."/customers/{$service->customer_id}/status", ['status' => 'left'])->assertOk();
        $this->assertSame('true', $this->secret()['disabled']);
    }

    public function test_hotspot_dhcp_and_static_connections(): void
    {
        $router = $this->router();
        $hot = $this->service(['username' => 'hot1'], $this->package('Hot', 'hotspot'));
        $this->assertSame('pw1', $this->fake->find(self::HOST, '/ip/hotspot/user', 'name', 'hot1')['password']);

        $dhcp = $this->service(['username' => null, 'mac_address' => 'aa-bb-cc-dd-ee-ff'], $this->package('Dhcp', 'dhcp'), '01711000002');
        $this->assertSame('failed', $dhcp->refresh()->sync_status);
        $this->fake->put(self::HOST, '/ip/dhcp-server/lease', ['mac-address' => 'AA:BB:CC:DD:EE:FF', 'address' => '192.168.5.9', 'dynamic' => 'true', 'status' => 'bound']);
        $this->postJson(self::API."/services/{$dhcp->id}/resync")->assertOk();
        $lease = $this->fake->find(self::HOST, '/ip/dhcp-server/lease', 'mac-address', 'AA:BB:CC:DD:EE:FF');
        $this->assertSame(['192.168.5.9', 'false', '10000k/20000k'], [$lease['address'], $lease['dynamic'], $lease['rate-limit']]);

        $static = $this->service(['username' => null, 'ip_address' => '172.16.1.10'], $this->package('Static', 'static'), '01711000003');
        $queue = $this->fake->find(self::HOST, '/queue/simple', 'name', "sisp-{$static->id}");
        $this->assertSame(['172.16.1.10/32', '10000000/20000000'], [$queue['target'], $queue['max-limit']]);

        foreach ([$dhcp, $static, $hot] as $s) {
            $this->putJson(self::API."/services/{$s->id}/status", ['status' => 'suspended'])->assertOk();
        }
        $this->assertSame('true', $this->fake->find(self::HOST, '/ip/dhcp-server/lease', 'address', '192.168.5.9')['block-access']);
        $this->assertSame('true', $this->fake->find(self::HOST, '/ip/hotspot/user', 'name', 'hot1')['disabled']);
        $this->assertSame('sisp-blocked', $this->fake->find(self::HOST, '/ip/firewall/address-list', 'address', '172.16.1.10')['list']);
        $this->putJson(self::API."/services/{$static->id}/status", ['status' => 'active'])->assertOk();
        $this->assertNull($this->fake->find(self::HOST, '/ip/firewall/address-list', 'address', '172.16.1.10'));

        // অনলাইন: lease, ARP; প্রথমবার queue এর পুরোনো কাউন্টার ব্যবহারে যোগ হয় না
        $this->fake->put(self::HOST, '/ip/arp', ['address' => '172.16.1.10', 'mac-address' => 'AA:00:00:00:00:01', 'complete' => 'true']);
        $this->fake->put(self::HOST, '/ip/arp', ['address' => '172.16.1.99', 'mac-address' => 'AA:00:00:00:00:02', 'complete' => 'true']);
        $this->fake->data[self::HOST]['/queue/simple'][0]['bytes'] = '5000/9000';
        $this->poll($router);
        $this->assertSame(2, NetworkSession::whereNull('ended_at')->count(), 'অচেনা ARP রাখা হয় না');
        $this->assertTrue($static->refresh()->is_online);
        $this->assertSame(0, DB::table('service_usage_daily')->count());
        $this->travel(6)->minutes();
        $this->fake->data[self::HOST]['/queue/simple'][0]['bytes'] = '6000/19000';
        $this->poll($router);
        $this->assertEquals([1000, 10000], [DB::table('service_usage_daily')->value('bytes_up'), DB::table('service_usage_daily')->value('bytes_down')]);
        $this->getJson(self::API."/services/{$static->id}/live")->assertOk()->assertJsonPath('data.online', true);
    }

    // ── অনলাইন ও ব্যবহার ───────────────────────────────────

    public function test_sessions_usage_and_auto_link(): void
    {
        $service = $this->service();
        $router = $this->router('monitor');
        $this->assertNull($service->refresh()->router_id);
        $this->active('karim');
        $this->active('unknown', '82', ['address' => '10.10.0.6']);
        $this->fake->put(self::HOST, '/interface', ['name' => '<pppoe-karim>', 'type' => 'pppoe-in', 'rx-byte' => '1000', 'tx-byte' => '5000']);
        $this->assertTrue($this->poll($router));

        $service->refresh();
        $this->assertTrue($service->is_online);
        $this->assertSame([$router->id, '10.10.0.5', 'AA:BB:CC:00:11:22'], [$service->router_id, $service->last_ip, $service->last_mac]);
        $session = NetworkSession::where('name', 'karim')->sole();
        $this->assertSame('2026-12-10 09:00:00', $session->started_at->toDateTimeString());
        $this->assertSame(2, $router->refresh()->online_count);
        $this->getJson(self::API.'/network/summary')->assertOk()->assertJson(['data' => ['online' => 1, 'offline' => 0, 'unknown' => 1, 'no_router' => 0]]);

        // ২ মিনিট পর: কাউন্টার পড়া হয় না; ৫ মিনিট পর পার্থক্য যোগ
        $this->fake->data[self::HOST]['/interface'][0]['tx-byte'] = '8000';
        $this->travel(2)->minutes();
        $this->poll($router);
        $this->assertSame(5000, $session->refresh()->bytes_down);
        $this->travel(4)->minutes();
        $this->poll($router);
        $this->assertSame([1000, 8000], [$session->refresh()->bytes_up, $session->bytes_down]);

        // নতুন লগিন = নতুন সেশন, কাউন্টার শূন্য থেকে
        $this->fake->data[self::HOST]['/ppp/active'] = [];
        $this->active('karim', '90', ['uptime' => '10s']);
        $this->fake->data[self::HOST]['/interface'][0] = ['name' => '<pppoe-karim>', 'type' => 'pppoe-in', 'rx-byte' => '10', 'tx-byte' => '20', '.id' => '*x'];
        $this->travel(6)->minutes();
        $this->poll($router);
        $this->assertNotNull($session->refresh()->ended_at);
        $this->assertTrue($service->refresh()->is_online);
        $usage = DB::table('service_usage_daily')->sole();
        $this->assertEquals([1010, 8020], [$usage->bytes_up, $usage->bytes_down]);

        $this->fake->data[self::HOST]['/ppp/active'] = [];
        $this->travel(2)->minutes();
        $this->poll($router);
        $this->assertFalse($service->refresh()->is_online);
        $this->assertSame(0, NetworkSession::whereNull('ended_at')->count());

        $this->getJson(self::API.'/network/sessions?filter[state]=history&filter[search]=karim')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.customer.name', 'করিম');
        $this->getJson(self::API.'/network/usage')->assertOk()->assertJsonPath('data.0.total', 9030);
        $this->getJson(self::API."/services/{$service->id}/network")->assertOk()->assertJsonPath('data.usage.29.down', 8020)->assertJsonPath('data.router.id', $router->id);
        $this->getJson(self::API.'/customers?filter[online]=0')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.services.0.is_online', false);
        $this->getJson(self::API.'/customers?filter[online]=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.network.offline', 1)->assertJsonPath('data.areas.items.0.linked', 1)->assertJsonPath('data.areas.items.0.online', 0);
        $this->assertSame([], $this->fake->writes);
    }

    public function test_poll_command_respects_interval(): void
    {
        $router = $this->router('monitor');
        $this->artisan('network:poll')->assertSuccessful();
        $this->assertSame('online', $router->refresh()->status);
        $this->assertSame([75, 7, 'CCR'], [RouterController::row($router)['memory_percent'], $router->cpu_load, $router->model]);
        $first = $router->last_checked_at;
        $this->travel(1)->minutes();
        $this->artisan('network:poll')->assertSuccessful();
        $this->assertEquals($first, $router->refresh()->last_checked_at);
        $this->travel(1)->minutes();
        $this->artisan('network:poll')->assertSuccessful();
        $this->assertTrue($router->refresh()->last_checked_at->gt($first));
    }

    public function test_live_kick_and_ip_history(): void
    {
        $this->router();
        $service = $this->service(['ip_address' => '10.10.0.77']);
        $this->getJson(self::API."/services/{$service->id}/live")->assertOk()->assertJsonPath('data.online', false);
        $this->active('karim');
        $this->getJson(self::API."/services/{$service->id}/live")->assertOk()->assertJson(['data' => ['online' => true, 'up' => 1500000, 'down' => 9000000]]);
        $this->postJson(self::API."/services/{$service->id}/kick")->assertOk();
        $this->assertSame([], $this->fake->data[self::HOST]['/ppp/active']);
        $this->assertSame(1, AuditLog::where('action', 'session_kicked')->count());

        $this->assertSame('10.10.0.77', $this->secret()['remote-address']);
        $this->travel(1)->days();
        $this->putJson(self::API."/services/{$service->id}", ['package_id' => $this->package->id, 'username' => 'karim', 'ip_address' => null])->assertOk();
        $this->assertArrayNotHasKey('remote-address', $this->secret());
        $history = IpAssignment::sole();
        $this->assertSame(['10.10.0.77', '2026-12-10', '2026-12-11'], [$history->ip_address, $history->assigned_from->toDateString(), $history->assigned_to->toDateString()]);
    }

    /** LiveSpeed সার্ভিস: বট থেকেও ডাকা যায়, কখনো ব্যতিক্রম ছোঁড়ে না */
    public function test_live_speed_service_never_throws(): void
    {
        $router = $this->router();
        $service = $this->service(['ip_address' => '10.10.0.77']);
        $speed = $this->app->make(LiveSpeed::class);

        $this->assertNull($speed->for($service), 'অফলাইন লাইনে গতি নেই');
        $this->active('karim');
        $this->assertSame(['up' => 1500000, 'down' => 9000000], $speed->for($service));

        // রাউটারে পৌঁছানো গেল না
        $this->fake->down[] = self::HOST;
        $this->assertNull($speed->for($service));
        $this->fake->down = [];

        // রাউটার বাছা নেই
        $router->update(['is_active' => false]);
        $this->assertNull($speed->for($service->refresh()));
    }

    public function test_taking_over_existing_users_does_not_cut_lines_or_erase_manual_ips(): void
    {
        $router = $this->router('monitor');
        $service = $this->service();
        $this->fake->put(self::HOST, '/ppp/secret', ['name' => 'karim', 'password' => 'pw1', 'service' => 'any', 'profile' => '10M-old', 'disabled' => 'false', 'remote-address' => '10.10.5.5', 'caller-id' => 'AA:BB:CC:00:11:22']);
        $this->active('karim');
        $this->putJson(self::API."/network/routers/{$router->id}/mode", ['mode' => 'control', 'sync_all' => true])->assertOk();

        $secret = $this->secret();
        $this->assertSame(["sisp-{$this->package->id}", '10.10.5.5', 'AA:BB:CC:00:11:22'], [$secret['profile'], $secret['remote-address'], $secret['caller-id']]);
        $this->assertCount(1, $this->fake->data[self::HOST]['/ppp/active'], 'চলতি লাইন কাটে না');

        // এরপর থেকে প্যাকেজ বদলালে নতুন গতির জন্য একবার আবার কানেক্ট হয়; আমাদের বসানো IP তুলে নিলে মোছে
        $service->refresh()->update(['ip_address' => '10.10.6.6']);
        $this->assertSame('10.10.6.6', $this->secret()['remote-address']);
        $service->refresh()->update(['ip_address' => null]);
        $this->assertArrayNotHasKey('remote-address', $this->secret());
        $this->active('karim');
        $service->refresh()->update(['package_id' => $this->package('Fast', 'pppoe', ['download_kbps' => 50000])->id]);
        $this->assertSame([], $this->fake->data[self::HOST]['/ppp/active']);
    }

    // ── audit ────────────────────────────────────────────

    public function test_audit_finds_differences_and_exports_unknown_users(): void
    {
        $router = $this->router('monitor');
        $second = $this->router('monitor', '10.0.0.2');
        $profile = "sisp-{$this->package->id}";
        $names = ['ok' => 1, 'late' => 2, 'missing' => 3, 'stopped' => 4, 'free' => 5, 'other' => 6];
        $services = [];
        foreach ($names as $name => $i) {
            $services[$name] = $this->service(['username' => $name, 'router_id' => match ($name) {
                'free' => null, 'other' => $second->id, default => $router->id
            }], null, '0171100000'.$i);
        }
        $this->putJson(self::API."/services/{$services['late']->id}/status", ['status' => 'suspended'])->assertOk();
        foreach (['ok' => 'false', 'late' => 'false', 'stopped' => 'true', 'free' => 'false', 'other' => 'false'] as $name => $disabled) {
            $this->fake->put(self::HOST, '/ppp/secret', ['name' => strtoupper($name), 'password' => 'pw1', 'profile' => $profile, 'disabled' => $disabled, 'service' => 'pppoe']);
        }
        $this->fake->put(self::HOST, '/ppp/secret', ['name' => 'ghost', 'password' => 'gpw', 'profile' => '10M', 'disabled' => 'false', 'service' => 'any', 'comment' => 'Rahim 01812345678']);
        $this->fake->put(self::HOST, '/ppp/secret', ['name' => 'vpn', 'password' => 'x', 'profile' => 'default', 'disabled' => 'false', 'service' => 'l2tp']);

        $audit = $this->getJson(self::API."/network/routers/{$router->id}/audit")->assertOk()->json('data');
        $this->assertSame(['late' => 'running', 'ghost' => 'router_only', 'missing' => 'software_only', 'stopped' => 'stopped', 'free' => 'unlinked'], array_column($audit['rows'], 'kind', 'name'));
        $this->assertStringNotContainsString('gpw', json_encode($audit));

        $this->postJson(self::API."/network/routers/{$router->id}/audit", ['action' => 'link', 'service_ids' => [$services['free']->id, $services['other']->id]])->assertOk()->assertJsonPath('data.count', 1);
        $this->assertSame($router->id, $services['free']->refresh()->router_id);
        $this->assertSame([], $this->fake->writes);

        $router->update(['mode' => 'control']);
        $this->postJson(self::API."/network/routers/{$router->id}/audit", ['action' => 'push', 'service_ids' => [$services['late']->id]])->assertOk();
        $this->assertSame('true', $this->secret('late')['disabled']);
        $this->assertNull($this->secret('LATE'), 'বড় হাতের পুরোনো নাম থেকে গেলে লাইন চালুই থাকত');

        $file = $this->get(self::API."/network/routers/{$router->id}/audit/export")->assertOk()->baseResponse->getFile()->getPathname();
        $reader = new XlsxReader;
        $reader->open($file);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertCount(2, $rows);
        $data = array_combine($rows[0], array_pad($rows[1], count($rows[0]), ''));
        $this->assertSame(['ghost', 'gpw', '01812345678', '10M'], [$data['username'], $data['password'], $data['mobile'], $data['package']]);
    }

    // ── ভাউচার ───────────────────────────────────────────

    public function test_voucher_batch_sale_activation_and_expiry(): void
    {
        $router = $this->router();
        $hour = $this->package('WiFi 3 ঘণ্টা', 'hotspot', ['validity' => 3, 'validity_unit' => 'hour', 'price' => 20, 'data_limit_mb' => 500]);
        $this->postJson(self::API.'/network/voucher-batches', ['package_id' => $this->package->id, 'router_id' => $router->id, 'quantity' => 5])->assertStatus(422);
        $batch = $this->postJson(self::API.'/network/voucher-batches', ['package_id' => $hour->id, 'router_id' => $router->id, 'quantity' => 10, 'prefix' => 'dk'])->assertCreated()->json('data.id');
        $this->assertCount(10, $this->fake->data[self::HOST]['/ip/hotspot/user']);
        $codes = $this->getJson(self::API."/network/voucher-batches/{$batch}/print")->assertOk()->json('data.codes');
        $this->assertCount(10, array_unique($codes));
        $this->assertMatchesRegularExpression('/^DK[2-9A-Z]{8}$/', $codes[0]);
        $user = $this->fake->find(self::HOST, '/ip/hotspot/user', 'name', $codes[0]);
        $this->assertSame([$codes[0], '3h', '524288000'], [$user['password'], $user['limit-uptime'], $user['limit-bytes-total']]);

        $this->postJson(self::API.'/network/voucher-sales', ['batch_id' => $batch, 'quantity' => 11, 'method' => 'cash'])->assertStatus(422);
        $this->postJson(self::API.'/network/voucher-sales', ['batch_id' => $batch, 'quantity' => 4, 'method' => 'cash', 'amount' => 70, 'buyer_name' => 'দোকান'])->assertCreated();
        $this->assertSame(4, HotspotVoucher::where('status', 'sold')->count());
        $entry = JournalEntry::with('lines.account')->where('source', 'like', 'hv:%')->sole();
        $this->assertEquals(70, $entry->lines->firstWhere('account.system_key', 'internet_income')->credit);

        $this->fake->put(self::HOST, '/ip/hotspot/active', ['user' => $codes[0], 'address' => '10.5.50.2', 'mac-address' => 'AA:BB:CC:DD:EE:01', 'uptime' => '5m', 'bytes-in' => '1', 'bytes-out' => '2']);
        $this->poll($router);
        $voucher = HotspotVoucher::where('code', $codes[0])->sole();
        $this->assertSame(['active', '2026-12-10 12:55:00'], [$voucher->status, $voucher->expires_at->toDateTimeString()]);
        $this->travel(3)->hours();
        $this->poll($router);
        $this->assertSame('expired', $voucher->refresh()->status);
        $this->assertNull($this->fake->find(self::HOST, '/ip/hotspot/user', 'name', $codes[0]));
        $this->assertSame([], $this->fake->data[self::HOST]['/ip/hotspot/active']);

        $other = HotspotVoucher::where('status', 'unused')->first();
        $this->postJson(self::API."/network/vouchers/{$other->id}/disable")->assertOk();
        $this->assertNull($this->fake->find(self::HOST, '/ip/hotspot/user', 'name', $other->code));
        $this->getJson(self::API.'/network/voucher-batches')->assertOk()->assertJsonPath('data.0.counts', ['unused' => 5, 'sold' => 3, 'active' => 0, 'expired' => 1, 'disabled' => 1]);
        $this->getJson(self::API.'/network/voucher-sales')->assertOk()->assertJsonPath('data.0.amount', 70);
    }

    public function test_voucher_bought_online(): void
    {
        config(['services.payment.test_gateway' => true]);
        $router = $this->router();
        $hour = $this->package('WiFi ১ দিন', 'hotspot', ['validity' => 1, 'validity_unit' => 'day', 'price' => 15, 'is_public' => true]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/hotspot')->assertOk()->assertJsonPath('data.enabled', false);
        $body = ['package_id' => $hour->id, 'name' => 'রহিম', 'mobile' => '+8801711-222333', 'gateway' => 'test', 'login' => 'http://10.5.50.1:80/login'];
        $this->postJson('/api/v1/public/hotspot/buy', $body)->assertStatus(409);
        Setting::put('network', 'voucher_online', true);
        Setting::put('network', 'voucher_router_id', $router->id);
        $this->getJson('/api/v1/public/hotspot')->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.packages.0.price', 15);

        $ref = $this->postJson('/api/v1/public/hotspot/buy', $body)->assertOk()->json('data.ref');
        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertOk()->assertJsonPath('data.voucher', null);
        $this->get("/api/v1/pay/test/{$ref}")->assertOk()->assertSee('WiFi ভাউচার');
        $this->get("/api/v1/pay/callback/test/{$ref}?status=success")->assertRedirect();
        $this->get("/api/v1/pay/callback/test/{$ref}?status=success")->assertRedirect(); // দুবার এলেও এক কোড
        $voucher = HotspotVoucher::sole();
        $this->assertSame('sold', $voucher->status);
        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertOk()->assertJson(['data' => ['status' => 'success', 'purpose' => 'hotspot', 'voucher' => ['code' => $voucher->code, 'ready' => true, 'login' => 'http://10.5.50.1:80/login']]]);
        $this->assertNotNull($this->fake->find(self::HOST, '/ip/hotspot/user', 'name', $voucher->code));

        // সাথে সাথে কাস্টমার আইডি ও পোর্টাল: পেজে ও SMS এ আইডি, পাসওয়ার্ড (মোবাইল), কোড
        $customer = Customer::sole();
        $this->assertSame(['hotspot', 'রহিম', '01711222333', $router->branch_id], [$customer->status, $customer->name, $customer->mobile, $customer->branch_id]);
        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertJsonPath('data.account', ['new' => true, 'code' => $customer->code, 'password' => '01711222333', 'sms' => false]);
        $this->assertStringContainsString("আইডি {$customer->code}, পাসওয়ার্ড 01711222333", NotificationLog::sole()->body);
        $this->assertStringContainsString($voucher->code, NotificationLog::where('to', '8801711222333')->orWhere('to', '01711222333')->sole()->body);
        $this->assertSame(1, JournalEntry::where('source', 'like', 'hv:%')->count());

        // বাইরের ঠিকানায় কোড পাঠানো যায় না; টেমপ্লেট বন্ধ রাখলে SMS যায় না
        SmsTemplate::where('key', 'hotspot_code')->update(['is_active' => false]);
        foreach (['http://evil.example/login', 'http://8.8.8.8/login', 'http://10.5.50.1@evil.example/login', 'javascript:alert(1)', 'http://10.5.50.1/other', null] as $bad) {
            $ref = $this->postJson('/api/v1/public/hotspot/buy', ['login' => $bad] + $body)->assertOk()->json('data.ref');
            $this->get("/api/v1/pay/callback/test/{$ref}?status=success")->assertRedirect();
            // আগের আইডিতেই যোগ হয়, আর সেই আইডি পেজে দেখায় না
            $this->getJson("/api/v1/public/pay/status/{$ref}")->assertOk()->assertJsonPath('data.voucher.login', null)->assertJsonPath('data.account', ['new' => false, 'code' => null, 'password' => null, 'sms' => false]);
        }
        $this->assertSame(1, NotificationLog::count());
        $this->assertSame(1, Customer::count());
        $this->postJson('/api/v1/public/hotspot/buy', ['name' => ''] + $body)->assertUnprocessable()->assertJsonValidationErrors('name');

        // পোর্টালে নিজের কোড; Studio তে আলাদা ধরন, মাসিক গোনায় নেই
        $this->actingAs($customer, 'customer');
        $this->getJson('/api/v1/customer/home')->assertOk()->assertJsonPath('data.customer.status', 'hotspot')->assertJsonPath('data.wifi_codes', 7);
        $this->getJson('/api/v1/customer/vouchers')->assertOk()->assertJsonPath('meta.total', 7)->assertJsonPath('data.6.code', $voucher->code);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/customer/vouchers')->assertUnauthorized();
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
        $this->getJson(self::API.'/customers')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/customers?filter[status]=hotspot')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/customers?filter[search]=01711222333')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API."/customers/{$customer->id}/vouchers")->assertOk()->assertJsonPath('meta.total', 7);
        $this->getJson(self::API.'/network/voucher-sales')->assertOk()->assertJsonPath('data.0.customer.code', $customer->code);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.customers.new_this_month', 0);

        // নিজে পাসওয়ার্ড বসালে মোবাইল নম্বর আর পাঠানো হয় না; মাসিক লাইন নিলে সাধারণ কাস্টমার
        $customer->forceFill(['portal_password' => 'secret-pass-1'])->save();
        SmsTemplate::where('key', 'hotspot_code')->update(['is_active' => true]);
        $ref = $this->postJson('/api/v1/public/hotspot/buy', $body)->assertOk()->json('data.ref');
        $this->get("/api/v1/pay/callback/test/{$ref}?status=success")->assertRedirect();
        $this->assertStringContainsString('আপনার দেওয়া পাসওয়ার্ড', NotificationLog::latest('id')->first()->body);
        app(BillingService::class)->syncCustomerStatus($customer->refresh());
        $this->assertSame('pending', $customer->refresh()->status);

        // লগিন পেজ থেকে ফেরার ঠিকানা যায়, আর চালু গেটওয়ের পেজ লগিনের আগেই খোলে
        $page = HotspotPages::files($router, 'http://localhost')['login.html'];
        $this->assertStringContainsString("/hotspot?router={$router->id}&amp;login=http://$(server-address)/login", $page);
        $this->assertStringContainsString('location.hash', $page);
        $this->assertStringNotContainsString('sisp: payment', json_encode(RouterScripts::all($router, 'http://localhost')));
        foreach (['bkash_enabled' => true, 'bkash_username' => 'u', 'bkash_app_key' => 'k', 'bkash_password' => 'p', 'bkash_app_secret' => 's'] as $key => $value) {
            Setting::put('payment', $key, $value, in_array($key, GatewaySettings::SECRETS, true));
        }
        $this->assertStringContainsString('dst-host=*.bka.sh', collect(RouterScripts::all($router, 'http://localhost'))->firstWhere('key', 'hotspot')['text']);
    }

    // ── ব্যবস্থাপনা ও অনুমতি ─────────────────────────────────

    public function test_router_crud_password_never_leaves_and_permissions(): void
    {
        $body = ['name' => 'Core', 'host' => self::HOST, 'api_port' => 8728, 'use_ssl' => false, 'username' => 'api', 'password' => 'top-secret'];
        $this->postJson(self::API.'/network/routers/test', $body)->assertOk()->assertJsonPath('data.identity', 'CORE')->assertJsonPath('data.profiles', ['default']);
        $id = $this->postJson(self::API.'/network/routers', $body)->assertCreated()->assertJsonPath('data.mode', 'monitor')->json('data.id');
        $this->assertStringNotContainsString('top-secret', $this->getJson(self::API.'/network/routers')->assertOk()->getContent());
        $this->assertStringNotContainsString('top-secret', DB::table('routers')->value('password'));
        $this->assertStringNotContainsString('top-secret', json_encode(AuditLog::all()));
        $this->putJson(self::API."/network/routers/{$id}", ['password' => null] + $body + ['is_active' => true])->assertOk();
        $this->assertSame('top-secret', Router::find($id)->password);
        $this->getJson(self::API."/network/routers/{$id}/scripts")->assertOk()->assertJsonCount(4, 'data');
        $this->assertStringStartsWith('PK', $this->get(self::API."/network/routers/{$id}/login-page")->assertOk()->getContent());

        $service = $this->service();
        $this->deleteJson(self::API."/network/routers/{$id}")->assertOk();
        $this->assertNull($service->refresh()->router_id);
        $this->assertSame([], $this->fake->writes);

        $this->login('support');
        $this->getJson(self::API.'/network/routers')->assertOk();
        $this->postJson(self::API.'/network/routers', $body)->assertForbidden();
        $this->login('accountant');
        $this->getJson(self::API.'/network/routers')->assertForbidden();
        $this->postJson(self::API."/services/{$service->id}/kick")->assertForbidden();
    }

    public function test_branch_user_sees_own_branch_routers_only(): void
    {
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $this->router('monitor', self::HOST, ['branch_id' => $other->id]);
        $mine = $this->router('monitor', '10.0.0.2', ['branch_id' => $this->branch->id]);
        $hidden = Router::where('branch_id', $other->id)->value('id');
        $this->active('stranger');
        $this->poll(Router::find($hidden));
        $this->login('manager', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/network/routers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson(self::API."/network/routers/{$hidden}/audit")->assertNotFound();
        $this->getJson(self::API.'/network/sessions')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_ip_pool_usage_and_next_free(): void
    {
        $this->service(['ip_address' => '10.20.0.2']);
        $this->postJson(self::API.'/network/ip-pools', ['name' => 'Static', 'cidr' => '10.20.0.9/29', 'type' => 'static', 'gateway' => '10.21.0.1'])->assertStatus(422);
        $this->postJson(self::API.'/network/ip-pools', ['name' => 'Static', 'cidr' => '10.20.0.3/29', 'type' => 'static', 'gateway' => '10.20.0.1'])->assertCreated();
        $pool = $this->getJson(self::API.'/network/ip-pools')->assertOk()->json('data.0');
        $this->assertSame(['10.20.0.0/29', 6, 1, '10.20.0.3'], [$pool['cidr'], $pool['size'], $pool['used'], $pool['next_free']]);
        $this->getJson(self::API."/network/ip-pools/{$pool['id']}/addresses")->assertOk()->assertJsonPath('data.0.ip_address', '10.20.0.2');
    }

    public function test_branch_user_cannot_touch_another_branchs_ip_pool(): void
    {
        $other = Branch::create(['code' => 'BR2', 'name' => 'Mirpur']);
        $theirs = $this->router('control', '10.0.0.2', ['branch_id' => $other->id]);
        $body = ['name' => 'Static', 'cidr' => '10.20.0.0/29', 'type' => 'static', 'router_id' => $theirs->id];
        $pool = $this->postJson(self::API.'/network/ip-pools', $body)->assertCreated()->json('data.id');

        $this->login('manager', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/network/ip-pools')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API."/network/ip-pools/{$pool}/addresses")->assertNotFound();
        $this->putJson(self::API."/network/ip-pools/{$pool}", $body)->assertNotFound();
        $this->deleteJson(self::API."/network/ip-pools/{$pool}")->assertNotFound();
        $this->postJson(self::API.'/network/ip-pools', $body)->assertUnprocessable()->assertJsonValidationErrors('router_id');
    }

    // ── RouterOS API প্রোটোকল (আসল TCP, নকল রাউটার) ───────────────

    public function test_api_client_talks_the_routeros_protocol(): void
    {
        $port = random_int(20000, 40000);
        $process = proc_open([PHP_BINARY, base_path('tests/Support/router-simulator.php'), (string) $port], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        try {
            $this->assertSame("ready\n", str_replace("\r", '', fgets($pipes[1])));
            try {
                new ApiClient('127.0.0.1', $port, false, 'sim', 'wrong', 5);
                $this->fail('ভুল পাসওয়ার্ডে ঢুকে গেছে');
            } catch (RouterUnreachable $e) {
                $this->assertStringContainsString('লগিন নেয়নি', $e->getMessage());
            }
            $client = new ApiClient('127.0.0.1', $port, false, 'sim', 'sim-pass', 5);
            $this->assertSame('SIM-CORE', $client->run('/system/identity/print')[0]['name']);
            $this->assertSame([], $client->run('/ppp/secret/print'));
            foreach ([10, 200, 20000] as $length) { // দৈর্ঘ্য ১, ২ ও ৩ বাইটে
                $id = $client->run('/ppp/secret/add', ['name' => "u{$length}", 'password' => str_repeat('=ক', $length), 'disabled' => true])[0]['ret'];
                $row = $client->run('/ppp/secret/print', [], ['name' => "u{$length}"])[0];
                $this->assertSame([$id, str_repeat('=ক', $length), 'true'], [$row['.id'], $row['password'], $row['disabled']]);
            }
            try {
                $client->run('/ppp/secret/remove', ['.id' => '*999']);
                $this->fail('ভুল ধরা পড়েনি');
            } catch (RouterException $e) {
                $this->assertSame('no such item', $e->getMessage());
            }
            $this->assertCount(3, $client->run('/ppp/secret/print', ['.proplist' => 'name']), 'ভুলের পরেও সংযোগ চলে');
            $client->close();
        } finally {
            proc_terminate($process);
        }
        $this->expectException(RouterUnreachable::class);
        new ApiClient('127.0.0.1', 1, false, 'sim', 'sim-pass', 2);
    }
}
