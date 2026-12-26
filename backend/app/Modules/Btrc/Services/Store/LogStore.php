<?php

namespace App\Modules\Btrc\Services\Store;

use Illuminate\Support\Carbon;

/**
 * NAT ও syslog কোথায় থাকে। NAT এর সারি: started_at, ended_at (null হতে পারে), log_source_id, proto,
 * src_ip, src_port, nat_ip, nat_port, dst_ip, dst_port — IP সব সময় সংখ্যায় (ip2long)।
 */
interface LogStore
{
    /** সংযোগ আছে কি না; না থাকলে exception */
    public function ping(): void;

    /** @param list<array> $rows */
    public function insertNat(array $rows): void;

    /** @param list<array{logged_at: string, log_source_id: int, severity: int, topics: ?string, message: string}> $rows */
    public function insertSyslog(array $rows): void;

    /**
     * এই সময়ে চালু থাকা NAT; নতুনটা আগে।
     *
     * @param  array{nat_ip?: int, nat_port?: int, src_ip?: int, proto?: int, dst_ip?: int}  $where
     * @return list<array>
     */
    public function nat(array $where, Carbon $from, Carbon $to, int $limit): array;

    /**
     * @param  array{log_source_id?: int, search?: string, severity?: int}  $where
     * @return list<array>
     */
    public function syslog(array $where, Carbon $from, Carbon $to, int $limit): array;

    /** এক দিনের সব সারি, একটা একটা করে (আর্কাইভের জন্য) */
    public function day(string $type, Carbon $date): iterable;

    public function deleteDay(string $type, Carbon $date): void;

    /** সবচেয়ে পুরোনো দিন */
    public function oldest(string $type): ?Carbon;

    /** @return array{rows: int, bytes: ?int} */
    public function size(string $type): array;
}
