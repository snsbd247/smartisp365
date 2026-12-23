<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** প্রতিটা ঢোকা/বের হওয়া; quantity + এলো, − গেল */
class StockMovement extends Model
{
    public const TYPES = ['opening', 'purchase', 'sale', 'sale_cancel', 'issue', 'return', 'transfer', 'install', 'customer_return', 'damage', 'adjustment'];

    protected $fillable = ['product_id', 'warehouse_id', 'type', 'quantity', 'balance_after', 'unit_cost', 'ref_type', 'ref_id', 'batch',
        'counterpart_warehouse_id', 'customer_id', 'inventory_serial_id', 'ticket_id', 'work_order_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'balance_after' => 'float', 'unit_cost' => 'float'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScopes();
    }

    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'counterpart_warehouse_id')->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class, 'inventory_serial_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
