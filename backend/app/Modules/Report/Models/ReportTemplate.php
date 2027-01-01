<?php

namespace App\Modules\Report\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** নিজের বানানো রিপোর্ট: রিপোর্ট, ফিল্টার, কলাম ও সময়কাল সেভ করে রাখা (`report_templates`) */
class ReportTemplate extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['params' => 'array', 'columns' => 'array', 'is_shared' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** নিজের সব, আর অন্যদের যেগুলো সবার জন্য খোলা */
    public function scopeVisible(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('created_by', $user->id)->orWhere('is_shared', true));
    }
}
