<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → ইনভেন্টরি → প্রোডাক্ট, ক্যাটাগরি, গুদাম; ফর্মের তালিকা */
class CatalogController extends Controller
{
    use ApiResponse;

    /** সব ফর্মে লাগে এমন তালিকা */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->ok([
            'categories' => ProductCategory::orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::with('user:id,name')->where('is_active', true)->orderBy('type')->orderBy('name')
                ->get(['id', 'name', 'type', 'user_id', 'branch_id']),
            'products' => Product::where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'sku', 'unit', 'track_serial', 'device_type', 'sale_price', 'purchase_price', 'avg_cost']),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name', 'type', 'balance']),
            // যাদের হাতে মাল দেওয়া যায়: স্টাফ অ্যাপের ইউজার (টেকনিশিয়ান, কালেক্টর ...)
            'technicians' => User::with('roles')->where('status', 'active')
                ->when($user->branch_id, fn ($q, $b) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $b)))
                ->orderBy('name')->get()->filter(fn (User $u) => $u->panel() === Panel::STAFF)
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => Panel::ROLE_LABELS[$u->roles->first()?->name] ?? null])->values(),
        ]);
    }

    // ── ক্যাটাগরি ────────────────────────────────

    public function categories(): JsonResponse
    {
        return $this->ok(ProductCategory::withCount('products')->orderBy('name')->get());
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:product_categories,name']]);

        return $this->ok(ProductCategory::create($data), 'ক্যাটাগরি যোগ হয়েছে', [], 201);
    }

    public function updateCategory(Request $request, ProductCategory $category): JsonResponse
    {
        $category->update($request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('product_categories')->ignore($category)]]));

        return $this->ok($category, 'ক্যাটাগরি আপডেট হয়েছে');
    }

    public function destroyCategory(ProductCategory $category): JsonResponse
    {
        if ($category->products()->withTrashed()->exists()) {
            return $this->fail('এই ক্যাটাগরিতে প্রোডাক্ট আছে, আগে সেগুলো অন্য ক্যাটাগরিতে নিন', 409);
        }
        $category->delete();

        return $this->ok(null, 'ক্যাটাগরি মুছে ফেলা হয়েছে');
    }

    // ── প্রোডাক্ট ────────────────────────────────

    public function products(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.search' => ['nullable', 'string', 'max:100'], 'filter.category_id' => ['nullable', 'integer'],
            'filter.status' => ['nullable', 'in:active,inactive'], 'filter.low' => ['nullable', 'boolean'],
        ])['filter'] ?? [];
        $stores = Warehouse::where('type', 'store')->select('id');
        $tech = Warehouse::where('type', 'technician')->select('id');
        $query = Product::with('category:id,name')
            ->withSum(['balances as store_qty' => fn ($q) => $q->whereIn('warehouse_id', $stores)], 'quantity')
            ->withSum(['balances as technician_qty' => fn ($q) => $q->whereIn('warehouse_id', $tech)], 'quantity')
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('sku', $v)))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when(($f['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($f['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false));
        if (! empty($f['low'])) {
            $query->where('min_stock', '>', 0)->whereRaw('min_stock > (select coalesce(sum(quantity),0) from stock_balances sb where sb.product_id = products.id and sb.warehouse_id in (select id from warehouses where type = ?))', ['store']);
        }
        $page = $query->orderBy('name')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (Product $p) => self::product($p))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function storeProduct(Request $request, StockService $stock): JsonResponse
    {
        $product = Product::create($this->productData($request));
        $stock->checkLow($product);

        return $this->ok(self::product($product->load('category:id,name')), 'প্রোডাক্ট যোগ হয়েছে', [], 201);
    }

    public function updateProduct(Request $request, Product $product, StockService $stock): JsonResponse
    {
        $data = $this->productData($request, $product);
        if ($product->track_serial !== (bool) $data['track_serial']
            && (StockBalance::where('product_id', $product->id)->where('quantity', '!=', 0)->exists() || InventorySerial::where('product_id', $product->id)->exists())) {
            return $this->fail('স্টক বা সিরিয়াল থাকা অবস্থায় "সিরিয়াল আছে" বদলানো যায় না', 409);
        }
        $product->update($data);
        $stock->checkLow($product);

        return $this->ok(self::product($product->load('category:id,name')), 'প্রোডাক্ট আপডেট হয়েছে');
    }

    public function destroyProduct(Product $product): JsonResponse
    {
        if (StockBalance::where('product_id', $product->id)->where('quantity', '!=', 0)->exists()) {
            return $this->fail('স্টকে মাল আছে, তাই মোছা যাবে না। দরকার হলে নিষ্ক্রিয় করুন।', 409);
        }
        $product->delete(); // soft delete — পুরোনো বিক্রি/মুভমেন্টে নাম থেকে যায়

        return $this->ok(null, 'প্রোডাক্ট মুছে ফেলা হয়েছে');
    }

    public static function product(Product $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'unit' => $p->unit, 'track_serial' => $p->track_serial, 'device_type' => $p->device_type,
            'category_id' => $p->category_id, 'category' => $p->category?->name, 'purchase_price' => $p->purchase_price, 'avg_cost' => $p->avg_cost,
            'sale_price' => $p->sale_price, 'min_stock' => $p->min_stock, 'is_active' => $p->is_active, 'note' => $p->note,
            'store_qty' => round((float) ($p->store_qty ?? 0), 2), 'technician_qty' => round((float) ($p->technician_qty ?? 0), 2),
            'low' => $p->min_stock > 0 && (float) ($p->store_qty ?? 0) < $p->min_stock,
        ];
    }

    private function productData(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products')->ignore($product)],
            'category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'unit' => ['required', Rule::in(Product::UNITS)],
            'track_serial' => ['required', 'boolean'],
            'device_type' => ['nullable', Rule::in(Product::DEVICE_TYPES)],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'min_stock' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_active' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($data['track_serial'] && $data['unit'] !== 'pcs') {
            $data['unit'] = 'pcs'; // সিরিয়ালের মাল পিস হিসেবে
        }
        if (! $product && isset($data['purchase_price'])) {
            $data['avg_cost'] = $data['purchase_price']; // শুরুর খরচ; কেনা শুরু হলে গড় হবে
        }
        $data['purchase_price'] ??= $product?->purchase_price ?? 0;
        $data['min_stock'] ??= 0;

        return $data;
    }

    // ── গুদাম ────────────────────────────────

    public function warehouses(): JsonResponse
    {
        $rows = Warehouse::with(['branch:id,name', 'user:id,name'])->orderBy('type')->orderBy('name')->get();
        $value = StockBalance::join('products', 'products.id', '=', 'stock_balances.product_id')->whereIn('warehouse_id', $rows->pluck('id'))
            ->groupBy('warehouse_id')->selectRaw('warehouse_id, sum(stock_balances.quantity * products.avg_cost) as value, sum(case when stock_balances.quantity <> 0 then 1 else 0 end) as items')
            ->get()->keyBy('warehouse_id');

        return $this->ok($rows->map(fn (Warehouse $w) => [
            'id' => $w->id, 'name' => $w->name, 'type' => $w->type, 'branch_id' => $w->branch_id, 'branch' => $w->branch?->name,
            'user' => $w->user?->only(['id', 'name']), 'address' => $w->address, 'is_active' => $w->is_active,
            'items' => (int) ($value[$w->id]->items ?? 0), 'value' => round((float) ($value[$w->id]->value ?? 0), 2),
        ])->values());
    }

    public function storeWarehouse(Request $request): JsonResponse
    {
        $data = $this->warehouseData($request);

        return $this->ok(Warehouse::create($data + ['type' => 'store']), 'গুদাম যোগ হয়েছে', [], 201);
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse): JsonResponse
    {
        $data = $this->warehouseData($request);
        if ($warehouse->isTechnician()) {
            $data = array_intersect_key($data, array_flip(['is_active'])); // নাম ও ব্রাঞ্চ টেকনিশিয়ানের থেকে
        }
        if (($data['is_active'] ?? true) === false && StockBalance::where('warehouse_id', $warehouse->id)->where('quantity', '!=', 0)->exists()) {
            return $this->fail('গুদামে মাল আছে, আগে অন্য গুদামে সরান', 409);
        }
        $warehouse->update($data);

        return $this->ok($warehouse, 'গুদাম আপডেট হয়েছে');
    }

    private function warehouseData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if ($request->user()->branch_id) {
            $data['branch_id'] = $request->user()->branch_id; // ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চে
        }

        return $data;
    }
}
