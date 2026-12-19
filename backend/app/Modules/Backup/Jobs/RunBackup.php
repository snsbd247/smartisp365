<?php

namespace App\Modules\Backup\Jobs;

use App\Modules\Backup\Services\BackupService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Studio এর "এখনই ব্যাকআপ নিন" বাটন */
class RunBackup implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 7200;

    public int $uniqueFor = 7200;

    public function __construct(public ?int $userId)
    {
        $this->onQueue('backup');
    }

    public function uniqueId(): string
    {
        return 'backup'; // যে-ই চাপুক, একসাথে একটাই
    }

    public function handle(BackupService $service): void
    {
        $service->run('manual', $this->userId);
    }
}
