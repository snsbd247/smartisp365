<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Models\NatPlan;
use App\Modules\Btrc\Services\Store\LogStore;
use App\Modules\Btrc\Support\Ip;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\IpAssignment;
use App\Modules\Network\Models\NetworkSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Public IP + পোর্ট + সময় → কোন কাস্টমার (architecture.md §৭ ঘ) */
class LookupService
{
    public const LIMIT = 200;

    private const PROTO = [1 => 'ICMP', 6 => 'TCP', 17 => 'UDP'];

    public function __construct(private LogStore $store, private ArchiveService $archives) {}

    /**
     * @param  array{ip: string, port?: ?int, time: string, window?: int, proto?: ?int, dst_ip?: ?string}  $q
     * @return array{method: string, nat: list<array>, matches: list<array>, notes: list<string>}
     */
    public function byIp(array $q, bool $withNid): array
    {
        $at = Carbon::parse($q['time']);
        $window = (int) ($q['window'] ?? 60);
        [$from, $to] = [$at->copy()->subSeconds($window), $at->copy()->addSeconds($window)];
        $port = isset($q['port']) ? (int) $q['port'] : null;
        $notes = $nat = [];
        $private = collect();
        $method = 'direct';

        if (! Ip::isPrivate($q['ip'])) {
            foreach (NatPlan::activeAt($at)->get() as $plan) {
                if (Ip::toInt($q['ip']) < Ip::toInt($plan->public_from) || Ip::toInt($q['ip']) > Ip::toInt($plan->public_to)) {
                    continue;
                }
                if ($port === null) {
                    $notes[] = 'port_needed';
                } elseif ($block = $plan->locate($q['ip'], $port)) {
                    $method = 'nat_plan';
                    $nat[] = ['src_ip' => $block['private'], 'nat_ip' => $q['ip'], 'port_from' => $block['from'], 'port_to' => $block['to'], 'source' => $plan->name, 'proto' => null, 'started_at' => $plan->active_from->toDateTimeString(), 'ended_at' => $plan->active_to?->toDateTimeString()];
                    $private->push($block['private']);
                }
            }
            if ($private->isEmpty()) {
                $where = ['nat_ip' => Ip::toInt($q['ip'])] + ($port !== null ? ['nat_port' => $port] : []) + (! empty($q['proto']) ? ['proto' => (int) $q['proto']] : [])
                    + (! empty($q['dst_ip']) ? ['dst_ip' => Ip::toInt($q['dst_ip'])] : []);
                $rows = $this->onlyLastOpen($this->findNat($where, $from, $to, self::LIMIT));
                if ($rows) {
                    $method = 'nat_log';
                    $nat = $this->natRows($rows);
                    $private = collect($nat)->pluck('src_ip')->unique();
                    if ($port === null) {
                        $notes[] = 'port_needed';
                    }
                }
            }
        }
        $ips = $private->isEmpty() ? collect([$q['ip']]) : $private;
        $matches = $this->who($ips, $from, $to, $withNid);
        if ($private->isNotEmpty() && ! $matches) {
            $notes[] = 'private_only'; // NAT এ পাওয়া গেছে, কিন্তু সেই সময় কে ছিল জানা নেই
        }
        if (count(array_unique(array_column($matches, 'owner'))) > 1) {
            $notes[] = 'many';
        }

        return ['method' => $matches || $nat ? $method : 'none', 'nat' => $nat, 'matches' => $matches, 'notes' => array_values(array_unique($notes))];
    }

    /** এক কাস্টমারের সেশন, IP ও (চাইলে) NAT */
    public function byCustomer(Customer $customer, Carbon $from, Carbon $to, bool $withNat, bool $withNid): array
    {
        $ids = CustomerService::withoutGlobalScopes()->where('customer_id', $customer->id)->pluck('id');
        $sessions = $this->sessions(fn ($q) => $q->whereIn('customer_service_id', $ids), $from, $to, 1000);
        $assigned = $this->assignments(fn ($q) => $q->whereIn('customer_service_id', $ids), $from, $to, 1000);
        $nat = [];
        if ($withNat) {
            foreach ($sessions->concat($assigned)->sortByDesc('started_at') as $row) {
                if (count($nat) >= 2000) {
                    break;
                }
                if ($row['ip'] && Ip::isPrivate($row['ip'])) {
                    $start = Carbon::parse($row['started_at'])->max($from);
                    $end = ($row['ended_at'] ? Carbon::parse($row['ended_at']) : now())->min($to);
                    if ($start->lt($end)) {
                        array_push($nat, ...array_filter($this->findNat(['src_ip' => Ip::toInt($row['ip'])], $start, $end, 2000 - count($nat)),
                            fn ($r) => $r['started_at'] >= $start->toDateTimeString())); // আগের জন একই IP তে থাকতে পারে
                    }
                }
            }
        }

        return ['method' => 'customer', 'customer' => $this->person($customer, $withNid), 'sessions' => $sessions->concat($assigned)->sortByDesc('started_at')->values()->all(),
            'nat' => $this->natRows($nat), 'matches' => [], 'notes' => count($nat) >= 2000 || $sessions->count() >= 1000 ? ['limited'] : []];
    }

    /** ডাটাবেসে না থাকলে (পুরোনো দিন) আর্কাইভ ফাইল থেকে */
    private function findNat(array $where, Carbon $from, Carbon $to, int $limit): array
    {
        $rows = $this->store->nat($where, $from, $to, $limit);
        $oldest = $this->store->oldest('nat');
        if ($oldest === null || $from->lt($oldest)) {
            $rows = [...$rows, ...$this->archives->findNat($where, $from, $to, $limit - count($rows))];
        }

        return $rows;
    }

    /** শেষের সময় জানা না থাকলে (firewall এর লগ) প্রতি প্রোটোকলে সবচেয়ে কাছের একটাই ধরা হয় */
    private function onlyLastOpen(array $rows): array
    {
        $seen = [];

        return array_values(array_filter($rows, function ($r) use (&$seen) {
            if ($r['ended_at'] !== null) {
                return true;
            }
            $key = "{$r['nat_port']}|{$r['proto']}|{$r['dst_ip']}|{$r['dst_port']}";

            return ! isset($seen[$key]) && $seen[$key] = true;
        }));
    }

    private function natRows(array $rows): array
    {
        static $names;
        $names ??= LogSource::pluck('name', 'id');

        return array_map(fn ($r) => ['started_at' => $r['started_at'], 'ended_at' => $r['ended_at'], 'proto' => self::PROTO[$r['proto']] ?? (string) $r['proto'],
            'src_ip' => long2ip($r['src_ip']), 'src_port' => (int) $r['src_port'], 'nat_ip' => long2ip($r['nat_ip']), 'nat_port' => (int) $r['nat_port'],
            'dst_ip' => long2ip($r['dst_ip']), 'dst_port' => (int) $r['dst_port'], 'source' => $names[$r['log_source_id']] ?? null], $rows);
    }

    private function who(Collection $ips, Carbon $from, Carbon $to, bool $withNid): array
    {
        $ips = $ips->take(50)->all();
        $rows = $this->sessions(fn ($q) => $q->whereIn('ip', $ips), $from, $to, 100);
        $known = $rows->pluck('service_id')->filter()->all();
        // রাউটার থেকে সেশন না পেলে (যেমন ফিক্সড IP) সফটওয়্যারে দেওয়া IP
        $rows = $rows->concat($this->assignments(fn ($q) => $q->whereIn('ip_address', $ips), $from, $to, 100)->reject(fn ($r) => in_array($r['service_id'], $known, true)));

        $services = CustomerService::withoutGlobalScopes()->whereIn('id', $rows->pluck('service_id')->filter())->pluck('customer_id', 'id');
        $customers = Customer::withoutGlobalScopes()->with(['zone:id,name', 'area:id,name'])->whereIn('id', $services->unique())->get()->keyBy('id');

        return $rows->map(function ($r) use ($services, $customers, $withNid) {
            $customer = $customers[$services[$r['service_id']] ?? 0] ?? null;

            return $r + ['customer' => $customer ? $this->person($customer, $withNid) : null, 'owner' => $customer ? "c{$customer->id}" : "x{$r['username']}"];
        })->values()->all();
    }

    private function sessions(callable $where, Carbon $from, Carbon $to, int $limit): Collection
    {
        return NetworkSession::with(['router:id,name', 'voucher:id,code'])->where($where)->where('started_at', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))->orderByDesc('started_at')->limit($limit)->get()
            ->map(fn (NetworkSession $s) => ['kind' => 'session', 'type' => $s->type, 'service_id' => $s->customer_service_id, 'username' => $s->name, 'voucher' => $s->voucher?->code, 'ip' => $s->ip, 'mac' => $s->mac,
                'router' => $s->router?->name, 'started_at' => $s->started_at->toDateTimeString(), 'ended_at' => $s->ended_at?->toDateTimeString()])->toBase();
    }

    private function assignments(callable $where, Carbon $from, Carbon $to, int $limit): Collection
    {
        $rows = IpAssignment::where($where)->where('assigned_from', '<=', $to)->where(fn ($q) => $q->whereNull('assigned_to')->orWhere('assigned_to', '>=', $from))->orderByDesc('assigned_from')->limit($limit)->get();
        $services = CustomerService::withoutGlobalScopes()->whereIn('id', $rows->pluck('customer_service_id'))->pluck('username', 'id');

        return $rows->map(fn (IpAssignment $a) => ['kind' => 'assigned', 'type' => $a->source, 'service_id' => $a->customer_service_id, 'username' => $services[$a->customer_service_id] ?? null, 'voucher' => null, 'ip' => $a->ip_address,
            'mac' => $a->mac_address, 'router' => null, 'started_at' => $a->assigned_from->toDateTimeString(), 'ended_at' => $a->assigned_to?->toDateTimeString()])->toBase();
    }

    private function person(Customer $c, bool $withNid): array
    {
        return $c->only(['id', 'code', 'name', 'father_name', 'mobile', 'address', 'status']) + ['zone' => $c->zone?->name, 'area' => $c->area?->name,
            'nid' => $withNid ? $c->nid_number : null, 'connection_date' => $c->connection_date?->toDateString()];
    }
}
