<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Models\LogArchive;
use App\Modules\Btrc\Services\Store\LogStore;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Network\Models\NetworkSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * প্রতিদিনের লগ → gzip করা CSV → SHA-256, প্রতিটা আগেরটার hash এর সাথে বাঁধা।
 * পরে কোনো ফাইল বা হিসাবের একটা অক্ষর বদলালেও verify() তে ধরা পড়ে।
 */
class ArchiveService
{
    public const START = '0000000000000000000000000000000000000000000000000000000000000000';

    private const COLUMNS = [
        'session' => ['started_at', 'ended_at', 'router', 'type', 'username', 'customer_code', 'ip', 'mac', 'bytes_up', 'bytes_down'],
        'nat' => ['started_at', 'ended_at', 'log_source_id', 'proto', 'src_ip', 'src_port', 'nat_ip', 'nat_port', 'dst_ip', 'dst_port'],
        'syslog' => ['logged_at', 'log_source_id', 'severity', 'topics', 'message'],
    ];

    public function __construct(private LogStore $store) {}

    /** বাকি থাকা সব দিন (গতকাল পর্যন্ত) */
    public function run(): int
    {
        $start = BtrcSettings::get('started_on');
        if (! $start) {
            return 0;
        }
        $last = LogArchive::max('date');
        $made = 0;
        for ($day = Carbon::parse($last ?? $start)->startOfDay(); $day->lt(today()); $day->addDay()) {
            foreach (LogArchive::TYPES as $type) {
                if (! LogArchive::whereDate('date', $day)->where('type', $type)->exists()) {
                    $this->make($type, $day->copy());
                    $made++;
                }
            }
        }

        return $made;
    }

    private function make(string $type, Carbon $day): LogArchive
    {
        $root = BtrcSettings::archivePath();
        $dir = $day->format('Y-m');
        if (! is_dir("{$root}/{$dir}") && ! @mkdir("{$root}/{$dir}", 0750, true) && ! is_dir("{$root}/{$dir}")) {
            throw new RuntimeException("আর্কাইভের ফোল্ডার বানানো যায়নি: {$root}/{$dir}");
        }
        $file = "{$dir}/{$day->toDateString()}_{$type}.csv.gz";
        $part = "{$root}/{$file}.part";
        $out = gzopen($part, 'wb6');
        if (! $out) {
            throw new RuntimeException("আর্কাইভ লেখা যায়নি: {$root}/{$file}");
        }
        gzwrite($out, self::csv(self::COLUMNS[$type]));
        $count = 0;
        foreach ($type === 'session' ? $this->sessions($day) : $this->store->day($type, $day) as $row) {
            if ($type === 'nat') {
                foreach (['src_ip', 'nat_ip', 'dst_ip'] as $ip) {
                    $row[$ip] = long2ip((int) $row[$ip]);
                }
            }
            if (gzwrite($out, self::csv(array_map(fn ($c) => $row[$c] ?? '', self::COLUMNS[$type]))) === false) {
                throw new RuntimeException('আর্কাইভ লেখা যায়নি (ডিস্ক পূর্ণ?)');
            }
            $count++;
        }
        gzclose($out);
        // আগের ভাঙা চেষ্টার ফাইল read-only থাকতে পারে
        if (is_file("{$root}/{$file}")) {
            @chmod("{$root}/{$file}", 0640);
            unlink("{$root}/{$file}");
        }
        rename($part, "{$root}/{$file}");
        @chmod("{$root}/{$file}", 0440);

        return DB::transaction(function () use ($type, $day, $file, $root, $count) {
            $archive = new LogArchive(['date' => $day->toDateString(), 'type' => $type, 'file' => $file, 'size_bytes' => filesize("{$root}/{$file}"), 'row_count' => $count,
                'sha256' => hash_file('sha256', "{$root}/{$file}"), 'prev_hash' => LogArchive::orderByDesc('id')->lockForUpdate()->value('chain_hash') ?? self::START, 'verified_at' => now()]);
            $archive->chain_hash = $archive->chain();
            $archive->save();

            return $archive;
        });
    }

    /** ওই দিনে যারা অনলাইন ছিল */
    private function sessions(Carbon $day): iterable
    {
        $query = NetworkSession::query()->leftJoin('routers', 'routers.id', '=', 'network_sessions.router_id')
            ->leftJoin('customer_services', 'customer_services.id', '=', 'network_sessions.customer_service_id')->leftJoin('customers', 'customers.id', '=', 'customer_services.customer_id')
            ->where('network_sessions.started_at', '<', $day->copy()->addDay())->where(fn ($q) => $q->whereNull('network_sessions.ended_at')->orWhere('network_sessions.ended_at', '>=', $day))
            ->select('network_sessions.*', 'routers.name as router', 'customers.code as customer_code');
        foreach ($query->toBase()->lazyById(2000, 'network_sessions.id', 'id') as $s) {
            yield ['username' => $s->name] + (array) $s;
        }
    }

    /** বাইরের হার্ডডিস্ক বা NAS এ কপি; কপি করার পর hash মেলানো */
    public function copyPending(): array
    {
        $target = BtrcSettings::get('copy_path');
        $result = ['copied' => 0, 'error' => null];
        if (! $target) {
            return $result;
        }
        $target = rtrim($target, '/\\');
        if (! is_dir($target)) {
            return ['error' => "কপির জায়গা পাওয়া যাচ্ছে না: {$target}"] + $result;
        }
        foreach (LogArchive::whereNull('copied_at')->whereNull('deleted_at')->orderBy('id')->get() as $archive) {
            $to = "{$target}/{$archive->file}";
            if (! is_dir(dirname($to))) {
                @mkdir(dirname($to), 0750, true);
            }
            if (! @copy($archive->path(), $to) || hash_file('sha256', $to) !== $archive->sha256) {
                return ['error' => "কপি হয়নি বা মেলেনি: {$to}"] + $result;
            }
            $archive->update(['copied_at' => now()]);
            $result['copied']++;
        }

        return $result;
    }

    /**
     * শুরু থেকে শেষ পর্যন্ত চেইন মেলানো; ফাইলও আবার পড়া হয়।
     *
     * @return array{checked: int, problems: list<string>}
     */
    public function verify(bool $files = true): array
    {
        $previous = self::START;
        $problems = [];
        $checked = 0;
        foreach (LogArchive::orderBy('id')->lazy(200) as $archive) {
            $problem = match (true) {
                $archive->prev_hash !== $previous || $archive->chain() !== $archive->chain_hash => 'হিসাবের চেইন মেলে না',
                $archive->deleted_at !== null || ! $files => null,
                ! is_file($archive->path()) => 'ফাইল নেই',
                hash_file('sha256', $archive->path()) !== $archive->sha256 => 'ফাইল বদলে গেছে',
                default => null,
            };
            if ($files && ($archive->problem !== $problem || ! $problem)) {
                $archive->update(['problem' => $problem] + ($problem ? [] : ['verified_at' => now()]));
            }
            if ($problem) {
                $problems[] = "{$archive->date->format('d-m-Y')} {$archive->type}: {$problem}";
            }
            $previous = $archive->chain_hash;
            $checked++;
        }

        return ['checked' => $checked, 'problems' => $problems];
    }

    /** মেয়াদ শেষ: আর্কাইভ হয়ে থাকলে তবেই ডাটাবেস থেকে মোছে; ফাইল আরও পরে */
    public function prune(): array
    {
        $deleted = ['days' => 0, 'files' => 0];
        $hot = today()->subDays((int) BtrcSettings::get('hot_days'));
        foreach (['nat', 'syslog'] as $type) {
            while (($day = $this->store->oldest($type)) && $day->lt($hot)) {
                if (! LogArchive::whereDate('date', $day)->where('type', $type)->exists()) {
                    if (BtrcSettings::get('started_on') && $day->gte(Carbon::parse(BtrcSettings::get('started_on')))) {
                        break; // আর্কাইভ হয়নি, তাই রাখা
                    }
                }
                $this->store->deleteDay($type, $day);
                $deleted['days']++;
            }
        }
        foreach (LogArchive::whereNull('deleted_at')->whereDate('date', '<', today()->subDays((int) BtrcSettings::get('archive_days')))->get() as $archive) {
            @chmod($archive->path(), 0640);
            if (! is_file($archive->path()) || @unlink($archive->path())) {
                $archive->update(['deleted_at' => now()]);
                $deleted['files']++;
            }
        }

        return $deleted;
    }

    /** ডাটাবেস থেকে মুছে যাওয়া দিনের NAT: ফাইলের ভেতরে খোঁজা */
    public function findNat(array $where, Carbon $from, Carbon $to, int $limit): array
    {
        $found = [];
        $archives = LogArchive::where('type', 'nat')->whereNull('deleted_at')->whereDate('date', '>=', $from->copy()->subDay())->whereDate('date', '<=', $to)->orderByDesc('date')->get();
        $keys = array_flip(self::COLUMNS['nat']);
        // আগে শুধু লেখা মিলিয়ে বাদ দেওয়া, তাতে বড় ফাইলেও দ্রুত হয়
        $needle = isset($where['nat_ip']) ? ','.long2ip($where['nat_ip']).','.(isset($where['nat_port']) ? $where['nat_port'].',' : '') : (isset($where['src_ip']) ? ','.long2ip($where['src_ip']).',' : ',');
        foreach ($archives as $archive) {
            if ($limit <= count($found) || ! is_file($archive->path())) {
                continue;
            }
            $in = gzopen($archive->path(), 'rb');
            gzgets($in);
            while (($line = gzgets($in)) !== false && count($found) < $limit) {
                if (! str_contains($line, $needle)) {
                    continue;
                }
                $row = str_getcsv(rtrim($line), ',', '"', '');
                if ($row[$keys['started_at']] > $to->toDateTimeString() || ($row[$keys['ended_at']] !== '' && $row[$keys['ended_at']] < $from->toDateTimeString())) {
                    continue;
                }
                $r = array_map(fn ($i) => $row[$i], $keys);
                foreach (['src_ip', 'nat_ip', 'dst_ip'] as $ip) {
                    $r[$ip] = ip2long($r[$ip]);
                }
                $r['ended_at'] = $r['ended_at'] ?: null;
                foreach ($where as $column => $value) {
                    if ((int) $r[$column] !== (int) $value) {
                        continue 2;
                    }
                }
                $found[] = $r;
            }
            gzclose($in);
        }

        return $found;
    }

    private static function csv(array $row): string
    {
        static $memory;
        $memory ??= fopen('php://memory', 'w+');
        ftruncate($memory, 0);
        rewind($memory);
        fputcsv($memory, $row, ',', '"', '');
        rewind($memory);

        return stream_get_contents($memory);
    }
}
