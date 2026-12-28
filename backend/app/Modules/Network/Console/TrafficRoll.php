<?php

namespace App\Modules\Network\Console;

use App\Modules\Network\Services\RouterTraffic;
use Illuminate\Console\Command;

/** রোজ: ইন্টারফেস গ্রাফের ১ মিনিটের সারি জুড়ে ৫ মিনিট ও ১ ঘণ্টা, তারপর পুরোনো মোছা */
class TrafficRoll extends Command
{
    protected $signature = 'network:traffic-roll';

    protected $description = 'ইন্টারফেস গ্রাফের তথ্য জুড়ে দেওয়া ও পুরোনো মোছা';

    public function handle(RouterTraffic $traffic): int
    {
        foreach ($traffic->roll() as $what => $count) {
            $this->line("{$what}: {$count}");
        }

        return self::SUCCESS;
    }
}
