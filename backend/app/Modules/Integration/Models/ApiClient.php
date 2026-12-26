<?php

namespace App\Modules\Integration\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** বাইরের সফটওয়্যারের API টোকেন; আসল টোকেন কোথাও থাকে না, শুধু hash */
class ApiClient extends Model
{
    use Auditable;

    public const ABILITIES = ['packages.read', 'customers.read', 'billing.read', 'requests.create'];

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = ['abilities' => 'array', 'allowed_ips' => 'array', 'is_active' => 'boolean', 'expires_on' => 'date', 'last_used_at' => 'datetime'];

    /** নতুন টোকেন বসায় আর ফেরত দেয় — শুধু এই একবার দেখা যায় */
    public function issueToken(): string
    {
        $token = 'isp_'.Str::random(44);
        $this->forceFill(['token_hash' => hash('sha256', $token), 'token_hint' => substr($token, -4)]);

        return $token;
    }

    public static function findByToken(?string $token): ?self
    {
        return $token && str_starts_with($token, 'isp_') ? self::where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function usable(): bool
    {
        return $this->is_active && ! $this->expires_on?->endOfDay()->isPast();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
