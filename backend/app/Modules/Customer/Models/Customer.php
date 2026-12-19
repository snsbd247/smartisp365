<?php

namespace App\Modules\Customer\Models;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * কাস্টমার (database_schema.md §৩)। কাস্টমার পোর্টালে (`/login`) guard `customer` দিয়ে লগিন করে;
 * পাসওয়ার্ড থাকে `portal_password` কলামে।
 */
class Customer extends Authenticatable
{
    use Auditable, HasApiTokens, SoftDeletes;

    protected $fillable = [
        'code', 'branch_id', 'zone_id', 'area_id', 'reseller_id', 'name', 'father_name', 'mobile',
        'alt_mobile', 'email', 'nid_number', 'nid_hash', 'dob', 'address', 'lat', 'lng', 'kyc_status',
        'status', 'connection_date', 'referrer', 'portal_password', 'portal_enabled', 'notes',
    ];

    protected $hidden = ['portal_password', 'remember_token', 'nid_number', 'nid_hash'];

    protected function casts(): array
    {
        return [
            'portal_password' => 'hashed',
            'portal_enabled' => 'boolean',
            'portal_last_login_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'nid_number' => 'encrypted',
            'dob' => 'date',
            'connection_date' => 'date',
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'portal_password';
    }

    public function getAuthPassword(): ?string
    {
        return $this->portal_password;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /** পোর্টালে লগিন করা যাবে কি না (ছেড়ে যাওয়া কাস্টমার বা বন্ধ করা পোর্টাল নয়) */
    public function canUsePortal(): bool
    {
        return $this->portal_enabled && $this->status !== 'left' && $this->portal_password !== null;
    }
}
