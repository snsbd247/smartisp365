<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_price' => 'float', 'amount' => 'float'];
    }
}
