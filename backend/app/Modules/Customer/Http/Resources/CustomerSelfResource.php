<?php

namespace App\Modules\Customer\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** কাস্টমার পোর্টালে কাস্টমার নিজের যে তথ্য দেখবে @mixin \App\Modules\Customer\Models\Customer */
class CustomerSelfResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'alt_mobile' => $this->alt_mobile,
            'email' => $this->email,
            'address' => $this->address,
            'status' => $this->status,
            'panel' => 'customer',
            'has_password' => $this->portal_password !== null,
            'mobile_verified_at' => $this->mobile_verified_at?->toIso8601String(),
            'last_login_at' => $this->portal_last_login_at?->toIso8601String(),
        ];
    }
}
