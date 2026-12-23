<?php

namespace App\Modules\Field\Models;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Support\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** মাঠের কাজ (database_schema.md §৯)। ঠিকানা ও যোগাযোগ কপি করা থাকে, তাই কাস্টমার না হলেও (সার্ভে) চলে। */
class WorkOrder extends Model
{
    public const TYPES = ['survey', 'installation', 'repair', 'shifting', 'pickup', 'other'];

    public const STATUSES = ['open', 'in_progress', 'completed', 'cancelled'];

    public const ACTIVE = ['open', 'in_progress'];

    /** এসব কাজে কাস্টমার OTP দিয়ে নিশ্চিত করে */
    public const OTP_TYPES = ['installation', 'repair', 'shifting', 'pickup'];

    public const LABELS = ['survey' => 'সার্ভে', 'installation' => 'নতুন লাইন বসানো', 'repair' => 'মেরামত', 'shifting' => 'লাইন সরানো', 'pickup' => 'ডিভাইস ফেরত আনা', 'other' => 'অন্যান্য কাজ'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope);
    }

    protected function casts(): array
    {
        return array_fill_keys(['scheduled_at', 'checkin_at', 'completed_at', 'otp_verified_at'], 'datetime')
            + array_fill_keys(['lat', 'lng', 'checkin_lat', 'checkin_lng'], 'float') + ['is_urgent' => 'boolean', 'result' => 'array'];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** যাওয়ার সময় পার, কাজ শেষ হয়নি */
    public function isOverdue(): bool
    {
        return $this->isActive() && $this->scheduled_at?->isPast();
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ConnectionRequest::class, 'connection_request_id')->withoutGlobalScopes();
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class)->withoutGlobalScopes();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(WorkOrderPhoto::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(FieldEvent::class, 'subject_id')->where('subject_type', 'order');
    }
}
