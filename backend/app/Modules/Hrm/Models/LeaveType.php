<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** ছুটির ধরন */
class LeaveType extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'is_active' => 'boolean'];
    }
}
