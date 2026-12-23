<?php

namespace App\Modules\Olt\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Olt\Jobs\RebootOnu;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Models\OnuSignal;
use App\Modules\Olt\Services\OnuLinker;
use App\Modules\Olt\Services\OnuReader;
use App\Modules\Olt\Services\Snmp\SnmpConnector;
use App\Modules\Olt\Services\Snmp\SnmpException;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studio → নেটওয়ার্ক → OLT / ONU: ONU এর তালিকা, সিগন্যাল, কাস্টমারের সাথে জোড়া; আর কাস্টমারের প্রোফাইল ও স্টাফ অ্যাপে তার ONU */
class OnuController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.device_id' => ['nullable', 'integer'], 'filter.port' => ['nullable', 'string', 'max:60'], 'filter.state' => ['nullable', 'in:online,down,offline,los,dying_gasp,unknown,removed'],
            'filter.level' => ['nullable', 'in:good,weak,bad'], 'filter.linked' => ['nullable', 'boolean'], 'filter.search' => ['nullable', 'string', 'max:100'],
        ])['filter'] ?? [];
        $state = $f['state'] ?? null;
        $query = $this->visible()->with(['device:id,name', 'service.customer:id,code,name,mobile'])
            ->when($state === 'removed', fn ($q) => $q->whereNotNull('removed_at'), fn ($q) => $q->present())
            ->when($state === 'down', fn ($q) => $q->whereIn('status', Onu::DOWN))
            ->when($state && ! in_array($state, ['down', 'removed'], true), fn ($q) => $q->where('status', $state))
            ->when($f['device_id'] ?? null, fn ($q, $v) => $q->where('network_device_id', $v))
            ->when($f['port'] ?? null, fn ($q, $v) => $q->where('port', $v))
            ->when($f['level'] ?? null, fn ($q, $v) => $q->level($v))
            ->when(isset($f['linked']), fn ($q) => $f['linked'] ? $q->whereNotNull('customer_service_id') : $q->whereNull('customer_service_id'))
            ->when(trim($f['search'] ?? ''), function ($q, $v) {
                $code = preg_replace('/[^0-9A-Za-z]/', '', $v);
                $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('serial', 'like', "%{$v}%")
                    ->when(strlen($code) >= 4, fn ($x) => $x->orWhere('ident', 'like', '%'.(Onu::canonical($code) ?? $code).'%')) // MAC যেভাবেই লেখা হোক
                    ->orWhereHas('service', fn ($s) => $s->where('username', 'like', "%{$v}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%")->orWhere('mobile', 'like', "%{$v}%"))));
            });
        isset($f['level']) ? $query->orderBy('rx_power') : $query->orderBy('network_device_id')->orderByRaw('LENGTH(port)')->orderBy('port')->orderBy('onu_no');
        $page = $query->orderBy('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (Onu $o) => self::row($o)), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function summary(): JsonResponse
    {
        return $this->ok(self::counts(fn () => $this->visible()));
    }

    /** ড্যাশবোর্ডেও এটাই */
    public static function counts(?callable $query = null): array
    {
        $q = $query ?? fn () => Onu::query()->whereIn('network_device_id', NetworkDevice::where('is_active', true)->select('id'));
        $by = $q()->present()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        return [
            'total' => (int) $by->sum(), 'online' => (int) ($by['online'] ?? 0), 'offline' => (int) ($by['offline'] ?? 0) + (int) ($by['unknown'] ?? 0),
            'los' => (int) ($by['los'] ?? 0), 'dying_gasp' => (int) ($by['dying_gasp'] ?? 0),
            'weak' => $q()->present()->level('weak')->count(), 'bad' => $q()->present()->level('bad')->count(),
            'unlinked' => $q()->present()->whereNull('customer_service_id')->count(),
        ];
    }

    public function show(Request $request, int $onu): JsonResponse
    {
        $onu = $this->find($onu);
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'in:1,7,30,90']])['days'] ?? 7);

        return $this->ok(self::row($onu) + ['history' => self::history($onu, $days), 'can_reboot' => self::canReboot($onu), 'limits' => self::limits()]);
    }

    /** এই মুহূর্তের সিগন্যাল, সরাসরি OLT থেকে */
    public function live(int $onu, SnmpConnector $connector, OnuReader $reader): JsonResponse
    {
        return $this->measure($this->find($onu), $connector, $reader);
    }

    /** হাতে কাস্টমারের সাথে জোড়া বা খোলা; auto = আবার নিজে থেকে মেলাক */
    public function link(Request $request, int $onu, OnuLinker $linker): JsonResponse
    {
        $onu = $this->find($onu);
        $data = $request->validate(['customer_service_id' => ['nullable', 'integer'], 'auto' => ['sometimes', 'boolean']]);
        $old = $onu->only(['customer_service_id', 'link_source']);
        if ($data['auto'] ?? false) {
            $onu->update(['customer_service_id' => null, 'link_source' => null]);
            $linker->link($onu->device);
        } elseif ($id = $data['customer_service_id'] ?? null) {
            $service = CustomerService::with('customer:id,name')->findOrFail($id); // নিজের ব্রাঞ্চের কাস্টমার
            $onu->update(['customer_service_id' => $service->id, 'link_source' => 'manual']);
        } else {
            $onu->update(['customer_service_id' => null, 'link_source' => 'none']);
        }
        $onu->refresh();
        AuditLogger::log('onu_linked', $onu, $old, $onu->only(['customer_service_id', 'link_source']) + ['onu' => $onu->serial ?? $onu->mac ?? $onu->port]);

        return $this->ok(self::row($onu->load('service.customer')), $onu->customer_service_id ? 'ONU কাস্টমারের সাথে জোড়া হয়েছে' : 'ONU কারও সাথে জোড়া নেই');
    }

    public function reboot(int $onu): JsonResponse
    {
        $onu = $this->find($onu);
        if (! self::canReboot($onu)) {
            return $this->fail('এই OLT এ রিবুট করা যাচ্ছে না। OLT এর লেখার community দিন, আর ব্র্যান্ডটি রিবুট সাপোর্ট করে কি না দেখুন।', 409);
        }
        RebootOnu::dispatch($onu->id);
        AuditLogger::log('onu_reboot', $onu, [], ['onu' => $onu->serial ?? $onu->mac ?? $onu->port, 'device' => $onu->device->name]);

        return $this->ok(null, 'রিবুটের কমান্ড পাঠানো হচ্ছে। ONU চালু হতে ২-৩ মিনিট লাগে।');
    }

    // ── এক কাস্টমার ──────────────────────────────────────

    /** প্রোফাইলের কানেকশন কার্ডে */
    public function service(Request $request, CustomerService $service): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'in:1,7,30,90']])['days'] ?? 7);
        $onus = Onu::with('device')->present()->where('customer_service_id', $service->id)->get();

        return $this->ok(['limits' => self::limits(), 'onus' => $onus->map(fn (Onu $o) => $o->summary() + ['device' => $o->device?->name, 'can_reboot' => self::canReboot($o), 'history' => self::history($o, $days)])]);
    }

    public function serviceLive(CustomerService $service, int $onu, SnmpConnector $connector, OnuReader $reader): JsonResponse
    {
        return $this->measure(Onu::with('device')->present()->where('customer_service_id', $service->id)->findOrFail($onu), $connector, $reader);
    }

    /** কাস্টমারের কানেকশনগুলোর ONU, ছোট করে (স্টাফ অ্যাপ) @return array<int, array> service_id => ONU */
    public static function forServices(array $serviceIds): array
    {
        return Onu::present()->whereIn('customer_service_id', $serviceIds)->orderByRaw("status = 'online'")->get()
            ->mapWithKeys(fn (Onu $o) => [$o->customer_service_id => $o->summary()])->all();
    }

    // ────────────────────────────────

    private function measure(Onu $onu, SnmpConnector $connector, OnuReader $reader): JsonResponse
    {
        $profile = $onu->device?->is_active ? $onu->device->onuProfile() : null;
        if (! $profile) {
            return $this->fail('OLT নিষ্ক্রিয়', 409);
        }
        try {
            $client = $connector->open($onu->device, 2);
            $r = $reader->one($client, $profile, $onu->snmp_index);
            $client->close();
        } catch (SnmpException $e) {
            return $this->fail($e->getMessage(), 502);
        }

        return $this->ok(['at' => now()->toIso8601String(), 'status' => $r['status'], 'rx_power' => $r['rx'], 'olt_rx_power' => $r['olt_rx'], 'tx_power' => $r['tx'],
            'temperature' => $r['temperature'], 'distance_m' => $r['distance'], 'level' => $r['status'] === 'online' ? OltSettings::level($r['rx']) : null]);
    }

    private function visible(): Builder
    {
        return Onu::query()->whereIn('network_device_id', NetworkDevice::select('id'));
    }

    private function find(int $id): Onu
    {
        return $this->visible()->with(['device', 'service.customer'])->findOrFail($id);
    }

    private static function canReboot(Onu $onu): bool
    {
        return ! $onu->removed_at && $onu->device?->is_active && $onu->device->write_community && isset($onu->device->onuProfile()['reboot']);
    }

    private static function limits(): array
    {
        return ['good' => OltSettings::get('signal_good'), 'bad' => OltSettings::get('signal_bad')];
    }

    private static function history(Onu $onu, int $days): array
    {
        return OnuSignal::where('onu_id', $onu->id)->where('at', '>=', now()->subDays($days))->orderBy('at')->orderBy('id')->limit(5000)->get()
            ->map(fn (OnuSignal $s) => ['at' => $s->at->toIso8601String(), 'status' => $s->status, 'rx' => $s->rx_power, 'olt_rx' => $s->olt_rx_power])->all();
    }

    private static function row(Onu $o): array
    {
        $customer = $o->service?->customer;

        return $o->summary() + [
            'device_id' => $o->network_device_id, 'device' => $o->device?->name, 'removed_at' => $o->removed_at?->toIso8601String(),
            'service' => $o->service?->only(['id', 'username']), 'customer' => $customer?->only(['id', 'code', 'name', 'mobile']),
        ];
    }
}
