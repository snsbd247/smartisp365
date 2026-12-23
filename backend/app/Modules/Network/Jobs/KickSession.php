<?php

namespace App\Modules\Network\Jobs;

use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\MikrotikDriver;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/** একজনের লাইন কেটে আবার কানেক্ট করানো (queue `network`) */
class KickSession implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $routerId, public string $type, public string $key)
    {
        $this->onQueue('network');
    }

    public function handle(RouterConnector $connector): void
    {
        $router = Router::withoutGlobalScopes()->withoutTrashed()->find($this->routerId);
        if (! $router?->controls()) {
            return;
        }
        try {
            $client = $connector->open($router);
            (new MikrotikDriver($router, $client))->kick($this->type, $this->key);
            $client->close();
        } catch (RouterException $e) {
            Log::warning('router kick', ['router' => $router->id, 'error' => $e->getMessage()]);
        }
    }
}
