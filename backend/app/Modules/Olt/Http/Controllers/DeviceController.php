<?php

namespace App\Modules\Olt\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Jobs\PollDevice;
use App\Modules\Olt\Jobs\RunOnuCommand;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\NetworkPort;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Services\DevicePoller;
use App\Modules\Olt\Services\MacTable;
use App\Modules\Olt\Services\OnuCli;
use App\Modules\Olt\Services\OnuReader;
use App\Modules\Olt\Services\Snmp\SnmpConnector;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Services\Snmp\Usm;
use App\Modules\Olt\Support\OltSettings;
use App\Modules\Olt\Support\OnuCommands;
use App\Modules\Olt\Support\OnuProfiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;

/** Studio → নেটওয়ার্ক → OLT ও Switch: ডিভাইস, পোর্ট ও টুল */
class DeviceController extends Controller
{
    use ApiResponse;

    private const HOST = 'regex:/^[A-Za-z0-9][A-Za-z0-9.:-]*$/';

    private const OID = 'regex:/^\.?\d+(\.\d+)*$/';

    /** প্রোফাইলের ঘরে কমা দিয়ে কয়েকটা OID দেওয়া যায় */
    private const OIDS = 'regex:/^\s*\.?\d+(\.\d+)+(\s*,\s*\.?\d+(\.\d+)+)*\s*$/';

    public function __construct(private SnmpConnector $connector) {}

    public function index(Request $request): JsonResponse
    {
        $kind = $request->validate(['kind' => ['nullable', 'in:olt,switch']])['kind'] ?? null;
        $devices = NetworkDevice::with('branch:id,name')->when($kind, fn ($q) => $q->whereIn('type', $kind === 'olt' ? ['olt'] : ['switch', 'other']))
            ->orderByDesc('is_active')->orderBy('name')->get();
        $down = Onu::present()->whereIn('network_device_id', $devices->modelKeys())->whereIn('status', ['los', 'dying_gasp'])
            ->selectRaw('network_device_id, status, COUNT(*) AS n')->groupBy('network_device_id', 'status')->get()->groupBy('network_device_id');
        $weak = Onu::present()->level('bad')->whereIn('network_device_id', $devices->modelKeys())->selectRaw('network_device_id, COUNT(*) AS n')->groupBy('network_device_id')->pluck('n', 'network_device_id');
        $ports = NetworkPort::whereIn('network_device_id', $devices->modelKeys())
            ->selectRaw('network_device_id, COUNT(*) AS n, SUM(CASE WHEN oper_up = 1 THEN 1 ELSE 0 END) AS up, SUM(CASE WHEN watch = 1 AND oper_up = 0 THEN 1 ELSE 0 END) AS watched_down')->groupBy('network_device_id')->get()->keyBy('network_device_id');

        return $this->ok($devices->map(fn (NetworkDevice $d) => self::row($d) + [
            'los' => (int) ($down->get($d->id)?->firstWhere('status', 'los')?->n ?? 0), 'dying_gasp' => (int) ($down->get($d->id)?->firstWhere('status', 'dying_gasp')?->n ?? 0),
            'bad' => (int) ($weak[$d->id] ?? 0),
            'ports' => (int) ($ports[$d->id]->n ?? 0), 'ports_up' => (int) ($ports[$d->id]->up ?? 0), 'watched_down' => (int) ($ports[$d->id]->watched_down ?? 0),
        ]));
    }

    public function show(NetworkDevice $device): JsonResponse
    {
        return $this->ok(self::row($device->load('branch:id,name')));
    }

    /** ব্র্যান্ডের তালিকা ও তাদের SNMP ঘর */
    public function profiles(): JsonResponse
    {
        return $this->ok(collect(OnuProfiles::all())->map(fn ($p, $key) => ['key' => $key] + $p)->values());
    }

    public function store(Request $request): JsonResponse
    {
        $device = NetworkDevice::create($this->validated($request));
        PollDevice::dispatch($device->id, true);

        return $this->ok(self::row($device->refresh()), 'ডিভাইস যোগ হয়েছে, এক মিনিটের মধ্যে প্রথমবার পড়া হবে', [], 201);
    }

    public function update(Request $request, NetworkDevice $device): JsonResponse
    {
        $data = $this->validated($request, $device);
        if (empty($data['community'])) {
            unset($data['community']);
        }
        if (empty($data['write_community'])) { // খালি = আগেরটাই; মুছতে clear_write
            unset($data['write_community']);
        }
        if ($request->boolean('clear_write')) {
            $data['write_community'] = null;
        }
        $device->fill($data);
        if ($device->isDirty(['host', 'snmp_port', 'snmp_version', 'type'])) {
            $device->forceFill(['status' => 'unknown', 'fail_count' => 0, 'last_error' => null, 'ports_at' => null, 'onu_at' => null]);
        }
        $device->save();
        if (! $device->is_active) {
            $device->forceFill(['status' => 'unknown'])->saveQuietly();
            $this->clearAlerts($device);
        } elseif ($device->wasChanged()) {
            PollDevice::dispatch($device->id, true);
        }

        return $this->ok(self::row($device), 'ডিভাইস আপডেট হয়েছে');
    }

    /** তালিকা থেকে সরাসরি চালু বা বন্ধ (বন্ধ ডিভাইসের খোঁজ নেওয়া হয় না) */
    public function status(Request $request, NetworkDevice $device): JsonResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        $device->update(['is_active' => $active]);
        if ($active) {
            PollDevice::dispatch($device->id, true);
        } else {
            $device->forceFill(['status' => 'unknown'])->saveQuietly();
            $this->clearAlerts($device);
        }

        return $this->ok(self::row($device), $active ? 'ডিভাইস চালু হয়েছে' : 'ডিভাইস বন্ধ করা হয়েছে');
    }

    public function destroy(NetworkDevice $device): JsonResponse
    {
        DB::transaction(function () use ($device) {
            $this->clearAlerts($device);
            Onu::where('network_device_id', $device->id)->delete();
            NetworkPort::where('network_device_id', $device->id)->delete();
            $device->delete();
        });

        return $this->ok(null, 'ডিভাইস মুছে ফেলা হয়েছে। ডিভাইসের ভেতরে কিছু বদলানো হয়নি।');
    }

    /** ফর্মের তথ্য দিয়ে (সংরক্ষণের আগেই) পরীক্ষা; শুধু পড়ে */
    public function test(Request $request): JsonResponse
    {
        $saved = $request->filled('id') ? NetworkDevice::findOrFail($request->integer('id')) : null;
        $data = $this->validated($request, $saved);
        $probe = new NetworkDevice(array_filter($data, fn ($v) => $v !== null));
        $probe->community = $data['community'] ?? $saved?->community;
        try {
            $client = $this->connector->open($probe, 2);
            $r = $client->get(array_values(DevicePoller::SYS));
            $client->close();
        } catch (SnmpException $e) {
            return $this->fail($e->getMessage(), 422);
        }
        $clean = fn ($v) => $v === null ? null : OnuReader::printable($v);

        return $this->ok(['name' => $clean($r[DevicePoller::SYS['name']]), 'descr' => $clean($r[DevicePoller::SYS['descr']]),
            'uptime_seconds' => intdiv((int) $r[DevicePoller::SYS['uptime']], 100)], 'ডিভাইস সাড়া দিয়েছে');
    }

    public function poll(NetworkDevice $device): JsonResponse
    {
        PollDevice::dispatch($device->id, true);

        return $this->ok(null, 'লাইনে দেওয়া হয়েছে, এক মিনিটের মধ্যে আপডেট হবে');
    }

    public function ports(NetworkDevice $device): JsonResponse
    {
        return $this->ok($device->ports()->orderBy('if_index')->get()->map(fn (NetworkPort $p) => $p->only(['id', 'if_index', 'name', 'alias', 'admin_up', 'oper_up', 'speed_mbps', 'watch', 'in_bps', 'out_bps'])
            + ['changed_at' => $p->changed_at?->toIso8601String(), 'counted_at' => $p->counted_at?->toIso8601String()]));
    }

    /** পোর্ট বন্ধ হলে অ্যালার্ট দেবে কি না */
    public function watch(Request $request, NetworkDevice $device, NetworkPort $port, DevicePoller $poller): JsonResponse
    {
        abort_unless($port->network_device_id === $device->id, 404);
        $port->update(['watch' => $request->validate(['watch' => ['required', 'boolean']])['watch']]);
        $poller->watch($device, $port);
        AuditLogger::log('updated', $device, [], ['port' => $port->name, 'watch' => $port->watch]);

        return $this->ok(null, $port->watch ? "{$port->name} বন্ধ হলে জানানো হবে" : "{$port->name} আর নজরে নেই");
    }

    /** লাইভ গ্রাফ: আগের বারের কাউন্টারের সাথে তুলনা; প্রথমবার মান থাকে না */
    public function live(NetworkDevice $device, NetworkPort $port): JsonResponse
    {
        abort_unless($port->network_device_id === $device->id, 404);

        return $this->read($device, function ($client) use ($port) {
            [$in, $out] = DevicePoller::octets($client, $port->if_index);
            $at = microtime(true);
            $key = "port.live.{$port->id}";
            $old = Cache::get($key);
            // অনেক switch কাউন্টার কয়েক সেকেন্ড পরপর বদলায়; না বদলালে আগের গতিই দেখানো হয়
            if ($old && $old['in'] === $in && $old['out'] === $out && $at - $old['at'] < 15) {
                return ['at' => now()->toIso8601String(), 'rx' => $old['rx'], 'tx' => $old['tx']];
            }
            $rate = fn (?int $new, ?int $was) => $old && $new !== null && $was !== null && $new >= $was ? (int) round(($new - $was) * 8 / max(0.5, $at - $old['at'])) : null;
            $row = ['in' => $in, 'out' => $out, 'at' => $at, 'rx' => $rate($in, $old['in'] ?? null), 'tx' => $rate($out, $old['out'] ?? null)];
            Cache::put($key, $row, 60);

            return ['at' => now()->toIso8601String(), 'rx' => $row['rx'], 'tx' => $row['tx']];
        });
    }

    /** PON পোর্ট অনুযায়ী ONU এর সারাংশ */
    public function pons(NetworkDevice $device): JsonResponse
    {
        $bad = OltSettings::get('signal_bad');
        $rows = Onu::where('network_device_id', $device->id)->present()->groupBy('port')->selectRaw("port, COUNT(*) AS total,
            SUM(CASE WHEN status = 'online' THEN 1 ELSE 0 END) AS online, SUM(CASE WHEN status = 'los' THEN 1 ELSE 0 END) AS los,
            SUM(CASE WHEN status = 'dying_gasp' THEN 1 ELSE 0 END) AS dying_gasp, SUM(CASE WHEN status = 'online' AND rx_power < ? THEN 1 ELSE 0 END) AS bad,
            AVG(CASE WHEN status = 'online' THEN rx_power END) AS avg_rx, MIN(CASE WHEN status = 'online' THEN rx_power END) AS min_rx, MAX(distance_m) AS max_distance", [$bad])->get();

        return $this->ok($rows->sortBy('port', SORT_NATURAL)->values()->map(fn ($r) => [
            'port' => $r->port, 'total' => (int) $r->total, 'online' => (int) $r->online, 'los' => (int) $r->los, 'dying_gasp' => (int) $r->dying_gasp, 'bad' => (int) $r->bad,
            'avg_rx' => $r->avg_rx === null ? null : round((float) $r->avg_rx, 2), 'min_rx' => $r->min_rx === null ? null : (float) $r->min_rx, 'max_distance' => $r->max_distance,
        ]));
    }

    public function macs(NetworkDevice $device, MacTable $table): JsonResponse
    {
        return $this->read($device, fn ($client) => $table->read($device, $client));
    }

    /** SNMP পরীক্ষা: প্রোফাইলের প্রতিটা ঘরে কী আসে */
    public function probe(NetworkDevice $device, OnuReader $reader): JsonResponse
    {
        if (! $profile = $device->onuProfile()) {
            return $this->fail('OLT এর ব্র্যান্ড বাছা নেই', 409);
        }

        return $this->read($device, fn ($client) => $reader->probe($client, $profile));
    }

    /** একটা OID এর নিচে কী আছে, প্রথম ২০০ সারি */
    public function walk(Request $request, NetworkDevice $device): JsonResponse
    {
        $oid = trim($request->validate(['oid' => ['required', 'string', 'max:200', self::OID]])['oid'], '.');

        return $this->read($device, function ($client) use ($oid) {
            $rows = $client->walk($oid, 200, 15) ?: array_filter($client->get([$oid]), fn ($v) => $v !== null);

            return array_map(fn ($found, $value) => ['oid' => $found, 'value' => OnuReader::printable($value)], array_keys($rows), $rows);
        });
    }

    /** সার্ভার থেকে ডিভাইসে ping */
    public function ping(NetworkDevice $device): JsonResponse
    {
        $process = new Process(PHP_OS_FAMILY === 'Windows' ? ['ping', '-n', '4', '-w', '1500', $device->host] : ['ping', '-c', '4', '-W', '2', $device->host], timeout: 15);
        $process->run();
        // Windows এর ping ভাষা অনুযায়ী লেখে, তাই শুধু সময়গুলো নেওয়া হয়
        preg_match_all('/[=<]\s*(\d+(?:\.\d+)?)\s*ms.*?TTL|ttl=\d+\s+time[=<](\d+(?:\.\d+)?)\s*ms/i', $process->getOutput(), $m, PREG_SET_ORDER);
        $times = array_map(fn ($x) => (float) ($x[1] !== '' ? $x[1] : $x[2]), $m);

        return $this->ok(['sent' => 4, 'received' => count($times), 'avg_ms' => $times ? round(array_sum($times) / count($times), 1) : null, 'times' => $times]);
    }

    // ── ONU authorize / deregister / VLAN (OLT এর কমান্ড লাইনে) ──────────

    /** ব্র্যান্ডভিত্তিক কমান্ডের নমুনা ও কোন কাজে কোন ঘর লাগে */
    public function commands(): JsonResponse
    {
        return $this->ok(['needs' => OnuCommands::NEEDS, 'templates' => OnuCommands::all()]);
    }

    /** শেষবার পাঠানো কমান্ডের ফল (OLT যা লিখেছে) */
    public function commandResult(NetworkDevice $device): JsonResponse
    {
        return $this->ok(Cache::get(RunOnuCommand::key($device->id)));
    }

    /** কমান্ড পাঠানো; preview হলে শুধু দেখায়, পাঠায় না */
    public function onuCommand(Request $request, NetworkDevice $device): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(OnuCommands::ACTIONS)], 'preview' => ['sometimes', 'boolean'], 'onu_id' => ['nullable', 'integer'],
            'slot' => ['nullable', 'string', 'max:10'], 'pon' => ['nullable', 'string', 'max:10'], 'onu' => ['nullable', 'string', 'max:10'],
            'sn' => ['nullable', 'string', 'max:32'], 'mac' => ['nullable', 'string', 'max:32'], 'name' => ['nullable', 'string', 'max:40'],
            'vlan' => ['nullable', 'integer', 'between:1,4094'], 'profile' => ['nullable', 'string', 'max:40'],
        ]);
        $onu = ($id = $data['onu_id'] ?? null) ? Onu::where('network_device_id', $device->id)->findOrFail($id) : null;
        $values = self::values($data, $onu);
        if ($why = OnuCli::check($device, $data['action'], $values)) {
            return $this->fail($why, 409);
        }
        $commands = OnuCli::commands($device, $data['action'], $values);
        if ($request->boolean('preview')) {
            return $this->ok(['commands' => $commands]);
        }
        RunOnuCommand::dispatch($device->id, $data['action'], $commands, $onu?->id);
        AuditLogger::log('onu_command', $device, [], ['action' => $data['action'], 'onu' => $values['onu'] ?? null, 'port' => $values['pon'] ?? null, 'commands' => $commands]);

        return $this->ok(['commands' => $commands], 'কমান্ড পাঠানো হচ্ছে। এক মিনিটের মধ্যে ফল দেখা যাবে।');
    }

    /** ONU বাছা থাকলে তার তথ্য ধরে নেওয়া হয়, ফর্মে দেওয়া মান আগে */
    private static function values(array $data, ?Onu $onu): array
    {
        $parts = $onu ? array_values(array_filter(preg_split('/\D+/', (string) $onu->port), fn ($v) => $v !== '')) : [];
        $from = $onu ? ['slot' => count($parts) > 1 ? $parts[0] : '0', 'pon' => $parts ? end($parts) : null, 'onu' => $onu->onu_no,
            'sn' => $onu->serial, 'mac' => $onu->mac, 'name' => $onu->name] : [];

        return array_filter(array_merge($from, array_filter($data, fn ($v) => $v !== null && $v !== '')), fn ($v) => $v !== null && $v !== '');
    }

    public function settings(): JsonResponse
    {
        return $this->ok(OltSettings::all());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_minutes' => ['required', 'integer', 'between:1,60'], 'onu_minutes' => ['required', 'integer', 'between:5,240'],
            'signal_good' => ['required', 'numeric', 'between:-40,0'], 'signal_bad' => ['required', 'numeric', 'between:-40,0', 'lt:signal_good'],
            'mass_down' => ['required', 'integer', 'between:2,100'], 'signal_alert' => ['required', 'boolean'], 'history_days' => ['required', 'integer', 'between:7,730'],
            'traps' => ['sometimes', 'boolean'], 'trap_port' => ['sometimes', 'integer', 'between:1,65535'],
        ], ['signal_bad.lt' => 'খারাপ সিগনালের সীমা ভালো সিগনালের সীমার চেয়ে কম হতে হবে']);
        $old = OltSettings::all();
        $changed = array_filter($data, fn ($value, $key) => $value != $old[$key], ARRAY_FILTER_USE_BOTH);
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(OltSettings::GROUP, $key, $value);
            }
        });
        if ($changed) {
            AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed + ['group' => OltSettings::GROUP]);
        }

        return $this->ok(OltSettings::all(), 'OLT সেটিংস সংরক্ষণ হয়েছে');
    }

    // ────────────────────────────────

    /** ছোট পড়ার কাজ সরাসরি, অল্প timeout এ */
    private function read(NetworkDevice $device, callable $work): JsonResponse
    {
        if (! $device->is_active) {
            return $this->fail('ডিভাইস নিষ্ক্রিয়', 409);
        }
        try {
            $client = $this->connector->open($device, 2);
            $data = $work($client);
            $client->close();
        } catch (SnmpException $e) {
            return $this->fail($e->getMessage(), 502);
        }

        return $this->ok($data);
    }

    private function clearAlerts(NetworkDevice $device): void
    {
        $ports = $device->ports()->pluck('id')->map(fn ($id) => "port:down:{$id}");
        Alert::active()->where(fn ($q) => $q->whereIn('key', ["device:offline:{$device->id}", "onu:signal:{$device->id}", ...$ports])->orWhere('key', 'like', "pon:down:{$device->id}:%"))
            ->update(['status' => 'resolved', 'resolved_at' => now()]);
    }

    private function validated(Request $request, ?NetworkDevice $device = null): array
    {
        $olt = $request->input('type') === 'olt';
        $v3 = $request->input('snmp_version') === '3';
        $saved = $device?->snmp_v3 ?? [];
        $data = $request->validate([
            'type' => ['required', Rule::in(NetworkDevice::TYPES)], 'name' => ['required', 'string', 'max:100'], 'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'host' => ['required', 'string', 'max:100', self::HOST], 'snmp_port' => ['required', 'integer', 'between:1,65535'], 'snmp_version' => ['required', 'in:1,2c,3'],
            'community' => [$v3 || (string) $device?->community !== '' ? 'nullable' : 'required', 'string', 'max:100'], 'write_community' => ['nullable', 'string', 'max:100'],
            'snmp_v3' => ['exclude_unless:snmp_version,3', 'required', 'array:user,auth,auth_key,priv,priv_key,write'], 'snmp_v3.user' => ['required_if:snmp_version,3', 'string', 'max:32'],
            'snmp_v3.auth' => ['nullable', 'required_with:snmp_v3.priv', Rule::in(array_keys(Usm::AUTH))], 'snmp_v3.priv' => ['nullable', Rule::in(Usm::PRIV)],
            'snmp_v3.auth_key' => ['nullable', 'string', 'min:8', 'max:100', Rule::requiredIf($v3 && $request->filled('snmp_v3.auth') && empty($saved['auth_key']))],
            'snmp_v3.priv_key' => ['nullable', 'string', 'min:8', 'max:100', Rule::requiredIf($v3 && $request->filled('snmp_v3.priv') && empty($saved['priv_key']))],
            'snmp_v3.write' => ['nullable', 'boolean'],
            'profile' => [$olt ? 'required' : 'nullable', Rule::in(array_keys(OnuProfiles::all()))],
            'profile_custom' => ['nullable', 'array:index,fields,reboot'],
            'profile_custom.index' => ['required_with:profile_custom', Rule::in(OnuProfiles::INDEXES)],
            'profile_custom.fields' => ['required_with:profile_custom', 'array:'.implode(',', OnuProfiles::FIELDS)],
            'profile_custom.fields.*' => ['array:oid,mul,add,map'],
            'profile_custom.fields.*.oid' => ['required', 'string', 'max:300', self::OIDS],
            'profile_custom.fields.*.mul' => ['nullable', 'numeric'], 'profile_custom.fields.*.add' => ['nullable', 'numeric'],
            'profile_custom.fields.*.map' => ['nullable', 'array', 'max:50'], 'profile_custom.fields.*.map.*' => [Rule::in(OnuProfiles::STATUSES)],
            'profile_custom.reboot' => ['nullable', 'array:oid,value'],
            'profile_custom.reboot.oid' => ['required_with:profile_custom.reboot', 'string', 'max:200', self::OID], 'profile_custom.reboot.value' => ['required_with:profile_custom.reboot', 'integer'],
            'cli' => ['nullable', 'array:host,port,user,password,enable'], 'cli.host' => ['nullable', 'string', 'max:100', self::HOST],
            'cli.port' => ['nullable', 'integer', 'between:1,65535'], 'cli.user' => ['nullable', 'string', 'max:40'],
            'cli.password' => ['nullable', 'string', 'max:100'], 'cli.enable' => ['nullable', 'string', 'max:100'],
            'cli_commands' => ['nullable', 'array:'.implode(',', OnuCommands::ACTIONS)], 'cli_commands.*' => ['array', 'max:30'],
            'cli_commands.*.*' => ['string', 'max:200', 'regex:/^[^\r\n;]*$/'],
            'is_active' => ['sometimes', 'boolean'], 'notes' => ['nullable', 'string', 'max:500'],
        ], ['host.regex' => 'IP বা হোস্টের নাম দিন', 'profile.required' => 'OLT এর ব্র্যান্ড বাছুন', 'profile_custom.fields.*.oid.regex' => 'OID সংখ্যা ও ডট দিয়ে লিখুন, যেমন 1.3.6.1.4.1…',
            'snmp_v3.user.required_if' => 'ইউজারের নাম দিন', 'snmp_v3.auth.required_with' => 'privacy চালু করতে auth ও লাগে',
            'snmp_v3.auth_key.required' => 'auth পাসওয়ার্ড দিন', 'snmp_v3.priv_key.required' => 'privacy পাসওয়ার্ড দিন',
            'snmp_v3.auth_key.min' => 'কমপক্ষে ৮ অক্ষর', 'snmp_v3.priv_key.min' => 'কমপক্ষে ৮ অক্ষর']);
        if ($v3) {
            $new = $data['snmp_v3'];
            $data['snmp_v3'] = ['user' => $new['user'], 'auth' => $new['auth'] ?? null, 'priv' => $new['priv'] ?? null, 'write' => ! empty($new['write']),
                'auth_key' => empty($new['auth']) ? null : ($new['auth_key'] ?? $saved['auth_key']), 'priv_key' => empty($new['priv']) ? null : ($new['priv_key'] ?? $saved['priv_key'])];
            $data['community'] ??= $device ? null : '';
        } else {
            $data['snmp_v3'] = null;
        }
        if (! $olt) {
            $data['profile'] = $data['profile_custom'] = null;
        } elseif (! empty($data['profile_custom'])) {
            foreach ($data['profile_custom']['fields'] as &$field) { // খালি ঘর না রেখে, সংখ্যা সংখ্যা হিসেবেই
                $field = array_filter(['oid' => preg_replace('/\s+/', ' ', trim($field['oid'])), 'mul' => isset($field['mul']) ? (float) $field['mul'] : null,
                    'add' => isset($field['add']) ? (float) $field['add'] : null, 'map' => $field['map'] ?? null], fn ($v) => $v !== null);
            }
            unset($field);
            $data['profile_custom'] = array_filter($data['profile_custom']);
        } else {
            $data['profile_custom'] = null;
        }
        if (! $olt) {
            $data['cli'] = $data['cli_commands'] = null;
        } else {
            $saved_cli = $device?->cli ?? [];
            $cli = array_filter($data['cli'] ?? [], fn ($v) => $v !== null && $v !== '');
            foreach (['password', 'enable'] as $secret) { // খালি = আগেরটাই থাকবে
                $cli[$secret] ??= $saved_cli[$secret] ?? null;
            }
            $data['cli'] = array_filter($cli, fn ($v) => $v !== null && $v !== '') ?: null;
            $data['cli_commands'] = array_filter(array_map(
                fn ($lines) => array_values(array_filter(array_map(fn ($l) => trim((string) $l), (array) $lines), fn ($l) => $l !== '')),
                $data['cli_commands'] ?? []
            )) ?: null;
        }
        if ($branch = $request->user()->branch_id) {
            $data['branch_id'] = $branch;
        }

        return $data;
    }

    private static function row(NetworkDevice $d): array
    {
        return $d->only(['id', 'type', 'name', 'host', 'snmp_port', 'snmp_version', 'profile', 'profile_custom', 'is_active', 'branch_id', 'notes',
            'status', 'sys_name', 'sys_descr', 'uptime_seconds', 'onu_total', 'onu_online', 'last_error', 'onu_error']) + [
                'branch' => $d->branch?->name, 'profile_label' => $d->onuProfile()['label'] ?? null, 'has_write' => $d->writable(),
                'snmp_v3' => $d->snmp_v3 ? array_intersect_key($d->snmp_v3, array_flip(['user', 'auth', 'priv', 'write'])) : null,
                'can_reboot' => $d->writable() && isset($d->onuProfile()['reboot']), 'can_command' => $d->cliReady(),
                'cli' => $d->cli ? ['host' => $d->cli['host'] ?? null, 'port' => $d->cli['port'] ?? null, 'user' => $d->cli['user'] ?? null,
                    'has_password' => ! empty($d->cli['password']), 'has_enable' => ! empty($d->cli['enable'])] : null,
                'cli_commands' => $d->cli_commands,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(), 'last_checked_at' => $d->last_checked_at?->toIso8601String(), 'onu_at' => $d->onu_at?->toIso8601String(), 'last_trap_at' => $d->last_trap_at?->toIso8601String(),
            ];
    }
}
