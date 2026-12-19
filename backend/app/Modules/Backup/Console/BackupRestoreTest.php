<?php

namespace App\Modules\Backup\Console;

use App\Modules\Backup\Services\RestoreService;
use Illuminate\Console\Command;

class BackupRestoreTest extends Command
{
    protected $signature = 'backup:restore-test';

    protected $description = 'শেষ ব্যাকআপ সাময়িক ডাটাবেসে রিস্টোর করে যাচাই (আসল ডাটাবেস ছোঁয় না)';

    public function handle(RestoreService $service): int
    {
        $test = $service->test();
        if (! $test) {
            $this->warn('এখনো কোনো ব্যাকআপ নেই');

            return self::SUCCESS;
        }
        if ($test->status !== 'success') {
            $this->error($test->error);

            return self::FAILURE;
        }
        $this->info("ঠিক আছে: {$test->tables_count} টেবিল, {$test->rows_checked} সারি, {$test->duration_sec} সেকেন্ড");

        return self::SUCCESS;
    }
}
