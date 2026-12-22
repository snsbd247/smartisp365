<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Services\UserAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** ইউজার ম্যানেজমেন্ট তালিকার সারি @mixin \App\Modules\Core\Models\User */
class ManagedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'branch_id' => $this->branch_id,
            'branch' => $this->branch?->only(['id', 'code', 'name']),
            'panel' => $this->panel(),
            'role' => $this->roles->first()?->name,
            'status' => $this->status,
            'two_factor_enabled' => (bool) $this->two_factor_enabled,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'last_login_ip' => $this->last_login_ip,
            'created_at' => $this->created_at?->toIso8601String(),
            'reseller' => $this->reseller?->only(['id', 'name', 'balance', 'commission_type', 'commission_value', 'credit_limit', 'status']),
            'permissions' => $this->getDirectPermissions()->pluck('name')->values(),
            'scope_zone_ids' => $this->scopes->where('scope_type', 'zone')->pluck('scope_id')->map(fn ($id) => (int) $id)->values(),
            'scope_area_ids' => $this->scopes->where('scope_type', 'area')->pluck('scope_id')->map(fn ($id) => (int) $id)->values(),
            'is_self' => $this->id === $request->user()->id,
            'can_manage' => app(UserAccess::class)->canManage($request->user(), $this->resource),
        ];
    }
}
