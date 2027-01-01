<?php

namespace App\Modules\Notification\Models;

use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কাস্টমার অ্যাপ বসানো একটা ফোন (push token) */
class CustomerAppDevice extends Model
{
    protected $fillable = ['customer_id', 'token', 'platform', 'app_version', 'last_seen_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
