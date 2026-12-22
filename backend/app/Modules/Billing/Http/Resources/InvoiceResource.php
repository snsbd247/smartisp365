<?php

namespace App\Modules\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Billing\Models\Invoice */
class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->only(['id', 'number', 'customer_id', 'subtotal', 'discount', 'vat', 'waived', 'total', 'paid', 'due', 'status', 'generated_by', 'note']) + [
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'is_overdue' => $this->due > 0 && $this->due_date->lt(today()),
            'created_at' => $this->created_at->toIso8601String(),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer?->only(['id', 'code', 'name', 'mobile', 'address'])),
            'items' => $this->whenLoaded('items', fn () => $this->items->map->only(['description', 'amount', 'item_type'])),
            'payments' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($a) => [
                'id' => $a->payment_id, 'receipt_no' => $a->payment->receipt_no, 'amount' => $a->amount, 'paid_at' => $a->payment->paid_at->toIso8601String(),
            ])),
        ];
    }
}
