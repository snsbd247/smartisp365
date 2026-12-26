<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Services\Store\LogStore;
use App\Modules\Btrc\Support\BtrcSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * syslog ও NetFlow/IPFIX শোনা (UDP), জমিয়ে একসাথে লেখা। `logs:listen` এটা চালায় ও সব সময় চলতে থাকে।
 * শুধু তালিকার (log_sources) ঠিকানা থেকে আসা লগ নেয়; অন্যগুলোর শুধু ঠিকানা মনে রাখে।
 */
class Collector
{
    public const HEARTBEAT = 'btrc.collector.heartbeat';

    public const RESTART = 'btrc.collector.restart';

    public const UNKNOWN = 'btrc.collector.unknown';

    private const FLUSH_ROWS = 2000;

    private const FLUSH_SECONDS = 2;

    /** ডাটাবেস বন্ধ থাকলে এত সারি পর্যন্ত মেমোরিতে ধরে রাখা */
    private const MAX_BUFFER = 200000;

    private array $nat = [];

    private array $syslog = [];

    /** @var array<string, array{id: int, router_id: ?int}> */
    private array $sources = [];

    /** @var array<int, array{nat: int, syslog: int}> */
    private array $seen = [];

    private array $unknown = [];

    public int $dropped = 0;

    public function __construct(private LogStore $store, private FlowParser $flows, private SessionCorrelator $sessions) {}

    /** @return bool false = পোর্ট ব্যস্ত, মানে আরেকটা আগেই চলছে */
    public function listen(string $host, int $syslogPort, int $flowPort, ?int $seconds = null): bool
    {
        $sockets = [];
        foreach (['syslog' => $syslogPort, 'flow' => $flowPort] as $kind => $port) {
            $socket = @stream_socket_server("udp://{$host}:{$port}", $code, $error, STREAM_SERVER_BIND);
            if (! $socket) {
                foreach ($sockets as $open) {
                    fclose($open);
                }

                return false;
            }
            stream_set_blocking($socket, false);
            $sockets[$kind] = $socket;
        }

        $started = time();
        $this->reload();
        $nextTick = 0;
        $lastFlush = microtime(true);
        while ($seconds === null || time() - $started < $seconds) {
            $ready = array_values($sockets);
            $write = $except = null;
            if (@stream_select($ready, $write, $except, 1)) {
                foreach ($ready as $socket) {
                    $kind = $socket === $sockets['flow'] ? 'flow' : 'syslog';
                    for ($i = 0; $i < 500 && ($packet = @stream_socket_recvfrom($socket, 65535, 0, $peer)) !== false && $packet !== ''; $i++) {
                        $this->receive($kind, $packet, substr($peer, 0, strrpos($peer, ':')));
                    }
                }
            }
            if (count($this->nat) + count($this->syslog) >= self::FLUSH_ROWS || microtime(true) - $lastFlush >= self::FLUSH_SECONDS) {
                $this->flush();
                $lastFlush = microtime(true);
            }
            if (time() >= $nextTick) {
                $nextTick = time() + 10;
                if (! $this->tick($started)) {
                    break;
                }
            }
        }
        $this->flush();
        $this->saveCounts();
        array_map(fclose(...), $sockets);

        return true;
    }

    public function receive(string $kind, string $packet, string $from, ?Carbon $at = null): void
    {
        $at ??= now();
        $source = $this->sources[$from] ?? null;
        if (! $source) {
            $this->unknown[$from] = ['kind' => $kind, 'at' => $at->toDateTimeString(), 'count' => ($this->unknown[$from]['count'] ?? 0) + 1];

            return;
        }
        $id = $source['id'];
        $this->seen[$id] ??= ['nat' => 0, 'syslog' => 0];
        if ($kind === 'flow') {
            foreach ($this->flows->parse($packet, $from, $at->timestamp) as $f) {
                $this->addNat($id, $f, $f['started'], $f['ended']);
            }

            return;
        }

        $line = SyslogParser::parse($packet);
        if ($line['message'] === '') {
            return;
        }
        if ($nat = SyslogParser::nat($line['message'])) { // firewall এ log=yes দিলে; শুধু শুরুর সময় জানা যায়
            $this->addNat($id, $nat, $at->timestamp, null);

            return;
        }
        $this->syslog[] = ['logged_at' => $at->toDateTimeString(), 'log_source_id' => $id] + $line;
        $this->seen[$id]['syslog']++;
        if ($source['router_id'] && $event = SyslogParser::event($line['message'])) {
            try {
                $this->sessions->apply($source['router_id'], $event, $at);
            } catch (Throwable $e) {
                Log::warning('syslog থেকে সেশন লেখা যায়নি: '.$e->getMessage());
            }
        }
    }

    private function addNat(int $source, array $f, int $started, ?int $ended): void
    {
        $time = fn (int $t) => Carbon::createFromTimestamp($t, config('app.timezone'))->toDateTimeString();
        $this->nat[] = ['started_at' => $time($started), 'ended_at' => $ended === null ? null : $time($ended), 'log_source_id' => $source, 'proto' => $f['proto'],
            'src_ip' => $f['src_ip'], 'src_port' => $f['src_port'], 'nat_ip' => $f['nat_ip'], 'nat_port' => $f['nat_port'], 'dst_ip' => $f['dst_ip'], 'dst_port' => $f['dst_port']];
        $this->seen[$source]['nat']++;
    }

    public function flush(): void
    {
        foreach (['nat' => 'insertNat', 'syslog' => 'insertSyslog'] as $buffer => $method) {
            if (! $this->$buffer) {
                continue;
            }
            try {
                $this->store->$method($this->$buffer);
                $this->$buffer = [];
            } catch (Throwable $e) {
                Log::error("লগ লেখা যায়নি ({$buffer}): ".mb_substr($e->getMessage(), 0, 300));
                rescue(fn () => DB::reconnect(), report: false);
                if (($extra = count($this->$buffer) - self::MAX_BUFFER) > 0) {
                    $this->dropped += $extra;
                    $this->$buffer = array_slice($this->$buffer, $extra);
                }
            }
        }
    }

    public function reload(): void
    {
        $this->sources = LogSource::where('is_active', true)->get(['id', 'ip', 'router_id'])
            ->mapWithKeys(fn ($s) => [$s->ip => ['id' => $s->id, 'router_id' => $s->router_id]])->all();
    }

    /** প্রতি ১০ সেকেন্ডে: চলছে তার চিহ্ন, কত এলো, তালিকা নতুন করে পড়া। false = থামতে হবে */
    private function tick(int $started): bool
    {
        try {
            Cache::put(self::HEARTBEAT, ['at' => time(), 'dropped' => $this->dropped, 'waiting' => count($this->nat) + count($this->syslog)], 3600);
            $this->saveCounts();
            $this->reload();

            return BtrcSettings::get('collector') && (int) Cache::get(self::RESTART, 0) < $started;
        } catch (Throwable) {
            return true; // ডাটাবেস সাময়িক বন্ধ; শোনা থামবে না
        }
    }

    public function saveCounts(): void
    {
        foreach ($this->seen as $id => $n) {
            $fields = [];
            foreach (['nat', 'syslog'] as $kind) {
                if ($n[$kind]) {
                    $fields += ["{$kind}_at" => now(), "{$kind}_count" => DB::raw("{$kind}_count + {$n[$kind]}")];
                }
            }
            if ($fields) {
                DB::table('log_sources')->where('id', $id)->update($fields);
            }
        }
        $this->seen = [];
        if ($this->unknown) {
            $all = Cache::get(self::UNKNOWN, []);
            foreach ($this->unknown as $ip => $row) {
                $all[$ip] = ['count' => ($all[$ip]['count'] ?? 0) + $row['count']] + $row;
            }
            uasort($all, fn ($a, $b) => $b['at'] <=> $a['at']);
            Cache::put(self::UNKNOWN, array_slice($all, 0, 20, true), now()->addDays(2));
            $this->unknown = [];
        }
    }

    public static function running(): bool
    {
        return (Cache::get(self::HEARTBEAT)['at'] ?? 0) > time() - 60;
    }
}
