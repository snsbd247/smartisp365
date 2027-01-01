<?php

namespace App\Modules\Olt\Services\Cli;

use App\Modules\Olt\Models\NetworkDevice;

/** ডিভাইসের সংরক্ষিত তথ্য দিয়ে কমান্ড লাইনে সংযোগ। টেস্টে এই ক্লাসের নকল বসানো হয়। */
class CliConnector
{
    public function open(NetworkDevice $device, int $timeout = 10): CliSession
    {
        $cli = $device->cli ?? [];

        return TelnetClient::open((string) ($cli['host'] ?? $device->host), (int) ($cli['port'] ?? 23), $timeout);
    }
}
