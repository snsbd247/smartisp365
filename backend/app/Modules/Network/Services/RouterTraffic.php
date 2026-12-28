<?php

namespace App\Modules\Network\Services;

use App\Modules\Network\Models\Router;
use App\Modules\Network\Models\RouterInterface;
use App\Modules\Network\Models\RouterTrafficSample;
use App\Modules\Network\Services\RouterOs\RouterClient;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Support\NetworkSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * রাউটারের ইন্টারফেসের RX/TX গ্রাফ।
 * কাউন্টার (rx-byte/tx-byte) পড়ে আগেরটার সাথে বিয়োগ করে গতি, তারপর ধাপে ধাপে জুড়ে ইতিহাস।
 */
class RouterTraffic
{
    /** ৬৪-বিট কাউন্টার এত বড় হয় না; রিবুটে শূন্য হলে ওই ধাপ বাদ */
    private const MAX_BPS = 400_000_000_000;

    /** রাউটার থেকে ইন্টারফেসের তালিকা ও কাউন্টার পড়ে জমা করে */
    public function sample(Router $router, RouterClient $client): void
    {
        $rows = $client->run('/interface/print', ['.proplist' => 'name,type,comment,disabled,running,rx-byte,tx-byte']);
        $speeds = $this->speeds($client);
        $this->store($router, array_map(fn ($r) => [
            'name' => (string) ($r['name'] ?? ''),
            'type' => $r['type'] ?? null,
            'comment' => $r['comment'] ?? null,
            'enabled' => ($r['disabled'] ?? 'false') !== 'true',
            'running' => ($r['running'] ?? 'false') === 'true',
            'speed_mbps' => $speeds[$r['name'] ?? ''] ?? null,
            'rx_byte' => isset($r['rx-byte']) ? (int) $r['rx-byte'] : null,
            'tx_byte' => isset($r['tx-byte']) ? (int) $r['tx-byte'] : null,
        ], array_filter($rows, fn ($r) => ($r['name'] ?? '') !== '' && ! str_starts_with($r['name'], '<pppoe-'))));
    }

    /** ইথারনেটের লিংক স্পিড (10Mbps / 1Gbps); না পেলে খালি */
    private function speeds(RouterClient $client): array
    {
        $out = [];
        try {
            foreach ($client->run('/interface/ethernet/print', ['.proplist' => 'name,speed']) as $r) {
                $speed = $r['speed'] ?? '';
                if (preg_match('/^(\d+)\s*([MG])/i', $speed, $m)) {
                    $out[$r['name'] ?? ''] = (int) $m[1] * (mb_strtoupper($m[2]) === 'G' ? 1000 : 1);
                }
            }
        } catch (RouterException) {
            // ইথারনেট নেই এমন রাউটার (CHR) — স্পিড ছাড়াই চলবে
        }

        return $out;
    }

    /**
     * পড়া সারিগুলো টেবিলে বসায় ও গতি হিসাব করে।
     * রাউটার নিজে খবর পাঠালেও (pull) এটাই ডাকা হয়।
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function store(Router $router, array $rows): void
    {
        if (! $rows) {
            return;
        }
        $now = now();
        $known = RouterInterface::where('router_id', $router->id)->get()->keyBy('name');
        $samples = [];
        foreach ($rows as $row) {
            $old = $known->get($row['name']);
            $fill = $row + ['router_id' => $router->id, 'seen_at' => $now, 'in_bps' => null, 'out_bps' => null, 'counted_at' => null];
            if ($old && $old->running !== $row['running']) {
                $fill['changed_at'] = $now;
            }
            if ($row['rx_byte'] !== null) {
                $fill['counted_at'] = $now;
                $bps = $this->rate($old, $row, $now);
                $fill['in_bps'] = $bps['in'];
                $fill['out_bps'] = $bps['out'];
            }
            $id = $old?->id;
            if ($old) {
                $old->forceFill($fill)->save();
            } else {
                $id = RouterInterface::create($fill + ['watch' => $this->watched($row)])->id;
            }
            if (($old?->watch ?? $this->watched($row)) && $fill['in_bps'] !== null) {
                $samples[] = ['router_interface_id' => $id, 'step' => 60, 'at' => $now->copy()->startOfMinute(),
                    'in_avg' => $fill['in_bps'], 'out_avg' => $fill['out_bps'], 'in_max' => $fill['in_bps'],
                    'out_max' => $fill['out_bps'], 'in_min' => $fill['in_bps'], 'out_min' => $fill['out_bps']];
            }
        }
        if ($samples) {
            RouterTrafficSample::upsert($samples, ['router_interface_id', 'step', 'at'], ['in_avg', 'out_avg', 'in_max', 'out_max', 'in_min', 'out_min']);
        }
    }

    /** দুই পড়ার কাউন্টার থেকে bps; রিবুট/কাউন্টার শূন্য হলে null */
    private function rate(?RouterInterface $old, array $row, CarbonInterface $now): array
    {
        $none = ['in' => null, 'out' => null];
        if (! $old || $old->rx_byte === null || ! $old->counted_at) {
            return $none;
        }
        $seconds = $old->counted_at->diffInSeconds($now);
        if ($seconds < 5 || $seconds > 3600) { // খুব কাছাকাছি বা অনেক পুরোনো পড়া
            return $none;
        }
        if ($row['rx_byte'] < $old->rx_byte || $row['tx_byte'] < $old->tx_byte) {
            return $none; // কাউন্টার পিছিয়েছে: রিবুট বা ৩২-বিটে ঘুরে গেছে
        }
        $in = (int) round(($row['rx_byte'] - $old->rx_byte) * 8 / $seconds);
        $out = (int) round(($row['tx_byte'] - $old->tx_byte) * 8 / $seconds);

        return $in > self::MAX_BPS || $out > self::MAX_BPS ? $none : ['in' => $in, 'out' => $out];
    }

    /** নতুন ইন্টারফেসে গ্রাফ নিজে থেকে চালু: ইথারনেট, SFP, bridge ও VLAN */
    private function watched(array $row): bool
    {
        return in_array($row['type'], ['ether', 'bridge', 'vlan', 'wlan', 'bonding'], true);
    }

    /** ১ মিনিটের সারি জুড়ে ৫ মিনিট, ৫ মিনিটের জুড়ে ১ ঘণ্টা; তারপর পুরোনো মোছা */
    public function roll(): array
    {
        $done = ['300' => $this->fold(60, 300), '3600' => $this->fold(300, 3600)];
        foreach (RouterTrafficSample::KEEP as $step => $default) {
            $days = (int) NetworkSettings::get(match ($step) {
                60 => 'graph_minute_days', 300 => 'graph_five_days', default => 'graph_hour_days',
            });
            $done["prune{$step}"] = RouterTrafficSample::where('step', $step)
                ->where('at', '<', now()->subDays($days > 0 ? $days : $default))->delete();
        }

        return $done;
    }

    /** ছোট ধাপের সারি জুড়ে বড় ধাপ: গড়ের গড়, সর্বোচ্চের সর্বোচ্চ, সর্বনিম্নের সর্বনিম্ন */
    private function fold(int $from, int $to): int
    {
        $end = now()->getTimestamp() - $to; // চলতি ধাপ এখনো পূর্ণ হয়নি
        $written = 0;
        foreach (RouterInterface::where('watch', true)->pluck('id') as $id) {
            $last = RouterTrafficSample::where('router_interface_id', $id)->where('step', $to)->max('at');
            $after = $last ? Carbon::parse($last)->addSeconds($to) : null;
            $rows = RouterTrafficSample::where('router_interface_id', $id)->where('step', $from)
                ->when($after, fn ($q) => $q->where('at', '>=', $after))
                ->orderBy('at')->get(['at', 'in_avg', 'out_avg', 'in_max', 'out_max', 'in_min', 'out_min']);
            $buckets = [];
            foreach ($rows as $r) {
                $slot = intdiv($r->at->getTimestamp(), $to) * $to;
                if ($slot > $end) {
                    continue;
                }
                $b = $buckets[$slot] ?? ['n' => 0, 'in_sum' => 0, 'out_sum' => 0, 'in_max' => 0, 'out_max' => 0, 'in_min' => $r->in_min, 'out_min' => $r->out_min];
                $buckets[$slot] = ['n' => $b['n'] + 1, 'in_sum' => $b['in_sum'] + $r->in_avg, 'out_sum' => $b['out_sum'] + $r->out_avg,
                    'in_max' => max($b['in_max'], $r->in_max), 'out_max' => max($b['out_max'], $r->out_max),
                    'in_min' => min($b['in_min'], $r->in_min), 'out_min' => min($b['out_min'], $r->out_min)];
            }
            $make = [];
            foreach ($buckets as $slot => $b) {
                $make[] = ['router_interface_id' => $id, 'step' => $to, 'at' => Carbon::createFromTimestamp($slot, config('app.timezone'))->toDateTimeString(),
                    'in_avg' => (int) round($b['in_sum'] / $b['n']), 'out_avg' => (int) round($b['out_sum'] / $b['n']),
                    'in_max' => $b['in_max'], 'out_max' => $b['out_max'], 'in_min' => $b['in_min'], 'out_min' => $b['out_min']];
            }
            foreach (array_chunk($make, 500) as $chunk) {
                RouterTrafficSample::upsert($chunk, ['router_interface_id', 'step', 'at'], ['in_avg', 'out_avg', 'in_max', 'out_max', 'in_min', 'out_min']);
                $written += count($chunk);
            }
        }

        return $written;
    }

    /** গ্রাফের তথ্য: সময়ের দৈর্ঘ্য অনুযায়ী ধাপ বেছে নেয় */
    public function series(RouterInterface $if, CarbonInterface $from, CarbonInterface $to): array
    {
        $step = $this->step($from, $to);
        $rows = RouterTrafficSample::where('router_interface_id', $if->id)->where('step', $step)
            ->whereBetween('at', [$from, $to])->orderBy('at')
            ->get(['at', 'in_avg', 'out_avg', 'in_max', 'out_max', 'in_min', 'out_min']);
        $sum = $rows->isEmpty() ? null : [
            'in_avg' => (int) round($rows->avg('in_avg')), 'out_avg' => (int) round($rows->avg('out_avg')),
            'in_max' => (int) $rows->max('in_max'), 'out_max' => (int) $rows->max('out_max'),
            'in_min' => (int) $rows->min('in_min'), 'out_min' => (int) $rows->min('out_min'),
            // ওই সময়ে মোট কত বাইট উঠল-নামল (গড় bps × সময়)
            'in_bytes' => (int) round($rows->sum('in_avg') * $step / 8), 'out_bytes' => (int) round($rows->sum('out_avg') * $step / 8),
        ];

        return ['step' => $step, 'from' => $from->toIso8601String(), 'to' => $to->toIso8601String(),
            'points' => $rows->map(fn ($r) => ['at' => $r->at->toIso8601String(), 'in_avg' => (int) $r->in_avg, 'out_avg' => (int) $r->out_avg,
                'in_max' => (int) $r->in_max, 'out_max' => (int) $r->out_max, 'in_min' => (int) $r->in_min, 'out_min' => (int) $r->out_min])->all(),
            'summary' => $sum];
    }

    /** কত বড় সময়ে কোন ধাপ: ৬ ঘণ্টা পর্যন্ত ১ মিনিট, ৪ দিন পর্যন্ত ৫ মিনিট, তারপর ১ ঘণ্টা */
    public function step(CarbonInterface $from, CarbonInterface $to): int
    {
        $hours = $from->diffInMinutes($to) / 60;
        $kept = fn (string $key) => now()->subDays((int) NetworkSettings::get($key))->lte($from);

        return match (true) {
            $hours <= 6 && $kept('graph_minute_days') => 60,
            $hours <= 96 && $kept('graph_five_days') => 300,
            default => 3600,
        };
    }

    /** গ্রাফ রাখা ইন্টারফেসের সংখ্যা ও আনুমানিক সারি (সেটিংস পর্দায় দেখানোর জন্য) */
    public function usage(): array
    {
        return ['watched' => RouterInterface::where('watch', true)->count(),
            'rows' => (int) DB::table('router_traffic_samples')->count()];
    }
}
