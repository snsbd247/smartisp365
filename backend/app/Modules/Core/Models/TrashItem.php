<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** রিসাইকেল বিনের একটা জিনিস (Services/Trash.php লেখে ও ফেরত আনে) */
class TrashItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }
}
