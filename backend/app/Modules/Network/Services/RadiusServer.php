<?php

namespace App\Modules\Network\Services;

/** FreeRADIUS চালু আছে কি না: Status-Server (RFC 5997) পাঠিয়ে উত্তর দেখা */
class RadiusServer
{
    public function installed(): bool
    {
        return (string) config('services.radius.secret') !== '';
    }

    public function alive(int $timeout = 3): bool
    {
        $secret = (string) config('services.radius.secret');
        $host = config('services.radius.host');
        $port = (int) config('services.radius.port');
        $socket = $secret === '' ? false : @stream_socket_client("udp://{$host}:{$port}", $code, $error, $timeout);
        if (! $socket) {
            return false;
        }
        stream_set_timeout($socket, $timeout);
        $packet = self::statusPacket($secret, random_int(0, 255), random_bytes(16));
        @fwrite($socket, $packet);
        $answer = (string) @fread($socket, 4096);
        fclose($socket);

        // উত্তর সত্যিই ওই সার্ভারের কি না: MD5(code+id+length+আমাদের authenticator+attributes+secret)
        return strlen($answer) >= 20 && in_array(ord($answer[0]), [2, 5], true) && $answer[1] === $packet[1]
            && hash_equals(md5(substr($answer, 0, 4).substr($packet, 4, 16).substr($answer, 20).$secret, true), substr($answer, 4, 16));
    }

    public static function statusPacket(string $secret, int $id, string $authenticator): string
    {
        $build = fn (string $mac) => pack('CCn', 12, $id, 38).$authenticator.pack('CC', 80, 18).$mac;

        return $build(hash_hmac('md5', $build(str_repeat("\0", 16)), $secret, true));
    }
}
