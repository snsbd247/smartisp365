<?php

namespace App\Modules\Payment\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** পার্সোনাল bKash/Nagad নম্বরের SMS যে Android ফোন থেকে আসে (SMS forwarder অ্যাপ) */
class MfsDevice extends Model
{
    use Auditable;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_seen_at' => 'datetime'];
    }

    /** নতুন টোকেন বসায় আর সেটা ফেরত দেয় — শুধু এই একবার দেখা যায় */
    public function issueToken(): string
    {
        $token = Str::random(40);
        $this->forceFill(['token_hash' => hash('sha256', $token), 'token_hint' => substr($token, -4)]);

        return $token;
    }

    public static function findByToken(?string $token): ?self
    {
        if (! $token || strlen($token) < 20) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $token))->where('is_active', true)->first();
    }
}
