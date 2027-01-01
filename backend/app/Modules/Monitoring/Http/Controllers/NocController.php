<?php

namespace App\Modules\Monitoring\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Backup\Services\BackupService;
use App\Modules\Btrc\Services\LogMonitor;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Field\Models\Outage;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\FieldView;
use App\Modules\Monitoring\Models\ServerMetric;
use App\Modules\Monitoring\Services\HealthMonitor;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Http\Resources\AlertResource;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Http\Controllers\OnuController;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\NetworkPort;
use App\Modules\Support\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Studio → নেটওয়ার্ক → মনিটরিং (NOC): এক পর্দায় সব। যেটার অনুমতি নেই সেটা null। */
class NocController extends Controller
{
    use ApiResponse;

    /** যে অ্যালার্ট নেটওয়ার্কের — সার্ভারের অ্যালার্ট দেখতে health.view লাগে */
    private const NETWORK_ALERTS = ['router_offline', 'radius_down', 'device_offline', 'port_down', 'pon_down', 'onu_low_signal', 'onu_reboot_failed', 'onu_command_failed'];

    public function __invoke(Request $request, BackupService $backups): JsonResponse
    {
        $user = $request->user();
        $routers = Router::where('is_active', true)->orderBy('name')->get();
        $devices = NetworkDevice::where('is_active', true)->orderBy('name')->get();
        $services = CustomerService::whereNotNull('router_id')->where('status', 'active')->selectRaw('is_online, COUNT(*) AS n')->groupBy('is_online')->pluck('n', 'is_online');
        $olts = $devices->where('type', 'olt');

        return $this->ok([
            'at' => now()->toIso8601String(),
            'customers' => $routers->isEmpty() ? null : ['online' => (int) ($services[1] ?? 0), 'offline' => (int) ($services[0] ?? 0)],
            'routers' => $routers->map(fn (Router $r) => $r->only(['id', 'name', 'status', 'cpu_load', 'online_count', 'uptime', 'last_error']) + [
                'memory' => $r->memory_total ? (int) round(($r->memory_total - $r->memory_free) / $r->memory_total * 100) : null, 'last_seen_at' => $r->last_seen_at?->toIso8601String()]),
            'devices' => $devices->map(fn (NetworkDevice $d) => $d->only(['id', 'type', 'name', 'status', 'onu_total', 'onu_online', 'uptime_seconds', 'last_error']) + [
                'last_seen_at' => $d->last_seen_at?->toIso8601String()])->values(),
            'onu' => $olts->isEmpty() ? null : OnuController::counts(),
            'ports' => NetworkPort::with('device:id,name')->where('watch', true)->whereIn('network_device_id', $devices->modelKeys())->orderBy('network_device_id')->orderBy('if_index')->get()
                ->map(fn (NetworkPort $p) => $p->only(['id', 'name', 'alias', 'oper_up', 'speed_mbps', 'in_bps', 'out_bps']) + ['device' => $p->device?->name]),
            'history' => $this->history($user),
            'outages' => Outage::open()->visible($user)->with('creator:id,name')->latest('id')->limit(10)->get()->map(fn (Outage $o) => FieldView::outage($o)),
            'alerts' => $this->alerts($request, $user),
            'tickets' => $user->can('tickets.view') ? [
                'active' => Ticket::whereIn('status', Ticket::ACTIVE)->count(), 'overdue' => Ticket::whereIn('status', Ticket::ACTIVE)->where('sla_due_at', '<', now())->count(),
                'unassigned' => Ticket::whereIn('status', Ticket::ACTIVE)->whereNull('assigned_to')->count()] : null,
            'field' => $user->can('field.view') ? [
                'open' => WorkOrder::whereIn('status', WorkOrder::ACTIVE)->count(), 'working' => WorkOrder::where('status', 'in_progress')->count(),
                'overdue' => WorkOrder::whereIn('status', WorkOrder::ACTIVE)->where('scheduled_at', '<', now())->count()] : null,
            'server' => $user->can('health.view') ? $this->server() : null,
            'backup' => $user->can('backup.view') ? ['last_success_at' => $backups->lastSuccess()?->started_at->toIso8601String(), 'is_stale' => $backups->isStale()] : null,
            'logs' => $user->can('btrc.view') && ! $user->branch_id ? app(LogMonitor::class)->status() : null,
        ]);
    }

    /** গত ২৪ ঘণ্টা: সবার, বা ব্রাঞ্চের ইউজারের জন্য সেই ব্রাঞ্চের। জোন/এলাকার সীমা থাকলে আলাদা হিসাব রাখা নেই। */
    private function history(User $user): array
    {
        if ($user->locationScope()) {
            return [];
        }

        return DB::table('noc_samples')->where('at', '>=', now()->subDay())
            ->when($user->branch_id, fn ($q, $id) => $q->where('branch_id', $id), fn ($q) => $q->whereNull('branch_id'))
            ->orderBy('at')->get(['at', 'online', 'offline', 'in_bps', 'out_bps'])
            ->map(fn ($s) => [strtotime($s->at), (int) $s->online, (int) $s->offline, $s->in_bps === null ? null : (int) $s->in_bps, $s->out_bps === null ? null : (int) $s->out_bps])->all();
    }

    private function alerts(Request $request, User $user): array
    {
        if (! $user->can('health.view') && ($user->branch_id !== null || $user->locationScope())) {
            return []; // অ্যালার্টে ব্রাঞ্চ লেখা থাকে না, তাই অন্য ব্রাঞ্চের খবর যাতে না যায়
        }

        return AlertResource::collection(Alert::active()->with('acknowledger')->when(! $user->can('health.view'), fn ($q) => $q->whereIn('type', self::NETWORK_ALERTS))
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 ELSE 1 END")->latest('opened_at')->limit(15)->get())->resolve($request);
    }

    private function server(): ?array
    {
        $last = ServerMetric::latest('id')->first();

        return $last ? ['checked_at' => $last->checked_at->toIso8601String(), 'is_current' => $last->checked_at->gt(now()->subMinutes(HealthMonitor::INTERVAL_MINUTES * 3 + 1)),
            'results' => $last->results] : null;
    }
}
