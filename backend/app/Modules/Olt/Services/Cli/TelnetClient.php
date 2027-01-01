<?php

namespace App\Modules\Olt\Services\Cli;

/**
 * OLT এর Telnet লগিন (SNMP তে যা হয় না সেই কমান্ডগুলোর জন্য)।
 * বাইরের কোনো লাইব্রেরি ছাড়া: সাধারণ সকেট, আর Telnet এর IAC আলোচনায় সবসময় "পারব না" বলা হয়।
 */
class TelnetClient implements CliSession
{
    private const IAC = "\xFF";

    /** @var resource */
    private $socket;

    private string $buffer = '';

    private function __construct($socket, private int $timeout) {}

    public static function open(string $host, int $port, int $timeout = 10): self
    {
        $socket = @fsockopen($host, $port, $code, $error, $timeout);
        if (! $socket) {
            throw new CliException("OLT এর কমান্ড লাইনে সংযোগ হয়নি ({$host}:{$port}): ".($error !== '' ? $error : 'সময় শেষ'));
        }
        stream_set_timeout($socket, $timeout);

        return new self($socket, $timeout);
    }

    /** এই লেখাগুলোর যেকোনো একটা না আসা পর্যন্ত পড়ে (বড় হাতে/ছোট হাতে এক) */
    public function until(array $needles, ?int $timeout = null): string
    {
        $end = microtime(true) + ($timeout ?? $this->timeout);
        $seen = '';
        while (microtime(true) < $end) {
            $chunk = @fread($this->socket, 4096);
            if ($chunk === false || $chunk === '') {
                if (feof($this->socket)) {
                    break;
                }
                usleep(100_000);

                continue;
            }
            $seen .= $this->negotiate($chunk);
            foreach ($needles as $needle) {
                if ($needle !== '' && mb_stripos($seen, $needle) !== false) {
                    return $seen;
                }
            }
            if (mb_strlen($seen) > 200_000) {
                break;
            }
        }

        return $seen;
    }

    public function send(string $line): void
    {
        @fwrite($this->socket, $line."\r\n");
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            @fwrite($this->socket, "exit\r\n");
            @fclose($this->socket);
        }
    }

    /**
     * Telnet এর আলোচনা (IAC DO/WILL/…): আমরা কোনো অপশন চালাই না — DO এর উত্তরে WONT, WILL এর উত্তরে DONT।
     * বাকি যা থাকে তা আসল লেখা।
     */
    private function negotiate(string $data): string
    {
        $this->buffer .= $data;
        $text = '';
        $reply = '';
        while (($i = strpos($this->buffer, self::IAC)) !== false) {
            $text .= substr($this->buffer, 0, $i);
            $rest = substr($this->buffer, $i);
            if (strlen($rest) < 3) {
                $this->buffer = $rest; // বাকিটা পরের বার

                return $text;
            }
            $command = ord($rest[1]);
            $option = $rest[2];
            $reply .= match ($command) {
                251, 252 => self::IAC."\xFE".$option, // WILL/WONT → DONT
                253, 254 => self::IAC."\xFC".$option, // DO/DONT → WONT
                default => '',
            };
            $this->buffer = substr($rest, 3);
        }
        $text .= $this->buffer;
        $this->buffer = '';
        if ($reply !== '') {
            @fwrite($this->socket, $reply);
        }

        return $text;
    }
}
