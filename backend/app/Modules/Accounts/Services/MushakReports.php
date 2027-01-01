<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * সরকারি ছকের মূসক রিপোর্ট: ৬.২ (বিক্রয় হিসাব পুস্তক), ৬.১ (ক্রয় হিসাব পুস্তক) ও ৯.১ (দাখিলপত্র)।
 * মাস ধরে হিসাব হয় (দাখিল মাসভিত্তিক), পুরো কোম্পানির — ব্রাঞ্চ আলাদা করা হয় না।
 * AccountReports এর `vat` / `vat91` প্যানেলের সারাংশ; এগুলো ছাপার ছকের হুবহু সারি।
 */
final class MushakReports
{
    /** মূসক-৬.২: সাধারণ কাস্টমারের বিল ও ডেডিকেটেড বিল একসাথে, তারিখের ক্রমে */
    public function sales(string $month): array
    {
        [$from, $to] = $this->period($month);

        $rows = Invoice::withoutGlobalScopes()->with(['customer' => fn ($q) => $q->withoutGlobalScopes(), 'items'])
            ->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
            ->where('generated_by', '!=', 'opening')->get()
            ->map(fn (Invoice $i) => $this->sale($i, $i->created_at->toDateString(), trim("{$i->customer?->code} {$i->customer?->name}"), null, $i->customer?->address))
            ->concat(DedicatedInvoice::with(['client', 'items'])
                ->whereDate('issue_date', '>=', $from)->whereDate('issue_date', '<=', $to)
                ->where('generated_by', '!=', 'opening')->get()
                ->map(fn (DedicatedInvoice $i) => $this->sale($i, $i->issue_date->toDateString(), (string) $i->client?->name, $i->client?->bin, $i->client?->address)))
            ->sortBy(['date', 'challan_no'])->values();

        $live = $rows->reject(fn (array $row) => $row['cancelled']);

        return ['month' => $month, 'seller' => Mushak::seller(), 'rows' => $rows->all(), 'totals' => $this->totals($live, ['net', 'sd', 'vat', 'total'])];
    }

    /** মূসক-৬.১: সরবরাহকারীর বিল; বিলের মোট টাকার ভেতরেই ভ্যাট, সেটাই রেয়াতযোগ্য */
    public function purchases(string $month): array
    {
        [$from, $to] = $this->period($month);

        $rows = VendorBill::with(['vendor', 'account'])->where('status', 'active')
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->orderBy('date')->orderBy('id')->get()
            ->map(fn (VendorBill $bill) => [
                'date' => $bill->date->toDateString(),
                'challan_no' => $bill->supplier_challan_no,
                'challan_date' => $bill->date->toDateString(), // সরবরাহকারীর চালানের আলাদা তারিখ রাখা হয় না, বিলের তারিখই
                'supplier' => (string) $bill->vendor?->name,
                'supplier_bin' => $bill->vendor?->bin,
                'address' => $bill->vendor?->address,
                'description' => $bill->note ?: ($bill->account?->name ?? 'ক্রয় ও সেবা'),
                'qty' => 1.0,
                'unit' => 'সেবা',
                'net' => round($bill->amount - $bill->vat_amount, 2),
                'sd' => 0.0,
                'vat' => round($bill->vat_amount, 2),
                'total' => round($bill->amount, 2),
                'rebate' => round($bill->vat_amount, 2),
            ]);

        return ['month' => $month, 'seller' => Mushak::seller(), 'rows' => $rows->all(), 'totals' => $this->totals($rows, ['net', 'sd', 'vat', 'total', 'rebate'])];
    }

    /**
     * মূসক-৯.১ দাখিলপত্র: ৬.২ ও ৬.১ এর মোট থেকেই অংশভিত্তিক ডেটা। বিক্রয়ের ভ্যাট থেকে ক্রয়ের
     * রেয়াত বাদ দিলে যা থাকে তা-ই সরকারকে দিতে হবে; রেয়াত বেশি হলে প্রদেয় ০, বাকিটা পরের মাসে যায়।
     */
    public function ret(string $month): array
    {
        $sales = $this->sales($month)['totals'];
        $purchase = $this->purchases($month)['totals'];
        $rebate = $purchase['rebate'];
        $net = round($sales['vat'] - $rebate, 2);

        return [
            'month' => $month,
            'seller' => Mushak::seller(),
            'sales' => $sales,
            'purchase' => ['net' => $purchase['net'], 'vat' => $purchase['vat'], 'total' => $purchase['total']],
            'rebate' => $rebate,
            'payable' => max($net, 0.0),
            'carry' => max(-$net, 0.0),
        ];
    }

    private function sale(Invoice|DedicatedInvoice $invoice, string $date, string $buyer, ?string $bin, ?string $address): array
    {
        $mbps = round((float) $invoice->items->sum('mbps'), 2);
        $description = $invoice->items->pluck('description')->filter()->unique()->implode(', ');

        return [
            'date' => $date,
            'challan_no' => $invoice->challan_no,
            'challan_date' => $invoice->challan_at?->toDateString(),
            'buyer' => $buyer,
            'buyer_bin' => $bin,
            'address' => $address,
            'description' => $description ?: 'ইন্টারনেট সেবা',
            'qty' => $mbps > 0 ? $mbps : 1.0,
            'unit' => $mbps > 0 ? 'Mbps' : 'সেবা',
            'net' => round($invoice->subtotal - $invoice->discount, 2),
            'sd' => 0.0,
            'vat' => round((float) $invoice->vat, 2),
            'total' => round((float) $invoice->total, 2),
            'cancelled' => $invoice->status === 'cancelled',
        ];
    }

    /** @param  list<string>  $keys */
    private function totals(Collection $rows, array $keys): array
    {
        return array_combine($keys, array_map(fn (string $key) => round($rows->sum($key), 2), $keys));
    }

    /** @return array{0: string, 1: string} */
    private function period(string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }
}
