<?php

namespace App\Modules\Notification\Services\Sms;

/** টেস্ট মোড: প্রোভাইডার বসানো না থাকলে। কিছু পাঠায় না, লগে status = test */
final class LogGateway implements SmsGateway
{
    public function name(): string
    {
        return 'log';
    }

    public function send(string $to, string $message): SmsResult
    {
        return new SmsResult(true, null, null, true);
    }

    public function balance(): ?string
    {
        return null;
    }
}
