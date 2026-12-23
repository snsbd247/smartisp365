<?php

namespace App\Modules\Olt\Console;

use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Models\OnuSignal;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Console\Command;

/** রোজ: পুরোনো সিগন্যাল, আর ৩০ দিন ধরে OLT তে নেই এমন ONU মোছা */
class DevicesPrune extends Command
{
    private const REMOVED_DAYS = 30;

    protected $signature = 'devices:prune';

    protected $description = 'পুরোনো ONU সিগন্যাল ও বাদ পড়া ONU মোছা';

    public function handle(): int
    {
        $before = now()->subDays((int) OltSettings::get('history_days'));
        do { // একবারে সব মুছলে টেবিল অনেকক্ষণ আটকে থাকে
            $ids = OnuSignal::where('at', '<', $before)->limit(5000)->pluck('id');
            OnuSignal::whereIn('id', $ids)->delete();
        } while ($ids->count() === 5000);
        Onu::where('removed_at', '<', now()->subDays(self::REMOVED_DAYS))->delete();

        return self::SUCCESS;
    }
}
