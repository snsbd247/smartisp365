<?php

namespace App\Modules\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Field\Models\Outage;
use App\Modules\Field\Services\FieldView;
use App\Modules\Field\Services\OutageService;
use App\Modules\Gis\Support\GisSettings;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Services\SmsSettings;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Studio → সাপোর্ট → লাইনের সমস্যা (`outages.view` / `outages.manage`; SMS এ `sms.send` ও লাগে) */
class OutageController extends Controller
{
    use ApiResponse;

    public function __construct(private OutageService $outages) {}

    public function index(Request $request): JsonResponse
    {
        $state = $request->validate(['filter.state' => ['nullable', 'in:open,resolved']])['filter']['state'] ?? null;
        $page = Outage::visible($request->user())->with(['creator:id,name', 'resolver:id,name'])
            ->when($state === 'open', fn ($q) => $q->whereNull('resolved_at'))->when($state === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->orderByRaw('resolved_at IS NOT NULL')->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (Outage $o) => FieldView::outage($o)), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** রাউটার, OLT ও তাদের PON পোর্ট (জোন/এলাকা কাস্টমারের তালিকা থেকেই আসে) */
    public function options(): JsonResponse
    {
        $olts = NetworkDevice::where('type', 'olt')->orderBy('name')->get(['id', 'name']);
        $ports = Onu::present()->whereIn('network_device_id', $olts->modelKeys())->whereNotNull('customer_service_id')
            ->selectRaw('network_device_id, port, COUNT(*) AS n')->groupBy('network_device_id', 'port')->orderBy('port')->get()->groupBy('network_device_id');

        return $this->ok([
            'routers' => Router::orderBy('name')->get(['id', 'name']),
            'olts' => $olts->map(fn ($d) => $d->only(['id', 'name']) + ['ports' => ($ports[$d->id] ?? collect())->map(fn ($p) => ['port' => $p->port, 'customers' => (int) $p->n])
                ->sortBy('port', SORT_NATURAL)->values()]),
            'sms_live' => SmsSettings::live(),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate($this->scopeRules());
        [$query, $label] = $this->outages->affected($data['scope_type'], $data['scope'] ?? []);

        return $this->ok(['count' => (clone $query)->count(), 'with_mobile' => (clone $query)->whereNotNull('mobile')->count(), 'label' => $label,
            'sample' => (clone $query)->limit(5)->get(['id', 'code', 'name'])]);
    }

    /** চলমান সমস্যাগুলোর ম্যাপ: আক্রান্ত কাস্টমারদের বিন্দু (যাদের জায়গা বসানো আছে) */
    public function map(Request $request): JsonResponse
    {
        $outages = Outage::visible($request->user())->open()->latest('id')->limit(50)->get();
        $ids = $outages->modelKeys();
        $links = DB::table('outage_customers')->whereIn('outage_id', $ids);
        $points = Customer::whereNotNull('lat')->whereNotNull('lng')->whereIn('id', (clone $links)->select('customer_id'))
            ->orderBy('id')->limit(5000)->get(['id', 'code', 'name', 'status', 'lat', 'lng']);
        $byCustomer = (clone $links)->whereIn('customer_id', $points->modelKeys())->get()->groupBy('customer_id');

        return $this->ok([
            'settings' => GisSettings::all(),
            'outages' => $outages->map(fn (Outage $o) => FieldView::outage($o))->values(),
            'points' => $points->map(fn (Customer $c) => $c->only(['id', 'code', 'name', 'status']) + ['lat' => (float) $c->lat, 'lng' => (float) $c->lng,
                'outages' => ($byCustomer[$c->id] ?? collect())->pluck('outage_id')->map(fn ($v) => (int) $v)->all()])->values(),
            'total' => $outages->sum('affected'),
        ]);
    }

    public function show(Request $request, int $outage): JsonResponse
    {
        $outage = Outage::visible($request->user())->with(['creator', 'resolver'])->findOrFail($outage);

        return $this->ok(FieldView::outage($outage) + ['customers' => $outage->customers()->orderBy('code')->limit(500)->get(['customers.id', 'code', 'name', 'mobile', 'status'])
            ->map(fn (Customer $c) => $c->only(['id', 'code', 'name', 'mobile', 'status']))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->scopeRules() + [
            'kind' => ['required', Rule::in(Outage::KINDS)], 'title' => ['required', 'string', 'max:150'], 'message' => ['nullable', 'string', 'max:1000'],
            'starts_at' => ['nullable', 'date'], 'expected_at' => ['nullable', 'date', 'after:starts_at'], 'sms' => ['nullable', 'string', 'max:1000'],
        ], ['title.required' => 'শিরোনাম লিখুন', 'expected_at.after' => 'ঠিক হওয়ার সময় শুরুর পরে দিন']);
        abort_if(trim((string) ($data['sms'] ?? '')) !== '' && ! $request->user()->can('sms.send'), 403);
        $outage = $this->outages->open($data, $request->user());

        return $this->ok(FieldView::outage($outage), "{$outage->affected} জন কাস্টমারের পোর্টালে নোটিশ গেছে", [], 201);
    }

    /** খোলা নোটিশের লেখা ও সময় বদলানো (জায়গা বদলাতে হলে ঠিক হয়েছে লিখে নতুন নোটিশ) */
    public function update(Request $request, int $outage): JsonResponse
    {
        $model = Outage::visible($request->user())->whereNull('resolved_at')->findOrFail($outage);
        $data = $request->validate([
            'kind' => ['required', Rule::in(Outage::KINDS)], 'title' => ['required', 'string', 'max:150'], 'message' => ['nullable', 'string', 'max:1000'],
            'expected_at' => ['nullable', 'date', 'after:'.$model->starts_at],
        ], ['title.required' => 'শিরোনাম লিখুন', 'expected_at.after' => 'ঠিক হওয়ার সময় শুরুর পরে দিন']);
        $model->update($data);

        return $this->ok(FieldView::outage($model->fresh(['creator', 'resolver'])), 'নোটিশ বদলানো হয়েছে');
    }

    public function resolve(Request $request, int $outage): JsonResponse
    {
        $data = $request->validate(['resolution' => ['nullable', 'string', 'max:500'], 'sms' => ['nullable', 'string', 'max:1000']]);
        abort_if(trim((string) ($data['sms'] ?? '')) !== '' && ! $request->user()->can('sms.send'), 403);
        $model = Outage::visible($request->user())->findOrFail($outage);
        $this->outages->resolve($model, $data['resolution'] ?? null, $data['sms'] ?? null, $request->user());

        return $this->ok(FieldView::outage($model->fresh()), 'ঠিক হয়েছে বলে লেখা হলো, পোর্টালের নোটিশ সরে গেছে');
    }

    private function scopeRules(): array
    {
        return ['scope_type' => ['required', Rule::in(Outage::SCOPES)], 'scope' => ['nullable', 'array'], 'scope.id' => ['nullable', 'integer'], 'scope.port' => ['nullable', 'string', 'max:60'],
            'scope.label' => ['nullable', 'string', 'max:200'], 'scope.node_id' => ['nullable', 'integer'],
            'scope.customer_ids' => ['nullable', 'array', 'max:20000'], 'scope.customer_ids.*' => ['integer']];
    }
}
