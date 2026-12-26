<?php

namespace App\Modules\Hrm\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $table = 'hrm_holidays';

    protected $guarded = [];

    protected $casts = ['date' => 'date'];
}
