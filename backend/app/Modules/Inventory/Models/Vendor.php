<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** সাপ্লায়ার / ভেন্ডর; balance + = আমরা দেব (ধাপ ৭ এ upstream বিলও এখানে) */
class Vendor extends Model
{
    use Auditable;

    public const TYPES = ['equipment', 'bandwidth', 'service', 'other'];

    protected $fillable = ['name', 'mobile', 'bin', 'address', 'type', 'opening_balance', 'balance', 'monthly_bill', 'monthly_account_id', 'is_active', 'note'];

    protected $attributes = ['opening_balance' => 0, 'balance' => 0, 'monthly_bill' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return ['opening_balance' => 'float', 'balance' => 'float', 'monthly_bill' => 'float', 'is_active' => 'boolean'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(VendorTransaction::class);
    }
}
