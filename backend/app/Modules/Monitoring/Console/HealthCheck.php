<?php

namespace App\Modules\Monitoring\Console;

use App\Modules\Monitoring\Services\HealthMonitor;
use Illuminate\Console\Command;

class HealthCheck extends Command
{
    protected $signature = 'health:check';

    protected $description = 'সার্ভারের অবস্থা দেখে অ্যালার্ট পাঠায় (scheduler প্রতি ৫ মিনিটে চালায়)';

    public function handle(HealthMonitor $monitor): int
    {
        $this->table(['চেক', '', 'অবস্থা', 'মান', 'বার্তা'], array_map('array_values', $monitor->run()->results));

        return self::SUCCESS;
    }
}
