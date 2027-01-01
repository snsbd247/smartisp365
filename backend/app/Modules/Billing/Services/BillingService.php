<?php

namespace App\Modules\Billing\Services;

use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\MushakService;
use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Services\ReferralService;
use App\Modules\Customer\Services\ResellerService;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Notification\Services\CustomerNotifier;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * বিল, পেমেন্ট, লেজার ও মেয়াদের সব নিয়ম এক জায়গায় (architecture.md §৭ ছ)।
 * - প্রতিটি কাজ কাস্টমারের সারি লক করে, তাই একই সময়ে দুই জায়গা থেকে পেমেন্ট এলেও হিসাব মেলে।
 * - customers.balance = লেজারের debit - credit। পেমেন্ট সবচেয়ে পুরোনো বিলে আগে বসে; বাড়তিটা অগ্রিম।
 * - বিল পুরো পরিশোধ হলে কানেকশনের মেয়াদ বাড়ে, বকেয়ার কারণে বন্ধ থাকলে চালু হয়।
 */
class BillingService
{
    // ── কানেকশন ────────────────────────────────────────────

    /**
     * @param  string  $firstBill  full / prorated / none
     * @param  ?int  $dueDays  প্রথম বিল দেওয়ার সময়; null = সেটিংস অনুযায়ী
     */
    public function openService(Customer $customer, array $data, CarbonInterface $start, string $firstBill, float $otc = 0, ?CarbonInterface $expiry = null, ?int $dueDays = null): CustomerService
    {
        return $this->locked($customer->id, function (Customer $customer) use ($data, $start, $firstBill, $otc, $expiry, $dueDays) {
            $service = new CustomerService($data + ['customer_id' => $customer->id]);
            $service->status = 'active';
            $service->expiry_at = $expiry?->copy()->endOfDay();
            $service->save();
            $service->setRelation('customer', $customer);

            if ($customer->status === 'free') {
                $service->update(['expiry_at' => null]);
            } else {
                $items = $otc > 0 ? [['সংযোগ ফি', $otc, 'otc']] : [];
                $period = null;
                if ($firstBill !== 'none') {
                    [$end, $amount, $type] = $this->firstPeriod($service, $start, $firstBill);
                    array_unshift($items, [$this->periodLabel($service, $start, $end), $amount, $type]);
                    $period = [$start, $end];
                    // প্রথম বিল দেওয়ার জন্য কয়েক দিন চলবে; পরিশোধ হলে পুরো মেয়াদ
                    $service->update(['expiry_at' => $start->copy()->addDays($dueDays ?? (int) BillingSettings::get('first_due_days'))->endOfDay()]);
                }
                if ($items) {
                    $due = $firstBill === 'none' ? today() : $service->expiry_at;
                    $this->createInvoice($customer, $items, $due, $service, $period, $firstBill === 'none' ? 0 : $this->discountFor($service, $items[0][1]), 'manual');
                }
            }
            $this->syncCustomerStatus($customer);

            return $service;
        });
    }

    /** পরের মেয়াদের বিল। $manual = স্টাফ নিজে চাইলে (আগে বাতিল করা হয়ে থাকলেও) */
    public function nextInvoice(CustomerService $service, bool $manual = false): ?Invoice
    {
        return $this->locked($service->customer_id, function (Customer $customer) use ($service, $manual) {
            $service = CustomerService::with('package')->findOrFail($service->id);
            $start = $service->expiry_at?->copy()->addSecond()->startOfDay();
            $refusal = match (true) {
                $customer->status === 'free' || ! $start => 'ফ্রি কানেকশনে বিল হয় না',
                $customer->status === 'left' || $service->status === 'disabled' => 'কানেকশনটি বন্ধ',
                $service->invoices()->whereIn('status', Invoice::OPEN)->whereNotNull('period_end')->exists() => 'আগের মেয়াদের বিল এখনো বাকি আছে',
                ! $manual && $service->invoices()->where('status', 'cancelled')->where('period_start', '>=', $start->toDateString())->exists() => 'বাতিল করা হয়েছে',
                default => null,
            };
            if ($refusal) {
                return $manual ? throw new ConflictHttpException($refusal) : null;
            }

            // নির্দিষ্ট তারিখের কাস্টমারের মেয়াদ সেই তারিখে না মিললে (মেয়াদ বদলানো, ক্ষতিপূরণ, import) পরের তারিখ পর্যন্ত আনুপাতিক বিল
            [$end, $amount, $type] = $this->aligned($service) && $start->day !== $service->billing_day
                ? $this->firstPeriod($service, $start, 'prorated') : [$this->periodEnd($service, $start), $service->fee(), 'monthly'];
            $due = $start->copy()->subDay();

            return $this->createInvoice($customer, [[$this->periodLabel($service, $start, $end), $amount, $type], ...$this->rentItems($service)],
                $due->isPast() ? today() : $due, $service, [$start, $end], $this->discountFor($service, $amount), $manual ? 'manual' : 'auto');
        });
    }

    public function setServiceStatus(CustomerService $service, string $status, ?string $reason = null): void
    {
        // ফেজ ৩: রাউটারে enable/disable এখান থেকেই queue হবে
        $from = $service->status;
        $service->update(['status' => $status, 'suspend_reason' => $reason]);
        $this->syncCustomerStatus($service->customer()->withoutGlobalScopes()->first());
        if ($from !== $status) {
            app(CustomerNotifier::class)->serviceStatus($service, $from, $status, $reason); // বকেয়ায় বন্ধ / আবার চালুর SMS
        }
    }

    /**
     * অস্থায়ী মেয়াদ: কাস্টমার কয়েক দিনের মধ্যে টাকা দেবে বলেছে। এই সময়ে বকেয়ার কারণে বন্ধ হয় না (বন্ধ থাকলে চালু হয়);
     * পার হলে বিল না দিলে billing:run আবার বন্ধ করে। বিল পরিশোধ পর্যন্ত একবারই; আবার দিতে $again (billing.manage)।
     */
    public function tempExtend(CustomerService $service, int $days, string $reason, bool $again = false): CarbonInterface
    {
        return $this->locked($service->customer_id, function (Customer $customer) use ($service, $days, $reason, $again) {
            $service->refresh();
            $until = today()->addDays($days)->endOfDay();
            $refusal = match (true) {
                in_array($customer->status, ['free', 'left'], true) || $service->status === 'disabled' || ! $service->expiry_at => 'এই কানেকশনে অস্থায়ী মেয়াদ দেওয়া যায় না',
                $service->status === 'suspended' && $service->suspend_reason !== 'due' => 'কানেকশনটি হাতে বন্ধ করা হয়েছে',
                (bool) $service->temp_extend_until?->isFuture() => 'অস্থায়ী মেয়াদ এখনো চলছে ('.$service->temp_extend_until->format('d-m-Y').' পর্যন্ত)',
                $service->temp_extend_until && ! $again => 'বিল পরিশোধের আগে একবার অস্থায়ী মেয়াদ দেওয়া হয়েছে। আবার দিতে বিল ম্যানেজের অনুমতি লাগবে।',
                $service->expiry_at->copy()->addDays($service->grace_days)->gte($until) => 'মেয়াদ এখনো এর চেয়ে বেশি দিন আছে',
                default => null,
            };
            if ($refusal) {
                throw new ConflictHttpException($refusal);
            }
            $old = $service->temp_extend_until;
            $service->forceFill(['temp_extend_until' => $until])->saveQuietly();
            if ($service->status === 'suspended') { // বকেয়ায় বন্ধ ছিল (হাতে বন্ধ হলে উপরেই ফেরত)
                $this->renewFromToday($service);
                $this->setServiceStatus($service, 'active');
            }
            AuditLogger::log('temp_extended', $service, ['temp_extend_until' => $old?->toIso8601String()],
                ['temp_extend_until' => $until->toIso8601String(), 'days' => $days, 'reason' => $reason]);

            return $until;
        });
    }

    /**
     * ক্ষতিপূরণ (নেটওয়ার্ক বন্ধ ছিল): চালু কানেকশনের মেয়াদ N দিন বাড়ে, পরের মেয়াদের বকেয়া বিলও সরে যায়।
     * নির্দিষ্ট তারিখের কাস্টমারের বিলের শেষ তারিখ একই থাকে; বাড়তি দিনগুলোর টাকা সেই বিল থেকে মওকুফ হয়।
     */
    public function shiftExpiry(CustomerService $service, int $days, string $reason): bool
    {
        return $this->locked($service->customer_id, function () use ($service, $days, $reason) {
            $service = CustomerService::with('package')->find($service->id);
            if (! $service || $service->status !== 'active' || ! $service->expiry_at) {
                return false;
            }
            $old = $service->expiry_at->copy();
            $service->forceFill(['expiry_at' => $old->copy()->addDays($days)])->saveQuietly();

            $next = $service->invoices()->whereIn('status', Invoice::OPEN)->whereNotNull('period_start')->where('period_start', '>', $old->toDateString())->get();
            foreach ($next as $invoice) {
                $start = $invoice->period_start->copy()->addDays($days);
                $end = $this->aligned($service) ? $invoice->period_end : $invoice->period_end->copy()->addDays($days);
                $start = $start->gt($end) ? $end->copy() : $start;
                $invoice->update(['period_start' => $start, 'period_end' => $end, 'due_date' => $invoice->due_date->copy()->addDays($days)]);
                $invoice->items()->whereIn('item_type', ['monthly', 'prorated'])->update(['description' => $this->periodLabel($service, $start, $end)]);
                if ($this->aligned($service)) {
                    $length = (int) $invoice->period_start->copy()->subDays($days)->diffInDays($end) + 1;
                    $monthly = (float) $invoice->items()->whereIn('item_type', ['monthly', 'prorated'])->sum('amount');
                    $amount = round(min($invoice->due, max(0, $monthly - $invoice->discount) * min(1, $days / max(1, $length))), 2);
                    if ($amount > 0) {
                        $this->waiveInvoice($invoice, $amount, "{$days} দিনের ক্ষতিপূরণ: {$reason}");
                    }
                }
            }
            AuditLogger::log('expiry_extended', $service, ['expiry_at' => $old->toIso8601String()],
                ['expiry_at' => $service->expiry_at->toIso8601String(), 'days' => $days, 'reason' => $reason]);

            return true;
        });
    }

    public function setExpiry(CustomerService $service, CarbonInterface $date): void
    {
        $service->update(['expiry_at' => $date->copy()->endOfDay()]);
        if ($service->suspend_reason === 'due' && $service->expiry_at->isFuture()) {
            $this->setServiceStatus($service, 'active');
        }
    }

    /** active / free / left */
    public function setCustomerStatus(Customer $customer, string $status): void
    {
        $this->locked($customer->id, function (Customer $customer) use ($status) {
            $was = $customer->status;
            // বন্ধের তারিখ রিপোর্টের জন্য; ফিরে এলে মুছে যায়
            $customer->update(['status' => $status, 'left_at' => $status === 'left' ? ($was === 'left' ? $customer->left_at : today()) : null]);
            foreach ($customer->services as $service) {
                if ($status === 'left') {
                    $service->update(['status' => 'disabled', 'suspend_reason' => null]);
                } elseif ($status === 'free') {
                    $service->update(['status' => 'active', 'suspend_reason' => null, 'expiry_at' => null]);
                } elseif ($was === 'left' || $was === 'free') {
                    // ফিরে এসেছে: আজকের মেয়াদ দিয়ে চালু, পরের বিল সাথে সাথেই তৈরি হবে
                    $service->update(['status' => 'active', 'suspend_reason' => null, 'expiry_at' => $service->expiry_at?->isFuture() ? $service->expiry_at : today()->endOfDay()]);
                }
            }
            if ($status === 'active') {
                $customer->update(['status' => 'pending']);
                $this->syncCustomerStatus($customer);
            }
        });
    }

    /** কাস্টমারের স্ট্যাটাস আসে তার কানেকশনগুলো থেকে (free ও left বাদে) */
    public function syncCustomerStatus(Customer $customer): void
    {
        if (in_array($customer->status, ['free', 'left'], true)) {
            return;
        }
        $statuses = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('customer_id', $customer->id)->pluck('status');
        $status = $statuses->contains('active') ? 'active' : ($statuses->contains('suspended') ? 'suspended' : 'pending');
        if ($customer->status !== $status) {
            $customer->update(['status' => $status]);
        }
    }

    // ── বিল ────────────────────────────────────────────────

    /** @param  list<array{0: string, 1: float, 2: string}>  $items  [বিবরণ, টাকা, ধরন] */
    public function manualInvoice(Customer $customer, array $items, CarbonInterface $dueDate, float $discount = 0, ?string $note = null): Invoice
    {
        $invoice = $this->locked($customer->id, fn (Customer $customer) => $this->createInvoice($customer, $items, $dueDate, discount: $discount, by: 'manual', note: $note));
        AuditLogger::log('created', $invoice, [], ['total' => $invoice->total, 'customer' => $customer->code]);

        return $invoice;
    }

    public function cancelInvoice(Invoice $invoice, string $reason): void
    {
        $this->locked($invoice->customer_id, function (Customer $customer) use ($invoice, $reason) {
            $invoice->refresh();
            if (! in_array($invoice->status, Invoice::OPEN, true) || $invoice->paid > 0) {
                throw new ConflictHttpException($invoice->status === 'cancelled' ? 'বিলটি আগেই বাতিল' : 'এই বিলে টাকা জমা হয়েছে। আগে পেমেন্ট বাতিল করুন।');
            }
            $amount = $invoice->due;
            $invoice->update(['status' => 'cancelled', 'due' => 0, 'note' => $reason]);
            $this->ledger($customer, 'adjustment', $invoice, 0, $amount, "বিল {$invoice->number} বাতিল: {$reason}");
            AuditLogger::log('invoice_cancelled', $invoice, [], ['total' => $amount, 'reason' => $reason]);
        });
    }

    /** বাকি টাকা থেকে মওকুফ (কারণসহ)। বড় অঙ্কে আগে অনুমোদন লাগে — BillingController::waiveInvoice */
    public function waiveInvoice(Invoice $invoice, float $amount, string $reason): void
    {
        $this->locked($invoice->customer_id, function (Customer $customer) use ($invoice, $amount, $reason) {
            $invoice->refresh();
            $amount = round($amount, 2);
            if (! in_array($invoice->status, Invoice::OPEN, true) || $amount > $invoice->due) {
                throw new ConflictHttpException('মওকুফ বিলের বাকি টাকার চেয়ে বেশি হতে পারবে না');
            }
            $invoice->update(['waived' => round($invoice->waived + $amount, 2), 'total' => round($invoice->total - $amount, 2)]);
            $this->ledger($customer, 'adjustment', $invoice, 0, $amount, "বিল {$invoice->number} এ মওকুফ: {$reason}");
            $this->refreshInvoice($invoice);
            AuditLogger::log('invoice_waived', $invoice, [], ['amount' => $amount, 'reason' => $reason]);
        });
    }

    /**
     * বিলে পুরস্কার বা কুপনের ছাড় বসায় (রেফারেল, কুপন)। বাকির চেয়ে বেশি হলে যতটুকু বসে ততটুকুই।
     *
     * @return float আসলে যত টাকা ছাড় বসল
     */
    public function applyReward(Invoice $invoice, float $amount, string $note): float
    {
        return $this->locked($invoice->customer_id, function (Customer $customer) use ($invoice, $amount, $note) {
            $invoice->refresh();
            $amount = round(min($amount, $invoice->due), 2);
            if (! in_array($invoice->status, Invoice::OPEN, true) || $amount <= 0) {
                return 0.0;
            }
            $invoice->update(['waived' => round($invoice->waived + $amount, 2), 'total' => round($invoice->total - $amount, 2)]);
            $this->ledger($customer, 'adjustment', $invoice, 0, $amount, $note);
            $this->refreshInvoice($invoice);
            AuditLogger::log('invoice_reward', $invoice, [], ['amount' => $amount, 'note' => $note]);

            return $amount;
        });
    }

    /** ApprovalService থেকে: অনুমোদিত মওকুফ */
    public function approveWaiver(ApprovalRequest $approval): void
    {
        $this->waiveInvoice(Invoice::findOrFail($approval->ref_id), $approval->amount, $approval->reason);
    }

    // ── পেমেন্ট ────────────────────────────────────────────

    /** @param  ?int  $moneyAccountId  টাকা কোন হিসাবে গেল; null = মাধ্যম ও সংগ্রাহক দেখে নিজে (Accounts/MoneyRouter) */
    public function pay(Customer $customer, float $amount, string $method, ?int $collectedBy, ?CarbonInterface $paidAt = null, ?string $reference = null, ?string $note = null, ?int $moneyAccountId = null): Payment
    {
        $payment = $this->locked($customer->id, function (Customer $customer) use ($amount, $method, $collectedBy, $paidAt, $reference, $note, $moneyAccountId) {
            $amount = round($amount, 2);
            $payment = Payment::create([
                'receipt_no' => Str::uuid(), 'customer_id' => $customer->id, 'amount' => $amount, 'unallocated' => $amount, 'method' => $method,
                'collected_by' => $collectedBy, 'paid_at' => $paidAt ?? now(), 'reference' => $reference, 'note' => $note, 'status' => 'verified',
                'money_account_id' => $moneyAccountId,
            ]);
            $payment->receipt_no = $this->number('RCP', $payment->id);
            $payment->saveQuietly();
            $this->ledger($customer, 'payment', $payment, 0, $amount, "পেমেন্ট {$payment->receipt_no}");
            $this->applyCredit($customer);
            $payment->refresh();
            if ($method !== 'deposit') {
                app(CustomerNotifier::class)->paymentReceived($payment, $customer); // পেমেন্টের SMS (মেয়াদ বাড়ার পরে)
            }

            return $payment;
        });
        app(ReferralService::class)->onPayment($customer); // যে এনেছে তার পুরস্কার পাওনা হয় (লক ছাড়ার পর)

        return $payment;
    }

    /** ভুল পেমেন্ট বাতিল: বিল আবার বাকি হয়, বাড়ানো মেয়াদ ফেরত যায় */
    public function voidPayment(Payment $payment, string $reason, int $userId): void
    {
        $this->locked($payment->customer_id, function (Customer $customer) use ($payment, $reason, $userId) {
            $payment->refresh();
            if ($payment->status !== 'verified') {
                throw new ConflictHttpException('পেমেন্টটি আগেই বাতিল');
            }
            if ($payment->method === 'deposit') {
                throw new ConflictHttpException('জামানত সমন্বয়ের পেমেন্ট বাতিল করা যায় না');
            }
            $invoices = $payment->allocations()->with('invoice')->get()->map->invoice;
            $payment->allocations()->delete();
            $payment->update(['status' => 'void', 'unallocated' => 0, 'voided_by' => $userId, 'voided_at' => now(), 'void_reason' => $reason]);
            $this->ledger($customer, 'refund', $payment, $payment->amount, 0, "পেমেন্ট {$payment->receipt_no} বাতিল: {$reason}");
            foreach ($invoices as $invoice) {
                $this->refreshInvoice($invoice);
            }
            if ($payment->method === 'reseller_balance') {
                app(ResellerService::class)->refund($payment);
            }
            $this->applyCredit($customer); // অন্য কোনো অগ্রিম থাকলে সেটা বসবে
        });
    }

    /** কাস্টমারের জমা থাকা (অগ্রিম) টাকা ফেরত: লেজারে ওঠে, পেমেন্টের না-বসা অংশ কমে */
    public function refundAdvance(Customer $customer, Voucher $voucher): void
    {
        $this->locked($customer->id, function (Customer $customer) use ($voucher) {
            $payments = Payment::where('customer_id', $customer->id)->where('status', 'verified')->where('unallocated', '>', 0)->orderByDesc('id')->get();
            $free = round(min(-$customer->balance, $payments->sum('unallocated')), 2);
            if ($voucher->amount > $free) {
                throw new ConflictHttpException($free > 0 ? 'কাস্টমারের জমা আছে ৳'.number_format($free, 2).', এর বেশি ফেরত দেওয়া যায় না' : 'কাস্টমারের কোনো টাকা জমা নেই');
            }
            $left = $voucher->amount;
            foreach ($payments as $payment) {
                $part = round(min($left, $payment->unallocated), 2);
                $payment->forceFill(['unallocated' => round($payment->unallocated - $part, 2)])->saveQuietly();
                $left = round($left - $part, 2);
            }
            $this->ledger($customer, 'cash_refund', $voucher, $voucher->amount, 0, "জমা টাকা ফেরত {$voucher->voucher_no}".($voucher->note ? ": {$voucher->note}" : ''));
        });
    }

    // ── স্বয়ংক্রিয় (billing:run) ───────────────────────────

    /** @return array{invoiced: int, suspended: int, failed: array<int, string>} failed = customer_id => কারণ */
    public function runDaily(): array
    {
        $count = ['invoiced' => 0, 'suspended' => 0, 'failed' => []];
        // একজনের হিসাবে সমস্যা হলে বাকি সবার বিল যেন আটকে না থাকে
        $each = function (CustomerService $service, Closure $work) use (&$count) {
            try {
                return $work();
            } catch (Throwable $e) {
                report($e);
                $count['failed'][$service->customer_id] = $e->getMessage();

                return false;
            }
        };
        if (BillingSettings::get('auto_invoice')) {
            CustomerService::where('status', 'active')
                ->where('expiry_at', '<=', now()->addDays((int) BillingSettings::get('invoice_days_before'))->endOfDay())
                ->whereHas('customer', fn ($q) => $q->where('status', 'active'))
                ->whereDoesntHave('invoices', fn ($q) => $q->whereIn('status', Invoice::OPEN)->whereNotNull('period_end'))
                ->chunkById(200, function ($services) use (&$count, $each) {
                    foreach ($services as $service) {
                        $count['invoiced'] += $each($service, fn () => $this->nextInvoice($service)) ? 1 : 0;
                    }
                });
        }
        if (BillingSettings::get('auto_suspend')) {
            CustomerService::where('status', 'active')->where('expiry_at', '<', now())
                ->where(fn ($q) => $q->whereNull('temp_extend_until')->orWhere('temp_extend_until', '<', now()))
                ->whereHas('customer', fn ($q) => $q->whereNotIn('status', ['free', 'left']))
                ->chunkById(200, function ($services) use (&$count, $each) {
                    foreach ($services as $service) {
                        // পেমেন্টের সাথে ধাক্কা না লাগে, তাই লকের ভেতরে আবার দেখা
                        $count['suspended'] += (int) $each($service, fn () => $this->locked($service->customer_id, function () use ($service) {
                            $service->refresh();
                            if ($service->status !== 'active' || ! $service->expiry_at?->copy()->addDays($service->grace_days)->isPast()
                                || $service->temp_extend_until?->isFuture()) {
                                return false;
                            }
                            $this->setServiceStatus($service, 'suspended', 'due');

                            return true;
                        }));
                    }
                });
        }

        return $count;
    }

    // ── ভেতরের কাজ ─────────────────────────────────────────

    /** @param  ?array{0: CarbonInterface, 1: CarbonInterface}  $period */
    private function createInvoice(Customer $customer, array $items, CarbonInterface $dueDate, ?CustomerService $service = null, ?array $period = null, float $discount = 0, string $by = 'auto', ?string $note = null): Invoice
    {
        $subtotal = round(array_sum(array_column($items, 1)), 2);
        $discount = round(min($discount, $subtotal), 2);
        $rate = (float) BillingSettings::get('vat_percent');
        // inclusive = প্যাকেজের দামের ভেতরেই ভ্যাট, তাই দাম থেকে ভ্যাট আলাদা করা হয়; exclusive = দামের উপর যোগ
        if ($rate > 0 && BillingSettings::get('vat_mode') === 'inclusive') {
            [$items, $subtotal, $discount, $vat] = $this->exVat($items, $subtotal, $discount, $rate);
        } else {
            $vat = round(($subtotal - $discount) * $rate / 100, 2);
        }
        $total = round($subtotal - $discount + $vat, 2);

        $invoice = Invoice::create([
            'number' => Str::uuid(), 'customer_id' => $customer->id, 'customer_service_id' => $service?->id,
            'period_start' => $period[0] ?? null, 'period_end' => $period[1] ?? null,
            'subtotal' => $subtotal, 'discount' => $discount, 'vat' => $vat, 'total' => $total, 'paid' => 0, 'due' => $total,
            'status' => 'unpaid', 'due_date' => $dueDate, 'generated_by' => $by, 'note' => $note, 'created_by' => Auth::guard('web')->id(),
        ]);
        $invoice->update(['number' => $this->number('INV', $invoice->id)]);
        foreach ($items as [$description, $amount, $type]) {
            $invoice->items()->create(['description' => $description, 'qty' => 1, 'unit_price' => $amount, 'amount' => $amount, 'item_type' => $type]);
        }
        app(MushakService::class)->issueQuietly($invoice); // মূসক-৬.৩: BIN দেওয়া থাকলে বিলের সাথেই চালান নম্বর
        $this->ledger($customer, 'invoice', $invoice, $total, 0, "বিল {$invoice->number}");
        $total > 0 ? $this->applyCredit($customer) : $this->refreshInvoice($invoice);
        $invoice->refresh();
        if ($by === 'auto' && $invoice->due > 0) {
            app(CustomerNotifier::class)->billCreated($invoice, $customer); // মাসিক অটো বিলের SMS (অগ্রিম থেকে শোধ হয়ে গেলে নয়)
        }

        return $invoice;
    }

    /**
     * inclusive ভ্যাট: দামের ভেতর থেকে ভ্যাট আলাদা করা হয় — কাস্টমারের মোট টাকা একই থাকে।
     * পয়সার পার্থক্য শেষ আইটেমে বসে।
     *
     * @param  array<int, array{0: string, 1: float, 2: string}>  $items
     * @return array{0: array<int, array{0: string, 1: float, 2: string}>, 1: float, 2: float, 3: float}
     */
    private function exVat(array $items, float $subtotal, float $discount, float $rate): array
    {
        $ex = fn (float $amount) => round($amount * 100 / (100 + $rate), 2);
        $net = $ex($subtotal);
        foreach ($items as $i => $item) {
            $items[$i][1] = $ex((float) $item[1]);
        }
        $last = count($items) - 1;
        $items[$last][1] = round($items[$last][1] + $net - array_sum(array_column($items, 1)), 2);
        $payable = round($subtotal - $discount, 2);

        // মোট টাকা যেন হুবহু ঠিক থাকে: ছাড় ও ভ্যাট দুটোই নিট দাম থেকে হিসাব
        return [$items, $net, round($net - $ex($payable), 2), round($payable - $ex($payable), 2)];
    }

    /** জমা থাকা টাকা পুরোনো বিল থেকে শুরু করে বসায় */
    private function applyCredit(Customer $customer): void
    {
        $payments = Payment::where('customer_id', $customer->id)->where('status', 'verified')->where('unallocated', '>', 0)->orderBy('id')->get();
        if ($payments->isEmpty()) {
            return;
        }
        $invoices = Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)->orderBy('due_date')->orderBy('id')->get();
        foreach ($invoices as $invoice) {
            $need = $invoice->due;
            foreach ($payments as $payment) {
                $amount = round(min($need, $payment->unallocated), 2);
                if ($amount <= 0) {
                    continue;
                }
                PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $amount]);
                $payment->unallocated = round($payment->unallocated - $amount, 2);
                $payment->saveQuietly();
                $need = round($need - $amount, 2);
            }
            if ($need === $invoice->due) {
                break; // আর জমা নেই
            }
            $this->refreshInvoice($invoice);
        }
    }

    /** পেমেন্ট অনুযায়ী paid, due ও status; পরিশোধ হলে মেয়াদ বাড়ে, পরিশোধ ফিরে গেলে মেয়াদও ফেরে */
    private function refreshInvoice(Invoice $invoice): void
    {
        $wasPaid = $invoice->status === 'paid';
        $paid = round((float) $invoice->allocations()->sum('amount'), 2);
        $due = round($invoice->total - $paid, 2);
        $status = $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
        $invoice->update(['paid' => $paid, 'due' => $due, 'status' => $status, 'paid_at' => $status === 'paid' ? ($invoice->paid_at ?? now()) : null]);

        if ($status === 'paid' && ! $wasPaid) {
            $this->extendService($invoice);
        } elseif ($wasPaid && $status !== 'paid' && $invoice->previous_expiry_at && $service = $invoice->service) {
            $service->update(['expiry_at' => $invoice->previous_expiry_at]);
            $invoice->update(['previous_expiry_at' => null]);
        }
    }

    private function extendService(Invoice $invoice): void
    {
        $service = $invoice->service;
        if (! $service || $service->trashed() || ! $invoice->period_end) {
            return;
        }
        $suspendedForDue = $service->status === 'suspended' && $service->suspend_reason === 'due';
        if ($suspendedForDue) {
            $this->renewFromToday($service, $invoice);
        }
        $invoice->update(['previous_expiry_at' => $service->expiry_at]);
        $expiry = $invoice->period_end->copy()->endOfDay();
        if (! $service->expiry_at || $expiry->gt($service->expiry_at)) {
            $service->update(['expiry_at' => $expiry]);
        }
        if ($service->temp_extend_until) {
            $service->forceFill(['temp_extend_until' => null])->saveQuietly(); // কথা রেখেছে; পরের বার আবার দেওয়া যাবে
        }
        if ($suspendedForDue && $service->expiry_at->isFuture()) {
            $this->setServiceStatus($service, 'active');
        }
    }

    /**
     * বকেয়ায় বন্ধ লাইন আবার চালু হলে (টাকা দিয়ে বা অস্থায়ী মেয়াদে): যত দিন বন্ধ ছিল তার টাকা নেওয়া হয় না,
     * খোলা বিলের মেয়াদ আজ থেকে। নির্দিষ্ট বিলিং তারিখ থাকলে বা নিয়ম "আগের মেয়াদ থেকে" হলে নয়।
     */
    private function renewFromToday(CustomerService $service, ?Invoice $invoice = null): void
    {
        if ($service->billing_day || BillingSettings::get('renew_from') !== 'payment') {
            return;
        }
        $invoice ??= $service->invoices()->whereIn('status', Invoice::OPEN)->whereNotNull('period_start')->oldest('period_start')->first();
        if (! $invoice?->period_start?->lt(today())) {
            return;
        }
        $end = $this->periodEnd($service, today());
        $invoice->update(['period_start' => today(), 'period_end' => $end]);
        $invoice->items()->whereIn('item_type', ['monthly', 'prorated'])->update(['description' => $this->periodLabel($service, today(), $end)]);
    }

    private function ledger(Customer $customer, string $type, Invoice|Payment|Voucher $ref, float $debit, float $credit, string $note): void
    {
        $customer->balance = round($customer->balance + $debit - $credit, 2);
        $customer->saveQuietly();
        CustomerTransaction::create([
            'customer_id' => $customer->id, 'type' => $type, 'ref_type' => strtolower(class_basename($ref)), 'ref_id' => $ref->id,
            'debit' => $debit, 'credit' => $credit, 'balance_after' => $customer->balance, 'note' => mb_substr($note, 0, 255),
            'created_by' => Auth::guard('web')->id(), 'created_at' => now(),
        ]);
    }

    /** @return array{0: CarbonInterface, 1: float, 2: string}  [শেষ দিন, টাকা, ধরন] */
    private function firstPeriod(CustomerService $service, CarbonInterface $start, string $mode): array
    {
        $fee = $service->fee();
        if ($mode === 'prorated' && $start->day !== $service->billing_day) {
            $next = $this->nextBillingDay($start, $service->billing_day);
            $days = (int) $start->diffInDays($next);
            $cycle = (int) $next->copy()->subMonthNoOverflow()->diffInDays($next);

            return [$next->subDay(), round($fee * $days / $cycle, 2), 'prorated'];
        }

        return [$this->periodEnd($service, $start), $fee, 'monthly'];
    }

    private function periodEnd(CustomerService $service, CarbonInterface $start): CarbonInterface
    {
        $end = $service->package->periodEnd($start);
        if ($this->aligned($service)) {
            // নির্দিষ্ট তারিখের কাস্টমার: মেয়াদ সবসময় ওই তারিখের আগের দিন শেষ
            $end = $this->nextBillingDay($start->copy()->addMonthsNoOverflow($service->package->validity - 1), $service->billing_day)->subDay();
        }

        return $end;
    }

    /** মাসের নির্দিষ্ট তারিখে বিল হয় এমন কানেকশন */
    private function aligned(CustomerService $service): bool
    {
        return $service->billing_day && $service->package->validity_unit === 'month';
    }

    private function nextBillingDay(CarbonInterface $after, int $day): CarbonInterface
    {
        $date = $after->copy()->startOfDay()->day($day);

        return $date->gt($after->copy()->startOfDay()) ? $date : $date->addMonthNoOverflow();
    }

    /** মাসিক ছাড়; আংশিক মাসে আনুপাতিক */
    private function discountFor(CustomerService $service, float $amount): float
    {
        $fee = $service->fee();

        return $fee > 0 ? round($service->discount * min(1, $amount / $fee), 2) : 0;
    }

    private function periodLabel(CustomerService $service, CarbonInterface $start, CarbonInterface $end): string
    {
        return "{$service->package->name} ({$start->format('d-m-Y')} থেকে {$end->format('d-m-Y')})";
    }

    /** ভাড়ায় দেওয়া ডিভাইসের ভাড়া — শুধু মাসিক প্যাকেজের বিলে (ধাপ ৬) */
    private function rentItems(CustomerService $service): array
    {
        if ($service->package?->validity_unit !== 'month') {
            return [];
        }

        return CustomerDevice::with('product:id,name')->where('customer_service_id', $service->id)->where('status', 'installed')
            ->where('ownership', 'rent')->where('monthly_rent', '>', 0)->get()
            ->map(fn (CustomerDevice $d) => ['ডিভাইস ভাড়া — '.($d->product?->name ?? 'ডিভাইস'), (float) $d->monthly_rent * max(1, (int) $service->package->validity), 'rent'])
            ->all();
    }

    private function number(string $prefix, int $id): string
    {
        return sprintf('%s-%s-%06d', $prefix, now()->format('ym'), $id);
    }

    /** @template T @param  callable(Customer): T  $work @return T */
    private function locked(int $customerId, callable $work): mixed
    {
        return DB::transaction(fn () => $work(Customer::lockForUpdate()->findOrFail($customerId)), 3);
    }
}
