<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** নতুন সংযোগের ছাড়ের কুপন (database_schema.md §৪) */
class Coupon extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'float', 'starts_at' => 'date', 'expires_at' => 'date'];
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** আজ ব্যবহার করা যায় এমন কুপন */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', today()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', today()))
            ->where(fn ($q) => $q->where('max_uses', 0)->orWhereColumn('used_count', '<', 'max_uses'));
    }

    /** $amount টাকার উপর এই কুপনে কত ছাড় */
    public function discountOn(float $amount): float
    {
        $off = $this->type === 'percent' ? $amount * $this->value / 100 : $this->value;

        return round(min($off, $amount), 2);
    }
}
