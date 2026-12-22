<?php

namespace App\Modules\Customer\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Customer\Models\ResellerTransaction */
class ResellerTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->only(['id', 'type', 'payment_id', 'debit', 'credit', 'balance_after', 'method', 'reference', 'note']) + [
            'created_at' => $this->created_at->toIso8601String(),
            'customer' => $this->customer?->only(['id', 'code', 'name', 'mobile']),
        ];
    }
}
