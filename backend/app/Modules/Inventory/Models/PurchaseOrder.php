<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    public const STATUSES = ['ordered', 'partial', 'received', 'cancelled'];

    protected $fillable = ['po_no', 'vendor_id', 'warehouse_id', 'date', 'status', 'total', 'received_total', 'vat_amount', 'vendor_bill_no', 'supplier_challan_no', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total' => 'float', 'received_total' => 'float', 'vat_amount' => 'float'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScopes();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(VendorPayment::class)->where('status', 'valid');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
