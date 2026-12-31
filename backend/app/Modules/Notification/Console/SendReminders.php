<?php

namespace App\Modules\Notification\Console;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Notification\Services\CustomerNotifier;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Notification\Services\SmsSettings;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'sms:reminders';

    protected $description = 'মেয়াদ শেষের আগে কাস্টমারকে রিমাইন্ডার SMS (প্রতিদিন সকাল ১০টায়; সেটিংসের প্রতিটি দিনে একবার করে, যেমন ৭/৩/১)';

    public function handle(CustomerNotifier $notifier): int
    {
        $offsets = SmsSettings::reminderOffsets();
        if (! $offsets || ! SmsService::template('expiry_reminder')) {
            $this->info('রিমাইন্ডার বন্ধ');

            return self::SUCCESS;
        }
        $sent = 0;
        $window = max($offsets);
        CustomerService::with('package')->where('status', 'active')
            ->whereBetween('expiry_at', [now(), now()->addDays($window)->endOfDay()])
            ->chunkById(200, function ($services) use ($notifier, $offsets, &$sent) {
                foreach ($services as $service) {
                    $date = $service->expiry_at->toDateString();
                    $done = $this->done($service, $date);
                    $left = (int) now()->startOfDay()->diffInDays($service->expiry_at->copy()->startOfDay(), false);
                    // যে দিনগুলোর সময় হয়ে গেছে অথচ যায়নি, তার মধ্যে সবচেয়ে বড়টা
                    $due = null;
                    foreach ($offsets as $o) {
                        if ($left <= $o && ! in_array($o, $done, true)) {
                            $due = $o;
                            break;
                        }
                    }
                    if ($due === null) {
                        continue;
                    }
                    $customer = Customer::withoutGlobalScopes()->find($service->customer_id);
                    // ফ্রি কাস্টমার বা যার অগ্রিম দিয়ে পরের বিল শোধ হয়ে আছে তাকে নয়
                    if ($customer && $customer->status === 'active' && ! ($customer->balance <= 0 && $this->renewed($service))) {
                        $sent += (int) $notifier->expiryReminder($service, $customer);
                    }
                    // আজকের দিনে যেগুলোর সময় পেরিয়ে গেছে সবগুলোই শেষ ধরা হয়, যাতে একদিনে কয়েকটা SMS না যায়
                    $this->mark($service, $date, array_merge($done, array_filter($offsets, fn ($o) => $o >= $left)));
                }
            });
        $this->info("রিমাইন্ডার: {$sent}টি");

        return self::SUCCESS;
    }

    /** এই মেয়াদে আগে কোন কোন দিনের রিমাইন্ডার গেছে */
    private function done(CustomerService $service, string $date): array
    {
        [$for, $list] = array_pad(explode(':', (string) $service->expiry_reminded_offsets, 2), 2, '');
        if ($for !== $date) {
            return [];
        }

        return array_map('intval', array_filter(explode(',', $list), 'strlen'));
    }

    private function mark(CustomerService $service, string $date, array $offsets): void
    {
        $offsets = array_values(array_unique($offsets));
        rsort($offsets);
        $service->forceFill([
            'expiry_reminded_for' => $date,
            'expiry_reminded_offsets' => $date.':'.implode(',', $offsets),
        ])->saveQuietly();
    }

    /** পরের মেয়াদের বিল আগেই পরিশোধ হয়ে আছে (মেয়াদ শেষে নিজেই বাড়বে না, তবে টাকা দেওয়া আছে) */
    private function renewed(CustomerService $service): bool
    {
        return $service->invoices()->where('status', 'paid')->where('period_start', '>', $service->expiry_at->toDateString())->exists();
    }
}
