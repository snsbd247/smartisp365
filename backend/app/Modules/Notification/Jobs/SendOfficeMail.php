<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Notification\Services\OfficeMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class SendOfficeMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(public string $subject, public string $text) {}

    public function handle(OfficeMail $mail): void
    {
        if ($mail->configured()) {
            $mail->send(OfficeMail::settings()['alert_to'], $this->subject, $this->text);
        }
    }
}
