<?php

namespace App\Modules\Network\Models;

use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক কোড = Hotspot এর ইউজারনেম ও পাসওয়ার্ড। প্রথম লগিন থেকে মেয়াদ গোনা শুরু। */
class HotspotVoucher extends Model
{
    public const STATUSES = ['unused', 'sold', 'active', 'expired', 'disabled'];

    /** রাউটারে থাকার কথা যেগুলো */
    public const USABLE = ['unused', 'sold', 'active'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['price' => 'float', 'activated_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class)->withTrashed()->withoutGlobalScope('branch');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(HotspotVoucherBatch::class, 'batch_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(HotspotVoucherSale::class, 'sale_id');
    }
}
