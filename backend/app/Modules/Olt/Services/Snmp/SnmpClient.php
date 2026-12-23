<?php

namespace App\Modules\Olt\Services\Snmp;

/**
 * একটা ডিভাইসের সাথে SNMP। টেস্টে এর জায়গায় মেমোরির নকল ডিভাইস বসে।
 * OID এর শুরুতে ডট নেই; মান int (সংখ্যা, কাউন্টার, সময়) অথবা string (কাঁচা বাইট, IP, OID)।
 */
interface SnmpClient
{
    /**
     * @param  list<string>  $oids
     * @return array<string, int|string|null> না থাকলে null
     *
     * @throws SnmpException
     */
    public function get(array $oids): array;

    /**
     * একটা শাখার সব মান। সীমা পার হলে যতটুকু পাওয়া গেছে।
     *
     * @return array<string, int|string>
     *
     * @throws SnmpException
     */
    public function walk(string $oid, int $limit = 100000, ?float $seconds = null): array;

    /** @throws SnmpException */
    public function setInteger(string $oid, int $value): void;

    public function close(): void;
}
