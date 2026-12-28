<?php

namespace App\Modules\Network\Services;

use App\Modules\Btrc\Services\SessionCorrelator;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Demo\Support\DemoDevices;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterClient;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * রাউটার থেকে পড়া: অবস্থা, কে অনলাইন, কত ডাটা। শুধু পড়ে, কিছু লেখে না।
 * নতুন লগিন = নতুন সেশন; তালিকা থেকে বাদ পড়লে সেশন শেষ। কাজ শেষে জমে থাকা sync আবার চালু করে।
 */
class RouterPoller
{
    /** এতবার পরপর না পেলে "বন্ধ" ও অ্যালার্ট (এক-দুবারের প্যাকেট লসে নয়) */
    private const OFFLINE_AFTER = 2;

    public function __construct(private RouterConnector $connector, private AlertCenter $alerts, private RouterTraffic $traffic) {}

    public function poll(Router $router): bool
    {
        if (DemoDevices::router($router)) {
            return true;
        }
        if ($router->pulls()) {
            return $this->silent($router);
        }
        try {
            $client = $this->connector->open($router);
        } catch (RouterException $e) {
            $this->failed($router, $e);

            return false;
        }
        try {
            $this->health($router, $client);
            $usage = ! $router->usage_at || $router->usage_at->lte(now()->subMinutes((int) NetworkSettings::get('usage_minutes'))->addSeconds(20));
            $online = $this->online($router, $client, $usage);
            $this->reconcile($router, $online, $usage);
            try { // গ্রাফের তথ্য না পেলে বাকি পোলিং যেন নষ্ট না হয়
                $this->traffic->sample($router, $client); // ইন্টারফেসের RX/TX
            } catch (RouterException $e) {
                report($e);
            }
        } catch (RouterException $e) {
            $this->failed($router, $e);

            return false;
        } finally {
            $client->close();
        }
        $this->vouchers($router);
        if (CustomerService::withoutGlobalScopes()->where('sync_status', 'pending')->where('router_id', $router->id)->exists()
            || CustomerService::onlyTrashed()->withoutGlobalScopes()->where('sync_status', 'pending')->where('router_state->router_id', $router->id)->exists()
            || HotspotVoucher::where('sync_status', 'pending')->where('router_id', $router->id)->exists()) {
            RouterSync::dispatch($router->id);
        }

        return true;
    }

    /** রাউটার নিজে খবর পাঠায় (RouterPull): $rows = /ip/hotspot/active এর সারি, $info = রাউটারের অবস্থা */
    public function received(Router $router, array $rows, array $info): void
    {
        $router->forceFill($info + ['status' => 'online', 'fail_count' => 0, 'last_error' => null, 'last_seen_at' => now(), 'last_checked_at' => now()])->saveQuietly();
        $this->alerts->resolve("router:offline:{$router->id}");
        $online = [];
        foreach ($rows as $r) {
            $online['hotspot|'.mb_strtolower($r['user'])."|{$r['.id']}"] = self::hotspot($r) + ['type' => 'hotspot', 'name' => $r['user'], 'key' => $r['.id']];
        }
        $this->reconcile($router, $online, true);
        $this->vouchers($router);
    }

    /** নিজে খবর পাঠানো রাউটার চুপ থাকলে "বন্ধ"; একবারও না পাঠালে এখনো বসানো হয়নি */
    private function silent(Router $router): bool
    {
        if (! $router->last_seen_at) {
            $router->forceFill(['last_checked_at' => now()])->saveQuietly();

            return false;
        }
        if ($router->last_seen_at->gt(now()->subMinutes(3))) {
            return true;
        }
        $this->failed($router, new RouterException('রাউটার থেকে খবর আসছে না'));
        $this->vouchers($router); // মেয়াদ শেষ কোড রাউটার ফিরলেই মুছবে

        return false;
    }

    /** কানেকশন টেস্ট ও রুটিন চেক: মডেল, ভার্সন, CPU, মেমোরি */
    public function health(Router $router, RouterClient $client): void
    {
        $resource = $client->run('/system/resource/print')[0] ?? [];
        $fields = [
            'status' => 'online', 'fail_count' => 0, 'last_error' => null, 'last_seen_at' => now(), 'last_checked_at' => now(),
            'ros_version' => $resource['version'] ?? null, 'model' => $resource['board-name'] ?? null, 'uptime' => $resource['uptime'] ?? null,
            'cpu_load' => isset($resource['cpu-load']) ? min(100, (int) $resource['cpu-load']) : null,
            'memory_free' => $resource['free-memory'] ?? null, 'memory_total' => $resource['total-memory'] ?? null,
            'identity' => $client->run('/system/identity/print')[0]['name'] ?? null,
        ];
        if (! $router->serial) {
            try {
                $fields['serial'] = $client->run('/system/routerboard/print')[0]['serial-number'] ?? null;
            } catch (RouterException) { // CHR/x86 এ routerboard নেই
            }
        }
        $router->forceFill($fields)->saveQuietly();
        $this->alerts->resolve("router:offline:{$router->id}");
    }

    private function failed(Router $router, RouterException $e): void
    {
        $fails = min(60000, $router->fail_count + 1);
        $down = $fails >= self::OFFLINE_AFTER;
        $router->forceFill(['fail_count' => $fails, 'last_error' => mb_substr($e->getMessage(), 0, 300), 'last_checked_at' => now()]
            + ($down ? ['status' => 'offline'] : []))->saveQuietly();
        if ($down) {
            $since = $router->last_seen_at ? 'শেষ দেখা '.$router->last_seen_at->format('d-m-Y H:i') : 'একবারও সংযোগ হয়নি';
            $this->alerts->raise("router:offline:{$router->id}", 'router_offline', Alert::CRITICAL, "রাউটার বন্ধ বা যোগাযোগ নেই: {$router->name} ({$since}) — {$e->getMessage()}");
        }
    }

    /**
     * রাউটারে এখন যারা আছে; key = "type|name|সেশন"।
     *
     * @return array<string, array{type: string, name: string, ip: ?string, mac: ?string, seconds: int, up: ?int, down: ?int}>
     */
    private function online(Router $router, RouterClient $client, bool $usage): array
    {
        $rows = [];
        $add = function (string $type, string $name, string $key, array $row) use (&$rows) {
            $rows["{$type}|".mb_strtolower($name)."|{$key}"] = $row + ['type' => $type, 'name' => $name, 'key' => $key, 'seconds' => 0, 'up' => null, 'down' => null];
        };

        $traffic = [];
        if ($usage) { // PPPoE এর কাউন্টার থাকে তার dynamic interface এ: <pppoe-ইউজারনেম>
            foreach ($client->run('/interface/print', ['.proplist' => 'name,rx-byte,tx-byte'], ['type' => 'pppoe-in']) as $i) {
                $traffic[mb_strtolower($i['name'] ?? '')] = $i;
            }
        }
        foreach ($client->run('/ppp/active/print', ['.proplist' => '.id,name,address,caller-id,uptime,session-id']) as $r) {
            $name = $r['name'] ?? '';
            $counter = $traffic['<pppoe-'.mb_strtolower($name).'>'] ?? null;
            $add('pppoe', $name, $r['session-id'] ?? $r['.id'], ['ip' => $r['address'] ?? null, 'mac' => $r['caller-id'] ?? null, 'seconds' => self::seconds($r['uptime'] ?? ''),
                'up' => isset($counter['rx-byte']) ? (int) $counter['rx-byte'] : null, 'down' => isset($counter['tx-byte']) ? (int) $counter['tx-byte'] : null]);
        }

        $types = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('router_id', $router->id)->distinct()->pluck('connection_type')->all();
        if (in_array('hotspot', $types, true) || HotspotVoucher::where('router_id', $router->id)->exists()) {
            foreach ($client->run('/ip/hotspot/active/print', ['.proplist' => '.id,user,address,mac-address,uptime,bytes-in,bytes-out']) as $r) {
                $add('hotspot', $r['user'] ?? '', $r['.id'], self::hotspot($r));
            }
        }
        if (array_intersect(['dhcp', 'static'], $types)) {
            $queues = [];
            if ($usage) {
                foreach ($client->run('/queue/simple/print', ['.proplist' => 'target,bytes']) as $q) {
                    $queues[explode('/', $q['target'] ?? '')[0]] = array_map(intval(...), explode('/', $q['bytes'] ?? '0/0') + [1 => 0]);
                }
            }
            // key এ সেশন নম্বর নেই: একই ডিভাইস তালিকায় থাকলে একই সেশন
            if (in_array('dhcp', $types, true)) {
                foreach ($client->run('/ip/dhcp-server/lease/print', ['.proplist' => 'address,active-address,mac-address,status'], ['status' => 'bound']) as $r) {
                    $ip = $r['active-address'] ?? $r['address'] ?? null;
                    $add('dhcp', $r['mac-address'] ?? '', 'lease', ['ip' => $ip, 'mac' => $r['mac-address'] ?? null, 'up' => $queues[$ip][0] ?? null, 'down' => $queues[$ip][1] ?? null]);
                }
            }
            if (in_array('static', $types, true)) { // ARP তে সাড়া দিচ্ছে = চালু (একই L2 তে থাকলে)
                $arp = $client->run('/ip/arp/print', ['.proplist' => 'address,mac-address,complete,dynamic,comment'], ['complete' => 'true']);
                $locked = array_filter($arp, self::locked(...));
                $moving = $locked ? $this->moving($router, $client, array_column($locked, 'address')) : [];
                foreach ($arp as $r) {
                    $ip = $r['address'] ?? '';
                    if (self::locked($r) && ! isset($moving[$ip])) {
                        continue;
                    }
                    $add('static', $ip, 'arp', ['ip' => $ip, 'mac' => $r['mac-address'] ?? null, 'up' => $queues[$ip][0] ?? null, 'down' => $queues[$ip][1] ?? null]);
                }
            }
        }

        return $rows;
    }

    private static function hotspot(array $r): array
    {
        return ['ip' => $r['address'] ?? null, 'mac' => $r['mac-address'] ?? null, 'seconds' => self::seconds($r['uptime'] ?? ''),
            'up' => isset($r['bytes-in']) ? (int) $r['bytes-in'] : null, 'down' => isset($r['bytes-out']) ? (int) $r['bytes-out'] : null];
    }

    /** আমাদের বাঁধা ARP সারি ডিভাইস বন্ধ থাকলেও "complete" দেখায় */
    private static function locked(array $arp): bool
    {
        return ($arp['dynamic'] ?? '') !== 'true' && str_starts_with($arp['comment'] ?? '', 'sisp:');
    }

    /**
     * বাঁধা IP গুলোর কোনটায় শেষ কয়েক মিনিটে ডাটা চলেছে (queue এর কাউন্টার বেড়েছে)।
     *
     * @return array<string, true>
     */
    private function moving(Router $router, RouterClient $client, array $ips): array
    {
        $wanted = array_flip($ips);
        $seen = Cache::get($cache = "network.moving:{$router->id}", []);
        $next = $moving = [];
        $now = now()->timestamp;
        $since = $now - max(300, 150 * (int) NetworkSettings::get('poll_minutes'));
        foreach ($client->run('/queue/simple/print', ['.proplist' => 'target,bytes']) as $q) {
            $ip = explode('/', $q['target'] ?? '')[0];
            if (! isset($wanted[$ip])) {
                continue;
            }
            $bytes = array_sum(array_map(intval(...), explode('/', $q['bytes'] ?? '0/0')));
            [$old, $at] = $seen[$ip] ?? [0, 0];
            $next[$ip] = [$bytes, $at = $bytes !== $old ? $now : $at];
            if ($at >= $since) {
                $moving[$ip] = true;
            }
        }
        Cache::put($cache, $next, 86400);

        return $moving;
    }

    /** রাউটারের তালিকা আর ডাটাবেসের খোলা সেশন মেলানো */
    private function reconcile(Router $router, array $online, bool $usage): void
    {
        $now = now();
        [$services, $vouchers] = $this->owners($router, $online);
        // DHCP ও Static এর তালিকায় বাইরের ডিভাইসও থাকে; কাস্টমারের গুলোই রাখা হয়
        $online = array_filter($online, fn ($r, $k) => in_array($r['type'], ['pppoe', 'hotspot'], true) || isset($services[$k]), ARRAY_FILTER_USE_BOTH);

        DB::transaction(function () use ($router, $online, $usage, $now, $services, $vouchers) {
            $open = NetworkSession::where('router_id', $router->id)->whereNull('ended_at')->get()->keyBy(fn ($s) => "{$s->type}|".mb_strtolower($s->name)."|{$s->session_key}");
            $open = $this->adopt($open, $online);
            $ended = $open->diffKeys($online);
            foreach ($ended->modelKeys() ? array_chunk($ended->modelKeys(), 500) : [] as $ids) {
                NetworkSession::whereIn('id', $ids)->update(['ended_at' => $now]);
            }

            $insert = $update = $delta = [];
            foreach ($online as $key => $r) {
                $session = $open->get($key);
                $service = $services[$key] ?? null;
                $row = [
                    'router_id' => $router->id, 'customer_service_id' => $service?->id, 'hotspot_voucher_id' => ($vouchers[$key] ?? null)?->id,
                    'type' => $r['type'], 'name' => mb_substr($r['name'], 0, 100), 'ip' => $r['ip'], 'mac' => $r['mac'] ? strtoupper(mb_substr($r['mac'], 0, 17)) : null,
                    'session_key' => mb_substr($r['key'], 0, 60),
                    'started_at' => $session?->started_at ?? $now->copy()->subSeconds($r['seconds']), 'last_seen_at' => $now,
                    'bytes_up' => $session->bytes_up ?? 0, 'bytes_down' => $session->bytes_down ?? 0,
                    'counter_up' => $session->counter_up ?? 0, 'counter_down' => $session->counter_down ?? 0,
                ];
                if ($r['up'] !== null && $r['down'] !== null) {
                    // DHCP/Static এর queue এর কাউন্টার সেশনের আগে থেকেই চলছে, তাই প্রথমবার শুধু মনে রাখা
                    $fresh = ! $session && in_array($r['type'], ['dhcp', 'static'], true);
                    foreach (['up', 'down'] as $d) {
                        $used = $fresh ? 0 : ($r[$d] >= $row["counter_{$d}"] ? $r[$d] - $row["counter_{$d}"] : $r[$d]); // কমে গেলে রাউটারে কাউন্টার নতুন করে শুরু
                        $row["bytes_{$d}"] += $used;
                        $row["counter_{$d}"] = $r[$d];
                        if ($service) {
                            $delta[$service->id][$d] = ($delta[$service->id][$d] ?? 0) + $used;
                        }
                    }
                }
                $session ? $update[] = ['id' => $session->id] + $row : $insert[] = $row;
            }
            foreach (array_chunk($insert, 300) as $rows) {
                NetworkSession::insert($rows);
            }
            if ($usage) {
                foreach (array_chunk($update, 300) as $rows) {
                    NetworkSession::upsert($rows, ['id'], ['customer_service_id', 'hotspot_voucher_id', 'ip', 'mac', 'last_seen_at', 'bytes_up', 'bytes_down', 'counter_up', 'counter_down']);
                }
            } else {
                foreach (array_chunk(array_column($update, 'id'), 500) as $ids) {
                    NetworkSession::whereIn('id', $ids)->update(['last_seen_at' => $now]);
                }
            }
            $this->usage($delta);
            $this->mark($router, $online, $services, $ended, $now);
            $this->activate($vouchers, $online, $now);
            $router->forceFill(['online_count' => count($online)] + ($usage ? ['usage_at' => $now] : []))->saveQuietly();
        });
    }

    /** syslog থেকে আগেই জানা সেশনে (SessionCorrelator) রাউটারের সেশন আইডি বসানো, যাতে একই লগিন দুইবার না ওঠে */
    private function adopt(Collection $open, array $online): Collection
    {
        foreach ($open->where('session_key', SessionCorrelator::KEY) as $old => $session) {
            foreach ($online as $key => $r) {
                if (! $open->has($key) && str_starts_with($key, "{$session->type}|".mb_strtolower($session->name).'|') && $r['ip'] === $session->ip) {
                    $session->update(['session_key' => mb_substr($r['key'], 0, 60)]);
                    $open->forget($old)->put($key, $session);
                    break;
                }
            }
        }

        return $open;
    }

    /**
     * তালিকার নাম/MAC/IP কোন কানেকশন বা ভাউচারের।
     *
     * @return array{0: array<string, CustomerService>, 1: array<string, HotspotVoucher>}
     */
    private function owners(Router $router, array $online): array
    {
        $by = ['name' => [], 'mac' => [], 'ip' => []];
        $columns = ['id', 'router_id', 'connection_type', 'username', 'mac_address', 'ip_address', 'router_state', 'last_ip', 'last_mac'];
        $rows = collect($online);
        $load = function (string $column, Collection $values, string $as, array $types, callable $key) use (&$by, $columns) {
            foreach ($values->filter()->unique()->chunk(500) as $chunk) {
                CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('connection_type', $types)->whereIn($column, $chunk->values()->all())->get($columns)
                    ->each(function ($s) use (&$by, $as, $key) {
                        $by[$as][$s->connection_type.'|'.$key($s)] = $s;
                    });
            }
        };
        $load('username', $rows->whereIn('type', ['pppoe', 'hotspot'])->pluck('name'), 'name', ['pppoe', 'hotspot'], fn ($s) => mb_strtolower($s->username));
        $load('mac_address', $rows->where('type', 'dhcp')->pluck('name'), 'mac', ['dhcp'], fn ($s) => strtoupper($s->mac_address));
        $load('ip_address', $rows->where('type', 'static')->pluck('name'), 'ip', ['static'], fn ($s) => $s->ip_address);
        $codes = [];
        foreach ($rows->where('type', 'hotspot')->pluck('name')->filter()->unique()->chunk(500) as $chunk) {
            foreach (HotspotVoucher::with('package')->whereIn('code', $chunk->values()->all())->get() as $v) {
                $codes[mb_strtolower($v->code)] = $v;
            }
        }

        $services = $vouchers = [];
        foreach ($online as $key => $r) {
            $service = match ($r['type']) {
                'dhcp' => $by['mac']['dhcp|'.strtoupper($r['name'])] ?? null,
                'static' => $by['ip']['static|'.$r['name']] ?? null,
                default => $by['name'][$r['type'].'|'.mb_strtolower($r['name'])] ?? null,
            };
            // DHCP/Static এ একই MAC/IP অন্য রাউটারেও থাকতে পারে
            if ($service && in_array($r['type'], ['dhcp', 'static'], true) && $service->router_id !== $router->id) {
                $service = null;
            }
            if ($service) {
                $services[$key] = $service;
            } elseif ($r['type'] === 'hotspot' && $voucher = $codes[mb_strtolower($r['name'])] ?? null) {
                $vouchers[$key] = $voucher;
            }
        }

        return [$services, $vouchers];
    }

    private function usage(array $delta): void
    {
        $delta = array_filter($delta, fn ($d) => ($d['up'] ?? 0) + ($d['down'] ?? 0) > 0);
        $rows = array_map(fn ($id, $d) => ['customer_service_id' => $id, 'date' => today()->toDateString(), 'bytes_up' => $d['up'] ?? 0, 'bytes_down' => $d['down'] ?? 0], array_keys($delta), $delta);
        // আগের যোগফলের সাথে নতুন অংশ যোগ (MySQL ও sqlite এ লেখার ধরন আলাদা)
        $new = fn (string $c) => DB::getDriverName() === 'sqlite' ? "excluded.{$c}" : "VALUES({$c})";
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('service_usage_daily')->upsert($chunk, ['customer_service_id', 'date'], [
                'bytes_up' => DB::raw('service_usage_daily.bytes_up + '.$new('bytes_up')),
                'bytes_down' => DB::raw('service_usage_daily.bytes_down + '.$new('bytes_down')),
            ]);
        }
    }

    /** কানেকশনে অনলাইন চিহ্ন; রাউটার বাছা না থাকলে যেখানে পাওয়া গেছে সেটাই */
    private function mark(Router $router, array $online, array $services, Collection $ended, $now): void
    {
        $table = fn () => DB::table('customer_services');
        $ids = [];
        foreach ($services as $key => $service) {
            $ids[] = $service->id;
            $r = $online[$key];
            if (! $service->router_id) {
                $table()->where('id', $service->id)->update(['router_id' => $router->id,
                    'router_state' => json_encode(['type' => $service->connection_type, 'key' => $r['name'], 'ip' => $service->ip_address, 'router_id' => $router->id])]);
            }
            $seen = ['last_ip' => $r['ip'], 'last_mac' => $r['mac'] ? strtoupper(mb_substr($r['mac'], 0, 17)) : null];
            if ($seen !== $service->only(['last_ip', 'last_mac'])) {
                $table()->where('id', $service->id)->update($seen);
            }
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            $table()->whereIn('id', $chunk)->update(['is_online' => true, 'last_online_at' => $now]);
        }
        $gone = $ended->pluck('customer_service_id')->filter()->diff($ids)->unique();
        foreach ($gone->chunk(500) as $chunk) { // অন্য রাউটারে এখনো থাকলে অনলাইনই
            $table()->whereIn('id', $chunk->values()->all())->whereNotExists(fn ($q) => $q->selectRaw('1')->from('network_sessions')
                ->whereColumn('network_sessions.customer_service_id', 'customer_services.id')->whereNull('network_sessions.ended_at'))
                ->update(['is_online' => false]);
        }
    }

    /** ভাউচারের প্রথম লগিন → মেয়াদ শুরু */
    private function activate(array $vouchers, array $online, $now): void
    {
        foreach ($vouchers as $key => $voucher) {
            if (in_array($voucher->status, ['unused', 'sold'], true)) {
                $start = $now->copy()->subSeconds($online[$key]['seconds']);
                $package = $voucher->package;
                $voucher->update(['status' => 'active', 'activated_at' => $start, 'mac_address' => $online[$key]['mac'] ? strtoupper($online[$key]['mac']) : null,
                    'expires_at' => $package->validity_unit === 'hour' ? $start->copy()->addHours($package->validity) : $start->copy()->addDays($package->validity)]);
            }
        }
    }

    /** মেয়াদ শেষ ভাউচার রাউটার থেকে সরাতে হবে */
    private function vouchers(Router $router): void
    {
        HotspotVoucher::where('router_id', $router->id)->where('status', 'active')->where('expires_at', '<=', now())->update(['status' => 'expired', 'sync_status' => 'pending']);
    }

    /** RouterOS এর সময়: 1w2d3h4m5s; স্ক্রিপ্টের ভেতরে 2d03:04:05 */
    public static function seconds(string $uptime): int
    {
        if (preg_match('/(\d+):(\d+):(\d+)$/', $uptime, $t)) {
            return $t[1] * 3600 + $t[2] * 60 + $t[3] + self::seconds(substr($uptime, 0, -strlen($t[0])));
        }
        preg_match_all('/(\d+)([wdhms])/', $uptime, $m, PREG_SET_ORDER);

        return array_sum(array_map(fn ($x) => $x[1] * ['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1][$x[2]], $m));
    }
}
