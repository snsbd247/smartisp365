<?php

namespace App\Modules\Btrc\Console;

use App\Modules\Btrc\Services\ArchiveService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Console\Command;

class LogsVerify extends Command
{
    protected $signature = 'logs:verify';

    protected $description = 'সব আর্কাইভ ফাইলের SHA-256 ও চেইন মেলানো';

    public function handle(ArchiveService $archives, AlertCenter $alerts): int
    {
        $result = $archives->verify();
        if ($result['problems']) {
            $alerts->raise('btrc:verify', 'btrc_log', Alert::CRITICAL, 'BTRC: লগের আর্কাইভে সমস্যা — '.implode('; ', array_slice($result['problems'], 0, 5)));
        } else {
            $alerts->resolve('btrc:verify');
        }
        $this->line("যাচাই {$result['checked']}, সমস্যা ".count($result['problems']));
        foreach ($result['problems'] as $problem) {
            $this->error($problem);
        }

        return $result['problems'] ? self::FAILURE : self::SUCCESS;
    }
}
