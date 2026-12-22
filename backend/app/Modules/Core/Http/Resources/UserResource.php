<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Support\Panel;
use App\Modules\Core\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Core\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $roles = $this->roles->pluck('name');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => $this->branch?->only(['id', 'code', 'name'])),
            'status' => $this->status,
            'panel' => $this->panel(),
            'roles' => $roles,
            'role_labels' => $roles->map(fn ($r) => Panel::ROLE_LABELS[$r] ?? $r),
            'permissions' => $this->isSuperAdmin() ? Permissions::all() : $this->getAllPermissions()->pluck('name'),
            'two_factor_enabled' => (bool) $this->two_factor_enabled,
            'two_factor_mandatory' => $this->requiresTwoFactor(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'reseller' => $this->whenLoaded('reseller', fn () => $this->reseller?->only(['id', 'name', 'balance', 'credit_limit', 'status'])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
