<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\FiberCore;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ধাপ ১২: ম্যাপের জায়গা, ক্যাবল, কোর, স্প্লিটার, জোড়া, রাস্তা দেখা ও কারা আক্রান্ত */
class GisTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/gis';

    private Branch $branch;

    private Package $package;

    private User $admin;

    private NetworkDevice $olt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->olt = NetworkDevice::create(['type' => 'olt', 'name' => 'OLT-1', 'host' => '10.0.0.2', 'snmp_port' => 161, 'snmp_version' => '2c', 'community' => 'public', 'is_active' => true]);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin, 'web');
    }

    private function service(string $code, ?Branch $branch = null): CustomerService
    {
        $customer = Customer::create(['code' => $code, 'name' => "কাস্টমার {$code}", 'mobile' => '0171'.str_pad($code, 7, '0', STR_PAD_LEFT), 'branch_id' => ($branch ?? $this->branch)->id,
            'status' => 'active', 'lat' => 23.81, 'lng' => 90.42]);

        return CustomerService::create(['customer_id' => $customer->id, 'package_id' => $this->package->id, 'connection_type' => 'pppoe', 'username' => "u{$code}", 'password' => 'x', 'status' => 'active']);
    }

    private function node(string $type, string $name, float $lat, float $lng, array $extra = []): int
    {
        return $this->postJson(self::API.'/nodes', $extra + compact('type', 'name', 'lat', 'lng'))->assertCreated()->json('data.id');
    }

    private function cable(string $name, int $from, int $to, int $cores = 4, array $extra = []): FiberCable
    {
        return FiberCable::findOrFail($this->postJson(self::API.'/cables', $extra + ['name' => $name, 'core_count' => $cores, 'from_node_id' => $from, 'to_node_id' => $to, 'status' => 'active'])
            ->assertCreated()->json('data.id'));
    }

    private function core(FiberCable $cable, int $number): string
    {
        return 'core:'.FiberCore::where('fiber_cable_id', $cable->id)->where('number', $number)->value('id');
    }

    private function join(int $node, string $a, string $b)
    {
        return $this->postJson(self::API."/nodes/{$node}/splices", ['a' => $a, 'b' => $b]);
    }

    /** OLT ─(৪ কোর, ~১১১২ মি.)─ বক্স ─(৪ কোর)─ স্প্লিটার ১:৮ → দুই কাস্টমার */
    private function network(): array
    {
        $olt = $this->node('olt', 'POP OLT', 23.80, 90.41, ['network_device_id' => $this->olt->id]);
        $box = $this->node('joint_box', 'JB-1', 23.81, 90.41);
        $pole = $this->node('splitter', 'SP-1', 23.82, 90.41);
        $main = $this->cable('Main', $olt, $box);
        $dist = $this->cable('Dist', $box, $pole);
        $splitter = $this->postJson(self::API."/nodes/{$pole}/splitters", ['name' => 'S1', 'ratio' => 8])->assertCreated()->json('data.splitters.0.id');
        [$a, $b] = [$this->service('1'), $this->service('2')];
        $this->join($olt, 'pon:0/1', $this->core($main, 1))->assertCreated();
        $this->join($box, $this->core($main, 1), $this->core($dist, 2))->assertCreated();
        $this->join($pole, $this->core($dist, 2), "sin:{$splitter}")->assertCreated();
        $this->join($pole, "sout:{$splitter}:1", "svc:{$a->id}")->assertCreated();
        $this->join($pole, "sout:{$splitter}:2", "svc:{$b->id}")->assertCreated();

        return compact('olt', 'box', 'pole', 'main', 'dist', 'splitter', 'a', 'b');
    }

    public function test_trace_from_customer_to_olt_with_loss_and_mismatch(): void
    {
        $n = $this->network();
        Onu::create(['network_device_id' => $this->olt->id, 'ident' => 'ONU1', 'snmp_index' => '1.1', 'port' => '0/1', 'onu_no' => 1, 'status' => 'online', 'rx_power' => -12.0, 'customer_service_id' => $n['a']->id]);
        $trace = $this->getJson(self::API."/trace/{$n['a']->id}")->assertOk()->json('data');
        $this->assertSame('pon', $trace['end']);
        $this->assertSame(['node', 'splitter', 'core', 'node', 'core', 'node', 'pon'], array_column($trace['steps'], 'type'));
        $this->assertSame(1, $trace['steps'][1]['port']);
        $this->assertSame('OLT-1', $trace['steps'][6]['name']);
        $this->assertEqualsWithDelta(2224, $trace['meters'], 4);
        // ১০.৫ (১:৮) + ২.২২৪ কিমি × ০.৩৫ + ৪ জোড়া × ০.১
        $this->assertEqualsWithDelta(11.7, $trace['loss'], 0.05);
        $this->assertEqualsWithDelta(-8.7, $trace['expected_rx'], 0.05);
        $this->assertSame([], $trace['problems']);
        $this->assertSame('online', $trace['state']);

        // আসল ONU অন্য পোর্টে, আর একটা ক্যাবল কাটা
        Onu::query()->update(['port' => '0/2', 'status' => 'los']);
        $this->putJson(self::API."/cables/{$n['dist']->id}", ['name' => 'Dist', 'core_count' => 4, 'from_node_id' => $n['box'], 'to_node_id' => $n['pole'], 'status' => 'cut'])->assertOk();
        $trace = $this->getJson(self::API."/trace/{$n['a']->id}")->json('data');
        $this->assertSame(['cable_cut', 'pon_mismatch'], array_column($trace['problems'], 'type'));
        $this->assertSame('offline', $trace['state']);

        // মাঝের জোড়া খুললে রাস্তা বক্সে এসে থামে
        $splice = $this->getJson(self::API."/nodes/{$n['box']}")->json('data.cables.1.cores.0.joined.splice_id') ?? $this->getJson(self::API."/nodes/{$n['box']}")->json('data.cables.0.cores.1.joined.splice_id');
        $this->deleteJson(self::API."/splices/{$splice}")->assertOk();
        $trace = $this->getJson(self::API."/trace/{$n['a']->id}")->json('data');
        $this->assertSame('open', $trace['end']);
        $this->assertNull($trace['expected_rx']);
        $this->assertContains(['type' => 'open', 'name' => 'JB-1'], $trace['problems']);
        $this->assertSame('none', $this->getJson(self::API.'/trace/'.$this->service('9')->id)->json('data.end'));
        $this->assertTrue(AuditLog::where('action', 'fiber_joined')->exists() && AuditLog::where('action', 'fiber_unjoined')->exists());
    }

    public function test_splice_rules(): void
    {
        $n = $this->network();
        $free = $this->core($n['main'], 3);
        $this->join($n['box'], $this->core($n['main'], 1), $free)->assertStatus(409); // আগেই জোড়া
        $this->join($n['pole'], $free, "sout:{$n['splitter']}:3")->assertStatus(422); // Main ক্যাবল এখানে আসেনি
        $this->join($n['pole'], "sout:{$n['splitter']}:9", $this->core($n['dist'], 3))->assertStatus(422); // ১:৮ এ ৯ নম্বর নেই
        $this->join($n['pole'], "sin:{$n['splitter']}", "sout:{$n['splitter']}:3")->assertStatus(422);
        $this->join($n['box'], 'pon:0/2', $free)->assertStatus(422); // PON শুধু OLT তে
        $this->join($n['box'], $free, "svc:{$n['a']->id}")->assertStatus(422); // কাস্টমার অন্য জায়গায় জোড়া
        $this->join($n['box'], $free, $free)->assertStatus(422);
        $this->putJson(self::API.'/cores/'.substr($free, 5), ['status' => 'broken', 'note' => 'ভাঙা'])->assertOk();
        $this->join($n['box'], $free, $this->core($n['dist'], 3))->assertStatus(422);

        // একই নম্বরের ফাঁকা কোর একবারে: ১ ও ২ ব্যস্ত, ৩ ভাঙা, তাই শুধু ৪
        $this->postJson(self::API."/nodes/{$n['box']}/through", ['cable_a' => $n['main']->id, 'cable_b' => $n['dist']->id])->assertOk()->assertJsonFragment(['message' => '1টা কোর জোড়া লেখা হয়েছে']);

        // যা ব্যবহারে আছে তা মোছা বা ছোট করা যায় না
        $this->deleteJson(self::API."/nodes/{$n['box']}")->assertStatus(409);
        $this->deleteJson(self::API."/cables/{$n['main']->id}")->assertStatus(409);
        $this->deleteJson(self::API."/splitters/{$n['splitter']}")->assertStatus(409);
        $this->putJson(self::API."/splitters/{$n['splitter']}", ['name' => 'S1', 'ratio' => 2])->assertOk();
        $this->putJson(self::API."/cables/{$n['main']->id}", ['name' => 'Main', 'core_count' => 2, 'from_node_id' => $n['olt'], 'to_node_id' => $n['box'], 'status' => 'active'])->assertStatus(409);
        $this->putJson(self::API."/cables/{$n['main']->id}", ['name' => 'Main', 'core_count' => 4, 'from_node_id' => $n['olt'], 'to_node_id' => $n['pole'], 'status' => 'active'])->assertStatus(409);
        $this->putJson(self::API."/cables/{$n['main']->id}", ['name' => 'Main', 'core_count' => 6, 'from_node_id' => $n['olt'], 'to_node_id' => $n['box'], 'status' => 'active'])->assertOk();
        $this->assertSame(6, FiberCore::where('fiber_cable_id', $n['main']->id)->count());
        $this->postJson(self::API.'/nodes', ['type' => 'olt', 'name' => 'আবার', 'lat' => 23.8, 'lng' => 90.4, 'network_device_id' => $this->olt->id])->assertStatus(422);
        $empty = $this->node('pole', 'P-9', 23.9, 90.4);
        $this->deleteJson(self::API."/nodes/{$empty}")->assertOk();
    }

    public function test_splitting_a_cable_keeps_lines_working(): void
    {
        $n = $this->network();
        $n['main']->update(['path' => [[23.803, 90.411], [23.807, 90.411]], 'length_m' => 1200]);
        $res = $this->postJson(self::API."/cables/{$n['main']->id}/split", ['type' => 'joint_box', 'name' => 'JB-নতুন', 'lat' => 23.805, 'lng' => 90.411])->assertCreated()->json('data');
        $first = $n['main']->fresh();
        $second = FiberCable::find($res['cable_id']);
        $this->assertSame([[23.803, 90.411]], $first->path);
        $this->assertSame([[23.807, 90.411]], $second->path);
        $this->assertEqualsWithDelta(1200, $first->length_m + $second->length_m, 2);
        $trace = $this->getJson(self::API."/trace/{$n['a']->id}")->json('data');
        $this->assertSame('pon', $trace['end']);
        $this->assertContains('JB-নতুন', array_column($trace['steps'], 'name'));
        $this->assertCount(9, $trace['steps']);
        $this->postJson(self::API."/cables/{$second->id}/split", ['node_id' => $res['node_id']])->assertStatus(422);
    }

    public function test_map_impact_lists_and_outage(): void
    {
        $n = $this->network();
        Onu::create(['network_device_id' => $this->olt->id, 'ident' => 'ONU1', 'snmp_index' => '1.1', 'port' => '0/1', 'onu_no' => 1, 'status' => 'los', 'customer_service_id' => $n['a']->id]);
        $this->service('3'); // ম্যাপে আছে, জোড়া নেই
        $map = $this->getJson(self::API.'/map')->assertOk()->json('data');
        $box = collect($map['nodes'])->firstWhere('id', $n['box']);
        $this->assertSame([2, 0, 1], [$box['total'], $box['online'], $box['offline']]);
        $dist = collect($map['cables'])->firstWhere('id', $n['dist']->id);
        $this->assertSame([2, 1], [$dist['total'], $dist['used']]);
        $this->assertSame([[23.81, 90.41], [23.82, 90.41]], $dist['line']);
        $this->assertSame(['offline', 'unknown', 'unknown'], array_column($map['customers'], 'state'));
        $this->assertSame([$n['pole'], $n['pole'], null], array_column($map['customers'], 'node_id'));

        foreach ([['node', $n['box']], ['cable', $n['main']->id], ['splitter', $n['splitter']], ['core', substr($this->core($n['main'], 1), 5)]] as [$type, $id]) {
            $this->getJson(self::API."/impact?type={$type}&id={$id}")->assertOk()->assertJsonPath('data.total', 2)->assertJsonPath('data.offline', 1)->assertJsonPath('data.customers.0.state', 'offline');
        }
        $this->getJson(self::API."/impact?type=pon&id={$n['olt']}&port=0/1")->assertJsonPath('data.total', 2);
        $this->getJson(self::API."/impact?type=pon&id={$n['olt']}&port=0/2")->assertJsonPath('data.total', 0);
        $ids = $this->getJson(self::API."/impact?type=cable&id={$n['main']->id}")->json('data.customer_ids');
        $this->postJson('/api/v1/studio/outages', ['scope_type' => 'map', 'scope' => ['customer_ids' => $ids, 'label' => 'Main', 'node_id' => $n['box']], 'kind' => 'fault', 'title' => 'ফাইবার কাটা'])
            ->assertCreated()->assertJsonPath('data.affected', 2);

        $this->getJson(self::API.'/cables')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.1.used', 1);
        $this->getJson(self::API."/cables/{$n['main']->id}")->assertOk()->assertJsonPath('data.cores.0.from', 'PON 0/1')->assertJsonPath('data.cores.0.to', 'Dist কোর 2');
        $this->getJson(self::API.'/splitters')->assertOk()->assertJsonPath('data.0.used', 2)->assertJsonPath('data.0.has_input', true);
        $this->getJson(self::API.'/services?search=u1')->assertOk()->assertJsonPath('data.0.joined_at', 'SP-1');
        $this->getJson(self::API."/nodes/{$n['pole']}")->assertJsonPath('data.splitters.0.ports.0.joined.label', '1 কাস্টমার 1');
    }

    public function test_permissions_branch_limits_and_settings(): void
    {
        $n = $this->network();
        MapNode::whereKey($n['box'])->update(['branch_id' => $this->branch->id]);
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $manager = User::factory()->create(['branch_id' => $other->id])->assignRole('manager');
        $this->actingAs($manager, 'web');
        $map = $this->getJson(self::API.'/map')->assertOk()->json('data');
        $this->assertCount(2, $map['nodes']); // ব্রাঞ্চ ছাড়া দুটো
        $this->assertSame([], $map['customers']);
        $this->getJson(self::API."/nodes/{$n['box']}")->assertNotFound();
        $this->getJson(self::API."/trace/{$n['a']->id}")->assertNotFound();
        $this->getJson(self::API."/nodes/{$n['pole']}")->assertJsonPath('data.splitters.0.ports.0.joined.label', "কানেকশন #{$n['a']->id}");
        $this->putJson(self::API.'/settings', [])->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('accountant'), 'web');
        $this->getJson(self::API.'/map')->assertForbidden();

        $this->actingAs($this->admin, 'web');
        $settings = ['tile_url' => 'https://tiles.example.com/{z}/{x}/{y}.png?key=1', 'tile_attribution' => 'X', 'lat' => 24, 'lng' => 91, 'zoom' => 14, 'tx_power' => 5, 'fiber_loss' => 0.4, 'splice_loss' => 0.2];
        $this->putJson(self::API.'/settings', ['tile_url' => 'https://x.test/a.png'] + $settings)->assertStatus(422);
        $this->putJson(self::API.'/settings', $settings)->assertOk()->assertJsonPath('data.zoom', 14);
        $this->putJson(self::API."/customers/{$n['a']->customer_id}/location", ['lat' => 23.9, 'lng' => 90.5])->assertOk();
        $this->assertSame(23.9, Customer::find($n['a']->customer_id)->lat);
    }

    public function test_staff_adds_points_from_phone(): void
    {
        $n = $this->network();
        $zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $tech = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $this->actingAs($tech, 'web');
        $api = '/api/v1/staff';
        $this->getJson("{$api}/gis/nodes?lat=23.8101&lng=90.41")->assertOk()->assertJsonPath('data.0.name', 'JB-1')->assertJsonPath('data.0.distance', 11)->assertJsonCount(3, 'data');
        $id = $this->postJson("{$api}/gis/nodes", ['type' => 'pole', 'name' => 'P-1', 'lat' => 23.811, 'lng' => 90.411])->assertCreated()->json('data.id');
        $this->assertSame([$this->branch->id, $tech->id], array_values(MapNode::find($id)->only(['branch_id', 'created_by'])));
        $this->putJson("{$api}/customers/{$n['a']->customer_id}/location", ['lat' => 23.82, 'lng' => 90.41])->assertOk();
        $this->getJson("{$api}/gis/trace/{$n['a']->id}")->assertOk()->assertJsonPath('data.end', 'pon');
        $this->getJson(self::API.'/map')->assertForbidden();

        $this->actingAs(User::factory()->create(['branch_id' => $this->branch->id])->assignRole('collector'), 'web');
        $this->postJson("{$api}/gis/nodes", ['type' => 'pole', 'name' => 'P-2', 'lat' => 23.811, 'lng' => 90.411])->assertForbidden();
    }
}
