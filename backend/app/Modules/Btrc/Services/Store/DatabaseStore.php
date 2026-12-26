<?php

namespace App\Modules\Btrc\Services\Store;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** MySQL এ লগ: ছোট নেটওয়ার্ক ও টেস্টের জন্য। বড় হলে ClickHouse। */
class DatabaseStore implements LogStore
{
    private const TABLES = ['nat' => ['nat_logs', 'started_at'], 'syslog' => ['syslogs', 'logged_at']];

    public function ping(): void
    {
        DB::select('SELECT 1');
    }

    public function insertNat(array $rows): void
    {
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('nat_logs')->insert($chunk);
        }
    }

    public function insertSyslog(array $rows): void
    {
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('syslogs')->insert($chunk);
        }
    }

    public function nat(array $where, Carbon $from, Carbon $to, int $limit): array
    {
        return DB::table('nat_logs')->where($where)
            // লম্বা সংযোগের খবর রাউটার মাঝে মাঝেই পাঠায়, তাই এক দিন আগের শুরু দেখলেই চলে
            ->whereBetween('started_at', [$from->copy()->subDay(), $to])
            ->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))
            ->orderByDesc('started_at')->limit($limit)->get()->map(fn ($r) => (array) $r)->all();
    }

    public function syslog(array $where, Carbon $from, Carbon $to, int $limit): array
    {
        return DB::table('syslogs')->whereBetween('logged_at', [$from, $to])
            ->when($where['log_source_id'] ?? null, fn ($q, $id) => $q->where('log_source_id', $id))
            ->when(isset($where['severity']), fn ($q) => $q->where('severity', '<=', $where['severity']))
            ->when($where['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('message', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('topics', 'like', '%'.addcslashes($s, '%_\\').'%')))
            ->orderByDesc('logged_at')->orderByDesc('id')->limit($limit)->get()->map(fn ($r) => (array) $r)->all();
    }

    public function day(string $type, Carbon $date): iterable
    {
        return $this->ofDay($type, $date)->orderBy('id')->lazyById(5000)->map(fn ($r) => (array) $r);
    }

    public function deleteDay(string $type, Carbon $date): void
    {
        while ($this->ofDay($type, $date)->limit(20000)->delete()) {
            // একবারে সব মুছলে টেবিল অনেকক্ষণ আটকে থাকত
        }
    }

    public function oldest(string $type): ?Carbon
    {
        [$table, $time] = self::TABLES[$type];
        $value = DB::table($table)->min($time);

        return $value ? Carbon::parse($value)->startOfDay() : null;
    }

    public function size(string $type): array
    {
        [$table] = self::TABLES[$type];
        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            return ['rows' => DB::table($table)->count(), 'bytes' => null];
        }
        $row = DB::selectOne('SELECT table_rows AS n, data_length + index_length AS bytes FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);

        return ['rows' => (int) ($row->n ?? 0), 'bytes' => (int) ($row->bytes ?? 0)];
    }

    private function ofDay(string $type, Carbon $date): Builder
    {
        [$table, $time] = self::TABLES[$type];

        return DB::table($table)->where($time, '>=', $date->copy()->startOfDay())->where($time, '<', $date->copy()->addDay()->startOfDay());
    }
}
