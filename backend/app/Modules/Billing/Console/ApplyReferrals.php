<?php

namespace App\Modules\Billing\Console;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Referral;
use App\Modules\Customer\Services\ReferralService;
use Illuminate\Console\Command;

/** পাওনা রেফারেল পুরস্কার খোলা বিলে ছাড় হিসেবে বসায় (প্রতিদিন) */
class ApplyReferrals extends Command
{
    protected $signature = 'referrals:apply';

    protected $description = 'পাওনা রেফারেল পুরস্কার বিলে বসায়';

    public function handle(ReferralService $referrals): int
    {
        $total = 0;
        foreach (Referral::where('status', 'earned')->distinct()->pluck('referrer_customer_id') as $id) {
            $total += $referrals->applyEarned(Customer::withoutGlobalScopes()->find($id));
        }
        $this->info("রেফারেল পুরস্কার বসানো হয়েছে: ৳{$total}");

        return self::SUCCESS;
    }
}
