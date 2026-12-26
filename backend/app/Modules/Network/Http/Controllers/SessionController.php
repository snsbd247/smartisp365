<?php

namespace App\Modules\Network\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Services\CustomerImporter;
use App\Modules\Network\Jobs\KickSession;
use App\Modules\Network\Models\IpAssignment;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterAudit;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Services\RouterSync;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Studio → নেটওয়ার্ক → সার্ভিস: কে অনলাইন, সেশনের ইতিহাস, ব্যবহার, রাউটারে পাঠানোর সমস্যা, PPPoE audit; আর এক কানেকশনের লাইভ অবস্থা */
class SessionController extends Controller
{
    use ApiResponse;

    /** state = online (এখন) / history */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.state' => ['nullable', 'in:online,history'], 'filter.type' => ['nullable', Rule::in(Package::TYPES)], 'filter.router_id' => ['nullable', 'integer'],
            'filter.service_id' => ['nullable', 'integer'], 'filter.unknown' => ['nullable', 'boolean'], 'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $history = ($f['state'] ?? 'online') === 'history';
        $page = $this->visible($request)->with(['router:id,name', 'service' => fn ($q) => $q->withoutGlobalScopes(), 'service.customer:id,code,name,mobile', 'voucher:id,code'])
            ->when(! $history, fn ($q) => $q->whereNull('ended_at'))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['router_id'] ?? null, fn ($q, $v) => $q->where('router_id', $v))
            ->when($f['service_id'] ?? null, fn ($q, $v) => $q->where('customer_service_id', $v))
            ->when($f['unknown'] ?? null, fn ($q) => $q->whereNull('customer_service_id')->whereNull('hotspot_voucher_id'))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereNull('ended_at')->orWhere('ended_at', '>=', Carbon::parse($v)->startOfDay())))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('started_at', '<=', Carbon::parse($v)->endOfDay()))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('ip', $v)->orWhere('mac', strtoupper($v))
                ->orWhereHas('service.customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%")->orWhere('mobile', 'like', "%{$v}%"))))
            ->latest('started_at')->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (NetworkSession $s) => self::row($s)), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function summary(): JsonResponse
    {
        $services = fn () => CustomerService::query()->whereNotIn('status', ['disabled']);

        return $this->ok([
            'online' => $services()->where('is_online', true)->count(),
            'offline' => $services()->where('status', 'active')->where('is_online', false)->whereNotNull('router_id')->count(),
            'unknown' => NetworkSession::whereIn('router_id', Router::select('id'))->whereNull('ended_at')->whereNull('customer_service_id')->whereNull('hotspot_voucher_id')->count(),
            'no_router' => $services()->whereNull('router_id')->count(),
            'pending' => $services()->where('sync_status', 'pending')->count(),
            'failed' => $services()->where('sync_status', 'failed')->count(),
        ]);
    }

    /** রাউটারে পাঠানো বাকি, ব্যর্থ, বা রাউটার বাছা নেই */
    public function sync(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.state' => ['nullable', 'in:pending,failed,skipped,no_router'], 'filter.router_id' => ['nullable', 'integer'], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        $state = $f['state'] ?? 'failed';
        $page = CustomerService::with(['customer:id,code,name,mobile', 'package:id,name'])->where('status', '!=', 'disabled')
            ->when($state === 'no_router', fn ($q) => $q->whereNull('router_id'), fn ($q) => $q->where('sync_status', $state))
            ->when($f['router_id'] ?? null, fn ($q, $v) => $q->where('router_id', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('username', 'like', "%{$v}%")->orWhereHas('customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%"))))
            ->latest('updated_at')->paginate($this->perPage($request));
        $routers = Router::withTrashed()->pluck('name', 'id');

        return $this->ok($page->getCollection()->map(fn (CustomerService $s) => $s->only(['id', 'username', 'ip_address', 'mac_address', 'connection_type', 'status', 'sync_status', 'sync_error']) + [
            'customer' => $s->customer?->only(['id', 'code', 'name', 'mobile']), 'package' => $s->package->name, 'router' => $routers[$s->router_id] ?? null,
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** কে কত ডাটা ব্যবহার করেছে; বেশি আগে */
    public function usage(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $f = $request->validate(['filter.router_id' => ['nullable', 'integer'], 'filter.min_gb' => ['nullable', 'numeric', 'min:0', 'max:1000000']])['filter'] ?? [];
        $sum = DB::table('service_usage_daily')->whereBetween('date', [$from, $to])->groupBy('customer_service_id')
            ->selectRaw('customer_service_id, SUM(bytes_up) AS up, SUM(bytes_down) AS down, COUNT(*) AS days');
        $page = CustomerService::query()->joinSub($sum, 'u', 'u.customer_service_id', '=', 'customer_services.id')->with(['customer:id,code,name,mobile', 'package:id,name,download_kbps,data_limit_mb'])
            ->when($f['router_id'] ?? null, fn ($q, $v) => $q->where('router_id', $v))
            ->when($f['min_gb'] ?? null, fn ($q, $v) => $q->whereRaw('u.up + u.down >= ?', [$v * 1073741824]))
            ->select('customer_services.*', 'u.up', 'u.down', 'u.days')->orderByRaw('u.up + u.down DESC')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn ($s) => [
            'id' => $s->id, 'customer' => $s->customer?->only(['id', 'code', 'name', 'mobile']), 'username' => $s->username ?? $s->ip_address, 'package' => $s->package->name,
            'up' => (int) $s->up, 'down' => (int) $s->down, 'total' => (int) $s->up + (int) $s->down, 'days' => (int) $s->days, 'is_online' => $s->is_online,
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $from, 'to' => $to]);
    }

    // ── এক কানেকশন ──────────────────────────────────────

    /** প্রোফাইলে: অনলাইন কি না, ৩০ দিনের ব্যবহার, IP এর ইতিহাস */
    public function show(CustomerService $service): JsonResponse
    {
        $session = NetworkSession::where('customer_service_id', $service->id)->whereNull('ended_at')->latest('id')->first();
        $router = Router::withoutGlobalScopes()->find($service->router_id, ['id', 'name', 'mode', 'status', 'is_active']);

        return $this->ok([
            'is_online' => $service->is_online, 'last_online_at' => $service->last_online_at ? Carbon::parse($service->last_online_at)->toIso8601String() : null,
            'last_ip' => $service->last_ip, 'last_mac' => $service->last_mac,
            'session' => $session ? self::row($session) : null,
            'router' => $router?->only(['id', 'name', 'mode', 'status']),
            'sync_status' => $service->sync_status, 'sync_error' => $service->sync_error, 'last_synced_at' => $service->last_synced_at ? Carbon::parse($service->last_synced_at)->toIso8601String() : null,
            'rejected_at' => self::rejected($service),
            'usage' => self::daily($service->id, 30),
            'ips' => IpAssignment::where('customer_service_id', $service->id)->latest('id')->limit(20)->get()->map(fn ($i) => $i->only(['id', 'ip_address', 'mac_address', 'source'])
                + ['from' => $i->assigned_from->toIso8601String(), 'to' => $i->assigned_to?->toIso8601String()]),
        ]);
    }

    /** শেষ লগিনের চেষ্টা RADIUS ফিরিয়ে দিলে তার সময় (ভুল পাসওয়ার্ড, অন্য ডিভাইস বা বন্ধ কানেকশন) */
    private static function rejected(CustomerService $service): ?string
    {
        $last = ($service->router_state['radius'] ?? false)
            ? DB::table('radpostauth')->where('username', $service->username)->where('authdate', '>=', now()->subDays(7))->orderByDesc('id')->first(['reply', 'authdate']) : null;

        return $last?->reply === 'Access-Reject' ? Carbon::parse($last->authdate)->toIso8601String() : null;
    }

    /** লাইভ গ্রাফের এক বিন্দু (bps), কাস্টমারের দিক থেকে */
    public function live(CustomerService $service, RouterConnector $connector): JsonResponse
    {
        $router = Router::withoutGlobalScopes()->where('is_active', true)->find($service->router_id);
        if (! $router) {
            return $this->fail('এই কানেকশনে চালু রাউটার বাছা নেই', 409);
        }
        try {
            $client = $connector->open($router, 5);
            if ($service->connection_type === 'pppoe') {
                // অফলাইনে interface টাই থাকে না, তখন রাউটার ভুল দেখায়
                $online = $client->run('/ppp/active/print', ['.proplist' => 'name'], ['name' => (string) $service->username]);
                $r = $online ? $client->run('/interface/monitor-traffic', ['interface' => "<pppoe-{$online[0]['name']}>", 'once' => ''])[0] ?? [] : null;
                $rates = $r === null ? null : [(int) ($r['rx-bits-per-second'] ?? 0), (int) ($r['tx-bits-per-second'] ?? 0)];
            } else {
                $ip = $service->last_ip ?? $service->ip_address;
                $queue = collect($client->run('/queue/simple/print', ['.proplist' => 'target,rate']))->first(fn ($q) => explode('/', $q['target'] ?? '')[0] === $ip);
                $rates = $queue ? array_map(intval(...), explode('/', $queue['rate'] ?? '0/0') + [1 => 0]) : null;
            }
            $client->close();
        } catch (RouterException $e) {
            return $this->fail($e->getMessage(), 502);
        }

        return $this->ok(['at' => now()->toIso8601String(), 'online' => $rates !== null, 'up' => $rates[0] ?? 0, 'down' => $rates[1] ?? 0]);
    }

    public function kick(CustomerService $service): JsonResponse
    {
        $router = Router::withoutGlobalScopes()->find($service->router_id);
        $refusal = match (true) {
            ! in_array($service->connection_type, ['pppoe', 'hotspot'], true) => 'শুধু PPPoE ও Hotspot লাইন কাটা যায়',
            ! $router => 'এই কানেকশনে রাউটার বাছা নেই',
            ! $router->controls() => 'রাউটার "শুধু দেখা" মোডে আছে',
            default => null,
        };
        if ($refusal) {
            return $this->fail($refusal, 409);
        }
        KickSession::dispatch($router->id, $service->connection_type, (string) $service->username);
        AuditLogger::log('session_kicked', $service);

        return $this->ok(null, 'লাইনে দেওয়া হয়েছে, এক মিনিটের মধ্যে লাইন কেটে আবার কানেক্ট হবে');
    }

    /** এই কানেকশন আবার রাউটারে পাঠানো */
    public function resync(CustomerService $service): JsonResponse
    {
        $router = Router::withoutGlobalScopes()->find($service->router_id);
        if (! $router?->controls()) {
            return $this->fail($router ? 'রাউটার "শুধু দেখা" মোডে আছে' : 'এই কানেকশনে রাউটার বাছা নেই', 409);
        }
        RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereKey($service->id));

        return $this->ok(null, 'রাউটারে পাঠানো হচ্ছে, এক মিনিটের মধ্যে হয়ে যাবে');
    }

    // ── PPPoE audit ─────────────────────────────────────

    public function audit(Router $router, RouterAudit $audit): JsonResponse
    {
        try {
            return $this->ok($audit->run($router) + ['mode' => $router->mode]);
        } catch (RouterException $e) {
            return $this->fail($e->getMessage(), 502);
        }
    }

    /** মিলে যাওয়াগুলোতে রাউটার বসানো (link), অথবা সফটওয়্যারের অবস্থা রাউটারে পাঠানো (push) */
    public function auditFix(Request $request, Router $router, RouterAudit $audit): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:link,push'], 'service_ids' => ['required', 'array', 'min:1', 'max:20000'], 'service_ids.*' => ['integer']]);
        if ($data['action'] === 'push' && ! $router->controls()) {
            return $this->fail('রাউটার "শুধু দেখা" মোডে আছে। আগে নিয়ন্ত্রণ চালু করুন।', 409);
        }
        try {
            $secrets = $audit->secrets($router);
        } catch (RouterException $e) {
            return $this->fail($e->getMessage(), 502);
        }
        $count = 0;
        foreach (array_chunk($data['service_ids'], 500) as $ids) {
            $services = CustomerService::whereIn('id', $ids)->where('connection_type', 'pppoe')->where(fn ($q) => $q->whereNull('router_id')->orWhere('router_id', $router->id))->get(['id', 'username', 'ip_address', 'router_id', 'router_state']);
            foreach ($services->whereNull('router_state') as $s) {
                $secret = $secrets[mb_strtolower((string) $s->username)] ?? null;
                // রাউটারের নামটাই রাখা (বড়/ছোট হাতের অক্ষর আলাদা হতে পারে), যাতে পাঠানোর সময় পুরোনোটা সরে, দুটো না থাকে
                DB::table('customer_services')->where('id', $s->id)->update(['router_id' => $router->id]
                    + ($secret ? ['router_state' => json_encode(['type' => 'pppoe', 'key' => $secret['name'], 'ip' => $s->ip_address, 'router_id' => $router->id])] : []));
                $count += $data['action'] === 'link' ? 1 : 0;
            }
            if ($data['action'] === 'push' && $services->isNotEmpty()) {
                $count += RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereIn('id', $services->modelKeys()));
            }
        }
        AuditLogger::log('router_audit_fixed', $router, [], ['action' => $data['action'], 'count' => $count]);

        return $this->ok(['count' => $count], $data['action'] === 'link' ? "{$count} টা কানেকশনে রাউটার বসানো হয়েছে" : "{$count} টা কানেকশন রাউটারে পাঠানো হচ্ছে");
    }

    /** রাউটারে আছে কিন্তু সফটওয়্যারে নেই এমন ইউজার → কাস্টমার ইমপোর্টের Excel (নাম ও মোবাইল হাতে বসিয়ে ইমপোর্ট) */
    public function auditExport(Router $router, RouterAudit $audit): BinaryFileResponse|JsonResponse
    {
        try {
            $secrets = $audit->secrets($router);
        } catch (RouterException $e) {
            return $this->fail($e->getMessage(), 502);
        }
        $known = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('username')->pluck('username')->mapWithKeys(fn ($u) => [mb_strtolower($u) => true]);
        $packages = Package::where('connection_type', 'pppoe')->whereNotNull('mikrotik_profile')->pluck('name', 'mikrotik_profile');
        $rows = [];
        foreach ($secrets as $key => $s) {
            if ($known->has($key)) {
                continue;
            }
            $row = ['name' => $s['comment'] ?? $s['name'], 'package' => $packages[$s['profile']] ?? $s['profile'], 'username' => $s['name'], 'password' => $s['password'], 'ip_address' => $s['ip'],
                'mac_address' => $s['mac'], 'mobile' => preg_match('/(?:\+?88)?(01[3-9]\d{8})/', $s['comment'].' '.$s['name'], $m) ? $m[1] : '', 'status' => $s['disabled'] ? 'suspended' : 'active',
                'notes' => "MikroTik: {$router->name}, profile {$s['profile']}"];
            $rows[] = array_map(fn ($c) => $row[$c] ?? '', CustomerImporter::COLUMNS);
        }
        AuditLogger::log('router_users_exported', $router, [], ['rows' => count($rows)]);

        return Xlsx::download('router-users-'.now()->format('Ymd-His').'.xlsx', CustomerImporter::COLUMNS, $rows);
    }

    // ────────────────────────────────

    /** ব্রাঞ্চ/এলাকায় সীমিত ইউজার শুধু নিজের কাস্টমারের সেশন দেখে */
    private function visible(Request $request): Builder
    {
        $user = $request->user();
        $query = NetworkSession::whereIn('router_id', Router::withTrashed()->select('id'));

        return $user->branch_id || $user->locationScope() ? $query->whereIn('customer_service_id', CustomerService::withTrashed()->select('id')) : $query;
    }

    private function period(Request $request): array
    {
        $f = $request->validate(['filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date']])['filter'] ?? [];

        return [Carbon::parse($f['from'] ?? now()->startOfMonth())->toDateString(), Carbon::parse($f['to'] ?? now())->toDateString()];
    }

    /** @return list<array{date: string, up: int, down: int}> */
    public static function daily(int $serviceId, int $days): array
    {
        $rows = DB::table('service_usage_daily')->where('customer_service_id', $serviceId)->where('date', '>', today()->subDays($days)->toDateString())->get()->keyBy(fn ($r) => substr($r->date, 0, 10));

        return array_map(function ($i) use ($rows) {
            $date = today()->subDays($i)->toDateString();

            return ['date' => $date, 'up' => (int) ($rows[$date]->bytes_up ?? 0), 'down' => (int) ($rows[$date]->bytes_down ?? 0)];
        }, range($days - 1, 0));
    }

    public static function row(NetworkSession $s): array
    {
        return $s->only(['id', 'type', 'name', 'ip', 'mac', 'bytes_up', 'bytes_down']) + [
            'started_at' => $s->started_at->toIso8601String(), 'ended_at' => $s->ended_at?->toIso8601String(),
            'seconds' => (int) $s->started_at->diffInSeconds($s->ended_at ?? $s->last_seen_at, true),
            'router' => $s->relationLoaded('router') ? $s->router?->name : null,
            'service_id' => $s->customer_service_id, 'voucher' => $s->relationLoaded('voucher') ? $s->voucher?->code : null,
            'customer' => $s->relationLoaded('service') ? $s->service?->customer?->only(['id', 'code', 'name', 'mobile']) : null,
        ];
    }
}
