<?php

namespace App\Modules\Olt\Services\Snmp;

use App\Modules\Demo\Support\Demo;
use App\Modules\Olt\Models\NetworkDevice;

/** ডিভাইসে সংযোগ — টেস্টে container এ নকলটা বসানো হয় */
class SnmpConnector
{
    public function open(NetworkDevice $device, float $timeout = 3, bool $write = false): SnmpClient
    {
        if (Demo::device($device->host)) {
            throw new SnmpUnreachable('এটা ডেমো ডিভাইস, তাই আসল সংযোগ করা হয় না।');
        }

        return new UdpSnmpClient($device->host, $device->snmp_port, $device->snmp_version, (string) ($write ? $device->write_community : $device->community), $timeout, $device->snmp_v3);
    }
}
