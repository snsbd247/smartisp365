<?php

namespace App\Modules\Network\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** রাউটারের একটা ইন্টারফেস; watch = গ্রাফের ইতিহাস রাখা হয় (database_schema.md §৬) */
class RouterInterface extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'running' => 'boolean', 'watch' => 'boolean',
            'counted_at' => 'datetime', 'changed_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function samples(): HasMany
    {
        return $this->hasMany(RouterTrafficSample::class);
    }
}
