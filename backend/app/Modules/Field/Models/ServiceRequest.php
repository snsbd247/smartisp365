<?php

namespace App\Modules\Field\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * চালু কাস্টমারের অনুরোধ, পোর্টাল থেকে (database_schema.md §৯)।
 * প্যাকেজ বদল: অপেক্ষায় → সম্পন্ন। লাইন সরানো: অপেক্ষায় → অনুমোদিত (ওয়ার্ক অর্ডার) → সম্পন্ন। অফিস বাতিল বা কাস্টমার তুলে নিতে পারে।
 */
class ServiceRequest extends Model
{
    public const TYPES = ['package', 'transfer'];

    public const STATUSES = ['pending', 'approved', 'completed', 'rejected', 'cancelled'];

    public const ACTIVE = ['pending', 'approved'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope);
    }

    protected function casts(): array
    {
        return array_fill_keys(['old_fee', 'new_fee', 'lat', 'lng', 'charge'], 'float') + ['preferred_date' => 'date', 'decided_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withoutGlobalScopes();
    }

    public function fromPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'from_package_id')->withTrashed();
    }

    public function toPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'to_package_id')->withTrashed();
    }

    public function newZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'new_zone_id');
    }

    public function newArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'new_area_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScopes();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id')->withoutGlobalScopes();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(FieldEvent::class, 'subject_id')->where('subject_type', 'service');
    }
}
