<?php

namespace App\Modules\Customer\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Referral;
use App\Modules\Customer\Support\ReferralSettings;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * পুরোনো কাস্টমার নতুন কাস্টমার আনলে পুরস্কার।
 * নতুন কাস্টমার প্রথমবার টাকা দিলে পুরস্কার পাওনা হয় (earned), তারপর পরের খোলা বিলে ছাড় হয়ে বসে (applied)।
 */
final class ReferralService
{
    public function __construct(private BillingService $billing) {}

    /** কাস্টমারের নিজের কোড — না থাকলে এখানেই তৈরি হয় */
    public function codeFor(Customer $customer): string
    {
        if ($customer->referral_code) {
            return $customer->referral_code;
        }
        do {
            $code = 'R'.Str::upper(Str::random(7));
        } while (Customer::withoutGlobalScopes()->where('referral_code', $code)->exists());
        $customer->forceFill(['referral_code' => $code])->saveQuietly();

        return $code;
    }

    /** কোড দিয়ে যে কাস্টমার এনেছে তাকে খোঁজে */
    public function byCode(string $code): ?Customer
    {
        $code = Str::upper(trim($code));

        return $code === '' ? null : Customer::withoutGlobalScopes()->where('referral_code', $code)->first();
    }

    /** নতুন কাস্টমারকে রেফারেলের সাথে জুড়ে দেয়। ভুল কোড বা নিজের কোড হলে বাধা। */
    public function attach(Customer $referred, string $code): Referral
    {
        if (! ReferralSettings::get('enabled')) {
            throw new ConflictHttpException('রেফারেল এখন বন্ধ আছে');
        }
        $referrer = $this->byCode($code);
        if (! $referrer || $referrer->id === $referred->id) {
            throw new ConflictHttpException('রেফারেল কোডটি ঠিক নয়');
        }
        if (Referral::where('referred_customer_id', $referred->id)->exists()) {
            throw new ConflictHttpException('এই কাস্টমারের রেফারেল আগেই আছে');
        }
        $referral = Referral::create([
            'referrer_customer_id' => $referrer->id, 'referred_customer_id' => $referred->id,
            'code' => $referrer->referral_code, 'reward_amount' => (float) ReferralSettings::get('reward_amount'),
            'status' => 'pending',
        ]);
        AuditLogger::log('referral_added', $referral, [], ['referrer' => $referrer->code, 'referred' => $referred->code]);

        $this->welcomeDiscount($referred);

        return $referral;
    }

    /** নতুন কাস্টমারের নিজের ছাড় — প্রথম খোলা বিলে একবার */
    private function welcomeDiscount(Customer $referred): void
    {
        $amount = (float) ReferralSettings::get('reward_referred');
        $invoice = $amount > 0 ? Invoice::where('customer_id', $referred->id)->whereIn('status', Invoice::OPEN)
            ->orderBy('due_date')->orderBy('id')->first() : null;
        if ($invoice) {
            $this->billing->applyReward($invoice, $amount, 'রেফারেলে নতুন সংযোগের ছাড়');
        }
    }

    /** কাস্টমার টাকা দিলে: তাকে যে এনেছে তার পুরস্কার পাওনা হয় */
    public function onPayment(Customer $customer): void
    {
        $referral = Referral::where('referred_customer_id', $customer->id)->where('status', 'pending')->first();
        if (! $referral) {
            return;
        }
        if ($referral->reward_amount <= 0) {
            $referral->update(['status' => 'cancelled']);

            return;
        }
        // শুধু পাওনা লেখা হয়; বিলে বসে `referrals:apply` কমান্ডে (ব্রাঞ্চ স্কোপ ছাড়া, লক ছাড়াই নিরাপদে)
        $referral->update(['status' => 'earned', 'earned_at' => now()]);
    }

    /** পাওনা পুরস্কারগুলো খোলা বিলে ছাড় হিসেবে বসায়; বিল না থাকলে পরেরবারের জন্য থেকে যায় */
    public function applyEarned(?Customer $referrer): float
    {
        if (! $referrer) {
            return 0;
        }
        $total = 0;
        foreach (Referral::where('referrer_customer_id', $referrer->id)->where('status', 'earned')->orderBy('id')->get() as $referral) {
            $invoice = Invoice::where('customer_id', $referrer->id)->whereIn('status', Invoice::OPEN)
                ->orderBy('due_date')->orderBy('id')->first();
            if (! $invoice) {
                break;
            }
            $given = $this->billing->applyReward($invoice, $referral->reward_amount, 'রেফারেল পুরস্কার');
            if ($given <= 0) {
                break;
            }
            $referral->update(['status' => 'applied', 'applied_at' => now(), 'invoice_id' => $invoice->id,
                'reward_amount' => $given]);
            $total += $given;
        }

        return round($total, 2);
    }

    /** পোর্টাল ও Studio তে দেখানোর হিসাব */
    public function summary(Customer $customer): array
    {
        $rows = Referral::where('referrer_customer_id', $customer->id)->get();

        return [
            'enabled' => (bool) ReferralSettings::get('enabled'),
            'code' => $this->codeFor($customer),
            'reward_amount' => (float) ReferralSettings::get('reward_amount'),
            'total' => $rows->count(),
            'pending' => $rows->where('status', 'pending')->count(),
            'earned' => round((float) $rows->where('status', 'earned')->sum('reward_amount'), 2),
            'applied' => round((float) $rows->where('status', 'applied')->sum('reward_amount'), 2),
        ];
    }
}
