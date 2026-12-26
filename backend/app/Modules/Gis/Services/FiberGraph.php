<?php

namespace App\Modules\Gis\Services;

use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\Splitter;
use Illuminate\Support\Facades\DB;

/**
 * পুরো ফাইবারের ছবি মেমোরিতে: কোন মাথা কোথায় কার সাথে জোড়া। কাস্টমার থেকে PON পর্যন্ত রাস্তা এখান থেকেই বের হয়।
 * ব্রাঞ্চের সীমা এখানে খাটে না, কারণ লাইন অন্য ব্রাঞ্চের জায়গা দিয়েও যেতে পারে।
 */
final class FiberGraph
{
    /** @var array<int, array<string, string>> node_id => [key => অন্য মাথার key] */
    private array $joints = [];

    /** @var array<int, array{cable: int, number: int}> */
    private array $cores = [];

    /** @var array<int, array{from: int, to: int}> */
    private array $cables = [];

    /** @var array<int, array{node: int, ratio: int, name: string}> */
    private array $splitters = [];

    /** @var array<int, int> service_id => node_id */
    private array $services = [];

    public function __construct()
    {
        foreach (DB::table('splice_ends')->orderBy('splice_id')->orderBy('id')->get(['splice_id', 'map_node_id', 'end_key'])->groupBy('splice_id') as $ends) {
            if ($ends->count() !== 2) {
                continue;
            }
            [$a, $b] = [$ends[0], $ends[1]];
            $this->joints[$a->map_node_id][$a->end_key] = $b->end_key;
            $this->joints[$a->map_node_id][$b->end_key] = $a->end_key;
            foreach ([$a, $b] as $end) {
                if (str_starts_with($end->end_key, 'svc:')) {
                    $this->services[(int) substr($end->end_key, 4)] = $end->map_node_id;
                }
            }
        }
        foreach (FiberCable::withoutGlobalScopes()->whereNull('deleted_at')->get(['id', 'from_node_id', 'to_node_id']) as $c) {
            $this->cables[$c->id] = ['from' => $c->from_node_id, 'to' => $c->to_node_id];
        }
        // শুধু জোড়া লাগানো কোর; ফাঁকা কোর রাস্তায় আসে না
        $used = [];
        foreach ($this->joints as $keys) {
            foreach ($keys as $key => $other) {
                if (str_starts_with($key, 'core:')) {
                    $used[(int) substr($key, 5)] = true;
                }
            }
        }
        foreach (array_chunk(array_keys($used), 1000) as $ids) {
            foreach (DB::table('fiber_cores')->whereIn('id', $ids)->get(['id', 'fiber_cable_id', 'number']) as $c) {
                $this->cores[$c->id] = ['cable' => $c->fiber_cable_id, 'number' => $c->number];
            }
        }
        foreach (Splitter::all(['id', 'map_node_id', 'ratio', 'name']) as $s) {
            $this->splitters[$s->id] = ['node' => $s->map_node_id, 'ratio' => $s->ratio, 'name' => $s->name];
        }
    }

    /** @return array<int, int> */
    public function services(): array
    {
        return $this->services;
    }

    public function joined(int $node, string $key): ?string
    {
        return $this->joints[$node][$key] ?? null;
    }

    /**
     * কাস্টমার থেকে PON এর দিকে।
     *
     * @return array{steps: list<array>, pon: ?array{node: int, port: string}, end: string} end = pon / open (মাঝে জোড়া নেই) / loop / none (ম্যাপে জোড়াই নেই)
     */
    public function up(int $service): array
    {
        if (! isset($this->services[$service])) {
            return ['steps' => [], 'pon' => null, 'end' => 'none'];
        }
        $node = $this->services[$service];
        $steps = [['type' => 'node', 'id' => $node]];
        $key = $this->joined($node, "svc:{$service}");
        $seen = [];
        while ($key !== null) {
            if (isset($seen["{$node}|{$key}"])) {
                return ['steps' => $steps, 'pon' => null, 'end' => 'loop'];
            }
            $seen["{$node}|{$key}"] = true;
            [$type, $id, $port] = array_pad(explode(':', $key, 3), 3, null);
            if ($type === 'pon') {
                $port = substr($key, 4);
                $steps[] = ['type' => 'pon', 'id' => $node, 'port' => $port];

                return ['steps' => $steps, 'pon' => ['node' => $node, 'port' => $port], 'end' => 'pon'];
            }
            if ($type === 'sout') {
                $steps[] = ['type' => 'splitter', 'id' => (int) $id, 'port' => (int) $port];
                $key = $this->joined($node, "sin:{$id}");
            } elseif ($type === 'core' && ($core = $this->cores[(int) $id] ?? null) && ($cable = $this->cables[$core['cable']] ?? null)) {
                $steps[] = ['type' => 'core', 'id' => (int) $id, 'cable' => $core['cable'], 'number' => $core['number']];
                $node = $cable['from'] === $node ? $cable['to'] : $cable['from'];
                $steps[] = ['type' => 'node', 'id' => $node];
                $key = $this->joined($node, $key);
            } else { // স্প্লিটারের ঢোকার মুখে বা আরেক কাস্টমারে গিয়ে ঠেকেছে: উল্টো জোড়া
                return ['steps' => $steps, 'pon' => null, 'end' => 'loop'];
            }
        }

        return ['steps' => $steps, 'pon' => null, 'end' => 'open'];
    }

    /**
     * কোন জিনিসের উপর দিয়ে কার কার লাইন যায়।
     *
     * @param  string  $type  node / core / cable / splitter / pon
     * @return list<int> service_id
     */
    public function through(string $type, int $id, ?string $port = null): array
    {
        $found = [];
        foreach (array_keys($this->services) as $service) {
            foreach ($this->up($service)['steps'] as $step) {
                $hit = $type === 'cable' ? $step['type'] === 'core' && $step['cable'] === $id : $step['type'] === $type && $step['id'] === $id && ($port === null || (string) ($step['port'] ?? '') === $port);
                if ($hit) {
                    $found[] = $service;
                    break;
                }
            }
        }

        return $found;
    }

    /** সব জায়গা ও ক্যাবলের উপর দিয়ে যাওয়া কানেকশন, একবারে (ম্যাপের রঙের জন্য) */
    public function loads(): array
    {
        $nodes = $cables = [];
        foreach (array_keys($this->services) as $service) {
            foreach ($this->up($service)['steps'] as $step) {
                if ($step['type'] === 'node') {
                    $nodes[$step['id']][$service] = true;
                } elseif ($step['type'] === 'core') {
                    $cables[$step['cable']][$service] = true;
                }
            }
        }

        return ['nodes' => array_map('array_keys', $nodes), 'cables' => array_map('array_keys', $cables)];
    }
}
