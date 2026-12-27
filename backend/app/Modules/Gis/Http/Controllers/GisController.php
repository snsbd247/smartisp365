<?php

namespace App\Modules\Gis\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\FiberCore;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Services\FiberService;
use App\Modules\Gis\Services\GisView;
use App\Modules\Gis\Support\GisSettings;
use App\Modules\Olt\Models\NetworkDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → ম্যাপ ও ফাইবার (`gis.view` / `gis.manage`) */
class GisController extends Controller
{
    use ApiResponse;

    public function __construct(private GisView $view, private FiberService $fiber) {}

    public function map(Request $request): JsonResponse
    {
        return $this->ok($this->view->map($request->user()->can('customers.view')) + ['olts' => $this->view->olts()]);
    }

    public function trace(int $service): JsonResponse
    {
        return $this->ok($this->view->trace(CustomerService::with('customer')->findOrFail($service)));
    }

    public function impact(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'in:node,cable,core,splitter,pon'], 'id' => ['required', 'integer'], 'port' => ['nullable', 'string', 'max:60', 'required_if:type,pon']]);

        return $this->ok($this->view->impact($data['type'], (int) $data['id'], $data['port'] ?? null));
    }

    /** জোড়া লাগানোর জন্য কাস্টমার খোঁজা */
    public function services(Request $request): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) $request->input('search'));
        if (mb_strlen($search) < 2) {
            return $this->ok([]);
        }
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = CustomerService::with('customer:id,code,name,mobile')->whereHas('customer', fn ($q) => $q->where('status', '!=', 'left')
            ->where(fn ($q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('customer_services.username', 'like', $like)))
            ->orderBy('id')->limit(20)->get();
        $joined = DB::table('splice_ends')->join('map_nodes', 'map_nodes.id', '=', 'splice_ends.map_node_id')->whereIn('end_key', $rows->map(fn ($s) => "svc:{$s->id}"))->pluck('map_nodes.name', 'end_key');

        return $this->ok($rows->map(fn ($s) => $s->only(['id', 'username']) + ['customer' => $s->customer->only(['id', 'code', 'name']), 'joined_at' => $joined["svc:{$s->id}"] ?? null]));
    }

    // ---- জায়গা ----

    public function node(int $node): JsonResponse
    {
        return $this->ok($this->view->node(MapNode::with('device:id,name,status')->findOrFail($node)));
    }

    public function storeNode(Request $request): JsonResponse
    {
        $node = MapNode::create($this->nodeData($request) + ['created_by' => $request->user()->id]);

        return $this->ok($this->view->node($node), 'ম্যাপে বসানো হয়েছে', [], 201);
    }

    public function updateNode(Request $request, int $node): JsonResponse
    {
        $node = MapNode::findOrFail($node);
        $data = $this->nodeData($request, $node);
        if ($node->type === 'olt' && $data['type'] !== 'olt' && DB::table('splice_ends')->where('map_node_id', $node->id)->where('end_key', 'like', 'pon:%')->exists()) {
            throw ValidationException::withMessages(['type' => 'PON এ লাইন জোড়া আছে, তাই ধরন বদলানো যাবে না']);
        }
        $node->update($data);

        return $this->ok($this->view->node($node->refresh()), 'সংরক্ষণ হয়েছে');
    }

    public function destroyNode(int $node): JsonResponse
    {
        $this->fiber->deleteNode(MapNode::findOrFail($node));

        return $this->ok(null, 'ম্যাপ থেকে সরানো হয়েছে');
    }

    // ---- ক্যাবল ----

    public function cables(Request $request): JsonResponse
    {
        $filter = $request->validate(['filter.search' => ['nullable', 'string', 'max:100'], 'filter.status' => ['nullable', Rule::in(FiberCable::STATUSES)]])['filter'] ?? [];
        $page = FiberCable::with(['from', 'to'])->when($filter['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when(trim($filter['search'] ?? ''), fn ($q, $s) => $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%'))->orderBy('name')->orderBy('id')->paginate($this->perPage($request));
        $used = $this->view->usedCores();

        return $this->ok($page->getCollection()->map(fn (FiberCable $c) => $this->cable($c) + ['used' => $used[$c->id] ?? 0]), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function showCable(int $cable): JsonResponse
    {
        $cable = FiberCable::with(['from', 'to'])->findOrFail($cable);
        $cores = $cable->cores()->orderBy('number')->get();
        $ends = DB::table('splice_ends as me')->join('splice_ends as other', fn ($j) => $j->on('other.splice_id', '=', 'me.splice_id')->on('other.id', '!=', 'me.id'))
            ->whereIn('me.end_key', $cores->map(fn ($c) => "core:{$c->id}"))->get(['me.end_key', 'me.map_node_id', 'other.end_key as other']);
        $labels = $this->fiber->labels($ends->pluck('other')->all());
        $at = fn (FiberCore $c, int $node) => ($e = $ends->first(fn ($e) => $e->end_key === "core:{$c->id}" && $e->map_node_id === $node)) ? $labels[$e->other] : null;

        return $this->ok($this->cable($cable) + ['cores' => $cores->map(fn (FiberCore $c) => $c->only(['id', 'number', 'status', 'note'])
            + ['from' => $at($c, $cable->from_node_id), 'to' => $at($c, $cable->to_node_id)])]);
    }

    public function storeCable(Request $request): JsonResponse
    {
        $cable = $this->fiber->saveCable(new FiberCable, $this->cableData($request), $request->user());

        return $this->ok($this->cable($cable), 'ক্যাবল যোগ হয়েছে', [], 201);
    }

    public function updateCable(Request $request, int $cable): JsonResponse
    {
        return $this->ok($this->cable($this->fiber->saveCable(FiberCable::findOrFail($cable), $this->cableData($request), $request->user())), 'সংরক্ষণ হয়েছে');
    }

    public function destroyCable(int $cable): JsonResponse
    {
        $this->fiber->deleteCable(FiberCable::findOrFail($cable));

        return $this->ok(null, 'ক্যাবল মুছে ফেলা হয়েছে');
    }

    /** ক্যাবলের মাঝে জায়গা বসানো: আগের কোনো জায়গা (node_id) বা নতুন (node) */
    public function splitCable(Request $request, int $cable): JsonResponse
    {
        $cable = FiberCable::with(['from', 'to'])->findOrFail($cable);
        $id = $request->validate(['node_id' => ['nullable', 'integer', 'required_without:type']])['node_id'] ?? null;
        $rest = DB::transaction(fn () => $this->fiber->split($cable, $id ? MapNode::findOrFail($id)
            : MapNode::create($this->nodeData($request) + ['created_by' => $request->user()->id]), $request->user()));

        return $this->ok(['node_id' => $rest->from_node_id, 'cable_id' => $rest->id], 'ক্যাবল দুই ভাগ হয়েছে, আগের লাইনগুলো জোড়া আছে', [], 201);
    }

    public function updateCore(Request $request, int $core): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(FiberCore::STATUSES)], 'note' => ['nullable', 'string', 'max:200']]);
        $core = FiberCore::findOrFail($core);
        FiberCable::findOrFail($core->fiber_cable_id); // ব্রাঞ্চের সীমা
        $core->update($data + ['note' => null]);

        return $this->ok($core->only(['id', 'number', 'status', 'note']), 'সংরক্ষণ হয়েছে');
    }

    // ---- সেটিংস ও কাস্টমারের জায়গা ----

    public function settings(): JsonResponse
    {
        return $this->ok(GisSettings::all());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tile_url' => ['required', 'string', 'max:500', 'starts_with:https://', fn ($a, $v, $fail) => collect(['{z}', '{x}', '{y}'])->every(fn ($p) => str_contains((string) $v, $p)) ?: $fail('ঠিকানায় {z}, {x} ও {y} থাকতে হবে')],
            'tile_attribution' => ['nullable', 'string', 'max:200'], 'lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180'],
            'zoom' => ['required', 'integer', 'between:3,19'], 'tx_power' => ['required', 'numeric', 'between:-10,10'],
            'fiber_loss' => ['required', 'numeric', 'between:0,5'], 'splice_loss' => ['required', 'numeric', 'between:0,3'],
        ]);
        foreach ($data as $key => $value) {
            Setting::put(GisSettings::GROUP, $key, match ($key) {
                'tile_url', 'tile_attribution' => (string) $value, 'zoom' => (int) $value, default => (float) $value
            });
        }

        return $this->ok(GisSettings::all(), 'সেটিংস সংরক্ষণ হয়েছে');
    }

    public function customerLocation(Request $request, int $customer): JsonResponse
    {
        $data = $request->validate(['lat' => ['present', 'nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['present', 'nullable', 'numeric', 'between:-180,180', 'required_with:lat']]);
        $customer = Customer::findOrFail($customer);
        $customer->update($data);

        return $this->ok($customer->only(['id', 'lat', 'lng']), 'কাস্টমারের জায়গা সংরক্ষণ হয়েছে');
    }

    /** স্টাফ অ্যাপও এই নিয়মেই জায়গা যোগ করে */
    public static function nodeRules(): array
    {
        return ['type' => ['required', Rule::in(MapNode::TYPES)], 'name' => ['required', 'string', 'max:100'], 'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'], 'address' => ['nullable', 'string', 'max:300'], 'notes' => ['nullable', 'string', 'max:1000']];
    }

    public const NODE_MESSAGES = ['name.required' => 'নাম লিখুন', 'type.required' => 'ধরন বাছুন', 'lat.required' => 'ম্যাপে জায়গা দেখান', 'lng.required' => 'ম্যাপে জায়গা দেখান'];

    private function nodeData(Request $request, ?MapNode $node = null): array
    {
        $data = $request->validate(self::nodeRules() + ['branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'network_device_id' => ['nullable', 'integer']], self::NODE_MESSAGES);
        $user = $request->user();
        $data['branch_id'] = $user->branch_id ?? (array_key_exists('branch_id', $data) ? $data['branch_id'] : $node?->branch_id);
        if ($node && $user->branch_id && $node->branch_id === null) {
            $data['branch_id'] = null; // ব্রাঞ্চ ছাড়া জায়গা ব্রাঞ্চের ইউজার নিজের করে নিতে পারে না
        }
        $data['network_device_id'] = $data['type'] === 'olt' ? ($data['network_device_id'] ?? null) : null;
        if ($device = $data['network_device_id']) {
            NetworkDevice::where('type', 'olt')->find($device) ?? throw ValidationException::withMessages(['network_device_id' => 'OLT পাওয়া যায়নি']);
            if (MapNode::withoutGlobalScope('branch')->where('network_device_id', $device)->when($node, fn ($q) => $q->whereKeyNot($node->id))->exists()) {
                throw ValidationException::withMessages(['network_device_id' => 'এই OLT আগেই ম্যাপে বসানো আছে']);
            }
        }

        return $data;
    }

    private function cableData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'core_count' => ['required', 'integer', 'between:1,288'], 'from_node_id' => ['required', 'integer'], 'to_node_id' => ['required', 'integer', 'different:from_node_id'],
            'path' => ['nullable', 'array', 'max:500'], 'path.*' => ['array', 'size:2'], 'path.*.0' => ['required', 'numeric', 'between:-90,90'], 'path.*.1' => ['required', 'numeric', 'between:-180,180'],
            'length_m' => ['nullable', 'integer', 'between:1,500000'], 'status' => ['required', Rule::in(FiberCable::STATUSES)], 'notes' => ['nullable', 'string', 'max:1000'],
        ], ['name.required' => 'নাম লিখুন', 'to_node_id.different' => 'দুই মাথা আলাদা জায়গায় দিন']);
        foreach (['from_node_id', 'to_node_id'] as $end) {
            MapNode::find($data[$end]) ?? throw ValidationException::withMessages([$end => 'জায়গাটা পাওয়া যায়নি']);
        }
        if (array_key_exists('path', $data)) {
            $data['path'] = array_map(fn ($p) => [round((float) $p[0], 7), round((float) $p[1], 7)], $data['path'] ?? []);
        }

        return $data;
    }

    private function cable(FiberCable $c): array
    {
        $c->loadMissing(['from', 'to']);

        return $c->only(['id', 'name', 'status', 'core_count', 'from_node_id', 'to_node_id', 'length_m', 'notes', 'path'])
            + ['from_name' => $c->from->name, 'to_name' => $c->to->name, 'meters' => $c->meters()];
    }
}
