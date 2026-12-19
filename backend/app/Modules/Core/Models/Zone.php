<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Zone extends Model
{
    use Auditable;

    protected $fillable = ['branch_id', 'name', 'status'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
