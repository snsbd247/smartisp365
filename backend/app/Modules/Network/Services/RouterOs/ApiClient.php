<?php

namespace App\Modules\Network\Services\RouterOs;

/**
 * MikroTik RouterOS API (port 8728, SSL 8729)। বার্তা = কয়েকটা "শব্দ" (দৈর্ঘ্য + লেখা), খালি শব্দে শেষ।
 * লগিন: v6.43+ ও v7 এ সরাসরি; পুরোনো ভার্সনে challenge (MD5)।
 */
final class ApiClient implements RouterClient
{
    /** @var resource|null */
    private $socket;

    public function __construct(string $host, int $port, bool $ssl, string $username, string $password, private int $timeout = 10)
    {
        // রাউটারের সার্টিফিকেট সাধারণত নিজের বানানো, তাই যাচাই করা হয় না; SSL এখানে শুধু পথে পাসওয়ার্ড ঢাকার জন্য
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
        $address = str_contains($host, ':') ? "[{$host}]" : $host;
        $socket = @stream_socket_client(($ssl ? 'ssl' : 'tcp')."://{$address}:{$port}", $code, $error, min(5, $timeout), STREAM_CLIENT_CONNECT, $context);
        if (! $socket) {
            throw new RouterUnreachable("রাউটারে সংযোগ হয়নি ({$host}:{$port})");
        }
        $this->socket = $socket;
        stream_set_timeout($this->socket, $timeout);
        try {
            $this->login($username, $password);
        } catch (RouterUnreachable $e) {
            throw $e;
        } catch (RouterException $e) {
            $this->close();
            throw new RouterUnreachable('রাউটার লগিন নেয়নি: ইউজারনেম, পাসওয়ার্ড ও API অনুমতি দেখুন');
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
        $this->socket = null;
    }

    public function run(string $command, array $attrs = [], array $where = []): array
    {
        $words = [$command];
        foreach ($attrs as $name => $value) {
            if ($value !== null) {
                $words[] = "={$name}=".(is_bool($value) ? ($value ? 'yes' : 'no') : $value);
            }
        }
        foreach ($where as $name => $value) {
            $words[] = "?{$name}={$value}";
        }
        $this->write($words);

        $rows = [];
        $trap = null;
        while (true) {
            $sentence = $this->read();
            $type = array_shift($sentence);
            if ($type === '!fatal') {
                $this->close();
                throw new RouterUnreachable('রাউটার সংযোগ কেটে দিয়েছে: '.implode(' ', $sentence));
            }
            $row = self::parse($sentence);
            if ($type === '!re') {
                $rows[] = $row;
            } elseif ($type === '!trap') {
                $trap ??= $row['message'] ?? 'unknown error';
            } elseif ($type === '!done') {
                if ($trap !== null) {
                    throw new RouterException($trap);
                }

                return isset($row['ret']) ? [...$rows, $row] : $rows;
            } // !empty (v7.18+): কোনো সারি নেই, এরপর !done আসে
        }
    }

    private function login(string $username, string $password): void
    {
        $reply = $this->run('/login', ['name' => $username, 'password' => $password]);
        if ($challenge = $reply[0]['ret'] ?? null) { // v6.43 এর আগে
            $this->run('/login', ['name' => $username, 'response' => '00'.md5("\0".$password.pack('H*', $challenge))]);
        }
    }

    /** @param  list<string>  $words */
    private static function parse(array $words): array
    {
        $row = [];
        foreach ($words as $word) {
            if (($word[0] ?? '') === '=') {
                [$name, $value] = explode('=', substr($word, 1), 2) + [1 => ''];
                $row[$name] = $value;
            }
        }

        return $row;
    }

    /** @param  list<string>  $words */
    private function write(array $words): void
    {
        if (! is_resource($this->socket)) {
            throw new RouterUnreachable('রাউটারের সংযোগ বন্ধ');
        }
        $data = '';
        foreach ($words as $word) {
            $data .= self::length(strlen($word)).$word;
        }
        $data .= "\0";
        for ($sent = 0; $sent < strlen($data); $sent += $n) {
            $n = @fwrite($this->socket, substr($data, $sent));
            if (! $n) {
                $this->close();
                throw new RouterUnreachable('রাউটারে পাঠানো যায়নি');
            }
        }
    }

    /** @return list<string> */
    private function read(): array
    {
        $words = [];
        while (true) {
            $length = $this->readLength();
            if ($length === 0) {
                if ($words) {
                    return $words;
                }

                continue;
            }
            $words[] = $this->bytes($length);
        }
    }

    private function bytes(int $count): string
    {
        $data = '';
        while (($left = $count - strlen($data)) > 0) {
            $chunk = is_resource($this->socket) ? @fread($this->socket, min($left, 65536)) : false;
            if ($chunk === false || $chunk === '') {
                $late = is_resource($this->socket) && stream_get_meta_data($this->socket)['timed_out'];
                $this->close();
                throw new RouterUnreachable($late ? "রাউটার {$this->timeout} সেকেন্ডে উত্তর দেয়নি" : 'রাউটারের সংযোগ কেটে গেছে');
            }
            $data .= $chunk;
        }

        return $data;
    }

    /** শব্দের দৈর্ঘ্য ১–৫ বাইটে */
    public static function length(int $n): string
    {
        return match (true) {
            $n < 0x80 => chr($n),
            $n < 0x4000 => pack('n', $n | 0x8000),
            $n < 0x200000 => substr(pack('N', $n | 0xC00000), 1),
            $n < 0x10000000 => pack('N', $n | 0xE0000000),
            default => "\xF0".pack('N', $n),
        };
    }

    private function readLength(): int
    {
        $first = ord($this->bytes(1));
        [$extra, $value] = match (true) {
            $first < 0x80 => [0, $first],
            $first < 0xC0 => [1, $first & 0x3F],
            $first < 0xE0 => [2, $first & 0x1F],
            $first < 0xF0 => [3, $first & 0x0F],
            default => [4, 0],
        };
        foreach ($extra ? str_split($this->bytes($extra)) : [] as $byte) {
            $value = ($value << 8) | ord($byte);
        }

        return $value;
    }
}
