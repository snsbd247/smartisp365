<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Models\RouterInterface;
use App\Modules\Network\Models\RouterTrafficSample;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Network\Services\RouterTraffic;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\FakeRouter;
use Tests\TestCase;

/** রাউটারের ইন্টারফেস গ্রাফ: কাউন্টার থেকে গতি, ইতিহাস জুড়ে দেওয়া, পুরোনো মোছা, API */
class RouterGraphTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/network';

    private const HOST = '10.0.0.1';

    private FakeRouter $fake;

    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->fake = new FakeRouter;
        $this->app->instance(RouterConnector::class, $this->fake);
        $this->fake->put(self::HOST, '/system/resource', ['version' => '7.16', 'board-name' => 'CCR', 'cpu-load' => '7', 'free-memory' => '50', 'total-memory' => '200', 'uptime' => '1d2h']);
        $this->fake->put(self::HOST, '/system/identity', ['name' => 'CORE']);
        Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->router = Router::create(['name' => 'Core', 'host' => self::HOST, 'username' => 'api', 'password' => 'secret', 'mode' => 'monitor'])->refresh();
        $this->login('admin');
    }

    private function login(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    /** রাউটারে ইন্টারফেসের কাউন্টার বসায় (byte) */
    private function counters(int $rx, int $tx, array $extra = []): void
    {
        $this->fake->data[self::HOST]['/interface'] = [
            ['.id' => '*1', 'name' => 'ether1', 'type' => 'ether', 'running' => 'true', 'disabled' => 'false', 'rx-byte' => (string) $rx, 'tx-byte' => (string) $tx] + $extra,
            ['.id' => '*2', 'name' => '<pppoe-rahim>', 'type' => 'pppoe-in', 'running' => 'true', 'disabled' => 'false', 'rx-byte' => '10', 'tx-byte' => '20'],
        ];
        $this->fake->data[self::HOST]['/interface/ethernet'] = [['.id' => '*1', 'name' => 'ether1', 'speed' => '1Gbps']];
    }

    private function poll(): void
    {
        app(RouterPoller::class)->poll($this->router->refresh());
    }

    public function test_counter_delta_becomes_bps_and_is_stored(): void
    {
        $this->counters(0, 0);
        $this->poll();
        $if = RouterInterface::where('name', 'ether1')->firstOrFail();
        $this->assertTrue($if->watch);             // ইথারনেটে গ্রাফ নিজে থেকেই চালু
        $this->assertSame(1000, $if->speed_mbps);
        $this->assertNull($if->in_bps);            // প্রথম পড়ায় আগের কাউন্টার নেই
        $this->assertSame(0, RouterTrafficSample::count());
        $this->assertNull(RouterInterface::where('name', '<pppoe-rahim>')->first()); // কাস্টমারের dynamic ইন্টারফেস বাদ

        $this->travel(60)->seconds();
        $this->counters(7_500_000, 1_500_000); // ৬০ সেকেন্ডে ৭.৫ MB নেমেছে = ১ Mbps
        $this->poll();
        $if->refresh();
        $this->assertSame(1_000_000, $if->in_bps);
        $this->assertSame(200_000, $if->out_bps);
        $sample = RouterTrafficSample::where('step', 60)->firstOrFail();
        $this->assertSame([1_000_000, 1_000_000, 1_000_000, 200_000], [$sample->in_avg, $sample->in_max, $sample->in_min, $sample->out_avg]);
    }

    public function test_counter_reset_is_skipped(): void
    {
        $this->counters(9_000_000, 9_000_000);
        $this->poll();
        $this->travel(60)->seconds();
        $this->counters(100, 100); // রাউটার রিবুট হয়েছে
        $this->poll();
        $this->assertNull(RouterInterface::where('name', 'ether1')->firstOrFail()->in_bps);
        $this->assertSame(0, RouterTrafficSample::count());
    }

    public function test_link_change_is_noted(): void
    {
        $this->counters(0, 0);
        $this->poll();
        $this->travel(60)->seconds();
        $this->counters(100, 100, ['running' => 'false']);
        $this->fake->data[self::HOST]['/interface'][0]['running'] = 'false';
        $this->poll();
        $if = RouterInterface::where('name', 'ether1')->firstOrFail();
        $this->assertFalse($if->running);
        $this->assertNotNull($if->changed_at);
    }

    public function test_roll_up_keeps_peaks_and_prunes_old(): void
    {
        $if = RouterInterface::create(['router_id' => $this->router->id, 'name' => 'ether1', 'type' => 'ether', 'watch' => true]);
        $at = Carbon::parse('2026-12-10 08:00:00');
        foreach ([200, 900, 400, 100, 500] as $i => $bps) { // ৫ মিনিটের এক ধাপে ৫টা সারি
            RouterTrafficSample::create(['router_interface_id' => $if->id, 'step' => 60, 'at' => $at->copy()->addMinutes($i),
                'in_avg' => $bps, 'out_avg' => $bps * 2, 'in_max' => $bps, 'out_max' => $bps * 2, 'in_min' => $bps, 'out_min' => $bps * 2]);
        }
        RouterTrafficSample::create(['router_interface_id' => $if->id, 'step' => 3600, 'at' => Carbon::parse('2024-01-01 00:00:00'),
            'in_avg' => 1, 'out_avg' => 1, 'in_max' => 1, 'out_max' => 1, 'in_min' => 1, 'out_min' => 1]); // ২ বছরের বেশি পুরোনো

        app(RouterTraffic::class)->roll();

        $five = RouterTrafficSample::where('step', 300)->where('at', $at)->firstOrFail();
        $this->assertSame(420, $five->in_avg);   // (200+900+400+100+500)/5
        $this->assertSame(900, $five->in_max);   // সর্বোচ্চ টিকে আছে
        $this->assertSame(100, $five->in_min);   // সর্বনিম্নও
        $this->assertSame(1800, $five->out_max);
        $hour = RouterTrafficSample::where('step', 3600)->where('at', $at)->firstOrFail();
        $this->assertSame(900, $hour->in_max);
        $this->assertSame(0, RouterTrafficSample::where('at', '<', '2025-01-01')->count()); // পুরোনো মুছেছে
    }

    public function test_graph_api_returns_points_and_summary(): void
    {
        $if = RouterInterface::create(['router_id' => $this->router->id, 'name' => 'ether1', 'type' => 'ether', 'watch' => true, 'speed_mbps' => 1000]);
        $at = Carbon::parse('2026-12-10 08:00:00');
        foreach ([1_000_000, 3_000_000] as $i => $bps) {
            RouterTrafficSample::create(['router_interface_id' => $if->id, 'step' => 60, 'at' => $at->copy()->addMinutes($i),
                'in_avg' => $bps, 'out_avg' => 100, 'in_max' => $bps * 2, 'out_max' => 200, 'in_min' => $bps, 'out_min' => 50]);
        }

        $res = $this->getJson(self::API."/routers/{$this->router->id}/graph/{$if->id}?from=2026-12-10T07:00:00%2B06:00&to=2026-12-10T09:00:00%2B06:00")
            ->assertOk()->json('data');

        $this->assertSame(60, $res['step']);
        $this->assertCount(2, $res['points']);
        $this->assertSame(2_000_000, $res['summary']['in_avg']);
        $this->assertSame(6_000_000, $res['summary']['in_max']);
        $this->assertSame(1_000_000, $res['summary']['in_min']);
        $this->assertSame(30_000_000, $res['summary']['in_bytes']); // (1M + 3M) bps × ৬০ সেকেন্ড ÷ ৮
        $this->assertSame('ether1', $res['interface']['name']);
    }

    public function test_graph_picks_hour_step_for_long_range(): void
    {
        $if = RouterInterface::create(['router_id' => $this->router->id, 'name' => 'ether1', 'watch' => true]);
        $res = $this->getJson(self::API."/routers/{$this->router->id}/graph/{$if->id}?from=2026-11-05T08:00:00%2B06:00&to=2026-11-05T20:00:00%2B06:00")
            ->assertOk()->json('data');
        $this->assertSame(300, $res['step']); // ৩৫ দিন আগে: ৫ মিনিটের তথ্য এখনো আছে

        $old = $this->getJson(self::API."/routers/{$this->router->id}/graph/{$if->id}?from=2026-06-05T08:00:00%2B06:00&to=2026-06-05T20:00:00%2B06:00")
            ->assertOk()->json('data');
        $this->assertSame(3600, $old['step']); // অনেক পুরোনো: ঘণ্টার তথ্য
    }

    public function test_watch_can_be_turned_off_and_needs_permission(): void
    {
        $if = RouterInterface::create(['router_id' => $this->router->id, 'name' => 'ether2', 'watch' => true]);
        $this->putJson(self::API."/routers/{$this->router->id}/graph/{$if->id}/watch", ['watch' => false])->assertOk();
        $this->assertFalse($if->refresh()->watch);

        $this->login('accountant');
        $this->putJson(self::API."/routers/{$this->router->id}/graph/{$if->id}/watch", ['watch' => true])->assertForbidden();
    }

    public function test_interface_of_another_router_is_not_shown(): void
    {
        $other = Router::create(['name' => 'Edge', 'host' => '10.0.0.9', 'username' => 'api', 'password' => 'secret', 'mode' => 'monitor']);
        $if = RouterInterface::create(['router_id' => $other->id, 'name' => 'ether1', 'watch' => true]);
        $this->getJson(self::API."/routers/{$this->router->id}/graph/{$if->id}?from=2026-12-10T07:00:00%2B06:00&to=2026-12-10T09:00:00%2B06:00")->assertNotFound();
    }

    public function test_interface_list_shows_current_speed(): void
    {
        $this->counters(0, 0);
        $this->poll();
        $this->travel(60)->seconds();
        $this->counters(7_500_000, 1_500_000);
        $this->poll();

        $data = $this->getJson(self::API."/routers/{$this->router->id}/graph-interfaces")->assertOk()->json('data');
        $this->assertSame('ether1', $data['interfaces'][0]['name']);
        $this->assertSame(1_000_000, $data['interfaces'][0]['in_bps']);
        $this->assertSame(3, $data['days'][60]);
        $this->assertSame(45, $data['days'][300]);
    }
}
