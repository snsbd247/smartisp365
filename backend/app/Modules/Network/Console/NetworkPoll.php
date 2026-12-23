<?php

namespace App\Modules\Network\Console;

use App\Modules\Network\Jobs\PollRouter;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Network\Support\NetworkSettings;
use Illuminate\Console\Command;

/** scheduler প্রতি মিনিটে; সেটিংসের poll_minutes পার হওয়া রাউটারগুলোর Job দেয় */
class NetworkPoll extends Command
{
    protected $signature = 'network:poll {--now : queue ছাড়া এখনই, সব চালু রাউটার}';

    protected $description = 'রাউটারের অবস্থা, অনলাইন তালিকা ও ব্যবহার';

    public function handle(RouterPoller $poller): int
    {
        $before = now()->subMinutes((int) NetworkSettings::get('poll_minutes'))->addSeconds(20);
        $routers = Router::where('is_active', true)->when(! $this->option('now'), fn ($q) => $q->where(fn ($w) => $w->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', $before)))->get();
        foreach ($routers as $router) {
            if ($this->option('now')) {
                $this->line("{$router->name}: ".($poller->poll($router) ? "অনলাইন {$router->online_count}" : "ব্যর্থ — {$router->last_error}"));
            } else {
                PollRouter::dispatch($router->id);
            }
        }

        return self::SUCCESS;
    }
}
