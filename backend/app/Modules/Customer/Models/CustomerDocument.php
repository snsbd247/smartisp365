<?php

namespace App\Modules\Customer\Models;

use App\Modules\Core\Support\BranchScope;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** KYC কাগজপত্র; ফাইল ডিস্কে এনক্রিপ্টেড থাকে */
class CustomerDocument extends Model
{
    use Auditable;

    public const TYPES = ['nid_front', 'nid_back', 'photo', 'agreement', 'other'];

    protected $guarded = [];

    protected $hidden = ['path'];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope('customer'));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
