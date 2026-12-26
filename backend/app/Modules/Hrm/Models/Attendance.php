<?php

namespace App\Modules\Hrm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক কর্মচারীর এক দিন; অনুপস্থিতি নিজে লেখা হয় না, সারি না থাকলে হিসাবের সময় ধরা হয় */
class Attendance extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'check_in' => 'datetime', 'check_out' => 'datetime', 'lat' => 'float', 'lng' => 'float', 'out_lat' => 'float', 'out_lng' => 'float'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }
}
