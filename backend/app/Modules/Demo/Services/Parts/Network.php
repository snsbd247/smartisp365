<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Btrc\Models\LogLookup;
use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Models\NatPlan;
use App\Modules\Btrc\Services\ArchiveService;
use App\Modules\Btrc\Services\LookupService;
use App\Modules\Btrc\Services\SourceService;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\FiberCore;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Models\Splitter;
use App\Modules\Gis\Services\FiberService;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\HotspotVoucherBatch;
use App\Modules\Network\Models\IpPool;
use App\Modules\Network\Services\VoucherService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Hotspot ভাউচার, OLT/ONU/switch, ফাইবার ম্যাপ, সেশন, ব্যবহার, IP, BTRC লগ, NOC ও অ্যালার্ট। সব ডিভাইস কাল্পনিক। */
final class Network
{
    private const BOX = 8;

    public function __construct(private DemoWorld $w, private VoucherService $vouchers, private FiberService $fiber, private SourceService $sources, private ArchiveService $archives, private LookupService $lookups, private CustomerRegistrar $registrar) {}

    public function build(): void
    {
        $w = $this->w;
        $w->on($w->start->copy()->addDays(5)->setTime(13, 0), fn () => $this->batch('hot7', 60, 'S7'));
        $w->on($w->start->copy()->addDays(6)->setTime(13, 0), fn () => $this->batch('hot1', 100, 'D1'));
        $w->daily('20:40', fn ($at) => $this->sellVouchers($at));
        // বাকি নেটওয়ার্ক শেষ অবস্থার ওপর দাঁড়ায়, তাই একদম শেষে
        $w->on($w->now, fn () => $this->finish());
    }

    // ── Hotspot ─────────────────────────────────────────

    private function batch(string $package, int $quantity, string $prefix): void
    {
        $this->w->things["batch.{$package}"] = $this->vouchers->generate(['package_id' => $this->w->things["package.{$package}"]->id, 'router_id' => $this->w->things['router.2']->id, 'quantity' => $quantity, 'prefix' => $prefix], $this->w->admin->id);
    }

    private function sellVouchers(Carbon $at): void
    {
        foreach (['hot7' => 18, 'hot1' => 35] as $key => $chance) {
            /** @var HotspotVoucherBatch|null $batch */
            $batch = $this->w->things["batch.{$key}"] ?? null;
            if (! $batch || ! $this->w->chance($chance) || HotspotVoucher::where('batch_id', $batch->id)->where('status', 'unused')->count() < 12) {
                continue;
            }
            $sale = $this->vouchers->sell(['batch_id' => $batch->id, 'quantity' => mt_rand(1, 3), 'method' => 'cash', 'money_account_id' => $this->w->money('cash')->id, 'buyer_name' => $this->w->pick([null, 'দোকান: মায়ের দোয়া', 'পথচারী'])], $this->w->users['support']->id);
            if ($key === 'hot1' && $this->w->chance(45)) { // ওয়েবসাইট থেকে কেনা: কাস্টমার আইডিসহ
                $sale->update($this->buyer());
            }
            foreach (HotspotVoucher::where('sale_id', $sale->id)->get() as $v) {
                if (! $this->w->chance(85)) {
                    continue;
                }
                $on = $at->copy()->addMinutes(mt_rand(2, 200));
                $off = $on->copy()->addDays($key === 'hot7' ? 7 : 1);
                $on->lte($this->w->now) && $v->forceFill(['status' => $off->lt($this->w->now) ? 'expired' : 'active', 'activated_at' => $on, 'expires_at' => $off, 'mac_address' => $this->w->mac('5E:21:0A')])->saveQuietly();
            }
        }
    }

    /** @return array<string, mixed> */
    private function buyer(): array
    {
        [$n, $name] = $this->w->pick([[901, 'সোহান মিয়া'], [902, 'তানিয়া আক্তার'], [903, 'রাকিব হাসান'], [904, 'মিম খাতুন']]);
        $new = ! isset($this->w->things["hotspot.{$n}"]);
        $customer = $this->w->things["hotspot.{$n}"] ??= $this->registrar->create(['name' => $name, 'mobile' => $this->w->mobile($n), 'branch_id' => $this->w->things['router.2']->branch_id,
            'status' => 'hotspot', 'connection_date' => today()]);

        return ['customer_id' => $customer->id, 'new_customer' => $new, 'buyer_name' => $name, 'buyer_mobile' => $customer->mobile];
    }

    // ── শেষ অবস্থা ────────────────────────────────────────

    private function finish(): void
    {
        $services = CustomerService::withoutGlobalScopes()->with(['customer' => fn ($q) => $q->withoutGlobalScopes(), 'package'])->whereIn('status', ['active', 'suspended'])->whereHas('customer', fn ($q) => $q->withoutGlobalScopes()->where('status', '!=', 'left'))->orderBy('id')->get();
        $this->pools();
        $online = $this->sessions($services);
        $this->usage($services);
        $this->devices($services, $online);
        $this->logs($services);
        $this->noc(count($online), $services->count());
        $this->traffic();
        $this->alerts();
        DB::table('customer_services')->whereNotNull('router_id')->where('sync_status', 'pending')->update(['sync_status' => 'synced', 'last_synced_at' => now()]);
        DB::table('hotspot_vouchers')->where('sync_status', 'pending')->update(['sync_status' => 'synced']);
    }

    /** প্রতিটা রাউটারের ইন্টারফেস ও তাদের RX/TX ইতিহাস: ১ মিনিট ৩ ঘণ্টা, ৫ মিনিট ১ দিন, ১ ঘণ্টা ৭ দিন */
    private function traffic(): void
    {
        $w = $this->w;
        $plan = [ // নাম, ধরন, লিংক স্পিড, দিনের ব্যস্ত সময়ের গড় ডাউনলোড (bps)
            ['ether1-uplink', 'ether', 1000, 620_000_000],
            ['sfp-sfpplus1', 'ether', 10000, 940_000_000],
            ['bridge-lan', 'bridge', 1000, 540_000_000],
        ];
        foreach ([0, 1, 2] as $r) {
            $router = $w->things["router.{$r}"];
            foreach ($plan as [$name, $type, $speed, $busy]) {
                $peak = (int) ($busy * (1 - 0.18 * $r));
                $id = DB::table('router_interfaces')->insertGetId(['router_id' => $router->id, 'name' => $name, 'type' => $type, 'enabled' => true, 'running' => true,
                    'speed_mbps' => $speed, 'watch' => true, 'rx_byte' => mt_rand(900, 9000) * 1_000_000_000, 'tx_byte' => mt_rand(200, 2000) * 1_000_000_000,
                    'in_bps' => $this->bps($w->now, $peak), 'out_bps' => (int) ($this->bps($w->now, $peak) / 6), 'counted_at' => $w->now, 'seen_at' => $w->now]);
                $this->samples($id, $peak);
            }
        }
    }

    /** দিনের সময় অনুযায়ী গতি: রাতে কম, সন্ধ্যায় সবচেয়ে বেশি */
    private function bps(Carbon $at, int $peak): int
    {
        $hour = $at->hour + $at->minute / 60;
        $share = 0.18 + 0.82 * max(0.0, sin((($hour - 4) / 24) * M_PI) ** 3);

        return max(0, (int) ($peak * $share * (mt_rand(85, 115) / 100)));
    }

    private function samples(int $interfaceId, int $peak): void
    {
        $w = $this->w;
        $rows = [];
        foreach ([[60, 180], [300, 288], [3600, 168]] as [$step, $count]) {
            $end = $w->now->copy()->startOfMinute();
            for ($i = 1; $i <= $count; $i++) {
                $at = $end->copy()->subSeconds($step * $i);
                $in = $this->bps($at, $peak);
                $out = (int) ($in / mt_rand(5, 8));
                $spread = $step === 60 ? 1.0 : ($step === 300 ? 1.35 : 1.9); // বড় ধাপে চূড়া বেশি
                $rows[] = ['router_interface_id' => $interfaceId, 'step' => $step, 'at' => $at,
                    'in_avg' => $in, 'out_avg' => $out, 'in_max' => (int) ($in * $spread), 'out_max' => (int) ($out * $spread),
                    'in_min' => (int) ($in / $spread), 'out_min' => (int) ($out / $spread)];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('router_traffic_samples')->insert($chunk);
        }
    }

    private function pools(): void
    {
        foreach ([[0, 'PPPoE সাভার', '10.10.0.0/22', 'pppoe', '10.10.0.1'], [0, 'স্ট্যাটিক সাভার', '10.20.5.0/24', 'static', '10.20.5.1'], [0, 'কলোনি DHCP', '10.20.6.0/24', 'dhcp', '10.20.6.1'], [0, 'Public IP', '203.0.113.0/28', 'public', '203.0.113.1'],
            [1, 'PPPoE আশুলিয়া', '10.11.0.0/22', 'pppoe', '10.11.0.1'], [1, 'স্ট্যাটিক আশুলিয়া', '10.21.5.0/24', 'static', '10.21.5.1']] as [$r, $name, $cidr, $type, $gateway]) {
            IpPool::create(['router_id' => $this->w->things["router.{$r}"]->id, 'name' => $name, 'cidr' => $cidr, 'type' => $type, 'gateway' => $gateway]);
        }
        // আশুলিয়ায় পোর্ট ভাগ করা NAT (আলাদা NAT লগ লাগে না), সাভারে সাধারণ NAT ও তার লগ
        NatPlan::create(['router_id' => $this->w->things['router.1']->id, 'name' => 'আশুলিয়া NAT', 'private_from' => '10.11.0.2', 'private_to' => '10.11.0.201', 'public_from' => '203.0.113.6', 'public_to' => '203.0.113.9', 'port_from' => 1024, 'port_to' => 65535,
            'ports_per_user' => 1000, 'out_interface' => 'sfp-sfpplus1', 'active_from' => $this->w->start->copy()->addDays(2)]);
    }

    /** এক মাসের সেশন; শেষটা এখনো চলছে @return array<int, string> service id => IP */
    private function sessions(Collection $services): array
    {
        $w = $this->w;
        $from = max($w->start, $w->now->copy()->subDays(30));
        $online = $rows = $ips = [];
        foreach ($services as $n => $s) {
            $branch = $s->router_id === $w->things['router.1']->id ? 1 : 0;
            $ip = $s->ip_address ?? "10.1{$branch}.".intdiv($n, 200).'.'.(2 + $n % 200);
            $up = $s->status === 'active' && $n % 9 !== 5;
            $at = $from->copy()->max($s->created_at)->addMinutes(mt_rand(3, 300));
            $speed = $s->package->download_kbps * 128;
            while ($at->lt($w->now)) {
                $end = $at->copy()->addMinutes(mt_rand(500, 5200));
                $last = $end->gte($w->now->copy()->subMinutes(30));
                $ended = $last ? ($up ? null : $w->now->copy()->subMinutes(mt_rand(30, 900))->max($at->copy()->addMinutes(5))) : $end;
                $down = (int) ($speed * $at->diffInSeconds($ended ?? $w->now) * mt_rand(3, 9) / 100);
                $rows[] = ['router_id' => $s->router_id, 'customer_service_id' => $s->id, 'hotspot_voucher_id' => null, 'type' => $s->connection_type, 'name' => $s->username ?? $s->mac_address, 'ip' => $ip, 'mac' => $s->mac_address, 'session_key' => '0x'.dechex(mt_rand(0x81000000, 0x81FFFFFF)),
                    'started_at' => $at->copy(), 'last_seen_at' => $ended ?? $w->now, 'ended_at' => $ended, 'bytes_up' => (int) ($down * 0.12), 'bytes_down' => $down, 'counter_up' => (int) ($down * 0.12), 'counter_down' => $down];
                $ips[] = ['customer_service_id' => $s->id, 'ip_address' => $ip, 'mac_address' => $s->mac_address, 'source' => $s->connection_type, 'assigned_from' => $at->copy(), 'assigned_to' => $ended];
                if ($last) {
                    break;
                }
                $at = $end->addMinutes(mt_rand(1, 45));
            }
            $seen = $up ? $w->now : $w->now->copy()->subHours(mt_rand(1, 40));
            CustomerService::withoutGlobalScopes()->whereKey($s->id)->toBase()->update(['is_online' => $up, 'last_online_at' => $seen, 'last_ip' => $ip, 'last_mac' => $s->mac_address]);
            $up && $online[$s->id] = $ip;
        }
        foreach (HotspotVoucher::where('status', 'active')->get() as $k => $v) {
            $rows[] = ['router_id' => $v->router_id, 'customer_service_id' => null, 'hotspot_voucher_id' => $v->id, 'type' => 'hotspot', 'name' => $v->code, 'ip' => '10.30.0.'.(10 + $k), 'mac' => $v->mac_address, 'session_key' => '*'.dechex(mt_rand(1, 65000)), 'started_at' => $w->now->copy()->subMinutes(mt_rand(10, 160)),
                'last_seen_at' => $w->now, 'ended_at' => null, 'bytes_up' => mt_rand(5, 40) * 1000000, 'bytes_down' => mt_rand(60, 600) * 1000000, 'counter_up' => 0, 'counter_down' => 0];
        }
        $this->insert('network_sessions', $rows);
        $this->insert('ip_assignments', $ips);
        foreach ([0, 1, 2] as $r) {
            $id = $w->things["router.{$r}"]->id;
            DB::table('routers')->where('id', $id)->update(['online_count' => DB::table('network_sessions')->where('router_id', $id)->whereNull('ended_at')->count()]);
        }

        return $online;
    }

    private function usage(Collection $services): void
    {
        $rows = [];
        foreach ($services as $s) {
            $base = $s->package->download_kbps / 1000 * 0.35; // GB
            $until = $s->status === 'suspended' ? $s->expiry_at : $this->w->now;
            for ($day = $s->created_at->copy()->startOfDay(); $day->lte($until); $day->addDay()) {
                $down = (int) ($base * mt_rand(35, 170) / 100 * ($day->dayOfWeek >= 5 ? 1.3 : 1) * 1e9);
                $rows[] = ['customer_service_id' => $s->id, 'date' => $day->toDateString(), 'bytes_up' => (int) ($down * mt_rand(8, 16) / 100), 'bytes_down' => $down];
            }
        }
        $this->insert('service_usage_daily', $rows);
    }

    // ── OLT, ONU ও ফাইবার ম্যাপ ─────────────────────────────

    private function devices(Collection $services, array $online): void
    {
        $w = $this->w;
        $serials = DB::table('inventory_serials')->whereIn('id', $ids = Customers::onuSerials())->get(['id', 'serial', 'mac'])->keyBy('id');
        foreach ([['সাভার OLT', 20, 'huawei_gpon', 'Huawei MA5608T'], ['আশুলিয়া OLT', 21, 'bdcom_epon', 'BDCOM P3310C']] as $b => [$name, $host, $profile, $descr]) {
            $olt = NetworkDevice::create(['branch_id' => $w->things["branch.{$b}"]->id, 'type' => 'olt', 'name' => $name, 'host' => "192.0.2.{$host}", 'snmp_port' => 161, 'snmp_version' => '2c', 'community' => 'demo-only', 'profile' => $profile, 'is_active' => true, 'notes' => 'ডেমো ডিভাইস']);
            $w->things["olt.{$b}"] = $olt;
            $mine = $services->where('customer.branch_id', $w->things["branch.{$b}"]->id)->whereIn('connection_type', ['pppoe', 'dhcp', 'static'])->values();
            $points = $this->map($b, $olt, $mine);
            $rows = [];
            foreach ($mine as $n => $s) {
                $serial = $serials[$ids[$s->id] ?? 0] ?? null;
                $box = intdiv($n, self::BOX);
                $status = isset($online[$s->id]) || $s->status === 'suspended' ? 'online' : ['offline', 'los', 'dying_gasp'][$n % 3];
                $rx = $n % 14 === 6 ? -28.4 : ($n % 10 === 3 ? -26.1 : -mt_rand(178, 238) / 10);
                $seen = $status === 'online' ? $w->now : $w->now->copy()->subHours(mt_rand(1, 30));
                $rows[] = ['network_device_id' => $olt->id, 'ident' => $code = $serial->serial ?? 'HWTC'.strtoupper(sprintf('%08x', 0x6B000000 + $s->id)), 'snmp_index' => (4194304000 + $box * 256).'.'.$n, 'port' => $points[$box], 'onu_no' => $n % self::BOX + 1, 'serial' => $code, 'mac' => $serial->mac ?? null,
                    'name' => $s->username ?? $s->customer->code, 'model' => 'XPON-1GE', 'customer_service_id' => $s->id, 'inventory_serial_id' => $serial->id ?? null, 'link_source' => $serial ? 'inventory' : 'name', 'status' => $status, 'status_since' => $status === 'online' ? $w->now->copy()->subHours(mt_rand(5, 400)) : $seen,
                    'rx_power' => $rx, 'olt_rx_power' => $rx - 1.7, 'tx_power' => mt_rand(20, 28) / 10, 'temperature' => mt_rand(39, 55), 'distance_m' => 300 + $box * 420 + mt_rand(20, 200), 'signal_at' => $seen, 'last_online_at' => $seen, 'logged_at' => $seen, 'logged_rx' => $rx, 'created_at' => $s->created_at, 'updated_at' => $w->now];
            }
            foreach ([1, 2] as $x) { // কারও নামে জোড়া হয়নি এমন ONU
                $rows[] = ['network_device_id' => $olt->id, 'ident' => $code = "HWTC0000AA0{$x}", 'snmp_index' => "4194309999.{$x}", 'port' => $points[0], 'onu_no' => 20 + $x, 'serial' => $code, 'model' => 'XPON-1GE', 'status' => 'online', 'rx_power' => -21.5, 'signal_at' => $w->now, 'last_online_at' => $w->now, 'created_at' => $w->now->copy()->subDays($x), 'updated_at' => $w->now];
            }
            $this->insert('onus', $rows);
            $olt->forceFill(['status' => 'online', 'sys_name' => 'DEMO-OLT'.($b + 1), 'sys_descr' => $descr, 'uptime_seconds' => 5184000 + $b * 90000, 'onu_total' => count($rows), 'onu_online' => count(array_filter($rows, fn ($r) => $r['status'] === 'online')),
                'last_seen_at' => $w->now, 'last_checked_at' => $w->now, 'ports_at' => $w->now, 'onu_at' => $w->now])->saveQuietly();
            $ports = array_map(fn ($p) => [$p, 'PON', 2500, false], array_values(array_unique($points)));
            $this->ports($olt, [...$ports, ['0/19/0', 'আপলিংক', 10000, true], ['0/19/1', null, 1000, false, false]]);
        }
        foreach (Onu::whereNotNull('customer_service_id')->get() as $onu) {
            CustomerService::withoutGlobalScopes()->whereKey($onu->customer_service_id)->toBase()->update(['onu_id' => $onu->id]);
        }
        $signals = [];
        foreach (Onu::all() as $onu) {
            for ($at = $w->now->copy()->subDays(60)->max($onu->created_at); $at->lt($w->now); $at->addHours(30)) {
                $down = $w->chance(3);
                $signals[] = ['onu_id' => $onu->id, 'at' => $at->copy(), 'status' => $down ? 'los' : 'online', 'rx_power' => $down ? null : round($onu->rx_power + mt_rand(-6, 6) / 10, 2), 'olt_rx_power' => $down ? null : round($onu->rx_power - 1.7 + mt_rand(-5, 5) / 10, 2)];
            }
        }
        $this->insert('onu_signals', $signals);

        $switch = NetworkDevice::create(['branch_id' => $w->things['branch.0']->id, 'type' => 'switch', 'name' => 'সাভার কোর সুইচ', 'host' => '192.0.2.30', 'snmp_port' => 161, 'snmp_version' => '2c', 'community' => 'demo-only', 'is_active' => true, 'notes' => 'ডেমো ডিভাইস']);
        $switch->forceFill(['status' => 'online', 'sys_name' => 'DEMO-SW1', 'sys_descr' => 'Demo L3 Switch 24 SFP+', 'uptime_seconds' => 8640000, 'last_seen_at' => $w->now, 'last_checked_at' => $w->now, 'ports_at' => $w->now])->saveQuietly();
        $this->ports($switch, [['sfp1', 'IIG আপলিংক', 10000, true], ['sfp2', 'BDIX', 10000, true], ['sfp3', 'সাভার রাউটার', 10000, false], ['sfp4', 'সাভার OLT', 10000, false], ['sfp5', 'আশুলিয়া লিংক', 10000, false], ['sfp6', null, 10000, false, false]]);
        $off = NetworkDevice::create(['branch_id' => $w->things['branch.1']->id, 'type' => 'switch', 'name' => 'জিরাবো সুইচ', 'host' => '192.0.2.31', 'snmp_port' => 161, 'snmp_version' => '2c', 'community' => 'demo-only', 'is_active' => true, 'notes' => 'ডেমো ডিভাইস']);
        $off->forceFill(['status' => 'offline', 'fail_count' => 9, 'last_error' => 'ডিভাইস সাড়া দিচ্ছে না', 'last_seen_at' => $w->now->copy()->subHours(3), 'last_checked_at' => $w->now, 'ports_at' => $w->now->copy()->subHours(3)])->saveQuietly();
        $w->things['switch.off'] = $off;
    }

    private function ports(NetworkDevice $device, array $ports): void
    {
        $this->insert('network_ports', array_map(fn ($p, $i) => ['network_device_id' => $device->id, 'if_index' => $i + 1, 'name' => $p[0], 'alias' => $p[1], 'speed_mbps' => $p[2], 'watch' => $p[3], 'admin_up' => true, 'oper_up' => $up = $p[4] ?? true,
            'in_octets' => $up ? mt_rand(1, 900) * 1000000000 : 0, 'out_octets' => $up ? mt_rand(1, 90) * 1000000000 : 0, 'in_bps' => $up ? $p[2] * mt_rand(90000, 420000) : 0, 'out_bps' => $up ? $p[2] * mt_rand(9000, 60000) : 0, 'counted_at' => $this->w->now, 'changed_at' => $this->w->now->copy()->subDays(12)], $ports, array_keys($ports)));
    }

    /** OLT → জয়েন্ট বক্স → স্প্লিটার → কাস্টমার; @return array<int, string> বক্স => PON পোর্ট */
    private function map(int $b, NetworkDevice $olt, Collection $services): array
    {
        $w = $this->w;
        $by = $w->admin;
        $branch = $w->things["branch.{$b}"];
        $node = fn (string $type, string $name, float $lat, float $lng, ?int $device = null) => MapNode::create(['branch_id' => $branch->id, 'type' => $type, 'name' => $name, 'lat' => round($lat, 7), 'lng' => round($lng, 7), 'network_device_id' => $device, 'created_by' => $by->id]);
        if ($b === 0) {
            $w->things['pop'] = $node('pop', 'সাভার POP', $branch->lat + 0.0009, $branch->lng - 0.0011);
        }
        $start = $node('olt', $olt->name, $branch->lat, $branch->lng, $olt->id);
        $feed = $this->fiber->saveCable(new FiberCable, ['name' => $b ? 'সাভার–আশুলিয়া ব্যাকবোন' : 'POP থেকে OLT', 'core_count' => $b ? 24 : 12, 'from_node_id' => $w->things['pop']->id, 'to_node_id' => $start->id, 'status' => 'active'], $by);
        $b && FiberCore::where('fiber_cable_id', $feed->id)->where('number', 7)->update(['status' => 'broken', 'note' => 'মাঝপথে ভাঙা']);
        $ports = [];
        $previous = $start;
        $cables = [];
        foreach ($services->chunk(self::BOX)->values() as $box => $group) {
            $ports[$box] = $b ? 'EPON0/'.($box + 1) : '0/1/'.$box;
            $angle = 0.9 + $box * 1.1;
            $place = $node('splitter', ($b ? 'আশুলিয়া' : 'সাভার').' বক্স '.($box + 1), $branch->lat + sin($angle) * 0.0032 * (1 + $box / 3), $branch->lng + cos($angle) * 0.0036 * (1 + $box / 3));
            // দুই লাইনে ভাগ: জোড় বক্স OLT থেকে, বিজোড় বক্স আগেরটার পরে
            $from = $box % 2 ? $previous : $start;
            $cable = $this->fiber->saveCable(new FiberCable, ['name' => ($b ? 'AS' : 'SV').'-'.($box + 1), 'core_count' => 12, 'from_node_id' => $from->id, 'to_node_id' => $place->id, 'status' => 'active',
                'path' => [[round(($from->lat + $place->lat) / 2 + 0.0004, 7), round(($from->lng + $place->lng) / 2 - 0.0003, 7)]]], $by);
            $core = fn (FiberCable $c, int $number) => 'core:'.FiberCore::where('fiber_cable_id', $c->id)->where('number', $number)->value('id');
            $splitter = Splitter::create(['map_node_id' => $place->id, 'name' => 'SP-'.($box + 1), 'ratio' => 8]);
            if ($box % 2) {
                $this->fiber->splice($start, "pon:{$ports[$box]}", $core($cables[$box - 1], 2), $by);
                $this->fiber->splice($previous, $core($cables[$box - 1], 2), $core($cable, 1), $by);
            } else {
                $this->fiber->splice($start, "pon:{$ports[$box]}", $core($cable, 1), $by);
            }
            $this->fiber->splice($place, $core($cable, 1), "sin:{$splitter->id}", $by);
            foreach ($group->values() as $k => $s) {
                $this->fiber->splice($place, "sout:{$splitter->id}:".($k + 1), "svc:{$s->id}", $by);
                DB::table('customers')->where('id', $s->customer_id)->update(['lat' => round($place->lat + sin($k * 0.8) * 0.0007, 6), 'lng' => round($place->lng + cos($k * 0.8) * 0.0008, 6)]);
            }
            $cables[$box] = $cable;
            $previous = $place;
        }
        $end = $node('pole', $b ? 'জিরাবো মোড়ের খুঁটি' : 'গেন্ডা খুঁটি ১২', $previous->lat + 0.003, $previous->lng + 0.002);
        $this->fiber->saveCable(new FiberCable, ['name' => $b ? 'AS-নতুন এলাকা' : 'SV-গেন্ডা বাড়তি', 'core_count' => 12, 'from_node_id' => $previous->id, 'to_node_id' => $end->id, 'status' => $b ? 'planned' : 'cut'], $by);

        return $ports ?: ['0/1/0'];
    }

    // ── BTRC লগ ─────────────────────────────────────────

    private function logs(Collection $services): void
    {
        $w = $this->w;
        $this->sources->sync();
        $w->setting('btrc', 'started_on', $w->now->copy()->subDays(3)->toDateString());
        $sources = LogSource::whereIn('router_id', [$w->things['router.0']->id, $w->things['router.1']->id])->orderBy('id')->get();
        $sessions = DB::table('network_sessions')->whereNotNull('customer_service_id')->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $w->now->copy()->subDays(3)))->get();
        $nat = $syslog = [];
        foreach ($sessions as $s) {
            $source = $sources->firstWhere('router_id', $s->router_id);
            if (! $source) {
                continue;
            }
            $begin = Carbon::parse($s->started_at)->max($w->now->copy()->subDays(3));
            $finish = $s->ended_at ? Carbon::parse($s->ended_at) : $w->now;
            for ($i = 0, $n = $source->router_id === $w->things['router.0']->id ? mt_rand(12, 30) : 0; $i < $n; $i++) {
                $at = $begin->copy()->addSeconds(mt_rand(0, max(1, (int) $begin->diffInSeconds($finish))));
                $nat[] = ['started_at' => $at, 'ended_at' => $at->copy()->addSeconds(mt_rand(2, 900)), 'log_source_id' => $source->id, 'proto' => mt_rand(0, 3) ? 6 : 17, 'src_ip' => ip2long($s->ip), 'src_port' => mt_rand(30000, 65000), 'nat_ip' => ip2long('203.0.113.'.(2 + $s->id % 4)), 'nat_port' => mt_rand(1024, 65000),
                    'dst_ip' => ip2long('198.51.100.'.mt_rand(1, 250)), 'dst_port' => $w->pick([443, 443, 443, 80, 53, 5222])];
            }
            foreach (['started_at' => 'connected', 'ended_at' => 'disconnected'] as $column => $what) {
                if ($s->$column && Carbon::parse($s->$column)->gt($w->now->copy()->subDays(3))) {
                    $syslog[] = ['logged_at' => $s->$column, 'log_source_id' => $source->id, 'severity' => 6, 'topics' => 'pppoe,ppp,info', 'message' => "<pppoe-{$s->name}>: {$what}".($what === 'connected' ? " from {$s->mac}, {$s->ip}" : '')];
                }
            }
        }
        for ($i = 0; $i < 60; $i++) {
            [$severity, $topics, $message] = $w->pick([[6, 'system,info,account', 'user admin logged in from 10.0.0.5 via winbox'], [4, 'interface,warning', 'ether3 link down'], [6, 'interface,info', 'ether3 link up (speed 1G, full duplex)'], [3, 'system,error,critical', 'login failure for user root from 198.51.100.77 via ssh'], [6, 'dhcp,info', 'dhcp1 assigned 10.20.6.24']]);
            $syslog[] = ['logged_at' => $w->now->copy()->subMinutes(mt_rand(1, 4300)), 'log_source_id' => $sources[$i % $sources->count()]->id, 'severity' => $severity, 'topics' => $topics, 'message' => $message];
        }
        usort($nat, fn ($a, $b) => $a['started_at'] <=> $b['started_at']);
        $this->insert('nat_logs', $nat);
        $this->insert('syslogs', $syslog);
        foreach ($sources as $source) {
            $source->forceFill(['expects_nat' => $source->router_id === $w->things['router.0']->id, 'syslog_at' => $w->now, 'nat_at' => $source->router_id === $w->things['router.0']->id ? $w->now : null, 'syslog_count' => DB::table('syslogs')->where('log_source_id', $source->id)->count(), 'nat_count' => DB::table('nat_logs')->where('log_source_id', $source->id)->count(), 'config_status' => 'done', 'config_at' => $w->now->copy()->subDays(3)])->save();
        }
        $this->archives->run();
        // আইন প্রয়োগকারী সংস্থার চিঠির মতো একটা খোঁজ
        if ($row = $nat[(int) (count($nat) / 2)] ?? null) {
            $q = ['ip' => long2ip($row['nat_ip']), 'port' => $row['nat_port'], 'time' => $row['started_at']->toDateTimeString(), 'window' => 60];
            $result = $this->lookups->byIp($q, false);
            LogLookup::create(['user_id' => $w->users['logofficer']->id, 'kind' => 'ip', 'params' => $q, 'reference_no' => 'ডেমো/সাইবার/২০২৬/০১', 'reason' => 'ডেমো: থানার চিঠির সূত্রে খোঁজ', 'result' => $result, 'matches' => count($result['matches'])]);
        }
    }

    // ── NOC ও অ্যালার্ট ────────────────────────────────────

    private function noc(int $online, int $total): void
    {
        $rows = [];
        for ($at = $this->w->now->copy()->subHours(24)->startOfHour(); $at->lte($this->w->now); $at->addMinutes(5)) {
            $wave = 0.55 + 0.35 * sin(($at->hour + $at->minute / 60 - 15) / 24 * 2 * M_PI) + mt_rand(-3, 3) / 100;
            $up = min($total, max(0, (int) round($online * (0.86 + 0.14 * $wave)) + mt_rand(-1, 1)));
            $rows[] = ['branch_id' => null, 'at' => $at->copy(), 'online' => $up, 'offline' => $total - $up, 'in_bps' => (int) (9000000000 * $wave), 'out_bps' => (int) (1250000000 * $wave)];
            foreach ([0 => 0.63, 1 => 0.37] as $b => $share) {
                $rows[] = ['branch_id' => $this->w->things["branch.{$b}"]->id, 'at' => $at->copy(), 'online' => (int) round($up * $share), 'offline' => (int) round(($total - $up) * $share), 'in_bps' => null, 'out_bps' => null];
            }
        }
        $this->insert('noc_samples', $rows);
    }

    private function alerts(): void
    {
        $now = $this->w->now;
        $off = $this->w->things['switch.off'];
        $row = fn (string $key, string $type, string $severity, string $message, Carbon $at, ?Carbon $done = null, bool $seen = false) => Alert::create(['key' => $key, 'type' => $type, 'severity' => $severity, 'message' => $message, 'status' => $done ? 'resolved' : ($seen ? 'acknowledged' : 'open'), 'opened_at' => $at,
            'last_seen_at' => $done ?? $now, 'resolved_at' => $done, 'acknowledged_by' => $seen ? $this->w->admin->id : null, 'acknowledged_at' => $seen ? $at->copy()->addMinutes(9) : null, 'notified_at' => $at, 'resolve_notified_at' => $done]);
        $row("device:offline:{$off->id}", 'device_offline', Alert::CRITICAL, "Switch বন্ধ বা যোগাযোগ নেই: {$off->name} (শেষ দেখা ".$off->last_seen_at->format('d-m-Y H:i').')', $now->copy()->subHours(3));
        $row('demo:onu:signal', 'onu_low_signal', Alert::WARNING, "{$this->w->things['olt.0']->name}: কয়েকটা ONU এর সিগন্যাল খারাপ", $now->copy()->subHours(20), null, true);
        $row('demo:pon:down', 'pon_down', Alert::CRITICAL, "{$this->w->things['olt.0']->name} — 0/1/1: একসাথে 6 টা ONU বন্ধ", $now->copy()->subDays(4), $now->copy()->subDays(4)->addMinutes(52));
        $row('demo:router:down', 'router_offline', Alert::CRITICAL, "রাউটার বন্ধ বা যোগাযোগ নেই: {$this->w->things['router.1']->name}", $now->copy()->subDays(13)->setTime(2, 6), $now->copy()->subDays(13)->setTime(2, 51));
        // ডেমোর টিকেট, স্টক ইত্যাদির অ্যালার্ট Telegram বা ইমেইলে যেন না যায়
        DB::table('alerts')->whereNull('notified_at')->where('opened_at', '>=', $this->w->start)->update(['notified_at' => $now]);
        DB::table('alerts')->where('status', 'resolved')->whereNull('resolve_notified_at')->where('opened_at', '>=', $this->w->start)->update(['resolve_notified_at' => $now]);
    }

    private function insert(string $table, array $rows): void
    {
        $columns = [];
        foreach ($rows as $row) {
            $columns += $row;
        }
        $empty = array_map(fn () => null, $columns);
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table($table)->insert(array_map(fn ($row) => array_replace($empty, $row), $chunk));
        }
    }
}
