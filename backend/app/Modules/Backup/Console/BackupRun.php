<?php

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Services\BackupService;
use Illuminate\Console\Command;

class BackupRun extends Command
{
    protected $signature = 'backup:run {--due : শুধু এই ৩ ঘণ্টার ব্যাকআপ বাকি থাকলে (scheduler এটা চালায়)}';

    protected $description = 'ডাটাবেস ও ফাইলের এনক্রিপ্টেড ব্যাকআপ, Google Drive এ আপলোড, পুরোনো ডিলিট';

    public function handle(BackupService $service): int
    {
        if ($this->option('due')) {
            if (! $service->isDue()) {
                return self::SUCCESS;
            }
            $ok = $service->run('scheduled');
        } else {
            $ok = $service->run('manual');
        }
        $ok ? $this->info('ব্যাকআপ সম্পন্ন') : $this->error('ব্যাকআপে সমস্যা হয়েছে, Studio → সেটিংস → ব্যাকআপ দেখুন');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
