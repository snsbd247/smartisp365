<?php

namespace App\Modules\Olt\Jobs;

use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Services\Snmp\SnmpConnector;
use App\Modules\Olt\Services\Snmp\SnmpException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** একটা ONU রিবুট (OLT তে SNMP SET)। পুরোনো অনুরোধ পরে চালানো হয় না। */
class RebootOnu implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    private int $requestedAt;

    public function __construct(public int $onuId)
    {
        $this->onQueue('network');
        $this->requestedAt = now()->timestamp;
    }

    public function handle(SnmpConnector $connector, AlertCenter $alerts): void
    {
        $onu = Onu::with('device')->present()->find($this->onuId);
        $reboot = $onu?->device?->is_active ? $onu->device->onuProfile()['reboot'] ?? null : null;
        if (! $reboot || $this->requestedAt < now()->subMinutes(10)->timestamp) {
            return;
        }
        $key = "onu:reboot:{$onu->id}";
        try {
            $client = $connector->open($onu->device, 5, write: true);
            $client->setInteger("{$reboot['oid']}.{$onu->snmp_index}", (int) $reboot['value']);
            $client->close();
            $alerts->resolve($key);
        } catch (SnmpException $e) {
            $alerts->raise($key, 'onu_reboot_failed', Alert::WARNING, "ONU রিবুট হয়নি: {$onu->device->name} {$onu->port}:{$onu->onu_no} — {$e->getMessage()}");
        }
    }
}
