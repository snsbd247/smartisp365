<?php

namespace App\Modules\Gis\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Splitter extends Model
{
    use Auditable;

    /** ভাগ => সাধারণ সিগন্যাল ক্ষয় (dB) */
    public const LOSS = [2 => 3.7, 4 => 7.3, 8 => 10.5, 16 => 13.7, 32 => 17.0, 64 => 20.5];

    protected $guarded = [];

    public function node(): BelongsTo
    {
        return $this->belongsTo(MapNode::class, 'map_node_id');
    }
}
