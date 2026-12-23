<?php

/**
 * নকল MikroTik: RouterOS API প্রোটোকলে (TCP) FakeRouter চালায়। আসল রাউটার ছাড়া ApiClient ও UI পরীক্ষার জন্য।
 * চালানো: php tests/Support/router-simulator.php 18728 [secrets.json]     ইউজার sim, পাসওয়ার্ড sim-pass
 * secrets.json = {"/ppp/secret": [...], "/ppp/active": [...]} — FakeRouter::put এর সারি
 */

use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\ApiClient;
use App\Modules\Network\Services\RouterOs\RouterException;
use Tests\Support\FakeRouter;

require __DIR__.'/../../vendor/autoload.php';

$fake = new FakeRouter;
$host = 'sim';
foreach ([
    '/system/resource' => ['version' => '7.16.1 (stable)', 'board-name' => 'CCR2004-1G-12S+2XS', 'uptime' => '3w2d4h', 'cpu-load' => '17', 'free-memory' => '3000000000', 'total-memory' => '4294967296'],
    '/system/identity' => ['name' => 'SIM-CORE'],
    '/system/routerboard' => ['serial-number' => 'SIM123456'],
    '/ppp/profile' => ['name' => 'default', 'local-address' => '10.10.0.1', 'remote-address' => 'pppoe-pool', 'dns-server' => '10.10.0.1'],
    '/interface' => ['name' => 'ether1-uplink', 'type' => 'ether', 'running' => 'true', 'disabled' => 'false'],
] as $path => $row) {
    $fake->put($host, $path, $row);
}
foreach (isset($argv[2]) ? json_decode(file_get_contents($argv[2]), true) : [] as $path => $rows) {
    foreach ($rows as $row) {
        $fake->put($host, $path, $row);
    }
}
$client = $fake->open((new Router)->forceFill(['host' => $host]));

$server = stream_socket_server('tcp://127.0.0.1:'.$argv[1], $code, $error) ?: exit("listen: {$error}\n");
fwrite(STDOUT, "ready\n");
while (true) {
    if (! $conn = @stream_socket_accept($server, 3600)) {
        continue;
    }
    stream_set_timeout($conn, 30);
    $send = function (array $words) use ($conn) {
        fwrite($conn, implode('', array_map(fn ($w) => ApiClient::length(strlen($w)).$w, $words))."\0");
    };
    $in = false;
    while (($words = readSentence($conn)) !== null) {
        $command = array_shift($words);
        $attrs = $where = [];
        foreach ($words as $w) {
            [$name, $value] = explode('=', substr($w, 1), 2) + [1 => ''];
            $w[0] === '=' ? $attrs[$name] = $value : $where[$name] = $value;
        }
        if ($command === '/login') {
            $in = ($attrs['name'] ?? '') === 'sim' && ($attrs['password'] ?? '') === 'sim-pass';
            $send($in ? ['!done'] : ['!trap', '=message=invalid user name or password (6)']);
            $in || $send(['!done']);

            continue;
        }
        if (! $in) {
            $send(['!fatal', 'not logged in']);
            break;
        }
        try {
            $rows = $client->run($command, $attrs, $where);
            if (isset($rows[0]['ret'])) {
                $send(['!done', '=ret='.$rows[0]['ret']]);

                continue;
            }
            $rows || $send(['!empty']); // v7.18+
            foreach ($rows as $row) {
                $send(['!re', ...array_map(fn ($k, $v) => "={$k}={$v}", array_keys($row), $row)]);
            }
            $send(['!done']);
        } catch (RouterException $e) {
            $send(['!trap', '=message='.$e->getMessage()]);
            $send(['!done']);
        }
    }
    fclose($conn);
}

function readSentence($conn): ?array
{
    $words = [];
    while (true) {
        $first = fread($conn, 1);
        if ($first === false || $first === '') {
            return null;
        }
        $n = ord($first);
        foreach ([[0xF0, 4, 0], [0xE0, 3, 0x0F], [0xC0, 2, 0x1F], [0x80, 1, 0x3F]] as [$min, $extra, $mask]) {
            if ($n >= $min) {
                $n &= $mask;
                foreach (str_split(stream_get_contents($conn, $extra)) as $b) {
                    $n = ($n << 8) | ord($b);
                }
                break;
            }
        }
        if ($n === 0) {
            return $words;
        }
        $words[] = stream_get_contents($conn, $n);
    }
}
