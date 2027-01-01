<?php

namespace App\Modules\Olt\Services\Cli;

/** OLT এর কমান্ড লাইনের একটা চালু সংযোগ (Telnet)। টেস্টে এর নকল বসানো হয়। */
interface CliSession
{
    /** এই লেখাগুলোর একটা না আসা পর্যন্ত পড়ে, যা পড়া হলো তা ফেরত দেয় */
    public function until(array $needles, ?int $timeout = null): string;

    public function send(string $line): void;

    public function close(): void;
}
