<?php

namespace App\Modules\Payment\Models;

use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** পার্সোনাল bKash/Nagad নম্বরে আসা "টাকা এসেছে" SMS — মিলিয়ে অনুমোদন করলে পেমেন্ট হয় */
class MfsMessage extends Model
{
    public const STATUSES = ['new', 'matched', 'approved', 'rejected', 'duplicate', 'ignored'];

    /** যেগুলো এখনো কারো দেখার বাকি */
    public const OPEN = ['new', 'matched'];

    protected $table = 'mfs_inbox_messages';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float', 'received_at' => 'datetime', 'handled_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(MfsDevice::class, 'mfs_device_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by')->withTrashed();
    }

    /** ব্রাঞ্চ/এলাকায় সীমিত ইউজার: নিজের কাস্টমারের SMS আর যেগুলো এখনো কারো সাথে মেলেনি */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('customer_id')->orWhereHas('customer'));
    }
}
