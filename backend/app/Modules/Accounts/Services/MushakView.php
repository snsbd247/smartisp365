<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Billing\Models\Invoice;

/**
 * মূসক-৬.৩ ছকের জন্য বিলকে এক চেহারায় আনা — সাধারণ কাস্টমারের বিল আর ডেডিকেটেড বিল
 * দুটোই একই আকারে আসে, তাই প্রিন্টের ছক একটাই (frontend: components/mushak/Challan63.jsx)।
 * ৬.২ বিক্রয় পুস্তকও এই লাইনগুলোই ব্যবহার করে।
 */
final class MushakView
{
    public function challan(Invoice|DedicatedInvoice $invoice): array
    {
        $dedicated = $invoice instanceof DedicatedInvoice;
        $buyer = $dedicated ? $invoice->client : $invoice->customer;
        $net = round((float) $invoice->subtotal - (float) $invoice->discount, 2);
        $rate = $dedicated ? (float) $invoice->vat_rate : ($net > 0 ? round((float) $invoice->vat / $net * 100, 2) : 0.0);

        return [
            'id' => $invoice->id,
            'kind' => $dedicated ? 'dedicated' : 'customer',
            'bill_number' => $invoice->number,
            'challan_no' => $invoice->challan_no,
            'challan_at' => $invoice->challan_at?->toIso8601String(),
            'status' => $invoice->status,
            'date' => ($dedicated ? $invoice->issue_date : $invoice->created_at)->toDateString(),
            'seller' => Mushak::seller(),
            'buyer' => [
                'name' => $dedicated ? $buyer?->name : trim("{$buyer?->code} {$buyer?->name}"),
                'bin' => $dedicated ? $buyer?->bin : null,
                'address' => $buyer?->address,
                // সরবরাহের গন্তব্যস্থল — আলাদা ঠিকানা না থাকলে ক্রেতার ঠিকানাই
                'destination' => $buyer?->address,
                'mobile' => $buyer?->mobile,
            ],
            'vat_rate' => $rate,
            'lines' => $this->lines($invoice, $net, $rate),
            'totals' => ['net' => $net, 'sd' => 0.0, 'vat' => round((float) $invoice->vat, 2), 'total' => round((float) $invoice->total, 2)],
        ];
    }

    /** বিলের প্রতিটা লাইনে ছাড় ভাগ করে VAT ছাড়া দাম, তারপর ভ্যাট; পয়সার পার্থক্য শেষ লাইনে */
    private function lines(Invoice|DedicatedInvoice $invoice, float $net, float $rate): array
    {
        $items = $invoice->items->map(fn ($item) => [
            'description' => $item->description,
            'unit' => ($item->mbps ?? null) ? 'Mbps' : 'সেবা',
            'qty' => (float) ($item->mbps ?? 1),
            'amount' => (float) $item->amount,
        ])->all();
        if (! $items) {
            $items = [['description' => 'ইন্টারনেট সেবা', 'unit' => 'সেবা', 'qty' => 1.0, 'amount' => (float) $invoice->subtotal]];
        }
        $gross = round(array_sum(array_column($items, 'amount')), 2);
        foreach ($items as $i => $item) {
            $items[$i]['net'] = $gross > 0 ? round($item['amount'] * $net / $gross, 2) : 0.0;
        }
        $items = $this->settle($items, 'net', $net);
        foreach ($items as $i => $item) {
            $items[$i]['vat'] = round($item['net'] * $rate / 100, 2);
        }
        $items = $this->settle($items, 'vat', round((float) $invoice->vat, 2));

        return array_map(fn ($item) => [
            'description' => $item['description'], 'unit' => $item['unit'], 'qty' => $item['qty'],
            'unit_price' => round($item['net'] / max($item['qty'], 1), 2), 'net' => $item['net'],
            'sd_rate' => 0.0, 'sd' => 0.0, 'vat_rate' => $rate, 'vat' => $item['vat'], 'total' => round($item['net'] + $item['vat'], 2),
        ], $items);
    }

    private function settle(array $items, string $key, float $total): array
    {
        $last = count($items) - 1;
        $items[$last][$key] = round($items[$last][$key] + $total - array_sum(array_column($items, $key)), 2);

        return $items;
    }
}
