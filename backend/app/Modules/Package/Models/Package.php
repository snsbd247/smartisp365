<?php

namespace App\Modules\Package\Models;

use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\CustomerService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** database_schema.md §৩ */
class Package extends Model
{
    use Auditable, SoftDeletes;

    public const TYPES = ['pppoe', 'hotspot', 'dhcp', 'static'];

    protected $fillable = [
        'name', 'connection_type', 'download_kbps', 'upload_kbps', 'price', 'validity', 'validity_unit',
        'data_limit_mb', 'mikrotik_profile', 'radius_group', 'is_public', 'features', 'is_popular', 'show_on_home', 'status',
    ];

    protected function casts(): array
    {
        return ['price' => 'float', 'is_public' => 'boolean', 'features' => 'array', 'is_popular' => 'boolean', 'show_on_home' => 'boolean', 'burst_config' => 'array'];
    }

    public function services(): HasMany
    {
        return $this->hasMany(CustomerService::class);
    }

    /** মাসিক/দৈনিক প্যাকেজে নিয়মিত বিল হয়; ঘণ্টার প্যাকেজ (hotspot ভাউচার) এ নয় */
    public function isRecurring(): bool
    {
        return $this->validity_unit !== 'hour';
    }

    /** $start থেকে এক মেয়াদের শেষ দিন (ওই দিনসহ) */
    public function periodEnd(CarbonInterface $start): CarbonInterface
    {
        return ($this->validity_unit === 'month' ? $start->copy()->addMonthsNoOverflow($this->validity) : $start->copy()->addDays($this->validity))->subDay();
    }
}
