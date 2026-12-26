<?php

namespace App\Modules\Btrc\Jobs;

use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Services\SourceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** রাউটারে লগ পাঠানোর সেটিং বসানো (queue `network`) */
class ConfigureLogSource implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct(public int $sourceId)
    {
        $this->onQueue('network');
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceId;
    }

    public function handle(SourceService $sources): void
    {
        if ($source = LogSource::find($this->sourceId)) {
            $sources->configure($source);
        }
    }
}
