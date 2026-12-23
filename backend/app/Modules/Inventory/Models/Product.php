<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** database_schema.md §১২ — avg_cost ও purchase_price স্টক ঢোকার সময় StockService বদলায় */
class Product extends Model
{
    use Auditable, SoftDeletes;

    public const UNITS = ['pcs', 'meter', 'box', 'roll'];

    public const DEVICE_TYPES = ['onu', 'router', 'other'];

    protected $fillable = ['category_id', 'name', 'sku', 'unit', 'track_serial', 'device_type', 'purchase_price', 'avg_cost', 'sale_price', 'min_stock', 'is_active', 'note'];

    /** তৈরির সাথে সাথেই মান থাকে (ডাটাবেসের ডিফল্টের মতো) */
    protected $attributes = ['unit' => 'pcs', 'track_serial' => false, 'purchase_price' => 0, 'avg_cost' => 0, 'sale_price' => 0, 'min_stock' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return ['track_serial' => 'boolean', 'is_active' => 'boolean', 'purchase_price' => 'float', 'avg_cost' => 'float',
            'sale_price' => 'float', 'min_stock' => 'float'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }
}
