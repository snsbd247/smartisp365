<?php

namespace Tests\Support;

use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\Cli\CliConnector;
use App\Modules\Olt\Services\Cli\CliException;
use App\Modules\Olt\Services\Cli\CliSession;

/** টেস্টে OLT এর কমান্ড লাইনের নকল: কী পাঠানো হলো তা রাখে, আগে থেকে বসানো উত্তর ফেরত দেয় */
class FakeCli extends CliConnector implements CliSession
{
    /** @var array<int, string> যা যা পাঠানো হয়েছে (ইউজার, পাসওয়ার্ড, কমান্ড) */
    public array $sent = [];

    /** @var array<int, string> until() যা যা ফেরত দেবে */
    public array $replies = [];

    public bool $closed = false;

    public ?string $fail = null;

    public function open(NetworkDevice $device, int $timeout = 10): CliSession
    {
        if ($this->fail) {
            throw new CliException($this->fail);
        }

        return $this;
    }

    public function until(array $needles, ?int $timeout = null): string
    {
        return array_shift($this->replies) ?? 'OLT#';
    }

    public function send(string $line): void
    {
        $this->sent[] = $line;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
