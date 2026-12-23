<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'user' => $this->user?->only(['id', 'name']),
            'type' => array_search($this->auditable_type, AuditLog::TYPES, true) ?: null,
            'subject_id' => $this->auditable_id,
            'subject' => $this->auditable?->name ?? $this->auditable?->number ?? $this->auditable?->receipt_no ?? $this->auditable?->username ?? $this->auditable?->po_no ?? $this->auditable?->sale_no ?? $this->auditable?->voucher_no ?? $this->auditable?->settlement_no ?? $this->auditable?->bill_no ?? $this->new_values['name'] ?? $this->old_values['name'] ?? null,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
