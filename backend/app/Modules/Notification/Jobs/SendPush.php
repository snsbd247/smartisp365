<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Notification\Services\PushNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** কাস্টমারের অ্যাপে একটা push (queue `notifications`), যাতে বিলিং এর কাজ বাইরের সার্ভারের জন্য না আটকায় */
class SendPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1; // দুবার যেন না যায়

    public int $timeout = 60;

    public function __construct(public int $customerId, public string $title, public string $body, public array $data = [])
    {
        $this->onQueue('notifications');
    }

    public function handle(PushNotifier $push): void
    {
        $push->toCustomer($this->customerId, $this->title, $this->body, $this->data);
    }
}
