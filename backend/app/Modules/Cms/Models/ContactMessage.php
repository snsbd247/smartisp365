<?php

namespace App\Modules\Cms\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ওয়েবসাইটের যোগাযোগ ফর্মের বার্তা */
class ContactMessage extends Model
{
    protected $guarded = [];

    protected $casts = ['handled_at' => 'datetime'];

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by')->withTrashed();
    }
}
