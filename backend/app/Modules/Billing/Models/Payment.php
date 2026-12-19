<?php

namespace App\Modules\Billing\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** database_schema.md §৪। শুধু BillingService লেখে; মোছা যায় না, শুধু বাতিল (void)। */
class Payment extends Model
{
    use Auditable;

    public const METHODS = ['cash', 'bkash', 'nagad', 'bank'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope('customer'));
    }

    protected function casts(): array
    {
        return ['amount' => 'float', 'unallocated' => 'float', 'paid_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by')->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }
}
