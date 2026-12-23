<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** দিনের শেষে গোনা টাকা আর হিসাবের টাকা মেলানো */
class CashCount extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'system_balance' => 'float', 'counted' => 'float', 'difference' => 'float'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
