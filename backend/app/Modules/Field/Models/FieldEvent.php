<?php

namespace App\Modules\Field\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** আবেদন ও ওয়ার্ক অর্ডারের ইতিহাস (কে, কখন, কী) */
class FieldEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
