<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** একটা SMS পাঠানো (queue `notifications`) */
class SendSms implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1; // প্রোভাইডার নিতে পারে আবার নাও পারে — দুবার যেন না যায়

    public int $timeout = 60;

    public function __construct(public int $logId)
    {
        $this->onQueue('notifications');
    }

    public function handle(SmsService $sms): void
    {
        if ($log = NotificationLog::find($this->logId)) {
            $sms->deliver($log);
        }
    }
}
