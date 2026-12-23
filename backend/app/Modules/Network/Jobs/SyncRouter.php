<?php

namespace App\Modules\Network\Jobs;

use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterUnreachable;
use App\Modules\Network\Services\RouterSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** এক রাউটারের জমে থাকা সব বদল পাঠানো (queue `network`) */
class SyncRouter implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1700;

    public int $uniqueFor = 600;

    public function __construct(public int $routerId)
    {
        $this->onQueue('network');
    }

    public function uniqueId(): string
    {
        return (string) $this->routerId;
    }

    public function handle(RouterSync $sync): void
    {
        $router = Router::withoutGlobalScopes()->withoutTrashed()->find($this->routerId);
        if ($router) {
            try {
                $sync->run($router);
            } catch (RouterUnreachable) {
                // pending ই থাকল; রাউটার চালু হলে PollRouter আবার দেবে
            }
        }
    }
}
