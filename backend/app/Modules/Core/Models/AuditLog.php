<?php

namespace App\Modules\Core\Models;

use App\Modules\Backup\Models\Backup;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerDocument;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use App\Modules\Customer\Models\Reseller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Permission\Models\Role;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** অডিট লগ পেজের "ধরন" ফিল্টার → model; নতুন Auditable model হলে এখানে যোগ করুন */
    public const TYPES = [
        'user' => User::class,
        'role' => Role::class,
        'branch' => Branch::class,
        'zone' => Zone::class,
        'area' => Area::class,
        'reseller' => Reseller::class,
        'customer' => Customer::class,
        'backup' => Backup::class,
        'alert' => Alert::class,
        'package' => Package::class,
        'service' => CustomerService::class,
        'document' => CustomerDocument::class,
        'invoice' => Invoice::class,
        'payment' => Payment::class,
        'approval' => ApprovalRequest::class,
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
