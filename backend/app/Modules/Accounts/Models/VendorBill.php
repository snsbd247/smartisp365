<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Inventory\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** মাল ছাড়া সাপ্লায়ারের বিল: Upstream ব্যান্ডউইথ, ভাড়া, সার্ভিস */
class VendorBill extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'month' => 'date', 'amount' => 'float', 'vat_amount' => 'float', 'is_auto' => 'boolean'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
