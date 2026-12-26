<?php

namespace App\Modules\Olt\Services;

use App\Modules\Demo\Support\DemoDevices;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\NetworkPort;
use App\Modules\Olt\Services\Snmp\SnmpClient;
use App\Modules\Olt\Services\Snmp\SnmpConnector;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Support\Collection;

/** OLT ও switch থেকে পড়া: চালু কি না, পোর্ট, ট্রাফিক; OLT হলে ONU ও (OnuPoller)। শুধু পড়ে, কিছু লেখে না। */
class DevicePoller
{
    /** এতবার পরপর না পেলে "বন্ধ" ও অ্যালার্ট */
    private const OFFLINE_AFTER = 2;

    /** পোর্টের পুরো তালিকা এত মিনিট পরপর; মাঝে শুধু জানা পোর্টের মান */
    private const DISCOVER_MINUTES = 60;

    private const MAX_PORTS = 1000;

    public const SYS = ['descr' => '1.3.6.1.2.1.1.1.0', 'uptime' => '1.3.6.1.2.1.1.3.0', 'name' => '1.3.6.1.2.1.1.5.0'];

    private const IF_DESCR = '1.3.6.1.2.1.2.2.1.2';

    private const IF_TYPE = '1.3.6.1.2.1.2.2.1.3';

    private const IF_ADMIN = '1.3.6.1.2.1.2.2.1.7';

    private const IF_OPER = '1.3.6.1.2.1.2.2.1.8';

    private const IF_IN = '1.3.6.1.2.1.2.2.1.10';

    private const IF_OUT = '1.3.6.1.2.1.2.2.1.16';

    private const IF_NAME = '1.3.6.1.2.1.31.1.1.1.1';

    private const IF_IN64 = '1.3.6.1.2.1.31.1.1.1.6';

    private const IF_OUT64 = '1.3.6.1.2.1.31.1.1.1.10';

    private const IF_SPEED = '1.3.6.1.2.1.31.1.1.1.15';

    private const IF_ALIAS = '1.3.6.1.2.1.31.1.1.1.18';

    /** ethernet, fast/gigabit, LAG, GPON, EPON */
    private const PORT_TYPES = [6, 62, 69, 117, 161, 250];

    public function __construct(private SnmpConnector $connector, private OnuPoller $onus, private AlertCenter $alerts) {}

    /** $full = সময় না হলেও পোর্টের তালিকা ও ONU পড়া */
    public function poll(NetworkDevice $device, bool $full = false): bool
    {
        if (DemoDevices::device($device)) {
            return true;
        }
        $client = null;
        try {
            $client = $this->connector->open($device);
            $this->health($device, $client);
            $onuDue = $device->type === 'olt' && ($full || ! $device->onu_at || $device->onu_at->lte(now()->subMinutes((int) OltSettings::get('onu_minutes'))->addSeconds(20)));
            $names = [];
            if ($full || ! $device->ports_at || $device->ports_at->lte(now()->subMinutes(self::DISCOVER_MINUTES))) {
                $names = $this->discover($device, $client);
            } else {
                $this->counters($device, $client);
            }
            if ($onuDue) {
                $needsNames = in_array($device->onuProfile()['index'] ?? '', ['if', 'if_onu'], true);
                $this->onus->poll($device, $client, $names ?: ($needsNames ? $this->names($client) : []));
            }
        } catch (SnmpException $e) {
            $this->failed($device, $e);

            return false;
        } finally {
            $client?->close();
        }

        return true;
    }

    private function health(NetworkDevice $device, SnmpClient $client): void
    {
        $r = $client->get(array_values(self::SYS));
        $text = fn (string $key, int $max) => is_string($v = $r[self::SYS[$key]] ?? null) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim((string) preg_replace('/\s+/', ' ', $v)), 0, $max) : null;
        $device->forceFill(['status' => 'online', 'fail_count' => 0, 'last_error' => null, 'last_seen_at' => now(), 'last_checked_at' => now(),
            'sys_name' => $text('name', 100), 'sys_descr' => $text('descr', 300), 'uptime_seconds' => isset($r[self::SYS['uptime']]) ? intdiv((int) $r[self::SYS['uptime']], 100) : null])->saveQuietly();
        $this->alerts->resolve("device:offline:{$device->id}");
    }

    private function failed(NetworkDevice $device, SnmpException $e): void
    {
        $fails = min(60000, $device->fail_count + 1);
        $down = $fails >= self::OFFLINE_AFTER;
        $device->forceFill(['fail_count' => $fails, 'last_error' => mb_substr($e->getMessage(), 0, 300), 'last_checked_at' => now()] + ($down ? ['status' => 'offline'] : []))->saveQuietly();
        if ($down) {
            $since = $device->last_seen_at ? 'শেষ দেখা '.$device->last_seen_at->format('d-m-Y H:i') : 'একবারও সংযোগ হয়নি';
            $this->alerts->raise("device:offline:{$device->id}", 'device_offline', Alert::CRITICAL, ($device->type === 'olt' ? 'OLT' : 'Switch')." বন্ধ বা যোগাযোগ নেই: {$device->name} ({$since})");
        }
    }

    /** @return array<int, string> */
    private function names(SnmpClient $client): array
    {
        return self::byIndex($client->walk(self::IF_NAME), self::IF_NAME) ?: self::byIndex($client->walk(self::IF_DESCR), self::IF_DESCR);
    }

    /** @return array<int, string> সব interface এর নাম; ONU রা এখান থেকেই পোর্টের নাম পায় */
    private function discover(NetworkDevice $device, SnmpClient $client): array
    {
        $names = $this->names($client);
        $types = self::byIndex($client->walk(self::IF_TYPE), self::IF_TYPE);
        // কিছু OLT প্রতিটা ONU কে আলাদা interface দেখায় (EPON0/1:5), সেগুলো পোর্ট নয়
        $ports = array_slice(array_filter($names, fn ($name, $i) => ! str_contains($name, ':')
            && (in_array($types[$i] ?? 0, self::PORT_TYPES, true) || preg_match('/^(g?e?pon|gpon|epon|eth|gi|te|xe|ge|fe|sfp|port)/i', $name)), ARRAY_FILTER_USE_BOTH), 0, self::MAX_PORTS, true);

        $extra = $client->get(array_merge(...array_map(fn ($i) => [self::IF_ALIAS.".{$i}", self::IF_SPEED.".{$i}"], array_keys($ports)) ?: [[]]));
        $known = NetworkPort::where('network_device_id', $device->id)->get()->keyBy('if_index');
        foreach ($ports as $i => $name) {
            $alias = $extra[self::IF_ALIAS.".{$i}"] ?? null;
            $speed = $extra[self::IF_SPEED.".{$i}"] ?? null;
            $known[$i] ??= new NetworkPort(['network_device_id' => $device->id, 'if_index' => $i]);
            $known[$i]->fill(['name' => mb_substr($name, 0, 100), 'speed_mbps' => is_int($speed) && $speed > 0 ? $speed : null,
                'alias' => is_string($alias) && trim($alias) !== '' && mb_check_encoding($alias, 'UTF-8') ? mb_substr(trim($alias), 0, 200) : null]);
        }
        foreach ($known->diffKeys($ports) as $gone) {
            $gone->delete();
        }
        $this->read($device, $client, $known->intersectByKeys($ports));
        $device->forceFill(['ports_at' => now()])->saveQuietly();

        return $names;
    }

    private function counters(NetworkDevice $device, SnmpClient $client): void
    {
        $this->read($device, $client, NetworkPort::where('network_device_id', $device->id)->get()->keyBy('if_index'));
    }

    /** জানা পোর্টের চালু/বন্ধ ও গতি */
    private function read(NetworkDevice $device, SnmpClient $client, Collection $ports): void
    {
        $values = $client->get($ports->keys()->flatMap(fn ($i) => array_map(fn ($c) => "{$c}.{$i}", [self::IF_ADMIN, self::IF_OPER, self::IF_IN64, self::IF_OUT64]))->all());
        $narrow = $ports->keys()->filter(fn ($i) => ! isset($values[self::IF_IN64.".{$i}"]));
        $values += $narrow->isEmpty() ? [] : $client->get($narrow->flatMap(fn ($i) => [self::IF_IN.".{$i}", self::IF_OUT.".{$i}"])->all());
        $now = now();
        foreach ($ports as $i => $port) {
            $oper = $values[self::IF_OPER.".{$i}"] ?? null;
            if ($oper === null) { // পোর্ট বা মডিউল খুলে নেওয়া
                continue;
            }
            $was = $port->exists ? $port->oper_up : null;
            $in = $values[self::IF_IN64.".{$i}"] ?? $values[self::IF_IN.".{$i}"] ?? null;
            $out = $values[self::IF_OUT64.".{$i}"] ?? $values[self::IF_OUT.".{$i}"] ?? null;
            $seconds = $port->counted_at?->diffInSeconds($now) ?? 0;
            $rate = fn (?int $new, ?int $old) => $new !== null && $old !== null && $seconds > 0 && $new >= $old ? (int) round(($new - $old) * 8 / $seconds) : null; // কমে গেলে কাউন্টার নতুন করে শুরু
            $port->fill(['admin_up' => (int) ($values[self::IF_ADMIN.".{$i}"] ?? 1) === 1, 'oper_up' => (int) $oper === 1,
                'in_bps' => $rate($in, $port->in_octets), 'out_bps' => $rate($out, $port->out_octets), 'in_octets' => $in, 'out_octets' => $out, 'counted_at' => $now]);
            if ($was !== $port->oper_up) {
                $port->changed_at = $was === null ? null : $now;
            }
            $port->save();
            $this->watch($device, $port);
        }
    }

    public function watch(NetworkDevice $device, NetworkPort $port): void
    {
        $key = "port:down:{$port->id}";
        if ($port->watch && ! $port->oper_up) {
            $this->alerts->raise($key, 'port_down', Alert::CRITICAL, "{$device->name}: পোর্ট {$port->name}".($port->alias ? " ({$port->alias})" : '').' বন্ধ');
        } elseif ($port->watch || $this->alerts->isActive($key)) {
            $this->alerts->resolve($key);
        }
    }

    /** পোর্টের এই মুহূর্তের কাউন্টার (লাইভ গ্রাফ) @return array{0: ?int, 1: ?int} */
    public static function octets(SnmpClient $client, int $ifIndex): array
    {
        $r = $client->get([self::IF_IN64.".{$ifIndex}", self::IF_OUT64.".{$ifIndex}", self::IF_IN.".{$ifIndex}", self::IF_OUT.".{$ifIndex}"]);

        return [$r[self::IF_IN64.".{$ifIndex}"] ?? $r[self::IF_IN.".{$ifIndex}"] ?? null, $r[self::IF_OUT64.".{$ifIndex}"] ?? $r[self::IF_OUT.".{$ifIndex}"] ?? null];
    }

    /** @return array<int, int|string> */
    private static function byIndex(array $rows, string $oid): array
    {
        $out = [];
        foreach ($rows as $found => $value) {
            if ($value !== '') {
                $out[(int) substr($found, strlen($oid) + 1)] = is_string($value) && ! mb_check_encoding($value, 'UTF-8') ? bin2hex($value) : $value;
            }
        }

        return $out;
    }
}
