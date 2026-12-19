<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Branch / POP (database_schema.md §১) */
class Branch extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'address', 'lat', 'lng', 'phone', 'status'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function resellers(): HasMany
    {
        return $this->hasMany(Reseller::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
