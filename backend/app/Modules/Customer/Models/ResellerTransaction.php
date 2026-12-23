<?php

namespace App\Modules\Customer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** রিসেলারের লেজার; শুধু ResellerService লেখে, কখনো বদলায় না */
class ResellerTransaction extends Model
{
    public const TYPES = ['topup', 'recharge', 'commission', 'refund', 'adjustment'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['debit' => 'float', 'credit' => 'float', 'balance_after' => 'float', 'created_at' => 'datetime'];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
