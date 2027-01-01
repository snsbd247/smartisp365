<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Core\Models\User;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsBatch;
use App\Modules\Notification\Services\Notify;
use App\Modules\Notification\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * বাল্ক SMS: আগেই লগে তৈরি করা (queued) বার্তাগুলো একটা একটা করে পাঠায়।
 * মাঝপথে থেমে গেলে আবার চালালে শুধু বাকিগুলো যায়; বাতিল করলে পরের অংশে থামে।
 */
class SendSmsBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 3500;

    public function __construct(public int $batchId)
    {
        $this->onQueue('notifications');
    }

    public function handle(SmsService $sms): void
    {
        $batch = SmsBatch::find($this->batchId);
        if (! $batch || in_array($batch->status, ['done', 'cancelled'], true)) {
            return;
        }
        $batch->update(['status' => 'sending']);
        while (true) {
            $logs = NotificationLog::where('batch_id', $batch->id)->where('status', 'queued')->orderBy('id')->limit(50)->get();
            if ($logs->isEmpty() || $batch->refresh()->status === 'cancelled') {
                break;
            }
            foreach ($logs as $log) {
                $sms->deliver($log);
            }
            $this->count($batch);
        }
        $this->count($batch);
        if ($batch->status !== 'cancelled') {
            $batch->update(['status' => 'done', 'finished_at' => now()]);
            if ($creator = User::find($batch->created_by)) {
                Notify::user($creator, 'sms_batch', 'বাল্ক SMS শেষ', "মোট {$batch->total}: গেছে {$batch->sent}, যায়নি {$batch->failed}", '/studio/sms/logs?tab=batches');
            }
        }
    }

    private function count(SmsBatch $batch): void
    {
        $counts = NotificationLog::where('batch_id', $batch->id)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        // পরে ডেলিভারি রিপোর্ট এলে status delivered হয়, সেটাও পাঠানো হিসেবেই গোনা হয়
        $batch->update(['sent' => (int) ($counts['sent'] ?? 0) + (int) ($counts['test'] ?? 0) + (int) ($counts['delivered'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0)]);
    }
}
