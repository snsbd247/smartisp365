<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** টাকা রাখার জায়গা: ক্যাশ বাক্স, ব্যাংক, bKash/Nagad নম্বর, অনলাইন গেটওয়ে */
class MoneyAccount extends Model
{
    use Auditable;

    public const TYPES = ['cash', 'bank', 'mobile', 'gateway'];

    /** যে মাধ্যমগুলো কোনো হিসাবে বেঁধে দেওয়া যায়; gw_ = অনলাইন গেটওয়ে দিয়ে আসা টাকা */
    public const METHODS = ['cash', 'bank', 'bkash', 'nagad', 'rocket', 'upay', 'gw_bkash', 'gw_nagad', 'gw_sslcommerz', 'gw_test'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['methods' => 'array', 'is_active' => 'boolean', 'opening_balance' => 'float', 'opening_date' => 'date'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
