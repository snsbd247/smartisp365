<?php

namespace App\Modules\Backup\Support;

use RuntimeException;

/**
 * AES-256-CBC, stream করে (বড় ফাইলেও মেমরি কম লাগে)। ফরম্যাট `openssl enc` এর সাথে হুবহু মেলে,
 * তাই অ্যাপ ছাড়াই যেকোনো কম্পিউটারে ব্যাকআপ খোলা যায় (deploy/backup/README.md):
 *   openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -in FILE.enc -out FILE -pass file:key.txt
 * অক্ষত আছে কি না দেখা হয় backups.sha256 দিয়ে।
 */
final class Cipher
{
    public const ITERATIONS = 200000;

    private const METHOD = 'aes-256-cbc';
    private const CHUNK = 1048576; // 16 এর গুণিতক হতে হবে

    /** @var resource */
    private $file;

    private string $buffer = '';

    private function __construct(string $path, private string $key, private string $iv, string $header)
    {
        $this->file = fopen($path, 'wb') ?: throw new RuntimeException("ফাইল লেখা যাচ্ছে না: {$path}");
        $this->put($header);
    }

    /** এনক্রিপ্টেড ফাইল লেখা শুরু: write() … finish() */
    public static function writer(string $path, string $passphrase): self
    {
        $salt = random_bytes(8);
        [$key, $iv] = self::derive($passphrase, $salt);

        return new self($path, $key, $iv, 'Salted__'.$salt);
    }

    public function write(string $data): void
    {
        $this->buffer .= $data;
        $length = strlen($this->buffer) - strlen($this->buffer) % 16;
        if ($length < self::CHUNK) {
            return;
        }
        $this->put($this->block(substr($this->buffer, 0, $length), OPENSSL_ZERO_PADDING));
        $this->buffer = substr($this->buffer, $length);
    }

    public function finish(): void
    {
        $this->put($this->block($this->buffer, 0)); // শেষ ব্লকে PKCS#7 padding
        if (! fflush($this->file) || ! fclose($this->file)) {
            throw new RuntimeException('ব্যাকআপ ফাইল লেখা শেষ করা যায়নি (ডিস্ক পূর্ণ?)');
        }
    }

    /** খুলে প্রতিটি অংশ $sink(string) এ দেয় */
    public static function decrypt(string $path, string $passphrase, callable $sink): void
    {
        $in = @fopen($path, 'rb') ?: throw new RuntimeException("ফাইল খোলা যাচ্ছে না: {$path}");
        try {
            $header = fread($in, 16);
            if (strlen($header) !== 16 || ! str_starts_with($header, 'Salted__')) {
                throw new RuntimeException('এটি Smart ISP 365 এর ব্যাকআপ ফাইল নয়');
            }
            [$key, $iv] = self::derive($passphrase, substr($header, 8));

            $chunk = self::read($in);
            do {
                $next = self::read($in);
                $flags = OPENSSL_RAW_DATA | ($next === '' ? 0 : OPENSSL_ZERO_PADDING);
                $plain = openssl_decrypt($chunk, self::METHOD, $key, $flags, $iv);
                if ($plain === false) {
                    throw new RuntimeException('Encryption key ভুল, অথবা ফাইলটি নষ্ট');
                }
                $iv = substr($chunk, -16);
                $sink($plain);
                $chunk = $next;
            } while ($chunk !== '');
        } finally {
            fclose($in);
        }
    }

    /** @return array{string, string} */
    private static function derive(string $passphrase, string $salt): array
    {
        $bytes = hash_pbkdf2('sha256', $passphrase, $salt, self::ITERATIONS, 48, true);

        return [substr($bytes, 0, 32), substr($bytes, 32)];
    }

    /** @param  resource  $in */
    private static function read($in): string
    {
        $data = '';
        while (strlen($data) < self::CHUNK && ! feof($in)) {
            $data .= fread($in, self::CHUNK - strlen($data));
        }

        return $data;
    }

    private function block(string $plain, int $padding): string
    {
        $encrypted = openssl_encrypt($plain, self::METHOD, $this->key, OPENSSL_RAW_DATA | $padding, $this->iv);
        if ($encrypted === false) {
            throw new RuntimeException('Encryption ব্যর্থ হয়েছে');
        }
        $this->iv = substr($encrypted, -16);

        return $encrypted;
    }

    private function put(string $bytes): void
    {
        if (fwrite($this->file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('ব্যাকআপ ফাইল লেখা যাচ্ছে না (ডিস্ক পূর্ণ?)');
        }
    }
}
