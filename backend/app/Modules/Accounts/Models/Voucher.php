<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** হাতে লেখা লেনদেন: খরচ, আয়, টাকা সরানো, জার্নাল, কাস্টমারকে টাকা ফেরত */
class Voucher extends Model
{
    use Auditable;

    public const TYPES = ['expense', 'income', 'transfer', 'journal', 'refund'];

    public const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'float', 'fee' => 'float', 'lines' => 'array', 'decided_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function money(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function toMoney(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'to_money_account_id');
    }

    public function walletUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wallet_user_id')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
