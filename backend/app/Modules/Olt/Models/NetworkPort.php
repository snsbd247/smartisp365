<?php

namespace App\Modules\Olt\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ডিভাইসের একটা পোর্ট; watch = বন্ধ হলে অ্যালার্ট */
class NetworkPort extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['admin_up' => 'boolean', 'oper_up' => 'boolean', 'watch' => 'boolean', 'counted_at' => 'datetime', 'changed_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkDevice::class, 'network_device_id');
    }
}
