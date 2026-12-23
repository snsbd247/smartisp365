<?php

namespace App\Modules\Network\Models;

use Illuminate\Database\Eloquent\Model;

class IpAssignment extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['assigned_from' => 'datetime', 'assigned_to' => 'datetime'];
    }
}
