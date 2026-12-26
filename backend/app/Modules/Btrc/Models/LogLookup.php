<?php

namespace App\Modules\Btrc\Models;

use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** লগ খোঁজার রেকর্ড: শুধু যোগ হয়, বদলানো বা মোছা যায় না */
class LogLookup extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        $deny = fn () => throw new LogicException('লগ খোঁজার রেকর্ড বদলানো যায় না');
        static::updating($deny);
        static::deleting($deny);
    }

    protected function casts(): array
    {
        return ['params' => 'array', 'result' => 'encrypted:array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
