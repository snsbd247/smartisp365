<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\DeviceService;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → ইনভেন্টরি → স্টক: কোথায় কত, মুভমেন্ট, সিরিয়াল; শুরুর স্টক, টেকনিশিয়ানকে দেওয়া/ফেরত, নষ্ট, গুনে মেলানো, কাস্টমারের লাইনে খরচ */
class StockController extends Controller
{
    use ApiResponse;

    public function __construct(private StockService $stock) {}

    public function summary(): JsonResponse
    {
        $value = fn (string $type) => (float) StockBalance::join('products', 'products.id', '=', 'stock_balances.product_id')
            ->whereIn('warehouse_id', Warehouse::where('type', $type)->select('id'))->sum(DB::raw('stock_balances.quantity * products.avg_cost'));
        $month = now()->startOfMonth()->toDateString();
        $sales = ProductSale::where('status', 'completed')->where('date', '>=', $month)
            ->whereIn('warehouse_id', Warehouse::select('id'));
        $lowIds = Product::where('is_active', true)->where('min_stock', '>', 0)->get()->filter(fn (Product $p) => StockService::storeQuantity($p) < $p->min_stock);

        return $this->ok([
            'store_value' => round($value('store'), 2),
            'technician_value' => round($value('technician'), 2),
            'low_count' => $lowIds->count(),
            'month_sales' => round((float) (clone $sales)->sum('total'), 2),
            'month_profit' => round((float) (clone $sales)->sum(DB::raw('total - cost_total')), 2),
            'month_purchases' => round((float) PurchaseOrder::whereIn('status', ['partial', 'received'])->where('date', '>=', $month)
                ->whereIn('warehouse_id', Warehouse::select('id'))->sum('received_total'), 2),
            'payable' => round((float) Vendor::where('balance', '>', 0)->sum('balance'), 2),
            'devices_installed' => CustomerDevice::where('status', 'installed')->whereHas('customer')->count(),
            'devices_with_left' => CustomerDevice::where('status', 'installed')->where('ownership', '!=', 'sold')
                ->whereHas('customer', fn ($q) => $q->where('status', 'left'))->count(),
        ]);
    }

    /** গুদাম × প্রোডাক্ট এ এখন কত */
    public function balances(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.warehouse_id' => ['nullable', 'integer'], 'filter.type' => ['nullable', 'in:store,technician'],
            'filter.category_id' => ['nullable', 'integer'], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        $page = StockBalance::with(['product.category:id,name', 'warehouse.user:id,name'])
            ->where('quantity', '!=', 0)
            ->whereIn('warehouse_id', Warehouse::query()->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->select('id'))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->whereHas('product', fn ($q) => $q->when($f['category_id'] ?? null, fn ($w, $v) => $w->where('category_id', $v))
                ->when(trim($f['search'] ?? ''), fn ($w, $v) => $w->where(fn ($x) => $x->where('name', 'like', "%{$v}%")->orWhere('sku', $v))))
            ->orderBy('warehouse_id')->orderBy('product_id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (StockBalance $b) => [
            'id' => $b->id, 'quantity' => $b->quantity, 'value' => round($b->quantity * $b->product->avg_cost, 2),
            'product' => ['id' => $b->product->id, 'name' => $b->product->name, 'unit' => $b->product->unit, 'track_serial' => $b->product->track_serial,
                'category' => $b->product->category?->name, 'avg_cost' => $b->product->avg_cost, 'min_stock' => $b->product->min_stock],
            'warehouse' => self::warehouse($b->warehouse),
        ])->all(), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function movements(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.product_id' => ['nullable', 'integer'], 'filter.warehouse_id' => ['nullable', 'integer'], 'filter.customer_id' => ['nullable', 'integer'],
            'filter.type' => ['nullable', Rule::in(StockMovement::TYPES)], 'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'],
            'filter.search' => ['nullable', 'string', 'max:100'],
        ])['filter'] ?? [];
        $page = StockMovement::with(['product:id,name,unit', 'warehouse.user:id,name', 'counterpart:id,name,type', 'customer:id,code,name', 'serial:id,serial,mac', 'creator:id,name'])
            ->whereIn('warehouse_id', Warehouse::select('id'))
            ->when($f['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('note', 'like', "%{$v}%")
                ->orWhereHas('serial', fn ($s) => $s->where('serial', 'like', "%{$v}%")->orWhere('mac', 'like', "%{$v}%"))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$v}%"))))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (StockMovement $m) => self::movement($m))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function serials(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.product_id' => ['nullable', 'integer'], 'filter.warehouse_id' => ['nullable', 'integer'],
            'filter.status' => ['nullable', Rule::in(InventorySerial::STATUSES)], 'filter.search' => ['nullable', 'string', 'max:100'],
        ])['filter'] ?? [];
        $visible = Warehouse::select('id');
        $page = InventorySerial::with(['product:id,name', 'warehouse:id,name,type', 'customer:id,code,name'])
            ->where(fn ($q) => $q->whereIn('warehouse_id', $visible)->orWhereNull('warehouse_id'))
            ->when($f['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('serial', 'like', "%{$v}%")->orWhere('mac', 'like', '%'.strtoupper($v).'%')))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (InventorySerial $s) => self::serial($s))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** শুরুর স্টক (প্রথমবার সফটওয়্যারে তোলার সময়) */
    public function opening(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'],
            'items.*.serials.*.serial' => ['required', 'string', 'max:100'],
            'items.*.serials.*.mac' => ['nullable', 'string', 'max:20'],
        ]);
        $warehouse = $this->ownWarehouse($data['warehouse_id']);
        $batch = (string) Str::uuid(); // জার্নালে এক এন্ট্রি
        DB::transaction(function () use ($data, $warehouse, $batch) {
            foreach ($data['items'] as $row) {
                $this->stock->add($warehouse, Product::findOrFail($row['product_id']), (float) $row['quantity'], 'opening', ['note' => 'শুরুর স্টক', 'batch' => $batch],
                    (float) $row['unit_cost'], $row['serials'] ?? []);
            }
        });
        AuditLogger::log('stock_opening', $warehouse, [], ['items' => count($data['items'])]);

        return $this->ok(null, 'শুরুর স্টক যোগ হয়েছে', [], 201);
    }

    /** গুদাম থেকে গুদামে / টেকনিশিয়ানকে দেওয়া / টেকনিশিয়ানের ফেরত */
    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => ['nullable', 'integer', 'required_without:to_user_id'],
            'to_user_id' => ['nullable', 'integer', 'required_without:to_warehouse_id'],
            'note' => ['nullable', 'string', 'max:500'],
            ...$this->itemRules(),
        ]);
        $from = $this->ownWarehouse($data['from_warehouse_id']);
        if (! empty($data['to_user_id'])) {
            $user = User::findOrFail($data['to_user_id']);
            if ($user->panel() !== Panel::STAFF) {
                throw ValidationException::withMessages(['to_user_id' => 'শুধু স্টাফ অ্যাপের ইউজারকে মাল দেওয়া যায়']);
            }
            $to = StockService::technicianWarehouse($user);
        } else {
            $to = $this->ownWarehouse($data['to_warehouse_id']);
        }
        DB::transaction(function () use ($data, $from, $to) {
            foreach ($data['items'] as $row) {
                $this->stock->transfer($from, $to, Product::findOrFail($row['product_id']), (float) $row['quantity'], $row['serial_ids'] ?? [], $data['note'] ?? null);
            }
        });
        AuditLogger::log('stock_transfer', $from, [], ['to' => $to->name, 'items' => count($data['items'])]);

        return $this->ok(null, "{$to->name} এ পাঠানো হয়েছে");
    }

    public function damage(Request $request): JsonResponse
    {
        $data = $request->validate(['warehouse_id' => ['required', 'integer'], 'note' => ['required', 'string', 'max:500'], ...$this->itemRules()]);
        $warehouse = $this->ownWarehouse($data['warehouse_id']);
        $batch = (string) Str::uuid();
        DB::transaction(function () use ($data, $warehouse, $batch) {
            foreach ($data['items'] as $row) {
                $this->stock->remove($warehouse, Product::findOrFail($row['product_id']), (float) $row['quantity'], 'damage', ['note' => $data['note'], 'batch' => $batch],
                    $row['serial_ids'] ?? [], 'damaged');
            }
        });
        AuditLogger::log('stock_damage', $warehouse, [], ['items' => count($data['items']), 'note' => $data['note']]);

        return $this->ok(null, 'নষ্ট হিসেবে বাদ দেওয়া হয়েছে');
    }

    /** গুনে মেলানো: গোনা পরিমাণ দিলে পার্থক্যটা adjustment */
    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'], 'note' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:500'], 'items.*.product_id' => ['required', 'integer'],
            'items.*.counted' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $warehouse = $this->ownWarehouse($data['warehouse_id']);
        $changed = DB::transaction(fn () => collect($data['items'])
            ->map(fn ($row) => $this->stock->adjust($warehouse, Product::findOrFail($row['product_id']), (float) $row['counted'], $data['note']))->filter()->count());
        AuditLogger::log('stock_adjusted', $warehouse, [], ['changed' => $changed, 'note' => $data['note']]);

        return $this->ok(['changed' => $changed], $changed ? "{$changed}টা প্রোডাক্টের হিসাব মেলানো হয়েছে" : 'সব মিলে গেছে, কিছু বদলাতে হয়নি');
    }

    /** কাস্টমারের লাইনে খরচ (ক্যাবল, কানেক্টর) ও ডিভাইস বসানো (ফ্রি/ভাড়া) */
    public function install(Request $request, DeviceService $devices): JsonResponse
    {
        $data = $request->validate(self::installRules() + ['warehouse_id' => ['required', 'integer']]);
        $customer = Customer::findOrFail($data['customer_id']);
        $result = $devices->install($customer, $this->ownWarehouse($data['warehouse_id']), $data);

        return $this->ok(['devices' => count($result)], 'কাস্টমারের লাইনে খরচ লেখা হয়েছে'.($result ? ', ডিভাইস তালিকায় উঠেছে' : ''), [], 201);
    }

    public static function installRules(): array
    {
        return [
            'customer_id' => ['required', 'integer'],
            'customer_service_id' => ['nullable', 'integer'],
            'ownership' => ['nullable', 'in:free,rent'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'deposit_to_bill' => ['nullable', 'boolean'],
            'monthly_rent' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'ticket_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.serial_ids' => ['nullable', 'array', 'max:100'],
            'items.*.serial_ids.*' => ['integer'],
        ];
    }

    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.serial_ids' => ['nullable', 'array', 'max:1000'],
            'items.*.serial_ids.*' => ['integer'],
        ];
    }

    /** ইউজার যে গুদাম দেখতে পান (ব্রাঞ্চ) শুধু সেটাই */
    private function ownWarehouse(int $id): Warehouse
    {
        $warehouse = Warehouse::find($id);
        if (! $warehouse || ! $warehouse->is_active) {
            throw ValidationException::withMessages(['warehouse_id' => 'গুদাম পাওয়া যায়নি']);
        }

        return $warehouse;
    }

    public static function warehouse(?Warehouse $w): ?array
    {
        return $w ? ['id' => $w->id, 'name' => $w->name, 'type' => $w->type] : null;
    }

    public static function serial(InventorySerial $s): array
    {
        return [
            'id' => $s->id, 'serial' => $s->serial, 'mac' => $s->mac, 'status' => $s->status, 'unit_cost' => $s->unit_cost, 'note' => $s->note,
            'product' => $s->product?->only(['id', 'name']), 'warehouse' => self::warehouse($s->warehouse),
            'customer' => $s->customer?->only(['id', 'code', 'name']), 'created_at' => $s->created_at?->toIso8601String(),
        ];
    }

    public static function movement(StockMovement $m): array
    {
        return [
            'id' => $m->id, 'type' => $m->type, 'quantity' => $m->quantity, 'balance_after' => $m->balance_after, 'unit_cost' => $m->unit_cost,
            'product' => $m->product?->only(['id', 'name', 'unit']), 'warehouse' => self::warehouse($m->warehouse), 'counterpart' => self::warehouse($m->counterpart),
            'customer' => $m->customer?->only(['id', 'code', 'name']), 'serial' => $m->serial?->only(['id', 'serial', 'mac']),
            'ref_type' => $m->ref_type, 'ref_id' => $m->ref_id, 'note' => $m->note, 'by' => $m->creator?->name, 'created_at' => $m->created_at->toIso8601String(),
        ];
    }
}
