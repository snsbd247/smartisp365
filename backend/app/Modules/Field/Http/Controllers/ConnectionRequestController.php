<?php

namespace App\Modules\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Location;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\Rules;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\FieldSettings;
use App\Modules\Field\Services\FieldView;
use App\Modules\Field\Services\RequestService;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** নতুন কানেকশনের আবেদন: Studio (`field.view` / `field.manage`), স্টাফ অ্যাপ ও ওয়েবসাইট */
class ConnectionRequestController extends Controller
{
    use ApiResponse;

    public function __construct(private RequestService $requests) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in([...ConnectionRequest::STATUSES, 'active', 'all'])],
            'filter.source' => ['nullable', Rule::in(ConnectionRequest::SOURCES)],
            'filter.zone_id' => ['nullable', 'integer'], 'filter.area_id' => ['nullable', 'integer'], 'filter.package_id' => ['nullable', 'integer'],
            'filter.surveyed' => ['nullable', 'boolean'],
            'filter.search' => ['nullable', 'string', 'max:100'], 'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $status = $f['status'] ?? 'active';
        $page = ConnectionRequest::with(FieldView::REQUEST_RELATIONS)
            ->when($status === 'active', fn ($q) => $q->whereIn('status', ConnectionRequest::ACTIVE))
            ->when(in_array($status, ConnectionRequest::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when(filter_var($f['surveyed'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($q) => $q->whereNotNull('survey'))
            ->when($f['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when($f['package_id'] ?? null, fn ($q, $v) => $q->where('package_id', $v))
            ->when($f['zone_id'] ?? null, fn ($q, $v) => $q->where('zone_id', $v))
            ->when($f['area_id'] ?? null, fn ($q, $v) => $q->whereIn('area_id', Area::select('id')->where('id', $v)->orWhere('parent_id', $v)))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when(trim((string) ($f['search'] ?? '')), function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('address', 'like', $like));
            })->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (ConnectionRequest $r) => FieldView::request($r)), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function counts(): JsonResponse
    {
        $by = ConnectionRequest::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $orders = fn () => WorkOrder::whereIn('status', WorkOrder::ACTIVE);

        return $this->ok([
            'requests' => $by->map(fn ($n) => (int) $n), 'requests_active' => (int) $by->only(ConnectionRequest::ACTIVE)->sum(),
            'service_requests' => ServiceRequest::where('status', 'pending')->count(),
            'surveyed' => ConnectionRequest::where('status', 'survey')->whereNotNull('survey')->count(),
            'orders' => $orders()->count(), 'orders_unassigned' => $orders()->whereNull('assigned_to')->count(),
            'orders_overdue' => $orders()->where('scheduled_at', '<', now())->count(),
            'orders_today' => $orders()->whereBetween('scheduled_at', [today(), today()->endOfDay()])->count(),
        ]);
    }

    public function show(ConnectionRequest $connection): JsonResponse
    {
        return $this->ok(FieldView::requestDetail($connection) + ['same_mobile' => $this->sameMobile($connection)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request) + $request->validate(['source' => ['nullable', 'in:phone,office']]);
        $created = $this->requests->create($data, $data['source'] ?? 'phone', $request->user());

        return $this->ok(FieldView::requestDetail($created), "আবেদন {$created->number} নেওয়া হয়েছে", [], 201);
    }

    public function update(Request $request, ConnectionRequest $connection): JsonResponse
    {
        abort_unless($connection->isActive(), 409, 'আবেদনটি আগেই শেষ বা বাতিল');
        $data = $this->validated($request);
        $location = array_intersect_key($data, array_flip(['branch_id', 'zone_id', 'area_id']));
        $connection->update(array_diff_key($data, $location) + array_diff_key(Location::resolve($location, $request->user()), ['reseller_id' => 1]));

        return $this->ok(FieldView::requestDetail($connection->fresh()), 'আবেদন সংরক্ষণ হয়েছে');
    }

    /** সার্ভে বা লাইন বসানোর কাজ খোলা */
    public function schedule(Request $request, ConnectionRequest $connection): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:survey,installation'], 'assigned_to' => ['nullable', 'integer'], 'scheduled_at' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'], 'is_urgent' => ['nullable', 'boolean'],
        ]);
        $order = $this->requests->schedule($connection, $data['type'], array_diff_key($data, ['type' => 1]), $request->user());

        return $this->ok(FieldView::requestDetail($connection->fresh()), "কাজ {$order->number} খোলা হয়েছে", [], 201);
    }

    public function approve(Request $request, ConnectionRequest $connection): JsonResponse
    {
        abort_unless($request->user()->can('customers.manage'), 403);
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'zone_id' => ['nullable', 'integer'], 'area_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $customer = $this->requests->approve($connection, $data, $request->user());

        return $this->ok(FieldView::requestDetail($connection->fresh()), "অনুমোদন হয়েছে, কাস্টমার {$customer->code}");
    }

    public function reject(Request $request, ConnectionRequest $connection): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'কেন বাতিল লিখুন']);
        $this->requests->reject($connection, $data['reason'], $request->user());

        return $this->ok(FieldView::requestDetail($connection->fresh()), 'আবেদন বাতিল হয়েছে');
    }

    public function reopen(Request $request, ConnectionRequest $connection): JsonResponse
    {
        $this->requests->reopen($connection, $request->user());

        return $this->ok(FieldView::requestDetail($connection->fresh()), 'আবেদন আবার চালু হয়েছে');
    }

    public function finish(Request $request, ConnectionRequest $connection): JsonResponse
    {
        $this->requests->finish($connection, $request->user());

        return $this->ok(FieldView::requestDetail($connection->fresh()), 'আবেদন শেষ হয়েছে');
    }

    public function settings(): JsonResponse
    {
        return $this->ok(FieldSettings::all());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'website_form' => ['required', 'boolean'], 'otp' => ['required', 'boolean'], 'photo_required' => ['required', 'boolean'],
            'checkin_radius' => ['required', 'integer', 'between:20,5000'], 'resolve_ticket' => ['required', 'boolean'],
        ]);
        foreach ($data as $key => $value) {
            Setting::put(FieldSettings::GROUP, $key, $key === 'checkin_radius' ? (int) $value : (bool) $value);
        }

        return $this->ok(FieldSettings::all(), 'সেটিংস সংরক্ষণ হয়েছে');
    }

    // ---- স্টাফ অ্যাপ ----

    public function staffIndex(Request $request): JsonResponse
    {
        $mine = ConnectionRequest::withoutGlobalScopes()->with(FieldView::REQUEST_RELATIONS)->where('created_by', $request->user()->id)->latest('id')->limit(50)->get();

        return $this->ok($mine->map(fn (ConnectionRequest $r) => FieldView::request($r)));
    }

    public function staffStore(Request $request): JsonResponse
    {
        $created = $this->requests->create($this->validated($request), 'staff', $request->user());

        return $this->ok(FieldView::request($created), "আবেদন {$created->number} জমা হয়েছে", [], 201);
    }

    // ---- ওয়েবসাইট ----

    /** ফর্মের তালিকা: প্রকাশ্য প্যাকেজ, জোন ও এলাকা */
    public function options(): JsonResponse
    {
        return $this->ok([
            'form' => (bool) FieldSettings::get('website_form'),
            'packages' => Package::where('status', 'active')->where('is_public', true)->orderBy('price')
                ->get(['id', 'name', 'connection_type', 'download_kbps', 'upload_kbps', 'price', 'validity', 'validity_unit', 'features', 'is_popular', 'show_on_home']),
            'zones' => Zone::orderBy('name')->get(['id', 'name']),
            'areas' => Area::orderBy('name')->get(['id', 'zone_id', 'name']),
        ]);
    }

    public function publicStore(Request $request): JsonResponse
    {
        abort_unless(FieldSettings::get('website_form'), 409, 'ওয়েবসাইটে আবেদন এখন বন্ধ, হটলাইনে যোগাযোগ করুন');
        $done = 'আবেদন জমা হয়েছে, শীঘ্রই যোগাযোগ করা হবে';
        if ($request->filled('website')) { // মানুষ এই ঘর দেখে না, বট পূরণ করে
            return $this->ok(['number' => null], $done, [], 201);
        }
        $data = array_diff_key($this->validated($request), ['branch_id' => 1]);
        if (! empty($data['package_id']) && ! Package::where('status', 'active')->where('is_public', true)->whereKey($data['package_id'])->exists()) {
            $data['package_id'] = null;
        }
        // একই নম্বরের খোলা আবেদন থাকলে নতুন করে জমা হয় না; আগেরটার নম্বর বলা হয় না
        if (ConnectionRequest::where('mobile', $data['mobile'])->whereIn('status', ConnectionRequest::ACTIVE)->exists()) {
            return $this->ok(['number' => null, 'duplicate' => true], 'এই নম্বরে আগেই একটা আবেদন জমা আছে, আমরা যোগাযোগ করব');
        }
        $created = $this->requests->create($data, 'website', null, $request->ip());

        return $this->ok(['number' => $created->number], $done, [], 201);
    }

    private function validated(Request $request): array
    {
        Rules::normalize($request);

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', Rules::MOBILE],
            'alt_mobile' => ['nullable', 'string', Rules::MOBILE],
            'address' => ['required', 'string', 'max:500'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'zone_id' => ['nullable', 'integer'], 'area_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer', Rule::exists('packages', 'id')->whereNull('deleted_at')],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['name.required' => 'নাম লিখুন', 'mobile.required' => 'মোবাইল নম্বর দিন', 'mobile.regex' => 'সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)', 'address.required' => 'ঠিকানা লিখুন']);
    }

    /** একই নম্বরের আগের কাস্টমার ও অন্য আবেদন (ভুলে দুইবার না হয়) */
    private function sameMobile(ConnectionRequest $r): array
    {
        return [
            'customers' => Customer::where('mobile', $r->mobile)->when($r->customer_id, fn ($q, $id) => $q->where('id', '!=', $id))->limit(5)->get(['id', 'code', 'name', 'status', 'address']),
            'requests' => ConnectionRequest::where('mobile', $r->mobile)->where('id', '!=', $r->id)->latest('id')->limit(5)->get(['id', 'number', 'status']),
        ];
    }
}
