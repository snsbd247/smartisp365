<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** কাস্টমারের ডিভাইস: সব ডিভাইসের তালিকা, প্রোফাইলের "ডিভাইস" ট্যাব, ফেরত, হারানো, পুরোনো ডিভাইস লিখে রাখা */
class DeviceController extends Controller
{
    use ApiResponse;

    public function __construct(private DeviceService $devices) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', 'in:installed,returned,lost'], 'filter.ownership' => ['nullable', 'in:free,rent,sold'],
            'filter.left' => ['nullable', 'boolean'], 'filter.product_id' => ['nullable', 'integer'], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        // Customer এর BranchScope দিয়ে নিজের ব্রাঞ্চের কাস্টমার
        $page = CustomerDevice::with(['customer:id,code,name,mobile,status', 'product:id,name,device_type', 'serial:id,serial,mac', 'installer:id,name'])
            ->whereHas('customer', fn ($q) => $q->when(! empty($f['left']), fn ($w) => $w->where('status', 'left')))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['ownership'] ?? null, fn ($q, $v) => $q->where('ownership', $v))
            ->when($f['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->whereHas('serial', fn ($s) => $s->where('serial', 'like', "%{$v}%")->orWhere('mac', 'like', '%'.strtoupper($v).'%'))
                ->orWhereHas('customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%")->orWhere('mobile', 'like', "%{$v}%"))))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (CustomerDevice $d) => self::device($d))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** প্রোফাইলের ট্যাব: ডিভাইস, কেনাকাটা, লাইনে খরচ হওয়া মাল */
    public function customer(Customer $customer): JsonResponse
    {
        $devices = CustomerDevice::with(['product:id,name,device_type', 'serial:id,serial,mac', 'installer:id,name', 'service:id,username'])
            ->where('customer_id', $customer->id)->orderByRaw("status = 'installed' desc")->latest('id')->get();
        $sales = ProductSale::with(['items.product:id,name,unit', 'invoice:id,number,status'])->where('customer_id', $customer->id)->latest('id')->limit(50)->get();
        $used = StockMovement::with(['product:id,name,unit', 'warehouse:id,name,type', 'serial:id,serial', 'creator:id,name'])
            ->where('customer_id', $customer->id)->whereIn('type', ['install', 'customer_return'])->latest('id')->limit(100)->get();

        return $this->ok([
            'devices' => $devices->map(fn (CustomerDevice $d) => self::device($d)),
            'sales' => $sales->map(fn (ProductSale $s) => SaleController::row($s)),
            'usage' => $used->map(fn (StockMovement $m) => StockController::movement($m)),
            'pending_return' => $customer->status === 'left' ? $devices->where('status', 'installed')->where('ownership', '!=', 'sold')->count() : 0,
            'deposit_held' => round((float) $devices->where('deposit_refunded', false)->where('status', 'installed')->sum('deposit'), 2),
        ]);
    }

    /** আগে থেকে কাস্টমারের কাছে থাকা ডিভাইস লিখে রাখা */
    public function record(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'], 'serial' => ['required', 'string', 'max:100'], 'mac' => ['nullable', 'string', 'max:20'],
            'ownership' => ['nullable', 'in:free,rent'], 'monthly_rent' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'customer_service_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        $device = $this->devices->record($customer, Product::findOrFail($data['product_id']), $data);

        return $this->ok(self::device($device->load(['product', 'serial'])), 'ডিভাইস লেখা হয়েছে', [], 201);
    }

    public function update(Request $request, CustomerDevice $device): JsonResponse
    {
        $this->visible($device);
        $data = $request->validate(['ownership' => ['required', 'in:free,rent'], 'monthly_rent' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'customer_service_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);
        if ($device->ownership === 'sold' || $device->status !== 'installed') {
            return $this->fail('বিক্রি করা বা ফেরত হওয়া ডিভাইস বদলানো যায় না', 409);
        }
        if (! empty($data['customer_service_id']) && ! $device->customer->services()->whereKey($data['customer_service_id'])->exists()) {
            throw ValidationException::withMessages(['customer_service_id' => 'কানেকশনটি এই কাস্টমারের নয়']);
        }
        $data['monthly_rent'] = $data['ownership'] === 'rent' ? ($data['monthly_rent'] ?? 0) : 0;
        $device->update($data);

        return $this->ok(self::device($device->load(['product', 'serial'])), 'ডিভাইস আপডেট হয়েছে');
    }

    public function returnDevice(Request $request, CustomerDevice $device): JsonResponse
    {
        $this->visible($device);
        $data = $request->validate(['warehouse_id' => ['required', 'integer'], 'damaged' => ['required', 'boolean'],
            'refund_deposit' => ['nullable', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);
        $warehouse = Warehouse::find($data['warehouse_id']);
        if (! $warehouse || ! $warehouse->is_active) {
            throw ValidationException::withMessages(['warehouse_id' => 'গুদাম পাওয়া যায়নি']);
        }
        $this->devices->returnDevice($device, $warehouse, $data['damaged'], (bool) ($data['refund_deposit'] ?? false), $data['note'] ?? null);

        return $this->ok(null, $data['damaged'] ? 'ডিভাইস ফেরত নেওয়া হয়েছে (নষ্ট)' : "ডিভাইস ফেরত নেওয়া হয়েছে, {$warehouse->name} এ আছে");
    }

    public function lost(Request $request, CustomerDevice $device): JsonResponse
    {
        $this->visible($device);
        $this->devices->lost($device, $request->validate(['note' => ['required', 'string', 'max:500']])['note']);

        return $this->ok(null, 'ডিভাইস হারানো হিসেবে লেখা হয়েছে');
    }

    public static function device(CustomerDevice $d): array
    {
        return [
            'id' => $d->id, 'status' => $d->status, 'ownership' => $d->ownership, 'deposit' => $d->deposit, 'deposit_refunded' => $d->deposit_refunded,
            'monthly_rent' => $d->monthly_rent, 'installed_at' => $d->installed_at?->toIso8601String(), 'returned_at' => $d->returned_at?->toIso8601String(),
            'note' => $d->note, 'customer_service_id' => $d->customer_service_id, 'service' => $d->relationLoaded('service') ? $d->service?->only(['id', 'username']) : null,
            'product' => $d->product?->only(['id', 'name', 'device_type']), 'serial' => $d->serial?->only(['id', 'serial', 'mac']),
            'customer' => $d->relationLoaded('customer') ? $d->customer?->only(['id', 'code', 'name', 'mobile', 'status']) : null,
            'installed_by' => $d->relationLoaded('installer') ? $d->installer?->name : null, 'product_sale_id' => $d->product_sale_id,
        ];
    }

    private function visible(CustomerDevice $device): void
    {
        abort_unless(Customer::whereKey($device->customer_id)->exists(), 404); // ব্রাঞ্চের বাইরের কাস্টমার নয়
    }
}
