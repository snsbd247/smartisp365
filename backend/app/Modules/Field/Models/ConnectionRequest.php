<?php

namespace App\Modules\Field\Models;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Customer\Models\Customer;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** নতুন কানেকশনের আবেদন (database_schema.md §৯): নতুন → সার্ভে → অনুমোদিত → ইনস্টল → চালু, বা বাতিল */
class ConnectionRequest extends Model
{
    public const STATUSES = ['new', 'survey', 'approved', 'installing', 'completed', 'rejected'];

    public const ACTIVE = ['new', 'survey', 'approved', 'installing'];

    public const SOURCES = ['website', 'phone', 'office', 'staff'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope);
    }

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'survey' => 'array', 'approved_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(FieldEvent::class, 'subject_id')->where('subject_type', 'request');
    }
}
