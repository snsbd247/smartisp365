<?php

namespace App\Modules\Olt\Jobs;

use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\Cli\CliException;
use App\Modules\Olt\Services\OnuCli;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * ONU authorize / deregister / VLAN এর কমান্ড OLT এ পাঠানো।
 * ফল ১ ঘণ্টা cache এ থাকে, Studio সেটাই দেখায়; ব্যর্থ হলে অ্যালার্টও ওঠে।
 */
class RunOnuCommand implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    private int $requestedAt;

    public function __construct(public int $deviceId, public string $action, public array $commands, public ?int $onuId = null)
    {
        $this->onQueue('network');
        $this->requestedAt = now()->timestamp;
    }

    public static function key(int $deviceId): string
    {
        return "olt.cli.{$deviceId}";
    }

    public function handle(OnuCli $cli, AlertCenter $alerts): void
    {
        $device = NetworkDevice::withoutGlobalScopes()->find($this->deviceId);
        if (! $device || ! $device->is_active || $this->commands === [] || $this->requestedAt < now()->subMinutes(10)->timestamp) {
            return;
        }
        $alertKey = "olt:cli:{$device->id}";
        try {
            $transcript = $cli->run($device, $this->commands);
            $error = OnuCli::rejected($transcript);
            $this->remember($transcript, $error);
            $error === null
                ? $alerts->resolve($alertKey)
                : $alerts->raise($alertKey, 'onu_command_failed', Alert::WARNING, "OLT কমান্ড নেয়নি: {$device->name} — {$error}");
        } catch (CliException $e) {
            $this->remember('', $e->getMessage());
            $alerts->raise($alertKey, 'onu_command_failed', Alert::WARNING, "ONU এর কমান্ড পাঠানো যায়নি: {$device->name} — {$e->getMessage()}");
        }
    }

    private function remember(string $transcript, ?string $error): void
    {
        Cache::put(self::key($this->deviceId), [
            'action' => $this->action, 'onu_id' => $this->onuId, 'at' => now()->toIso8601String(),
            'commands' => $this->commands, 'transcript' => $transcript, 'error' => $error,
        ], now()->addHour());
    }
}
