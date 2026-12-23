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

    protected $description = 'মেয়াদ শেষ হওয়ার আগে কাস্টমারকে রিমাইন্ডার SMS (প্রতিদিন সকাল ১০টায়; একই মেয়াদের জন্য একবার)';

    public function handle(CustomerNotifier $notifier): int
    {
        $days = (int) SmsSettings::get('expiry_reminder_days');
        if ($days <= 0 || ! SmsService::template('expiry_reminder')) {
            $this->info('রিমাইন্ডার বন্ধ');

            return self::SUCCESS;
        }
        $sent = 0;
        CustomerService::with('package')->where('status', 'active')
            ->whereBetween('expiry_at', [now(), now()->addDays($days)->endOfDay()])
            ->where(fn ($q) => $q->whereNull('expiry_reminded_for')->orWhereRaw('expiry_reminded_for <> DATE(expiry_at)'))
            ->chunkById(200, function ($services) use ($notifier, &$sent) {
                foreach ($services as $service) {
                    $customer = Customer::withoutGlobalScopes()->find($service->customer_id);
                    // ফ্রি কাস্টমার বা যার অগ্রিম দিয়ে পরের বিল শোধ হয়ে আছে তাকে নয়
                    if (! $customer || $customer->status !== 'active' || ($customer->balance <= 0 && $this->renewed($service))) {
                        $service->forceFill(['expiry_reminded_for' => $service->expiry_at->toDateString()])->saveQuietly();

                        continue;
                    }
                    $sent += (int) $notifier->expiryReminder($service, $customer);
                    $service->forceFill(['expiry_reminded_for' => $service->expiry_at->toDateString()])->saveQuietly();
                }
            });
        $this->info("রিমাইন্ডার: {$sent}টি");

        return self::SUCCESS;
    }

    /** পরের মেয়াদের বিল আগেই পরিশোধ হয়ে আছে (মেয়াদ শেষে নিজেই বাড়বে না, তবে টাকা দেওয়া আছে) */
    private function renewed(CustomerService $service): bool
    {
        return $service->invoices()->where('status', 'paid')->where('period_start', '>', $service->expiry_at->toDateString())->exists();
    }
}
