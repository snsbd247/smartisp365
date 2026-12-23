<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** সাপ্লায়ারের লেজার: credit = মাল এলো (পাওনা বাড়ে), debit = টাকা দিলাম */
class VendorTransaction extends Model
{
    protected $fillable = ['vendor_id', 'date', 'type', 'ref_type', 'ref_id', 'debit', 'credit', 'balance_after', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'debit' => 'float', 'credit' => 'float', 'balance_after' => 'float'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
