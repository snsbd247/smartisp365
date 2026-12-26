<?php

namespace App\Modules\Cms\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** ওয়েবসাইটের হোমের ব্যানার */
class CmsBanner extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];
}
