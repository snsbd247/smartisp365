<?php

namespace App\Modules\Field\Models;

use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** এলাকায় লাইনের সমস্যা বা নির্ধারিত কাজ: কারা আক্রান্ত তা `outage_customers` এ, পোর্টালে শুধু তারাই দেখে */
class Outage extends Model
{
    public const KINDS = ['fault', 'planned'];

    public const SCOPES = ['branch', 'zone', 'area', 'router', 'device', 'pon', 'map'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['scope' => 'array', 'starts_at' => 'datetime', 'expected_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'outage_customers');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /** যার সীমা আছে সে দেখে নিজের বানানো বা নিজের কাস্টমার আক্রান্ত এমনগুলো */
    public function scopeVisible(Builder $query, User $user): void
    {
        if ($user->branch_id !== null || $user->locationScope()) {
            $query->where(fn ($q) => $q->where('created_by', $user->id)->orWhereHas('customers'));
        }
    }
}
