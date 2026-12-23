<?php

namespace App\Modules\Network\Jobs;

use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterPoller;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** এক রাউটারের অবস্থা, অনলাইন তালিকা ও ব্যবহার পড়া (queue `network`) */
class PollRouter implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public int $routerId)
    {
        $this->onQueue('network');
    }

    public function uniqueId(): string
    {
        return (string) $this->routerId;
    }

    public function handle(RouterPoller $poller): void
    {
        if ($router = Router::withoutGlobalScopes()->withoutTrashed()->where('is_active', true)->find($this->routerId)) {
            $poller->poll($router);
        }
    }
}
