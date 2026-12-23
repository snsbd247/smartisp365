<?php

namespace App\Modules\Customer\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** কাস্টমারের একটি কানেকশন (database_schema.md §৩); একজনের একাধিক থাকতে পারে */
class CustomerService extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'customer_id', 'package_id', 'connection_type', 'username', 'password', 'ip_address', 'mac_address',
        'monthly_fee', 'discount', 'billing_day', 'expiry_at', 'grace_days', 'status', 'suspend_reason', 'router_id',
    ];

    protected $hidden = ['password'];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope('customer'));
    }

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'monthly_fee' => 'float', 'discount' => 'float', 'expiry_at' => 'datetime', 'temp_extend_until' => 'datetime',
            'router_state' => 'array', 'is_online' => 'boolean', 'last_online_at' => 'datetime', 'last_synced_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function fee(): float
    {
        return $this->monthly_fee ?? $this->package->price;
    }
}
