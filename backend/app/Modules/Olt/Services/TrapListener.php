<?php

namespace App\Modules\Olt\Services;

use App\Modules\Olt\Jobs\PollDevice;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\Snmp\Ber;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Support\Facades\Cache;

/**
 * ডিভাইসের পাঠানো খবর (SNMP Trap) শোনা। ব্র্যান্ড অনুযায়ী খবরের লেখা আলাদা, তাই ভেতরের মানে ধরা হয় না:
 * তালিকার কোনো ডিভাইস কিছু পাঠালেই সেটা সাথে সাথে পড়া হয়, বাকিটা (অ্যালার্ট, ONU এর অবস্থা) আগের নিয়মেই।
 */
class TrapListener
{
    /** একটানা খবর এলেও ডিভাইস এর চেয়ে ঘন ঘন পড়া হয় না */
    public const GAP_SECONDS = 60;

    /** এতক্ষণ পর নিজে থামে, Supervisor বা Task Scheduler আবার চালু করে */
    private const LIFE_SECONDS = 6 * 3600;

    private const RELOAD_SECONDS = 30;

    /** @var array<string, int> ঠিকানা => ডিভাইস */
    private array $devices = [];

    /** @var array<int, true> খবর এসেছে, এখনো পড়তে দেওয়া হয়নি */
    private array $waiting = [];

    /** @return bool false = পোর্ট ব্যস্ত */
    public function listen(string $host, int $port, ?int $seconds = null): bool
    {
        $socket = @stream_socket_server("udp://{$host}:{$port}", $code, $error, STREAM_SERVER_BIND);
        if (! $socket) {
            return false;
        }
        stream_set_blocking($socket, false);
        $end = time() + ($seconds ?? self::LIFE_SECONDS);
        $reload = 0;
        while (time() < $end) {
            if (time() >= $reload) {
                $this->reload();
                $reload = time() + self::RELOAD_SECONDS;
                if (! OltSettings::get('traps') || (int) OltSettings::get('trap_port') !== $port) {
                    break; // সেটিংস বদলেছে
                }
            }
            $ready = [$socket];
            $none = null;
            if (@stream_select($ready, $none, $none, 1)) {
                for ($i = 0; $i < 500 && ($packet = @stream_socket_recvfrom($socket, 65535, 0, $peer)) !== false && $packet !== ''; $i++) {
                    if ($reply = $this->receive($packet, trim(substr($peer, 0, strrpos($peer, ':')), '[]'))) {
                        @stream_socket_sendto($socket, $reply, 0, $peer);
                    }
                }
            }
            $this->dispatch();
        }
        $this->dispatch();
        fclose($socket);

        return true;
    }

    public function reload(): void
    {
        $this->devices = [];
        foreach (NetworkDevice::withoutGlobalScopes()->withoutTrashed()->where('is_active', true)->get(['id', 'host']) as $device) {
            $ip = filter_var($device->host, FILTER_VALIDATE_IP) ? $device->host : gethostbyname($device->host);
            $this->devices[$ip] = $device->id;
        }
    }

    /** @return ?string INFORM হলে "পেয়েছি" জবাব (না দিলে ডিভাইস বারবার পাঠায়) */
    public function receive(string $packet, string $from): ?string
    {
        $id = $this->devices[$from] ?? null;
        if (! $id || ord($packet[0]) !== Ber::SEQUENCE) { // তালিকার বাইরে, বা SNMP নয়
            return null;
        }
        $this->waiting[$id] = true;
        if (Cache::add("olt.trap.seen.{$id}", 1, 10)) {
            NetworkDevice::withoutGlobalScopes()->whereKey($id)->toBase()->update(['last_trap_at' => now()]);
        }
        try {
            $r = Ber::parse($packet);
        } catch (SnmpException) { // v1 এর Trap ও v3: গঠন আলাদা, জবাব লাগে না
            return null;
        }

        return $r['pdu'] === Ber::INFORM ? Ber::message($r['version'], $r['community'], Ber::RESPONSE, $r['id'], $r['binds']) : null;
    }

    /** একটু অপেক্ষার পর পড়া, কারণ অনেক খবর একসাথে আসে */
    public function dispatch(): void
    {
        foreach (array_keys($this->waiting) as $id) {
            if (Cache::add("olt.trap.poll.{$id}", 1, self::GAP_SECONDS)) {
                unset($this->waiting[$id]);
                PollDevice::dispatch($id, true)->delay(now()->addSeconds(5));
            }
        }
    }
}
