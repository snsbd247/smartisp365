<?php

namespace App\Modules\Network\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpPool extends Model
{
    use Auditable;

    public const TYPES = ['pppoe', 'dhcp', 'static', 'public', 'nat'];

    protected $fillable = ['router_id', 'name', 'cidr', 'type', 'gateway', 'notes'];

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class)->withTrashed()->withoutGlobalScope('branch');
    }
}
