<?php

namespace App\Modules\Gis\Services;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\FiberCore;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Models\Splitter;
use App\Modules\Gis\Support\GisSettings;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** ম্যাপ, জায়গার ভেতরের জোড়া, রাস্তা ও "কারা আক্রান্ত" দেখানোর ডাটা */
final class GisView
{
    public function __construct(private FiberService $fiber) {}

    /**
     * কানেকশনের এখনকার অবস্থা: রাউটার আগে, তারপর ONU।
     *
     * @param  iterable<CustomerService>  $services
     * @return array<int, string> service_id => online / offline / suspended / unknown
     */
    public function states(iterable $services): array
    {
        $services = collect($services);
        $onus = [];
        foreach ($services->pluck('id')->chunk(1000) as $ids) {
            $onus += Onu::present()->whereIn('customer_service_id', $ids)->pluck('status', 'customer_service_id')->all();
        }

        return $services->mapWithKeys(function ($s) use ($onus) {
            $onu = $onus[$s->id] ?? null;

            return [$s->id => match (true) {
                $s->status !== 'active' => 'suspended',
                $s->router_id !== null && $s->is_online !== null => $s->is_online ? 'online' : 'offline',
                $onu === 'online' => 'online',
                in_array($onu, Onu::DOWN, true) => 'offline',
                default => 'unknown',
            }];
        })->all();
    }

    public function map(bool $customers): array
    {
        $graph = new FiberGraph;
        $loads = $graph->loads();
        $services = CustomerService::query()->whereHas('customer', fn ($q) => $q->where('status', '!=', 'left'))->get(['id', 'customer_id', 'status', 'router_id', 'is_online']);
        $states = $this->states($services);
        $count = fn (array $ids) => ['total' => count($mine = array_intersect_key($states, array_flip($ids))), 'online' => count(array_keys($mine, 'online')), 'offline' => count(array_keys($mine, 'offline'))];
        $used = $this->usedCores();

        return [
            'nodes' => MapNode::with(['device:id,name,status'])->orderBy('name')->get()->map(fn (MapNode $n) => $n->only(['id', 'type', 'name', 'lat', 'lng', 'address', 'network_device_id'])
                + ['device' => $n->device?->only(['id', 'name', 'status'])] + $count($loads['nodes'][$n->id] ?? [])),
            'cables' => FiberCable::with(['from', 'to'])->orderBy('name')->get()->map(fn (FiberCable $c) => $c->only(['id', 'name', 'status', 'core_count', 'from_node_id', 'to_node_id'])
                + ['line' => $c->line(), 'meters' => $c->meters(), 'used' => $used[$c->id] ?? 0] + $count($loads['cables'][$c->id] ?? [])),
            'customers' => $customers ? $this->pins($services, $states, $graph->services()) : [],
            'no_location' => $customers ? Customer::whereNotIn('status', Customer::NOT_MONTHLY)->whereNull('lat')->count() : 0,
            'settings' => GisSettings::all(),
        ];
    }

    private function pins(Collection $services, array $states, array $joined): Collection
    {
        $byCustomer = $services->groupBy('customer_id');

        return Customer::where('status', '!=', 'left')->whereNotNull('lat')->whereNotNull('lng')->orderBy('id')->get(['id', 'code', 'name', 'lat', 'lng', 'status'])
            ->map(function (Customer $c) use ($byCustomer, $states, $joined) {
                $ids = ($byCustomer[$c->id] ?? collect())->pluck('id');
                $mine = $ids->map(fn ($id) => $states[$id]);
                // একাধিক কানেকশন থাকলে খারাপটাই দেখায়
                $state = collect(['offline', 'online', 'unknown', 'suspended'])->first(fn ($s) => $mine->contains($s)) ?? 'unknown';

                return $c->only(['id', 'code', 'name', 'lat', 'lng']) + ['state' => $state, 'service_id' => $ids->first(fn ($id) => isset($joined[$id])) ?? $ids->first(),
                    'node_id' => $ids->map(fn ($id) => $joined[$id] ?? null)->filter()->first()];
            });
    }

    /** @return array<int, int> cable_id => কয়টা কোর জোড়া লাগানো */
    public function usedCores(): array
    {
        $ids = DB::table('splice_ends')->where('end_key', 'like', 'core:%')->distinct()->pluck('end_key')->map(fn ($k) => (int) substr($k, 5));
        $counts = [];
        foreach ($ids->chunk(1000) as $chunk) {
            foreach (FiberCore::whereKey($chunk)->selectRaw('fiber_cable_id, COUNT(*) AS n')->groupBy('fiber_cable_id')->pluck('n', 'fiber_cable_id') as $cable => $n) {
                $counts[$cable] = ($counts[$cable] ?? 0) + $n;
            }
        }

        return $counts;
    }

    /** একটা জায়গার ভেতর: কোন ক্যাবল আসে, কোন মাথা কার সাথে জোড়া */
    public function node(MapNode $node): array
    {
        $ends = DB::table('splice_ends')->where('map_node_id', $node->id)->orderBy('id')->get(['splice_id', 'end_key']);
        $labels = $this->fiber->labels($ends->pluck('end_key')->all());
        $joined = [];
        foreach ($ends->groupBy('splice_id') as $id => $pair) {
            foreach ([[0, 1], [1, 0]] as [$me, $other]) {
                if (isset($pair[$me], $pair[$other])) {
                    $joined[$pair[$me]->end_key] = ['splice_id' => $id, 'key' => $pair[$other]->end_key, 'label' => $labels[$pair[$other]->end_key]];
                }
            }
        }
        $cables = FiberCable::withoutGlobalScope('branch')->with(['from', 'to', 'cores' => fn ($q) => $q->orderBy('number')])
            ->where(fn ($q) => $q->where('from_node_id', $node->id)->orWhere('to_node_id', $node->id))->orderBy('name')->get();
        $ports = $node->type === 'olt' ? collect($node->network_device_id ? Onu::present()->where('network_device_id', $node->network_device_id)->distinct()->pluck('port') : [])
            ->merge(collect(array_keys($joined))->filter(fn ($k) => str_starts_with($k, 'pon:'))->map(fn ($k) => substr($k, 4)))->unique()->sort(SORT_NATURAL)->values() : collect();

        return $node->only(['id', 'branch_id', 'type', 'name', 'lat', 'lng', 'address', 'notes', 'network_device_id']) + [
            'device' => $node->device?->only(['id', 'name', 'status']),
            'cables' => $cables->map(fn (FiberCable $c) => $c->only(['id', 'name', 'status', 'core_count']) + [
                'other' => ($c->from_node_id === $node->id ? $c->to : $c->from)->only(['id', 'name', 'type']), 'meters' => $c->meters(),
                'cores' => $c->cores->map(fn (FiberCore $k) => $k->only(['id', 'number', 'status', 'note']) + ['joined' => $joined["core:{$k->id}"] ?? null]),
            ]),
            'splitters' => $node->splitters()->orderBy('name')->get()->map(fn (Splitter $s) => $s->only(['id', 'name', 'ratio', 'notes']) + [
                'loss' => Splitter::LOSS[$s->ratio], 'input' => $joined["sin:{$s->id}"] ?? null,
                'ports' => collect(range(1, $s->ratio))->map(fn ($n) => ['number' => $n, 'joined' => $joined["sout:{$s->id}:{$n}"] ?? null]),
            ]),
            'pon' => $ports->map(fn ($p) => ['port' => $p, 'joined' => $joined["pon:{$p}"] ?? null]),
            'services' => collect($joined)->filter(fn ($j, $k) => str_starts_with($k, 'svc:'))->map(fn ($j, $k) => ['id' => (int) substr($k, 4), 'label' => $labels[$k], 'joined' => $j])->values(),
        ];
    }

    /** কাস্টমার → … → PON, প্রতি ধাপের ক্ষয় ও হিসাব করা সিগন্যালসহ */
    public function trace(CustomerService $service): array
    {
        $path = (new FiberGraph)->up($service->id);
        $settings = GisSettings::all();
        $of = fn (string $type, string $field = 'id') => collect($path['steps'])->where('type', $type)->pluck($field)->unique();
        $nodes = MapNode::withoutGlobalScope('branch')->with('device:id,name,status')->findMany($of('node'))->keyBy('id');
        $cables = FiberCable::withoutGlobalScope('branch')->with(['from', 'to'])->findMany($of('core', 'cable'))->keyBy('id');
        $cores = FiberCore::findMany($of('core'))->keyBy('id');
        $splitters = Splitter::findMany($of('splitter'))->keyBy('id');
        $problems = [];
        $loss = 0.0;
        $meters = 0;
        $steps = [];
        foreach ($path['steps'] as $step) {
            if ($step['type'] === 'node') {
                $n = $nodes[$step['id']] ?? null;
                $steps[] = $step + ['name' => $n?->name, 'node_type' => $n?->type, 'lat' => $n?->lat, 'lng' => $n?->lng];
            } elseif ($step['type'] === 'core') {
                $cable = $cables[$step['cable']];
                $core = $cores[$step['id']];
                $m = $cable->meters();
                $meters += $m;
                $loss += $m / 1000 * $settings['fiber_loss'];
                if ($cable->status !== 'active') {
                    $problems[] = ['type' => $cable->status === 'cut' ? 'cable_cut' : 'cable_planned', 'name' => $cable->name];
                }
                if ($core->status === 'broken') {
                    $problems[] = ['type' => 'core_broken', 'name' => "{$cable->name} #{$core->number}"];
                }
                $steps[] = $step + ['name' => $cable->name, 'meters' => $m, 'core_count' => $cable->core_count];
            } elseif ($step['type'] === 'splitter') {
                $s = $splitters[$step['id']];
                $loss += Splitter::LOSS[$s->ratio];
                $steps[] = $step + ['name' => $s->name, 'ratio' => $s->ratio, 'loss' => Splitter::LOSS[$s->ratio]];
            } else {
                $steps[] = $step + ['name' => $nodes[$step['id']]?->device?->name ?? $nodes[$step['id']]?->name];
            }
        }
        $joints = max(0, collect($path['steps'])->where('type', '!=', 'node')->count()); // প্রতি জিনিসের মাঝে একটা করে জোড়া
        $loss += $joints * $settings['splice_loss'];
        $onu = Onu::present()->with('device:id,name')->where('customer_service_id', $service->id)->first();
        if (in_array($path['end'], ['open', 'loop'], true)) {
            $problems[] = ['type' => $path['end'], 'name' => collect($steps)->last(fn ($s) => $s['type'] === 'node')['name'] ?? ''];
        }
        $device = $path['pon'] ? $nodes[$path['pon']['node']]?->network_device_id : null;
        if ($onu && $device && ($device !== $onu->network_device_id || trim($onu->port) !== $path['pon']['port'])) {
            $problems[] = ['type' => 'pon_mismatch', 'name' => "{$onu->device?->name} {$onu->port}"];
        }

        return [
            'service_id' => $service->id, 'end' => $path['end'], 'steps' => $steps, 'problems' => $problems, 'meters' => $meters,
            'loss' => round($loss, 1), 'expected_rx' => $path['end'] === 'pon' ? round($settings['tx_power'] - $loss, 1) : null,
            'onu' => $onu?->summary(), 'state' => $this->states([$service])[$service->id],
            'customer' => $service->customer->only(['id', 'code', 'name', 'lat', 'lng']),
        ];
    }

    /** জিনিসটা নষ্ট হলে কারা বন্ধ হবে */
    public function impact(string $type, int $id, ?string $port): array
    {
        $ids = (new FiberGraph)->through($type, $id, $port);
        $services = collect($ids)->chunk(1000)->flatMap(fn ($chunk) => CustomerService::with('customer:id,code,name,mobile,address,status')
            ->whereHas('customer', fn ($q) => $q->where('status', '!=', 'left'))->findMany($chunk));
        $states = $this->states($services);

        return [
            'total' => $services->count(), 'offline' => count(array_keys($states, 'offline')), 'online' => count(array_keys($states, 'online')),
            'customer_ids' => $services->pluck('customer_id')->unique()->values(),
            'customers' => $services->map(fn ($s) => $s->customer->only(['id', 'code', 'name', 'mobile', 'address']) + ['service_id' => $s->id, 'username' => $s->username, 'state' => $states[$s->id]])
                ->sortBy([fn ($a, $b) => ($b['state'] === 'offline') <=> ($a['state'] === 'offline'), ['code', 'asc']])->values(),
        ];
    }

    /** OLT ডিভাইস যেগুলো ম্যাপে বসানো যায় */
    public function olts(): Collection
    {
        $placed = MapNode::withoutGlobalScope('branch')->whereNotNull('network_device_id')->pluck('id', 'network_device_id');

        return NetworkDevice::where('type', 'olt')->orderBy('name')->get(['id', 'name'])->map(fn ($d) => $d->only(['id', 'name']) + ['node_id' => $placed[$d->id] ?? null]);
    }
}
