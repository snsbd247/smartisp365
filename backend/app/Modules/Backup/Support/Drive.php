<?php

namespace App\Modules\Backup\Support;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/** rclone দিয়ে Google Drive। সংযোগ: `php artisan backup:connect-drive` */
class Drive
{
    public function connected(): bool
    {
        return is_file(config('backup.rclone.config'));
    }

    /** আপলোড করে দুই পাশের MD5 মেলায়; রিমোটের পাথ ফেরত দেয় */
    public function upload(string $file, string $path): string
    {
        $this->run(['copyto', $file, $this->remote($path)]);

        $remote = strtok($this->run(['md5sum', $this->remote($path)]), " \n");
        if ($remote !== md5_file($file)) {
            throw new RuntimeException('Drive এ যাওয়া ফাইলের checksum মেলেনি');
        }

        return $path;
    }

    public function download(string $path, string $file): void
    {
        $this->run(['copyto', $this->remote($path), $file]);
    }

    public function delete(string $path): void
    {
        // Trash এ না রেখে একেবারে মোছা, না হলে Drive এর জায়গা খালি হয় না
        $this->run(['deletefile', '--drive-use-trash=false', $this->remote($path)]);
    }

    /** @return array{total: ?int, used: ?int, free: ?int} */
    public function usage(): array
    {
        $about = json_decode($this->run(['about', '--json', strtok(config('backup.rclone.remote'), ':').':']), true);

        return ['total' => $about['total'] ?? null, 'used' => $about['used'] ?? null, 'free' => $about['free'] ?? null];
    }

    /** ব্রাউজারে Google লগিন খুলে অনুমতি নেয়। scope drive.file = শুধু এই অ্যাপের বানানো ফাইল দেখতে পারে। */
    public function connect(callable $output): void
    {
        $name = strtok(config('backup.rclone.remote'), ':');
        $this->run(['config', 'create', $name, 'drive', 'scope=drive.file'], 600, $output);
        $this->run(['mkdir', config('backup.rclone.remote')]);
    }

    private function remote(string $path): string
    {
        return rtrim(config('backup.rclone.remote'), '/').'/'.$path;
    }

    private function run(array $arguments, int $timeout = 7200, ?callable $output = null): string
    {
        $result = Process::timeout($timeout)->run(
            [config('backup.rclone.binary'), '--config', config('backup.rclone.config'), '--retries', '3', ...$arguments],
            $output,
        );
        if ($result->failed()) {
            throw new RuntimeException('Drive: '.mb_substr(trim(mb_scrub($result->errorOutput() ?: $result->output())), -800));
        }

        return $result->output();
    }
}
