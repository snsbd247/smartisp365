<?php

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Support\Drive;
use Illuminate\Console\Command;
use Throwable;

class BackupConnectDrive extends Command
{
    protected $signature = 'backup:connect-drive';

    protected $description = 'ব্রাউজারে Google লগিন করে ব্যাকআপের জন্য Drive যুক্ত করা';

    public function handle(Drive $drive): int
    {
        if ($drive->connected() && ! $this->confirm('Drive আগে থেকেই যুক্ত। আবার যুক্ত করবেন?')) {
            return self::SUCCESS;
        }
        $this->line('ব্রাউজার খুলবে। যে Google অ্যাকাউন্টে ব্যাকআপ রাখবেন সেটাতে লগিন করে অনুমতি দিন।');
        try {
            // শুধু নির্দেশনা (stderr) দেখানো হয়; stdout এ token থাকে
            $drive->connect(fn (string $type, string $text) => $type === 'err' ? $this->output->write($text) : null);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Drive যুক্ত হয়েছে। আগের সব ব্যাকআপ পরের রানে Drive এ চলে যাবে।');

        return self::SUCCESS;
    }
}
