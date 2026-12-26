<?php

namespace App\Modules\Demo\Console;

use App\Modules\Demo\Services\DemoCleaner;
use App\Modules\Demo\Support\Demo;
use Illuminate\Console\Command;

class DemoClear extends Command
{
    protected $signature = 'demo:clear {--force : জিজ্ঞেস না করে মুছে ফেলা}';

    protected $description = 'demo:seed দিয়ে বসানো সব ডেমো তথ্য মোছা (নিজের যোগ করা তথ্য থাকে)';

    public function handle(DemoCleaner $cleaner): int
    {
        $manifest = Demo::manifest();
        if (! $manifest) {
            $this->info('কোনো ডেমো তথ্য নেই।');

            return self::SUCCESS;
        }
        $plan = $cleaner->plan($manifest);
        $this->line("মোট {$plan['deleted']} টা সারি মোছা হবে।");
        if ($plan['later']) {
            $this->line('এর মধ্যে ডেমো কাস্টমার বা ডিভাইসের নামে পরে হওয়া: '.implode(', ', array_map(fn ($t, $n) => "{$t} {$n}", array_keys($plan['later']), $plan['later'])));
        }
        if ($plan['kept']) {
            $this->warn('আপনার নিজের তথ্যে লাগছে বলে থেকে যাবে: '.implode(', ', array_map(fn ($t, $n) => "{$t} {$n}", array_keys($plan['kept']), $plan['kept'])));
        }
        if (! $this->option('force') && ! $this->confirm('মুছে ফেলব?')) {
            return self::FAILURE;
        }
        $cleaner->run($manifest);
        $this->info('ডেমো তথ্য মোছা হয়েছে।');

        return self::SUCCESS;
    }
}
