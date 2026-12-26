<?php

namespace App\Modules\Btrc\Support;

/** IPv4 এর ছোট কাজ */
final class Ip
{
    public static function toInt(string $ip): int
    {
        return (int) ip2long($ip);
    }

    /** ঘরের ভেতরের ঠিকানা (RFC 1918 ও CGNAT 100.64.0.0/10) */
    public static function isPrivate(string $ip): bool
    {
        $n = ip2long($ip);
        if ($n === false) {
            return false;
        }
        foreach ([['10.0.0.0', 8], ['172.16.0.0', 12], ['192.168.0.0', 16], ['100.64.0.0', 10]] as [$net, $bits]) {
            if (($n >> (32 - $bits)) === (ip2long($net) >> (32 - $bits))) {
                return true;
            }
        }

        return false;
    }
}
