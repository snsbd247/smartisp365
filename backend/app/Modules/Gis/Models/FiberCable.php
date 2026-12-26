<?php

namespace App\Modules\Gis\Models;

use App\Modules\Core\Support\Location;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Gis\Support\InBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** দুই জায়গার মাঝের একটা ফাইবার ক্যাবল */
class FiberCable extends Model
{
    use Auditable, InBranch, SoftDeletes;

    public const STATUSES = ['active', 'cut', 'planned'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['path' => 'array'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(MapNode::class, 'from_node_id')->withoutGlobalScopes();
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(MapNode::class, 'to_node_id')->withoutGlobalScopes();
    }

    public function cores(): HasMany
    {
        return $this->hasMany(FiberCore::class);
    }

    /** @return list<array{0: float, 1: float}> দুই মাথাসহ পুরো রাস্তা */
    public function line(): array
    {
        return [[$this->from->lat, $this->from->lng], ...($this->path ?? []), [$this->to->lat, $this->to->lng]];
    }

    /** হাতে লেখা দৈর্ঘ্য, না থাকলে ম্যাপের রাস্তা ধরে */
    public function meters(): int
    {
        return $this->length_m ?? self::measure($this->line());
    }

    /** @param list<array{0: float, 1: float}> $line */
    public static function measure(array $line): int
    {
        $sum = 0;
        for ($i = 1; $i < count($line); $i++) {
            $sum += Location::meters($line[$i - 1][0], $line[$i - 1][1], $line[$i][0], $line[$i][1]);
        }

        return $sum;
    }
}
