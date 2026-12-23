<?php

namespace App\Modules\Notification\Services\Sms;

/** একটা SMS প্রোভাইডার। নম্বর আসে 8801XXXXXXXXX ফরম্যাটে। */
interface SmsGateway
{
    public function name(): string;

    public function send(string $to, string $message): SmsResult;

    /** প্রোভাইডারের ব্যালেন্স (লেখা হিসেবে); না জানা গেলে null */
    public function balance(): ?string;
}
