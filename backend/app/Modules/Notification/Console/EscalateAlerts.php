<?php

namespace App\Modules\Notification\Console;

use App\Modules\Notification\Services\AlertEscalation;
use Illuminate\Console\Command;

class EscalateAlerts extends Command
{
    protected $signature = 'alerts:escalate';

    protected $description = 'গুরুতর অ্যালার্ট অনেকক্ষণ খোলা থাকলে দায়িত্বশীলদের SMS (প্রতি ৫ মিনিটে)';

    public function handle(AlertEscalation $escalation): int
    {
        $this->info('এসকেলেশন: '.$escalation->run().'টি');

        return self::SUCCESS;
    }
}
