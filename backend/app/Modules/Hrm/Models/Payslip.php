<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Accounts\Models\MoneyAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক কর্মচারীর এক মাসের বেতন */
class Payslip extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['breakdown' => 'array', 'gross' => 'float', 'commission' => 'float', 'deductions' => 'float', 'advance_recovery' => 'float', 'net' => 'float', 'paid_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function money(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }
}
