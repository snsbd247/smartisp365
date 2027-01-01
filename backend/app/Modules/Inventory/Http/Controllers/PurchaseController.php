<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\PurchaseOrderItem;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\VendorTransaction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\PurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → ইনভেন্টরি → পারচেজ ও সাপ্লায়ার */
class PurchaseController extends Controller
{
    use ApiResponse;

    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', Rule::in(PurchaseOrder::STATUSES)], 'filter.vendor_id' => ['nullable', 'integer'],
            'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'], 'filter.search' => ['nullable', 'string', 'max:50']])['filter'] ?? [];
        $page = PurchaseOrder::with(['vendor:id,name', 'warehouse:id,name', 'creator:id,name'])->withSum('payments as paid', 'amount')
            ->whereIn('warehouse_id', Warehouse::select('id'))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['vendor_id'] ?? null, fn ($q, $v) => $q->where('vendor_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('po_no', 'like', "%{$v}%")->orWhere('vendor_bill_no', 'like', "%{$v}%")))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (PurchaseOrder $o) => $this->row($o))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function show(PurchaseOrder $order): JsonResponse
    {
        $this->visible($order);
        $order->load(['vendor:id,name,mobile', 'warehouse:id,name', 'items.product:id,name,unit,track_serial', 'payments.creator:id,name', 'creator:id,name'])
            ->loadSum('payments as paid', 'amount');

        return $this->ok($this->row($order) + [
            'items' => $order->items->map(fn (PurchaseOrderItem $i) => [
                'id' => $i->id, 'product' => $i->product?->only(['id', 'name', 'unit', 'track_serial']), 'quantity' => $i->quantity,
                'unit_price' => $i->unit_price, 'amount' => $i->amount, 'received_qty' => $i->received_qty, 'remaining' => $i->remaining(),
            ]),
            'payments' => $order->payments->map(fn (VendorPayment $p) => $p->only(['id', 'amount', 'method', 'reference', 'note']) + ['date' => $p->date->toDateString(), 'by' => $p->creator?->name]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->data($request);
        $this->warehouse($data['warehouse_id']);
        $order = $this->purchases->create($data);
        $message = 'পারচেজ অর্ডার তৈরি হয়েছে';
        if ($request->boolean('receive_now')) { // কিনে সাথে সাথে মাল এলে
            $order = $this->purchases->receive($order, $order->items()->orderBy('id')->get()->values()->map(fn (PurchaseOrderItem $i, $k) => [
                'item_id' => $i->id, 'quantity' => $i->quantity, 'serials' => $data['items'][$k]['serials'] ?? [],
            ])->all(), Date::parse($data['date']));
            $message = 'কেনা ও মাল গ্রহণ হয়েছে';
        }

        return $this->ok(['id' => $order->id, 'po_no' => $order->po_no], $message, [], 201);
    }

    public function update(Request $request, PurchaseOrder $order): JsonResponse
    {
        $this->visible($order);
        $data = $this->data($request);
        $this->warehouse($data['warehouse_id']);
        $this->purchases->update($order, $data);

        return $this->ok(['id' => $order->id], 'অর্ডার আপডেট হয়েছে');
    }

    public function receive(Request $request, PurchaseOrder $order): JsonResponse
    {
        $this->visible($order);
        $data = $request->validate([
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1'], 'items.*.item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'], 'items.*.serials.*.serial' => ['required', 'string', 'max:100'],
            'items.*.serials.*.mac' => ['nullable', 'string', 'max:20'],
        ]);
        $order = $this->purchases->receive($order, $data['items'], isset($data['date']) ? Date::parse($data['date']) : null);

        return $this->ok(['status' => $order->status], $order->status === 'received' ? 'সব মাল গ্রহণ হয়েছে' : 'মাল গ্রহণ হয়েছে, বাকিটা পরে আসবে');
    }

    public function cancel(Request $request, PurchaseOrder $order): JsonResponse
    {
        $this->visible($order);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:300']])['reason'];
        $order = $this->purchases->cancel($order, $reason);

        return $this->ok(['status' => $order->status], $order->status === 'cancelled' ? 'অর্ডার বাতিল হয়েছে' : 'বাকি মাল আর আসবে না — অর্ডার বন্ধ হয়েছে');
    }

    // ── সাপ্লায়ার ────────────────────────────────

    public function vendors(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('filter.search', ''));
        $rows = Vendor::withCount('orders')->when($search, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('mobile', 'like', "%{$v}%")))
            ->orderByDesc('is_active')->orderBy('name')->get();

        return $this->ok($rows);
    }

    public function storeVendor(Request $request): JsonResponse
    {
        $data = $this->vendorData($request) + $request->validate(['opening_balance' => ['nullable', 'numeric', 'min:-9999999', 'max:9999999']]);
        $vendor = Vendor::create(collect($data)->except('opening_balance')->all() + ['opening_balance' => $data['opening_balance'] ?? 0]);
        $this->purchases->opening($vendor, (float) ($data['opening_balance'] ?? 0));

        return $this->ok($vendor->refresh(), 'সাপ্লায়ার যোগ হয়েছে', [], 201);
    }

    public function updateVendor(Request $request, Vendor $vendor): JsonResponse
    {
        $vendor->update($this->vendorData($request));

        return $this->ok($vendor, 'সাপ্লায়ার আপডেট হয়েছে');
    }

    public function ledger(Request $request, Vendor $vendor): JsonResponse
    {
        $page = VendorTransaction::with('creator:id,name')->where('vendor_id', $vendor->id)->latest('id')->paginate($this->perPage($request));
        // হিসাব → ভেন্ডর পেজে ভুল পেমেন্ট ও বিল বাতিলের বোতাম কোন সারিতে থাকবে
        $refs = fn (string $type) => $page->getCollection()->where('type', $type)->pluck('ref_id');
        $open = ['payment' => VendorPayment::whereIn('id', $refs('payment'))->where('status', 'valid')->pluck('id')->flip(),
            'bill' => VendorBill::whereIn('id', $refs('bill'))->where('status', 'active')->pluck('id')->flip()];

        return $this->ok($page->getCollection()->map(fn (VendorTransaction $t) => $t->only(['id', 'type', 'debit', 'credit', 'balance_after', 'note', 'ref_type', 'ref_id'])
            + ['date' => $t->date->toDateString(), 'by' => $t->creator?->name, 'can_cancel' => isset($open[$t->type][$t->ref_id])])->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'vendor' => $vendor->only(['id', 'name', 'balance', 'mobile'])]);
    }

    public function pay(Request $request, Vendor $vendor): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'], 'date' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(VendorPayment::METHODS)], 'money_account_id' => ['nullable', 'integer'], 'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'], 'purchase_order_id' => ['nullable', 'integer', Rule::exists('purchase_orders', 'id')->where('vendor_id', $vendor->id)],
        ]);
        $data['money_account_id'] = MoneyRouter::check($data['money_account_id'] ?? null, $request->user())?->id;
        $this->purchases->pay($vendor, $data);

        return $this->ok(['balance' => $vendor->refresh()->balance], 'সাপ্লায়ারকে পেমেন্ট লেখা হয়েছে', [], 201);
    }

    /** ভুল পেমেন্ট বাতিল (হিসাব → ভেন্ডর) */
    public function voidPayment(Request $request, VendorPayment $payment): JsonResponse
    {
        $this->purchases->voidPayment($payment, $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return $this->ok(['balance' => $payment->vendor->refresh()->balance], 'পেমেন্ট বাতিল হয়েছে, পাওনা আবার যোগ হয়েছে');
    }

    // ────────────────────────────────

    private function row(PurchaseOrder $o): array
    {
        return [
            'id' => $o->id, 'po_no' => $o->po_no, 'date' => $o->date->toDateString(), 'status' => $o->status, 'total' => $o->total,
            'received_total' => $o->received_total, 'paid' => round((float) ($o->paid ?? 0), 2), 'vendor_bill_no' => $o->vendor_bill_no,
            'supplier_challan_no' => $o->supplier_challan_no, 'vat_amount' => $o->vat_amount, 'note' => $o->note,
            'vendor' => $o->vendor?->only(['id', 'name', 'mobile']), 'warehouse' => $o->warehouse?->only(['id', 'name']), 'by' => $o->creator?->name,
        ];
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'], 'warehouse_id' => ['required', 'integer'],
            'date' => ['required', 'date', 'before_or_equal:today'], 'vendor_bill_no' => ['nullable', 'string', 'max:50'], 'note' => ['nullable', 'string', 'max:500'],
            'receive_now' => ['nullable', 'boolean'],
            // মূসক-৬.১: মালের মোট দাম ভ্যাটসহ, vat_amount তার ভেতরের রেয়াতযোগ্য অংশ
            'vat_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'supplier_challan_no' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'], 'items.*.serials.*.serial' => ['required', 'string', 'max:100'],
            'items.*.serials.*.mac' => ['nullable', 'string', 'max:20'],
        ]);
        $total = round(collect($data['items'])->sum(fn (array $i) => (float) $i['quantity'] * (float) $i['unit_price']), 2);
        if (round((float) ($data['vat_amount'] ?? 0), 2) > $total) {
            throw ValidationException::withMessages(['vat_amount' => 'ভ্যাটের টাকা মালের মোট দামের চেয়ে বেশি হতে পারবে না']);
        }

        return $data;
    }

    private function vendorData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'], 'mobile' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(Vendor::TYPES)], 'is_active' => ['sometimes', 'boolean'], 'note' => ['nullable', 'string', 'max:500'],
            'bin' => ['nullable', 'string', 'max:30'],
        ]);
    }

    private function warehouse(int $id): Warehouse
    {
        $w = Warehouse::find($id);
        if (! $w || $w->type !== 'store' || ! $w->is_active) {
            throw ValidationException::withMessages(['warehouse_id' => 'গুদাম পাওয়া যায়নি']);
        }

        return $w;
    }

    private function visible(PurchaseOrder $order): void
    {
        abort_unless(Warehouse::whereKey($order->warehouse_id)->exists(), 404);
    }
}
