<?php

namespace App\Modules\Btrc\Models;

use App\Modules\Btrc\Support\Ip;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Network\Models\Router;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * নির্দিষ্ট পোর্টের NAT: প্রতিটা প্রাইভেট IP এর Public IP ও পোর্ট আগে থেকেই ঠিক,
 * তাই Public IP + পোর্ট জানলে NAT লগ ছাড়াই প্রাইভেট IP বের হয়।
 */
class NatPlan extends Model
{
    use Auditable;

    protected $fillable = ['router_id', 'name', 'private_from', 'private_to', 'public_from', 'public_to', 'port_from', 'port_to', 'ports_per_user', 'out_interface', 'active_from', 'active_to'];

    protected function casts(): array
    {
        return ['active_from' => 'datetime', 'active_to' => 'datetime'];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class)->withTrashed()->withoutGlobalScope('branch');
    }

    public function scopeActiveAt(Builder $query, $time): void
    {
        $query->where('active_from', '<=', $time)->where(fn ($q) => $q->whereNull('active_to')->orWhere('active_to', '>', $time));
    }

    public function users(): int
    {
        return Ip::toInt($this->private_to) - Ip::toInt($this->private_from) + 1;
    }

    /** এক Public IP তে কতজন */
    public function perIp(): int
    {
        return intdiv($this->port_to - $this->port_from + 1, $this->ports_per_user);
    }

    public function capacity(): int
    {
        return (Ip::toInt($this->public_to) - Ip::toInt($this->public_from) + 1) * $this->perIp();
    }

    /** @return array{private: string, public: string, from: int, to: int}|null */
    public function block(int $index): ?array
    {
        if ($index < 0 || $index >= min($this->users(), $this->capacity())) {
            return null;
        }
        $from = $this->port_from + ($index % $this->perIp()) * $this->ports_per_user;

        return ['private' => long2ip(Ip::toInt($this->private_from) + $index), 'public' => long2ip(Ip::toInt($this->public_from) + intdiv($index, $this->perIp())),
            'from' => $from, 'to' => $from + $this->ports_per_user - 1];
    }

    public function blockOf(string $private): ?array
    {
        return $this->block(Ip::toInt($private) - Ip::toInt($this->private_from));
    }

    /** Public IP + পোর্ট → কোন প্রাইভেট IP */
    public function locate(string $public, int $port): ?array
    {
        $ip = Ip::toInt($public) - Ip::toInt($this->public_from);
        $slot = intdiv($port - $this->port_from, $this->ports_per_user);
        if ($ip < 0 || $port < $this->port_from || $slot >= $this->perIp()) {
            return null;
        }
        $block = $this->block($ip * $this->perIp() + $slot);

        return $block && $block['public'] === $public ? $block : null;
    }
}
