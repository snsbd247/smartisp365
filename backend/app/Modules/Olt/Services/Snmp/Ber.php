<?php

namespace App\Modules\Olt\Services\Snmp;

/** SNMP বার্তার বাইট (ASN.1 BER); v3 এর নিরাপত্তার অংশ Usm এ। PHP র snmp extension ছাড়াই চলে। */
final class Ber
{
    public const INTEGER = 0x02;

    public const STRING = 0x04;

    public const NULL = 0x05;

    public const OID = 0x06;

    public const IP = 0x40;

    public const COUNTER32 = 0x41;

    public const GAUGE32 = 0x42;

    public const TICKS = 0x43;

    public const COUNTER64 = 0x46;

    /** v2c: এই তিনটা মানে "এখানে কিছু নেই" */
    public const MISSING = [0x80, 0x81, 0x82];

    public const GET = 0xA0;

    public const GETNEXT = 0xA1;

    public const RESPONSE = 0xA2;

    public const SET = 0xA3;

    public const INFORM = 0xA6;

    /** v3: ডিভাইস অনুরোধ নেয়নি, কারণ জানাচ্ছে */
    public const REPORT = 0xA8;

    public const BULK = 0xA5;

    public const SEQUENCE = 0x30;

    /**
     * @param  list<array{0: string, 1: int, 2: int|string|null}>  $binds  [oid, type, value]
     * @param  int  $a  error-status, BULK এ non-repeaters
     * @param  int  $b  error-index, BULK এ max-repetitions
     */
    public static function pdu(int $type, int $id, array $binds, int $a = 0, int $b = 0): string
    {
        $list = implode('', array_map(fn ($v) => self::tlv(self::SEQUENCE, self::value(self::OID, $v[0]).self::value($v[1], $v[2])), $binds));

        return self::tlv($type, self::value(self::INTEGER, $id).self::value(self::INTEGER, $a).self::value(self::INTEGER, $b).self::tlv(self::SEQUENCE, $list));
    }

    /** v1 ও v2c এর পুরো বার্তা */
    public static function message(string $version, string $community, int $pdu, int $id, array $binds, int $a = 0, int $b = 0): string
    {
        return self::tlv(self::SEQUENCE, self::value(self::INTEGER, $version === '1' ? 0 : 1).self::value(self::STRING, $community).self::pdu($pdu, $id, $binds, $a, $b));
    }

    /**
     * @return array{version: string, community: string, pdu: int, id: int, a: int, b: int, binds: list<array{0: string, 1: int, 2: int|string|null}>}
     *
     * @throws SnmpException
     */
    public static function parse(string $data): array
    {
        $at = 0;
        [, $body] = self::read($data, $at, self::SEQUENCE);
        $at = 0;
        [, $version] = self::read($body, $at, self::INTEGER);
        [, $community] = self::read($body, $at, self::STRING);

        return ['version' => self::int($version) === 0 ? '1' : '2c', 'community' => $community] + self::parsePdu($body, $at);
    }

    /**
     * @return array{pdu: int, id: int, a: int, b: int, binds: list<array{0: string, 1: int, 2: int|string|null}>}
     *
     * @throws SnmpException
     */
    public static function parsePdu(string $data, int $at = 0): array
    {
        [$pdu, $body] = self::read($data, $at);
        $at = 0;
        [, $id] = self::read($body, $at, self::INTEGER);
        [, $a] = self::read($body, $at, self::INTEGER);
        [, $b] = self::read($body, $at, self::INTEGER);
        [, $list] = self::read($body, $at, self::SEQUENCE);
        $binds = [];
        for ($at = 0; $at < strlen($list);) {
            [, $pair] = self::read($list, $at, self::SEQUENCE);
            $p = 0;
            [, $oid] = self::read($pair, $p, self::OID);
            [$type, $value] = self::read($pair, $p);
            $binds[] = [self::oid($oid), $type, self::decode($type, $value)];
        }

        return ['pdu' => $pdu, 'id' => self::int($id), 'a' => self::int($a), 'b' => self::int($b), 'binds' => $binds];
    }

    /** @return array{0: int, 1: string} */
    public static function read(string $s, int &$at, ?int $expect = null): array
    {
        if (strlen($s) < $at + 2) {
            throw new SnmpException('SNMP উত্তর অসম্পূর্ণ');
        }
        $type = ord($s[$at++]);
        $length = ord($s[$at++]);
        if ($length & 0x80) {
            $n = $length & 0x7F;
            if ($n < 1 || $n > 4 || strlen($s) < $at + $n) {
                throw new SnmpException('SNMP উত্তর বোঝা যায়নি');
            }
            for ($length = 0; $n > 0; $n--) {
                $length = $length * 256 + ord($s[$at++]);
            }
        }
        if (strlen($s) < $at + $length || ($expect !== null && $type !== $expect)) {
            throw new SnmpException('SNMP উত্তর বোঝা যায়নি');
        }
        $value = substr($s, $at, $length);
        $at += $length;

        return [$type, $value];
    }

    public static function tlv(int $type, string $value): string
    {
        $n = strlen($value);
        $length = $n < 128 ? chr($n) : ($n < 256 ? "\x81".chr($n) : "\x82".pack('n', $n));

        return chr($type).$length.$value;
    }

    public static function value(int $type, int|string|null $value): string
    {
        return self::tlv($type, match ($type) {
            self::INTEGER, self::COUNTER32, self::GAUGE32, self::TICKS, self::COUNTER64 => self::integer((int) $value),
            self::OID => self::packOid((string) $value),
            self::IP => (string) inet_pton((string) $value),
            self::STRING => (string) $value,
            default => '',
        });
    }

    private static function decode(int $type, string $value): int|string|null
    {
        return match (true) {
            $type === self::INTEGER => self::int($value),
            in_array($type, [self::COUNTER32, self::GAUGE32, self::TICKS, self::COUNTER64], true) => self::unsigned($value),
            $type === self::OID => self::oid($value),
            $type === self::IP => strlen($value) === 4 ? inet_ntop($value) : bin2hex($value),
            $type === self::NULL, in_array($type, self::MISSING, true) => null,
            default => $value,
        };
    }

    private static function integer(int $n): string
    {
        $bytes = pack('J', $n);
        while (strlen($bytes) > 1 && (($bytes[0] === "\0" && ord($bytes[1]) < 0x80) || ($bytes[0] === "\xFF" && ord($bytes[1]) >= 0x80))) {
            $bytes = substr($bytes, 1);
        }

        return $bytes;
    }

    public static function int(string $bytes): int
    {
        if ($bytes === '') {
            return 0;
        }

        return unpack('J', str_pad(substr($bytes, -8), 8, ord($bytes[0]) & 0x80 ? "\xFF" : "\0", STR_PAD_LEFT))[1];
    }

    /** কাউন্টার; কিছু ডিভাইস বড় মানের আগে শূন্য বাইট দেয় না। 2^63 এর উপরে গেলে PHP তে ঋণাত্মক হয়, তাই উপরের বিট বাদ। */
    private static function unsigned(string $bytes): int
    {
        return unpack('J', str_pad(substr($bytes, -8), 8, "\0", STR_PAD_LEFT))[1] & PHP_INT_MAX;
    }

    private static function packOid(string $oid): string
    {
        $parts = array_map(intval(...), explode('.', $oid));
        $out = chr(($parts[0] ?? 0) * 40 + ($parts[1] ?? 0));
        foreach (array_slice($parts, 2) as $n) {
            $bytes = chr($n & 0x7F);
            while ($n >>= 7) {
                $bytes = chr(0x80 | ($n & 0x7F)).$bytes;
            }
            $out .= $bytes;
        }

        return $out;
    }

    private static function oid(string $bytes): string
    {
        if ($bytes === '') {
            return '0.0';
        }
        $first = ord($bytes[0]);
        $parts = $first >= 80 ? [2, $first - 80] : [intdiv($first, 40), $first % 40];
        for ($i = 1, $n = 0; $i < strlen($bytes); $i++) {
            $b = ord($bytes[$i]);
            $n = ($n << 7) | ($b & 0x7F);
            if (! ($b & 0x80)) {
                $parts[] = $n;
                $n = 0;
            }
        }

        return implode('.', $parts);
    }
}
