<?php

namespace App\Modules\Customer\Models;

use App\Modules\Billing\Models\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কে কাকে এনেছে আর পুরস্কারের কী হলো (database_schema.md §৩) */
class Referral extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['reward_amount' => 'float', 'earned_at' => 'datetime', 'applied_at' => 'datetime'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referrer_customer_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_customer_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
