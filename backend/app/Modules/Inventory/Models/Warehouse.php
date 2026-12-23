<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Inventory\Services\WarehouseScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** গুদাম; type technician = একজন টেকনিশিয়ানের হাতের মাল (user_id), প্রথমবার মাল দিলে নিজে তৈরি হয় */
class Warehouse extends Model
{
    use Auditable;

    public const TYPES = ['store', 'technician'];

    protected $fillable = ['name', 'type', 'branch_id', 'user_id', 'address', 'is_active'];

    protected $attributes = ['type' => 'store', 'is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new WarehouseScope);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function isTechnician(): bool
    {
        return $this->type === 'technician';
    }
}
