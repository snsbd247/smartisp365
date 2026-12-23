<?php

namespace App\Modules\Olt\Services;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;

/**
 * কোন ONU কোন কাস্টমারের। আগে গুদামের সিরিয়াল/MAC (কাস্টমারের কাছে বসানো), না পেলে OLT তে লেখা নাম = PPPoE ইউজারনেম বা কাস্টমার কোড।
 * হাতে জোড়া (manual) বা হাতে খোলা (none) ONU তে হাত দেওয়া হয় না।
 */
class OnuLinker
{
    public function link(NetworkDevice $device): void
    {
        $onus = Onu::where('network_device_id', $device->id)->present()->get(['id', 'ident', 'serial', 'mac', 'name', 'customer_service_id', 'inventory_serial_id', 'link_source']);
        $installed = $this->installed();
        $moved = Onu::where('network_device_id', '!=', $device->id)->where('link_source', 'manual')->whereNotNull('customer_service_id')->pluck('customer_service_id', 'ident');
        $named = $this->named($onus->filter(fn ($o) => ! in_array($o->link_source, ['manual', 'none'], true))->pluck('name')->filter()->unique()->values()->all());

        foreach ($onus as $onu) {
            $found = $installed[Onu::canonical($onu->serial) ?? '-'] ?? $installed[Onu::canonical($onu->mac) ?? '-'] ?? null;
            $fields = ['inventory_serial_id' => $found['serial'] ?? null];
            if ($onu->link_source === null && ($old = $moved[$onu->ident] ?? null)) { // অন্য OLT থেকে সরানো, হাতে জোড়া ছিল
                $fields += ['customer_service_id' => $old, 'link_source' => 'manual'];
            } elseif (! in_array($onu->link_source, ['manual', 'none'], true)) {
                $service = $found['service'] ?? null;
                $source = 'inventory';
                if (! $service) {
                    $service = $named[mb_strtolower($onu->name ?? '')] ?? null;
                    $source = 'name';
                }
                $fields += ['customer_service_id' => $service, 'link_source' => $service ? $source : null];
            }
            $onu->fill($fields);
            if ($onu->isDirty()) {
                $onu->save();
            }
        }
    }

    /** @return array<string, array{service: ?int, serial: int}> সিরিয়াল/MAC => কানেকশন */
    private function installed(): array
    {
        $devices = CustomerDevice::with('serial:id,serial,mac')->where('status', 'installed')->whereNotNull('inventory_serial_id')->get(['id', 'customer_id', 'customer_service_id', 'inventory_serial_id']);
        // কানেকশন লেখা না থাকলে কাস্টমারের একটাই কানেকশন হলে সেটা
        $single = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('status', '!=', 'disabled')
            ->whereIn('customer_id', $devices->whereNull('customer_service_id')->pluck('customer_id')->unique())
            ->groupBy('customer_id')->havingRaw('COUNT(*) = 1')->selectRaw('customer_id, MIN(id) AS id')->pluck('id', 'customer_id');
        $out = [];
        foreach ($devices as $d) {
            foreach ([$d->serial?->serial, $d->serial?->mac] as $code) {
                if ($key = Onu::canonical($code)) {
                    $out[$key] = ['service' => $d->customer_service_id ?? $single[$d->customer_id] ?? null, 'serial' => $d->inventory_serial_id];
                }
            }
        }

        return $out;
    }

    /** @return array<string, int> ছোট হাতের নাম => কানেকশন */
    private function named(array $names): array
    {
        $out = [];
        // OLT তে নাম বড় বা ছোট হাতে লেখা থাকতে পারে
        $names = array_values(array_unique([...$names, ...array_map(mb_strtolower(...), $names), ...array_map(mb_strtoupper(...), $names)]));
        foreach (array_chunk($names, 500) as $chunk) {
            $services = fn () => CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('status', '!=', 'disabled');
            $codes = Customer::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('code', $chunk)->pluck('code', 'id');
            foreach ($services()->whereIn('customer_id', $codes->keys())->get(['id', 'customer_id'])->groupBy('customer_id') as $customer => $rows) {
                if ($rows->count() === 1) {
                    $out[mb_strtolower($codes[$customer])] = $rows[0]->id;
                }
            }
            foreach ($services()->whereIn('username', $chunk)->get(['id', 'username']) as $s) {
                $out[mb_strtolower($s->username)] = $s->id;
            }
        }

        return $out;
    }
}
