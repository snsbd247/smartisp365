<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ডেডিকেটেড/কর্পোরেট ব্যান্ডউইথ ক্লায়েন্ট: মাস শেষে বিল (পোস্টপেইড) */
class DedicatedClient extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $attributes = ['vat_rate' => 5, 'vat_included' => false, 'ait_rate' => 0, 'due_days' => 15, 'status' => 'active', 'balance' => 0];

    protected function casts(): array
    {
        return ['vat_rate' => 'float', 'vat_included' => 'boolean', 'ait_rate' => 'float', 'balance' => 'float', 'due_days' => 'integer'];
    }

    public function links(): HasMany
    {
        return $this->hasMany(DedicatedLink::class)->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(DedicatedInvoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DedicatedPayment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
