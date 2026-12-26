<?php

namespace App\Modules\Customer\Http\Resources;

use App\Modules\Customer\Models\Customer;
use App\Modules\Network\Models\HotspotVoucher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $kyc = $request->user()->can('kyc.view');

        return $this->only([
            'id', 'code', 'name', 'father_name', 'mobile', 'alt_mobile', 'email', 'address', 'lat', 'lng', 'branch_id', 'zone_id', 'area_id',
            'reseller_id', 'kyc_status', 'status', 'balance', 'referrer', 'portal_enabled',
        ]) + [
            'notes' => $request->user()->can('customers.view') ? $this->notes : null, // অফিসের নোট রিসেলার দেখে না
            'dob' => $this->dob?->toDateString(),
            'connection_date' => $this->connection_date?->toDateString(),
            'branch' => $this->branch?->name,
            'zone' => $this->zone?->name,
            'area' => $this->area ? collect([$this->area->parent?->name, $this->area->name])->filter()->implode(' → ') : null,
            'reseller' => $this->reseller?->name,
            'has_portal_password' => $this->portal_password !== null,
            'portal_last_login_at' => $this->portal_last_login_at?->toIso8601String(),
            'mobile_verified_at' => $this->mobile_verified_at?->toIso8601String(),
            // পুরো নম্বর আলাদা API তে (audit log সহ)
            'nid_masked' => $this->nid_hash ? str_repeat('•', 6).substr((string) $this->nid_number, -4) : null,
            'nid_used_by' => $kyc && $this->nid_hash
                ? Customer::where('nid_hash', $this->nid_hash)->whereKeyNot($this->id)->limit(5)->get(['id', 'code', 'name']) : [],
            'documents' => $kyc ? $this->documents->map->only(['id', 'type', 'name', 'mime', 'size', 'created_at']) : [],
            'services' => $this->services->map(fn ($s) => $s->only([
                'id', 'package_id', 'connection_type', 'username', 'ip_address', 'mac_address', 'monthly_fee', 'discount',
                'billing_day', 'grace_days', 'status', 'suspend_reason', 'router_id', 'sync_status',
            ]) + [
                'is_online' => $s->router_id ? $s->is_online : null,
                'package' => $s->package->name,
                'fee' => round($s->fee() - $s->discount, 2),
                'speed' => [$s->package->download_kbps, $s->package->upload_kbps],
                'expiry_at' => $s->expiry_at?->toIso8601String(),
                'temp_extend_until' => $s->temp_extend_until?->isFuture() ? $s->temp_extend_until->toIso8601String() : null,
                'temp_extend_used' => $s->temp_extend_until !== null, // বিল পরিশোধের আগে আবার দিতে billing.manage লাগে
            ]),
            'wifi_codes' => HotspotVoucher::whereRelation('sale', 'customer_id', $this->id)->count(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
