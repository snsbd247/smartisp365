<?php

namespace Tests\Support;

/** MikroTik এর মতো NetFlow v9 ও IPFIX প্যাকেট বানানো */
final class FlowPacket
{
    /** ঘর => মাপ; ৯৯৯৯ মানে কোম্পানির নিজের ঘর (শুধু IPFIX) */
    private const V9 = [8 => 4, 12 => 4, 7 => 2, 11 => 2, 4 => 1, 1 => 4, 22 => 4, 21 => 4, 225 => 4, 226 => 4, 227 => 2, 228 => 2];

    private const IPFIX = [8 => 4, 12 => 4, 7 => 2, 11 => 2, 4 => 1, 0x8001 => 4, 152 => 8, 153 => 8, 225 => 4, 226 => 4, 227 => 2, 228 => 2];

    /** @param list<array{src: string, sport: int, nat: string, nport: int, dst: string, dport: int, proto?: int, start: int, end: int}> $flows */
    public static function v9(int $clock, array $flows, bool $template = true, bool $data = true): string
    {
        $uptime = 5_000_000;
        $sets = $template ? self::template(self::V9, 0) : '';
        if ($data) {
            $body = '';
            foreach ($flows as $f) {
                $body .= pack('NNnnCNNNNNnn', ip2long($f['src']), ip2long($f['dst']), $f['sport'], $f['dport'], $f['proto'] ?? 6, 1234,
                    $uptime - ($clock - $f['start']) * 1000, $uptime - ($clock - $f['end']) * 1000, ip2long($f['nat']), ip2long($f['dst']), $f['nport'], $f['dport']);
            }
            $pad = (4 - strlen($body) % 4) % 4;
            $sets .= pack('nn', 256, strlen($body) + 4 + $pad).$body.str_repeat("\0", $pad);
        }

        return pack('nnNNNN', 9, 1, $uptime, $clock, 1, 0).$sets;
    }

    public static function ipfix(int $clock, array $flows): string
    {
        $body = '';
        foreach ($flows as $f) {
            $body .= pack('NNnnCNJJNNnn', ip2long($f['src']), ip2long($f['dst']), $f['sport'], $f['dport'], $f['proto'] ?? 6, 1234, $f['start'] * 1000, $f['end'] * 1000, ip2long($f['nat']), ip2long($f['dst']), $f['nport'], $f['dport']);
        }
        $sets = self::template(self::IPFIX, 2).pack('nn', 256, strlen($body) + 4).$body;

        return pack('nnNNN', 10, 16 + strlen($sets), $clock, 1, 0).$sets;
    }

    private static function template(array $fields, int $set): string
    {
        $body = pack('nn', 256, count($fields));
        foreach ($fields as $type => $size) {
            $body .= pack('nn', $type, $size).($type & 0x8000 ? pack('N', 14988) : '');
        }

        return pack('nn', $set, strlen($body) + 4).$body;
    }
}
