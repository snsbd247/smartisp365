<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Model;

class DedicatedInvoiceItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['mbps' => 'float', 'rate' => 'float', 'amount' => 'float'];
    }
}
