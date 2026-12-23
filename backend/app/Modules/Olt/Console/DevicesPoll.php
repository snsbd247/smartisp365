<?php

namespace App\Modules\Olt\Console;

use App\Modules\Olt\Jobs\PollDevice;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\DevicePoller;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Console\Command;

/** scheduler প্রতি মিনিটে; সেটিংসের device_minutes পার হওয়া ডিভাইসগুলোর Job দেয় */
class DevicesPoll extends Command
{
    protected $signature = 'devices:poll {--now : queue ছাড়া এখনই, সব চালু ডিভাইস}';

    protected $description = 'OLT, ONU ও switch এর অবস্থা';

    public function handle(DevicePoller $poller): int
    {
        $before = now()->subMinutes((int) OltSettings::get('device_minutes'))->addSeconds(20);
        $devices = NetworkDevice::where('is_active', true)->when(! $this->option('now'), fn ($q) => $q->where(fn ($w) => $w->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', $before)))->get();
        foreach ($devices as $device) {
            if ($this->option('now')) {
                $this->line("{$device->name}: ".($poller->poll($device, true) ? ($device->type === 'olt' ? "ONU {$device->onu_online}/{$device->onu_total}" : 'চালু')." {$device->onu_error}" : "ব্যর্থ — {$device->last_error}"));
            } else {
                PollDevice::dispatch($device->id);
            }
        }

        return self::SUCCESS;
    }
}
