<?php

namespace App\Modules\Monitoring\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Monitoring\Models\ServerMetric;
use App\Modules\Monitoring\Services\HealthMonitor;
use Illuminate\Http\JsonResponse;

/** Studio → সেটিংস → সার্ভার ও অ্যালার্ট */
class HealthController extends Controller
{
    use ApiResponse;

    public function __invoke(): JsonResponse
    {
        $last = ServerMetric::latest('id')->first();

        return $this->ok([
            'checked_at' => $last?->checked_at->toIso8601String(),
            // ৩টা চেক বাদ গেলে নিচের মান আর বর্তমান নয়
            'is_current' => $last !== null && $last->checked_at->gt(now()->subMinutes(HealthMonitor::INTERVAL_MINUTES * 3 + 1)),
            'results' => $last?->results ?? [],
            'history' => ServerMetric::where('checked_at', '>', now()->subDay())->orderBy('id')
                ->get(['checked_at', 'cpu_percent', 'memory_percent'])
                ->map(fn ($m) => [$m->checked_at->timestamp, $m->cpu_percent, $m->memory_percent]),
        ]);
    }
}
