<?php

namespace App\Modules\Backup\Services;

use App\Modules\Backup\Models\Backup;
use App\Modules\Backup\Support\BackupKey;
use App\Modules\Backup\Support\Cipher;
use App\Modules\Backup\Support\Database;
use App\Modules\Backup\Support\Drive;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Carbon\CarbonInterface;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/** ব্যাকআপ নেওয়া → Drive এ পাঠানো → পুরোনো মোছা (architecture.md §৭ঙ) */
class BackupService
{
    public const USAGE_CACHE = 'backup.drive_usage';

    private const LOCK_SECONDS = 4 * 3600;

    public function __construct(private Database $database, private Drive $drive, private AlertCenter $alerts) {}

    /** পুরো চক্র। সব ঠিক থাকলে true; কোনো ধাপ ব্যর্থ হলে backups এ রেকর্ড ও Telegram অ্যালার্ট। */
    public function run(string $trigger, ?int $userId = null): bool
    {
        $key = BackupKey::get() ?? throw new RuntimeException('আগে Studio → সেটিংস → ব্যাকআপ থেকে encryption key তৈরি করুন');
        $lock = Cache::lock('backup.run', self::LOCK_SECONDS);
        if (! $lock->get()) {
            throw new RuntimeException('আরেকটি ব্যাকআপ চলছে');
        }

        try {
            // লক আমাদের হাতে, তাই running থাকা মানে আগেরবার মাঝপথে বন্ধ হয়েছিল (পিসি বন্ধ, বিদ্যুৎ)
            Backup::where('status', 'running')->update(['status' => 'failed', 'error' => 'মাঝপথে বন্ধ হয়ে গেছে', 'finished_at' => now()]);

            $ok = $this->backupDatabase($key, $trigger, $userId);
            $ok = $this->backupFiles($key, $trigger, $userId) && $ok;
            $ok = $this->uploadPending() && $ok;
            $this->cleanup();

            return $ok;
        } finally {
            $lock->release();
            $this->alerts->flush();
        }
    }

    /** এই ৩ ঘণ্টার ঘরের (00, 03, 06 …) ব্যাকআপ এখনো নেওয়া হয়নি? পিসি বন্ধ থাকলে চালু হওয়ার পর true। */
    public function isDue(): bool
    {
        return BackupKey::get() !== null
            && ! Backup::where('type', Backup::DATABASE)->where('trigger', 'scheduled')
                ->where('started_at', '>=', $this->slot())->exists();
    }

    public function nextAt(): CarbonInterface
    {
        return $this->isDue() ? now() : $this->slot()->addHours(config('backup.interval_hours'));
    }

    public function lastSuccess(): ?Backup
    {
        return Backup::successful()->where('type', Backup::DATABASE)->latest('started_at')->first();
    }

    /** শেষ সফল ব্যাকআপ ৪ ঘণ্টার বেশি পুরোনো? (key না থাকলে এখনো চালুই হয়নি) */
    public function isStale(): bool
    {
        $last = $this->lastSuccess();

        return BackupKey::get() !== null && $last !== null
            && $last->started_at->lt(now()->subHours(config('backup.interval_hours') + 1));
    }

    private function slot(): CarbonInterface
    {
        $hours = config('backup.interval_hours');

        return now()->startOfDay()->addHours(intdiv(now()->hour, $hours) * $hours);
    }

    private function backupDatabase(string $key, string $trigger, ?int $userId): bool
    {
        return $this->record(Backup::DATABASE, 'db.sql.gz.enc', true, $key, $trigger, $userId, function (string $path) use ($key) {
            $out = Cipher::writer($path, $key);
            $gzip = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
            $this->database->dump(fn (string $sql) => $out->write(deflate_add($gzip, $sql, ZLIB_NO_FLUSH)));
            $out->write(deflate_add($gzip, '', ZLIB_FINISH));
            $out->finish();
        });
    }

    /** .env + আপলোড করা ফাইল। সপ্তাহে একবার সব, মাঝে শুধু নতুন/বদলানো; কিছু না বদলালে কিছু তৈরি হয় না। */
    private function backupFiles(string $key, string $trigger, ?int $userId): bool
    {
        $done = Backup::successful()->where('type', Backup::FILES);
        $last = (clone $done)->latest('started_at')->first();
        $full = ! (clone $done)->where('is_full', true)
            ->where('started_at', '>', now()->subDays(config('backup.full_every_days')))->exists();

        $files = $this->changedFiles($full ? 0 : $last->started_at->timestamp - 60);
        if (! $files) {
            return true;
        }

        return $this->record(Backup::FILES, $full ? 'files-full.zip.enc' : 'files.zip.enc', $full, $key, $trigger, $userId, function (string $path) use ($files, $key) {
            $zipPath = $path.'.zip';
            try {
                $zip = new ZipArchive;
                if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('zip তৈরি করা যায়নি');
                }
                foreach ($files as $name => $file) {
                    $zip->addFile($file, $name);
                }
                if (! $zip->close()) {
                    throw new RuntimeException('zip লেখা যায়নি');
                }

                $out = Cipher::writer($path, $key);
                $in = fopen($zipPath, 'rb');
                while (! feof($in)) {
                    $out->write((string) fread($in, 1048576));
                }
                fclose($in);
                $out->finish();
            } finally {
                File::delete($zipPath);
            }
        });
    }

    /** @return array<string, string>  zip এর ভেতরের নাম => পূর্ণ পাথ */
    private function changedFiles(int $since): array
    {
        $files = [];
        $add = function (string $path) use (&$files, $since) {
            if (filemtime($path) >= $since) {
                // storage অ্যাপের বাইরে থাকলেও (LARAVEL_STORAGE_PATH) zip এ storage/... নামেই যায়
                [$root, $prefix] = str_starts_with($path, storage_path()) ? [storage_path(), 'storage/'] : [base_path(), ''];
                $files[$prefix.str_replace('\\', '/', ltrim(substr($path, strlen($root)), '/\\'))] = $path;
            }
        };
        if (is_file(base_path('.env'))) {
            $add(base_path('.env')); // APP_KEY ছাড়া NID ও ক্রেডেনশিয়াল খোলা যাবে না
        }
        foreach (config('backup.directories') as $directory) {
            if (! is_dir($directory)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getFilename() !== '.gitignore') {
                    $add($file->getPathname());
                }
            }
        }

        return $files;
    }

    /** @param  callable(string): void  $write  দেওয়া পাথে এনক্রিপ্টেড ফাইল লিখবে */
    private function record(string $type, string $suffix, bool $full, string $key, string $trigger, ?int $userId, callable $write): bool
    {
        $started = now();
        $relative = $started->format('Y-m/d/H-i-s').'_'.$suffix;
        $path = config('backup.path').'/'.$relative;

        $backup = Backup::create([
            'type' => $type, 'is_full' => $full, 'trigger' => $trigger, 'created_by' => $userId,
            'file_name' => basename($relative), 'status' => 'running', 'started_at' => $started,
            'key_fingerprint' => BackupKey::fingerprint($key),
        ]);

        try {
            File::ensureDirectoryExists(dirname($path));
            $write($path.'.partial');
            if (! rename($path.'.partial', $path)) {
                throw new RuntimeException('ব্যাকআপ ফাইলের নাম বদলানো যায়নি');
            }
            clearstatcache(true, $path);
            $backup->update([
                'status' => 'success', 'local_path' => $relative, 'size_bytes' => filesize($path),
                'sha256' => hash_file('sha256', $path), 'finished_at' => now(),
            ]);
            $this->alerts->resolve("backup:failed:{$type}");

            return true;
        } catch (Throwable $e) {
            report($e);
            File::delete($path.'.partial');
            $backup->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()]);
            $label = $type === Backup::DATABASE ? 'ডাটাবেস' : 'ফাইল';
            $this->alerts->raise("backup:failed:{$type}", 'backup_failed', Alert::CRITICAL, "{$label} ব্যাকআপ ব্যর্থ: ".$e->getMessage());

            return false;
        }
    }

    /** যেগুলো এখনো Drive এ যায়নি (আগে নেট ছিল না, বা Drive পরে যুক্ত হয়েছে) */
    private function uploadPending(): bool
    {
        if (! $this->drive->connected()) {
            return true;
        }

        $pending = Backup::successful()->whereNull('drive_path')->whereNull('local_deleted_at')->latest('started_at')->get();
        foreach ($pending as $backup) {
            if (! $file = $backup->localFile()) {
                continue;
            }
            try {
                $backup->update(['drive_path' => $this->drive->upload($file, $backup->local_path), 'upload_error' => null]);
            } catch (Throwable $e) {
                report($e);
                $backup->update(['upload_error' => mb_substr($e->getMessage(), 0, 2000)]);
                $this->alerts->raise('backup:upload', 'backup_upload', Alert::WARNING, 'ব্যাকআপ Google Drive এ যায়নি (সার্ভারে কপি আছে): '.$e->getMessage());

                return false; // নেট না থাকলে বাকিগুলোও যাবে না; পরেরবার আবার চেষ্টা
            }
        }

        $this->alerts->resolve('backup:upload');

        try {
            Cache::forever(self::USAGE_CACHE, $this->drive->usage());
        } catch (Throwable $e) {
            report($e);
        }

        return true;
    }

    /** মেয়াদ শেষ হওয়া ব্যাকআপ মোছা। শেষ ব্যাকআপ ব্যর্থ হলে কিছুই মোছে না। */
    public function cleanup(): void
    {
        if (Backup::where('type', Backup::DATABASE)->latest('id')->value('status') !== 'success') {
            return;
        }

        $long = now()->subDays(config('backup.retention_days'));
        $short = now()->subDays(config('backup.local_retention_days'));
        $keep = Backup::successful()->where('type', Backup::DATABASE)->latest('id')->limit(config('backup.min_keep'))->pluck('id');

        $old = Backup::successful()->whereNotIn('id', $keep)->where('started_at', '<', max($long, $short))->get();
        foreach ($old as $backup) {
            $uploaded = $backup->drive_path !== null;

            if ($uploaded && ! $backup->remote_deleted_at && $this->expired($backup, $long) && $this->drive->connected()) {
                try {
                    $this->drive->delete($backup->drive_path);
                    $backup->remote_deleted_at = now();
                } catch (Throwable $e) {
                    report($e); // পরেরবার আবার চেষ্টা হবে
                }
            }
            if (! $backup->local_deleted_at && $this->expired($backup, $uploaded ? $short : $long)) {
                $file = $backup->localFile();
                if (! $file || File::delete($file)) {
                    $backup->local_deleted_at = now();
                }
            }
            if ($backup->local_deleted_at && (! $uploaded || $backup->remote_deleted_at)) {
                $backup->status = 'deleted';
            }
            $backup->save();
        }
    }

    /** files এর incremental খুলতে তার আগের full লাগে, তাই মেয়াদের আগের শেষ full ও তার পরের সব থাকে */
    private function expired(Backup $backup, CarbonInterface $cutoff): bool
    {
        if (! $backup->started_at->lt($cutoff)) {
            return false;
        }
        if ($backup->type !== Backup::FILES) {
            return true;
        }
        $base = Backup::successful()->where('type', Backup::FILES)->where('is_full', true)
            ->where('started_at', '<', $cutoff)->max('id');

        return $base !== null && $backup->id < $base;
    }
}
