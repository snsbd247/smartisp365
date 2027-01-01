<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Jobs\PollDevice;
use App\Modules\Olt\Jobs\RebootOnu;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\NetworkPort;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Models\OnuSignal;
use App\Modules\Olt\Services\DevicePoller;
use App\Modules\Olt\Services\OnuReader;
use App\Modules\Olt\Services\Snmp\Ber;
use App\Modules\Olt\Services\Snmp\SnmpConnector;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Services\Snmp\SnmpUnreachable;
use App\Modules\Olt\Services\Snmp\UdpSnmpClient;
use App\Modules\Olt\Services\Snmp\Usm;
use App\Modules\Olt\Services\TrapListener;
use App\Modules\Olt\Support\OltSettings;
use App\Modules\Olt\Support\OnuProfiles;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeSnmp;
use Tests\TestCase;

/** ধাপ ৯: OLT, ONU, switch — SNMP প্রোটোকল, ৫ ব্র্যান্ডের প্রোফাইল, সিগন্যাল, জোড়া, অ্যালার্ট */
class OltTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const HOST = '10.0.1.1';

    private const PON = 4194304000;

    private FakeSnmp $fake;

    private Branch $branch;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->fake = new FakeSnmp;
        $this->app->instance(SnmpConnector::class, $this->fake);
        $this->fake->device(self::HOST, 'OLT-1', [self::PON => ['GPON 0/1/0', true, 1000, 2000], self::PON + 256 => ['GPON 0/1/1', true, 0, 0], 5 => ['ethernet0/9/0', true, 5000, 9000]]);
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 10000, 'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->login('admin');
    }

    private function login(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function olt(array $extra = []): NetworkDevice
    {
        return NetworkDevice::create($extra + ['type' => 'olt', 'name' => 'OLT-1', 'host' => self::HOST, 'community' => 'public', 'profile' => 'huawei_gpon'])->refresh();
    }

    private function poll(NetworkDevice $device, int $minutes = 0): bool
    {
        $this->travel($minutes)->minutes();
        $ok = $this->app->make(DevicePoller::class)->poll($device->refresh(), true);
        $device->refresh();

        return $ok;
    }

    private function onu(string $serial): Onu
    {
        return Onu::where('serial', $serial)->firstOrFail();
    }

    private function service(string $username = 'karim', string $mobile = '01711000001'): CustomerService
    {
        $id = $this->postJson(self::API.'/customers', ['name' => 'করিম', 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');
        $sid = $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => $username, 'password' => 'pw1', 'start_date' => '2026-12-10', 'first_bill' => 'none', 'expiry_date' => '2027-01-10'])->assertCreated()->json('data.id');

        return CustomerService::findOrFail($sid);
    }

    public function test_an_olt_is_added_tested_and_read_with_signal_and_ports(): void
    {
        $body = ['type' => 'olt', 'name' => 'OLT-1', 'host' => self::HOST, 'snmp_port' => 161, 'snmp_version' => '2c', 'community' => 'public', 'write_community' => 'rw-secret', 'profile' => 'huawei_gpon'];
        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', true, -2134, name: 'rahim-home')
            ->huawei(self::HOST, self::PON, 1, 'HWTC0000AA02', true, -2650)
            ->huawei(self::HOST, self::PON + 256, 3, 'HWTC0000AA03', false, cause: 13)
            ->huawei(self::HOST, self::PON + 256, 4, 'HWTC0000AA04', false, cause: 2);

        $this->postJson(self::API.'/network/devices/test', $body)->assertOk()->assertJsonPath('data.name', 'OLT-1')->assertJsonPath('data.uptime_seconds', 86400);
        $this->postJson(self::API.'/network/devices', ['profile' => null] + $body)->assertJsonValidationErrorFor('profile', 'errors');
        $this->postJson(self::API.'/network/devices', ['host' => '-n 5'] + $body)->assertJsonValidationErrorFor('host', 'errors');
        $res = $this->postJson(self::API.'/network/devices', $body)->assertCreated()->assertJsonPath('data.has_write', true)->assertJsonPath('data.can_reboot', true);
        $this->assertStringNotContainsString('rw-secret', $res->getContent());
        $device = NetworkDevice::find($res->json('data.id'));
        $this->assertNotSame('public', $device->getRawOriginal('community'));
        $this->assertStringNotContainsString('rw-secret', AuditLog::all()->toJson());

        // queue sync, তাই যোগ করার সাথেই পড়া হয়ে গেছে
        $this->assertSame(['online', 4, 2, null], [$device->status, $device->onu_total, $device->onu_online, $device->onu_error]);
        $a = $this->onu('HWTC0000AA01');
        $this->assertSame(['GPON 0/1/0', 0, 'online', -21.34, -23.5, 2.15, 45.0, 1500, 'rahim-home'], [$a->port, $a->onu_no, $a->status, $a->rx_power, $a->olt_rx_power, $a->tx_power, $a->temperature, $a->distance_m, $a->name]);
        $this->assertSame(['dying_gasp', null], [$this->onu('HWTC0000AA03')->status, $this->onu('HWTC0000AA03')->rx_power]);
        $this->assertSame('los', $this->onu('HWTC0000AA04')->status);

        $this->getJson(self::API.'/network/devices?kind=olt')->assertJsonPath('data.0.los', 1)->assertJsonPath('data.0.dying_gasp', 1)->assertJsonPath('data.0.ports', 3)->assertJsonPath('data.0.profile_label', 'Huawei GPON (MA5600 / MA5800)');
        $this->getJson(self::API."/network/devices/{$device->id}/pons")->assertJsonPath('data.0.port', 'GPON 0/1/0')->assertJsonPath('data.0.online', 2)->assertJsonPath('data.0.min_rx', -26.5)->assertJsonPath('data.1.los', 1);
        $this->getJson(self::API.'/network/onus/summary')->assertJsonPath('data', ['total' => 4, 'online' => 2, 'offline' => 0, 'los' => 1, 'dying_gasp' => 1, 'weak' => 1, 'bad' => 0, 'unlinked' => 4]);
        foreach (['filter[level]=weak' => 1, 'filter[level]=good' => 1, 'filter[state]=down' => 2, 'filter[state]=los' => 1, 'filter[search]=rahim' => 1, 'filter[search]=0000aa03' => 1, 'filter[search]=48575443' => 0, 'filter[linked]=1' => 0] as $q => $n) {
            $this->getJson(self::API."/network/onus?{$q}")->assertOk()->assertJsonPath('meta.total', $n);
        }
        // অফিসের ড্যাশবোর্ড
        $this->getJson(self::API.'/dashboard')->assertJsonPath('data.onu.los', 1)->assertJsonFragment(['key' => 'onu_los', 'count' => 1, 'to' => '/studio/network/olt?tab=onus&state=los']);

        // ট্রাফিক: ৫ মিনিটে ৩ কোটি বাইট = ৮ লাখ bps
        $this->fake->put(self::HOST, ['1.3.6.1.2.1.31.1.1.1.6.5' => 30005000]);
        $this->poll($device, 5);
        $port = NetworkPort::where('name', 'ethernet0/9/0')->first();
        $this->assertSame([800000, 0], [$port->in_bps, $port->out_bps]);
    }

    public function test_every_vendor_profile_reads_its_own_format(): void
    {
        $cases = [
            'vsol_epon' => [['1.3.6.1.4.1.37950.1.1.5.12.1.25.1.5.2.7' => 'e0:67:b3:12:34:56', '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.4.2.7' => 1, '1.3.6.1.4.1.37950.1.1.5.12.1.25.1.17.2.7' => 1234,
                '1.3.6.1.4.1.37950.1.1.5.12.2.1.8.1.7.2.7' => '0.00 mW (-25.68 dBm)', '1.3.6.1.4.1.37950.1.1.5.12.2.1.8.1.3.2.7' => '45.12 C'],
                ['PON 2', 7, 'E0:67:B3:12:34:56', 'online', -25.68, 45.12, 1234]],
            'vsol_gpon' => [['1.3.6.1.4.1.37950.1.1.6.1.1.2.1.5.1.3' => 'GPON00A1B2C3', '1.3.6.1.4.1.37950.1.1.6.1.1.1.1.5.1.3' => 3, '1.3.6.1.4.1.37950.1.1.6.1.1.3.1.7.1.3' => '-19.5'],
                ['PON 1', 3, 'GPON00A1B2C3', 'online', -19.5, null, null]],
            'bdcom_epon' => [['1.3.6.1.2.1.31.1.1.1.1.44' => 'EPON0/1:5', '1.3.6.1.4.1.3320.101.10.1.1.3.44' => hex2bin('fcfa21aabbcc'), '1.3.6.1.4.1.3320.101.10.1.1.26.44' => 3,
                '1.3.6.1.4.1.3320.101.10.5.1.5.44' => -234, '1.3.6.1.4.1.3320.101.10.5.1.2.44' => 11520],
                ['EPON0/1', 5, 'FC:FA:21:AA:BB:CC', 'online', -23.4, 45.0, null]],
            'bdcom_gpon' => [['1.3.6.1.2.1.31.1.1.1.1.44' => 'GPON0/2:9', '1.3.6.1.4.1.3320.10.3.1.1.4.44' => 'BDCM'.hex2bin('0a0b0c0d'), '1.3.6.1.4.1.3320.10.3.3.1.4.44' => 2], ['GPON0/2', 9, 'BDCM0A0B0C0D', 'offline', null, null, null]],
            // device 1, card 0, pon 3, onu 12
            'cdata_epon' => [['1.3.6.1.4.1.17409.2.3.4.1.1.7.16778004' => hex2bin('001122334455'), '1.3.6.1.4.1.17409.2.3.4.1.1.8.16778004' => 1, '1.3.6.1.4.1.17409.2.3.4.2.1.4.16778004.0.0' => -2210], ['PON 0/3', 20, '00:11:22:33:44:55', 'online', -22.1, null, null]],
            'cdata_gpon' => [['1.3.6.1.4.1.17409.2.8.4.1.1.3.16778004' => 'XPON'.hex2bin('11223344'), '1.3.6.1.4.1.17409.2.8.4.1.1.7.16778004' => 1, '1.3.6.1.4.1.17409.2.8.4.4.1.4.16778004.0.0' => -1850], ['PON 0/3', 20, 'XPON11223344', 'online', -18.5, null, null]],
            // ifTable এ নাম না থাকলে নম্বর থেকেই slot/port: 268501248 = 1/1/1
            'zte_gpon' => [['1.3.6.1.4.1.3902.1012.3.28.1.1.5.268501248.4' => 'ZTEG'.hex2bin('c1234567'), '1.3.6.1.4.1.3902.1012.3.28.2.1.4.268501248.4' => 3, '1.3.6.1.4.1.3902.1012.3.50.12.1.1.10.268501248.4.1' => 4000,
                '1.3.6.1.4.1.3902.1012.3.11.4.1.2.268501248.4' => 870], ['PON 1/1', 4, 'ZTEGC1234567', 'online', -22.0, null, 870]],
            'huawei_epon' => [['1.3.6.1.4.1.2011.6.128.1.1.2.53.1.3.9.1' => hex2bin('aabbccddeeff'), '1.3.6.1.4.1.2011.6.128.1.1.2.57.1.15.9.1' => 2, '1.3.6.1.4.1.2011.6.128.1.1.2.57.1.25.9.1' => 13], ['PON 0/0', 1, 'AA:BB:CC:DD:EE:FF', 'dying_gasp', null, null, null]],
        ];
        $reader = new OnuReader;
        foreach ($cases as $key => [$rows, $want]) {
            $this->fake->data['x'] = $rows;
            $names = array_filter([44 => $rows['1.3.6.1.2.1.31.1.1.1.1.44'] ?? null]);
            $r = array_values($reader->onus($this->fake->client('x'), OnuProfiles::all()[$key], $names))[0];
            $this->assertSame($want, [$r['port'], $r['onu_no'], $r['serial'] ?? $r['mac'], $r['status'], $r['rx'], $r['temperature'], $r['distance']], $key);
            // লাইভ মাপা একই মান দেয়, টেবিলের নম্বর শেষে বাড়তি হলেও
            $index = array_key_first($reader->onus($this->fake->client('x'), OnuProfiles::all()[$key], $names));
            $this->assertSame($want[4], $reader->one($this->fake->client('x'), OnuProfiles::all()[$key], (string) $index)['rx'], $key);
        }
        // ZTE: ১৬ বিটে ঋণাত্মক
        $this->fake->data['x'] = ['1.3.6.1.4.1.3902.1012.3.28.2.1.4.268501248.4' => 3, '1.3.6.1.4.1.3902.1012.3.50.12.1.1.10.268501248.4.1' => 65036];
        $this->assertSame(-31.0, array_values($reader->onus($this->fake->client('x'), OnuProfiles::all()['zte_gpon']))[0]['rx']);
    }

    public function test_history_offline_values_moves_and_removed_onus(): void
    {
        $olt = $this->olt();
        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', true, -2100)->huawei(self::HOST, self::PON, 1, 'HWTC0000AA02', true, -2200);
        $this->poll($olt);
        $a = $this->onu('HWTC0000AA01');
        $this->assertSame(1, OnuSignal::where('onu_id', $a->id)->count());

        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', true, -2130);
        $this->poll($olt, 15); // সামান্য বদল, এখনো ঘণ্টা হয়নি
        $this->assertSame(1, OnuSignal::where('onu_id', $a->id)->count());
        $this->assertSame(-21.3, $a->refresh()->rx_power);
        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', true, -2350);
        $this->poll($olt, 15); // ১ dB এর বেশি
        $this->assertSame(2, OnuSignal::where('onu_id', $a->id)->count());

        // বন্ধ হলে শেষ জানা সিগন্যাল থাকে
        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', false, cause: 1);
        $this->poll($olt, 15);
        $a->refresh();
        $this->assertSame(['los', -23.5, '10:30', '10:45'], [$a->status, $a->rx_power, $a->signal_at->format('H:i'), $a->status_since->format('H:i')]);
        $this->getJson(self::API."/network/onus/{$a->id}?days=1")->assertOk()->assertJsonCount(3, 'data.history')->assertJsonPath('data.history.2', ['at' => $a->status_since->toIso8601String(), 'status' => 'los', 'rx' => null, 'olt_rx' => null]);

        // পড়া মাঝপথে ব্যর্থ বা খালি এলে তালিকা মোছা যাবে না
        $this->fake->broken = ['1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15'];
        $this->poll($olt, 15);
        $this->assertSame([2, 'online'], [Onu::present()->count(), $olt->status]);
        $this->assertNotNull($olt->onu_error);
        $this->fake->broken = ['1.3.6.1.4.1.2011.6.128.1.1.2.51']; // শুধু সিগন্যাল পড়া যাচ্ছে না
        $this->poll($olt, 15);
        $this->assertStringContainsString('rx', $olt->onu_error);
        $this->assertSame(-22.0, $this->onu('HWTC0000AA02')->rx_power);
        $this->fake->broken = [];

        // অন্য পোর্টে সরালেও একই ONU; তালিকা থেকে বাদ গেলে removed
        $keep = $this->fake->data[self::HOST];
        $this->fake->data[self::HOST] = array_filter($keep, fn ($k) => ! str_starts_with($k, '1.3.6.1.4.1.2011'), ARRAY_FILTER_USE_KEY);
        $this->fake->huawei(self::HOST, self::PON + 256, 9, 'HWTC0000AA01', true, -2000);
        $this->poll($olt, 15);
        $this->assertSame([$a->id, 'GPON 0/1/1', 9], [$a->refresh()->id, $a->port, $a->onu_no]);
        $this->assertNotNull($this->onu('HWTC0000AA02')->removed_at);
        $this->assertSame([1, 1], [$olt->onu_total, $olt->onu_online]);
        $this->getJson(self::API.'/network/onus?filter[state]=removed')->assertJsonPath('meta.total', 1);

        $this->travel(100)->days();
        $this->artisan('devices:prune')->assertSuccessful();
        $this->assertSame([0, 1], [OnuSignal::count(), Onu::count()]);
    }

    public function test_onus_find_their_customer_by_stock_serial_name_or_by_hand(): void
    {
        $olt = $this->olt();
        $karim = $this->service('karim');
        $rahim = $this->service('rahim', '01711000002');
        $product = Product::create(['name' => 'ONU', 'unit' => 'pcs', 'track_serial' => true, 'device_type' => 'onu']);
        // বাক্সে সিরিয়াল পুরো হেক্সে লেখা ছিল
        $serial = InventorySerial::create(['product_id' => $product->id, 'serial' => '485754430000AA01', 'status' => 'installed', 'customer_id' => $karim->customer_id]);
        $install = CustomerDevice::create(['customer_id' => $karim->customer_id, 'product_id' => $product->id, 'inventory_serial_id' => $serial->id, 'ownership' => 'free', 'status' => 'installed', 'installed_at' => now()]);
        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', true, -2100)->huawei(self::HOST, self::PON, 1, 'HWTC0000AA02', true, -2800, name: 'RAHIM')->huawei(self::HOST, self::PON, 2, 'HWTC0000AA03', true, -2200);
        $this->poll($olt);
        $links = fn () => Onu::orderBy('serial')->get()->map(fn ($o) => [$o->customer_service_id, $o->link_source])->all();
        $this->assertSame([[$karim->id, 'inventory'], [$rahim->id, 'name'], [null, null]], $links());
        $this->assertSame($serial->id, $this->onu('HWTC0000AA01')->inventory_serial_id);

        // সাহায্যকারী: সিগন্যালের বাংলা নাম আর এই কানেকশনের এখনকার ONU
        $this->assertSame(['ভালো', 'দুর্বল', 'খারাপ', null], array_map(fn ($rx) => OltSettings::levelLabel($rx), [-21.0, -26.0, -28.0, null]));
        $rahimOnu = $this->onu('HWTC0000AA02');
        $this->assertSame([$rahimOnu->id], Onu::forService($rahim->id)->pluck('onus.id')->all());
        $rahimOnu->update(['removed_at' => now()]); // সরানো ONU বাদ
        $this->assertSame(0, Onu::forService($rahim->id)->count());
        $rahimOnu->update(['removed_at' => null]);

        // প্রোফাইল ও স্টাফ অ্যাপে
        $this->getJson(self::API."/services/{$rahim->id}/onu")->assertOk()->assertJsonPath('data.onus.0.rx_power', -28)->assertJsonPath('data.onus.0.level', 'bad')->assertJsonPath('data.onus.0.device', 'OLT-1')->assertJsonCount(1, 'data.onus.0.history');
        $id = $this->onu('HWTC0000AA02')->id;
        $this->fake->huawei(self::HOST, self::PON, 1, 'HWTC0000AA02', true, -2450, name: 'RAHIM');
        $this->getJson(self::API."/services/{$rahim->id}/onu/{$id}/live")->assertOk()->assertJsonPath('data.rx_power', -24.5)->assertJsonPath('data.level', 'good')->assertJsonPath('data.status', 'online');
        $this->getJson(self::API."/services/{$karim->id}/onu/{$id}/live")->assertNotFound(); // অন্য কাস্টমারের ONU
        $this->login('field_staff', ['branch_id' => $this->branch->id]);
        $this->getJson("/api/v1/staff/customers/{$rahim->customer_id}")->assertOk()->assertJsonPath('data.services.0.onu.level', 'bad');
        $this->getJson("/api/v1/staff/services/{$rahim->id}/onu/{$id}/live")->assertOk()->assertJsonPath('data.rx_power', -24.5);
        $this->getJson(self::API.'/network/onus')->assertForbidden();

        // হাতে জোড়া ও খোলা: পরের পড়ায় বদলায় না
        $this->login('admin');
        $c = $this->onu('HWTC0000AA03');
        $this->putJson(self::API."/network/onus/{$c->id}/link", ['customer_service_id' => $karim->id])->assertOk()->assertJsonPath('data.customer.id', $karim->customer_id);
        $this->putJson(self::API."/network/onus/{$id}/link", ['customer_service_id' => null])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'onu_linked', 'auditable_id' => $c->id]);
        $install->update(['status' => 'returned']); // মাল ফেরত নিলে জোড়াও যায়
        $this->poll($olt, 15);
        $this->assertSame([[null, null], [null, 'none'], [$karim->id, 'manual']], $links());
        $this->putJson(self::API."/network/onus/{$id}/link", ['auto' => true])->assertOk()->assertJsonPath('data.link_source', 'name');

        // অন্য OLT তে সরালে হাতে জোড়া সাথে যায়
        $this->fake->device('10.0.1.2', 'OLT-2', [7 => ['GPON 0/0/0', true, 0, 0]])->huawei('10.0.1.2', 7, 1, 'HWTC0000AA03', true, -2100);
        $this->poll($second = $this->olt(['name' => 'OLT-2', 'host' => '10.0.1.2']));
        $this->assertSame($karim->id, Onu::where('network_device_id', $second->id)->value('customer_service_id'));
    }

    public function test_alerts_for_dead_olt_mass_drop_low_signal_and_watched_port(): void
    {
        $olt = $this->olt();
        $set = function (int $from, int $to, bool $up, int $cause = 1, int $rx = -2000) {
            for ($i = $from; $i <= $to; $i++) {
                $this->fake->huawei(self::HOST, self::PON, $i, sprintf('HWTC%08d', $i), $up, $up ? $rx : null, $cause);
            }
        };
        $active = fn () => Alert::active()->orderBy('type')->pluck('type')->all();
        $set(1, 8, true);
        $this->poll($olt);
        $set(1, 2, false);
        $this->poll($olt, 15); // দুজনের কারেন্ট গেছে: স্বাভাবিক
        $this->assertSame([], $active());
        $set(3, 8, false);
        $this->poll($olt, 15);
        $this->assertSame(['pon_down'], $active());
        $this->assertStringContainsString('একসাথে 6 টা ONU বন্ধ (6 টা চালু ছিল)। ফাইবার', Alert::active()->first()->message);
        $this->poll($olt, 15); // এখনো বন্ধ: একই অ্যালার্ট
        $this->assertSame([1, ['pon_down']], [Alert::count(), $active()]);
        $set(3, 8, true, rx: -2900);
        $this->poll($olt, 15);
        $this->assertSame(['onu_low_signal'], $active());
        $this->putJson(self::API.'/network/olt-settings', ['device_minutes' => 5, 'onu_minutes' => 15, 'signal_good' => -26, 'signal_bad' => -30, 'mass_down' => 5, 'signal_alert' => true, 'history_days' => 90])->assertOk();
        $this->poll($olt, 15);
        $this->assertSame([], $active());
        $this->putJson(self::API.'/network/olt-settings', ['device_minutes' => 5, 'onu_minutes' => 15, 'signal_good' => -28, 'signal_bad' => -27, 'mass_down' => 5, 'signal_alert' => true, 'history_days' => 90])->assertJsonValidationErrorFor('signal_bad', 'errors');

        // নজরে রাখা পোর্ট
        $port = NetworkPort::where('if_index', 5)->first();
        $this->putJson(self::API."/network/devices/{$olt->id}/ports/{$port->id}", ['watch' => true])->assertOk();
        $this->fake->put(self::HOST, ['1.3.6.1.2.1.2.2.1.8.5' => 2]);
        $this->poll($olt, 5);
        $this->assertSame(['port_down'], $active());
        $this->fake->put(self::HOST, ['1.3.6.1.2.1.2.2.1.8.5' => 1]);
        $this->poll($olt, 5);
        $this->assertSame([], $active());

        // একবার সাড়া না দিলে নয়, দুবারে
        $this->fake->dead = [self::HOST];
        $this->assertFalse($this->poll($olt, 5));
        $this->assertSame(['online', []], [$olt->status, $active()]);
        $this->poll($olt, 5);
        $this->assertSame(['offline', ['device_offline']], [$olt->status, $active()]);
        $this->getJson(self::API.'/dashboard')->assertJsonFragment(['key' => 'olts_down', 'count' => 1, 'to' => '/studio/network/olt'])->assertJsonPath('data.olts.down', 1);
        $this->deleteJson(self::API."/network/devices/{$olt->id}")->assertOk();
        $this->assertSame([[], 0, 0], [$active(), Onu::count(), NetworkPort::count()]);
    }

    public function test_reboot_custom_profile_tools_schedule_and_permissions(): void
    {
        $olt = $this->olt(['profile' => 'vsol_epon', 'write_community' => 'private']);
        $this->fake->huawei(self::HOST, self::PON, 0, 'HWTC0000AA01', true, -2100);
        $this->poll($olt); // ভুল ব্র্যান্ড
        $this->assertStringContainsString('কোনো ONU পাওয়া যায়নি', $olt->onu_error);
        $this->getJson(self::API."/network/devices/{$olt->id}/probe")->assertOk()->assertJsonPath('data.0.field', 'mac')->assertJsonPath('data.0.rows', []);

        // নিজের বসানো ঘর
        $hw = OnuProfiles::all()['huawei_gpon'];
        $custom = ['index' => 'if_onu', 'fields' => ['serial' => $hw['fields']['serial'], 'status' => $hw['fields']['status'], 'rx' => ['oid' => "1.9.9, {$hw['fields']['rx']['oid']}", 'mul' => '0.01']], 'reboot' => $hw['reboot']];
        $body = $olt->only(['type', 'name', 'host', 'snmp_port', 'snmp_version']) + ['profile' => 'custom', 'profile_custom' => $custom];
        $this->putJson(self::API."/network/devices/{$olt->id}", ['profile_custom' => ['fields' => ['rx' => ['oid' => 'abc']]] + $custom] + $body)->assertJsonValidationErrorFor('profile_custom.fields.rx.oid', 'errors');
        $this->putJson(self::API."/network/devices/{$olt->id}", $body)->assertOk()->assertJsonPath('data.can_reboot', true);
        $onu = $this->onu('HWTC0000AA01');
        $this->assertSame([-21.0, 'public', 'private'], [$onu->rx_power, $olt->refresh()->community, $olt->write_community]);
        $this->getJson(self::API."/network/devices/{$olt->id}/probe")->assertJsonPath('data.0.rows.0', ['index' => self::PON.'.0', 'raw' => 'hex 48 57 54 43 00 00 aa 01', 'value' => 'HWTC0000AA01']);
        $this->postJson(self::API."/network/devices/{$olt->id}/walk", ['oid' => '1.3.6.1.2.1.1'])->assertOk()->assertJsonCount(3, 'data');
        $this->postJson(self::API."/network/devices/{$olt->id}/walk", ['oid' => 'x; ls'])->assertStatus(422);

        // রিবুট
        $this->postJson(self::API."/network/onus/{$onu->id}/reboot")->assertOk();
        $this->assertSame([[self::HOST, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.2.{$onu->snmp_index}", 1, 'private']], $this->fake->sets);
        $this->assertDatabaseHas('audit_logs', ['action' => 'onu_reboot', 'auditable_id' => $onu->id]);
        $job = new RebootOnu($onu->id);
        $this->travel(11)->minutes();
        $this->app->call([$job, 'handle']); // অনেকক্ষণ আটকে থাকা কমান্ড আর চলে না
        $this->assertCount(1, $this->fake->sets);
        $this->putJson(self::API."/network/devices/{$olt->id}", ['clear_write' => true] + $body)->assertOk();
        $this->postJson(self::API."/network/onus/{$onu->id}/reboot")->assertStatus(409);

        // MAC টেবিল
        $this->fake->put(self::HOST, ['1.3.6.1.2.1.17.7.1.2.2.1.2.100.170.187.204.0.17.34' => 3, '1.3.6.1.2.1.17.1.4.1.2.3' => 5]);
        $this->getJson(self::API."/network/devices/{$olt->id}/macs")->assertOk()->assertJsonPath('data.rows', [['mac' => 'AA:BB:CC:00:11:22', 'vlan' => 100, 'port' => 'ethernet0/9/0']]);

        // সময় না হলে আবার পড়া হয় না
        $checked = $olt->refresh()->last_checked_at;
        $this->travel(2)->minutes();
        $this->artisan('devices:poll');
        $this->assertEquals($checked, $olt->refresh()->last_checked_at);
        $this->travel(4)->minutes();
        $this->artisan('devices:poll');
        $this->assertTrue($olt->refresh()->last_checked_at->gt($checked));

        // switch এ ONU পড়া হয় না; ব্রাঞ্চের ইউজার অন্য ব্রাঞ্চের ডিভাইস দেখে না
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $this->fake->device('10.0.1.9', 'SW-1', [1 => ['GigabitEthernet0/1', true, 0, 0], 2 => ['Vlan10', true, 0, 0]]);
        $switch = NetworkDevice::create(['type' => 'switch', 'name' => 'SW-1', 'host' => '10.0.1.9', 'community' => 'public', 'branch_id' => $other->id])->refresh();
        $this->poll($switch);
        $this->assertSame(['GigabitEthernet0/1'], $switch->ports()->pluck('name')->all());
        $this->getJson(self::API.'/network/devices?kind=switch')->assertJsonCount(1, 'data')->assertJsonPath('data.0.ports_up', 1);
        $this->login('support', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/network/devices?kind=switch')->assertJsonCount(0, 'data');
        $this->getJson(self::API."/network/devices/{$switch->id}/ports")->assertNotFound();
        $this->getJson(self::API.'/network/onus')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson(self::API."/network/onus/{$onu->id}/reboot")->assertForbidden();
        $this->postJson(self::API.'/network/devices', $body)->assertForbidden();
    }

    /** আসল UDP তে, নকল ডিভাইসের সাথে */
    public function test_snmp_client_speaks_the_real_protocol(): void
    {
        // বইয়ের পরিচিত বার্তা: v1, public, sysDescr.0
        $this->assertSame('302602010004067075626c6963a019020101020100020100300e300c06082b060102010101000500', bin2hex(Ber::message('1', 'public', Ber::GET, 1, [['1.3.6.1.2.1.1.1.0', Ber::NULL, null]])));
        foreach ([0, 127, 128, -1, -129, 65535, 2147483647, -2147483648, 5000000000] as $n) {
            $this->assertSame([['1.3.6.1.4.1.37950.4194304000', Ber::INTEGER, $n]], Ber::parse(Ber::message('2c', 'x', Ber::RESPONSE, 9, [['1.3.6.1.4.1.37950.4194304000', Ber::INTEGER, $n]]))['binds']);
        }

        $rows = ['1.3.6.1.2.1.1.1.0' => 'SIM OLT', '1.3.6.1.4.1.9.2.1' => 'hex:4857544300ff00aa', '1.3.6.1.4.1.9.3.1' => -2134];
        for ($i = 1; $i <= 95; $i++) {
            $rows["1.3.6.1.4.1.9.1.{$i}"] = $i * 100;
        }
        $file = tempnam(sys_get_temp_dir(), 'snmp');
        file_put_contents($file, json_encode($rows));
        foreach ([[], ['nobulk']] as $n => $flags) {
            $port = random_int(20000, 60000);
            $process = proc_open([PHP_BINARY, base_path('tests/Support/snmp-simulator.php'), (string) $port, $file, ...$flags], [1 => ['pipe', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']], $pipes);
            try {
                $this->assertSame("ready\n", fgets($pipes[1]));
                foreach (['1', '2c'] as $version) {
                    $client = new UdpSnmpClient('127.0.0.1', $port, $version, 'public', 0.4);
                    $this->assertSame(['1.3.6.1.2.1.1.1.0' => 'SIM OLT', '1.3.6.1.9.9' => null], $client->get(['1.3.6.1.2.1.1.1.0', '1.3.6.1.9.9']));
                    $this->assertSame(hex2bin('4857544300ff00aa'), $client->get(['1.3.6.1.4.1.9.2.1'])['1.3.6.1.4.1.9.2.1']);
                    $all = $client->walk('1.3.6.1.4.1.9.1');
                    $this->assertSame([95, 9500], [count($all), end($all)], "v{$version} ".implode($flags));
                    $this->assertCount(7, $client->walk('1.3.6.1.4.1.9.1', 7));
                    $this->assertSame(['1.3.6.1.4.1.9.3.1' => -2134], $client->walk('1.3.6.1.4.1.9.3'));
                    $this->assertSame([], $client->walk('1.3.6.1.4.1.10'));
                    $client->close();
                }
                if ($n === 0) {
                    $writer = new UdpSnmpClient('127.0.0.1', $port, '2c', 'private', 0.5);
                    $writer->setInteger('1.3.6.1.4.1.9.3.1', 1);
                    $this->assertSame("set 1.3.6.1.4.1.9.3.1 = 1\n", fgets($pipes[1]));
                    try {
                        (new UdpSnmpClient('127.0.0.1', $port, '2c', 'wrong', 0.1))->get(['1.3.6.1.2.1.1.1.0']);
                        $this->fail('ভুল community তে উত্তর এসেছে');
                    } catch (SnmpUnreachable $e) {
                        $this->assertStringContainsString('community', $e->getMessage());
                    }
                }
            } finally {
                proc_terminate($process);
                proc_close($process);
            }
        }
        @unlink($file);
    }

    public function test_snmp_v3_users_over_the_real_protocol(): void
    {
        // RFC 3414 A.3 এর উদাহরণ
        $engine = hex2bin('000000000000000000000002');
        $this->assertSame('526f5eed9fcce26f8964c2930787d82b', bin2hex(Usm::key('md5', 'maplesyrup', $engine)));
        $this->assertSame('6695febc9288e36282235fc7151f128497b38f3f', bin2hex(Usm::key('sha1', 'maplesyrup', $engine)));

        $file = tempnam(sys_get_temp_dir(), 'snmp');
        file_put_contents($file, json_encode(['1.3.6.1.2.1.1.1.0' => 'SIM OLT', '1.3.6.1.2.1.1.5.0' => 'OLT-V3', '1.3.6.1.4.1.9.1.1' => 7, '1.3.6.1.4.1.9.1.2' => 8]));
        foreach ([[null, null], ['md5', null], ['md5', 'des'], ['sha', 'aes'], ['sha256', 'aes']] as [$auth, $priv]) {
            $port = random_int(20000, 60000);
            $flag = 'v3=isp:'.($auth ? "{$auth}:auth-pass" : ':').':'.($priv ? "{$priv}:priv-pass" : ':');
            $process = proc_open([PHP_BINARY, base_path('tests/Support/snmp-simulator.php'), (string) $port, $file, $flag], [1 => ['pipe', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']], $pipes);
            try {
                $this->assertSame("ready\n", fgets($pipes[1]));
                $config = ['user' => 'isp', 'auth' => $auth, 'auth_key' => 'auth-pass', 'priv' => $priv, 'priv_key' => 'priv-pass'];
                $open = fn (array $change = []) => new UdpSnmpClient('127.0.0.1', $port, '3', '', 0.5, $change + $config);
                $client = $open();
                $this->assertSame(['1.3.6.1.2.1.1.1.0' => 'SIM OLT', '1.3.6.1.9.9' => null], $client->get(['1.3.6.1.2.1.1.1.0', '1.3.6.1.9.9']));
                $this->assertSame([7, 8], array_values($client->walk('1.3.6.1.4.1.9.1')));
                $open()->setInteger('1.3.6.1.4.1.9.1.1', 5);
                $this->assertSame("set 1.3.6.1.4.1.9.1.1 = 5\n", fgets($pipes[1]));
                $wrong = ['এই নামে' => ['user' => 'nobody']] + ($auth ? ['auth পাসওয়ার্ড' => ['auth_key' => 'wrong-pass']] : []) + ($priv ? ['privacy পাসওয়ার্ড' => ['priv_key' => 'wrong-pass'], 'চালু নেই' => ['priv' => null]] : []);
                foreach ($wrong as $reason => $change) {
                    try {
                        $open($change)->get(['1.3.6.1.2.1.1.1.0']);
                        $this->fail("{$reason}: ঢুকতে দিয়েছে");
                    } catch (SnmpException $e) {
                        $this->assertStringContainsString($reason, $e->getMessage());
                    }
                }
                if ($priv === 'aes' && $auth === 'sha') { // ফর্ম থেকে; পাসওয়ার্ড কোথাও ফেরত আসে না
                    $this->app->instance(SnmpConnector::class, new SnmpConnector);
                    $v3 = ['user' => 'isp', 'auth' => 'sha', 'auth_key' => 'auth-pass', 'priv' => 'aes', 'priv_key' => 'priv-pass', 'write' => true];
                    $body = ['type' => 'switch', 'name' => 'SW', 'host' => '127.0.0.1', 'snmp_port' => $port, 'snmp_version' => '3', 'snmp_v3' => $v3];
                    $this->postJson(self::API.'/network/devices/test', $body)->assertOk()->assertJsonPath('data.name', 'OLT-V3');
                    $this->postJson(self::API.'/network/devices', ['snmp_v3' => ['auth_key' => null] + $v3] + $body)->assertJsonValidationErrors('snmp_v3.auth_key');
                    $this->postJson(self::API.'/network/devices', ['snmp_v3' => ['auth' => null] + $v3] + $body)->assertJsonValidationErrors('snmp_v3.auth');
                    $this->postJson(self::API.'/network/devices', ['snmp_v3' => null] + $body)->assertStatus(422);
                    $res = $this->postJson(self::API.'/network/devices', $body)->assertCreated()->assertJsonPath('data.snmp_v3', ['user' => 'isp', 'auth' => 'sha', 'priv' => 'aes', 'write' => true])->assertJsonPath('data.has_write', true);
                    $this->assertStringNotContainsString('-pass', $res->getContent());
                    $device = NetworkDevice::findOrFail($res->json('data.id'));
                    $this->assertStringNotContainsString('auth-pass', (string) DB::table('network_devices')->value('snmp_v3'));
                    $this->assertStringNotContainsString('auth-pass', AuditLog::all()->toJson());
                    // পাসওয়ার্ড ফাঁকা রাখলে আগেরটাই থাকে
                    $keep = ['snmp_v3' => ['user' => 'isp', 'auth' => 'sha', 'priv' => 'aes'], 'name' => 'SW2'] + $body;
                    $this->putJson(self::API."/network/devices/{$device->id}", $keep)->assertOk()->assertJsonPath('data.has_write', false);
                    $this->assertSame(['auth-pass', 'priv-pass'], [$device->refresh()->snmp_v3['auth_key'], $device->snmp_v3['priv_key']]);
                    // v2c তে ফিরতে community লাগে
                    $this->putJson(self::API."/network/devices/{$device->id}", ['snmp_version' => '2c'] + $body)->assertJsonValidationErrors('community');
                    $this->putJson(self::API."/network/devices/{$device->id}", ['snmp_version' => '2c', 'community' => 'public'] + $body)->assertOk()->assertJsonPath('data.snmp_v3', null);
                }
            } finally {
                proc_terminate($process);
                proc_close($process);
            }
        }
        @unlink($file);
    }

    public function test_a_trap_makes_the_device_be_read_at_once(): void
    {
        Queue::fake();
        $olt = $this->olt(['host' => '10.9.0.1']);
        $this->olt(['host' => '10.9.0.2', 'is_active' => false]);
        $listener = new TrapListener;
        $listener->reload();
        $bind = [['1.3.6.1.6.3.1.1.4.1.0', Ber::OID, '1.3.6.1.6.3.1.1.5.3']];
        $trap = Ber::message('2c', 'public', 0xA7, 5, $bind);
        foreach ([[$trap, '10.9.0.9'], [$trap, '10.9.0.2'], ['<34>syslog', '10.9.0.1']] as [$packet, $from]) {
            $this->assertNull($listener->receive($packet, $from));
        }
        $listener->dispatch();
        Queue::assertNothingPushed();
        $this->assertNull($olt->refresh()->last_trap_at);

        $this->assertNull($listener->receive($trap, '10.9.0.1'));
        $this->assertNull($listener->receive($trap, '10.9.0.1'));
        $listener->dispatch();
        Queue::assertPushed(PollDevice::class, fn ($job) => $job->deviceId === $olt->id && $job->full);
        $this->assertNotNull($olt->refresh()->last_trap_at);

        // INFORM এ জবাব যায়; এক মিনিটের মধ্যে আবার পড়া হয় না, কিন্তু খবরটা হারায় না
        $reply = Ber::parse($listener->receive(Ber::message('2c', 'public', Ber::INFORM, 6, $bind), '10.9.0.1'));
        $this->assertSame([Ber::RESPONSE, 6], [$reply['pdu'], $reply['id']]);
        $listener->dispatch();
        Queue::assertPushed(PollDevice::class, 1);
        $this->travel(1201)->seconds(); // আগের Job এর unique lock (নকল queue তে Job শেষ হয় না)
        $listener->dispatch();
        Queue::assertPushed(PollDevice::class, 2);

        $this->artisan('devices:traps', ['--seconds' => 1])->expectsOutputToContain('বন্ধ আছে')->assertSuccessful();
        $settings = $this->getJson(self::API.'/network/olt-settings')->json('data');
        $port = random_int(20000, 60000);
        $this->putJson(self::API.'/network/olt-settings', ['traps' => true, 'trap_port' => $port] + $settings)->assertOk()->assertJsonPath('data.traps', true);
        $this->artisan('devices:traps', ['--host' => '127.0.0.1', '--seconds' => 1])->expectsOutputToContain((string) $port)->assertSuccessful();
    }
}
