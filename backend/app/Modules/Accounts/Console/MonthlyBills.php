<?php

namespace App\Modules\Accounts\Console;

use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Services\DedicatedBilling;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Services\PurchaseService;
use Illuminate\Console\Command;
use Throwable;

/** গত মাসের ডেডিকেটেড ক্লায়েন্টের বিল আর মাসিক বিল দেওয়া ভেন্ডরের (Upstream) বিল; রোজ চলে, একবারই তৈরি হয় */
class MonthlyBills extends Command
{
    protected $signature = 'accounts:monthly';

    protected $description = 'গত মাসের ডেডিকেটেড ক্লায়েন্ট ও ভেন্ডরের বিল তৈরি';

    public function handle(DedicatedBilling $billing, PurchaseService $purchases, Journal $journal): int
    {
        if (! AccountSettings::get('dedicated_auto')) {
            return self::SUCCESS;
        }
        $month = today()->startOfMonth()->subMonth();
        $made = ['client' => 0, 'vendor' => 0];
        $failed = 0;
        foreach (DedicatedClient::with('links')->where('status', 'active')->get() as $client) {
            try {
                $made['client'] += $billing->monthly($client, $month, 'auto') ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }
        foreach (Vendor::where('is_active', true)->where('monthly_bill', '>', 0)->get() as $vendor) {
            // বাতিল করা বিলও ধরা হয়, না হলে ইচ্ছা করে বাতিল করলে পরের দিন আবার তৈরি হতো
            if (VendorBill::where('vendor_id', $vendor->id)->whereDate('month', $month->toDateString())->exists()) {
                continue;
            }
            try {
                $purchases->bill($vendor, ['account_id' => $vendor->monthly_account_id ?? $journal->id('bandwidth'), 'date' => $month->copy()->endOfMonth()->toDateString(), 'month' => $month->toDateString(),
                    'amount' => $vendor->monthly_bill, 'note' => 'মাসিক বিল'], true);
                $made['vendor']++;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }
        $this->info("ক্লায়েন্টের বিল {$made['client']}টা, ভেন্ডরের বিল {$made['vendor']}টা".($failed ? ", আটকেছে {$failed}টা" : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
