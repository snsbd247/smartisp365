<?php

namespace App\Modules\Network\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Jobs\PollRouter;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\HotspotPages;
use App\Modules\Network\Services\RadiusServer;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Services\RouterScripts;
use App\Modules\Network\Services\RouterSetup;
use App\Modules\Network\Services\RouterSync;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Studio → নেটওয়ার্ক → রাউটার */
class RouterController extends Controller
{
    use ApiResponse;

    public function __construct(private RouterConnector $connector) {}

    public function index(): JsonResponse
    {
        $routers = Router::with('branch:id,name')->orderByDesc('is_active')->orderBy('name')->get();
        $counts = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('router_id', $routers->modelKeys())
            ->selectRaw("router_id, COUNT(*) AS total, SUM(CASE WHEN sync_status = 'pending' THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN sync_status = 'failed' THEN 1 ELSE 0 END) AS failed")
            ->groupBy('router_id')->get()->keyBy('router_id');

        return $this->ok($routers->map(fn (Router $r) => self::row($r) + [
            'services' => (int) ($counts[$r->id]->total ?? 0), 'pending' => (int) ($counts[$r->id]->pending ?? 0), 'failed' => (int) ($counts[$r->id]->failed ?? 0),
        ]));
    }

    /** ফর্মের তালিকা: শুধু নাম */
    public function options(): JsonResponse
    {
        return $this->ok(Router::where('is_active', true)->orderBy('name')->get(['id', 'name', 'mode', 'status', 'branch_id']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        if ($data['link'] === 'pull') { // রাউটারে আগে থেকে থাকা কিছুতে হাত দেওয়ার উপায় নেই, শুধু আমাদের ভাউচার যায়
            return $this->ok(self::row(Router::create($data + ['mode' => 'control'])->refresh()), 'রাউটার যোগ হয়েছে। এখন "Hotspot সেটআপ" থেকে কমান্ড ফাইল রাউটারে চালান।', [], 201);
        }
        $router = Router::create($data + ['mode' => 'monitor']); // প্রথমে সবসময় শুধু দেখা
        PollRouter::dispatch($router->id);

        return $this->ok(self::row($router->refresh()), 'রাউটার যোগ হয়েছে। এখন "শুধু দেখা" মোডে আছে।', [], 201);
    }

    public function update(Request $request, Router $router): JsonResponse
    {
        $data = $this->validated($request, $router);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $router->fill($data);
        if ($router->isDirty(['host', 'api_port', 'link'])) {
            $router->forceFill(['serial' => null, 'status' => 'unknown', 'fail_count' => 0]);
        }
        if ($router->isDirty('link')) {
            $router->forceFill(['last_seen_at' => null, 'last_error' => null, 'mode' => $router->pulls() ? 'control' : 'monitor']);
        }
        $moved = $router->isDirty('auth');
        $router->save();
        if ($moved && $router->controls()) { // লগিন কোথায় দেখা হবে বদলেছে: সব ইউজার নতুন জায়গায়
            RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('router_id', $router->id)->whereIn('connection_type', ['pppoe', 'hotspot']));
            HotspotVoucher::where('router_id', $router->id)->whereIn('status', HotspotVoucher::USABLE)->update(['sync_status' => 'pending']);
        }
        if (! $router->is_active) {
            $this->closeSessions($router);
        } elseif ($router->wasChanged()) {
            PollRouter::dispatch($router->id);
        }

        return $this->ok(self::row($router), 'রাউটার আপডেট হয়েছে');
    }

    /** তালিকা থেকে সরাসরি চালু বা বন্ধ (বন্ধ রাউটারের খোঁজ নেওয়া হয় না) */
    public function status(Request $request, Router $router): JsonResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        $router->update(['is_active' => $active]);
        $active ? PollRouter::dispatch($router->id) : $this->closeSessions($router);

        return $this->ok(self::row($router), $active ? 'রাউটার চালু হয়েছে' : 'রাউটার বন্ধ করা হয়েছে');
    }

    /** শুধু দেখা ↔ নিয়ন্ত্রণ; sync_all দিলে সফটওয়্যারের সব কানেকশনের অবস্থা রাউটারে পাঠানো */
    public function mode(Request $request, Router $router): JsonResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:monitor,control'], 'sync_all' => ['sometimes', 'boolean']]);
        $router->update(['mode' => $data['mode']]);
        $count = 0;
        if ($data['mode'] === 'control') {
            // "শুধু দেখা" থাকার সময়ের বদল: sync_all না দিলে সেগুলো audit এ দেখা যাবে
            $query = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('router_id', $router->id);
            $count = ($data['sync_all'] ?? false) ? RouterSync::markPending($query) : 0;
            HotspotVoucher::where('router_id', $router->id)->where('sync_status', 'skipped')->whereIn('status', HotspotVoucher::USABLE)->update(['sync_status' => 'pending']);
            RouterSync::dispatch($router->id);
        }

        return $this->ok(['queued' => $count], $data['mode'] === 'monitor' ? 'এখন থেকে এই রাউটারে কিছু লেখা হবে না' : 'নিয়ন্ত্রণ চালু হয়েছে'.($count ? "। {$count} টা কানেকশন রাউটারে পাঠানো হচ্ছে" : ''));
    }

    public function destroy(Router $router): JsonResponse
    {
        if (HotspotVoucher::where('router_id', $router->id)->whereIn('status', HotspotVoucher::USABLE)->exists()) {
            return $this->fail('এই রাউটারে চালু ভাউচার আছে। আগে সেগুলো বাতিল করুন, অথবা রাউটারটি নিষ্ক্রিয় করুন।', 409);
        }
        DB::transaction(function () use ($router) {
            $this->closeSessions($router);
            foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
                DB::table($table)->whereIn('username', DB::table('customer_services')->where('router_id', $router->id)->whereNotNull('username')->select('username'))->delete();
            }
            DB::table('customer_services')->where('router_id', $router->id)->update(['router_id' => null, 'router_state' => null, 'sync_status' => null, 'sync_error' => null]);
            $router->delete();
        });

        return $this->ok(null, 'রাউটার মুছে ফেলা হয়েছে। রাউটারের ভেতরে কিছু বদলানো হয়নি।');
    }

    /** ফর্মের তথ্য দিয়ে (সংরক্ষণের আগেই) সংযোগ পরীক্ষা; শুধু পড়ে */
    public function test(Request $request): JsonResponse
    {
        $saved = $request->filled('id') ? Router::findOrFail($request->integer('id')) : null;
        $data = $this->validated($request, $saved);
        $probe = new Router(array_filter($data, fn ($v) => $v !== null));
        $probe->password = $data['password'] ?? $saved?->password;
        try {
            $client = $this->connector->open($probe, 8);
            $info = $client->run('/system/resource/print')[0] ?? [];
            $name = $client->run('/system/identity/print')[0]['name'] ?? '';
            $counts = [
                'secrets' => count($client->run('/ppp/secret/print', ['.proplist' => '.id'])),
                'online' => count($client->run('/ppp/active/print', ['.proplist' => '.id'])),
            ];
            $profiles = array_column($client->run('/ppp/profile/print', ['.proplist' => 'name']), 'name');
            $client->close();
        } catch (RouterException $e) {
            return $this->fail($e->getMessage(), 422);
        }

        return $this->ok(['identity' => $name, 'model' => $info['board-name'] ?? null, 'version' => $info['version'] ?? null, 'uptime' => $info['uptime'] ?? null,
            'profiles' => $profiles] + $counts, 'রাউটারে সংযোগ হয়েছে');
    }

    /** এখনই অবস্থা দেখা (queue তে) */
    public function poll(Router $router): JsonResponse
    {
        PollRouter::dispatch($router->id);
        RouterSync::dispatch($router->id);

        return $this->ok(null, 'লাইনে দেওয়া হয়েছে, এক মিনিটের মধ্যে আপডেট হবে');
    }

    /** ব্যর্থ ও বাদ পড়া কানেকশন আবার পাঠানো */
    public function retry(Router $router): JsonResponse
    {
        if (! $router->controls()) {
            return $this->fail('রাউটার "শুধু দেখা" মোডে আছে', 409);
        }
        $count = $router->pulls() ? 0 : RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('router_id', $router->id)->whereIn('sync_status', ['failed', 'skipped']));
        $count += HotspotVoucher::where('router_id', $router->id)->where('sync_status', 'failed')->update(['sync_status' => 'pending', 'sync_error' => null]);
        RouterSync::dispatch($router->id);

        return $this->ok(['queued' => $count], "{$count} টা আবার পাঠানো হচ্ছে");
    }

    public function interfaces(Router $router): JsonResponse
    {
        return $this->read($router, function ($client) {
            $rows = $client->run('/interface/print', ['.proplist' => 'name,type,running,disabled,comment']);

            return collect($rows)->reject(fn ($i) => str_ends_with($i['type'] ?? '', '-in') || ($i['disabled'] ?? '') === 'true')
                ->map(fn ($i) => ['name' => $i['name'], 'type' => $i['type'] ?? '', 'running' => ($i['running'] ?? '') === 'true'])->values();
        });
    }

    /** লাইভ গ্রাফ: এই মুহূর্তের গতি (bps) */
    public function traffic(Request $request, Router $router): JsonResponse
    {
        $name = $request->validate(['interface' => ['required', 'string', 'max:100']])['interface'];

        return $this->read($router, function ($client) use ($name) {
            $r = $client->run('/interface/monitor-traffic', ['interface' => $name, 'once' => ''])[0] ?? [];

            return ['at' => now()->toIso8601String(), 'rx' => (int) ($r['rx-bits-per-second'] ?? 0), 'tx' => (int) ($r['tx-bits-per-second'] ?? 0)];
        });
    }

    /** একবার হাতে চালানোর স্ক্রিপ্ট */
    public function scripts(Request $request, Router $router): JsonResponse
    {
        return $this->ok(RouterScripts::all($router, OnlinePaymentService::safeBase($request->query('base'), $request)));
    }

    /** Hotspot এর কমান্ড ফাইল; ভেতরে রাউটারের পাসওয়ার্ড বা key থাকে, তাই কে নিয়েছে অডিটে থাকে */
    public function hotspotSetup(Request $request, Router $router): JsonResponse
    {
        $port = ['required', 'string', 'max:60', 'regex:#^[A-Za-z0-9 _./+-]+$#'];
        $data = $request->validate(['wan' => $port, 'port' => [...$port, 'different:wan'], 'base' => ['nullable', 'string', 'max:255'],
            'network' => ['bail', 'required', 'regex:#^\d{1,3}(\.\d{1,3}){3}/(2[0-6])$#', function ($attribute, $value, $fail) {
                $ip = explode('/', $value)[0];
                if (! filter_var($ip, FILTER_VALIDATE_IP) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) || RouterSetup::range($value)[1] !== $ip) {
                    $fail('ভেতরের IP রেঞ্জ দিন, যেমন 10.5.50.0/24');
                }
            }],
        ], ['port.different' => 'ইন্টারনেট আর WiFi এর পোর্ট আলাদা হতে হবে', 'network.regex' => 'IP রেঞ্জ এভাবে দিন: 10.5.50.0/24', 'wan.regex' => 'রাউটারে পোর্টের যে নাম, ঠিক সেটাই দিন', 'port.regex' => 'রাউটারে পোর্টের যে নাম, ঠিক সেটাই দিন']);
        $setup = ['wan' => trim($data['wan']), 'port' => trim($data['port']), 'network' => $data['network']];
        $router->update(['hotspot_setup' => $setup]);
        AuditLogger::log('hotspot_setup', $router, [], $setup);
        if ($router->controls() && ! $router->pulls()) { // রাউটার রিসেট হয়ে থাকলে কোডগুলো আবার লাগবে (pull এ রাউটার নিজে জানায়)
            HotspotVoucher::where('router_id', $router->id)->whereIn('status', HotspotVoucher::USABLE)->update(['sync_status' => 'pending']);
            RouterSync::dispatch($router->id);
        }

        $base = OnlinePaymentService::safeBase($data['base'] ?? null, $request);
        $install = RouterSetup::install($router, $base, $setup);

        return $this->ok(['command' => RouterSetup::command($install, $base), 'minutes' => RouterSetup::LINK_MINUTES, 'install' => $install, 'remove' => RouterSetup::remove()]);
    }

    /** লগিন পেজের সব ফাইল এক ZIP এ */
    public function loginPage(Request $request, Router $router): Response
    {
        return response(HotspotPages::zip($router, OnlinePaymentService::safeBase($request->query('base'), $request)))
            ->withHeaders(['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="hotspot-login-'.$router->id.'.zip"', 'Cache-Control' => 'no-store']);
    }

    public function settings(): JsonResponse
    {
        return $this->ok(NetworkSettings::all() + ['radius_installed' => app(RadiusServer::class)->installed()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $router = ['nullable', 'integer', Rule::exists('routers', 'id')->whereNull('deleted_at')];
        $data = $request->validate([
            'poll_minutes' => ['required', 'integer', 'between:1,15'], 'usage_minutes' => ['required', 'integer', 'between:1,60'],
            'suspend_mode' => ['required', 'in:disable,redirect'], 'mac_lock' => ['required', 'boolean'], 'arp_lock' => ['sometimes', 'boolean'],
            'default_router_id' => $router, 'voucher_online' => ['required', 'boolean'], 'voucher_router_id' => [...$router, 'required_if:voucher_online,true'],
            'server_address' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.:-]+$/'],
        ], ['voucher_router_id.required_if' => 'কোন রাউটারের Hotspot এ ভাউচার চলবে বাছুন']);
        $old = NetworkSettings::all();
        $changed = array_filter($data, fn ($value, $key) => $value != $old[$key], ARRAY_FILTER_USE_BOTH);
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(NetworkSettings::GROUP, $key, $value);
            }
        });
        if ($changed) {
            AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed + ['group' => NetworkSettings::GROUP]);
        }
        if (isset($changed['suspend_mode'])) { // এখন যারা বন্ধ তাদের নতুন নিয়মে
            RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'suspended'));
        }
        if (array_key_exists('arp_lock', $changed)) {
            RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('mac_address')->where('connection_type', 'static'));
        }
        if (array_key_exists('mac_lock', $changed)) {
            RouterSync::markPending(CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('mac_address')->whereIn('connection_type', ['pppoe', 'hotspot']));
        }

        return $this->ok(NetworkSettings::all(), 'নেটওয়ার্ক সেটিংস সংরক্ষণ হয়েছে');
    }

    // ────────────────────────────────

    /** ছোট পড়ার কাজ সরাসরি, অল্প timeout এ */
    private function read(Router $router, callable $work): JsonResponse
    {
        if (! $router->is_active) {
            return $this->fail('রাউটার নিষ্ক্রিয়', 409);
        }
        try {
            $client = $this->connector->open($router, 5);
            $data = $work($client);
            $client->close();
        } catch (RouterException $e) {
            return $this->fail($e->getMessage(), 502);
        }

        return $this->ok($data);
    }

    private function closeSessions(Router $router): void
    {
        NetworkSession::where('router_id', $router->id)->whereNull('ended_at')->update(['ended_at' => now()]);
        DB::table('customer_services')->where('router_id', $router->id)->update(['is_online' => false]);
        $router->forceFill(['online_count' => 0, 'status' => 'unknown'])->saveQuietly();
        app(AlertCenter::class)->resolve("router:offline:{$router->id}");
    }

    private function validated(Request $request, ?Router $router = null): array
    {
        $branch = $request->user()->branch_id;
        $pull = $request->input('link', $router->link ?? 'api') === 'pull';
        $needs = $pull ? 'nullable' : 'required';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'link' => ['sometimes', 'in:api,pull'],
            'host' => [$needs, 'string', 'max:100', 'regex:/^[A-Za-z0-9.:-]+$/'], 'api_port' => [$needs, 'integer', 'between:1,65535'], 'use_ssl' => [$needs, 'boolean'],
            'username' => [$needs, 'string', 'max:100'], 'password' => [$pull || $router?->password ? 'nullable' : 'required', 'string', 'max:200'],
            'ppp_base_profile' => ['nullable', 'string', 'max:100'], 'hotspot_server' => ['nullable', 'string', 'max:100'], 'dhcp_server' => ['nullable', 'string', 'max:100'],
            'lan_interface' => ['nullable', 'string', 'max:100', 'regex:/^[^"\r\n]+$/'], 'auth' => ['sometimes', 'in:local,radius', fn ($attribute, $value, $fail) => $value === 'radius' && $router?->auth !== 'radius' && ! app(RadiusServer::class)->installed() ? $fail('এই সার্ভারে FreeRADIUS বসানো নেই') : null],
            'is_active' => ['sometimes', 'boolean'], 'notes' => ['nullable', 'string', 'max:500'],
        ], ['host.regex' => 'IP বা হোস্টের নাম দিন']);
        $data['link'] = $pull ? 'pull' : 'api';
        if ($pull) { // সার্ভার ঢোকে না, তাই ঠিকানা ও লগিন লাগে না; RADIUS ও চলে না
            unset($data['password']);
            $data = ['host' => null, 'username' => null, 'api_port' => 8728, 'use_ssl' => false, 'auth' => 'local'] + $data;
        }
        $data['ppp_base_profile'] = ($data['ppp_base_profile'] ?? null) ?: 'default';
        if ($branch) {
            $data['branch_id'] = $branch;
        }

        return $data;
    }

    public static function row(Router $r): array
    {
        return $r->only(['id', 'name', 'link', 'hotspot_setup', 'host', 'api_port', 'use_ssl', 'username', 'mode', 'is_active', 'branch_id', 'auth', 'ppp_base_profile', 'hotspot_server', 'dhcp_server', 'lan_interface', 'notes',
            'status', 'identity', 'model', 'ros_version', 'serial', 'cpu_load', 'uptime', 'online_count', 'last_error']) + [
                'branch' => $r->branch?->name,
                'memory_percent' => $r->memory_total ? (int) round(100 * (1 - $r->memory_free / $r->memory_total)) : null,
                'last_seen_at' => $r->last_seen_at?->toIso8601String(), 'last_checked_at' => $r->last_checked_at?->toIso8601String(),
            ];
    }
}
