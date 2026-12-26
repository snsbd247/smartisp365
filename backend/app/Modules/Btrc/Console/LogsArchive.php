<?php

namespace App\Modules\Btrc\Console;

use App\Modules\Btrc\Services\ArchiveService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Console\Command;
use Throwable;

/** রোজ রাতে; বাদ পড়া দিন থাকলে সেগুলোও */
class LogsArchive extends Command
{
    protected $signature = 'logs:archive';

    protected $description = 'আগের দিনের লগ ফাইলে তোলা, SHA-256 চেইন, বাইরের ডিস্কে কপি, মেয়াদ শেষের লগ মোছা';

    public function handle(ArchiveService $archives, AlertCenter $alerts): int
    {
        try {
            $made = $archives->run();
            $alerts->resolve('btrc:archive');
        } catch (Throwable $e) {
            report($e);
            $alerts->raise('btrc:archive', 'btrc_log', Alert::CRITICAL, 'BTRC: লগের আর্কাইভ হয়নি — '.mb_substr($e->getMessage(), 0, 300));

            return self::FAILURE;
        }
        $copy = $archives->copyPending();
        $copy['error'] ? $alerts->raise('btrc:copy', 'btrc_log', Alert::WARNING, 'BTRC: '.$copy['error']) : $alerts->resolve('btrc:copy');
        $pruned = $archives->prune();
        $this->line("আর্কাইভ {$made}, কপি {$copy['copied']}, মোছা: {$pruned['days']} দিনের লগ ও {$pruned['files']} ফাইল");

        return self::SUCCESS;
    }
}
