<?php

namespace App\Modules\Field\Models;

use Illuminate\Database\Eloquent\Model;

/** কাজের ছবি; ফাইল এনক্রিপ্টেড */
class WorkOrderPhoto extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['path'];
}
