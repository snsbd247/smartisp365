<?php

namespace App\Modules\Olt\Models;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** OLT তে থাকা একটা ONU। বন্ধ হলেও শেষ জানা সিগন্যাল থাকে (signal_at দেখুন)। */
class Onu extends Model
{
    public const DOWN = ['offline', 'los', 'dying_gasp'];

    protected $guarded = [];

    protected function casts(): array
    {
        return array_fill_keys(['rx_power', 'olt_rx_power', 'tx_power', 'temperature', 'logged_rx'], 'float')
            + array_fill_keys(['status_since', 'signal_at', 'last_online_at', 'logged_at', 'removed_at'], 'datetime');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkDevice::class, 'network_device_id')->withoutGlobalScopes();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withoutGlobalScopes();
    }

    public function inventorySerial(): BelongsTo
    {
        return $this->belongsTo(InventorySerial::class);
    }

    public function signals(): HasMany
    {
        return $this->hasMany(OnuSignal::class);
    }

    public function scopePresent(Builder $query): void
    {
        $query->whereNull('onus.removed_at');
    }

    /** এই কানেকশনের এখনকার ONU (সরানো ONU বাদ) */
    public function scopeForService(Builder $query, int $serviceId): void
    {
        $query->whereNull('onus.removed_at')->where('onus.customer_service_id', $serviceId);
    }

    /** সিগন্যালের রঙ অনুযায়ী ছাঁকা; শুধু এখন চালু ONU */
    public function scopeLevel(Builder $query, string $level): void
    {
        ['signal_good' => $good, 'signal_bad' => $bad] = OltSettings::all();
        $query->where('onus.status', 'online')->whereNotNull('onus.rx_power');
        match ($level) {
            'good' => $query->where('onus.rx_power', '>', $good),
            'weak' => $query->where('onus.rx_power', '<=', $good)->where('onus.rx_power', '>=', $bad),
            default => $query->where('onus.rx_power', '<', $bad),
        };
    }

    /** সিরিয়াল মেলানোর একই রূপ: HWTC1234ABCD ও 485754431234ABCD একই; MAC এ শুধু হরফ */
    public static function canonical(?string $code): ?string
    {
        $code = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $code));
        if (strlen($code) === 16 && ctype_xdigit($code) && ctype_alpha($vendor = (string) hex2bin(substr($code, 0, 8)))) {
            $code = strtoupper($vendor).substr($code, 8);
        }

        return strlen($code) >= 6 ? $code : null;
    }

    public function summary(): array
    {
        return $this->only(['id', 'port', 'onu_no', 'serial', 'mac', 'name', 'model', 'status', 'rx_power', 'olt_rx_power', 'tx_power', 'temperature', 'distance_m', 'link_source']) + [
            'level' => OltSettings::level($this->rx_power),
            'status_since' => $this->status_since?->toIso8601String(), 'signal_at' => $this->signal_at?->toIso8601String(), 'last_online_at' => $this->last_online_at?->toIso8601String(),
        ];
    }
}
