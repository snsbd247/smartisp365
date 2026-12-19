<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/** কাস্টমারের লেজার: debit = কাস্টমারের কাছে পাওনা বাড়ে, credit = কমে। কখনো বদলায় বা মোছে না। */
class CustomerTransaction extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['debit' => 'float', 'credit' => 'float', 'balance_after' => 'float', 'created_at' => 'datetime'];
    }
}
