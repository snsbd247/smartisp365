<?php

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Services\BillingService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Console\Command;
use Throwable;

class BillingRun extends Command
{
    protected $signature = 'billing:run';

    protected $description = 'মেয়াদ শেষের আগে বিল তৈরি, মেয়াদ শেষে বন্ধ (প্রতি ঘণ্টায়; বারবার চালালে দুবার হয় না)';

    public function handle(BillingService $billing, AlertCenter $alerts): int
    {
        try {
            $count = $billing->runDaily();
        } catch (Throwable $e) {
            $alerts->raise('billing:run', 'billing', Alert::CRITICAL, 'স্বয়ংক্রিয় বিলিং থেমে গেছে: '.$e->getMessage());
            throw $e;
        }
        if ($count['failed']) {
            $codes = Customer::withoutGlobalScopes()->whereIn('id', array_keys($count['failed']))->limit(10)->pluck('code')->implode(', ');
            $alerts->raise('billing:run', 'billing', Alert::CRITICAL, count($count['failed'])." জনের বিল বা মেয়াদের কাজ হয়নি ({$codes}), বাকি সবার হয়েছে");
        } else {
            $alerts->resolve('billing:run');
        }
        $this->info("নতুন বিল {$count['invoiced']}টি, বন্ধ হয়েছে {$count['suspended']}টি");

        return self::SUCCESS;
    }
}
