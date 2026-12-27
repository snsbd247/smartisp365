<?php

namespace App\Modules\Network\Services;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterClient;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Package\Models\Package;

/**
 * সফটওয়্যারের অবস্থা রাউটারে লেখা (architecture.md §৭ ঠ)। একবারের সংযোগে অনেকগুলো কাজ, তাই প্রোফাইল একবারই দেখা হয়।
 * আগে রাউটারে যা আছে পড়ে, শুধু যেটা আলাদা সেটাই লেখে — একই কাজ বারবার চালালেও লাইন কাটে না।
 */
final class MikrotikDriver
{
    /** @var array<string, string> এই সংযোগে ঠিক করা প্রোফাইল */
    private array $profiles = [];

    private bool $redirect;

    private bool $macLock;

    private bool $arpLock;

    /** রাউটারে RADIUS চালু দেখা হয়েছে: ppp / hotspot */
    private array $radiusReady = [];

    private bool $serverAlive = false;

    public function __construct(private Router $router, private RouterClient $client)
    {
        $settings = NetworkSettings::all();
        $this->redirect = $settings['suspend_mode'] === 'redirect';
        $this->macLock = (bool) $settings['mac_lock'];
        $this->arpLock = (bool) $settings['arp_lock'];
    }

    /** @return array{type: string, key: string, ip: ?string} রাউটারে এখন কোন নামে আছে */
    public function apply(CustomerService $service): array
    {
        $service->loadMissing('package');
        $on = $service->status === 'active';
        if (in_array($service->connection_type, ['pppoe', 'hotspot'], true)) {
            if ($this->router->radius()) {
                return $this->radius($service, $on);
            }
            if ($this->mine($service)['radius'] ?? false) { // RADIUS থেকে রাউটারের নিজের তালিকায় ফেরা
                RadiusStore::forget($service->router_state['key']);
            }
        }

        return match ($service->connection_type) {
            'pppoe' => $this->pppoe($service, $on),
            'hotspot' => $this->hotspot($service, $on),
            'dhcp' => $this->dhcp($service, $on),
            'static' => $this->static($service, $on),
            default => throw new RouterException('অজানা কানেকশনের ধরন'),
        };
    }

    /** আগের নাম/ধরন রাউটার থেকে সরানো */
    public function remove(array $state, int $serviceId): void
    {
        $key = $state['key'];
        if ($state['radius'] ?? false) {
            RadiusStore::forget($key);
        }
        match ($state['type']) {
            'pppoe' => [$this->delete('/ppp/secret', ['name' => $key]), $this->kick('pppoe', $key)],
            'hotspot' => [$this->delete('/ip/hotspot/user', ['name' => $key]), $this->kick('hotspot', $key)],
            'dhcp' => $this->delete('/ip/dhcp-server/lease', ['mac-address' => $key, 'dynamic' => 'no']),
            default => null,
        };
        $this->delete('/queue/simple', ['name' => "sisp-{$serviceId}"]);
        $this->addressList($serviceId, null, null);
        if ($state['arp'] ?? false) {
            $this->arp($serviceId, null, null);
        }
    }

    /** লাইন কেটে দেওয়া (চালু থাকলে ডিভাইস নিজেই আবার কানেক্ট হয়) */
    public function kick(string $type, string $key): int
    {
        [$path, $field] = match ($type) {
            'pppoe' => ['/ppp/active', 'name'],
            'hotspot' => ['/ip/hotspot/active', 'user'],
            'dhcp' => ['/ip/dhcp-server/lease', 'mac-address'],
            default => throw new RouterException('এই ধরনের কানেকশনে কাটা যায় না'),
        };
        $rows = $type === 'dhcp' ? [] : $this->client->run("{$path}/print", ['.proplist' => '.id'], [$field => $key]);
        foreach ($rows as $row) {
            $this->client->run("{$path}/remove", ['.id' => $row['.id']]);
        }
        if ($type === 'hotspot') {
            $this->delete('/ip/hotspot/cookie', ['user' => $key]); // না হলে পাসওয়ার্ড ছাড়াই আবার ঢোকে
        }

        return count($rows);
    }

    public function voucher(HotspotVoucher $voucher): void
    {
        $voucher->loadMissing('package');
        if (! in_array($voucher->status, HotspotVoucher::USABLE, true)) {
            RadiusStore::forget($voucher->code);
            $this->delete('/ip/hotspot/user', ['name' => $voucher->code]);
            $this->kick('hotspot', $voucher->code);

            return;
        }
        if ($this->router->radius()) {
            $this->requireRadius('hotspot');
            RadiusStore::voucher($voucher);
            $this->dropLocal('/ip/hotspot/user', $voucher->code);

            return;
        }
        RadiusStore::forget($voucher->code);
        $package = $voucher->package;
        $this->write('/ip/hotspot/user', ['name' => $voucher->code], array_filter([
            'password' => $voucher->code,
            'profile' => $this->hotspotProfile($package),
        ] + self::voucherLimits($package) + [
            'server' => $this->router->hotspot_server,
            'comment' => "sisp-voucher:{$voucher->id}",
        ], fn ($v) => $v !== null));
    }

    /**
     * মেয়াদ সফটওয়্যার গোনে; সার্ভার বন্ধ থাকলেও যেন এর বেশি না চলে।
     *
     * @return array{limit-uptime: string, limit-bytes-total: ?string}
     */
    public static function voucherLimits(Package $package): array
    {
        return ['limit-uptime' => $package->validity_unit === 'hour' ? "{$package->validity}h" : "{$package->validity}d",
            'limit-bytes-total' => $package->data_limit_mb ? (string) ($package->data_limit_mb * 1048576) : null];
    }

    // ── RADIUS ───────────────────────────────────────────

    /** ইউজার FreeRADIUS এর টেবিলে; রাউটারে একই নামের ইউজার থাকলে RouterOS সেটাই আগে দেখে, তাই সেটা মোছা হয় */
    private function radius(CustomerService $service, bool $on): array
    {
        $type = $service->connection_type;
        $name = $service->username ?: throw new RouterException('ইউজারনেম নেই');
        $this->requireRadius($type);
        if ($profile = trim((string) $service->package->mikrotik_profile)) {
            $this->profile($type === 'pppoe' ? '/ppp/profile' : '/ip/hotspot/user/profile', $service->package, fn () => []);
        }
        $result = RadiusStore::put($service);
        $this->dropLocal($type === 'pppoe' ? '/ppp/secret' : '/ip/hotspot/user', $name);
        // প্রথমবার RADIUS এ নেওয়ার সময় চালু লাইন কাটা হয় না; বন্ধ গ্রাহকের লাইন কাটা হয়
        if ($result['reconnect'] || (! $result['existed'] && ! $on)) {
            $this->kick($type, $name);
        }

        return ['type' => $type, 'key' => $name, 'ip' => $service->ip_address, 'profile' => $profile ?: null, 'radius' => true];
    }

    /** সেটআপ স্ক্রিপ্ট না চালিয়ে RADIUS বাছলে কেউ লগিন করতে পারত না, তাই আগে দেখা */
    private function requireRadius(string $type): void
    {
        $service = $type === 'pppoe' ? 'ppp' : 'hotspot';
        $this->radiusReady[$service] ??= collect($this->client->run('/radius/print'))->contains(fn ($r) => in_array($service, explode(',', $r['service'] ?? ''), true) && ($r['disabled'] ?? 'false') !== 'true')
            && ($service === 'ppp'
                ? (($this->client->run('/ppp/aaa/print')[0]['use-radius'] ?? 'false') === 'true')
                : (bool) $this->client->run('/ip/hotspot/profile/print', ['.proplist' => '.id'], ['use-radius' => 'true']));
        if (! $this->radiusReady[$service]) {
            throw new RouterException('রাউটারে RADIUS চালু নয়। আগে রাউটারের "সেটআপ স্ক্রিপ্ট" থেকে RADIUS অংশটি চালান।');
        }
    }

    /** RADIUS সার্ভার সাড়া না দিলে রাউটারের ইউজার মোছা হয় না, না হলে কেউ ঢুকতে পারত না */
    private function dropLocal(string $path, string $name): void
    {
        if (! $this->client->run("{$path}/print", ['.proplist' => '.id'], ['name' => $name])) {
            return;
        }
        $this->serverAlive = $this->serverAlive || app(RadiusServer::class)->alive();
        if (! $this->serverAlive) {
            throw new RouterException('RADIUS সার্ভার সাড়া দিচ্ছে না, তাই রাউটারের ইউজার রেখে দেওয়া হলো');
        }
        $this->delete($path, ['name' => $name]);
    }

    // ── কানেকশনের ধরন ─────────────────────────────────────

    private function pppoe(CustomerService $service, bool $on): array
    {
        $name = $service->username ?: throw new RouterException('PPPoE ইউজারনেম নেই');
        $blocked = ! $on && $this->redirect && $service->status === 'suspended';
        $mine = $this->mine($service);
        $mac = $this->macLock ? $service->mac_address : null;
        $profile = $blocked ? $this->unpaidProfile() : $this->pppProfile($service->package);
        $before = $this->write('/ppp/secret', ['name' => $name], array_filter([
            'password' => (string) $service->password,
            'service' => 'pppoe',
            'profile' => $profile,
            'disabled' => ! $on && ! $blocked,
            'comment' => $this->comment($service),
        ], fn ($v) => $v !== null) + $this->fixed('remote-address', $service->ip_address, $mine['ip'] ?? null) + $this->fixed('caller-id', $mac, $mine['mac'] ?? null));
        if ($before && $this->mustReconnect($before, $mine, ['disabled', 'remote-address'])) {
            $this->kick('pppoe', $name); // নতুন গতি বা বন্ধ/চালু তখনই কার্যকর হয়
        }

        return ['type' => 'pppoe', 'key' => $name, 'ip' => $service->ip_address, 'mac' => $mac, 'profile' => $profile];
    }

    private function hotspot(CustomerService $service, bool $on): array
    {
        $name = $service->username ?: throw new RouterException('Hotspot ইউজারনেম নেই');
        $profile = $this->hotspotProfile($service->package);
        $before = $this->write('/ip/hotspot/user', ['name' => $name], [
            'password' => (string) $service->password,
            'profile' => $profile,
            'disabled' => ! $on,
            'comment' => $this->comment($service),
        ] + ($this->router->hotspot_server ? ['server' => $this->router->hotspot_server] : [])
          + ($this->macLock && $service->mac_address ? ['mac-address' => $service->mac_address] : []));
        if ($before && $this->mustReconnect($before, $this->mine($service), ['disabled', 'mac-address'])) {
            $this->kick('hotspot', $name);
        }

        return ['type' => 'hotspot', 'key' => $name, 'ip' => $service->ip_address, 'profile' => $profile];
    }

    /** MAC থেকে নির্দিষ্ট IP; বন্ধ হলে block-access বা "বিল বকেয়া" তালিকা */
    private function dhcp(CustomerService $service, bool $on): array
    {
        $mac = strtoupper((string) $service->mac_address) ?: throw new RouterException('DHCP তে ডিভাইসের MAC লাগবে');
        $leases = $this->client->run('/ip/dhcp-server/lease/print', ['.proplist' => '.id,address,dynamic'], ['mac-address' => $mac]);
        $ip = $service->ip_address ?: ($leases[0]['address'] ?? null);
        if (! $ip) {
            throw new RouterException('IP দিন, অথবা ডিভাইসটি একবার কানেক্ট হওয়ার পর আবার চেষ্টা করুন');
        }
        foreach ($leases as $lease) {
            if (($lease['dynamic'] ?? '') === 'true') {
                $lease['address'] === $ip
                    ? $this->client->run('/ip/dhcp-server/lease/make-static', ['.id' => $lease['.id']])
                    : $this->client->run('/ip/dhcp-server/lease/remove', ['.id' => $lease['.id']]);
            }
        }
        $this->write('/ip/dhcp-server/lease', ['mac-address' => $mac], [
            'address' => $ip,
            'rate-limit' => self::rate($service->package),
            'block-access' => ! $on && ! $this->redirect,
            'comment' => $this->comment($service),
        ] + ($this->router->dhcp_server ? ['server' => $this->router->dhcp_server] : []));
        $this->addressList($service->id, $ip, $on ? null : ($this->redirect ? NetworkSettings::UNPAID : NetworkSettings::BLOCKED));

        return ['type' => 'dhcp', 'key' => $mac, 'ip' => $ip];
    }

    /** নির্দিষ্ট IP: simple queue দিয়ে গতি, address-list দিয়ে বন্ধ (firewall নিয়ম সেটআপ স্ক্রিপ্টে) */
    private function static(CustomerService $service, bool $on): array
    {
        $ip = $service->ip_address ?: throw new RouterException('Static কানেকশনে IP লাগবে');
        $this->write('/queue/simple', ['name' => "sisp-{$service->id}"], [
            'target' => str_contains($ip, ':') ? "{$ip}/128" : "{$ip}/32",
            'max-limit' => self::bits($service->package),
            'comment' => $this->comment($service),
        ]);
        $this->addressList($service->id, $ip, $on ? null : ($this->redirect ? NetworkSettings::UNPAID : NetworkSettings::BLOCKED));
        $mac = $this->arpLock && $service->mac_address ? strtoupper($service->mac_address) : null;
        if ($mac || ($this->mine($service)['arp'] ?? false)) {
            $this->arp($service->id, $ip, $mac);
        }

        return ['type' => 'static', 'key' => $ip, 'ip' => $ip, 'arp' => (bool) $mac];
    }

    /** IP–MAC binding: রাউটার এই IP র উত্তর শুধু এই MAC এ পাঠায়; অন্য ডিভাইস IP টা বসালেও চলে না */
    private function arp(int $serviceId, ?string $ip, ?string $mac): void
    {
        $rows = $this->client->run('/ip/arp/print', ['.proplist' => '.id,address,interface,dynamic,comment'], $ip ? ['address' => $ip] : ['comment' => "sisp:{$serviceId}"]);
        if (! $mac) {
            foreach ($rows as $row) {
                if (($row['comment'] ?? '') === "sisp:{$serviceId}") {
                    $this->client->run('/ip/arp/remove', ['.id' => $row['.id']]);
                }
            }

            return;
        }
        $interface = $this->router->lan_interface ?: ($rows[0]['interface'] ?? null)
            ?: throw new RouterException('IP–MAC বাঁধতে রাউটারের LAN interface লাগবে। রাউটারের ফর্মে লিখুন, অথবা ডিভাইসটি একবার চালু করে আবার চেষ্টা করুন।');
        foreach ($rows as $row) {
            if (($row['dynamic'] ?? '') === 'true') { // dynamic সারি বদলানো যায় না
                $this->client->run('/ip/arp/remove', ['.id' => $row['.id']]);
            }
        }
        $this->write('/ip/arp', ['address' => $ip], ['mac-address' => $mac, 'interface' => $interface, 'comment' => "sisp:{$serviceId}"]);
    }

    // ── প্রোফাইল ─────────────────────────────────────────

    /** প্যাকেজে MikroTik প্রোফাইলের নাম দেওয়া থাকলে সেটাই (রাউটারে আগে থেকে থাকতে হবে); না থাকলে নিজে বানায় */
    private function pppProfile(Package $package): string
    {
        return $this->profile('/ppp/profile', $package, fn () => $this->pppBase() + ['rate-limit' => self::rate($package), 'only-one' => 'yes']);
    }

    private function hotspotProfile(Package $package): string
    {
        return $this->profile('/ip/hotspot/user/profile', $package, fn () => ['rate-limit' => self::rate($package), 'shared-users' => '1']);
    }

    private function profile(string $path, Package $package, callable $attrs): string
    {
        $own = trim((string) $package->mikrotik_profile);
        $name = $own ?: "sisp-{$package->id}";

        return $this->profiles[$path.$name] ??= $own ? $this->mustExist($path, $own) : tap($name, fn () => $this->write($path, ['name' => $name], $attrs()));
    }

    /** বকেয়ায় বন্ধ লাইনের প্রোফাইল: কম গতি, আর IP টা sisp-unpaid তালিকায় যায় */
    private function unpaidProfile(): string
    {
        return $this->profiles['unpaid'] ??= tap(NetworkSettings::UNPAID, fn ($name) => $this->write('/ppp/profile', ['name' => $name],
            $this->pppBase() + ['rate-limit' => '512k/512k', 'only-one' => 'yes', 'address-list' => NetworkSettings::UNPAID]));
    }

    /** ঠিকানা, পুল ও DNS ISP এর নিজের প্রোফাইল থেকে নেওয়া */
    private function pppBase(): array
    {
        $base = $this->client->run('/ppp/profile/print', [], ['name' => $this->router->ppp_base_profile])[0]
            ?? throw new RouterException("রাউটারে \"{$this->router->ppp_base_profile}\" নামের PPP প্রোফাইল নেই");

        return array_filter(array_intersect_key($base, array_flip(['local-address', 'remote-address', 'dns-server'])), fn ($v) => $v !== '');
    }

    private function mustExist(string $path, string $name): string
    {
        if (! $this->client->run("{$path}/print", ['.proplist' => '.id'], ['name' => $name])) {
            throw new RouterException("রাউটারে \"{$name}\" প্রোফাইল নেই (প্যাকেজে এই নাম দেওয়া)");
        }

        return $name;
    }

    /** রাউটারের দিক থেকে rx/tx = কাস্টমারের আপলোড/ডাউনলোড */
    public static function rate(Package $package): string
    {
        return "{$package->upload_kbps}k/{$package->download_kbps}k";
    }

    /** queue পড়লে RouterOS bps এ দেখায়, তাই তুলনার জন্য সেভাবেই লেখা */
    private static function bits(Package $package): string
    {
        return ($package->upload_kbps * 1000).'/'.($package->download_kbps * 1000);
    }

    // ── সাহায্যকারী ───────────────────────────────────────

    private function comment(CustomerService $service): string
    {
        return "sisp:{$service->id} ".$service->customer()->withoutGlobalScopes()->withTrashed()->value('code');
    }

    /** এই রাউটারে আগে আমরা যা লিখেছি; রাউটারের পুরোনো ইউজার প্রথমবার নেওয়ার সময় খালি */
    private function mine(CustomerService $service): array
    {
        $state = $service->router_state;

        return $state && ($state['router_id'] ?? null) === $this->router->id ? $state : [];
    }

    /**
     * ফিক্সড IP/MAC: সফটওয়্যারে থাকলে বসে; না থাকলে শুধু আমাদের বসানোটাই মোছে ('' = unset), রাউটারে হাতে দেওয়াটা থেকে যায়।
     */
    private function fixed(string $attr, ?string $value, ?string $ours): array
    {
        return $value || $ours ? [$attr => $value ?: ''] : [];
    }

    /**
     * লাইন কেটে আবার কানেক্ট করাতে হবে কি না। রাউটারের পুরোনো ইউজার প্রথমবার নেওয়ার সময় শুধু profile এর নাম বদলালে নয়,
     * না হলে নিয়ন্ত্রণ চালু করলে সব গ্রাহকের লাইন একসাথে কেটে যেত; তাদের নতুন profile পরের কানেক্টে কার্যকর হয়।
     */
    private function mustReconnect(array $before, array $mine, array $fields): bool
    {
        return array_intersect(array_keys($before), $fields)
            || (isset($before['profile']) && (isset($mine['profile']) || str_starts_with($before['profile'], 'sisp-')));
    }

    /**
     * না থাকলে বানানো, থাকলে শুধু আলাদা ঘরগুলো বদলানো।
     *
     * @return array<string, string>|null বদলানো ঘরের আগের মান; নতুন বানালে null
     */
    private function write(string $path, array $where, array $attrs): ?array
    {
        $row = $this->client->run("{$path}/print", [], $where)[0] ?? null;
        if (! $row) {
            $this->client->run("{$path}/add", $where + array_filter($attrs, fn ($v) => $v !== ''));

            return null;
        }
        $changed = $before = [];
        foreach ($attrs as $name => $value) {
            $old = $row[$name] ?? '';
            if (! self::same($old, $value)) {
                $before[$name] = $old;
                $changed[$name] = $value;
            }
        }
        foreach ($changed as $name => $value) {
            if ($value === '') {
                $this->client->run("{$path}/unset", ['.id' => $row['.id'], 'value-name' => $name]);
                unset($changed[$name]);
            }
        }
        if ($changed) {
            $this->client->run("{$path}/set", ['.id' => $row['.id']] + $changed);
        }

        return $before;
    }

    private static function same(string $old, string|bool $value): bool
    {
        if (is_bool($value)) {
            return in_array($old, ['true', 'yes'], true) === $value;
        }

        return $old === $value || self::plain($old) === self::plain($value);
    }

    /** "10M/10M", "10000k/10000k" ও "10000000/10000000" একই; yes = true */
    private static function plain(string $value): string
    {
        return ['true' => 'yes', 'false' => 'no'][$value] ?? preg_replace_callback('/(\d+)([kM])(?=\/|$)/', fn ($m) => (string) ($m[1] * ($m[2] === 'k' ? 1000 : 1000000)), $value);
    }

    private function delete(string $path, array $where): void
    {
        foreach ($this->client->run("{$path}/print", ['.proplist' => '.id'], $where) as $row) {
            $this->client->run("{$path}/remove", ['.id' => $row['.id']]);
        }
    }

    /** এক কানেকশনের IP সবসময় সর্বোচ্চ এক তালিকায়; $list null হলে কোনোটাতে নয় */
    private function addressList(int $serviceId, ?string $ip, ?string $list): void
    {
        $found = false;
        foreach ([NetworkSettings::UNPAID, NetworkSettings::BLOCKED] as $name) {
            foreach ($this->client->run('/ip/firewall/address-list/print', ['.proplist' => '.id,address'], ['list' => $name, 'comment' => "sisp:{$serviceId}"]) as $row) {
                if ($name === $list && $row['address'] === $ip) {
                    $found = true;
                } else {
                    $this->client->run('/ip/firewall/address-list/remove', ['.id' => $row['.id']]);
                }
            }
        }
        if ($list && ! $found) {
            $this->client->run('/ip/firewall/address-list/add', ['list' => $list, 'address' => $ip, 'comment' => "sisp:{$serviceId}"]);
        }
    }
}
