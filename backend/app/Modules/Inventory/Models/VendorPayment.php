<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorPayment extends Model
{
    use Auditable;

    public const METHODS = ['cash', 'bank', 'bkash', 'nagad'];

    protected $fillable = ['vendor_id', 'purchase_order_id', 'date', 'amount', 'method', 'money_account_id', 'reference', 'note', 'status', 'void_reason', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'float'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function money(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
