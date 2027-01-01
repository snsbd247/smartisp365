<?php

namespace App\Modules\Notification\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** প্রতিটা SMS (database_schema.md §১০)। status: queued / sent / delivered / failed / test */
class NotificationLog extends Model
{
    public const STATUSES = ['queued', 'sent', 'delivered', 'failed', 'test'];

    protected $fillable = [
        'channel', 'customer_id', 'batch_id', 'to', 'template_key', 'body', 'parts', 'status', 'provider',
        'provider_message_id', 'error', 'created_by', 'sent_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * ব্রাঞ্চ বা জোন/এলাকায় সীমিত ইউজার শুধু নিজের কাস্টমারের SMS আর নিজের পাঠানো SMS দেখে
     * (কাস্টমার ছাড়া নম্বরে পাঠানো অন্যের SMS দেখে না)
     */
    public function scopeVisible(Builder $query): Builder
    {
        $user = Auth::guard('web')->user();
        if (! $user || ($user->branch_id === null && ! $user->locationScope())) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereHas('customer', fn ($c) => (new BranchScope)->apply($c, new Customer))
            ->orWhere('created_by', $user->id));
    }
}
