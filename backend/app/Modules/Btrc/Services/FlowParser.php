<?php

namespace App\Modules\Btrc\Services;

/**
 * NetFlow v9 ও IPFIX (v10) প্যাকেট থেকে NAT হওয়া সংযোগ।
 * MikroTik আগে টেমপ্লেট পাঠায় (কোন ঘর কোথায়), পরে সেই অনুযায়ী তথ্য; টেমপ্লেট না আসা পর্যন্ত তথ্য পড়া যায় না।
 */
class FlowParser
{
    /** IANA IPFIX এর ঘর → আমাদের নাম */
    private const FIELDS = [
        4 => 'proto', 7 => 'src_port', 8 => 'src_ip', 11 => 'dst_port', 12 => 'dst_ip',
        225 => 'nat_ip', 227 => 'nat_port',                       // বাইরে যাওয়ার সময় যে Public IP ও পোর্ট হয়
        21 => 'end_up', 22 => 'start_up',                         // রাউটার চালুর পর মিলিসেকেন্ড
        150 => 'start_s', 151 => 'end_s', 152 => 'start_ms', 153 => 'end_ms',
    ];

    /** @var array<string, array{size: int, fields: array<string, array{0: int, 1: int}>}> */
    private array $templates = [];

    /**
     * @param  int  $now  প্যাকেট পাওয়ার সময়
     * @return list<array{started: int, ended: int, proto: int, src_ip: int, src_port: int, nat_ip: int, nat_port: int, dst_ip: int, dst_port: int}>
     */
    public function parse(string $packet, string $from, int $now): array
    {
        if (strlen($packet) < 16) {
            return [];
        }
        $version = self::num($packet, 0, 2);
        if ($version === 9 && strlen($packet) >= 20) {
            $header = ['uptime' => self::num($packet, 4, 4), 'time' => self::num($packet, 8, 4), 'domain' => self::num($packet, 16, 4)];
            [$pos, $end, $templateSet] = [20, strlen($packet), 0];
        } elseif ($version === 10) {
            $header = ['uptime' => null, 'time' => self::num($packet, 4, 4), 'domain' => self::num($packet, 12, 4)];
            [$pos, $end, $templateSet] = [16, min(strlen($packet), self::num($packet, 2, 2)), 2];
        } else {
            return [];
        }

        $flows = [];
        while ($pos + 4 <= $end) {
            $id = self::num($packet, $pos, 2);
            $length = self::num($packet, $pos + 2, 2);
            if ($length < 4 || $pos + $length > $end) {
                break; // ভাঙা প্যাকেট
            }
            if ($id === $templateSet) {
                $this->template(substr($packet, $pos + 4, $length - 4), "{$from}|{$header['domain']}", $version === 10);
            } elseif ($id >= 256 && $template = $this->templates["{$from}|{$header['domain']}|{$id}"] ?? null) {
                for ($at = $pos + 4; $at + $template['size'] <= $pos + $length; $at += $template['size']) {
                    if ($flow = $this->flow($packet, $at, $template['fields'], $header, $now)) {
                        $flows[] = $flow;
                    }
                }
            }
            $pos += $length;
        }

        return $flows;
    }

    private function template(string $set, string $key, bool $ipfix): void
    {
        $pos = 0;
        while ($pos + 4 <= strlen($set)) {
            $id = self::num($set, $pos, 2);
            $count = self::num($set, $pos + 2, 2);
            $pos += 4;
            if ($id < 256) {
                return; // শেষের ফাঁকা অংশ
            }
            $offset = 0;
            $fields = [];
            for ($i = 0; $i < $count; $i++) {
                if ($pos + 4 > strlen($set)) {
                    return;
                }
                $type = self::num($set, $pos, 2);
                $size = self::num($set, $pos + 2, 2);
                $pos += 4;
                if ($ipfix && $type & 0x8000) { // কোম্পানির নিজের ঘর: পরে ৪ বাইট নম্বর
                    $pos += 4;
                    $type = 0;
                }
                if ($size === 65535) { // মাপ বদলায় এমন ঘর; MikroTik এর IPv4 টেমপ্লেটে থাকে না
                    $fields = null;
                }
                if ($fields !== null && isset(self::FIELDS[$type])) {
                    $fields[self::FIELDS[$type]] = [$offset, $size];
                }
                $offset += $size;
            }
            if ($fields !== null && $offset > 0) {
                $this->templates["{$key}|{$id}"] = ['size' => $offset, 'fields' => $fields];
            }
        }
    }

    private function flow(string $packet, int $at, array $fields, array $header, int $now): ?array
    {
        $v = [];
        foreach ($fields as $name => [$offset, $size]) {
            $v[$name] = self::num($packet, $at + $offset, $size);
        }
        // NAT না হলে (বা ফিরতি দিকের তথ্য হলে) দরকার নেই: Public IP সরাসরি কাস্টমারের হলে সেশন থেকেই পাওয়া যায়
        if (empty($v['src_ip']) || empty($v['nat_ip']) || $v['src_ip'] === $v['nat_ip']) {
            return null;
        }
        $clock = $header['time'];
        [$started, $ended] = match (true) {
            isset($v['start_ms'], $v['end_ms']) => [intdiv($v['start_ms'], 1000), intdiv($v['end_ms'], 1000)],
            isset($v['start_s'], $v['end_s']) => [$v['start_s'], $v['end_s']],
            isset($v['start_up'], $v['end_up']) && $header['uptime'] !== null => [$clock - intdiv($header['uptime'] - $v['start_up'], 1000), $clock - intdiv($header['uptime'] - $v['end_up'], 1000)],
            default => [$clock, $clock],
        };
        // রাউটারের ঘড়ি ভুল হলে লগ কাজে আসে না; এই সার্ভারের সময় ধরে সরানো হয়
        $shift = $now - $clock;
        if (abs($shift) > 5) {
            $started += $shift;
            $ended += $shift;
        }
        if ($ended > $now + 5 || $ended < $now - 86400 || $started > $ended) {
            $started = $ended = $now;
        }

        return ['started' => max($started, $ended - 86400), 'ended' => $ended, 'proto' => $v['proto'] ?? 0,
            'src_ip' => $v['src_ip'], 'src_port' => $v['src_port'] ?? 0, 'nat_ip' => $v['nat_ip'], 'nat_port' => ($v['nat_port'] ?? 0) ?: ($v['src_port'] ?? 0),
            'dst_ip' => $v['dst_ip'] ?? 0, 'dst_port' => $v['dst_port'] ?? 0];
    }

    private static function num(string $data, int $at, int $size): int
    {
        return match ($size) {
            1 => ord($data[$at]),
            2 => unpack('n', $data, $at)[1],
            4 => unpack('N', $data, $at)[1],
            8 => unpack('J', $data, $at)[1],
            default => (int) hexdec(bin2hex(substr($data, $at, min($size, 8)))),
        };
    }
}
