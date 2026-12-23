<?php

namespace App\Modules\Notification\Services\Sms;

final class SmsResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $messageId = null,
        public readonly ?string $error = null,
        public readonly bool $test = false,
    ) {}

    public static function fail(string $error): self
    {
        return new self(false, null, mb_substr($error, 0, 480));
    }
}
