<?php

namespace App\Modules\Backup\Services;

use App\Modules\Backup\Models\Backup;
use App\Modules\Backup\Models\RestoreTest;
use App\Modules\Backup\Support\BackupKey;
use App\Modules\Backup\Support\Cipher;
use App\Modules\Backup\Support\Database;
use App\Modules\Backup\Support\Drive;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class RestoreService
{
    public function __construct(private Database $database, private Drive $drive, private AlertCenter $alerts) {}

    /** এনক্রিপ্টেড .sql.gz.enc ফাইল → $database (ডাটাবেস আগে থেকে থাকতে হবে) */
    public function importDatabase(string $file, string $key, string $database): void
    {
        $this->database->import($database, function (callable $write) use ($file, $key) {
            $gzip = inflate_init(ZLIB_ENCODING_GZIP);
            Cipher::decrypt($file, $key, function (string $chunk) use ($gzip, $write) {
                $sql = @inflate_add($gzip, $chunk);
                if ($sql === false) {
                    throw new RuntimeException('Encryption key ভুল, অথবা ফাইলটি নষ্ট');
                }
                if ($sql !== '') {
                    $write($sql);
                }
            });
            if (inflate_get_status($gzip) !== ZLIB_STREAM_END) {
                throw new RuntimeException('ব্যাকআপ ফাইলটি অসম্পূর্ণ');
            }
        });
    }

    /**
     * ব্যাকআপের যাচাই করা কপি $use(path) কে দেয়; লোকালে না থাকলে Drive থেকে নামায়।
     * $fromDrive = true হলে সবসময় Drive এর কপি (ওটাই আসল ভরসা, তাই টেস্টেও ওটাই দেখা দরকার)।
     */
    public function withFile(Backup $backup, callable $use, bool $fromDrive = false): mixed
    {
        $file = $fromDrive ? null : $backup->localFile();
        $temporary = null;
        try {
            if (! $file) {
                if (! $backup->onDrive()) {
                    throw new RuntimeException('এই ব্যাকআপের ফাইল আর নেই');
                }
                $file = $temporary = config('backup.path').'/download-'.$backup->id.'.tmp';
                $this->drive->download($backup->drive_path, $temporary);
            }
            if (! hash_equals((string) $backup->sha256, hash_file('sha256', $file))) {
                throw new RuntimeException('ফাইলের checksum মেলেনি, ব্যাকআপটি নষ্ট');
            }

            return $use($file);
        } finally {
            if ($temporary) {
                File::delete($temporary);
            }
        }
    }

    /** শেষ ডাটাবেস ব্যাকআপ আলাদা একটা সাময়িক ডাটাবেসে রিস্টোর করে দেখে, তারপর সেটা মুছে দেয় */
    public function test(): ?RestoreTest
    {
        $backup = Backup::successful()->where('type', Backup::DATABASE)->latest('started_at')->first();
        if (! $backup) {
            return null;
        }

        $started = microtime(true);
        $result = new RestoreTest(['backup_id' => $backup->id, 'status' => 'success', 'tested_at' => now()]);
        $temp = substr($this->database->live(), 0, 48).'_restore_test';
        try {
            $this->database->drop($temp);
            $this->database->create($temp);
            $this->withFile($backup, fn (string $file) => $this->importDatabase($file, BackupKey::get(), $temp), $backup->onDrive() && $this->drive->connected());

            $tables = $this->database->tables($temp);
            foreach (['users', 'settings', 'migrations'] as $required) {
                if (! in_array($required, $tables, true)) {
                    throw new RuntimeException("রিস্টোর করা ডাটাবেসে `{$required}` টেবিল নেই");
                }
            }
            $counts = implode(' UNION ALL ', array_map(fn ($table) => "SELECT COUNT(*) FROM `{$table}`", $tables));
            $result->tables_count = count($tables);
            $result->rows_checked = array_sum(array_map(fn ($row) => (int) $row[0], $this->database->query($counts, $temp)));
        } catch (Throwable $e) {
            report($e);
            $result->status = 'failed';
            $result->error = mb_substr($e->getMessage(), 0, 2000);
            $this->alerts->raise('backup:restore_test', 'restore_test', Alert::CRITICAL, 'ব্যাকআপ রিস্টোর টেস্ট ব্যর্থ: '.$e->getMessage());
        } finally {
            try {
                $this->database->drop($temp);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $result->duration_sec = (int) round(microtime(true) - $started);
        $result->save();
        if ($result->status === 'success') {
            $this->alerts->resolve('backup:restore_test');
        }
        $this->alerts->flush();

        return $result;
    }
}
