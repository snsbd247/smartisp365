<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Support\Ip;

/**
 * syslog এর এক লাইন → গুরুত্ব, বিষয়, লেখা; আর লগিন, লগআউট বা NAT এর খবর হলে সেটা আলাদা করে।
 * MikroTik এর তিন ধরনের লেখাই বোঝে (default, BSD, RFC 5424)।
 */
final class SyslogParser
{
    private const IP = '(\d{1,3}(?:\.\d{1,3}){3})';

    private const MAC = '([0-9A-Fa-f]{2}(?::[0-9A-Fa-f]{2}){5})';

    private const PROTO = ['tcp' => 6, 'udp' => 17, 'icmp' => 1];

    /** @return array{severity: int, topics: ?string, message: string} */
    public static function parse(string $packet): array
    {
        $text = trim(mb_scrub($packet, 'UTF-8'), "\0\r\n\t ");
        $severity = 6;
        if (preg_match('/^<(\d{1,3})>/', $text, $m)) {
            $severity = $m[1] % 8;
            $text = substr($text, strlen($m[0]));
        }
        if (preg_match('/^1 \S+ \S+ (\S+) \S+ \S+ (?:-|\[.*?\]) ?(.*)$/s', $text, $m)) {          // RFC 5424
            $text = $m[2];
        } elseif (preg_match('/^[A-Z][a-z]{2} [ \d]\d \d\d:\d\d:\d\d \S+ (.*)$/s', $text, $m)) {   // BSD: "Dec 27 10:00:00 CORE …"
            $text = $m[1];
        }
        $topics = null;
        if (preg_match('/^([a-z][a-z0-9!-]*(?:,[a-z0-9!-]+)+|system|interface|dhcp|firewall|hotspot|ppp|script|wireless|critical|error|warning|info|account):? +(.*)$/s', $text, $m)) {
            [$topics, $text] = [$m[1], $m[2]];
        }

        return ['severity' => $severity, 'topics' => $topics ? substr($topics, 0, 80) : null, 'message' => mb_substr($text, 0, 1000)];
    }

    /** @return array{event: string, type?: string, name?: string, ip?: ?string, mac?: ?string}|null */
    public static function event(string $message): ?array
    {
        if (str_starts_with($message, 'user ')) {
            return null; // Winbox/SSH এ রাউটারের এডমিনের লগিন
        }
        // hotspot: "ali (10.5.50.2): logged in"
        if (preg_match('/^(?:->: )?(\S+) \('.self::IP.'\): logged (in|out)/', $message, $m)) {
            return ['event' => $m[3] === 'in' ? 'login' : 'logout', 'type' => 'hotspot', 'name' => $m[1], 'ip' => $m[2], 'mac' => null];
        }
        // PPPoE: "ali logged in, 10.10.0.5 from AA:BB:CC:DD:EE:FF"
        if (preg_match('/^(?:<[^>]*>: )?(\S+) logged in, '.self::IP.'(?: from '.self::MAC.')?/', $message, $m)) {
            return ['event' => 'login', 'type' => 'pppoe', 'name' => $m[1], 'ip' => $m[2], 'mac' => isset($m[3]) ? strtoupper($m[3]) : null];
        }
        if (preg_match('/^(?:<[^>]*>: )?(\S+) logged out\b/', $message, $m)) {
            return ['event' => 'logout', 'type' => 'pppoe', 'name' => $m[1], 'ip' => null, 'mac' => null];
        }
        // DHCP: "dhcp1 assigned 10.0.0.5 to AA:…" (v6), "… for AA:…" (v7)
        if (preg_match('/^(?:defconf|\S+) (de)?assigned '.self::IP.' (?:to|for|from) '.self::MAC.'/', $message, $m)) {
            return ['event' => $m[1] ? 'logout' : 'login', 'type' => 'dhcp', 'name' => strtoupper($m[3]), 'ip' => $m[2], 'mac' => strtoupper($m[3])];
        }

        return null;
    }

    /** firewall এর লগ থেকে NAT: "… proto TCP (SYN), 10.0.0.2:5000->8.8.8.8:443, NAT (10.0.0.2:5000->1.2.3.4:6000)->8.8.8.8:443" */
    public static function nat(string $message): ?array
    {
        $pair = self::IP.':(\d+)';
        if (! str_contains($message, 'NAT (') || ! preg_match("/proto (\w+).*?NAT \({$pair}->{$pair}\)->{$pair}/", $message, $m)) {
            return null;
        }

        return $m[2] === $m[4] ? null : ['proto' => self::PROTO[strtolower($m[1])] ?? 0, 'src_ip' => Ip::toInt($m[2]), 'src_port' => (int) $m[3],
            'nat_ip' => Ip::toInt($m[4]), 'nat_port' => (int) $m[5], 'dst_ip' => Ip::toInt($m[6]), 'dst_port' => (int) $m[7]];
    }
}
