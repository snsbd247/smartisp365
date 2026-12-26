<?php

namespace App\Modules\Gis\Models;

use App\Modules\Core\Traits\Auditable;
use App\Modules\Gis\Support\InBranch;
use App\Modules\Olt\Models\NetworkDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** ম্যাপের একটা জায়গা যেখানে ফাইবার আসে, জোড়া লাগে বা ভাগ হয় */
class MapNode extends Model
{
    use Auditable, InBranch, SoftDeletes;

    public const TYPES = ['pop', 'olt', 'joint_box', 'splitter', 'pole', 'other'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkDevice::class, 'network_device_id')->withoutGlobalScopes();
    }

    public function splitters(): HasMany
    {
        return $this->hasMany(Splitter::class);
    }
}
