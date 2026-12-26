<?php

namespace App\Modules\Demo\Console;

use App\Modules\Customer\Models\Customer;
use App\Modules\Demo\Services\DemoSeeder;
use App\Modules\Demo\Support\Demo;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class DemoSeed extends Command
{
    protected $signature = 'demo:seed {--months=6 : কত মাসের তথ্য} {--password= : সব ডেমো লগিনের পাসওয়ার্ড; না দিলে নিজে বানায়}';

    protected $description = 'সব মডিউলে ডেমো তথ্য বসানো; demo:clear দিয়ে সব মোছা যায়';

    public function handle(DemoSeeder $seeder): int
    {
        if (Demo::manifest()) {
            $this->error('ডেমো তথ্য আগেই আছে। আবার বসাতে আগে demo:clear চালান।');

            return self::FAILURE;
        }
        if (Customer::withoutGlobalScopes()->withTrashed()->exists()) {
            $this->error('এখানে আসল কাস্টমার আছে। তাদের হিসাবে যেন ডেমো না মেশে, তাই ডেমো বসানো হয়নি।');

            return self::FAILURE;
        }
        $password = $this->option('password') ?: Str::password(12, symbols: false);
        if (strlen($password) < 8) {
            $this->error('পাসওয়ার্ড অন্তত ৮ অক্ষরের দিন।');

            return self::FAILURE;
        }
        $month = '';
        $world = $seeder->run($password, min(24, max(1, (int) $this->option('months'))), function (string $day) use (&$month) {
            if ($month !== substr($day, 0, 7)) {
                $this->line($month = substr($day, 0, 7));
            }
        });
        $this->table(['প্যানেল', 'লগিন'], [...array_map(fn ($user) => [$user->panel(), $user->email], array_values($world->users)), ['customer', $world->mobile(1).' / '.$world->mobile(3)]]);
        $this->info("সব ডেমো লগিনের পাসওয়ার্ড: {$password}");

        return self::SUCCESS;
    }
}
