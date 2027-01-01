<?php

namespace App\Modules\Olt\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Olt\Support\OnuProfiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/** OLT, managed switch বা SNMP আছে এমন অন্য ডিভাইস। ব্রাঞ্চের ইউজার দেখে নিজের ব্রাঞ্চের ও ব্রাঞ্চ ছাড়া ডিভাইস। */
class NetworkDevice extends Model
{
    use Auditable, SoftDeletes;

    public const TYPES = ['olt', 'switch', 'other'];

    protected $fillable = ['branch_id', 'type', 'name', 'host', 'snmp_port', 'snmp_version', 'community', 'write_community', 'snmp_v3', 'cli', 'cli_commands', 'profile', 'profile_custom', 'is_active', 'notes'];

    protected $hidden = ['community', 'write_community', 'snmp_v3', 'cli'];

    protected static function booted(): void
    {
        static::addGlobalScope('branch', function (Builder $query) {
            $user = Auth::guard('web')->hasUser() ? Auth::guard('web')->user() : null;
            if ($user?->branch_id) {
                $query->where(fn ($q) => $q->whereNull('network_devices.branch_id')->orWhere('network_devices.branch_id', $user->branch_id));
            }
        });
    }

    protected function casts(): array
    {
        return ['community' => 'encrypted', 'write_community' => 'encrypted', 'snmp_v3' => 'encrypted:array', 'cli' => 'encrypted:array', 'cli_commands' => 'array', 'profile_custom' => 'array', 'is_active' => 'boolean',
            'last_seen_at' => 'datetime', 'last_checked_at' => 'datetime', 'ports_at' => 'datetime', 'onu_at' => 'datetime', 'last_trap_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(NetworkPort::class);
    }

    public function onus(): HasMany
    {
        return $this->hasMany(Onu::class);
    }

    /** ONU রিস্টার্টের মতো কমান্ড দেওয়ার তথ্য আছে কি না */
    public function writable(): bool
    {
        return $this->snmp_version === '3' ? ! empty($this->snmp_v3['write']) : (bool) $this->write_community;
    }

    /** ONU authorize/VLAN এর কমান্ড পাঠানোর তথ্য আছে কি না */
    public function cliReady(): bool
    {
        return $this->type === 'olt' && ! empty($this->cli['user']) && ! empty($this->cli['password']);
    }

    public function onuProfile(): ?array
    {
        return $this->type === 'olt' ? OnuProfiles::resolve($this->profile, $this->profile_custom) : null;
    }
}
