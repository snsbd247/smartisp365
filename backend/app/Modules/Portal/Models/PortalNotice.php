<?php

namespace App\Modules\Portal\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** পোর্টাল/রিসেলার প্যানেলের নোটিশ ও স্ক্রল করা লেখা (database_schema.md §১০) */
class PortalNotice extends Model
{
    use Auditable;

    public const TYPES = ['notice', 'marquee'];

    public const PANELS = ['portal', 'reseller', 'both'];

    protected $fillable = ['title', 'body', 'type', 'panel', 'branch_id', 'zone_id', 'area_id', 'starts_at', 'ends_at', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** এখন দেখানোর মতো (চালু, সময়ের মধ্যে) */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    /** কোন প্যানেলে: portal / reseller */
    public function scopeFor(Builder $query, string $panel): Builder
    {
        return $query->whereIn('panel', [$panel, 'both']);
    }

    /** কাস্টমারের জায়গা মিললে (খালি = সবার জন্য); এলাকার নোটিশ সাব-এলাকাতেও দেখায় */
    public function scopeAt(Builder $query, ?int $branchId, ?int $zoneId, ?int $areaId, ?int $parentAreaId = null): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('zone_id')->orWhere('zone_id', $zoneId))
            ->where(fn ($q) => $q->whereNull('area_id')->orWhereIn('area_id', array_filter([$areaId, $parentAreaId])));
    }
}
