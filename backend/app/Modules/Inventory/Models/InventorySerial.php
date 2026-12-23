<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** প্রতিটা ONU/রাউটারের সিরিয়াল ও MAC; status in_stock (warehouse এ) / installed / sold (customer এর কাছে) / damaged / lost */
class InventorySerial extends Model
{
    public const STATUSES = ['in_stock', 'installed', 'sold', 'damaged', 'lost'];

    protected $fillable = ['product_id', 'serial', 'mac', 'status', 'warehouse_id', 'customer_id', 'purchase_order_id', 'unit_cost', 'note'];

    protected function casts(): array
    {
        return ['unit_cost' => 'float'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
