<?php

namespace App\Modules\Notification\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** database_schema.md §২ক */
class Alert extends Model
{
    public const WARNING = 'warning';
    public const CRITICAL = 'critical';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return array_fill_keys(['opened_at', 'last_seen_at', 'acknowledged_at', 'resolved_at', 'notified_at', 'resolve_notified_at'], 'datetime');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by')->withTrashed();
    }

    /** এখনো ঠিক হয়নি (দেখা হয়েছে বলে চিহ্নিত হলেও) */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', 'resolved');
    }
}
