<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Chart of Accounts এর একটা খাত (database_schema.md §১১) */
class Account extends Model
{
    use Auditable;

    public const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    /** যে ধরনে debit মানে বাড়া */
    public const DEBIT_TYPES = ['asset', 'expense'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function money(): HasOne
    {
        return $this->hasOne(MoneyAccount::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
