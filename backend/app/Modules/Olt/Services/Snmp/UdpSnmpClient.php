<?php

namespace App\Modules\Olt\Services\Snmp;

/** SNMP v1/v2c, UDP তে। প্যাকেট হারালে আবার পাঠায়; GETBULK না বুঝলে GETNEXT দিয়ে চলে। */
class UdpSnmpClient implements SnmpClient
{
    private const RETRIES = 2;

    private const BULK_ROWS = 20;

    private const PER_GET = 20;

    /** @var resource */
    private $socket;

    private int $id;

    private bool $bulk;

    private bool $bulkWorks = false;

    public function __construct(string $host, int $port, private string $version, private string $community, private float $timeout = 3)
    {
        $address = str_contains($host, ':') ? "[{$host}]" : $host;
        $socket = @stream_socket_client("udp://{$address}:{$port}", $code, $error, 5);
        if (! $socket) {
            throw new SnmpUnreachable("ডিভাইসের ঠিকানা পাওয়া যায়নি ({$host})");
        }
        $this->socket = $socket;
        $this->id = random_int(1, 1 << 24);
        $this->bulk = $version !== '1';
    }

    public function get(array $oids): array
    {
        $out = [];
        foreach (array_chunk($oids, self::PER_GET) as $chunk) {
            $r = $this->request(Ber::GET, array_map(fn ($o) => [$o, Ber::NULL, null], $chunk));
            if ($r['a'] !== 0) { // v1 এ একটা না থাকলে পুরো অনুরোধই বাতিল হয়; কোনো ডিভাইস বড় উত্তরও দিতে পারে না
                foreach ($chunk as $oid) {
                    $out[$oid] = count($chunk) > 1 ? $this->get([$oid])[$oid] : null;
                }

                continue;
            }
            $out += array_fill_keys($chunk, null);
            foreach ($r['binds'] as [$oid, , $value]) {
                $out[$oid] = $value;
            }
        }

        return $out;
    }

    public function walk(string $oid, int $limit = 100000, ?float $seconds = null): array
    {
        $out = [];
        $next = $oid;
        $end = $seconds === null ? INF : microtime(true) + $seconds;
        while (count($out) < $limit && microtime(true) < $end) {
            try {
                $r = $this->bulk ? $this->request(Ber::BULK, [[$next, Ber::NULL, null]], 0, self::BULK_ROWS) : $this->request(Ber::GETNEXT, [[$next, Ber::NULL, null]]);
                if ($this->bulk && $r['a'] !== 0) {
                    throw new SnmpUnreachable('GETBULK');
                }
                $this->bulkWorks = $this->bulkWorks || $this->bulk;
            } catch (SnmpUnreachable $e) {
                if (! $this->bulk || $this->bulkWorks) {
                    throw $e;
                }
                $this->bulk = false;

                continue;
            }
            if ($r['a'] !== 0 || ! $r['binds']) { // v1: noSuchName = তালিকা শেষ
                break;
            }
            foreach ($r['binds'] as [$found, $type, $value]) {
                // একই OID ফিরে এলে ডিভাইস ঘুরপাক খাচ্ছে
                if (in_array($type, Ber::MISSING, true) || ! str_starts_with($found, $oid.'.') || isset($out[$found])) {
                    break 2;
                }
                $out[$found] = $value ?? '';
                $next = $found;
            }
        }

        return array_slice($out, 0, $limit, true);
    }

    public function setInteger(string $oid, int $value): void
    {
        $r = $this->request(Ber::SET, [[$oid, Ber::INTEGER, $value]]);
        if ($r['a'] !== 0) {
            throw new SnmpException('ডিভাইস কমান্ড নেয়নি (SNMP ত্রুটি '.$r['a'].')। লেখার community ঠিক আছে কি না দেখুন।');
        }
    }

    public function close(): void
    {
        fclose($this->socket);
    }

    private function request(int $pdu, array $binds, int $a = 0, int $b = 0): array
    {
        $id = ++$this->id;
        $message = Ber::message($this->version, $this->community, $pdu, $id, $binds, $a, $b);
        for ($try = 0; $try <= ($pdu === Ber::SET ? 0 : self::RETRIES); $try++) {
            @fwrite($this->socket, $message);
            $end = microtime(true) + $this->timeout;
            while (($left = $end - microtime(true)) > 0) {
                $read = [$this->socket];
                $none = null;
                if (! @stream_select($read, $none, $none, (int) $left, (int) (($left - (int) $left) * 1e6))) {
                    break;
                }
                $data = @stream_socket_recvfrom($this->socket, 65535);
                if ($data === false || $data === '') { // Windows: পোর্ট বন্ধ থাকলে সাথে সাথে ব্যর্থ
                    usleep(50000);

                    continue;
                }
                try {
                    $r = Ber::parse($data);
                } catch (SnmpException) {
                    continue;
                }
                if ($r['id'] === $id && $r['pdu'] === Ber::RESPONSE) { // আগের চেষ্টার দেরিতে আসা উত্তর বাদ
                    return $r;
                }
            }
        }

        throw new SnmpUnreachable('ডিভাইস সাড়া দিচ্ছে না। IP, SNMP চালু কি না, community আর ফায়ারওয়াল দেখুন।');
    }
}
