<?php

namespace App\Modules\Olt\Jobs;

use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\DevicePoller;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** এক OLT বা switch পড়া (queue `network`); full = পোর্টের তালিকা ও ONU এখনই */
class PollDevice implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 900; // কয়েক হাজার ONU এর OLT তে সময় লাগে

    public int $uniqueFor = 1200;

    public function __construct(public int $deviceId, public bool $full = false)
    {
        $this->onQueue('network');
    }

    public function uniqueId(): string
    {
        return $this->deviceId.($this->full ? ':full' : '');
    }

    public function handle(DevicePoller $poller): void
    {
        if ($device = NetworkDevice::withoutGlobalScopes()->withoutTrashed()->where('is_active', true)->find($this->deviceId)) {
            $poller->poll($device, $this->full);
        }
    }
}
