<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কাস্টমারের কাছে থাকা ONU/রাউটার; ownership free / rent (মাসিক বিলে ভাড়া) / sold */
class CustomerDevice extends Model
{
    use Auditable;

    public const OWNERSHIPS = ['free', 'rent', 'sold'];

    protected $fillable = ['customer_id', 'customer_service_id', 'product_id', 'inventory_serial_id', 'ownership', 'deposit', 'deposit_source', 'monthly_rent', 'status',
        'installed_at', 'installed_by', 'returned_at', 'deposit_refunded', 'refund_to', 'refund_account_id', 'product_sale_id', 'note'];

    protected function casts(): array
    {
        return ['deposit' => 'float', 'monthly_rent' => 'float', 'installed_at' => 'datetime', 'returned_at' => 'datetime', 'deposit_refunded' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withoutGlobalScopes();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class, 'inventory_serial_id');
    }

    public function installer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'installed_by');
    }
}
