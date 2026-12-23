<?php

namespace App\Modules\Olt\Models;

use Illuminate\Database\Eloquent\Model;

/** সিগন্যাল ও অবস্থার ইতিহাস: ঘণ্টায় একবার, আর অবস্থা বা সিগন্যাল বদলালে সাথে সাথে */
class OnuSignal extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['at' => 'datetime', 'rx_power' => 'float', 'olt_rx_power' => 'float'];
    }
}
