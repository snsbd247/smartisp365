<?php

namespace App\Modules\Notification\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Notification\Jobs\SendPush;
use App\Modules\Notification\Models\CustomerAppDevice;
use App\Modules\Support\Models\Ticket;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * কাস্টমারকে অটো SMS (সেটিংস → SMS এ টেমপ্লেট চালু থাকলে), আর অ্যাপ থাকলে push (টেমপ্লেট বা মোবাইল ছাড়াও)।
 * বিলিং/টিকেটের transaction এর ভেতর থেকে ডাকা হয়; SMS এর সমস্যায় মূল কাজ কখনো থামে না।
 */
class CustomerNotifier
{
    /** Excel ইমপোর্টের মতো বড় কাজে SMS বন্ধ রাখতে */
    private static bool $muted = false;

    public function __construct(private SmsService $sms) {}

    public static function muted(callable $work): mixed
    {
        $before = self::$muted;
        self::$muted = true;
        try {
            return $work();
        } finally {
            self::$muted = $before;
        }
    }

    public function billCreated(Invoice $invoice, Customer $customer): void
    {
        $this->notify($customer, 'bill_created', [
            'amount' => self::money($invoice->total), 'invoice' => $invoice->number, 'due_date' => $invoice->due_date?->format('d-m-Y'),
        ]);
    }

    public function paymentReceived(Payment $payment, Customer $customer): void
    {
        $this->notify($customer, 'payment_received', [
            'amount' => self::money($payment->amount), 'receipt' => $payment->receipt_no, 'expiry' => $this->expiry($customer),
        ]);
    }

    public function expiryReminder(CustomerService $service, Customer $customer): bool
    {
        return $this->notify($customer, 'expiry_reminder', [
            'expiry' => $service->expiry_at?->format('d-m-Y'), 'package' => $service->package?->name,
            'days' => max(0, (int) ceil(now()->diffInHours($service->expiry_at, false) / 24)),
        ]);
    }

    public function serviceStatus(CustomerService $service, string $from, string $to, ?string $reason): void
    {
        $customer = $service->customer()->withoutGlobalScopes()->first();
        if (! $customer) {
            return;
        }
        if ($to === 'suspended' && $reason === 'due') {
            $this->notify($customer, 'service_suspended', []);
        } elseif ($from === 'suspended' && $to === 'active') {
            $this->notify($customer, 'service_reactivated', ['expiry' => $service->expiry_at?->format('d-m-Y')]);
        }
    }

    public function ticket(Ticket $ticket, string $key): void
    {
        if ($customer = $ticket->customer()->withoutGlobalScopes()->first()) {
            $this->notify($customer, $key, ['ticket' => $ticket->number]);
        }
    }

    private function notify(Customer $customer, string $key, array $vars): bool
    {
        if (self::$muted || $customer->status === 'left') {
            return false;
        }
        $this->push($customer, $key, $vars);
        if (! $customer->mobile) {
            return false;
        }
        try {
            $template = SmsService::template($key);
            if (! $template) {
                return false;
            }
            $body = SmsService::fill($template->body, $vars + [
                'name' => $customer->name, 'code' => $customer->code, 'due' => self::money(max(0, (float) $customer->balance)),
            ]);

            return $this->sms->send($customer->mobile, $body, ['customer_id' => $customer->id, 'template_key' => $key]) !== null;
        } catch (Throwable $e) {
            Log::warning("অটো SMS ({$key}) তৈরি হয়নি: ".$e->getMessage());

            return false;
        }
    }

    /** অ্যাপে push; transaction শেষ হলে queue তে যায়, ব্যর্থ হলেও SMS বা মূল কাজে প্রভাব নেই */
    private function push(Customer $customer, string $key, array $vars): void
    {
        try {
            if (! CustomerAppDevice::where('customer_id', $customer->id)->exists()) {
                return;
            }
            $message = match ($key) {
                'bill_created' => ['নতুন বিল', "৳{$vars['amount']} টাকার বিল তৈরি হয়েছে, পরিশোধের শেষ তারিখ {$vars['due_date']}"],
                'payment_received' => ['পেমেন্ট পাওয়া গেছে', "৳{$vars['amount']} পেমেন্ট পেয়েছি, রসিদ {$vars['receipt']}"],
                'expiry_reminder' => ['মেয়াদ শেষ হতে যাচ্ছে', "আপনার লাইনের মেয়াদ {$vars['expiry']} তারিখে শেষ হবে"],
                'service_suspended' => ['লাইন বন্ধ', 'বকেয়ার কারণে আপনার লাইন বন্ধ হয়েছে, বিল পরিশোধ করুন'],
                'service_reactivated' => ['লাইন চালু', 'আপনার লাইন আবার চালু হয়েছে'],
                'ticket_created' => ['সাপোর্ট টিকেট', "আপনার টিকেট {$vars['ticket']} নেওয়া হয়েছে"],
                'ticket_resolved' => ['সাপোর্ট টিকেট', "আপনার টিকেট {$vars['ticket']} সমাধান হয়েছে"],
                default => null,
            };
            if ($message) {
                SendPush::dispatch($customer->id, $message[0], $message[1], ['type' => $key])->afterCommit();
            }
        } catch (Throwable $e) {
            Log::warning("Push ({$key}) তৈরি হয়নি: ".$e::class);
        }
    }

    private function expiry(Customer $customer): ?string
    {
        $date = $customer->services()->whereIn('status', ['active', 'suspended'])->max('expiry_at');

        return $date ? date('d-m-Y', strtotime($date)) : '—';
    }

    public static function money(float|int|string|null $amount): string
    {
        $amount = round((float) $amount, 2);

        return fmod($amount, 1.0) === 0.0 ? number_format($amount, 0, '.', ',') : number_format($amount, 2, '.', ',');
    }
}
