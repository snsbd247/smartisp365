<?php

namespace Tests\Feature;

use App\Modules\Btrc\Models\LogArchive;
use App\Modules\Btrc\Models\LogLookup;
use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Models\NatPlan;
use App\Modules\Btrc\Services\Collector;
use App\Modules\Btrc\Services\FlowParser;
use App\Modules\Btrc\Services\Store\ClickHouseStore;
use App\Modules\Btrc\Services\SyslogParser;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use LogicException;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\FakeRouter;
use Tests\Support\FlowPacket;
use Tests\TestCase;

/** ধাপ ১০: BTRC লগ — NAT ও syslog নেওয়া, IP থেকে কাস্টমার, নির্দিষ্ট পোর্টের NAT, আর্কাইভ ও hash চেইন */
class BtrcTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/btrc';

    private const HOST = '10.0.0.1';

    private const PUBLIC = '103.154.48.10';

    private FakeRouter $fake;

    private Router $router;

    private CustomerService $service;

    private string $path;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->fake = new FakeRouter;
        $this->app->instance(RouterConnector::class, $this->fake);
        $this->path = str_replace('\\', '/', sys_get_temp_dir()).'/btrc-test-'.bin2hex(random_bytes(4));
        mkdir($this->path);
        mkdir("{$this->path}/main");
        foreach (['collector' => true, 'archive_path' => "{$this->path}/main", 'started_on' => '2026-12-10', 'server_address' => '10.0.0.250'] as $key => $value) {
            Setting::put('btrc', $key, $value);
        }

        $branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->router = Router::create(['name' => 'CORE', 'host' => self::HOST, 'username' => 'api', 'password' => 'x', 'mode' => 'control']);
        LogSource::create(['router_id' => $this->router->id, 'name' => 'CORE', 'ip' => self::HOST, 'expects_nat' => true]);
        $package = Package::create(['name' => 'Home', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 10000, 'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->service = $this->customer($branch, $package, 'karim', '01711000001');
        $this->customer($branch, $package, 'rahim', '01711000002');
        $this->admin = $this->login('admin');
    }

    protected function tearDown(): void
    {
        foreach (File::allFiles($this->path) as $file) {
            @chmod($file->getPathname(), 0666);
        }
        File::deleteDirectory($this->path);
        parent::tearDown();
    }

    private function customer(Branch $branch, Package $package, string $username, string $mobile): CustomerService
    {
        $customer = new Customer(['code' => 'C-'.$username, 'branch_id' => $branch->id, 'name' => ucfirst($username), 'mobile' => $mobile, 'address' => 'মিরপুর', 'status' => 'active']);
        $customer->setNid('19901234567890'.substr($mobile, -3));
        $customer->save();

        return CustomerService::withoutEvents(fn () => CustomerService::create(['customer_id' => $customer->id, 'package_id' => $package->id, 'connection_type' => 'pppoe', 'username' => $username, 'password' => 'p', 'status' => 'active', 'router_id' => $this->router->id]));
    }

    private function login(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $user->forceFill(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(32), 'two_factor_enabled' => true])->saveQuietly();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function unlock(?User $user = null): void
    {
        $this->postJson(self::API.'/unlock', ['code' => app(Google2FA::class)->getCurrentOtp(($user ?? $this->admin)->two_factor_secret)])->assertOk();
    }

    private function collector(): Collector
    {
        $collector = app(Collector::class);
        $collector->reload();

        return $collector;
    }

    private function search(array $fields)
    {
        return $this->postJson(self::API.'/lookup/ip', $fields + ['ip' => self::PUBLIC, 'reference_no' => 'BTRC/2026/১২', 'reason' => 'থানার চিঠি']);
    }

    private function flow(string $time, int $seconds = 20, array $extra = []): array
    {
        $end = Carbon::parse($time)->timestamp;

        return $extra + ['src' => '10.10.0.5', 'sport' => 51000, 'nat' => self::PUBLIC, 'nport' => 40001, 'dst' => '142.250.1.1', 'dport' => 443, 'start' => $end - $seconds, 'end' => $end];
    }

    // ── প্যাকেট পড়া ─────────────────────────────────────

    public function test_netflow_and_ipfix_packets_are_read_after_their_template(): void
    {
        $now = now()->timestamp;
        $parser = new FlowParser;
        $flow = $this->flow('2026-12-10 09:59:58');
        $this->assertSame([], $parser->parse(FlowPacket::v9($now, [$flow], template: false), 'a', $now), 'টেমপ্লেট না এলে পড়া যায় না');
        $this->assertSame([], $parser->parse(FlowPacket::v9($now, [$flow], data: false), 'a', $now));
        $rows = $parser->parse(FlowPacket::v9($now, [$flow, $this->flow('2026-12-10 09:59:59', 5, ['nat' => '10.10.0.5', 'nport' => 51000])], template: false), 'a', $now);
        $this->assertCount(1, $rows, 'NAT হয়নি এমন সংযোগ বাদ');
        $this->assertSame(['started' => $flow['start'], 'ended' => $flow['end'], 'proto' => 6, 'src_ip' => ip2long('10.10.0.5'), 'src_port' => 51000, 'nat_ip' => ip2long(self::PUBLIC), 'nat_port' => 40001,
            'dst_ip' => ip2long('142.250.1.1'), 'dst_port' => 443], $rows[0]);
        $this->assertSame([], $parser->parse(FlowPacket::v9($now, [$flow], template: false), 'b', $now), 'এক রাউটারের টেমপ্লেট অন্যটার জন্য নয়');

        $ipfix = $parser->parse(FlowPacket::ipfix($now, [$flow, $flow]), 'c', $now);
        $this->assertCount(2, $ipfix);
        $this->assertSame($rows[0], $ipfix[0]);

        // রাউটারের ঘড়ি ২ ঘণ্টা পিছিয়ে: আমাদের সময়ে সরানো
        $late = $this->flow('2026-12-10 07:59:58');
        $fixed = $parser->parse(FlowPacket::ipfix($now - 7200, [$late]), 'd', $now)[0];
        $this->assertSame([$flow['start'], $flow['end']], [$fixed['started'], $fixed['ended']]);

        // ভাঙা বা অচেনা প্যাকেটে কিছু হয় না
        foreach (['', 'abc', str_repeat("\xff", 60), substr(FlowPacket::ipfix($now, [$flow]), 0, 50), random_bytes(200)] as $junk) {
            $this->assertSame([], $parser->parse($junk, 'e', $now));
        }
    }

    public function test_syslog_lines_from_mikrotik_are_understood(): void
    {
        $this->assertSame(['severity' => 6, 'topics' => 'pppoe,ppp,info,account', 'message' => 'karim logged in, 10.10.0.5 from AA:BB:CC:00:11:22'],
            SyslogParser::parse("<30>pppoe,ppp,info,account karim logged in, 10.10.0.5 from AA:BB:CC:00:11:22\n"));
        $this->assertSame('link down', SyslogParser::parse('<4>Dec 10 09:00:01 CORE link down')['message']);
        $this->assertSame(4, SyslogParser::parse('<4>Dec 10 09:00:01 CORE link down')['severity']);
        $this->assertSame('ether1 link up', SyslogParser::parse('<14>1 2026-12-10T09:00:00Z OLT prog - - - ether1 link up')['message']);

        $event = fn ($line) => SyslogParser::event(SyslogParser::parse($line)['message']);
        $this->assertSame(['event' => 'login', 'type' => 'pppoe', 'name' => 'karim', 'ip' => '10.10.0.5', 'mac' => 'AA:BB:CC:00:11:22'], $event('<30>pppoe,ppp,info,account karim logged in, 10.10.0.5 from aa:bb:cc:00:11:22'));
        $this->assertSame('logout', $event('<30>pppoe,ppp,info,account karim logged out, 3600 100 200 3 4 from AA:BB:CC:00:11:22')['event']);
        $this->assertSame(['login', 'hotspot', '10.5.50.2'], array_values(array_intersect_key($event('hotspot,info,debug,account ABCD12 (10.5.50.2): logged in'), ['event' => 1, 'type' => 1, 'ip' => 1])));
        $this->assertSame('dhcp', $event('dhcp,info dhcp1 assigned 10.0.0.9 for AA:BB:CC:00:11:33 phone')['type']);
        $this->assertSame('logout', $event('dhcp,info dhcp1 deassigned 10.0.0.9 from AA:BB:CC:00:11:33')['event']);
        $this->assertNull($event('system,info,account user admin logged in from 10.0.0.9 via winbox'));

        $nat = SyslogParser::nat('forward: in:bridge out:ether1, src-mac aa:bb:cc:00:11:22, proto TCP (SYN), 10.10.0.5:51000->8.8.8.8:443, NAT (10.10.0.5:51000->103.154.48.10:40001)->8.8.8.8:443, len 52');
        $this->assertSame([6, 40001, ip2long('8.8.8.8')], [$nat['proto'], $nat['nat_port'], $nat['dst_ip']]);
    }

    // ── নেওয়া ও খোঁজা ──────────────────────────────────

    public function test_customer_is_found_from_public_ip_port_and_time(): void
    {
        $collector = $this->collector();
        $collector->receive('syslog', '<30>pppoe,ppp,info,account karim logged in, 10.10.0.5 from AA:BB:CC:00:11:22', self::HOST, Carbon::parse('2026-12-10 08:00:00'));
        $collector->receive('flow', FlowPacket::ipfix(Carbon::parse('2026-12-10 08:30:00')->timestamp, [$this->flow('2026-12-10 08:29:50')]), self::HOST, Carbon::parse('2026-12-10 08:30:00'));
        $collector->receive('syslog', '<30>pppoe,ppp,info,account karim logged out, 3600 1 2 3 4', self::HOST, Carbon::parse('2026-12-10 09:00:00'));
        // একই IP ও পোর্ট পরে অন্যজনের
        $collector->receive('syslog', '<30>pppoe,ppp,info,account rahim logged in, 10.10.0.5 from AA:BB:CC:00:11:99', self::HOST, Carbon::parse('2026-12-10 09:10:00'));
        $collector->receive('flow', FlowPacket::ipfix(Carbon::parse('2026-12-10 09:30:00')->timestamp, [$this->flow('2026-12-10 09:29:50')]), self::HOST, Carbon::parse('2026-12-10 09:30:00'));
        $collector->receive('flow', FlowPacket::ipfix(now()->timestamp, [$this->flow('2026-12-10 09:29:50')]), '10.9.9.9');
        $collector->flush();
        $collector->saveCounts();
        $this->assertSame(2, DB::table('nat_logs')->count(), 'তালিকায় নেই এমন ঠিকানার লগ নেওয়া হয় না');
        $this->assertSame('10.9.9.9', array_key_first(Cache::get(Collector::UNKNOWN)));
        $source = LogSource::first();
        $this->assertSame([2, 3], [$source->nat_count, $source->syslog_count]);

        // 2FA কোড ছাড়া খোঁজা যায় না
        $this->search(['port' => 40001, 'time' => '2026-12-10 08:29:45'])->assertStatus(423)->assertJsonPath('errors.unlock.0', 'code');
        $this->postJson(self::API.'/unlock', ['code' => '000000'])->assertStatus(422);
        $this->unlock();
        $this->postJson(self::API.'/lookup/ip', ['ip' => self::PUBLIC, 'time' => '2026-12-10 08:29:45'])->assertStatus(422)->assertJsonValidationErrors(['reference_no', 'reason']);

        $first = $this->search(['port' => 40001, 'time' => '2026-12-10 08:29:45', 'window' => 5])->assertOk();
        $first->assertJsonPath('data.result.method', 'nat_log')->assertJsonCount(1, 'data.result.matches')->assertJsonPath('data.result.matches.0.customer.code', 'C-karim')
            ->assertJsonPath('data.result.matches.0.customer.nid', '19901234567890001')->assertJsonPath('data.result.nat.0.src_ip', '10.10.0.5')->assertJsonPath('data.customer.code', 'C-karim');
        $this->search(['port' => 40001, 'time' => '2026-12-10 09:29:45'])->assertJsonPath('data.result.matches.0.customer.code', 'C-rahim');
        $this->search(['port' => 40002, 'time' => '2026-12-10 08:29:45'])->assertJsonPath('data.result.method', 'none')->assertJsonCount(0, 'data.result.matches');
        $this->search(['port' => 40001, 'time' => '2026-12-10 08:45:00', 'window' => 5])->assertJsonPath('data.result.method', 'none');
        $this->search(['ip' => '10.10.0.5', 'time' => '2026-12-10 08:45:00'])->assertJsonPath('data.result.matches.0.customer.code', 'C-karim'); // প্রাইভেট IP সরাসরি

        // সব খোঁজা লেখা থাকে, বদলানো যায় না; ফল এনক্রিপ্টেড
        $this->getJson(self::API.'/lookups')->assertOk()->assertJsonPath('meta.total', 5)->assertJsonPath('data.4.reference_no', 'BTRC/2026/১২')->assertJsonMissingPath('data.0.result');
        $this->assertStringNotContainsString('19901234567890001', LogLookup::first()->getRawOriginal('result'));
        $this->get(self::API.'/lookups/'.$first->json('data.id').'/export')->assertOk();
        $this->assertTrue(AuditLog::where('action', 'btrc_unlock_failed')->exists());
        $this->expectException(LogicException::class);
        LogLookup::first()->delete();
    }

    public function test_only_company_wide_users_with_permission_can_search(): void
    {
        $manager = $this->login('manager');
        $this->postJson(self::API.'/unlock', ['code' => '123456'])->assertForbidden();
        $this->getJson(self::API.'/sources')->assertForbidden();
        $manager->givePermissionTo(['btrc.view', 'btrc.search']);
        $this->getJson(self::API.'/sources')->assertOk();
        $this->unlock($manager);
        $manager->givePermissionTo('kyc.view');
        $this->search(['time' => '2026-12-10 08:00:00'])->assertOk();
        $manager->update(['branch_id' => Branch::first()->id]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($manager->fresh(), 'web');
        $this->getJson(self::API.'/sources')->assertForbidden();
        $this->travel(20)->minutes();
        $this->login('admin');
        $this->search(['time' => '2026-12-10 08:00:00'])->assertStatus(423);
    }

    public function test_customer_history_shows_only_the_time_the_ip_was_his(): void
    {
        $session = fn (CustomerService $s, string $from, ?string $to) => NetworkSession::create(['router_id' => $this->router->id, 'customer_service_id' => $s->id, 'type' => 'pppoe', 'name' => $s->username, 'ip' => '10.10.0.5',
            'mac' => 'AA:BB:CC:00:11:22', 'session_key' => $from, 'started_at' => $from, 'last_seen_at' => $to ?? now(), 'ended_at' => $to]);
        $session($this->service, '2026-12-09 08:00:00', '2026-12-09 09:00:00');
        $session(CustomerService::where('username', 'rahim')->first(), '2026-12-09 09:00:00', '2026-12-09 10:00:00');
        $collector = $this->collector();
        foreach (['08:30:00', '09:30:00'] as $time) {
            $at = Carbon::parse("2026-12-09 {$time}");
            $collector->receive('flow', FlowPacket::ipfix($at->timestamp, [$this->flow($at->toDateTimeString())]), self::HOST, $at);
        }
        $collector->flush();
        $this->unlock();
        $body = ['customer_id' => $this->service->customer_id, 'from' => '2026-12-09 00:00', 'to' => '2026-12-09 23:59', 'nat' => true, 'reference_no' => 'R1', 'reason' => 'তদন্ত'];
        $this->postJson(self::API.'/lookup/customer', $body)->assertOk()->assertJsonCount(1, 'data.result.sessions')->assertJsonCount(1, 'data.result.nat')->assertJsonPath('data.result.nat.0.ended_at', '2026-12-09 08:30:00');
        $this->postJson(self::API.'/lookup/customer', ['from' => '2026-11-01 00:00'] + $body)->assertStatus(422);
    }

    public function test_syslog_login_and_router_poll_make_one_session(): void
    {
        $collector = $this->collector();
        $collector->receive('syslog', '<30>pppoe,ppp,info,account karim logged in, 10.10.0.5 from AA:BB:CC:00:11:22', self::HOST, now()->subSeconds(40));
        $this->assertTrue($this->service->refresh()->is_online);
        foreach (['/system/resource' => ['version' => '7.16'], '/system/identity' => ['name' => 'CORE'], '/ppp/active' => ['name' => 'karim', 'address' => '10.10.0.5', 'caller-id' => 'AA:BB:CC:00:11:22', 'uptime' => '40s', 'session-id' => '0x81']] as $path => $row) {
            $this->fake->put(self::HOST, $path, $row);
        }
        $poller = app(RouterPoller::class);
        $this->assertTrue($poller->poll($this->router->refresh()));
        $this->assertTrue($poller->poll($this->router->refresh()));
        $this->assertSame(1, NetworkSession::count());
        $this->assertSame(['0x81', null], [NetworkSession::first()->session_key, NetworkSession::first()->ended_at]);
        $collector->receive('syslog', '<30>pppoe,ppp,info,account karim logged out, 60 1 2 3 4', self::HOST, now()->addSeconds(20));
        $this->assertSame('2026-12-10 10:00:20', NetworkSession::first()->ended_at->toDateTimeString());
        $this->assertFalse($this->service->refresh()->is_online);
    }

    public function test_collector_receives_real_udp_packets(): void
    {
        $this->travelBack();
        Setting::put('btrc', 'started_on', today()->toDateString());
        LogSource::first()->update(['ip' => '127.0.0.1']);
        $sender = stream_socket_client('udp://127.0.0.1:25140');
        $flow = stream_socket_client('udp://127.0.0.1:22055');
        $collector = app(Collector::class);
        // UDP পাঠানো শোনার আগে হলে হারায়, তাই শোনার মাঝেই পাঠাতে হয়: SELECT এর আগে reload() ডাকা হয়
        $this->app->instance(Collector::class, $collector);
        $sent = false;
        DB::listen(function ($q) use (&$sent, $sender, $flow) {
            if (! $sent && str_contains($q->sql, 'log_sources')) {
                $sent = true;
                fwrite($sender, '<30>system,info,account user admin logged in from 10.0.0.9 via winbox');
                $end = time() - 2;
                fwrite($flow, FlowPacket::ipfix(time(), [['src' => '10.10.0.5', 'sport' => 5, 'nat' => self::PUBLIC, 'nport' => 6, 'dst' => '1.1.1.1', 'dport' => 53, 'start' => $end - 1, 'end' => $end]]));
            }
        });
        $this->assertTrue($collector->listen('127.0.0.1', 25140, 22055, 2));
        $this->assertSame([1, 1], [DB::table('syslogs')->count(), DB::table('nat_logs')->count()]);
        $this->assertTrue(Collector::running());
    }

    // ── নির্দিষ্ট পোর্টের NAT ───────────────────────────

    public function test_nat_plan_gives_each_customer_fixed_ports_and_finds_them_without_logs(): void
    {
        $body = ['name' => 'মিরপুর', 'router_id' => $this->router->id, 'out_interface' => 'ether1', 'private_from' => '10.10.0.0', 'private_to' => '10.10.0.99', 'public_from' => self::PUBLIC, 'public_to' => '103.154.48.11', 'port_from' => 1024, 'port_to' => 65535, 'ports_per_user' => 1000];
        $this->postJson(self::API.'/nat-plans', ['ports_per_user' => 2000] + $body)->assertStatus(422)->assertJsonValidationErrors('ports_per_user'); // ৬৪ জনের জায়গা
        $id = $this->postJson(self::API.'/nat-plans', $body)->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.per_ip', 64)->json('data.id');
        $plan = NatPlan::find($id);
        $all = array_map($plan->block(...), range(0, 99));
        $this->assertSame(['private' => '10.10.0.5', 'public' => self::PUBLIC, 'from' => 6024, 'to' => 7023], $all[5]);
        $this->assertSame(['10.10.0.64', '103.154.48.11', 1024], [$all[64]['private'], $all[64]['public'], $all[64]['from']]);
        foreach ($all as $b) { // কারও পোর্ট কারও সাথে মেলে না
            $this->assertSame($b, $plan->locate($b['public'], $b['from']));
            $this->assertSame($b, $plan->locate($b['public'], $b['to']));
        }
        $this->assertNull($plan->locate('103.154.48.11', 60000));

        $script = $this->get(self::API."/nat-plans/{$id}/script")->assertOk()->getContent();
        $this->assertStringContainsString("add chain=sisp-nat{$id}-0 protocol=tcp src-address=10.10.0.5 action=src-nat to-addresses=".self::PUBLIC.' to-ports=6024-7023', $script);
        $this->assertSame(4, substr_count($script, "jump-target=sisp-nat{$id}-"));

        $this->postJson(self::API."/nat-plans/{$id}/activate")->assertOk();
        $this->putJson(self::API."/nat-plans/{$id}", $body)->assertStatus(409);
        $this->deleteJson(self::API."/nat-plans/{$id}")->assertStatus(409);
        $other = $this->postJson(self::API.'/nat-plans', ['name' => 'আরেকটা'] + $body)->json('data.id');
        $this->postJson(self::API."/nat-plans/{$other}/activate")->assertStatus(409);

        NetworkSession::create(['router_id' => $this->router->id, 'customer_service_id' => $this->service->id, 'type' => 'pppoe', 'name' => 'karim', 'ip' => '10.10.0.5', 'session_key' => '1', 'started_at' => now()->subHour(), 'last_seen_at' => now()]);
        $this->travel(10)->minutes();
        $this->unlock();
        $this->search(['port' => 6500, 'time' => now()->subMinute()->toDateTimeString()])->assertJsonPath('data.result.method', 'nat_plan')->assertJsonPath('data.result.matches.0.customer.code', 'C-karim');
        $this->search(['time' => now()->subMinute()->toDateTimeString()])->assertJsonPath('data.result.notes.0', 'port_needed');
        $this->search(['port' => 6500, 'time' => '2026-12-10 09:30:00'])->assertJsonPath('data.result.method', 'none'); // চালুর আগের সময়
        $this->getJson(self::API."/nat-plans/{$id}/blocks?ip=10.10.0.5")->assertJsonCount(1, 'data')->assertJsonPath('data.0.from', 6024);
        $this->getJson(self::API."/nat-plans/{$id}/blocks")->assertJsonCount(100, 'data');
    }

    // ── রাউটারে সেটিং, অ্যালার্ট ────────────────────────

    public function test_router_is_told_to_send_logs_once(): void
    {
        $source = LogSource::first();
        $this->postJson(self::API."/sources/{$source->id}/configure")->assertOk();
        $this->assertSame('done', $source->refresh()->config_status, (string) $source->config_error);
        $this->assertSame(['10.0.0.250', '5140'], array_values(array_intersect_key($this->fake->find(self::HOST, '/system/logging/action', 'name', 'sisplog'), ['remote' => 1, 'remote-port' => 1])));
        $this->assertCount(7, $this->fake->data[self::HOST]['/system/logging']);
        $this->assertSame('ipfix', $this->fake->data[self::HOST]['/ip/traffic-flow/target'][0]['version']);
        $this->fake->writes = [];
        $this->postJson(self::API."/sources/{$source->id}/configure")->assertOk();
        $this->assertSame([], $this->fake->writes, 'আগে বসানো থাকলে আবার লেখা হয় না');
        $this->router->update(['mode' => 'monitor']);
        $this->postJson(self::API."/sources/{$source->id}/configure")->assertStatus(409);
        $this->getJson(self::API.'/sources')->assertOk()->assertJsonPath('data.sources.0.config_status', 'done')->assertJsonPath('data.server', '10.0.0.250');
    }

    public function test_alert_when_collector_or_nat_log_stops(): void
    {
        $this->artisan('logs:check')->assertSuccessful();
        $this->assertTrue(Alert::active()->where('key', 'btrc:collector')->exists());
        $this->travel(2)->hours();
        Cache::put(Collector::HEARTBEAT, ['at' => now()->timestamp], 3600);
        $id = LogSource::first()->id;
        // হৃদস্পন্দন time() দিয়ে মাপা হয়, তাই এখানে সময় সরানো যায় না
        Cache::put(Collector::HEARTBEAT, ['at' => time()], 3600);
        $this->artisan('logs:check')->assertSuccessful();
        $this->assertFalse(Alert::active()->where('key', 'btrc:collector')->exists());
        $this->assertTrue(Alert::active()->where('key', "btrc:nat:{$id}")->exists());
        LogSource::whereKey($id)->update(['nat_at' => now(), 'syslog_at' => now()]);
        $this->artisan('logs:check')->assertSuccessful();
        $this->assertFalse(Alert::active()->where('type', 'btrc_log')->where('key', '!=', 'btrc:disk')->exists());
    }

    // ── আর্কাইভ ─────────────────────────────────────────

    public function test_archives_are_chained_copied_and_tampering_is_found(): void
    {
        mkdir("{$this->path}/copy");
        Setting::put('btrc', 'copy_path', "{$this->path}/copy");
        $collector = $this->collector();
        $at = Carbon::parse('2026-12-10 08:30:00');
        $collector->receive('syslog', '<30>pppoe,ppp,info,account karim logged in, 10.10.0.5 from AA:BB:CC:00:11:22', self::HOST, $at->copy()->subMinutes(5));
        $collector->receive('flow', FlowPacket::ipfix($at->timestamp, [$this->flow('2026-12-10 08:29:50')]), self::HOST, $at);
        $collector->flush();
        $this->travelTo(Carbon::parse('2026-12-12 00:20:00'));
        $this->artisan('logs:archive')->assertSuccessful();
        $this->assertSame(6, LogArchive::count(), '২ দিন × ৩ ধরন');
        $nat = LogArchive::where('type', 'nat')->orderBy('id')->first();
        $this->assertSame(1, $nat->row_count);
        $this->assertNotNull($nat->copied_at);
        $this->assertStringContainsString('10.10.0.5,51000,'.self::PUBLIC.',40001', file_get_contents('compress.zlib://'.$nat->path()));
        $this->assertStringContainsString('karim,C-karim,10.10.0.5', file_get_contents('compress.zlib://'.LogArchive::where('type', 'session')->first()->path()));
        $this->artisan('logs:archive')->assertSuccessful();
        $this->assertSame(6, LogArchive::count());
        $this->postJson(self::API.'/archives/verify')->assertOk()->assertJsonPath('data.checked', 6)->assertJsonPath('data.problems', []);
        $this->getJson(self::API.'/month?month=2026-12')->assertOk()->assertJsonPath('data.summary.nat', 1)->assertJsonCount(2, 'data.days');
        $this->get(self::API.'/month?month=2026-12&export=1')->assertOk();
        $this->getJson(self::API.'/storage')->assertOk()->assertJsonPath('data.storage.measured_days', 2);

        // মেয়াদ শেষে ডাটাবেস থেকে মোছা, কিন্তু খোঁজা যায়
        $this->travelTo(Carbon::parse('2027-04-01 00:20:00'));
        LogArchive::whereDate('date', '>', '2026-12-10')->exists();
        Setting::put('btrc', 'archive_days', 365);
        $this->artisan('logs:archive')->assertSuccessful();
        $this->assertSame(0, DB::table('nat_logs')->count());
        $this->admin = $this->login('admin');
        $this->unlock();
        $this->search(['port' => 40001, 'time' => '2026-12-10 08:29:45'])->assertJsonPath('data.result.method', 'nat_log')->assertJsonPath('data.result.matches.0.customer.code', 'C-karim');

        // একটা ফাইল বদলে দিলে ধরা পড়ে
        chmod($nat->path(), 0666);
        file_put_contents($nat->path(), 'x');
        $this->artisan('logs:verify')->assertFailed();
        $this->assertSame('ফাইল বদলে গেছে', $nat->refresh()->problem);
        $this->assertTrue(Alert::active()->where('key', 'btrc:verify')->exists());
        // হিসাব মিলিয়ে দিলেও চেইনে ধরা পড়ে
        $nat->update(['sha256' => hash('sha256', 'x')]);
        $this->artisan('logs:verify')->assertFailed();
        $this->assertSame('হিসাবের চেইন মেলে না', $nat->refresh()->problem);

        $this->travelTo(Carbon::parse('2028-02-01 00:20:00'));
        Setting::put('btrc', 'started_on', '2028-01-31');
        $this->artisan('logs:archive')->assertSuccessful();
        $this->assertNotNull($nat->refresh()->deleted_at);
        $this->assertFileDoesNotExist($nat->path());
    }

    // ── সেটিংস ও ClickHouse ─────────────────────────────

    public function test_settings_and_clickhouse_store(): void
    {
        $body = array_diff_key(BtrcSettings::all(), ['started_on' => 1]);
        $this->putJson(self::API.'/settings', ['flow_port' => 5140] + $body)->assertStatus(422)->assertJsonValidationErrors('flow_port');
        $this->putJson(self::API.'/settings', ['copy_path' => '/no/such/dir'] + $body)->assertStatus(422)->assertJsonValidationErrors('copy_path');
        $this->putJson(self::API.'/settings', ['archive_days' => 60] + $body)->assertStatus(422)->assertJsonValidationErrors('archive_days');

        Http::fake(['ch:8123/*' => function (Request $r) {
            return Http::response(str_contains($r->body(), 'FROM nat_log WHERE') ? '{"started_at":"2026-12-10 08:29:30","ended_at":null,"log_source_id":1,"proto":6,"src_ip":168427525,"src_port":1,"nat_ip":1,"nat_port":2,"dst_ip":3,"dst_port":4}'."\n" : '');
        }]);
        $this->putJson(self::API.'/settings', ['store' => 'clickhouse', 'clickhouse_url' => 'http://ch:8123', 'clickhouse_password' => 'p w'] + $body)->assertOk()->assertJsonPath('data.has_password', true)->assertJsonMissingPath('data.clickhouse_password');
        Http::assertSent(fn (Request $r) => str_contains($r->body(), 'CREATE TABLE IF NOT EXISTS nat_log') && $r->hasHeader('X-ClickHouse-Key', 'p w'));
        $store = app(ClickHouseStore::class);
        $store->insertSyslog([['logged_at' => '2026-12-10 08:00:00', 'log_source_id' => 1, 'severity' => 6, 'topics' => null, 'message' => "ক'খ"]]);
        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'INSERT INTO syslog FORMAT JSONEachRow') && json_decode($r->body(), true)['message'] === "ক'খ");
        $rows = $store->nat(['nat_ip' => 1, 'nat_port' => 2], now()->subHour(), now(), 10);
        $this->assertSame(168427525, $rows[0]['src_ip']);
        Http::assertSent(fn (Request $r) => str_contains($r->body(), 'nat_port = {nat_port:UInt32}') && str_contains($r->url(), 'param_nat_port=2'));
    }
}
