<?php

namespace App\Modules\Cms\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** সাধারণ প্রশ্ন ও উত্তর */
class CmsFaq extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];
}
