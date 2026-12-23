<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSaleItem extends Model
{
    protected $fillable = ['product_sale_id', 'product_id', 'inventory_serial_id', 'quantity', 'unit_price', 'cost_price', 'amount'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'unit_price' => 'float', 'cost_price' => 'float', 'amount' => 'float'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class, 'inventory_serial_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(ProductSale::class, 'product_sale_id');
    }
}
