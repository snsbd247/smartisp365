<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\ProductSaleItem;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → ইনভেন্টরি → বিক্রি (কাস্টমার বা বাইরের ক্রেতা) */
class SaleController extends Controller
{
    use ApiResponse;

    public function __construct(private SaleService $sales) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', 'in:completed,cancelled'], 'filter.customer_id' => ['nullable', 'integer'],
            'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'], 'filter.search' => ['nullable', 'string', 'max:50']])['filter'] ?? [];
        $page = ProductSale::with(['customer:id,code,name,mobile', 'warehouse:id,name', 'invoice:id,number,status', 'creator:id,name', 'items.product:id,name'])
            ->whereIn('warehouse_id', Warehouse::select('id'))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('sale_no', 'like', "%{$v}%")->orWhere('buyer_name', 'like', "%{$v}%")
                ->orWhere('buyer_mobile', 'like', "%{$v}%")->orWhereHas('customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%"))))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (ProductSale $s) => self::row($s))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function show(ProductSale $sale): JsonResponse
    {
        abort_unless(Warehouse::whereKey($sale->warehouse_id)->exists(), 404);
        $sale->load(['customer:id,code,name,mobile,address', 'warehouse:id,name', 'invoice:id,number,status', 'creator:id,name', 'items.product:id,name,unit', 'items.serial:id,serial,mac']);

        return $this->ok(self::row($sale));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', 'required_without:buyer_name'], 'customer_service_id' => ['nullable', 'integer'],
            'buyer_name' => ['nullable', 'string', 'max:100'], 'buyer_mobile' => ['nullable', 'string', 'max:20'],
            'warehouse_id' => ['required', 'integer'], 'date' => ['required', 'date', 'before_or_equal:today'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'paid' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'method' => ['nullable', Rule::in(VendorPayment::METHODS)], 'money_account_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:50'], 'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items.*.serial_ids' => ['nullable', 'array', 'max:100'], 'items.*.serial_ids.*' => ['integer'],
        ], ['customer_id.required_without' => 'কাস্টমার বাছুন বা ক্রেতার নাম লিখুন']);
        $w = Warehouse::find($data['warehouse_id']);
        if (! $w || ! $w->is_active) {
            throw ValidationException::withMessages(['warehouse_id' => 'গুদাম পাওয়া যায়নি']);
        }
        $data['money_account_id'] = MoneyRouter::check($data['money_account_id'] ?? null, $request->user())?->id;
        $sale = $this->sales->sell($data);

        return $this->ok(['id' => $sale->id, 'sale_no' => $sale->sale_no], $sale->due > 0 ? "বিক্রি হয়েছে; ৳{$sale->due} কাস্টমারের বিলে যোগ হয়েছে" : 'বিক্রি হয়েছে', [], 201);
    }

    public function cancel(Request $request, ProductSale $sale): JsonResponse
    {
        abort_unless(Warehouse::whereKey($sale->warehouse_id)->exists(), 404);
        $this->sales->cancel($sale, $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return $this->ok(null, 'বিক্রি বাতিল হয়েছে, মাল গুদামে ফিরেছে');
    }

    public static function row(ProductSale $s): array
    {
        return [
            'id' => $s->id, 'sale_no' => $s->sale_no, 'date' => $s->date->toDateString(), 'status' => $s->status,
            'customer' => $s->customer?->only(['id', 'code', 'name', 'mobile']), 'buyer_name' => $s->buyer_name, 'buyer_mobile' => $s->buyer_mobile,
            'warehouse' => $s->warehouse?->only(['id', 'name']), 'subtotal' => $s->subtotal, 'discount' => $s->discount, 'total' => $s->total,
            'paid' => $s->paid, 'due' => $s->due, 'method' => $s->method, 'cost_total' => $s->cost_total, 'profit' => round($s->total - $s->cost_total, 2),
            'invoice' => $s->invoice?->only(['id', 'number', 'status']), 'note' => $s->note, 'cancel_reason' => $s->cancel_reason, 'by' => $s->creator?->name,
            'created_at' => $s->created_at->toIso8601String(),
            'items' => $s->relationLoaded('items') ? $s->items->map(fn (ProductSaleItem $i) => [
                'id' => $i->id, 'product' => $i->product?->only(['id', 'name', 'unit']), 'serial' => $i->relationLoaded('serial') ? $i->serial?->only(['serial', 'mac']) : null,
                'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'amount' => $i->amount,
            ]) : [],
        ];
    }
}
