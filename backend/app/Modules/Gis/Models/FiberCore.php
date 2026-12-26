<?php

namespace App\Modules\Gis\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ক্যাবলের একটা কোর। রঙ নম্বর থেকেই আসে (১২ রঙ ঘুরে ঘুরে, TIA-598)। */
class FiberCore extends Model
{
    public const STATUSES = ['ok', 'reserved', 'broken'];

    public $timestamps = false;

    protected $guarded = [];

    public function cable(): BelongsTo
    {
        return $this->belongsTo(FiberCable::class, 'fiber_cable_id')->withoutGlobalScopes();
    }
}
