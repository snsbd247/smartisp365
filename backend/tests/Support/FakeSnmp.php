<?php

namespace Tests\Support;

use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\Snmp\SnmpClient;
use App\Modules\Olt\Services\Snmp\SnmpConnector;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Services\Snmp\SnmpUnreachable;

/** মেমোরির নকল SNMP ডিভাইস: host অনুযায়ী oid => মান */
class FakeSnmp extends SnmpConnector
{
    /** @var array<string, array<string, int|string>> */
    public array $data = [];

    /** @var list<string> যেসব host সাড়া দেয় না */
    public array $dead = [];

    /** @var list<string> এই শাখাগুলো পড়তে গেলে timeout */
    public array $broken = [];

    /** @var list<array{0: string, 1: string, 2: int, 3: string}> host, oid, value, community */
    public array $sets = [];

    public ?string $community = 'public';

    /** সাজানোর জন্য; version_compare বড় সংখ্যা (৪১৯৪৩০৪০০০…) চেনে না */
    public static function key(string|int $oid): string
    {
        return pack('N*', ...array_map('intval', explode('.', (string) $oid)));
    }

    public function open(NetworkDevice $device, float $timeout = 3, bool $write = false): SnmpClient
    {
        return $this->client($device->host, (string) ($write ? $device->write_community : $device->community));
    }

    public function client(string $host, string $community = 'public'): SnmpClient
    {
        return new class($this, $host, $community) implements SnmpClient
        {
            public function __construct(private FakeSnmp $fake, private string $host, private string $community) {}

            private function check(string $oid = ''): void
            {
                if (in_array($this->host, $this->fake->dead, true) || array_filter($this->fake->broken, fn ($b) => str_starts_with($oid, $b))) {
                    throw new SnmpUnreachable('সাড়া নেই');
                }
            }

            public function get(array $oids): array
            {
                $this->check($oids[0] ?? '');

                return array_combine($oids, array_map(fn ($o) => $this->fake->data[$this->host][$o] ?? null, $oids));
            }

            public function walk(string $oid, int $limit = 100000, ?float $seconds = null): array
            {
                $this->check($oid);
                $rows = array_filter($this->fake->data[$this->host] ?? [], fn ($k) => str_starts_with($k, $oid.'.'), ARRAY_FILTER_USE_KEY);
                uksort($rows, fn ($a, $b) => FakeSnmp::key($a) <=> FakeSnmp::key($b));

                return array_slice($rows, 0, $limit, true);
            }

            public function setInteger(string $oid, int $value): void
            {
                $this->check($oid);
                if ($this->community === 'public') {
                    throw new SnmpException('ডিভাইস কমান্ড নেয়নি');
                }
                $this->fake->sets[] = [$this->host, $oid, $value, $this->community];
            }

            public function close(): void {}
        };
    }

    public function put(string $host, array $rows): self
    {
        $this->data[$host] = $rows + ($this->data[$host] ?? []);

        return $this;
    }

    /** সাধারণ তথ্য ও পোর্ট: ifIndex => [নাম, চালু, in, out] */
    public function device(string $host, string $name, array $ports = []): self
    {
        $rows = ['1.3.6.1.2.1.1.1.0' => "{$name} Software v1", '1.3.6.1.2.1.1.3.0' => 8640000, '1.3.6.1.2.1.1.5.0' => $name];
        foreach ($ports as $i => [$port, $up, $in, $out]) {
            $rows += ["1.3.6.1.2.1.31.1.1.1.1.{$i}" => $port, "1.3.6.1.2.1.2.2.1.3.{$i}" => str_contains($port, 'Vlan') ? 136 : 6, "1.3.6.1.2.1.2.2.1.7.{$i}" => 1,
                "1.3.6.1.2.1.2.2.1.8.{$i}" => $up ? 1 : 2, "1.3.6.1.2.1.31.1.1.1.6.{$i}" => $in, "1.3.6.1.2.1.31.1.1.1.10.{$i}" => $out, "1.3.6.1.2.1.31.1.1.1.15.{$i}" => 1000];
        }

        return $this->put($host, $rows);
    }

    /** Huawei GPON এর একটা ONU */
    public function huawei(string $host, int $ifIndex, int $onu, string $sn, bool $up, ?int $rx = null, int $cause = -1, string $name = ''): self
    {
        $b = '1.3.6.1.4.1.2011.6.128.1.1.2';
        $i = "{$ifIndex}.{$onu}";

        return $this->put($host, [
            "{$b}.43.1.3.{$i}" => substr($sn, 0, 4).hex2bin(substr($sn, 4)), "{$b}.43.1.9.{$i}" => $name, "{$b}.46.1.15.{$i}" => $up ? 1 : 2, "{$b}.46.1.24.{$i}" => $cause,
            "{$b}.46.1.20.{$i}" => $up ? 1500 + $onu : -1, "{$b}.51.1.4.{$i}" => $rx ?? 2147483647, "{$b}.51.1.3.{$i}" => $up ? 215 : 2147483647,
            "{$b}.51.1.1.{$i}" => $up ? 45 : 2147483647, "{$b}.51.1.6.{$i}" => $up ? 7650 : 2147483647,
        ]);
    }
}
