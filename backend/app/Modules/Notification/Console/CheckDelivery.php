<?php

namespace App\Modules\Notification\Console;

use App\Modules\Notification\Services\SmsDelivery;
use Illuminate\Console\Command;

class CheckDelivery extends Command
{
    protected $signature = 'sms:delivery';

    protected $description = 'প্রোভাইডারকে জিজ্ঞেস করে পাঠানো SMS ফোনে পৌঁছেছে কি না জানা (প্রতি ১৫ মিনিটে)';

    public function handle(SmsDelivery $delivery): int
    {
        $this->info('ডেলিভারি রিপোর্ট: '.$delivery->poll().'টি');

        return self::SUCCESS;
    }
}
