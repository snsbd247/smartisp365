<?php

namespace App\Modules\Btrc\Services\Store;

use App\Modules\Btrc\Support\BtrcSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ClickHouse এ লগ (HTTP API)। টেবিল দিন ধরে ভাগ করা, তাই পুরোনো দিন মুছতে সময় লাগে না।
 * মানগুলো সব সময় {নাম:ধরন} প্যারামিটারে যায়, SQL এর ভেতরে বসে না।
 */
class ClickHouseStore implements LogStore
{
    private const TABLES = ['nat' => ['nat_log', 'started_at'], 'syslog' => ['syslog', 'logged_at']];

    public function ping(): void
    {
        $this->query('SELECT 1');
    }

    /** ডাটাবেস ও টেবিল বানানো; বারবার চালালেও সমস্যা নেই */
    public function install(): void
    {
        $this->query('CREATE DATABASE IF NOT EXISTS '.$this->database(), [], '', false);
        $this->query('CREATE TABLE IF NOT EXISTS nat_log (
            started_at DateTime, ended_at Nullable(DateTime), log_source_id UInt32, proto UInt8,
            src_ip UInt32, src_port UInt16, nat_ip UInt32, nat_port UInt16, dst_ip UInt32, dst_port UInt16,
            INDEX src src_ip TYPE bloom_filter GRANULARITY 4
        ) ENGINE = MergeTree PARTITION BY toYYYYMMDD(started_at) ORDER BY (nat_ip, nat_port, started_at)');
        $this->query('CREATE TABLE IF NOT EXISTS syslog (
            logged_at DateTime, log_source_id UInt32, severity UInt8, topics LowCardinality(Nullable(String)), message String
        ) ENGINE = MergeTree PARTITION BY toYYYYMMDD(logged_at) ORDER BY (log_source_id, logged_at)');
    }

    public function insertNat(array $rows): void
    {
        $this->insert('nat_log', $rows);
    }

    public function insertSyslog(array $rows): void
    {
        $this->insert('syslog', $rows);
    }

    public function nat(array $where, Carbon $from, Carbon $to, int $limit): array
    {
        $sql = 'SELECT * FROM nat_log WHERE started_at BETWEEN {since:DateTime} AND {to:DateTime} AND (ended_at IS NULL OR ended_at >= {from:DateTime})';
        $params = ['since' => $from->copy()->subDay(), 'from' => $from, 'to' => $to];
        foreach (array_intersect_key($where, array_flip(['nat_ip', 'nat_port', 'src_ip', 'proto', 'dst_ip'])) as $column => $value) {
            $sql .= " AND {$column} = {{$column}:UInt32}";
            $params[$column] = (int) $value;
        }

        return $this->rows($sql.' ORDER BY started_at DESC LIMIT '.$limit, $params);
    }

    public function syslog(array $where, Carbon $from, Carbon $to, int $limit): array
    {
        $sql = 'SELECT * FROM syslog WHERE logged_at BETWEEN {from:DateTime} AND {to:DateTime}';
        $params = ['from' => $from, 'to' => $to];
        if (! empty($where['log_source_id'])) {
            $sql .= ' AND log_source_id = {source:UInt32}';
            $params['source'] = (int) $where['log_source_id'];
        }
        if (isset($where['severity'])) {
            $sql .= ' AND severity <= {severity:UInt8}';
            $params['severity'] = (int) $where['severity'];
        }
        if (! empty($where['search'])) {
            $sql .= " AND (positionCaseInsensitiveUTF8(message, {search:String}) > 0 OR positionCaseInsensitiveUTF8(ifNull(topics, ''), {search:String}) > 0)";
            $params['search'] = $where['search'];
        }

        return $this->rows($sql.' ORDER BY logged_at DESC LIMIT '.$limit, $params);
    }

    public function day(string $type, Carbon $date): iterable
    {
        [$table, $time] = self::TABLES[$type];
        // ঘণ্টা ধরে আনা, যাতে মেমোরি না ভরে
        for ($hour = 0; $hour < 24; $hour++) {
            $from = $date->copy()->startOfDay()->addHours($hour);
            yield from $this->rows("SELECT * FROM {$table} WHERE {$time} >= {from:DateTime} AND {$time} < {to:DateTime} ORDER BY {$time}", ['from' => $from, 'to' => $from->copy()->addHour()]);
        }
    }

    public function deleteDay(string $type, Carbon $date): void
    {
        $this->query('ALTER TABLE '.self::TABLES[$type][0].' DROP PARTITION '.$date->format('Ymd'));
    }

    public function oldest(string $type): ?Carbon
    {
        [$table, $time] = self::TABLES[$type];
        $row = $this->rows("SELECT count() AS n, min({$time}) AS first FROM {$table}")[0] ?? null;

        return $row && (int) $row['n'] ? Carbon::parse($row['first'])->startOfDay() : null;
    }

    public function size(string $type): array
    {
        $row = $this->rows('SELECT sum(rows) AS n, sum(bytes_on_disk) AS bytes FROM system.parts WHERE active AND database = {db:String} AND table = {table:String}',
            ['db' => $this->database(), 'table' => self::TABLES[$type][0]])[0] ?? [];

        return ['rows' => (int) ($row['n'] ?? 0), 'bytes' => (int) ($row['bytes'] ?? 0)];
    }

    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 20000) as $chunk) {
            $this->query("INSERT INTO {$table} FORMAT JSONEachRow", [], implode("\n", array_map(fn ($r) => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $chunk)));
        }
    }

    /** @return list<array> */
    private function rows(string $sql, array $params = []): array
    {
        $body = $this->query($sql.' FORMAT JSONEachRow', $params);

        return $body === '' ? [] : array_map(fn ($line) => json_decode($line, true), explode("\n", $body));
    }

    private function query(string $sql, array $params = [], string $body = '', bool $useDatabase = true): string
    {
        // সময় অ্যাপের টাইমজোনেই লেখা ও পড়া হয়
        $query = ['session_timezone' => config('app.timezone'), 'output_format_json_quote_64bit_integers' => 0] + ($useDatabase ? ['database' => $this->database()] : []);
        foreach ($params as $name => $value) {
            $query["param_{$name}"] = $value instanceof Carbon ? $value->format('Y-m-d H:i:s') : $value;
        }
        $settings = BtrcSettings::all();
        $http = Http::withHeaders(['X-ClickHouse-User' => $settings['clickhouse_user'], 'X-ClickHouse-Key' => BtrcSettings::clickhousePassword()])->connectTimeout(5)->timeout(120);
        // INSERT এ SQL ঠিকানায়, তথ্য body তে; বাকি সব সময় SQL ই body
        $url = rtrim($settings['clickhouse_url'], '/').'/?'.http_build_query($query + ($body !== '' ? ['query' => $sql] : []));
        $response = $http->withBody($body !== '' ? $body : $sql, 'text/plain')->post($url);
        if ($response->failed()) {
            throw new RuntimeException('ClickHouse: '.mb_substr($response->body(), 0, 300));
        }

        return trim($response->body());
    }

    private function database(): string
    {
        return preg_replace('/[^A-Za-z0-9_]/', '', BtrcSettings::get('clickhouse_database')) ?: 'smartisp_logs';
    }
}
