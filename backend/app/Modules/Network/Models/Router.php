<?php

namespace App\Modules\Network\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Services\RadiusStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** MikroTik রাউটার (database_schema.md §৬)। ব্রাঞ্চের ইউজার দেখে নিজের ব্রাঞ্চের ও ব্রাঞ্চ ছাড়া রাউটার। */
class Router extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['branch_id', 'name', 'link', 'host', 'api_port', 'use_ssl', 'username', 'password', 'mode', 'is_active',
        'auth', 'ppp_base_profile', 'hotspot_server', 'dhcp_server', 'lan_interface', 'hotspot_setup', 'notes'];

    protected $hidden = ['password', 'radius_secret', 'pull_key', 'pull_hash'];

    protected static function booted(): void
    {
        static::saving(function (Router $r) {
            if ($r->auth === 'radius' && ! $r->radius_secret) {
                $r->radius_secret = Str::random(32);
            }
            if ($r->pulls() && ! $r->pull_hash) {
                $r->pull_key = Str::random(40);
                $r->pull_hash = hash('sha256', $r->pull_key);
            }
        });
        static::saved(fn (Router $r) => $r->wasRecentlyCreated || $r->wasChanged(['auth', 'host', 'name', 'is_active', 'radius_secret']) ? RadiusStore::nas($r) : null);
        static::deleted(fn (Router $r) => RadiusStore::nas($r));
        static::addGlobalScope('branch', function (Builder $query) {
            $user = Auth::guard('web')->hasUser() ? Auth::guard('web')->user() : null;
            if ($user?->branch_id) {
                $query->where(fn ($q) => $q->whereNull('routers.branch_id')->orWhere('routers.branch_id', $user->branch_id));
            }
        });
    }

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'radius_secret' => 'encrypted', 'pull_key' => 'encrypted', 'hotspot_setup' => 'array', 'use_ssl' => 'boolean', 'is_active' => 'boolean', 'last_seen_at' => 'datetime', 'last_checked_at' => 'datetime', 'usage_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(CustomerService::class);
    }

    /** PPPoE ও Hotspot এর লগিন এই সার্ভারের FreeRADIUS দেখে */
    public function radius(): bool
    {
        return $this->auth === 'radius';
    }

    /** Public IP নেই: সার্ভার ঢুকতে পারে না, রাউটার নিজে কয়েক সেকেন্ড পরপর ভাউচার আনে (RouterPull) */
    public function pulls(): bool
    {
        return $this->link === 'pull';
    }

    public function pullKey(): string
    {
        return (string) $this->pull_key;
    }

    public function controls(): bool
    {
        return $this->is_active && $this->mode === 'control';
    }
}
