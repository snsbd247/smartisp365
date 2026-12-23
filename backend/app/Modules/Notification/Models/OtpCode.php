<?php

namespace App\Modules\Notification\Models;

use Illuminate\Database\Eloquent\Model;

/** মোবাইলে পাঠানো যাচাই কোড; কোড নিজে রাখা হয় না, শুধু HMAC */
class OtpCode extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['mobile', 'purpose', 'customer_id', 'code_hash', 'attempts', 'expires_at', 'used_at', 'ip'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
