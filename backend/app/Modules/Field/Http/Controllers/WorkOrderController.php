<?php

namespace App\Modules\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Support\Rules;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Models\WorkOrderPhoto;
use App\Modules\Field\Services\FieldSettings;
use App\Modules\Field\Services\FieldView;
use App\Modules\Field\Services\WorkOrderService;
use App\Modules\Support\Http\Controllers\ServesTicketFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Studio → সাপোর্ট → ওয়ার্ক অর্ডার (`field.view` দেখা, `field.manage` বাকি সব) */
class WorkOrderController extends Controller
{
    use ApiResponse, ServesTicketFiles;

    public function __construct(private WorkOrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in([...WorkOrder::STATUSES, 'active', 'all'])], 'filter.type' => ['nullable', Rule::in(WorkOrder::TYPES)],
            'filter.assigned' => ['nullable', 'regex:/^(none|\d+)$/'], 'filter.customer_id' => ['nullable', 'integer'], 'filter.ticket_id' => ['nullable', 'integer'],
            'filter.overdue' => ['nullable', 'boolean'], 'filter.today' => ['nullable', 'boolean'], 'filter.zone_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:100'], 'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $flag = fn ($key) => filter_var($f[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        $status = $f['status'] ?? 'active';
        $active = $status === 'active' || $flag('overdue') || $flag('today');
        $page = WorkOrder::with(FieldView::ORDER_RELATIONS)
            ->when($active, fn ($q) => $q->whereIn('status', WorkOrder::ACTIVE))
            ->when(! $active && in_array($status, WorkOrder::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($flag('overdue'), fn ($q) => $q->where('scheduled_at', '<', now()))
            ->when($flag('today'), fn ($q) => $q->whereBetween('scheduled_at', [today(), today()->endOfDay()]))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['ticket_id'] ?? null, fn ($q, $v) => $q->where('ticket_id', $v))
            ->when($f['zone_id'] ?? null, fn ($q, $v) => $q->where('zone_id', $v))
            ->when($f['assigned'] ?? null, fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', (int) $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when(trim((string) ($f['search'] ?? '')), function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('title', 'like', $like)->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_mobile', 'like', $like)->orWhere('address', 'like', $like));
            })
            // খোলা কাজে জরুরি আগে, তারপর যার সময় আগে; বাকিগুলো নতুন আগে
            ->when($active, fn ($q) => $q->orderByDesc('is_urgent')->orderByRaw('scheduled_at IS NULL')->orderBy('scheduled_at')->orderBy('id'), fn ($q) => $q->latest('id'))
            ->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (WorkOrder $o) => FieldView::order($o)), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function options(Request $request): JsonResponse
    {
        return $this->ok(['types' => WorkOrder::TYPES, 'assignees' => $this->orders->assignees($request->user())]);
    }

    public function show(WorkOrder $order): JsonResponse
    {
        return $this->ok(FieldView::orderDetail($order));
    }

    public function store(Request $request): JsonResponse
    {
        Rules::normalize($request);
        $data = $request->validate($this->rules() + [
            'type' => ['required', Rule::in(array_diff(WorkOrder::TYPES, ['survey']))],
            'customer_id' => ['nullable', 'integer'], 'ticket_id' => ['nullable', 'integer'], 'assigned_to' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'], 'zone_id' => ['nullable', 'integer'], 'area_id' => ['nullable', 'integer'],
        ]);
        $order = $this->orders->create($data, $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), "কাজ {$order->number} খোলা হয়েছে", [], 201);
    }

    public function update(Request $request, WorkOrder $order): JsonResponse
    {
        $data = $request->validate($this->rules(true));
        $this->orders->update($order, $data, $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), 'সংরক্ষণ হয়েছে');
    }

    public function assign(Request $request, WorkOrder $order): JsonResponse
    {
        $id = $request->validate(['assigned_to' => ['nullable', 'integer']])['assigned_to'] ?? null;
        $assignee = $id ? User::findOrFail($id) : null;
        $this->orders->assign($order, $assignee, $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), $assignee ? "{$assignee->name} কে দেওয়া হয়েছে" : 'দায়িত্ব সরানো হয়েছে');
    }

    public function note(Request $request, WorkOrder $order): JsonResponse
    {
        $this->orders->note($order, $request->validate(['note' => ['required', 'string', 'max:1000']])['note'], $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), 'নোট যোগ হয়েছে');
    }

    public function photos(Request $request, WorkOrder $order): JsonResponse
    {
        $request->validate(self::photoRules());
        $this->orders->addPhotos($order, $request->file('files'), $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), 'ছবি যোগ হয়েছে');
    }

    public function complete(Request $request, WorkOrder $order): JsonResponse
    {
        $this->orders->complete($order, $request->validate(self::completeRules()), $request->user(), true);

        return $this->ok(FieldView::orderDetail($order->fresh()), 'কাজ শেষ হয়েছে');
    }

    public function cancel(Request $request, WorkOrder $order): JsonResponse
    {
        $this->orders->cancel($order, $this->reason($request), $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), 'কাজ বাতিল হয়েছে');
    }

    public function reopen(Request $request, WorkOrder $order): JsonResponse
    {
        $this->orders->reopen($order, $this->reason($request), $request->user());

        return $this->ok(FieldView::orderDetail($order->fresh()), 'কাজ আবার খোলা হয়েছে');
    }

    public function photo(WorkOrderPhoto $photo): Response
    {
        WorkOrder::findOrFail($photo->work_order_id); // সীমার বাইরের কাজ হলে 404

        return $this->fileResponse($photo);
    }

    /** কে কত কাজ করল: শেষ করা কাজ, গড় সময়, ফিরে আসা, GPS/OTP ছাড়া */
    public function report(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = Carbon::parse($data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($data['to'] ?? now())->endOfDay();
        $done = WorkOrder::where('status', 'completed')->whereBetween('completed_at', [$from, $to])->whereNotNull('assigned_to')
            ->get(['id', 'type', 'assigned_to', 'created_at', 'checkin_at', 'completed_at', 'checkin_lat', 'checkin_distance', 'otp_verified_at', 'failed_visits', 'scheduled_at']);
        $open = WorkOrder::whereIn('status', WorkOrder::ACTIVE)->whereNotNull('assigned_to')->selectRaw('assigned_to, COUNT(*) AS n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $radius = FieldSettings::get('checkin_radius');
        $names = User::withTrashed()->whereIn('id', $done->pluck('assigned_to')->merge($open->keys())->unique())->pluck('name', 'id');

        return $this->ok($names->map(function ($name, $id) use ($done, $open, $radius) {
            $mine = $done->where('assigned_to', $id);
            $timed = $mine->filter(fn ($o) => $o->checkin_at);

            return ['id' => $id, 'name' => $name, 'open' => (int) ($open[$id] ?? 0), 'done' => $mine->count(), 'by_type' => $mine->countBy('type'),
                'avg_minutes' => $timed->isEmpty() ? null : (int) round($timed->avg(fn ($o) => $o->checkin_at->diffInMinutes($o->completed_at))),
                'late' => $mine->filter(fn ($o) => $o->scheduled_at && $o->checkin_at && $o->checkin_at->gt($o->scheduled_at->copy()->addHour()))->count(),
                'failed_visits' => (int) $mine->sum('failed_visits'), 'no_gps' => $mine->filter(fn ($o) => $o->checkin_lat === null)->count(),
                'far' => $mine->filter(fn ($o) => $o->checkin_distance > $radius)->count(),
                'no_otp' => $mine->filter(fn ($o) => in_array($o->type, WorkOrder::OTP_TYPES, true) && ! $o->otp_verified_at)->count()];
        })->sortByDesc('done')->values());
    }

    public static function completeRules(): array
    {
        return [
            'note' => ['required', 'string', 'max:1000'], 'feasible' => ['nullable', 'boolean'], 'cable_m' => ['nullable', 'integer', 'between:0,20000'],
            'point' => ['nullable', 'string', 'max:150'], 'signal' => ['nullable', 'numeric', 'between:-50,10'],
            'otp' => ['nullable', 'string', 'max:10'], 'otp_skip' => ['nullable', 'string', 'max:200'],
        ];
    }

    public static function photoRules(): array
    {
        return ['files' => ['required', 'array', 'max:'.WorkOrderService::MAX_PHOTOS], 'files.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:8192']];
    }

    private function rules(bool $updating = false): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200', ...($updating ? ['sometimes', 'required'] : [])], 'description' => ['nullable', 'string', 'max:2000'],
            'is_urgent' => ['sometimes', 'boolean'], 'scheduled_at' => ['nullable', 'date'],
            'contact_name' => ['nullable', 'string', 'max:150'], 'contact_mobile' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:500'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ];
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'কারণ লিখুন'])['reason'];
    }
}
