<?php

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->only(['id', 'receipt_no', 'customer_id', 'amount', 'unallocated', 'method', 'reference', 'status', 'note', 'void_reason']) + [
            'paid_at' => $this->paid_at->toIso8601String(),
            'online' => $this->gateway_transaction_id !== null, // অনলাইন গেটওয়ে থেকে (ধাপ ৫)
            'customer' => $this->whenLoaded('customer', fn () => $this->customer?->only(['id', 'code', 'name', 'mobile', 'address', 'balance'])),
            'collector' => $this->whenLoaded('collector', fn () => $this->collector?->name),
            'invoices' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($a) => [
                'number' => $a->invoice->number, 'amount' => $a->amount, 'description' => $a->invoice->items->pluck('description')->implode(', '),
            ])),
        ];
    }
}
