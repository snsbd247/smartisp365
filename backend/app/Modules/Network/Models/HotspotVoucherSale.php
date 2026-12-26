<?php

namespace App\Modules\Network\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ভাউচার বিক্রি (দোকানে, কাউন্টারে বা অনলাইনে); জার্নাল হয় AutoPoster এ */
class HotspotVoucherSale extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float', 'date' => 'date', 'new_customer' => 'boolean'];
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(HotspotVoucher::class, 'sale_id');
    }

    /** অনলাইনে কেনা হলে; বাকি বিক্রিতে ফাঁকা */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
