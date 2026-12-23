<?php

namespace App\Modules\Olt\Services;

use App\Modules\Olt\Services\Snmp\SnmpClient;
use App\Modules\Olt\Services\Snmp\SnmpException;

/** ব্র্যান্ডের প্রোফাইল (OnuProfiles) ধরে OLT থেকে ONU এর তথ্য পড়া। শুধু পড়ে, কিছু লেখে না। */
class OnuReader
{
    /** এগুলো ছাড়া তালিকা বানানো যায় না; বাকিগুলো না পেলেও চলে */
    private const REQUIRED = ['serial', 'mac', 'status'];

    /** @var list<string> শেষ onus() এ যে ঘরগুলো পড়া যায়নি */
    public array $missing = [];

    /**
     * @param  array<int, string>  $names  ifIndex => interface এর নাম
     * @return array<string, array<string, mixed>> snmp_index => তথ্য
     *
     * @throws SnmpException
     */
    public function onus(SnmpClient $client, array $profile, array $names = []): array
    {
        $this->missing = [];
        $columns = [];
        foreach ($profile['fields'] as $field => $map) {
            try {
                $columns[$field] = $this->column($client, $map, $profile['index']);
            } catch (SnmpException $e) {
                if (in_array($field, self::REQUIRED, true)) { // আধা তালিকা নিলে বাকি ONU ভুল করে "নেই" হয়ে যেত
                    throw $e;
                }
                $columns[$field] = [];
            }
            if (! $columns[$field]) {
                $this->missing[] = $field;
            }
        }
        $keys = array_keys(($columns['serial'] ?? []) + ($columns['mac'] ?? []) + ($columns['status'] ?? []));
        if (! $keys) {
            throw new SnmpException('এই ব্র্যান্ডের ঘরগুলোতে কোনো ONU পাওয়া যায়নি। ব্র্যান্ড ঠিক আছে কি না দেখুন, অথবা "SNMP পরীক্ষা" করুন।');
        }
        $out = [];
        foreach ($keys as $key) {
            $raw = array_map(fn ($c) => $c[$key] ?? null, $columns);
            $out[(string) $key] = self::place((string) $key, $profile['index'], $names) + self::row($raw, $profile['fields']);
        }

        return $out;
    }

    /** একটা ONU এর এখনকার মান */
    public function one(SnmpClient $client, array $profile, string $index): array
    {
        $raw = [];
        foreach ($profile['fields'] as $field => $map) {
            if (in_array($field, ['serial', 'mac', 'name', 'model'], true)) {
                continue;
            }
            foreach (self::oids($map) as $oid) {
                $value = $client->get(["{$oid}.{$index}"])["{$oid}.{$index}"];
                // অপটিক্যাল টেবিলে শেষে বাড়তি নম্বর থাকতে পারে (ZTE .1, C-Data .0.0)
                $value ??= array_values($client->walk("{$oid}.{$index}", 1))[0] ?? null;
                if ($value !== null && $value !== '') {
                    $raw[$field] = $value;
                    break;
                }
            }
        }

        return self::row($raw, $profile['fields']);
    }

    /**
     * "SNMP পরীক্ষা": প্রতিটা ঘরে প্রথম কয়েকটা মান কাঁচা ও বোঝা অবস্থায়
     *
     * @return list<array{field: string, oid: string, error: ?string, rows: list<array{index: string, raw: string, value: string}>}>
     */
    public function probe(SnmpClient $client, array $profile): array
    {
        $out = [];
        foreach ($profile['fields'] as $field => $map) {
            foreach (self::oids($map) as $oid) {
                $rows = [];
                $error = null;
                try {
                    foreach ($client->walk($oid, 5, 8) as $found => $value) {
                        $clean = self::row([$field => $value], $profile['fields']);
                        $rows[] = ['index' => substr($found, strlen($oid) + 1), 'raw' => self::printable($value), 'value' => (string) ($clean[$field] ?? '')];
                    }
                } catch (SnmpException $e) {
                    $error = $e->getMessage();
                }
                $out[] = ['field' => $field, 'oid' => $oid, 'error' => $error, 'rows' => $rows];
            }
        }

        return $out;
    }

    /** @return array<string, int|string> সারির নম্বর => মান; প্রথম যে OID তে কিছু আছে */
    private function column(SnmpClient $client, array $map, string $index): array
    {
        $parts = in_array($index, ['if_onu', 'pon_onu'], true) ? 2 : 1;
        foreach (self::oids($map) as $oid) {
            $rows = [];
            foreach ($client->walk($oid) as $found => $value) {
                $key = implode('.', array_slice(explode('.', substr($found, strlen($oid) + 1)), 0, $parts));
                $rows[$key] ??= $value;
            }
            if (array_filter($rows, fn ($v) => $v !== '')) {
                return $rows;
            }
        }

        return [];
    }

    /** @return list<string> */
    private static function oids(array $map): array
    {
        return array_values(array_filter(array_map(fn ($o) => trim($o, ' .'), explode(',', $map['oid'] ?? ''))));
    }

    /** সারির নম্বর → PON পোর্ট ও ONU নম্বর */
    private static function place(string $key, string $index, array $names): array
    {
        [$first, $second] = array_map(intval(...), explode('.', $key)) + [1 => 0];

        switch ($index) {
            case 'pon_onu':
                return ['port' => "PON {$first}", 'onu_no' => $second];
            case 'packed':
                $card = ($first >> 16) & 0xFF;

                return ['port' => "PON {$card}/".(($first >> 8) & 0xFF), 'onu_no' => $first & 0xFF];
            case 'if':
                [$port, $no] = explode(':', $names[$first] ?? "ONU:{$first}") + [1 => null];

                return ['port' => mb_substr($port, 0, 60), 'onu_no' => is_numeric($no) ? (int) $no : null];
            default: // ZTE এর নম্বরে নামের ভেতরেই slot ও port থাকে
                $name = $names[$first] ?? 'PON '.(($first >> 16) & 0xFF).'/'.(($first >> 8) & 0xFF);

                return ['port' => mb_substr($name, 0, 60), 'onu_no' => $second];
        }
    }

    private static function row(array $raw, array $fields): array
    {
        $number = fn (string $f, float $min, float $max) => self::number($raw[$f] ?? null, $fields[$f] ?? [], $min, $max);
        $status = isset($raw['status']) ? ($fields['status']['map'][self::code($raw['status'])] ?? 'unknown') : 'unknown';
        $cause = isset($raw['cause']) ? ($fields['cause']['map'][self::code($raw['cause'])] ?? null) : null;

        return [
            'serial' => self::serial($raw['serial'] ?? null), 'mac' => self::mac($raw['mac'] ?? null),
            'name' => self::text($raw['name'] ?? null, 150), 'model' => self::text($raw['model'] ?? null, 60),
            'status' => $status === 'offline' && $cause ? $cause : $status, 'cause' => $cause,
            'rx' => $number('rx', -50, 10), 'olt_rx' => $number('olt_rx', -50, 10), 'tx' => $number('tx', -30, 15),
            'temperature' => $number('temperature', -40, 130), 'distance' => ($d = $number('distance', 0, 100000)) === null ? null : (int) $d,
        ];
    }

    /** সংখ্যা, অথবা "0.00 mW (-28.24 dBm)" / "45.1 C" ধরনের লেখা। অসম্ভব মান (যেমন 2147483647) বাদ। */
    private static function number(int|string|null $raw, array $map, float $min, float $max): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_string($raw)) {
            if (! preg_match('/(-?\d+(?:\.\d+)?)\s*dBm/i', $raw, $m) && ! preg_match('/-?\d+(?:\.\d+)?/', $raw, $m)) {
                return null;
            }
            $value = (float) ($m[1] ?? $m[0]);
        } else {
            $value = (float) $raw;
            if (($map['add'] ?? 0) == -30 && $value > 32767) { // ZTE: ১৬ বিটের ঋণাত্মক সংখ্যা
                $value -= 65536;
            }
        }
        $value = round($value * ($map['mul'] ?? 1) + ($map['add'] ?? 0), 2);

        return $value < $min || $value > $max ? null : $value;
    }

    private static function code(int|string $value): string
    {
        return trim((string) $value);
    }

    /** ৮ বাইট = ৪ হরফের নির্মাতা + ৪ বাইট; কিছু OLT লেখা হিসেবেই দেয় (ZTE এর আগে "1," থাকতে পারে) */
    private static function serial(int|string|null $value): ?string
    {
        $value = is_int($value) ? '' : (string) $value;
        if (strlen($value) === 8) {
            $vendor = substr($value, 0, 4);

            return ctype_alpha($vendor) ? strtoupper($vendor.bin2hex(substr($value, 4))) : strtoupper(bin2hex($value));
        }
        $text = self::text($value, 60);
        $text = $text === null ? null : preg_replace('/^\d,/', '', $text);

        return $text === null ? null : mb_substr(strtoupper($text), 0, 40);
    }

    private static function mac(int|string|null $value): ?string
    {
        $hex = is_string($value) ? (strlen($value) === 6 ? bin2hex($value) : preg_replace('/[^0-9a-f]/i', '', $value)) : '';

        return strlen($hex) === 12 && trim($hex, '0') !== '' ? strtoupper(implode(':', str_split($hex, 2))) : null;
    }

    private static function text(int|string|null $value, int $max): ?string
    {
        $value = trim((string) $value, " \t\r\n\0");

        return $value === '' || ! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0E-\x1F]/', $value) ? null : mb_substr($value, 0, $max);
    }

    /** কাঁচা মান দেখানোর জন্য */
    public static function printable(int|string $value): string
    {
        return is_int($value) || self::text($value, 200) !== null || $value === '' ? mb_substr((string) $value, 0, 200) : 'hex '.implode(' ', str_split(bin2hex(substr($value, 0, 64)), 2));
    }
}
