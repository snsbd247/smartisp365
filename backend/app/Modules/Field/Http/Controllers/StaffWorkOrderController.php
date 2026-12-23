<?php

namespace App\Modules\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Models\WorkOrderPhoto;
use App\Modules\Field\Services\FieldView;
use App\Modules\Field\Services\WorkOrderService;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\DeviceService;
use App\Modules\Support\Http\Controllers\ServesTicketFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** স্টাফ অ্যাপ: শুধু নিজের নামে দেওয়া কাজ (ব্রাঞ্চ/এলাকার সীমা এখানে খাটে না) */
class StaffWorkOrderController extends Controller
{
    use ApiResponse, ServesTicketFiles;

    public function __construct(private WorkOrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $orders = $this->mine($request)->with(FieldView::ORDER_RELATIONS)
            ->when($request->boolean('done'), fn ($q) => $q->where('status', 'completed')->where('completed_at', '>=', now()->subDays(7))->latest('completed_at'),
                fn ($q) => $q->whereIn('status', WorkOrder::ACTIVE)->orderByRaw("CASE status WHEN 'in_progress' THEN 0 ELSE 1 END")->orderByDesc('is_urgent')
                    ->orderByRaw('scheduled_at IS NULL')->orderBy('scheduled_at')->orderBy('id'))
            ->limit(100)->get();

        return $this->ok($orders->map(fn (WorkOrder $o) => FieldView::order($o)));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->reply($request, $id);
    }

    public function checkIn(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'accuracy' => ['nullable', 'numeric', 'between:0,1000000']]);
        $this->orders->checkIn($this->find($request, $id), isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null,
            isset($data['accuracy']) ? (int) round($data['accuracy']) : null, $request->user());

        return $this->reply($request, $id, 'পৌঁছানো লেখা হয়েছে, কাজ শুরু করুন');
    }

    public function failed(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'কারণ লিখুন'])['reason'];
        $this->orders->visitFailed($this->find($request, $id), $reason, $request->user());

        return $this->reply($request, $id, 'লেখা হয়েছে, অফিস নতুন সময় দেবে');
    }

    public function photos(Request $request, int $id): JsonResponse
    {
        $request->validate(WorkOrderController::photoRules());
        $this->orders->addPhotos($this->find($request, $id), $request->file('files'), $request->user());

        return $this->reply($request, $id, 'ছবি যোগ হয়েছে');
    }

    public function note(Request $request, int $id): JsonResponse
    {
        $this->orders->note($this->find($request, $id), $request->validate(['note' => ['required', 'string', 'max:1000']])['note'], $request->user());

        return $this->reply($request, $id, 'নোট যোগ হয়েছে');
    }

    /** নিজের হাতের মাল থেকে এই কাজের কাস্টমারের লাইনে */
    public function materials(Request $request, int $id, DeviceService $devices): JsonResponse
    {
        $order = $this->find($request, $id);
        abort_unless($order->isActive() && $order->customer_id, 409, 'এই কাজে মালামাল লেখা যায় না');
        $data = $request->validate(array_diff_key(StockController::installRules(), ['customer_id' => 1, 'ticket_id' => 1]));
        $warehouse = Warehouse::withoutGlobalScopes()->where('user_id', $request->user()->id)->first();
        abort_unless($warehouse, 409, 'আপনার কাছে কোনো মাল নেই');
        $devices->install(Customer::withoutGlobalScopes()->findOrFail($order->customer_id), $warehouse, $data + ['work_order_id' => $order->id, 'ticket_id' => $order->ticket_id]);

        return $this->reply($request, $id, 'মালামাল লেখা হয়েছে');
    }

    public function otp(Request $request, int $id): JsonResponse
    {
        $this->orders->sendOtp($this->find($request, $id), $request->ip());

        return $this->ok(null, 'কাস্টমারের মোবাইলে কোড গেছে');
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        $this->orders->complete($this->find($request, $id), $request->validate(WorkOrderController::completeRules()), $request->user(), false);

        return $this->reply($request, $id, 'কাজ শেষ হয়েছে');
    }

    public function photo(Request $request, WorkOrderPhoto $photo): Response
    {
        $this->find($request, $photo->work_order_id);

        return $this->fileResponse($photo);
    }

    private function mine(Request $request): Builder
    {
        return WorkOrder::withoutGlobalScopes()->where('assigned_to', $request->user()->id);
    }

    private function find(Request $request, int $id): WorkOrder
    {
        return $this->mine($request)->findOrFail($id);
    }

    private function reply(Request $request, int $id, string $message = ''): JsonResponse
    {
        return $this->ok(FieldView::orderDetail($this->find($request, $id)), $message);
    }
}
