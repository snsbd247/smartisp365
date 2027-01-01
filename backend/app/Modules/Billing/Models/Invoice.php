<?php

namespace App\Modules\Billing\Models;

use App\Modules\Core\Support\BranchScope;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** database_schema.md §৪। শুধু BillingService লেখে। */
class Invoice extends Model
{
    public const OPEN = ['unpaid', 'partial'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope('customer'));
    }

    protected function casts(): array
    {
        return [
            'period_start' => 'date', 'period_end' => 'date', 'due_date' => 'date', 'paid_at' => 'datetime', 'challan_at' => 'datetime', 'previous_expiry_at' => 'datetime',
            'subtotal' => 'float', 'discount' => 'float', 'vat' => 'float', 'waived' => 'float', 'total' => 'float', 'paid' => 'float', 'due' => 'float',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }
}
