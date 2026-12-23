<?php

namespace App\Modules\Notification\Console;

use App\Modules\Notification\Services\DailySummary;
use Illuminate\Console\Command;

class SendDailySummary extends Command
{
    protected $signature = 'telegram:daily-summary {--now : সময় না দেখে এখনই পাঠান}';

    protected $description = 'মালিকের জন্য দিনের সারাংশ Telegram এ (সেটিংসের সময়ে দিনে একবার)';

    public function handle(DailySummary $summary): int
    {
        if (! $this->option('now') && ! $summary->due()) {
            return self::SUCCESS;
        }
        $this->info($summary->send() ? 'সারাংশ পাঠানো হয়েছে' : 'সারাংশ যায়নি (Telegram সেটিংস দেখুন)');

        return self::SUCCESS;
    }
}
