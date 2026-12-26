<?php

namespace App\Modules\Btrc\Console;

use App\Modules\Btrc\Services\Collector;
use App\Modules\Btrc\Support\BtrcSettings;
use Illuminate\Console\Command;

/** সব সময় চলে (Windows: deploy/windows/install-log-collector.ps1, Linux: Supervisor) */
class LogsListen extends Command
{
    protected $signature = 'logs:listen {--host=0.0.0.0} {--seconds= : এতক্ষণ পর থামবে (টেস্টের জন্য)}';

    protected $description = 'রাউটার, OLT ও switch এর syslog ও NAT লগ (NetFlow/IPFIX) নেওয়া';

    public function handle(Collector $collector): int
    {
        if (! BtrcSettings::get('collector')) {
            $this->line('লগ নেওয়া বন্ধ আছে (Studio → BTRC লগ → লগ সোর্স)');
            sleep($this->option('seconds') ? 0 : 20); // Supervisor বারবার চালু না করুক

            return self::SUCCESS;
        }
        $ports = [(int) BtrcSettings::get('syslog_port'), (int) BtrcSettings::get('flow_port')];
        $this->line("শুনছে: syslog UDP {$ports[0]}, NetFlow/IPFIX UDP {$ports[1]}");
        if (! $collector->listen($this->option('host'), ...$ports, seconds: $this->option('seconds') ? (int) $this->option('seconds') : null)) {
            $this->error('পোর্ট ব্যস্ত, সম্ভবত আরেকটা আগেই চলছে');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
