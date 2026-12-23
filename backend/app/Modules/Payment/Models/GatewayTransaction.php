<?php

namespace App\Modules\Payment\Models;

use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** database_schema.md §৪ — অনলাইন পেমেন্টের প্রতিটা চেষ্টা। শুধু OnlinePaymentService লেখে, মোছা হয় না। */
class GatewayTransaction extends Model
{
    public const STATUSES = ['initiated', 'success', 'failed', 'cancelled', 'expired'];

    protected $table = 'payment_gateway_transactions';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope('customer'));
    }

    protected function casts(): array
    {
        return [
            'amount' => 'float', 'sandbox' => 'boolean', 'meta' => 'array',
            'checked_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
