<?php

namespace App\Modules\Olt\Console;

use App\Modules\Olt\Services\TrapListener;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Console\Command;

/** সব সময় চলে (Windows: deploy/windows/install-log-collector.ps1 -Traps, Linux: Supervisor) */
class DevicesTraps extends Command
{
    protected $signature = 'devices:traps {--host=0.0.0.0} {--seconds= : এতক্ষণ পর থামবে (টেস্টের জন্য)}';

    protected $description = 'OLT ও switch এর পাঠানো খবর (SNMP Trap) শোনা';

    public function handle(TrapListener $listener): int
    {
        $seconds = $this->option('seconds') ? (int) $this->option('seconds') : null;
        if (! OltSettings::get('traps')) {
            $this->line('Trap নেওয়া বন্ধ আছে (Studio → নেটওয়ার্ক → OLT → সেটিংস)');
            sleep($seconds ? 0 : 20); // Supervisor বারবার চালু না করুক

            return self::SUCCESS;
        }
        $port = (int) OltSettings::get('trap_port');
        $this->line("শুনছে: SNMP Trap UDP {$port}");
        if (! $listener->listen($this->option('host'), $port, $seconds)) {
            $this->error('পোর্ট ব্যস্ত, সম্ভবত আরেকটা আগেই চলছে');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
