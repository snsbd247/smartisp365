<?php

namespace App\Modules\Payment\Console;

use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Console\Command;

/** callback না আসা অনলাইন পেমেন্ট গেটওয়েকে জিজ্ঞেস করে মেলানো (প্রতি ৫ মিনিটে; ২৪ ঘণ্টা পর expired) */
class VerifyOnlinePayments extends Command
{
    protected $signature = 'payments:verify';

    protected $description = 'শেষ না হওয়া অনলাইন পেমেন্ট গেটওয়ের সাথে মেলানো';

    public function handle(OnlinePaymentService $payments): int
    {
        $done = $payments->verifyPending();
        if ($done['checked'] > 0) {
            $this->info("যাচাই {$done['checked']}টা, সফল {$done['success']}টা");
        }

        return self::SUCCESS;
    }
}
