<?php

namespace App\Modules\Network\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotspotVoucherBatch extends Model
{
    use Auditable;

    protected $fillable = ['package_id', 'router_id', 'quantity', 'prefix', 'price', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['price' => 'float'];
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(HotspotVoucher::class, 'batch_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class)->withTrashed()->withoutGlobalScope('branch');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
