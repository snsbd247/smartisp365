<?php

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Models\Backup;
use App\Modules\Backup\Services\BackupService;
use App\Modules\Backup\Services\RestoreService;
use App\Modules\Backup\Support\BackupKey;
use App\Modules\Backup\Support\Cipher;
use App\Modules\Backup\Support\Database;
use Illuminate\Console\Command;
use RuntimeException;

/** নির্দেশনা: deploy/backup/README.md। ওয়েব থেকে রিস্টোর ইচ্ছা করেই রাখা হয়নি — এক ক্লিকে সব ডাটা বদলে যেত। */
class BackupRestore extends Command
{
    protected $signature = 'backup:restore
        {source : backups টেবিলের id, অথবা .enc ফাইলের পাথ}
        {--database= : যে ডাটাবেসে রিস্টোর হবে (না থাকলে তৈরি হবে)}
        {--to= : files ব্যাকআপ: যে .zip ফাইলে খুলবে}
        {--ask-key : সংরক্ষিত key এর বদলে key টাইপ করে দেওয়া (নতুন সার্ভারে)}';

    protected $description = 'এনক্রিপ্টেড ব্যাকআপ থেকে ডাটাবেস বা ফাইল উদ্ধার';

    public function handle(RestoreService $restore, BackupService $backups, Database $database): int
    {
        $key = $this->option('ask-key') ? strtoupper(trim((string) $this->secret('Encryption key'))) : BackupKey::get();
        if (! $key) {
            throw new RuntimeException('Encryption key নেই; --ask-key দিয়ে key দিন');
        }

        $source = $this->argument('source');
        $backup = ctype_digit($source) ? Backup::findOrFail((int) $source) : null;
        $name = $backup?->file_name ?? basename($source);
        $use = fn (callable $fn) => $backup ? $restore->withFile($backup, $fn) : $fn($source);

        if (str_contains($name, '.zip')) {
            $to = $this->option('to') ?: throw new RuntimeException('--to=উদ্ধার.zip দিন');
            if (file_exists($to)) {
                throw new RuntimeException("{$to} আগে থেকেই আছে");
            }
            $use(function (string $file) use ($key, $to) {
                $out = fopen($to, 'xb');
                Cipher::decrypt($file, $key, fn (string $data) => fwrite($out, $data));
                fclose($out);
            });
            $this->info("খোলা হয়েছে: {$to}");

            return self::SUCCESS;
        }

        $target = $this->option('database') ?: throw new RuntimeException('--database=নাম দিন');
        $database->create($target);
        if ($database->tables($target)) {
            $this->warn("`{$target}` ডাটাবেসে ডাটা আছে। রিস্টোর করলে ব্যাকআপে থাকা সব টেবিল আগের অবস্থায় ফিরে যাবে।");
            if ($this->ask("চালিয়ে যেতে ডাটাবেসের নাম ({$target}) লিখুন") !== $target) {
                $this->line('বাতিল করা হয়েছে, কিছু বদলায়নি');

                return self::FAILURE;
            }
            if ($target === $database->live()) {
                $this->line('আগে এখনকার অবস্থার একটি ব্যাকআপ নেওয়া হচ্ছে…');
                $backups->run('manual');
                $latest = Backup::where('type', Backup::DATABASE)->latest('id')->first();
                if ($latest->status !== 'success') {
                    throw new RuntimeException('এখনকার অবস্থার ব্যাকআপ নেওয়া যায়নি, তাই রিস্টোর বন্ধ করা হলো');
                }
                // রিস্টোরে backups টেবিলও পুরোনো হয়ে যায়, তাই তালিকায় এটা আর থাকবে না
                $this->warn('ফিরে আসতে চাইলে এই ফাইল লাগবে, পাথটি রেখে দিন: '.$latest->localFile());
            }
        }

        $use(fn (string $file) => $restore->importDatabase($file, $key, $target));
        $this->info("`{$target}` এ রিস্টোর সম্পন্ন: ".count($database->tables($target)).' টেবিল');

        return self::SUCCESS;
    }
}
