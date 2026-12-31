<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/** কোন কুপন কে কোন বিলে কাজে লাগিয়েছে। কখনো বদলায় না। */
class CouponRedemption extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float', 'created_at' => 'datetime'];
    }
}
