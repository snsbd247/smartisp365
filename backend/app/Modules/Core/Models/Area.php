<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** এলাকা; parent_id থাকলে সাব-এলাকা */
class Area extends Model
{
    use Auditable;

    protected $fillable = ['zone_id', 'parent_id', 'name', 'is_coverage', 'status'];

    protected function casts(): array
    {
        return ['is_coverage' => 'boolean'];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Area::class, 'parent_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
