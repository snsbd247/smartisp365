<?php

namespace App\Modules\Btrc\Console;

use App\Modules\Btrc\Services\LogMonitor;
use App\Modules\Btrc\Services\SourceService;
use Illuminate\Console\Command;

class LogsCheck extends Command
{
    protected $signature = 'logs:check';

    protected $description = 'লগ আসা বন্ধ বা ডিস্ক ভরে গেলে অ্যালার্ট; নতুন রাউটার ও ডিভাইস তালিকায় যোগ';

    public function handle(SourceService $sources, LogMonitor $monitor): int
    {
        $sources->sync();
        $monitor->check();

        return self::SUCCESS;
    }
}
