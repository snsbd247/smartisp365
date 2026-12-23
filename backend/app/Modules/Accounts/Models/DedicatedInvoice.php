<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DedicatedInvoice extends Model
{
    use Auditable;

    public const OPEN = ['unpaid', 'partial'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'issue_date' => 'date', 'due_date' => 'date', 'challan_at' => 'datetime',
            'subtotal' => 'float', 'discount' => 'float', 'vat_rate' => 'float', 'vat' => 'float', 'total' => 'float', 'paid' => 'float', 'due' => 'float'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(DedicatedClient::class, 'dedicated_client_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DedicatedInvoiceItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
