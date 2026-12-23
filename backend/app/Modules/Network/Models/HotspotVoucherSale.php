<?php

namespace App\Modules\Network\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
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
        return ['amount' => 'float', 'date' => 'date'];
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(HotspotVoucher::class, 'sale_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
