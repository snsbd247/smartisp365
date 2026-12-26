<?php

namespace App\Modules\Olt\Services\Snmp;

/**
 * SNMP v3 এর নিরাপত্তা (USM, RFC 3414 ও 3826): ইউজার, পাসওয়ার্ড দিয়ে স্বাক্ষর, দরকার হলে এনক্রিপশন।
 * প্রথম উত্তরে ডিভাইস নিজের পরিচয় (engine ID) ও ঘড়ি জানায়; সেগুলো ছাড়া অনুরোধ নেয় না।
 */
final class Usm
{
    /** কোড => [hash, স্বাক্ষরের বাইট] */
    public const AUTH = ['md5' => ['md5', 12], 'sha' => ['sha1', 12], 'sha256' => ['sha256', 24]];

    public const PRIV = ['des', 'aes'];

    /** ডিভাইস অনুরোধ না নিলে কারণ (1.3.6.1.6.3.15.1.1.N.0) */
    private const REASONS = [
        1 => 'ডিভাইসের ইউজারে এই নিরাপত্তা (auth/privacy) চালু নেই',
        3 => 'এই নামে SNMP v3 ইউজার ডিভাইসে নেই',
        5 => 'auth পাসওয়ার্ড বা ধরন মেলেনি',
        6 => 'privacy পাসওয়ার্ড বা ধরন মেলেনি',
    ];

    public string $engine = '';

    public int $boots = 0;

    private int $time = 0;

    private float $syncedAt = 0;

    private int $salt;

    /** @var array<string, string> পাসওয়ার্ড থেকে key বানানো ধীর, তাই একবারই */
    private array $keys = [];

    /** @param  array{user: string, auth?: ?string, auth_key?: ?string, priv?: ?string, priv_key?: ?string}  $config */
    public function __construct(private array $config)
    {
        $this->salt = random_int(0, PHP_INT_MAX >> 8);
    }

    public function ready(): bool
    {
        return $this->engine !== '';
    }

    /** ডিভাইসের পরিচয় ও ঘড়ি (নকল ডিভাইসও এটা দিয়ে নিজেরটা বসায়) */
    public function sync(string $engine, int $boots, int $time): void
    {
        [$this->engine, $this->boots, $this->time, $this->syncedAt] = [$engine, $boots, $time, microtime(true)];
    }

    public function time(): int
    {
        return $this->time + (int) (microtime(true) - $this->syncedAt);
    }

    /** "আমি কে" জানতে চাওয়ার খালি বার্তা */
    public function discover(int $id): string
    {
        return $this->seal($id, 0x04, '', 0, 0, '', '', '', self::scoped('', Ber::pdu(Ber::GET, $id, [])));
    }

    /** @param  bool  $reply  উত্তর হলে (নকল ডিভাইস) report চাওয়া হয় না */
    public function wrap(int $id, string $pdu, bool $reply = false): string
    {
        $auth = self::AUTH[$this->config['auth'] ?? ''] ?? null;
        $priv = $auth && in_array($this->config['priv'] ?? null, self::PRIV, true);
        $data = self::scoped($this->engine, $pdu);
        $time = $this->time();
        $params = '';
        if ($priv) {
            [$cipher, $params] = $this->encrypt($data, $time);
            $data = Ber::tlv(Ber::STRING, $cipher);
        }
        $message = $this->seal($id, ($auth ? 1 : 0) | ($priv ? 2 : 0) | ($reply ? 0 : 4), $this->engine, $this->boots, $time, $this->config['user'], $auth ? str_repeat("\0", $auth[1]) : '', $params, $data);
        if ($auth) { // স্বাক্ষরের জায়গা: পেছনে শুধু privacy র ঘর আর মূল অংশ
            $at = strlen($message) - strlen($data) - strlen(Ber::tlv(Ber::STRING, $params)) - $auth[1];
            $message = substr_replace($message, $this->sign($message), $at, $auth[1]);
        }

        return $message;
    }

    /**
     * @return array{msg_id: int, flags: int, engine: string, boots: int, time: int, user: string, pdu: int, id: int, a: int, b: int, binds: list<array{0: string, 1: int, 2: int|string|null}>}
     *
     * @throws SnmpException স্বাক্ষর না মিললে বা খোলা না গেলেও
     */
    public function open(string $message): array
    {
        $at = 0;
        [, $body] = Ber::read($message, $at, Ber::SEQUENCE);
        $at -= strlen($body); // এখান থেকে সব অবস্থান পুরো বার্তার
        [, $version] = Ber::read($message, $at, Ber::INTEGER);
        [, $header] = Ber::read($message, $at, Ber::SEQUENCE);
        [, $security] = Ber::read($message, $at, Ber::STRING);
        $dataAt = $at;
        if (Ber::int($version) !== 3) {
            throw new SnmpException('SNMP v3 উত্তর নয়');
        }
        $h = 0;
        [, $msgId] = Ber::read($header, $h, Ber::INTEGER);
        Ber::read($header, $h, Ber::INTEGER);
        [, $flags] = Ber::read($header, $h, Ber::STRING);
        $flags = ord($flags[0] ?? "\0");

        $s = 0;
        [, $security] = Ber::read($security, $s, Ber::SEQUENCE);
        $s = 0;
        [, $engine] = Ber::read($security, $s, Ber::STRING);
        [, $boots] = Ber::read($security, $s, Ber::INTEGER);
        [, $time] = Ber::read($security, $s, Ber::INTEGER);
        [, $user] = Ber::read($security, $s, Ber::STRING);
        [, $signature] = Ber::read($security, $s, Ber::STRING);
        $signatureAt = $dataAt - strlen($security) + $s - strlen($signature);
        [, $params] = Ber::read($security, $s, Ber::STRING);
        [$boots, $time] = [Ber::int($boots), Ber::int($time)];

        if ($flags & 1) {
            $length = self::AUTH[$this->config['auth'] ?? ''][1] ?? 0;
            if (strlen($signature) !== $length || $length === 0 || $engine !== $this->engine
                || ! hash_equals($this->sign(substr_replace($message, str_repeat("\0", $length), $signatureAt, $length)), $signature)) {
                throw new SnmpException('SNMP v3 উত্তরের স্বাক্ষর মেলেনি');
            }
        }
        if ($flags & 2) {
            $at = $dataAt;
            [, $cipher] = Ber::read($message, $at, Ber::STRING);
            $scoped = $this->decrypt($cipher, $params, $boots, $time);
        } else {
            $scoped = substr($message, $dataAt);
        }
        $at = 0;
        [, $scoped] = Ber::read($scoped, $at, Ber::SEQUENCE);
        $at = 0;
        Ber::read($scoped, $at, Ber::STRING);
        Ber::read($scoped, $at, Ber::STRING);

        return ['msg_id' => Ber::int($msgId), 'flags' => $flags, 'engine' => $engine, 'boots' => $boots, 'time' => $time, 'user' => $user] + Ber::parsePdu($scoped, $at);
    }

    /** ডিভাইস "report" দিলে: পরিচয় বা ঘড়ি জানালে শিখে নেয়, না হলে কারণসহ থামে */
    public function learn(array $report): void
    {
        $reason = (int) (explode('.', $report['binds'][0][0] ?? '')[9] ?? 0);
        if (isset(self::REASONS[$reason])) {
            throw new SnmpException('ডিভাইস সাড়া দিয়েছে, কিন্তু ঢুকতে দেয়নি: '.self::REASONS[$reason]);
        }
        if ($report['engine'] !== $this->engine) {
            $this->keys = [];
        }
        $this->sync($report['engine'], $report['boots'], $report['time']);
    }

    /** RFC 3414 A.2: পাসওয়ার্ড → ওই ডিভাইসের নিজস্ব key */
    public static function key(string $hash, string $password, string $engine): string
    {
        $ku = hash($hash, substr(str_repeat($password, intdiv(1048576, max(1, strlen($password))) + 1), 0, 1048576), true);

        return hash($hash, $ku.$engine.$ku, true);
    }

    private function localKey(string $password): string
    {
        return $this->keys[$password] ??= self::key(self::AUTH[$this->config['auth']][0], $password, $this->engine);
    }

    private function sign(string $message): string
    {
        [$hash, $length] = self::AUTH[$this->config['auth']];

        return substr(hash_hmac($hash, $message, $this->localKey((string) $this->config['auth_key']), true), 0, $length);
    }

    /** @return array{0: string, 1: string} এনক্রিপ্ট করা অংশ, আর খোলার জন্য যা সাথে যায় */
    private function encrypt(string $data, int $time): array
    {
        $this->salt++;
        if ($this->config['priv'] === 'aes') {
            $salt = pack('J', $this->salt);

            return [$this->cipher('openssl_encrypt', $data, $salt, $this->boots, $time), $salt];
        }
        $salt = pack('NN', $this->boots, $this->salt & 0xFFFFFFFF);

        return [$this->cipher('openssl_encrypt', $data.str_repeat("\0", (8 - strlen($data) % 8) % 8), $salt, $this->boots, $time), $salt];
    }

    private function decrypt(string $data, string $salt, int $boots, int $time): string
    {
        if (strlen($salt) !== 8 || ! in_array($this->config['priv'] ?? null, self::PRIV, true)) {
            throw new SnmpException('SNMP v3 উত্তর খোলা যায়নি');
        }

        return $this->cipher('openssl_decrypt', $data, $salt, $boots, $time);
    }

    private function cipher(string $do, string $data, string $salt, int $boots, int $time): string
    {
        $key = $this->localKey((string) $this->config['priv_key']);
        // নতুন OpenSSL এ একক DES নেই; তিনটা key একই হলে 3DES আর DES একই ফল দেয়
        $out = $this->config['priv'] === 'aes'
            ? $do($data, 'aes-128-cfb', substr($key, 0, 16), OPENSSL_RAW_DATA, pack('NN', $boots, $time).$salt)
            : $do($data, 'des-ede3-cbc', str_repeat(substr($key, 0, 8), 3), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr($key, 8, 8) ^ $salt);

        return $out === false ? throw new SnmpException('SNMP v3 উত্তর খোলা যায়নি') : $out;
    }

    private static function scoped(string $engine, string $pdu): string
    {
        return Ber::tlv(Ber::SEQUENCE, Ber::tlv(Ber::STRING, $engine).Ber::tlv(Ber::STRING, '').$pdu);
    }

    private function seal(int $id, int $flags, string $engine, int $boots, int $time, string $user, string $signature, string $params, string $data): string
    {
        $header = Ber::value(Ber::INTEGER, $id).Ber::value(Ber::INTEGER, 65507).Ber::tlv(Ber::STRING, chr($flags)).Ber::value(Ber::INTEGER, 3);
        $security = Ber::tlv(Ber::STRING, $engine).Ber::value(Ber::INTEGER, $boots).Ber::value(Ber::INTEGER, $time)
            .Ber::tlv(Ber::STRING, $user).Ber::tlv(Ber::STRING, $signature).Ber::tlv(Ber::STRING, $params);

        return Ber::tlv(Ber::SEQUENCE, Ber::value(Ber::INTEGER, 3).Ber::tlv(Ber::SEQUENCE, $header).Ber::tlv(Ber::STRING, Ber::tlv(Ber::SEQUENCE, $security)).$data);
    }
}
