<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DedicatedPayment extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'float', 'ait' => 'float'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(DedicatedClient::class, 'dedicated_client_id');
    }

    public function money(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
