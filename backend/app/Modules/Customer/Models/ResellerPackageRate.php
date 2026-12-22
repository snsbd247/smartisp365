<?php

namespace App\Modules\Customer\Models;

use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** রিসেলার এই প্যাকেজের প্রতি মেয়াদে এই দাম দেবে (কমিশনের বদলে) — ResellerService::commission() */
class ResellerPackageRate extends Model
{
    protected $fillable = ['reseller_id', 'package_id', 'rate'];

    protected function casts(): array
    {
        return ['rate' => 'float'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }
}
