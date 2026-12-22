<?php

namespace App\Modules\Customer\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** রিসেলার / Sub-ISP (database_schema.md §৩); লগিন হয় সংশ্লিষ্ট users রেকর্ড দিয়ে */
class Reseller extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'user_id', 'branch_id', 'name', 'mobile', 'balance', 'commission_type',
        'commission_value', 'credit_limit', 'status',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'commission_value' => 'decimal:2',
            'credit_limit' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ResellerPackageRate::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
