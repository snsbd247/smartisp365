<?php

namespace App\Modules\Customer\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Models\ResellerPackageRate;
use App\Modules\Customer\Models\ResellerTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * রিসেলারের ব্যালেন্স (prepaid): আগে টাকা জমা দেয়, কাস্টমারের বিল দিলে ব্যালেন্স থেকে কাটে, কমিশন সাথে সাথে ফেরত আসে।
 * ব্যালেন্স সর্বোচ্চ credit_limit পর্যন্ত ঋণাত্মক হতে পারে।
 * লকের ক্রম সবসময় কাস্টমার → রিসেলার, যাতে দুটো কাজ একে অন্যের জন্য আটকে না থাকে।
 */
class ResellerService
{
    public function __construct(private BillingService $billing) {}

    public function topUp(Reseller $reseller, float $amount, string $method, ?string $reference, ?string $note, ?int $moneyAccountId = null): void
    {
        DB::transaction(function () use ($reseller, $amount, $method, $reference, $note, $moneyAccountId) {
            $this->entry($this->lock($reseller->id), 'topup', 0, $amount, compact('method', 'reference', 'note') + ['money_account_id' => $moneyAccountId]);
        });
        AuditLogger::log('reseller_topup', $reseller, [], ['amount' => $amount, 'method' => $method, 'reference' => $reference]);
    }

    /** ভুল ঠিক করা বা টাকা ফেরত: + বাড়ে, - কমে। টাকা হাতবদল হলে কোন হিসাব থেকে/এ সেটা $moneyAccountId */
    public function adjust(Reseller $reseller, float $amount, string $reason, ?int $moneyAccountId = null): void
    {
        DB::transaction(function () use ($reseller, $amount, $reason, $moneyAccountId) {
            $this->entry($this->lock($reseller->id), 'adjustment', max(0, -$amount), max(0, $amount), ['note' => $reason, 'money_account_id' => $moneyAccountId]);
        });
        AuditLogger::log('reseller_adjusted', $reseller, [], ['amount' => $amount, 'reason' => $reason]);
    }

    /**
     * কাস্টমারের বিল রিসেলারের ব্যালেন্স থেকে পরিশোধ। বিল পুরোটা দিতে হয়, আংশিক নয়;
     * তাই "fixed" কমিশন একটা বিলে একবারই আসে।
     *
     * @param  ?int  $uptoInvoice  এই বিল পর্যন্ত (পুরোনো থেকে); null = সব বকেয়া
     * @param  ?CustomerService  $renew  বিল না থাকলে এই কানেকশনের পরের মাসের বিল বানিয়ে পরিশোধ
     */
    public function recharge(Reseller $reseller, Customer $customer, ?int $uptoInvoice = null, ?CustomerService $renew = null): Payment
    {
        return DB::transaction(function () use ($reseller, $customer, $uptoInvoice, $renew) {
            $customer = Customer::lockForUpdate()->findOrFail($customer->id);
            $reseller = $this->lock($reseller->id);
            if ($renew) {
                $this->billing->nextInvoice($renew, manual: true);
            }
            $invoices = Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)->orderBy('due_date')->orderBy('id')->get();
            if ($uptoInvoice) {
                $position = $invoices->search(fn ($i) => $i->id === $uptoInvoice);
                $invoices = $position === false ? $invoices->take(0) : $invoices->take($position + 1);
            }
            if ($invoices->isEmpty()) {
                throw new ConflictHttpException('কোনো বকেয়া বিল নেই');
            }

            $amount = round($invoices->sum('due'), 2);
            $commission = round($invoices->sum(fn ($invoice) => $this->commission($reseller, $invoice)), 2);
            $available = round((float) $reseller->balance + (float) $reseller->credit_limit, 2);
            if ($amount - $commission > $available) {
                throw new ConflictHttpException('ব্যালেন্স যথেষ্ট নয়। লাগবে ৳'.number_format($amount - $commission, 2).', আছে ৳'.number_format($available, 2));
            }

            $payment = $this->billing->pay($customer, $amount, 'reseller_balance', Auth::guard('web')->id());
            $link = ['payment_id' => $payment->id, 'customer_id' => $customer->id];
            $this->entry($reseller, 'recharge', $amount, 0, $link + ['note' => $payment->receipt_no]);
            if ($commission != 0) {
                // ঋণাত্মক = রেটের চেয়ে কম দামে বিক্রি; পার্থক্যটা রিসেলারের ব্যালেন্স থেকে কাটে
                $this->entry($reseller, 'commission', max(0, -$commission), max(0, $commission), $link + ['note' => $payment->receipt_no]);
            }

            return $payment;
        }, 3);
    }

    /** অফিস থেকে পেমেন্ট বাতিল হলে: টাকা ফেরত, কমিশন কেটে নেওয়া */
    public function refund(Payment $payment): void
    {
        $rows = ResellerTransaction::where('payment_id', $payment->id)->whereIn('type', ['recharge', 'commission'])->get();
        if ($rows->isEmpty()) {
            return;
        }
        $reseller = $this->lock($rows[0]->reseller_id);
        $link = ['payment_id' => $payment->id, 'customer_id' => $payment->customer_id, 'note' => "{$payment->receipt_no} বাতিল"];
        $this->entry($reseller, 'refund', 0, $rows->sum('debit'), $link);
        if ($commission = $rows->sum('credit')) {
            $this->entry($reseller, 'commission', $commission, 0, $link);
        }
    }

    /**
     * শুধু মাসিক বিলে; সংযোগ ফি বা আগের বকেয়ায় নয়। VAT এর উপর নয়।
     * প্যাকেজের রেট ঠিক করা থাকলে রিসেলার সেই রেটই দেয়: কমিশন = কাস্টমারের দাম - রেট
     * (কাস্টমারের দাম রেটের কম হলে কমিশন ঋণাত্মক, মানে রিসেলারকে বাকিটা দিতে হয়)।
     */
    public function commission(Reseller $reseller, Invoice $invoice): float
    {
        if (! $invoice->period_end || $invoice->total <= 0) {
            return 0;
        }
        $monthly = (float) $invoice->items()->whereIn('item_type', ['monthly', 'prorated'])->sum('amount');
        // ছাড় ও মওকুফ মাসিক বিলের উপরেই ধরা হয়; আংশিক পরিশোধ থাকলে শুধু বাকি অংশে
        $share = $invoice->due / $invoice->total;
        $net = max(0, $monthly - $invoice->discount - $invoice->waived);

        if ($rate = $this->rate($reseller, $invoice)) {
            $fee = $invoice->service?->fee() ?: $monthly;
            $cost = $rate * min(1, $fee > 0 ? $monthly / $fee : 1); // আংশিক মাসে আনুপাতিক

            return round(($net - $cost) * $share, 2);
        }
        $base = $net * $share;
        $value = (float) $reseller->commission_value;

        return round($reseller->commission_type === 'percent' ? $base * $value / 100 : min($value, $base), 2);
    }

    private function rate(Reseller $reseller, Invoice $invoice): ?float
    {
        $package = $invoice->service?->package_id;

        return $package ? ResellerPackageRate::where('reseller_id', $reseller->id)->where('package_id', $package)->value('rate') : null;
    }

    /** লেনদেনের তালিকা (Studio ও রিসেলার প্যানেল) */
    public function ledger(Request $request, Reseller $reseller): Builder
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.type' => ['nullable', Rule::in(ResellerTransaction::TYPES)],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
        ])['filter'] ?? [];

        return ResellerTransaction::with('customer')->where('reseller_id', $reseller->id)
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', "{$v} 00:00:00"))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', "{$v} 23:59:59"))
            ->latest('id');
    }

    private function lock(int $id): Reseller
    {
        return Reseller::lockForUpdate()->findOrFail($id);
    }

    private function entry(Reseller $reseller, string $type, float $debit, float $credit, array $extra): void
    {
        $reseller->balance = round((float) $reseller->balance - $debit + $credit, 2);
        $reseller->saveQuietly();
        ResellerTransaction::create([
            'reseller_id' => $reseller->id, 'type' => $type, 'debit' => $debit, 'credit' => $credit,
            'balance_after' => $reseller->balance, 'created_by' => Auth::guard('web')->id(), 'created_at' => now(),
        ] + $extra);
    }
}
