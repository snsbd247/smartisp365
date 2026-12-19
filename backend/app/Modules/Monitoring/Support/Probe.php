<?php

namespace App\Modules\Monitoring\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** সার্ভারের আসল মাপ নেওয়া (Windows ও Linux)। কোন মান খারাপ, তা HealthMonitor ঠিক করে। */
class Probe
{
    /** @return array{cpu: int, memory_total: int, memory_used: int, boot: int}  memory বাইটে, boot unix সময় */
    public function system(): array
    {
        return PHP_OS_FAMILY === 'Windows' ? $this->windows() : $this->linux();
    }

    /** @return array<string, array{used: int, total: int}>  অ্যাপ, ব্যাকআপ ও ডাটাবেস যে ডিস্কগুলোতে */
    public function disks(): array
    {
        $paths = [base_path(), $this->existing(config('backup.path'))];
        $db = config('database.connections.'.config('database.default'));
        if (in_array($db['host'] ?? null, ['127.0.0.1', 'localhost'], true)) {
            $paths[] = DB::selectOne('SELECT @@datadir AS dir')->dir;
        }

        $disks = [];
        foreach ($paths as $path) {
            $total = @disk_total_space($path);
            if (! $total) {
                continue; // যেমন Linux এ MySQL এর ফোল্ডার দেখার অনুমতি নেই
            }
            $name = PHP_OS_FAMILY === 'Windows' ? strtoupper(substr(realpath($path), 0, 2)) : 'dev-'.stat($path)['dev'];
            $disks[$name] ??= ['used' => (int) ($total - disk_free_space($path)), 'total' => (int) $total];
        }

        return $disks;
    }

    /** @return array{used: int, max: int} */
    public function connections(): array
    {
        return [
            'used' => (int) DB::selectOne("SHOW GLOBAL STATUS LIKE 'Threads_connected'")->Value,
            'max' => (int) DB::selectOne('SELECT @@max_connections AS n')->n,
        ];
    }

    /** সার্ভারের ঘড়ি আসল সময় থেকে কত সেকেন্ড পিছিয়ে (+) বা এগিয়ে (-); জানা না গেলে null */
    public function clockOffset(): ?float
    {
        foreach (config('monitoring.ntp_servers') as $host) {
            $socket = @fsockopen('udp://'.$host, 123, timeout: 3);
            if (! $socket) {
                continue;
            }
            stream_set_timeout($socket, 3);
            $sent = microtime(true);
            fwrite($socket, "\x23".str_repeat("\0", 47)); // SNTP v4 client
            $reply = fread($socket, 48);
            $received = microtime(true);
            fclose($socket);
            if (strlen((string) $reply) !== 48) {
                continue;
            }
            $words = unpack('N12', $reply);
            $time = fn (int $i) => $words[$i] - 2208988800 + $words[$i + 1] / 4294967296;
            if ($words[11] === 0) {
                continue;
            }

            return (($time(9) - $sent) + ($time(11) - $received)) / 2;
        }

        return null;
    }

    public function internet(): bool
    {
        foreach (config('monitoring.internet_hosts') as $host) {
            if ($socket = @fsockopen($host, 443, timeout: 4)) {
                fclose($socket);

                return true;
            }
        }

        return false;
    }

    /** ওয়েব সার্ভার দিয়ে অ্যাপ খুলে দেখা; মিলিসেকেন্ড ফেরত দেয় */
    public function web(): int
    {
        $start = microtime(true);
        $status = Http::timeout(15)->get(rtrim(config('app.url'), '/').'/up')->status();
        if ($status !== 200) {
            throw new RuntimeException("HTTP {$status}");
        }

        return (int) round((microtime(true) - $start) * 1000);
    }

    private function windows(): array
    {
        $script = '$o = Get-CimInstance Win32_OperatingSystem;'
            .'$c = (Get-CimInstance Win32_Processor | Measure-Object LoadPercentage -Average).Average;'
            .'@{cpu=[int]$c; total=$o.TotalVisibleMemorySize; free=$o.FreePhysicalMemory;'
            .'boot=[DateTimeOffset]::new($o.LastBootUpTime).ToUnixTimeSeconds()} | ConvertTo-Json -Compress';
        $data = json_decode(Process::timeout(30)->run(['powershell', '-NoProfile', '-NonInteractive', '-Command', $script])->throw()->output(), true);
        if (empty($data['total'])) {
            throw new RuntimeException('Windows এর তথ্য পড়া যায়নি');
        }

        return [
            'cpu' => (int) $data['cpu'], 'boot' => (int) $data['boot'],
            'memory_total' => $data['total'] * 1024, 'memory_used' => ($data['total'] - $data['free']) * 1024,
        ];
    }

    private function linux(): array
    {
        preg_match_all('/^(\w+):\s+(\d+)/m', file_get_contents('/proc/meminfo'), $m);
        $memory = array_combine($m[1], $m[2]);
        $cores = max(1, preg_match_all('/^processor/m', file_get_contents('/proc/cpuinfo')));

        return [
            'cpu' => min(100, (int) round(sys_getloadavg()[0] / $cores * 100)),
            'boot' => time() - (int) file_get_contents('/proc/uptime'),
            'memory_total' => $memory['MemTotal'] * 1024,
            'memory_used' => ($memory['MemTotal'] - $memory['MemAvailable']) * 1024,
        ];
    }

    private function existing(string $path): string
    {
        while (! is_dir($path) && dirname($path) !== $path) {
            $path = dirname($path);
        }

        return $path;
    }
}
