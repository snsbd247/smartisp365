<?php

namespace App\Modules\Olt\Services;

use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Models\OnuSignal;
use App\Modules\Olt\Services\Snmp\SnmpClient;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Support\Facades\DB;

/**
 * OLT এর সব ONU: অবস্থা, সিগন্যাল, ইতিহাস, কাস্টমারের সাথে জোড়া ও অ্যালার্ট।
 * একজনের ONU বন্ধ হওয়া স্বাভাবিক (কারেন্ট গেছে), তাই অ্যালার্ট শুধু এক পোর্টে একসাথে অনেকগুলো গেলে।
 */
class OnuPoller
{
    private const LOG_MINUTES = 60;

    /** এত dB বদলালে ঘণ্টার অপেক্ষা না করে ইতিহাসে লেখা */
    private const LOG_CHANGE = 1.0;

    public function __construct(private OnuReader $reader, private OnuLinker $linker, private AlertCenter $alerts) {}

    /** @param array<int, string> $names ifIndex => নাম */
    public function poll(NetworkDevice $device, SnmpClient $client, array $names): void
    {
        $profile = $device->onuProfile();
        if (! $profile) {
            $device->forceFill(['onu_error' => 'OLT এর ব্র্যান্ড বাছা নেই'])->saveQuietly();

            return;
        }
        try {
            $rows = $this->reader->onus($client, $profile, $names);
        } catch (SnmpException $e) { // আগের তালিকা যেমন আছে থাকে
            $device->forceFill(['onu_error' => mb_substr($e->getMessage(), 0, 300), 'onu_at' => now()])->saveQuietly();

            return;
        }
        $unread = array_diff($this->reader->missing, ['cause', 'name', 'model', 'mac', 'serial', 'temperature', 'distance']);
        $before = $this->save($device, $rows);
        $this->linker->link($device);
        $present = fn () => Onu::where('network_device_id', $device->id)->present();
        $device->forceFill([
            'onu_total' => $present()->count(), 'onu_online' => $present()->where('status', 'online')->count(), 'onu_at' => now(),
            'onu_error' => $unread ? 'OLT থেকে এগুলো পড়া যায়নি: '.implode(', ', $unread) : null,
        ])->saveQuietly();
        $this->alerts($device, $before);
    }

    /** @return array<string, array{port: string, status: string}> আগের অবস্থা, শুধু যেগুলো চালু ছিল */
    private function save(NetworkDevice $device, array $rows): array
    {
        $now = now();
        $existing = Onu::where('network_device_id', $device->id)->get()->keyBy('ident');
        $insert = [];
        $logs = [];
        // একই ONU দুই জায়গায় লেখা থাকলে (পুরোনো রেজিস্ট্রেশন রয়ে গেছে) চালুটাই আসল
        uasort($rows, fn ($a, $b) => ($b['status'] === 'online') <=> ($a['status'] === 'online'));
        foreach ($rows as $index => $r) {
            $ident = Onu::canonical($r['serial']) ?? Onu::canonical($r['mac']) ?? "#{$index}";
            if (isset($insert[$ident])) {
                $ident = mb_substr("{$ident}#{$index}", 0, 60);
            }
            $old = $existing->get($ident);
            $changed = ! $old || $old->status !== $r['status'] || $old->removed_at;
            $online = $r['status'] === 'online';
            // বন্ধ ONU এর জায়গায় OLT ০ বা পুরোনো মান দেয়, তাই শেষ চালু অবস্থার মান থাকে
            $signal = $online && $r['rx'] !== null;
            $keep = fn (string $column, $new) => $online && $new !== null ? $new : $old?->{$column};
            $rx = $keep('rx_power', $r['rx']);
            $log = $changed || ! $old->logged_at || $old->logged_at->lte($now->copy()->subMinutes(self::LOG_MINUTES)->addMinute())
                || ($signal && abs($rx - ($old->logged_rx ?? -99)) >= self::LOG_CHANGE);
            $insert[$ident] = [
                'network_device_id' => $device->id, 'ident' => $ident, 'snmp_index' => $index, 'port' => $r['port'], 'onu_no' => $r['onu_no'],
                'serial' => $r['serial'] ?? $old?->serial, 'mac' => $r['mac'] ?? $old?->mac, 'name' => $r['name'] ?? $old?->name, 'model' => $r['model'] ?? $old?->model,
                'status' => $r['status'], 'status_since' => $changed ? $now : $old->status_since,
                'rx_power' => $rx, 'olt_rx_power' => $keep('olt_rx_power', $r['olt_rx']), 'tx_power' => $keep('tx_power', $r['tx']),
                'temperature' => $keep('temperature', $r['temperature']), 'distance_m' => $keep('distance_m', $r['distance'] ?: null),
                'signal_at' => $signal ? $now : $old?->signal_at, 'last_online_at' => $online ? $now : $old?->last_online_at,
                'logged_at' => $log ? $now : $old->logged_at, 'logged_rx' => $log && $signal ? $rx : $old?->logged_rx,
                'removed_at' => null, 'created_at' => $old->created_at ?? $now, 'updated_at' => $now,
            ];
            if ($log) {
                $logs[$ident] = ['at' => $now, 'status' => $r['status'], 'rx_power' => $signal ? $rx : null, 'olt_rx_power' => $online ? $r['olt_rx'] : null];
            }
        }

        DB::transaction(function () use ($device, $existing, $insert, $logs, $now) {
            $columns = array_values(array_diff(array_keys(reset($insert)), ['network_device_id', 'ident', 'created_at']));
            foreach (array_chunk(array_values($insert), 200) as $chunk) {
                Onu::upsert($chunk, ['network_device_id', 'ident'], $columns);
            }
            $gone = $existing->whereNull('removed_at')->diffKeys($insert)->modelKeys();
            foreach (array_chunk($gone, 500) as $ids) {
                Onu::whereIn('id', $ids)->update(['removed_at' => $now, 'status' => 'offline']);
            }
            $ids = Onu::where('network_device_id', $device->id)->pluck('id', 'ident');
            $signals = [];
            foreach ($logs as $ident => $row) {
                $signals[] = ['onu_id' => $ids[$ident]] + $row;
            }
            foreach (array_chunk($signals, 500) as $chunk) {
                OnuSignal::insert($chunk);
            }
        });

        return $existing->where('status', 'online')->whereNull('removed_at')->map(fn ($o) => ['port' => $o->port, 'status' => $o->status])->all();
    }

    private function alerts(NetworkDevice $device, array $before): void
    {
        $settings = OltSettings::all();
        $limit = (int) $settings['mass_down'];
        $onus = Onu::where('network_device_id', $device->id)->present()->get(['ident', 'port', 'status', 'status_since', 'rx_power', 'name', 'serial', 'mac']);

        foreach ($onus->groupBy('port') as $port => $list) {
            $key = 'pon:down:'.$device->id.':'.md5($port);
            $dropped = $list->filter(fn ($o) => isset($before[$o->ident]) && in_array($o->status, Onu::DOWN, true));
            $was = collect($before)->where('port', $port)->count();
            // বড় পোর্টে নির্দিষ্ট সংখ্যা; ছোট পোর্টে (৩টার বেশি) সবগুলো একসাথে গেলে
            if ($dropped->count() >= $limit || ($was >= 3 && $dropped->count() === $was)) {
                $power = $dropped->where('status', 'dying_gasp')->count() > $dropped->count() / 2;
                $why = $power ? 'বেশিরভাগ বিদ্যুৎ যাওয়ার সংকেত দিয়েছে' : 'ফাইবার কাটা বা স্প্লিটারে সমস্যা হতে পারে';
                $this->alerts->raise($key, 'pon_down', Alert::CRITICAL, "{$device->name} — {$port}: একসাথে {$dropped->count()} টা ONU বন্ধ ({$was} টা চালু ছিল)। {$why}।");
            } elseif ($alert = Alert::active()->where('key', $key)->first()) {
                $still = $list->filter(fn ($o) => in_array($o->status, Onu::DOWN, true) && $o->status_since?->gte($alert->opened_at->copy()->subMinute()))->count();
                if ($still < max(1, min($limit, 3))) {
                    $this->alerts->resolve($key);
                }
            }
        }

        $bad = $onus->filter(fn ($o) => $o->status === 'online' && $o->rx_power !== null && $o->rx_power < $settings['signal_bad'])->sortBy('rx_power');
        $key = "onu:signal:{$device->id}";
        if ($settings['signal_alert'] && $bad->isNotEmpty()) {
            $list = $bad->take(5)->map(fn ($o) => ($o->name ?? $o->serial ?? $o->mac ?? $o->port)." ({$o->rx_power} dBm)")->implode(', ');
            $this->alerts->raise($key, 'onu_low_signal', Alert::WARNING, "{$device->name}: {$bad->count()} টা ONU এর সিগন্যাল খারাপ — {$list}");
        } else {
            $this->alerts->resolve($key);
        }
    }
}
