<?php

/**
 * নকল SNMP ডিভাইস (UDP)। আসল OLT ছাড়া UdpSnmpClient ও UI পরীক্ষার জন্য।
 * চালানো: php tests/Support/snmp-simulator.php 16101 [data.json] [flags]     community public (পড়া), private (লেখা)
 * data.json = {"1.3.6…": 5, "1.3.6…": "লেখা", "1.3.6…": "hex:48575443…"}; চলার সময় ফাইল বদলালে নতুন মান নেয়
 * v3: flag v3=ইউজার:auth:পাসওয়ার্ড:priv:পাসওয়ার্ড (যেমন v3=isp:sha:password1:aes:password2); তখন v1/v2c বন্ধ
 * flags: nobulk = GETBULK এর উত্তর দেয় না; live = কাউন্টার বাড়তে থাকে, সিগন্যাল একটু ওঠানামা করে
 */

use App\Modules\Olt\Services\Snmp\Ber;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Services\Snmp\Usm;
use Tests\Support\FakeSnmp;

require __DIR__.'/../../vendor/autoload.php';

$file = $argv[2] ?? null;
$flags = array_slice($argv, 3);
$usm = null;
foreach ($flags as $flag) {
    if (str_starts_with($flag, 'v3=')) {
        [$user, $auth, $authKey, $priv, $privKey] = explode(':', substr($flag, 3).'::::');
        $v3 = ['user' => $user, 'auth' => $auth, 'auth_key' => $authKey, 'priv' => $priv, 'priv_key' => $privKey];
        $usm = new Usm($v3);
        $usm->sync(hex2bin('80001f888073696d756c61746f72'), 7, 1000);
    }
}
$rows = $keys = $order = [];
$stamp = 0;
$start = microtime(true);
$load = function () use ($file, &$rows, &$keys, &$order, &$stamp) {
    clearstatcache();
    if (! $file || ($at = filemtime($file)) === $stamp) {
        return;
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (! is_array($data)) { // লেখার মাঝখানে
        return;
    }
    $stamp = $at;
    $rows = array_map(fn ($v) => is_string($v) && str_starts_with($v, 'hex:') ? hex2bin(substr($v, 4)) : $v, $data);
    $keys = [];
    foreach ($rows as $oid => $_) {
        $keys[FakeSnmp::key($oid)] = (string) $oid;
    }
    ksort($keys, SORT_STRING);
    $order = array_map('strval', array_keys($keys));
    $keys = array_values($keys);
};
$load();
$bind = function (string $oid) use (&$rows, $flags, $start) {
    if (! array_key_exists($oid, $rows)) {
        return [$oid, Ber::MISSING[1], null];
    }
    $v = $rows[$oid];
    if (in_array('live', $flags, true) && preg_match('/^1\.3\.6\.1\.2\.1\.31\.1\.1\.1\.(6|10)\./', $oid)) {
        return [$oid, Ber::COUNTER64, $v + (int) ((microtime(true) - $start) * (2_000_000 + crc32($oid) % 9_000_000))];
    }

    return [$oid, is_int($v) ? Ber::INTEGER : Ber::STRING, $v];
};

$server = stream_socket_server('udp://127.0.0.1:'.$argv[1], $code, $error, STREAM_SERVER_BIND) ?: exit("listen: {$error}\n");
fwrite(STDOUT, "ready\n");
while (true) {
    $read = [$server];
    $none = null;
    stream_select($read, $none, $none, 3600);
    $data = @stream_socket_recvfrom($server, 65535, 0, $from);
    if (! $data) {
        continue;
    }
    try {
        $q = $usm ? $usm->open($data) + ['version' => '3'] : Ber::parse($data);
    } catch (SnmpException $e) { // আসল ডিভাইস কারণ জানায়
        if ($usm) {
            $plain = new Usm(['user' => '']);
            $plain->sync($usm->engine, $usm->boots, $usm->time());
            $at = 0;
            [, $body] = Ber::read($data, $at);
            $at = 0;
            Ber::read($body, $at);
            [, $header] = Ber::read($body, $at);
            $at = 0;
            [, $msgId] = Ber::read($header, $at);
            $reason = str_contains($e->getMessage(), 'স্বাক্ষর') ? 5 : 6;
            stream_socket_sendto($server, $plain->wrap(Ber::int($msgId), Ber::pdu(Ber::REPORT, 0, [["1.3.6.1.6.3.15.1.1.{$reason}.0", Ber::COUNTER32, 1]]), true), 0, $from);
        }

        continue;
    }
    $load();
    $write = $q['pdu'] === Ber::SET;
    if ($usm) {
        $report = match (true) {
            $q['engine'] !== $usm->engine => 4,
            $q['user'] !== $v3['user'] => 3,
            $v3['auth'] !== '' && ! ($q['flags'] & 1), $v3['priv'] !== '' && ! ($q['flags'] & 2) => 1,
            abs($q['time'] - $usm->time()) > 150 || $q['boots'] !== $usm->boots => 2,
            default => 0,
        };
        if ($report) {
            $plain = new Usm(['user' => '']);
            $plain->sync($usm->engine, $usm->boots, $usm->time());
            stream_socket_sendto($server, $plain->wrap($q['msg_id'], Ber::pdu(Ber::REPORT, 0, [["1.3.6.1.6.3.15.1.1.{$report}.0", Ber::COUNTER32, 1]]), true), 0, $from);

            continue;
        }
    } elseif ($q['community'] !== ($write ? 'private' : 'public') || ($q['pdu'] === Ber::BULK && in_array('nobulk', $flags, true))) {
        continue; // আসল ডিভাইসও ভুল community তে চুপ থাকে
    }
    $next = function (string $oid) use ($keys, $order) { // প্রথম বড় OID
        $key = FakeSnmp::key($oid);
        for ($low = 0, $high = count($order); $low < $high;) {
            $mid = intdiv($low + $high, 2);
            strcmp($order[$mid], $key) > 0 ? $high = $mid : $low = $mid + 1;
        }

        return $keys[$low] ?? null;
    };
    $error = 0;
    $binds = [];
    foreach ($q['binds'] as [$oid, , $value]) {
        if ($write) {
            $binds[] = [$oid, Ber::INTEGER, $value];
            fwrite(STDOUT, "set {$oid} = {$value}\n");
        } elseif ($q['pdu'] === Ber::GET) {
            $binds[] = $bind($oid);
        } else {
            for ($n = $q['pdu'] === Ber::BULK ? $q['b'] : 1; $n > 0; $n--) {
                if (($found = $next($oid)) === null) {
                    $binds[] = [$oid, Ber::MISSING[2], null];
                    break;
                }
                $binds[] = $bind($found);
                $oid = $found;
            }
        }
    }
    if ($q['version'] === '1' && array_filter($binds, fn ($b) => in_array($b[1], Ber::MISSING, true))) { // v1: noSuchName
        $error = 2;
        $binds = $q['binds'];
    }
    stream_socket_sendto($server, $usm ? $usm->wrap($q['msg_id'], Ber::pdu(Ber::RESPONSE, $q['id'], $binds), true)
        : Ber::message($q['version'], $q['community'], Ber::RESPONSE, $q['id'], $binds, $error, $error ? 1 : 0), 0, $from);
}
