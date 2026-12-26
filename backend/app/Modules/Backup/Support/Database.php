<?php

namespace App\Modules\Backup\Support;

use RuntimeException;

/** mysqldump / mysql চালানো; ডাটা stream হয়, কোনো এনক্রিপ্ট না করা কপি ডিস্কে পড়ে না */
class Database
{
    /**
     * এদের শুধু কাঠামো যায়, ডাটা না। ব্যাকআপ চলার সময়ের lock রিস্টোর হলে পরের ব্যাকআপ আটকে যেত,
     * আর পুরোনো লগিন সেশন ফিরিয়ে আনারও দরকার নেই। BTRC লগ অনেক বড়, সেগুলোর আলাদা আর্কাইভ আছে (logs:archive)।
     */
    private const STRUCTURE_ONLY = ['cache', 'cache_locks', 'sessions', 'nat_logs', 'syslogs'];

    /** @param  callable(string): void  $sink */
    public function dump(callable $sink): void
    {
        $live = $this->live();
        $this->dumpPart(['--routines', '--events',
            ...array_map(fn ($table) => "--ignore-table={$live}.{$table}", self::STRUCTURE_ONLY), $live], $sink);

        if ($tables = array_values(array_intersect(self::STRUCTURE_ONLY, $this->tables($live)))) {
            $this->dumpPart(['--no-data', $live, ...$tables], $sink);
        }
    }

    /** @param  callable(string): void  $sink */
    private function dumpPart(array $arguments, callable $sink): void
    {
        $tail = '';
        $command = [...$this->client('mysqldump'), '--single-transaction', '--quick', '--triggers', '--hex-blob', ...$arguments];
        $this->run($command, output: function (string $data) use ($sink, &$tail) {
            $tail = substr($tail.$data, -200);
            $sink($data);
        });
        // মাঝপথে থেমে গেলে এই লাইন থাকে না
        if (! str_contains($tail, '-- Dump completed')) {
            throw new RuntimeException('mysqldump অসম্পূর্ণ শেষ হয়েছে');
        }
    }

    /** @param  callable(callable(string): void): void  $source  যে SQL লিখবে */
    public function import(string $database, callable $source): void
    {
        $this->run([...$this->client('mysql'), $this->name($database)], input: $source);
    }

    /** @return list<list<string>> */
    public function query(string $sql, ?string $database = null): array
    {
        $out = '';
        $command = [...$this->client('mysql'), '--batch', '--skip-column-names', '-e', $sql];
        if ($database !== null) {
            $command[] = $this->name($database);
        }
        $this->run($command, output: function (string $data) use (&$out) {
            $out .= $data;
        });

        return array_map(fn ($line) => explode("\t", $line), preg_split('/\R/', trim($out), flags: PREG_SPLIT_NO_EMPTY));
    }

    public function create(string $database): void
    {
        $this->query("CREATE DATABASE IF NOT EXISTS `{$this->name($database)}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public function drop(string $database): void
    {
        if ($database === $this->connection()['database']) {
            throw new RuntimeException('চলমান ডাটাবেস মোছা যাবে না');
        }
        $this->query("DROP DATABASE IF EXISTS `{$this->name($database)}`");
    }

    /** @return list<string> */
    public function tables(string $database): array
    {
        return array_column($this->query("SELECT table_name FROM information_schema.tables WHERE table_schema = '{$this->name($database)}' AND table_type = 'BASE TABLE'"), 0);
    }

    public function live(): string
    {
        return $this->connection()['database'];
    }

    private function name(string $database): string
    {
        return preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) ? $database
            : throw new RuntimeException('ডাটাবেসের নামে শুধু ইংরেজি অক্ষর, সংখ্যা ও _ দেওয়া যাবে');
    }

    private function connection(): array
    {
        $config = config('database.connections.'.config('database.default'));
        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('ব্যাকআপ শুধু MySQL/MariaDB তে কাজ করে');
        }

        return $config;
    }

    /** @return list<string> */
    private function client(string $program): array
    {
        $db = $this->connection();
        $bin = config('backup.mysql_bin');

        return [($bin ? rtrim($bin, '/\\').'/' : '').$program,
            '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], '--default-character-set=utf8mb4'];
    }

    private function run(array $command, ?callable $output = null, ?callable $input = null): void
    {
        $errors = tmpfile();
        $env = getenv();
        if (($password = (string) $this->connection()['password']) !== '') {
            $env['MYSQL_PWD'] = $password; // কমান্ড লাইনে দিলে অন্য প্রসেস দেখতে পেত
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = @proc_open($command, [
            0 => $input ? ['pipe', 'rb'] : ['file', $null, 'r'],
            1 => $output ? ['pipe', 'wb'] : ['file', $null, 'w'],
            2 => $errors,
        ], $pipes, null, $env, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            throw new RuntimeException(basename($command[0]).' চালানো যায়নি। .env এ BACKUP_MYSQL_BIN ঠিক আছে কি না দেখুন।');
        }

        $failure = null;
        try {
            if ($input) {
                $input(function (string $data) use ($pipes) {
                    for ($sent = 0; $sent < strlen($data); $sent += $n) {
                        $n = @fwrite($pipes[0], substr($data, $sent, 65536));
                        if (! $n) {
                            throw new RuntimeException('mysql মাঝপথে থেমে গেছে');
                        }
                    }
                });
            }
            if ($output) {
                while (! feof($pipes[1])) {
                    $data = fread($pipes[1], 1048576);
                    if ($data !== false && $data !== '') {
                        $output($data);
                    }
                }
            }
        } catch (\Throwable $e) {
            $failure = $e;
            if (! $input) {
                proc_terminate($process);
            }
        }
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        $code = proc_close($process);
        rewind($errors);
        $message = trim(mb_scrub((string) stream_get_contents($errors)));

        if ($code !== 0 && ($message !== '' || ! $failure)) {
            throw new RuntimeException(mb_substr($message ?: basename($command[0])." ব্যর্থ (code {$code})", 0, 1000), 0, $failure);
        }
        if ($failure) {
            throw $failure;
        }
    }
}
