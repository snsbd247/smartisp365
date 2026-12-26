<?php

namespace App\Modules\Btrc\Models;

use App\Modules\Core\Traits\Auditable;
use App\Modules\Network\Models\Router;
use App\Modules\Olt\Models\NetworkDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** যে রাউটার, OLT বা switch লগ পাঠায় */
class LogSource extends Model
{
    use Auditable;

    protected $fillable = ['router_id', 'network_device_id', 'name', 'ip', 'is_active', 'expects_nat'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'expects_nat' => 'boolean', 'syslog_at' => 'datetime', 'nat_at' => 'datetime', 'config_at' => 'datetime'];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class)->withoutGlobalScope('branch');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkDevice::class, 'network_device_id')->withoutGlobalScopes();
    }
}
