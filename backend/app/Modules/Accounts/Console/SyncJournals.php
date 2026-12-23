<?php

namespace App\Modules\Accounts\Console;

use App\Modules\Accounts\Services\AutoPoster;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Console\Command;

/** যেসব লেনদেনের জার্নাল হয়নি সেগুলো ধরা (প্রতি ১০ মিনিটে); --all = শুরু থেকে সব আবার দেখা */
class SyncJournals extends Command
{
    protected $signature = 'accounts:sync {--all : শুরু থেকে সব লেনদেন আবার দেখা}';

    protected $description = 'লেনদেনের সাথে জার্নাল মেলানো';

    public function handle(AutoPoster $poster, AlertCenter $alerts): int
    {
        $result = $poster->sync((bool) $this->option('all'));
        $this->info("দেখা হয়েছে {$result['checked']}টা".($result['failed'] ? ', আটকেছে '.count($result['failed']).'টা' : ''));
        foreach (array_slice($result['failed'], 0, 10) as $line) {
            $this->warn($line);
        }
        if ($result['failed']) {
            $alerts->raise('accounts:sync', 'accounts', Alert::WARNING, count($result['failed']).'টা লেনদেনের জার্নাল হয়নি: '.$result['failed'][0]);
        } else {
            $alerts->resolve('accounts:sync');
        }

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
