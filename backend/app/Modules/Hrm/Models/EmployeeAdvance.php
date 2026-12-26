<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** বেতনের অগ্রিম; প্রতি মাসের বেতন থেকে monthly করে কাটে */
class EmployeeAdvance extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'float', 'monthly' => 'float', 'recovered' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function money(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function left(): float
    {
        return round($this->amount - $this->recovered, 2);
    }
}
