<?php

namespace App\Modules\Network\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক ইন্টারফেসের এক ধাপের RX/TX: গড়, সর্বোচ্চ ও সর্বনিম্ন (database_schema.md §৬) */
class RouterTrafficSample extends Model
{
    /** ধাপ (সেকেন্ড) => কত দিন রাখা হবে */
    public const KEEP = [60 => 3, 300 => 45, 3600 => 730];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }

    public function interface(): BelongsTo
    {
        return $this->belongsTo(RouterInterface::class, 'router_interface_id');
    }
}
