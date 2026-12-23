<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** কাস্টমার বা বাইরের কারও কাছে বিক্রি; paid = এখনই নগদ, due = কাস্টমারের বিলে (invoice_id) */
class ProductSale extends Model
{
    protected $fillable = ['sale_no', 'customer_id', 'buyer_name', 'buyer_mobile', 'warehouse_id', 'date', 'subtotal', 'discount', 'total',
        'paid', 'due', 'method', 'money_account_id', 'invoice_id', 'cost_total', 'status', 'note', 'cancel_reason', 'cancelled_at', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'subtotal' => 'float', 'discount' => 'float', 'total' => 'float', 'paid' => 'float', 'due' => 'float', 'cost_total' => 'float', 'cancelled_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScopes();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScopes();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductSaleItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
