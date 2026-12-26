<?php

namespace App\Modules\Btrc\Console;

use App\Modules\Btrc\Services\Store\ClickHouseStore;
use Illuminate\Console\Command;
use Throwable;

class LogsInstallStore extends Command
{
    protected $signature = 'logs:install-store';

    protected $description = 'ClickHouse এ লগের ডাটাবেস ও টেবিল বানানো (সেটিংসের ঠিকানায়)';

    public function handle(ClickHouseStore $store): int
    {
        try {
            $store->install();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('ClickHouse তৈরি। এখন Studio → BTRC লগ → লগ সোর্স → সেটিংসে "ClickHouse" বাছুন।');

        return self::SUCCESS;
    }
}
