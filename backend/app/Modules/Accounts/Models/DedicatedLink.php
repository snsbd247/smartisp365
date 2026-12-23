<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Model;

/** একটা লিংক/সার্ভিস: Mbps × রেট, অথবা (mbps null) নির্দিষ্ট মাসিক টাকা */
class DedicatedLink extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['mbps' => 'float', 'rate' => 'float', 'start_date' => 'date', 'end_date' => 'date'];
    }

    public function monthly(): float
    {
        return round($this->mbps === null ? $this->rate : $this->mbps * $this->rate, 2);
    }
}
