<?php

namespace App\Modules\Olt\Services;

use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\NetworkPort;
use App\Modules\Olt\Services\Snmp\SnmpClient;

/** কোন MAC কোন পোর্টে (BRIDGE-MIB / Q-BRIDGE-MIB)। সব OLT এটা দেয় না; না দিলে খালি আসে। */
class MacTable
{
    private const LIMIT = 5000;

    private const SECONDS = 15;

    private const VLAN_FDB = '1.3.6.1.2.1.17.7.1.2.2.1.2'; // vlan.mac => bridge port

    private const FDB = '1.3.6.1.2.1.17.4.3.1.2';          // mac => bridge port

    private const BRIDGE_IF = '1.3.6.1.2.1.17.1.4.1.2';    // bridge port => ifIndex

    /** @return array{rows: list<array{mac: string, vlan: ?int, port: string}>, more: bool} */
    public function read(NetworkDevice $device, SnmpClient $client): array
    {
        $oid = self::VLAN_FDB;
        $rows = $client->walk($oid, self::LIMIT, self::SECONDS);
        if (! $rows) {
            $oid = self::FDB;
            $rows = $client->walk($oid, self::LIMIT, self::SECONDS);
        }
        $ifs = [];
        foreach ($rows ? $client->walk(self::BRIDGE_IF, 2000, 5) : [] as $found => $index) {
            $ifs[(int) substr($found, strlen(self::BRIDGE_IF) + 1)] = (int) $index;
        }
        $names = NetworkPort::where('network_device_id', $device->id)->pluck('name', 'if_index');
        $out = [];
        foreach ($rows as $found => $port) {
            $parts = explode('.', substr($found, strlen($oid) + 1));
            $mac = strtoupper(implode(':', array_map(fn ($b) => sprintf('%02x', (int) $b), array_slice($parts, -6))));
            $index = $ifs[(int) $port] ?? (int) $port;
            $out[] = ['mac' => $mac, 'vlan' => count($parts) > 6 ? (int) $parts[0] : null, 'port' => $names[$index] ?? "#{$index}"];
        }

        return ['rows' => $out, 'more' => count($rows) >= self::LIMIT];
    }
}
