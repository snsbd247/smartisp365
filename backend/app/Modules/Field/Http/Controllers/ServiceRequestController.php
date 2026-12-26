<?php

namespace App\Modules\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Services\FieldView;
use App\Modules\Field\Services\ServiceRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → কাস্টমার → কাস্টমারের অনুরোধ। দেখা `field.view`; প্যাকেজে সিদ্ধান্ত `customers.manage`, লাইন সরানোয় `field.manage` */
class ServiceRequestController extends Controller
{
    use ApiResponse;

    public function __construct(private ServiceRequestService $requests) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in([...ServiceRequest::STATUSES, 'active', 'all'])],
            'filter.type' => ['nullable', Rule::in(ServiceRequest::TYPES)],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:100'],
        ])['filter'] ?? [];
        $status = $f['status'] ?? 'active';
        $page = ServiceRequest::with(FieldView::SERVICE_RELATIONS)
            ->when($status === 'active', fn ($q) => $q->whereIn('status', ServiceRequest::ACTIVE))
            ->when(in_array($status, ServiceRequest::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when(trim((string) ($f['search'] ?? '')), function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('new_address', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where(fn ($n) => $n->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('mobile', 'like', $like))));
            })->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (ServiceRequest $r) => FieldView::service($r)), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function show(ServiceRequest $service): JsonResponse
    {
        return $this->ok(FieldView::serviceDetail($service));
    }

    public function approve(Request $request, ServiceRequest $service): JsonResponse
    {
        $this->allow($request, $service);
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:500']] + ($service->type === 'package'
            ? ['monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999']]
            : ['charge' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'zone_id' => ['nullable', 'integer'], 'area_id' => ['nullable', 'integer']] + self::orderRules()));
        $this->requests->approve($service, $data, $request->user());

        return $this->done($service, $service->type === 'package' ? 'প্যাকেজ বদলানো হয়েছে, নতুন দাম পরের বিল থেকে' : 'অনুমোদন হয়েছে, লাইন সরানোর কাজ খোলা হয়েছে');
    }

    public function reschedule(Request $request, ServiceRequest $service): JsonResponse
    {
        $this->allow($request, $service);
        abort_unless($service->type === 'transfer', 409, 'এই অনুরোধে মাঠের কাজ লাগে না');
        $this->requests->reschedule($service, $request->validate(self::orderRules()), $request->user());

        return $this->done($service, 'লাইন সরানোর নতুন কাজ খোলা হয়েছে');
    }

    public function reject(Request $request, ServiceRequest $service): JsonResponse
    {
        $this->allow($request, $service);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'কেন বাতিল লিখুন'])['reason'];
        $this->requests->reject($service, $reason, $request->user());

        return $this->done($service, 'অনুরোধ বাতিল হয়েছে');
    }

    private static function orderRules(): array
    {
        return ['assigned_to' => ['nullable', 'integer'], 'scheduled_at' => ['nullable', 'date'], 'description' => ['nullable', 'string', 'max:1000']];
    }

    private function allow(Request $request, ServiceRequest $service): void
    {
        abort_unless($request->user()->can(ServiceRequestService::permission($service)), 403, 'এই কাজের অনুমতি নেই');
    }

    private function done(ServiceRequest $service, string $message): JsonResponse
    {
        return $this->ok(FieldView::serviceDetail($service->fresh()), $message);
    }
}
