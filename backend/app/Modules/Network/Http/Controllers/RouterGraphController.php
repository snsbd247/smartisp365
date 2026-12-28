<?php

namespace App\Modules\Network\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Models\RouterInterface;
use App\Modules\Network\Services\RouterTraffic;
use App\Modules\Network\Support\NetworkSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Studio → নেটওয়ার্ক → রাউটার → ইন্টারফেস গ্রাফ (RX/TX) */
class RouterGraphController extends Controller
{
    use ApiResponse;

    public function __construct(private RouterTraffic $traffic) {}

    /** রাউটারের ইন্টারফেসের তালিকা, এখনকার গতিসহ (জমা করা তথ্য, রাউটারে ঢোকে না) */
    public function index(Router $router): JsonResponse
    {
        $rows = RouterInterface::where('router_id', $router->id)->orderByDesc('watch')->orderBy('name')->get();

        return $this->ok(['interfaces' => $rows->map(fn ($i) => [
            'id' => $i->id, 'name' => $i->name, 'type' => $i->type, 'comment' => $i->comment,
            'enabled' => $i->enabled, 'running' => $i->running, 'speed_mbps' => $i->speed_mbps, 'watch' => $i->watch,
            'in_bps' => $i->in_bps, 'out_bps' => $i->out_bps,
            'counted_at' => $i->counted_at?->toIso8601String(), 'changed_at' => $i->changed_at?->toIso8601String(),
        ])->all(), 'days' => [60 => (int) NetworkSettings::get('graph_minute_days'),
            300 => (int) NetworkSettings::get('graph_five_days'),
            3600 => (int) NetworkSettings::get('graph_hour_days')]]);
    }

    /** এই ইন্টারফেসের গ্রাফের ইতিহাস রাখা হবে কি না */
    public function watch(Request $request, Router $router, RouterInterface $interface): JsonResponse
    {
        $this->belongs($router, $interface);
        $on = $request->validate(['watch' => ['required', 'boolean']])['watch'];
        $interface->forceFill(['watch' => $on])->save();
        AuditLogger::log($on ? 'graph_watch_on' : 'graph_watch_off', $router, [], ['interface' => $interface->name]);

        return $this->ok(['watch' => $interface->watch]);
    }

    /** গ্রাফ: from ও to এর মধ্যে RX/TX এর গড়, সর্বোচ্চ ও সর্বনিম্ন */
    public function graph(Request $request, Router $router, RouterInterface $interface): JsonResponse
    {
        $this->belongs($router, $interface);
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
        ]);
        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        if ($from->diffInDays($to) > 400) {
            return $this->fail('একবারে সর্বোচ্চ ৪০০ দিনের গ্রাফ দেখা যায়', 422);
        }

        return $this->ok($this->traffic->series($interface, $from, $to) + [
            'interface' => ['id' => $interface->id, 'name' => $interface->name, 'speed_mbps' => $interface->speed_mbps, 'watch' => $interface->watch],
            'router' => ['id' => $router->id, 'name' => $router->name],
        ]);
    }

    private function belongs(Router $router, RouterInterface $interface): void
    {
        abort_unless($interface->router_id === $router->id, 404);
    }
}
