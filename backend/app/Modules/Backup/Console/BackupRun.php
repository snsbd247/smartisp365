<?php

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Services\BackupService;
use App\Modules\Notification\Services\Telegram;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class BackupRun extends Command
{
    protected $signature = 'backup:run {--due : শুধু এই ৩ ঘণ্টার ব্যাকআপ বাকি থাকলে (scheduler এটা চালায়)}';

    protected $description = 'ডাটাবেস ও ফাইলের এনক্রিপ্টেড ব্যাকআপ, Google Drive এ আপলোড, পুরোনো ডিলিট';

    public function handle(BackupService $service, Telegram $telegram): int
    {
        if ($this->option('due')) {
            if (! $service->isDue()) {
                return self::SUCCESS;
            }
            $ok = $service->run('scheduled');
            if ($service->isStale() && Cache::add('backup.stale_alert', true, now()->addHours(6))) {
                $telegram->alert('শেষ সফল ব্যাকআপ: '.$service->lastSuccess()->started_at->format('d-m-Y h:i A').'। এরপর আর ব্যাকআপ হয়নি।');
            }
        } else {
            $ok = $service->run('manual');
        }
        $ok ? $this->info('ব্যাকআপ সম্পন্ন') : $this->error('ব্যাকআপে সমস্যা হয়েছে, Studio → সেটিংস → ব্যাকআপ দেখুন');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
