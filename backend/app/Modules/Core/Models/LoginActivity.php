<?php

namespace App\Modules\Core\Models;

use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** লগিনের চেষ্টা (সফল/ব্যর্থ); চার প্যানেলেরই। মোছা বা বদলানো হয় না। */
class LoginActivity extends Model
{
    public const UPDATED_AT = null;

    public const STATUSES = ['success', 'failed', 'denied', 'two_factor_failed', 'throttled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
