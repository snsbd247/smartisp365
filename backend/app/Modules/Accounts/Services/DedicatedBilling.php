<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\DedicatedLink;
use App\Modules\Accounts\Models\DedicatedPayment;
use App\Modules\Core\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * ডেডিকেটেড/কর্পোরেট ক্লায়েন্ট: মাস শেষে বিল (Mbps × রেট, মাঝখানে শুরু বা বন্ধ হলে দিন হিসাবে), VAT ও উৎসে কর (AIT)।
 * টাকা পুরোনো বিলে আগে বসে; প্রতিবার সব বিল নতুন করে মেলানো হয়, তাই বিল বা পেমেন্ট বাতিল হলেও হিসাব ঠিক থাকে।
 */
class DedicatedBilling
{
    public function __construct(private Journal $journal, private MoneyRouter $router) {}

    /** ওই মাসে কোন লিংকে কত টাকা (বিল তৈরির আগে দেখানোর জন্যও) */
    public function monthItems(DedicatedClient $client, CarbonInterface $month): array
    {
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $items = [];
        foreach ($client->links as $link) {
            $from = $link->start_date->max($start);
            $to = ($link->end_date ?? $end)->min($end);
            if ($from->gt($to)) {
                continue;
            }
            $days = (int) round($from->diffInDays($to)) + 1;
            $full = $days === $start->daysInMonth;
            $items[] = ['link' => $link, 'description' => $this->describe($link).($full ? '' : " ({$from->format('d-m-Y')} থেকে {$to->format('d-m-Y')})"),
                'mbps' => $link->mbps, 'rate' => $link->rate, 'days' => $full ? null : $days,
                'amount' => round($link->monthly() * ($full ? 1 : $days / $start->daysInMonth), 2)];
        }

        return array_values(array_filter($items, fn ($i) => $i['amount'] > 0));
    }

    /** এক মাসের বিল; ওই মাসের বিল আগে হয়ে থাকলে বা কোনো লিংক চালু না থাকলে null */
    public function monthly(DedicatedClient $client, CarbonInterface $month, string $by = 'manual', float $discount = 0, ?string $note = null): ?DedicatedInvoice
    {
        $start = Carbon::parse($month)->startOfMonth();
        $items = $this->monthItems($client, $start);
        if (! $items) {
            return null;
        }

        return DB::transaction(function () use ($client, $start, $items, $by, $discount, $note) {
            DedicatedClient::lockForUpdate()->findOrFail($client->id);
            if ($this->hasMonth($client, $start, $by === 'auto')) { // অফিস ইচ্ছা করে বাতিল করলে নিজে থেকে আর হয় না
                return null;
            }

            return $this->create($client, $items, $start, $start->copy()->endOfMonth(), $discount, $note, $by);
        });
    }

    public function hasMonth(DedicatedClient $client, CarbonInterface $month, bool $cancelledToo = false): bool
    {
        return DedicatedInvoice::where('dedicated_client_id', $client->id)->when(! $cancelledToo, fn ($q) => $q->where('status', '!=', 'cancelled'))->whereIn('generated_by', ['auto', 'month'])
            ->whereDate('period_start', Carbon::parse($month)->startOfMonth()->toDateString())->exists();
    }

    /**
     * @param  list<array{description: string, amount: float, rate?: float, mbps?: ?float, days?: ?int, link?: ?DedicatedLink}>  $items
     * @param  string  $by  auto / month (মাসিক বিল হাতে) / manual (অন্য বিল) / opening (আগের বকেয়া)
     */
    public function create(DedicatedClient $client, array $items, CarbonInterface $from, CarbonInterface $to, float $discount, ?string $note, string $by): DedicatedInvoice
    {
        return DB::transaction(function () use ($client, $items, $from, $to, $discount, $note, $by) {
            $rate = $by === 'opening' ? 0 : $client->vat_rate;
            $gross = round(array_sum(array_column($items, 'amount')), 2);
            if ($discount > $gross || $gross <= 0) {
                throw new ConflictHttpException('বিলের টাকা শূন্যের বেশি হতে হবে, আর ছাড় বিলের চেয়ে বেশি হতে পারবে না');
            }
            // রেটের ভেতরে VAT থাকলে সেটা বের করে VAT ছাড়া দাম দেখানো হয় (মূসক-৬.৩ এর নিয়ম)
            $net = $client->vat_included && $rate > 0 ? 1 / (1 + $rate / 100) : 1;
            if ($net < 1) {
                $total = round($gross - $discount, 2);
                $vat = round($total - $total * $net, 2);
                $off = round($discount * $net, 2);
                $subtotal = round($total - $vat + $off, 2);
            } else {
                [$subtotal, $off] = [$gross, round($discount, 2)];
                $vat = round(($gross - $off) * $rate / 100, 2);
                $total = round($gross - $off + $vat, 2);
            }
            $issue = Carbon::parse($to)->min(today());
            $invoice = DedicatedInvoice::create([
                'dedicated_client_id' => $client->id, 'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(), 'subtotal' => $subtotal, 'discount' => $off,
                'vat_rate' => $rate, 'vat' => $vat, 'total' => $total, 'paid' => 0, 'due' => $total, 'status' => 'unpaid', 'issue_date' => $issue->toDateString(),
                'due_date' => $issue->copy()->addDays($client->due_days)->toDateString(), 'note' => $note, 'generated_by' => $by, 'created_by' => auth('web')->id(),
            ]);
            $invoice->forceFill(['number' => sprintf('DC-%s-%06d', $issue->format('ym'), $invoice->id)])->saveQuietly();
            $rows = array_map(fn ($i) => ['dedicated_link_id' => ($i['link'] ?? null)?->id, 'description' => mb_substr($i['description'], 0, 255), 'mbps' => $i['mbps'] ?? null,
                'rate' => round(($i['rate'] ?? $i['amount']) * $net, 2), 'days' => $i['days'] ?? null, 'amount' => round($i['amount'] * $net, 2)], array_values($items));
            $rows[count($rows) - 1]['amount'] = round($rows[count($rows) - 1]['amount'] + $subtotal - array_sum(array_column($rows, 'amount')), 2); // পয়সার পার্থক্য শেষ লাইনে
            $invoice->items()->createMany($rows);

            $party = ['dedicated', $client->id];
            $this->journal->post("di:{$invoice->id}", $by === 'opening' ? 'opening' : 'invoice', $issue, "{$client->name}: বিল {$invoice->number}", [
                ['dedicated_receivable', $total, $party], ['discount', $off], [$by === 'opening' ? 'opening_equity' : 'dedicated_income', -$subtotal], ['vat_payable', -$vat],
            ], $client->branch_id, auth('web')->id());
            $this->recalculate($client);

            return $invoice->refresh();
        });
    }

    public function cancelInvoice(DedicatedInvoice $invoice, string $reason): void
    {
        DB::transaction(function () use ($invoice, $reason) {
            $client = DedicatedClient::lockForUpdate()->findOrFail($invoice->dedicated_client_id);
            $invoice->refresh();
            if ($invoice->status === 'cancelled') {
                throw new ConflictHttpException('বিলটি আগেই বাতিল');
            }
            if ($invoice->paid > 0) {
                throw new ConflictHttpException('এই বিলে টাকা জমা হয়েছে। আগে পেমেন্ট বাতিল করুন।');
            }
            $invoice->update(['status' => 'cancelled', 'due' => 0, 'cancel_reason' => $reason]);
            $this->journal->reverse("di:{$invoice->id}:cancel", "di:{$invoice->id}", today(), "বিল {$invoice->number} বাতিল: {$reason}", auth('web')->id());
            $this->recalculate($client);
        });
    }

    /** $data: amount, ait, date, method, money_account_id, reference, note */
    public function pay(DedicatedClient $client, array $data): DedicatedPayment
    {
        return DB::transaction(function () use ($client, $data) {
            $client = DedicatedClient::lockForUpdate()->findOrFail($client->id);
            $amount = round((float) $data['amount'], 2);
            $ait = round((float) ($data['ait'] ?? 0), 2);
            $user = auth('web')->id();
            $payment = DedicatedPayment::create(['dedicated_client_id' => $client->id, 'date' => $data['date'], 'amount' => $amount, 'ait' => $ait, 'method' => $data['method'],
                'money_account_id' => $data['money_account_id'] ?? null, 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'status' => 'valid', 'created_by' => $user]);
            $payment->forceFill(['receipt_no' => sprintf('DR-%s-%06d', now()->format('ym'), $payment->id)])->saveQuietly();
            [$account, $who] = $this->router->received($data['method'], $user, $client->branch_id, $data['money_account_id'] ?? null);
            $this->journal->post("dp:{$payment->id}", 'payment', $data['date'], "{$client->name}: পেমেন্ট {$payment->receipt_no}",
                [[$account, $amount, $who], ['ait', $ait], ['dedicated_receivable', -$amount - $ait, ['dedicated', $client->id]]], $client->branch_id, $user);
            $this->recalculate($client);

            return $payment;
        });
    }

    public function voidPayment(DedicatedPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $client = DedicatedClient::lockForUpdate()->findOrFail($payment->dedicated_client_id);
            $payment->refresh();
            if ($payment->status === 'void') {
                throw new ConflictHttpException('পেমেন্টটি আগেই বাতিল');
            }
            $payment->update(['status' => 'void', 'void_reason' => $reason]);
            $this->journal->reverse("dp:{$payment->id}:void", "dp:{$payment->id}", today(), "পেমেন্ট {$payment->receipt_no} বাতিল: {$reason}", auth('web')->id());
            $this->recalculate($client);
        });
    }

    /** মূসক-৬.৩ এর নম্বর: অর্থবছর (জুলাই–জুন) ধরে ধারাবাহিক, একবার দিলে আর বদলায় না */
    public function challan(DedicatedInvoice $invoice): DedicatedInvoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = DedicatedInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->challan_no) {
                return $invoice;
            }
            if ($invoice->status === 'cancelled' || $invoice->generated_by === 'opening') {
                throw new ConflictHttpException('এই বিলের চালান হয় না');
            }
            $year = $invoice->issue_date->month >= 7 ? $invoice->issue_date->year : $invoice->issue_date->year - 1;
            $prefix = sprintf('%02d%02d-', $year % 100, ($year + 1) % 100);
            $last = DedicatedInvoice::where('challan_no', 'like', "{$prefix}%")->lockForUpdate()->orderByDesc('challan_no')->value('challan_no');
            $invoice->forceFill(['challan_no' => $prefix.sprintf('%05d', (int) substr((string) $last, strlen($prefix)) + 1), 'challan_at' => now()])->saveQuietly();
            AuditLogger::log('challan_issued', $invoice, [], ['number' => $invoice->number, 'challan_no' => $invoice->challan_no]);

            return $invoice;
        });
    }

    /** সব পেমেন্ট পুরোনো বিল থেকে বসিয়ে প্রতিটা বিলের বাকি আর ক্লায়েন্টের ব্যালেন্স */
    public function recalculate(DedicatedClient $client): void
    {
        $credit = round((float) DedicatedPayment::where('dedicated_client_id', $client->id)->where('status', 'valid')->selectRaw('COALESCE(SUM(amount + ait), 0) AS t')->value('t'), 2);
        $balance = -$credit;
        foreach (DedicatedInvoice::where('dedicated_client_id', $client->id)->where('status', '!=', 'cancelled')->orderBy('issue_date')->orderBy('id')->get() as $invoice) {
            $balance += $invoice->total;
            $paid = round(min($invoice->total, max(0, $credit)), 2);
            $credit = round($credit - $paid, 2);
            $due = round($invoice->total - $paid, 2);
            $invoice->forceFill(['paid' => $paid, 'due' => $due, 'status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')])->saveQuietly();
        }
        $client->forceFill(['balance' => round($balance, 2)])->saveQuietly();
    }

    private function describe(DedicatedLink $link): string
    {
        return $link->name.($link->mbps === null ? '' : ' — '.rtrim(rtrim(number_format($link->mbps, 2, '.', ''), '0'), '.').' Mbps');
    }
}
