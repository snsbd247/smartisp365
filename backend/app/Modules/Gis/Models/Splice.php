<?php

namespace App\Modules\Gis\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** এক জায়গায় দুই মাথার জোড়া (কোর↔কোর, PON↔কোর, কোর↔স্প্লিটার, স্প্লিটার↔কাস্টমার …) */
class Splice extends Model
{
    protected $guarded = [];

    public function node(): BelongsTo
    {
        return $this->belongsTo(MapNode::class, 'map_node_id');
    }

    /** @return list<string> */
    public function ends(): array
    {
        return DB::table('splice_ends')->where('splice_id', $this->id)->orderBy('id')->pluck('end_key')->all();
    }
}
