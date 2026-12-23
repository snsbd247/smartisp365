<?php

namespace App\Modules\Notification\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একসাথে অনেককে পাঠানো SMS (প্রতিটা বার্তা notification_logs এ) */
class SmsBatch extends Model
{
    protected $fillable = ['filters', 'body', 'total', 'sent', 'failed', 'status', 'created_by', 'finished_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'finished_at' => 'datetime'];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
