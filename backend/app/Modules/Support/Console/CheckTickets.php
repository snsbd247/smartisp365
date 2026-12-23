<?php

namespace App\Modules\Support\Console;

use App\Modules\Support\Services\TicketService;
use Illuminate\Console\Command;

class CheckTickets extends Command
{
    protected $signature = 'tickets:check';

    protected $description = 'সময় (SLA) পার হওয়া টিকেটে অ্যালার্ট ও Telegram, পুরোনো "সমাধান হয়েছে" টিকেট বন্ধ (প্রতি ৫ মিনিটে)';

    public function handle(TicketService $tickets): int
    {
        $result = $tickets->check();
        $this->info("সময় পার: {$result['breached']}টি, নিজে বন্ধ: {$result['closed']}টি");

        return self::SUCCESS;
    }
}
