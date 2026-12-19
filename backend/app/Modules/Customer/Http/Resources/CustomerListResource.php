<?php

namespace App\Modules\Customer\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Customer\Models\Customer */
class CustomerListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'status' => $this->status,
            'kyc_status' => $this->kyc_status,
            'balance' => $this->balance,
            'location' => collect([$this->area?->name, $this->zone?->name, $this->branch?->name])->filter()->implode(', '),
            'reseller' => $this->reseller?->name,
            'services' => $this->services->map(fn ($service) => [
                'id' => $service->id,
                'package' => $service->package->name,
                'connection_type' => $service->connection_type,
                'username' => $service->username,
                'status' => $service->status,
                'expiry_at' => $service->expiry_at?->toIso8601String(),
            ]),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
